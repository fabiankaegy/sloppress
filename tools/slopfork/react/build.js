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
 * - `client/`: the client components, to render their HTML, one file for each module with `"use client"`, and files for what they share.
 * - `assets/`: the same for the browser.
 * - `index.php`: what `wp_register_react_app()` has to know about these files.
 */

const { createHash } = require( 'crypto' );
const fs = require( 'fs' );
const path = require( 'path' );
const { hoistActions } = require( './actions' );
const { Compiler, compileFiles } = require( './compiler' );

const rootDir = path.resolve( __dirname, '../../..' );
const buildModules = path.join( rootDir, 'gutenberg/packages/wp-build/node_modules' );
const rolldownDir = path.join( buildModules, 'rolldown/dist' );

const DIRECTIVE = /^\s*(?:(?:\/\/[^\n]*|\/\*[\s\S]*?\*\/|(['"])use strict\1;?)\s*)*(['"])use (client|server)\2/;
const SOURCE = /\.[cm]?[jt]sx?$/;
const SERVER = '@wordpress/react-server';

/** Modules that PHP provides. `wordpress` has all PHP functions, and only works on the server. */
const PHP_MODULES = /^(react|react-dom|react-dom\/(client|server)|react\/compiler-runtime|react\/jsx-runtime|react\/jsx-dev-runtime|@wordpress\/(date|i18n|react-server))$/;

/** Modules that the browser gets from scripts of WordPress: the name of the global variable, and the handle of the script. */
const BROWSER_MODULES = {
	[ SERVER ]: [ 'wp.reactServer', 'wp-react-server' ],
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
	return value === null || typeof value !== 'string' ? String( value ) : `'${ String( value ).replace( /[\\']/g, '\\$&' ) }'`;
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

/** Finds the texts that code translates. Returns lists of the text domain, the text, its plural and its context. */
function translations( utils, file, code, moduleType ) {
	const found = [];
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
				found.push( [ text.domain || 'default', text.single, text.plural ?? '', text.context ?? '' ] );
			}
		},
	} ).visit( program );
	return found;
}

/** Returns the global variable and the script for a module, if WordPress has it as a script. */
function scriptOf( source ) {
	if ( Object.hasOwn( BROWSER_MODULES, source ) ) {
		return BROWSER_MODULES[ source ];
	}
	const name = source.match( /^@wordpress\/([^/]+)$/ )?.[ 1 ];
	const file = path.join( rootDir, 'gutenberg/packages', name ?? '', 'package.json' );
	return name && fs.existsSync( file ) && JSON.parse( fs.readFileSync( file, 'utf8' ) ).wpScript ? [ `wp.${ camelCase( name ) }`, `wp-${ name }` ] : null;
}

/** Leaves the imports of modules that are not a part of the bundle. Packages with `require()` get them through a module that imports them. */
const externalModules = ( isExternal ) => ( {
	name: 'external-modules',
	resolveId( source, importer, { kind } ) {
		if ( ! isExternal( source ) ) {
			return null;
		}
		return kind === 'require-call' ? `\0require:${ source }` : { id: source, external: true };
	},
	load: ( id ) => ( id.startsWith( '\0require:' ) ? { code: `import * as module from ${ js( id.slice( 9 ) ) };\nexport { module as 'module.exports' };`, moduleType: 'js' } : null ),
} );

/** Reads what a file for the browser imports from scripts of WordPress, which are global variables. */
const globalVariables = ( utils ) => ( {
	name: 'global-variables',
	renderChunk( code ) {
		const { program } = utils.parseSync( 'chunk.js', code );
		let result = '';
		let last = 0;
		for ( const { type, source, specifiers, start, end } of program.body ) {
			const [ name ] = ( source && scriptOf( source.value ) ) ?? [];
			if ( ! name ) {
				continue;
			}
			if ( type === 'ExportAllDeclaration' ) {
				throw new Error( `\`export * from '${ source.value }'\` does not work in client components. List the names instead.` );
			}
			const values = specifiers.map( ( { type: kind, imported, local } ) => {
				if ( kind === 'ImportNamespaceSpecifier' ) {
					return `${ local.name } = window.${ name }`;
				}
				const key = imported?.name ?? imported?.value ?? 'default';
				return key === 'default' ? `${ local.name } = window.${ name }.__esModule ? window.${ name }.default : window.${ name }` : `{ ${ js( key ) }: ${ local.name } } = window.${ name }`;
			} );
			result += code.slice( last, start ) + ( values.length ? `const ${ values.join( ', ' ) };` : '' );
			last = end;
		}
		return { code: result + code.slice( last ) };
	},
} );

async function build( { entry, out, name, minify = true } ) {
	const [ { rolldown }, utils ] = await Promise.all( [ import( path.join( rolldownDir, 'index.mjs' ) ), import( path.join( rolldownDir, 'utils-index.mjs' ) ) ] );
	entry = path.resolve( entry );
	const blocks = fs.statSync( entry ).isDirectory() ? findBlocks( entry ) : null;
	const base = blocks ? entry : path.dirname( entry );
	const entryCode = blocks ? blocks.map( ( { file, exported } ) => `export { default as ${ exported } } from ${ js( file ) };\n` ).join( '' ) : `export { default } from ${ js( entry ) };`;
	let refreshes = false;
	const clients = new Map(); // By file: the id and the names of the exports.
	const actions = new Map(); // By file: the id and the names of the exports.
	const styles = new Map(); // By file.
	const importsOf = new Map(); // By file: the files that it imports, in the order of the code.
	const texts = new Map(); // By file: what `translations()` found.
	const packageStyles = new Map(); // By file: the styles of packages that it imports, as handles or files.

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
					texts.set( file, translations( utils, file, code, moduleType ) );
				}
				return { code, moduleType: moduleType === 'js' ? 'jsx' : moduleType };
			},
		},
		buildEnd() {
			const toFile = ( id ) => id.replace( /\?original$/, '' );
			for ( const id of this.getModuleIds() ) {
				const { importedIds, dynamicallyImportedIds } = this.getModuleInfo( id );
				const files = importsOf.get( toFile( id ) ) ?? new Set();
				[ ...importedIds, ...dynamicallyImportedIds ].forEach( ( imported ) => files.add( toFile( imported ) ) );
				importsOf.set( toFile( id ), files );
			}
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
			const directory = path.join( rootDir, 'gutenberg/packages', source.slice( 11 ) );
			const style = path.join( directory, 'build-style/style.css' );
			if ( fs.existsSync( path.join( directory, 'src/style.scss' ) ) ) {
				const file = importer.replace( /\?original$/, '' );
				packageStyles.set( file, ( packageStyles.get( file ) ?? new Set() ).add( scriptOf( source ) ? `wp-${ source.slice( 11 ) }` : style ) );
			}
			return ( await this.resolve( source, importer, { skipSelf: true } ) ) ?? this.resolve( directory, importer, { skipSelf: true } );
		},
	};

	const onlyOnServer = {
		name: 'only-on-server',
		resolveId( source, importer ) {
			if ( source === 'wordpress' ) {
				throw new Error( `The module \`wordpress\` only works in server components, but ${ path.relative( process.cwd(), importer ) } runs in the browser.` );
			}
		},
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
	for ( const directory of [ 'assets', 'client' ] ) {
		fs.rmSync( path.join( out, directory ), { recursive: true, force: true } );
		fs.mkdirSync( path.join( out, directory ), { recursive: true } );
	}

	// Server functions can return elements, so that they can add client components, and the other way around.
	let server, client, browser;
	for ( let known = -1; known !== clients.size + actions.size;  ) {
		known = clients.size + actions.size;
		const imports = [ ...actions.keys() ].map( ( file ) => `import ${ js( file ) };\n` ).join( '' );
		[ server ] = await bundle( 'server', {
			input: '\0entry',
			plugins: [ externalModules( ( id ) => id === 'wordpress' || isPhpModule( id ) ), wordpressPackages, virtual( imports + entryCode ), boundaries( 'server' ) ],
		} );
		if ( ! clients.size ) {
			break;
		}
		// The order in which files load is not always the same.
		const sorted = [ ...clients ].sort( ( [ a ], [ b ] ) => ( a < b ? -1 : 1 ) );
		clients.clear();
		sorted.forEach( ( [ file, module ], index ) => clients.set( file, { ...module, prefix: `c${ index }_` } ) );
		const input = Object.fromEntries( [ ...clients ].map( ( [ file, { prefix } ] ) => [ prefix + path.basename( file ).replace( SOURCE, '' ), file ] ) );
		const bundleClients = ( side, plugins, output ) => bundle( side, { input, preserveEntrySignatures: 'strict', plugins: [ ...plugins, wordpressPackages, boundaries( side ) ] }, { chunkFileNames: 'chunk-[hash].js', ...output } );
		[ client, browser ] = await Promise.all( [
			bundleClients( 'client', [ externalModules( isPhpModule ) ], { entryFileNames: '[name].js' } ),
			bundleClients( 'browser', [ onlyOnServer, externalModules( scriptOf ), globalVariables( utils ) ], { minify, entryFileNames: '[name]-[hash].js' } ),
		] );
	}

	const files = Map.groupBy( [ ...clients, ...actions ], ( [ , { id } ] ) => id );
	for ( const [ first, second ] of files.values() ) {
		if ( second ) {
			throw new Error( `${ path.relative( base, first[ 0 ] ) } and ${ path.relative( base, second[ 0 ] ) } need names that are more different, because both would be ${ first[ 1 ].id }.` );
		}
	}

	const write = ( file, content ) => fs.writeFileSync( path.join( out, file ), content );
	write( 'server.php', new Compiler( hoistActions( server.code, name ), { name: `${ name }/server` } ).compile() );

	/** Returns a file for the browser and those that it imports. */
	const withImports = ( file, isDynamic, found = new Set() ) => {
		if ( file && ! found.has( file ) ) {
			found.add( file );
			[ ...file.imports, ...( isDynamic ? file.dynamicImports : [] ) ].forEach( ( name ) => withImports( browser.find( ( { fileName } ) => fileName === name ), isDynamic, found ) );
		}
		return [ ...found ];
	};
	const sortedSet = ( values ) => [ ...new Set( values ) ].sort();
	const modulesOf = ( files ) => sortedSet( files.flatMap( ( { moduleIds } ) => moduleIds ).map( ( id ) => id.replace( /\?original$/, '' ) ) );
	const stylesOf = ( modules, areFiles = false ) => sortedSet( modules.flatMap( ( id ) => [ ...( packageStyles.get( id ) ?? [] ) ] ).filter( ( style ) => path.isAbsolute( style ) === areFiles ) );

	const exportsOf = ( type ) => ( blocks ?? [] ).filter( ( block ) => block.type === type ).map( ( block ) => [ block.name, block.exported ] );
	const manifest = { format: 2, name, blocks: Object.fromEntries( exportsOf( 'component' ) ), filters: exportsOf( 'filter' ), refresh: refreshes, clients: {}, actions: [ name, ...[ ...actions.values() ].map( ( { id } ) => id ) ], styles: stylesOf( modulesOf( [ server ] ).filter( ( file ) => ! clients.has( file ) ) ), style: null, texts: [] };
	const allTexts = new Map();
	if ( clients.size ) {
		compileFiles( client, `${ name }/client` ).forEach( ( { file, code } ) => write( `client/${ file }`, code ) );
		browser.forEach( ( file ) => write( `assets/${ file.fileName }`, file.code ?? file.source ) );
	}
	for ( const [ file, { id, prefix } ] of clients ) {
		const entry = browser.find( ( { facadeModuleId, isEntry } ) => isEntry && facadeModuleId === file );
		const modules = modulesOf( withImports( entry, true ) );
		manifest.clients[ id ] = {
			file: `client/${ prefix }${ path.basename( file ).replace( SOURCE, '' ) }.php`,
			assets: withImports( entry ).map( ( { fileName } ) => `assets/${ fileName }` ),
			scripts: sortedSet( withImports( entry, true ).flatMap( ( { imports } ) => imports.map( ( source ) => scriptOf( source )?.[ 1 ] ) ).filter( Boolean ) ),
			styles: stylesOf( modules ),
			texts: sortedSet( modules.flatMap( ( module ) => texts.get( module ) ?? [] ).map( js ) ).map( ( text ) => {
				if ( ! allTexts.has( text ) ) {
					allTexts.set( text, allTexts.size );
					manifest.texts.push( JSON.parse( text ) );
				}
				return allTexts.get( text );
			} ),
		};
	}
	/** Returns the styles in the order of the imports, because later ones win. Files do not always load in the same order. */
	const sortStyles = ( file, found = new Set() ) => {
		if ( ! found.has( file ) ) {
			found.add( file );
			importsOf.get( file )?.forEach( ( imported ) => sortStyles( imported, found ) );
		}
		return [ ...found ].flatMap( ( name ) => styles.get( name ) ?? [] );
	};
	// WordPress does not have the styles of all packages. The app comes later, so that it can change them.
	const bundledStyles = stylesOf( modulesOf( [ server, ...( browser ?? [] ) ] ), true );
	if ( styles.size || bundledStyles.length ) {
		const css = [ ...bundledStyles.map( ( file ) => fs.readFileSync( file, 'utf8' ) ), ...sortStyles( '\0entry' ) ].join( '\n' );
		manifest.style = `assets/style-${ hash( css ) }.css`;
		const [ postcss, cssnano ] = [ 'postcss', 'cssnano' ].map( ( module ) => require( path.join( buildModules, module ) ) );
		const save = async ( file, text ) => write( file, minify ? ( await postcss( [ cssnano() ] ).process( text, { from: undefined } ) ).css : text );
		// Comments such as `rtl:ignore` have to be there until the styles for right-to-left languages are done.
		await Promise.all( [ save( manifest.style, css ), save( manifest.style.replace( '.css', '-rtl.css' ), require( 'rtlcss' ).process( css ) ) ] );
	}
	write( 'index.php', `<?php\n// This file is generated. Do not edit it.\nreturn ${ php( manifest ) };\n` );
	return { clients: clients.size, actions: actions.size };
}

module.exports = { build, externalModules };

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
