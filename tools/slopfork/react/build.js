#!/usr/bin/env node

/**
 * Builds a React app that renders on the server, in PHP.
 *
 *     node tools/slopfork/react/build.js src/app.jsx --out build/app --name my-plugin/app
 *     node tools/slopfork/react/build.js src/blocks --out build/blocks --name my-plugin/blocks
 *
 * The default export of the entry is a server component, or a client component. In a directory, each
 * `block.json` with a `component` is an entry, and its component renders that block. It creates:
 *
 * - `server.php`: the server components, and the server functions that the browser can call.
 * - `client.php`: the client components, to render their HTML.
 * - `assets/`: the client components for the browser, one file for each module with `"use client"`, and
 *   `editor-*.js`, which has the components of blocks for the editor.
 * - `index.php`: what `wp_register_react_app()` has to know about these files.
 */

const { createHash } = require( 'crypto' );
const fs = require( 'fs' );
const path = require( 'path' );
const { hoistActions } = require( './actions' );
const { Compiler } = require( './compiler' );

const rootDir = path.resolve( __dirname, '../../..' );
const rolldownDir = path.join( rootDir, 'gutenberg/packages/wp-build/node_modules/rolldown/dist' );

const DIRECTIVE = /^\s*(?:(?:\/\/[^\n]*|\/\*[\s\S]*?\*\/|(['"])use strict\1;?)\s*)*(['"])use (client|server)\2/;
const SOURCE = /\.[cm]?[jt]sx?$/;
const SERVER = '@wordpress/react-server';
const PRIMITIVES = '@wordpress/block-primitives';
/** What an attribute can have as its `control`, and the types that it can have then. They are in `primitives/controls.jsx`. */
const CONTROLS = {
	color: [ 'string' ],
	contentPosition: [ 'string' ],
	headingLevel: [ 'integer', 'number' ],
	justification: [ 'string' ],
	post: [ 'integer', 'number', 'array' ],
	query: [ 'object' ],
	range: [ 'integer', 'number' ],
	spacing: [ 'string' ],
	term: [ 'integer', 'number', 'array' ],
	verticalAlignment: [ 'string' ],
};
const primitivesDir = path.join( __dirname, 'primitives' );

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
				throw new Error( `\`export *\` does not work in a module with "use client", "use server" or PHP functions. Name the exports in ${ path.relative( process.cwd(), file ) }.` );
			}
			return exportName.kind === 'Default' ? 'default' : exportName.name;
		} );
}

/** Finds the components of the blocks in a directory. */
function findBlocks( directory ) {
	const blocks = fs
		.readdirSync( directory, { recursive: true } )
		.filter( ( file ) => path.basename( file ) === 'block.json' && ! file.includes( 'node_modules' ) )
		.sort()
		.map( ( file ) => ( { file: path.join( directory, file ), ...JSON.parse( fs.readFileSync( path.join( directory, file ), 'utf8' ) ) } ) )
		.filter( ( { component } ) => component )
		.map( ( { file, name, title, component, attributes = {}, editorControls, editorScript, replaceEdit = false, supports, template } ) => {
			const resolve = ( reference ) => reference && path.resolve( path.dirname( file ), reference.replace( /^file:/, '' ) );
			// Without a title, this is not the definition of the block, so the editor has it already.
			const isInEditor = Boolean( title || replaceEdit ) && ! editorScript && ! supports?.autoRegister;
			if ( editorControls && ! isInEditor ) {
				throw new Error( `The block ${ name } has \`editorControls\`, but its component is not in the editor. A block of someone else needs \`"replaceEdit": true\`, and \`editorScript\` and \`autoRegister\` do not work with it.` );
			}
			for ( const [ attribute, { control, type } ] of Object.entries( attributes ) ) {
				if ( control && ! CONTROLS[ control ] ) {
					throw new Error( `The attribute ${ attribute } of ${ name } has the unknown \`control\` "${ control }". There is: ${ Object.keys( CONTROLS ).join( ', ' ) }. For others, use \`editorControls\`.` );
				}
				if ( control && ! CONTROLS[ control ].includes( type ) ) {
					throw new Error( `The attribute ${ attribute } of ${ name } has the \`control\` "${ control }", so its \`type\` has to be ${ CONTROLS[ control ].map( js ).join( ' or ' ) }.` );
				}
			}
			return { name, file: resolve( component ), controls: resolve( editorControls ), isInEditor, settings: { template, replaceEdit } };
		} );
	if ( ! blocks.length ) {
		throw new Error( `There is no block.json with a \`component\` in ${ directory }.` );
	}
	return blocks;
}

