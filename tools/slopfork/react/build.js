#!/usr/bin/env node

/**
 * Builds a React app that renders on the server, in PHP.
 *
 *     node tools/slopfork/react/build.js src/app.jsx --out build/app --name my-plugin/app
 *     node tools/slopfork/react/build.js src/blocks --out build/blocks --name my-plugin/blocks
 *
 * The default export of the entry is a server component, or a client component. In a directory, each
 * `block.json` with a `component` or a `filter` is an entry. The component renders that block, or goes around it. It creates:
 *
 * - `server.php`: the server components, and the server functions that the browser can call.
 * - `client.php`: the client components, to render their HTML.
 * - `assets/`: the client components for the browser, one file for each module with `"use client"`.
 * - `index.php`: what `wp_register_react_app()` has to know about these files.
 */

const { createHash } = require( 'crypto' );
const fs = require( 'fs' );
const path = require( 'path' );
const { hoistActions } = require( './actions' );
const { Compiler } = require( './compiler' );

const rootDir = path.resolve( __dirname, '../../..' );
const buildModules = path.join( rootDir, 'gutenberg/packages/wp-build/node_modules' );
const rolldownDir = path.join( buildModules, 'rolldown/dist' );

const DIRECTIVE = /^\s*(?:(?:\/\/[^\n]*|\/\*[\s\S]*?\*\/|(['"])use strict\1;?)\s*)*(['"])use (client|server)\2/;
const SOURCE = /\.[cm]?[jt]sx?$/;
const SERVER = '@wordpress/react-server';

/** Modules that PHP provides. `wordpress` has all PHP functions, and only works on the server. */
const PHP_MODULES = /^(react|react-dom|react-dom\/client|react\/jsx-runtime|react\/jsx-dev-runtime|@wordpress\/(i18n|react-server))$/;

/** Modules that the browser gets from scripts of WordPress. */
const BROWSER_MODULES = {
	react: [ 'React', 'react' ],
	'react-dom': [ 'ReactDOM', 'react-dom' ],
	'react-dom/client': [ 'ReactDOM', 'react-dom' ],
	'react/jsx-runtime': [ 'ReactJSXRuntime', 'react-jsx-runtime' ],
	'react/jsx-dev-runtime': [ 'ReactJSXRuntime', 'react-jsx-runtime' ],
};

const hash = ( ...parts ) => parts.reduce( ( result, part ) => result.update( part ), createHash( 'sha256' ) ).digest( 'hex' ).slice( 0, 10 );
const camelCase = ( name ) => name.replace( /-([a-z])/g, ( _, letter ) => letter.toUpperCase() );
const js = JSON.stringify;
const php = ( value ) => {
	if ( Array.isArray( value ) ) {
		return `array( ${ value.map( php ).join( ', ' ) } )`;
	}
	if ( value && typeof value === 'object' ) {
		return ! Object.keys( value ).length ? 'array()' : `array(\n${ Object.entries( value ).map( ( [ key, item ] ) => `${ php( key ) } => ${ php( item ) },\n` ).join( '' ) })`;
	}
	return value === null || typeof value === 'boolean' ? String( value ) : `'${ String( value ).replace( /[\\']/g, '\\$&' ) }'`;
};

/** Returns the names that a module exports. */
function exportNames( utils, file ) {
	const { module } = utils.parseSync( file, fs.readFileSync( file, 'utf8' ) );
	return module.staticExports
		.flatMap( ( { entries } ) => entries )
		.filter( ( { isType } ) => ! isType )
		.map( ( { exportName } ) => {
			if ( exportName.kind === 'None' ) {
				throw new Error( `\`export *\` does not work in a module with "use client" or "use server". Name the exports in ${ path.relative( process.cwd(), file ) }.` );
			}
			return exportName.kind === 'Default' ? 'default' : exportName.name;
		} );
}

/** Reads a CSS file. The classes of a CSS module get names that no other file has. */
async function compileStyle( file, app, base ) {
	const css = fs.readFileSync( file, 'utf8' );
	if ( ! file.endsWith( '.module.css' ) ) {
		return { css };
	}
	const [ postcss, modules ] = [ 'postcss', 'postcss-modules' ].map( ( name ) => require( path.join( buildModules, name ) ) );
	let names;
	const result = await postcss( [
		modules( {
			generateScopedName: ( name, source ) => `${ name }-${ hash( app, path.relative( base, source ) ) }`,
			getJSON: ( _, json ) => ( names = json ),
		} ),
	] ).process( css, { from: file, map: false } );
	return { css: result.css, names };
}

/** Finds the components of the blocks in a directory, and those around blocks. */
function findBlocks( directory ) {
	const components = fs
		.readdirSync( directory, { recursive: true } )
		.filter( ( file ) => path.basename( file ) === 'block.json' && ! file.includes( 'node_modules' ) )
		.sort()
		.map( ( file ) => ( { file: path.join( directory, file ), ...JSON.parse( fs.readFileSync( path.join( directory, file ), 'utf8' ) ) } ) )
		.flatMap( ( { file, name, ...block } ) =>
			[ 'component', 'filter' ].filter( ( type ) => block[ type ] ).map( ( type ) => ( { name, type, file: path.resolve( path.dirname( file ), block[ type ].replace( /^file:/, '' ) ) } ) )
		)
		.map( ( component, index ) => ( { ...component, exported: `b${ index }` } ) );
	if ( ! components.length ) {
		throw new Error( `There is no block.json with a \`component\` or a \`filter\` in ${ directory }.` );
	}
	return components;
}

/** Finds the texts that code translates, as the arguments of `_nx()`, by text domain. */
function translations( utils, file, code, moduleType, found ) {
	const ARGUMENTS = { __proto__: null, __: [ 'single', 'domain' ], _x: [ 'single', 'context', 'domain' ], _n: [ 'single', 'plural', 'number', 'domain' ], _nx: [ 'single', 'plural', 'number', 'context', 'domain' ] };
	const { program } = utils.parseSync( file, code, { lang: moduleType === 'js' ? 'jsx' : moduleType } );
	new utils.Visitor( {
		CallExpression( { callee, arguments: values } ) {
			const names = ARGUMENTS[ callee.name ?? callee.property?.name ];
			if ( ! names ) {
				return;
			}
			const text = Object.fromEntries( names.map( ( name, index ) => [ name, values[ index ]?.type === 'Literal' ? String( values[ index ].value ) : '' ] ) );
			if ( text.single ) {
				const domain = ( found[ text.domain || 'default' ] ??= {} );
				domain[ JSON.stringify( text ) ] = [ text.single, text.plural ?? '', text.context ?? '' ];
			}
		},
	} ).visit( program );
}

/** Leaves the imports of modules that PHP has. Packages with `require()` get them through a module that imports them. */
const phpModules = ( isPhpModule ) => ( {
	name: 'php-modules',
	resolveId( source, importer, { kind } ) {
		if ( ! isPhpModule( source ) ) {
			return null;
		}
		return kind === 'require-call' ? `\0require:${ source }` : { id: source, external: true };
	},
	load: ( id ) => ( id.startsWith( '\0require:' ) ? { code: `import * as module from ${ js( id.slice( 9 ) ) };\nexport { module as 'module.exports' };`, moduleType: 'js' } : null ),
} );

async function build( { entry, out, name, minify = true } ) {
	const [ { rolldown }, utils ] = await Promise.all( [ import( path.join( rolldownDir, 'index.mjs' ) ), import( path.join( rolldownDir, 'utils-index.mjs' ) ) ] );
	entry = path.resolve( entry );
	const blocks = fs.statSync( entry ).isDirectory() ? findBlocks( entry ) : null;
	const base = blocks ? entry : path.dirname( entry );
	const entryCode = blocks ? blocks.map( ( { file, exported } ) => `export { default as ${ exported } } from ${ js( file ) };\n` ).join( '' ) : `export { default } from ${ js( entry ) };`;
	let refreshes = false;
	const clients = new Map(); // By file: the id, the prefix of its exports in `client.php` and their names.
	const actions = new Map(); // By file: the id and the names of the exports.
	const styles = new Map();
	const packageStyles = new Set();
	const texts = {};
	const scripts = new Set( [ 'react', 'react-dom', 'react-jsx-runtime' ] );

	const moduleId = ( file ) => `${ name }/${ path.relative( base, file ).split( path.sep ).join( '/' ).replace( SOURCE, '' ).replace( /^(\.\.\/)+/, '' ).replace( /[^\w/-]/g, '-' ) }`; // PHP changes some characters in the names of fields.
	const reexport = ( names, create ) => names.map( ( exported, index ) => `const $${ index } = ${ create( exported ) };\nexport { $${ index } as ${ exported } };\n` ).join( '' );

	/** Marks the boundaries between the server and the browser. */
	const boundaries = ( side ) => ( {
		name: 'boundaries',
		resolveId: {
			async handler( source, importer ) {
				// What a wrapped module imports is relative to its file.
				if ( importer?.endsWith( '?original' ) && ! source.endsWith( '?original' ) ) {
					return this.resolve( source, importer.slice( 0, -9 ), { skipSelf: true } );
				}
				return source.endsWith( '?original' ) ? source : null;
			},
		},
		load: {
			async handler( id ) {
				const isOriginal = id.endsWith( '?original' );
				const file = isOriginal ? id.slice( 0, -9 ) : id;
				if ( file.endsWith( '.css' ) ) {
					styles.set( file, '' ); // Keeps the order of the imports.
					const { css, names } = await compileStyle( file, name, base );
					styles.set( file, css );
					return { code: names ? `export default ${ js( names ) };` : '', moduleType: 'js', moduleSideEffects: false };
				}
				if ( file.startsWith( '\0' ) || ! SOURCE.test( file ) ) {
					return null;
				}
				const code = fs.readFileSync( file, 'utf8' );
				refreshes ||= /import\s*\{[^}]*\brefresh\b[^}]*\}\s*from\s*['"]@wordpress\/react-server['"]/.test( code );
				const type = isOriginal ? null : code.match( DIRECTIVE )?.[ 3 ];
				const moduleType = file.match( /\.[cm]?([jt]sx?)$/ )[ 1 ];
				if ( type === 'client' && side === 'server' ) {
					const module = clients.get( file ) ?? { id: moduleId( file ), names: exportNames( utils, file ) };
					clients.set( file, module );
					return { code: `import { client } from ${ js( SERVER ) };\n${ reexport( module.names, ( exported ) => `client( ${ js( module.id ) }, ${ js( exported ) } )` ) }`, moduleType: 'js', moduleSideEffects: false };
				}
				if ( type === 'server' ) {
					const module = actions.get( file ) ?? { id: moduleId( file ), names: exportNames( utils, file ) };
					actions.set( file, module );
					return side === 'server'
						? { code: `import { server } from ${ js( SERVER ) };\nimport * as module from ${ js( file + '?original' ) };\n${ reexport( module.names, ( exported ) => `server( module.${ exported }, ${ js( module.id ) }, ${ js( exported ) } )` ) }`, moduleType: 'js' }
						: { code: `import { reference } from ${ js( SERVER ) };\n${ reexport( module.names, ( exported ) => `reference( ${ js( `${ module.id }#${ exported }` ) } )` ) }`, moduleType: 'js', moduleSideEffects: false };
				}
				if ( side === 'browser' && code.includes( '@wordpress/i18n' ) ) {
					translations( utils, file, code, moduleType, texts );
				}
				return { code, moduleType: moduleType === 'js' ? 'jsx' : moduleType };
			},
		},
	} );

	/** Provides an entry that does not exist as a file. */
	const virtual = ( code ) => ( {
		name: 'virtual-entry',
		resolveId: ( source ) => ( source === '\0entry' ? source : null ),
		load: ( id ) => ( id === '\0entry' ? { code, moduleType: 'js' } : null ),
	} );

	const isPhpModule = ( id ) => PHP_MODULES.test( id );

	/** Finds packages of WordPress that the app did not install itself. */
	const wordpressPackages = {
		name: 'wordpress-packages',
		async resolveId( source, importer ) {
			if ( ! source.startsWith( '@wordpress/' ) || isPhpModule( source ) ) {
				return null;
			}
			if ( fs.existsSync( path.join( rootDir, 'gutenberg/packages', source.slice( 11 ), 'src/style.scss' ) ) ) {
				packageStyles.add( `wp-${ source.slice( 11 ) }` );
			}
			return ( await this.resolve( source, importer, { skipSelf: true } ) ) ?? this.resolve( path.join( rootDir, 'gutenberg/packages', source.slice( 11 ) ), importer, { skipSelf: true } );
		},
	};

	const browserModules = {
		name: 'browser-modules',
		async resolveId( source, importer ) {
			if ( source === 'wordpress' ) {
				throw new Error( `The module \`wordpress\` only works in server components, but ${ path.relative( process.cwd(), importer ) } runs in the browser.` );
			}
			let global = BROWSER_MODULES[ source ];
			if ( source === SERVER ) {
				global = [ 'wp.reactServer', null ];
			} else if ( ! global && /^@wordpress\/[^/]+$/.test( source ) ) {
				const file = path.join( rootDir, 'gutenberg/packages', source.slice( 11 ), 'package.json' );
				if ( fs.existsSync( file ) && JSON.parse( fs.readFileSync( file, 'utf8' ) ).wpScript ) {
					global = [ `wp.${ camelCase( source.slice( 11 ) ) }`, `wp-${ source.slice( 11 ) }` ];
				}
			}
			if ( ! global ) {
				return null;
			}
			if ( global[ 1 ] ) {
				scripts.add( global[ 1 ] );
			}
			return `\0global:${ global[ 0 ] }`;
		},
		load: ( id ) => ( id.startsWith( '\0global:' ) ? { code: `module.exports = window.${ id.slice( 8 ) };`, moduleType: 'js' } : null ),
	};

	const bundle = async ( side, options, output ) => {
		const build = await rolldown( {
			platform: 'browser',
			logLevel: 'warn',
			// This is what `boundaries()` is for.
			onLog: ( level, log, handle ) => log.code !== 'MODULE_LEVEL_DIRECTIVE' && handle( level, log ),
			...options,
			resolve: { conditionNames: side === 'server' ? [ 'react-server', 'import', 'module', 'default' ] : [ 'browser', 'import', 'module', 'default' ].slice( side === 'client' ? 1 : 0 ), mainFields: [ 'module', 'main' ] },
			transform: { jsx: { runtime: 'automatic' }, define: { 'process.env.NODE_ENV': '"production"', ...( side === 'browser' ? {} : { 'typeof window': '"undefined"', 'typeof document': '"undefined"' } ) } },
		} );
		try {
			return ( await build.generate( { format: 'esm', ...output } ) ).output;
		} finally {
			await build.close();
		}
	};
	fs.rmSync( path.join( out, 'assets' ), { recursive: true, force: true } );
	fs.mkdirSync( path.join( out, 'assets' ), { recursive: true } );

	// Server functions can return elements, so that they can add client components, and the other way around.
	let server, client, browser;
	for ( let known = -1; known !== clients.size + actions.size;  ) {
		known = clients.size + actions.size;
		const imports = [ ...actions.keys() ].map( ( file ) => `import ${ js( file ) };\n` ).join( '' );
		[ server ] = await bundle( 'server', {
			input: '\0entry',
			plugins: [ phpModules( ( id ) => id === 'wordpress' || isPhpModule( id ) ), wordpressPackages, virtual( imports + entryCode ), boundaries( 'server' ) ],
		} );
		if ( ! clients.size ) {
			break;
		}
		// The order in which files load is not always the same.
		const sorted = [ ...clients ].sort( ( [ a ], [ b ] ) => ( a < b ? -1 : 1 ) );
		clients.clear();
		sorted.forEach( ( [ file, module ], index ) => clients.set( file, { ...module, prefix: `c${ index }_` } ) );
		const exports = [ ...clients ].map( ( [ file, { prefix, names } ] ) => `export { ${ names.map( ( exported ) => `${ exported } as ${ prefix }${ exported }` ).join( ', ' ) } } from ${ js( file ) };\n` );
		[ [ client ], browser ] = await Promise.all( [
			bundle( 'client', { input: '\0entry', plugins: [ phpModules( isPhpModule ), wordpressPackages, virtual( exports.join( '' ) ), boundaries( 'client' ) ] } ),
			bundle(
				'browser',
				{ input: Object.fromEntries( [ ...clients ].map( ( [ file, { prefix } ] ) => [ prefix + path.basename( file ).replace( SOURCE, '' ), file ] ) ), preserveEntrySignatures: 'strict', plugins: [ browserModules, wordpressPackages, boundaries( 'browser' ) ] },
				{ minify, entryFileNames: '[name]-[hash].js', chunkFileNames: 'chunk-[hash].js' }
			),
		] );
	}

	const compile = ( code, part ) => new Compiler( code, { name: `${ name }/${ part }` } ).compile();
	const write = ( file, content ) => fs.writeFileSync( path.join( out, file ), content );
	write( 'server.php', compile( hoistActions( server.code, name ), 'server' ) );
	const exportsOf = ( type ) => ( blocks ?? [] ).filter( ( block ) => block.type === type ).map( ( block ) => [ block.name, block.exported ] );
	const manifest = { name, blocks: Object.fromEntries( exportsOf( 'component' ) ), filters: exportsOf( 'filter' ), refresh: refreshes, clients: {}, actions: [ name, ...[ ...actions.values() ].map( ( { id } ) => id ) ], scripts: [ ...scripts ].sort(), styles: [ ...packageStyles ].sort(), style: null, texts: Object.fromEntries( Object.entries( texts ).sort().map( ( [ domain, items ] ) => [ domain, Object.keys( items ).sort().map( ( key ) => items[ key ] ) ] ) ) };
	if ( clients.size ) {
		write( 'client.php', compile( client.code, 'client' ) );
		for ( const file of browser ) {
			write( `assets/${ file.fileName }`, file.code ?? file.source );
		}
		for ( const [ file, { id, prefix } ] of clients ) {
			manifest.clients[ id ] = [ prefix, `assets/${ browser.find( ( { facadeModuleId, isEntry } ) => isEntry && facadeModuleId === file ).fileName }` ];
		}
	} else {
		fs.rmSync( path.join( out, 'client.php' ), { force: true } );
	}
	if ( styles.size ) {
		const css = [ ...styles.values() ].join( '\n' );
		manifest.style = `assets/style-${ hash( css ) }.css`;
		write( manifest.style, css );
	}
	write( 'index.php', `<?php\n// This file is generated. Do not edit it.\nreturn ${ php( manifest ) };\n` );
	return { clients: clients.size, actions: actions.size };
}

module.exports = { build, phpModules };

if ( require.main === module ) {
	const { positionals, values } = require( 'util' ).parseArgs( {
		allowPositionals: true,
		options: { out: { type: 'string' }, name: { type: 'string' }, 'no-minify': { type: 'boolean' } },
	} );
	if ( positionals.length !== 1 || ! values.out || ! /^[a-z0-9-]+\/[a-z0-9-]+$/.test( values.name ?? '' ) ) {
		console.error( 'Usage: build.js <file or directory> --out <directory> --name <plugin>/<app> [--no-minify]' );
		process.exit( 1 );
	}
	build( { entry: positionals[ 0 ], out: values.out, name: values.name, minify: ! values[ 'no-minify' ] } ).then(
		( { clients, actions } ) => console.log( `Built ${ values.name } with ${ clients } client and ${ actions } server function modules.` ),
		( error ) => {
			console.error( error.message );
			process.exit( 1 );
		}
	);
}