/**
 * Tells whether a module needs PHP functions, so that it cannot run in the editor.
 *
 * That is also the case if it uses something from such a module, unless that is a component. The
 * editor can ask PHP for what a component renders, but it cannot call a function.
 */
async function usesPhp( utils, resolve, file, seen = new Set() ) {
	if ( ! file || seen.has( file ) || ! SOURCE.test( file ) || file.includes( 'node_modules' ) ) {
		return false;
	}
	seen.add( file );
	const code = fs.readFileSync( file, 'utf8' );
	if ( DIRECTIVE.test( code ) ) {
		return false;
	}
	const { module, program } = utils.parseSync( file, code, { lang: file.match( /\.[cm]?([jt]sx?)$/ )[ 1 ].replace( /^js$/, 'jsx' ) } );
	const names = new Set(); // Without those of tags, which are a `JSXIdentifier`.
	new utils.Visitor( { Identifier: ( { name } ) => names.add( name ) } ).visit( { ...program, body: program.body.filter( ( { type } ) => type !== 'ImportDeclaration' ) } );
	for ( const { moduleRequest, entries } of module.staticImports ) {
		const values = entries.filter( ( { isType } ) => ! isType );
		if ( moduleRequest.value === 'wordpress' && values.length ) {
			return true;
		}
		if ( moduleRequest.value.startsWith( '.' ) && values.some( ( { localName } ) => names.has( localName.value ) ) && ( await usesPhp( utils, resolve, ( await resolve( moduleRequest.value, file ) )?.id, seen ) ) ) {
			return true;
		}
	}
	return false;
}

/** Finds the texts that code translates, as the arguments of `_nx()`, by text domain. */
function translations( utils, file, code, moduleType, found ) {
	const ARGUMENTS = { __: [ 'single', 'domain' ], _x: [ 'single', 'context', 'domain' ], _n: [ 'single', 'plural', 'number', 'domain' ], _nx: [ 'single', 'plural', 'number', 'context', 'domain' ] };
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

/** The order in which files load is not always the same. */
const sortTexts = ( texts ) => Object.fromEntries( Object.entries( texts ).sort().map( ( [ domain, items ] ) => [ domain, Object.keys( items ).sort().map( ( key ) => items[ key ] ) ] ) );

async function build( { entry, out, name, minify = true } ) {
	const [ { rolldown }, utils ] = await Promise.all( [ import( path.join( rolldownDir, 'index.mjs' ) ), import( path.join( rolldownDir, 'utils-index.mjs' ) ) ] );
	entry = path.resolve( entry );
	const blocks = fs.statSync( entry ).isDirectory() ? findBlocks( entry ) : null;
	const base = blocks ? entry : path.dirname( entry );
	const entryCode = blocks ? blocks.map( ( { file }, index ) => `export { default as b${ index } } from ${ js( file ) };\n` ).join( '' ) : `export { default } from ${ js( entry ) };`;
	let refreshes = false;
	const clients = new Map(); // By file: the id, the prefix of its exports in `client.php` and their names.
	const actions = new Map(); // By file: the id and the names of the exports.
	const parts = new Map(); // The file and the name of components that PHP renders for the editor, by their id.
	const styles = new Map();
	const texts = { browser: {}, editor: {} };
	const scripts = { browser: new Set( [ 'react', 'react-dom', 'react-jsx-runtime' ] ), editor: new Set() };
	const editorBlocks = ( blocks ?? [] ).filter( ( { isInEditor } ) => isInEditor );
	let hasPrimitives = false;

	const moduleId = ( file ) => `${ name }/${ path.relative( base, file ).split( path.sep ).join( '/' ).replace( SOURCE, '' ).replace( /^(\.\.\/)+/, '' ).replace( /[^\w/-]/g, '-' ) }`; // PHP changes some characters in the names of fields.
	const reexport = ( names, create ) => names.map( ( exported, index ) => `const $${ index } = ${ create( exported ) };\nexport { $${ index } as ${ exported } };\n` ).join( '' );

	/** Marks the boundaries between the server and the browser. */
	const boundaries = ( side ) => ( {
		name: 'boundaries',
		resolveId: {
			async handler( source, importer ) {
				// The same import is a different module on each side, so that none has the code of another.
				if ( source === PRIMITIVES ) {
					hasPrimitives = true;
					return path.join( primitivesDir, side === 'editor' ? 'editor.jsx' : 'site.jsx' );
				}
				if ( source === './attributes' && importer === path.join( primitivesDir, 'site.jsx' ) ) {
					return path.join( primitivesDir, side === 'server' ? 'attributes.server.js' : 'attributes.js' );
				}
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
					if ( file.endsWith( '.module.css' ) ) {
						throw new Error( `CSS modules are not supported: ${ file }` );
					}
					styles.set( file, fs.readFileSync( file, 'utf8' ) );
					return { code: '', moduleType: 'js' };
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
				if ( type === 'server' && side === 'editor' ) {
					// To try a block in the editor must not change the site.
					return { code: reexport( exportNames( utils, file ), () => 'async () => {}' ), moduleType: 'js' };
				}
				if ( type === 'server' ) {
					const module = actions.get( file ) ?? { id: moduleId( file ), names: exportNames( utils, file ) };
					actions.set( file, module );
					return side === 'server'
						? { code: `import { server } from ${ js( SERVER ) };\nimport * as module from ${ js( file + '?original' ) };\n${ reexport( module.names, ( exported ) => `server( module.${ exported }, ${ js( module.id ) }, ${ js( exported ) } )` ) }`, moduleType: 'js' }
						: { code: `import { reference } from ${ js( SERVER ) };\n${ reexport( module.names, ( exported ) => `reference( ${ js( `${ module.id }#${ exported }` ) } )` ) }`, moduleType: 'js', moduleSideEffects: false };
				}
				if ( side === 'editor' && ( await usesPhp( utils, ( ...request ) => this.resolve( ...request ), file ) ) ) {
					if ( editorBlocks.some( ( block ) => block.file === file || block.controls === file ) ) {
						throw new Error(
							`${ path.relative( process.cwd(), file ) } uses PHP functions, which do not work in the editor. Move what needs them to a component in another file, so that PHP renders only that. Or add \`"supports": { "autoRegister": true }\` to the block.json, so that PHP renders the whole block.`
						);
					}
					const names = exportNames( utils, file );
					names.forEach( ( exported ) => parts.set( `${ moduleId( file ) }#${ exported }`, { file, exported } ) );
					return { code: `import { component } from ${ js( path.join( primitivesDir, 'php.jsx' ) ) };\n${ reexport( names, ( exported ) => `/* @__PURE__ */ component( ${ js( `${ moduleId( file ) }#${ exported }` ) } )` ) }`, moduleType: 'js', moduleSideEffects: false };
				}
				if ( texts[ side ] && code.includes( '@wordpress/i18n' ) ) {
					translations( utils, file, code, moduleType, texts[ side ] );
				}
				if ( type === 'client' && hasPrimitives && blocks?.some( ( block ) => block.file === file ) && ( side === 'client' || side === 'browser' ) ) {
					return { code: `import { provide } from ${ js( path.join( primitivesDir, 'attributes.js' ) ) };\nimport Component from ${ js( file + '?original' ) };\nexport * from ${ js( file + '?original' ) };\nexport default provide( Component );`, moduleType: 'js' };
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

	/** Finds packages of WordPress that the app did not install itself, and the one that all of its blocks use for classes. */
	const wordpressPackages = {
		name: 'wordpress-packages',
		async resolveId( source, importer ) {
			if ( ( ! source.startsWith( '@wordpress/' ) && source !== 'clsx' ) || isPhpModule( source ) ) {
				return null;
			}
			const packages = path.join( rootDir, 'gutenberg/packages' );
			return ( await this.resolve( source, importer, { skipSelf: true } ) ) ?? this.resolve( source === 'clsx' ? source : path.join( packages, source.slice( 11 ) ), path.join( packages, 'block-library/package.json' ), { skipSelf: true } );
		},
	};

	const browserModules = ( side ) => ( {
		name: 'browser-modules',
		async resolveId( source, importer ) {
			if ( source === 'wordpress' ) {
				throw new Error( `The module \`wordpress\` only works in server components, but ${ path.relative( process.cwd(), importer ) } runs in the browser.` );
			}
			const isPrimitive = importer && path.dirname( importer ) === primitivesDir;
			if ( source === SERVER && side === 'editor' && ! isPrimitive ) {
				return path.join( primitivesDir, 'react-server.editor.js' );
			}
			// These are only a few lines for `@wordpress/icons`. As scripts, they would need three more.
			const isIcon = side === 'browser' && /\/(icons|primitives)\/(src|build-module)\//.test( importer );
			if ( source === '@wordpress/primitives' && side === 'browser' ) {
				return null;
			}
			let global = BROWSER_MODULES[ isIcon && source === '@wordpress/element' ? 'react' : source ];
			if ( source === SERVER ) {
				global = [ 'wp.reactServer', side === 'editor' ? 'wp-react-server' : null ];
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
				scripts[ side ].add( global[ 1 ] );
			}
			return `\0global:${ global[ 0 ] }`;
		},
		load: ( id ) => ( id.startsWith( '\0global:' ) ? { code: `module.exports = window.${ id.slice( 8 ) };`, moduleType: 'js' } : null ),
	} );

	const bundle = async ( side, options, output ) => {
		const build = await rolldown( {
			platform: 'browser',
			logLevel: 'warn',
			// This is what `boundaries()` is for.
			onLog: ( level, log, handle ) => log.code !== 'MODULE_LEVEL_DIRECTIVE' && handle( level, log ),
			...options,
			resolve: { conditionNames: side === 'server' ? [ 'react-server', 'import', 'module', 'default' ] : [ 'browser', 'import', 'module', 'default' ].slice( side === 'client' ? 1 : 0 ), mainFields: [ 'module', 'main' ] },
			transform: { jsx: { runtime: 'automatic' }, define: { 'process.env.NODE_ENV': '"production"', ...( scripts[ side ] ? {} : { 'typeof window': '"undefined"', 'typeof document': '"undefined"' } ) } },
		} );
		try {
			return ( await build.generate( { format: 'esm', ...output } ) ).output;
		} finally {
			await build.close();
		}
	};
	fs.rmSync( path.join( out, 'assets' ), { recursive: true, force: true } );
	fs.mkdirSync( path.join( out, 'assets' ), { recursive: true } );

	// This comes first, because it finds the components that PHP has to render for the editor.
	let editor = null;
	if ( editorBlocks.length ) {
		const others = blocks.filter( ( { isInEditor } ) => ! isInEditor ).map( ( { name: block } ) => block );
		const imports = editorBlocks.map( ( { file, controls }, index ) => `import b${ index } from ${ js( file ) };\n${ controls ? `import controls${ index } from ${ js( controls ) };\n` : '' }` );
		const items = editorBlocks.map( ( block, index ) => `[ ${ js( block.name ) }, b${ index }, ${ js( block.settings ) }, ${ block.controls ? `controls${ index }` : null } ]` );
		const code = `import { register } from ${ js( path.join( primitivesDir, 'editor.jsx' ) ) };\n${ imports.join( '' ) }register( [ ${ items.join( ', ' ) } ], ${ js( others ) } );`;
		// A script, because it needs others that are not modules. One file keeps the contexts of blocks the same.
		const [ file ] = await bundle( 'editor', { input: '\0entry', plugins: [ browserModules( 'editor' ), wordpressPackages, virtual( code ), boundaries( 'editor' ) ] }, { format: 'iife', minify, entryFileNames: 'editor-[hash].js', codeSplitting: false } );
		// PHP must not render what no block uses.
		[ ...parts.keys() ].filter( ( id ) => ! [ '"', "'", '`' ].some( ( quote ) => file.code.includes( quote + id + quote ) ) ).forEach( ( id ) => parts.delete( id ) );
		editor = {
			script: `assets/${ file.fileName }`,
			scripts: [ ...scripts.editor ].sort(),
			blocks: editorBlocks.map( ( block ) => block.name ),
			parts: Object.fromEntries( [ ...parts.keys() ].sort().map( ( id, index ) => [ id, `p${ index }` ] ) ),
			texts: sortTexts( texts.editor ),
		};
		fs.writeFileSync( path.join( out, editor.script ), file.code );
	}
	const partsCode = [ ...parts ].map( ( [ id, { file, exported } ] ) => `export { ${ exported } as ${ editor.parts[ id ] } } from ${ js( file ) };\n` ).join( '' );

	// Server functions can return elements, so that they can add client components, and the other way around.
	let server, client, browser;
	for ( let known = -1; known !== clients.size + actions.size + hasPrimitives;  ) {
		known = clients.size + actions.size + hasPrimitives;
		const imports = [ ...actions.keys() ].map( ( file ) => `import ${ js( file ) };\n` ).join( '' );
		[ server ] = await bundle( 'server', {
			input: '\0entry',
			external: ( id ) => id === 'wordpress' || isPhpModule( id ),
			plugins: [ wordpressPackages, virtual( imports + entryCode + partsCode ), boundaries( 'server' ) ],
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
			bundle( 'client', { input: '\0entry', external: isPhpModule, plugins: [ wordpressPackages, virtual( exports.join( '' ) ), boundaries( 'client' ) ] } ),
			bundle(
				'browser',
				{ input: Object.fromEntries( [ ...clients ].map( ( [ file, { prefix } ] ) => [ prefix + path.basename( file ).replace( SOURCE, '' ), file ] ) ), preserveEntrySignatures: 'strict', plugins: [ browserModules( 'browser' ), wordpressPackages, boundaries( 'browser' ) ] },
				{ minify, entryFileNames: '[name]-[hash].js', chunkFileNames: 'chunk-[hash].js' }
			),
		] );
	}

	const compile = ( code, part ) => new Compiler( code, { name: `${ name }/${ part }` } ).compile();
	const write = ( file, content ) => fs.writeFileSync( path.join( out, file ), content );
	write( 'server.php', compile( hoistActions( server.code, name ), 'server' ) );
	const manifest = { name, blocks: Object.fromEntries( ( blocks ?? [] ).map( ( block, index ) => [ block.name, `b${ index }` ] ) ), refresh: refreshes, clients: {}, actions: [ name, ...[ ...actions.values() ].map( ( { id } ) => id ) ], scripts: [ ...scripts.browser ].sort(), style: null, texts: sortTexts( texts.browser ), editor };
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
		// The order in which files load is not always the same.
		const css = [ ...styles.keys() ].sort().map( ( file ) => styles.get( file ) ).join( '\n' );
		manifest.style = `assets/style-${ hash( css ) }.css`;
		write( manifest.style, css );
	}
	write( 'index.php', `<?php\n// This file is generated. Do not edit it.\nreturn ${ php( manifest ) };\n` );
	return { clients: clients.size, actions: actions.size };
}

module.exports = { build };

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
