#!/usr/bin/env node

/**
 * Builds a React app that renders on the server, in PHP.
 *
 *     node tools/slopfork/react/build.js src/app.jsx --out build/app --name my-plugin/app
 *     node tools/slopfork/react/build.js src/blocks --out build/blocks --name my-plugin/blocks
 *
 * With `--watch`, it builds again when a file changes, and shows the change in the browser. See `watch.js`.
 *
 * The default export of the entry is a server component, or a client component. In a directory, each
 * `block.json` with a `component` or a `filter` is an entry. The component renders that block, or goes around it. It creates:
 *
 * - `server.php`: the server components, and the server functions that the browser can call.
 * - `client/`: the client components, to render their HTML, one file for each module with `"use client"`, and files for what they share.
 * - `assets/`: the same for the browser.
 * - `assets/editor-*.js`: the components of blocks for the editor.
 * - `index.php`: what `wp_register_react_app()` has to know about these files.
 * - `types/`: the definitions of blocks, for PHP, and `types.d.ts`, for TypeScript.
 */

const { createHash } = require( 'crypto' );
const fs = require( 'fs' );
const path = require( 'path' );
const { gzipSync } = require( 'zlib' );
const { hoistActions } = require( './actions' );
const { addPrimitives, checkBlock, createTypes, findBlocks, showsInnerBlocks } = require( './blocks' );
const { Compiler, compileFiles } = require( './compiler' );
const { createPureFinder } = require( './lazy' );
const { loadLater } = require( './load-later' );
const { findPackage, isScript, loadRolldown, requireTool, resolveFrom } = require( './modules' );
const { serverVersions } = require( './server-versions' );

/** The hash and the CSS in the calls that `@wordpress/build` makes for each CSS module. */
const COMPONENT_STYLE = /\bregisterStyle(?:\$\d+)?\(\s*("[^"]*"),\s*("(?:[^"\\]|\\.)*")\s*\)/g;
const DIRECTIVE = /^\s*(?:(?:\/\/[^\n]*|\/\*[\s\S]*?\*\/|(['"])use strict\1;?)\s*)*(['"])use (client|server)\2/;
const SOURCE = /\.[cm]?[jt]sx?$/;
const SERVER = '@wordpress/react-server';
const PRIMITIVES = '@wordpress/block-primitives';
const primitivesDir = path.join( __dirname, 'primitives' );

/** Modules that PHP provides. `wordpress` has all PHP functions, and only works on the server. */
const PHP_MODULES = /^(react|react-dom|react-dom\/(client|server)|react\/compiler-runtime|react\/jsx-runtime|react\/jsx-dev-runtime|@wordpress\/(date|html-entities|i18n|react-server)|wordpress:clsx)$/;

/** Modules that the browser gets from scripts of WordPress: the name of the global variable, and the handle of the script. */
const BROWSER_MODULES = {
	[ SERVER ]: [ 'wp.reactServer', 'wp-react-server' ],
	react: [ 'React', 'react' ],
	'react-dom': [ 'ReactDOM', 'react-dom' ],
	'react-dom/client': [ 'ReactDOM', 'react-dom' ],
	'react/jsx-runtime': [ 'ReactJSXRuntime', 'react-jsx-runtime' ],
	'react/jsx-dev-runtime': [ 'ReactJSXRuntime', 'react-jsx-runtime' ],
};

/** What server components do not have. */
const BROWSER_ONLY = new Set( [ 'Component', 'PureComponent', 'createContext', 'useActionState', 'useContext', 'useDeferredValue', 'useEffect', 'useEffectEvent', 'useImperativeHandle', 'useInsertionEffect', 'useLayoutEffect', 'useOptimistic', 'useReducer', 'useRef', 'useState', 'useSyncExternalStore', 'useTransition' ] );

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
				throw new Error( `\`export *\` does not work in a module with "use client", "use server" or PHP functions. Name the exports in ${ path.relative( process.cwd(), file ) }.` );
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
	const [ postcss, modules ] = [ 'postcss', 'postcss-modules' ].map( requireTool );
	let names;
	const result = await postcss( [
		modules( {
			generateScopedName: ( name, source ) => `${ name }-${ hash( app, path.relative( base, source ) ) }`,
			getJSON: ( _, json ) => ( names = json ),
		} ),
	] ).process( css, { from: file, map: false } );
	return { css: result.css, names };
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
	return name && isScript( source ) ? [ `wp.${ camelCase( name ) }`, `wp-${ name }` ] : null;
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

/** Writes the files of a build. A site can use them meanwhile, so none is ever incomplete, and old ones go last. */
function replaceFiles( directory, files ) {
	for ( const [ file, content ] of files ) {
		const target = path.join( directory, file );
		fs.mkdirSync( path.dirname( target ), { recursive: true } );
		fs.writeFileSync( `${ target }~`, content );
		fs.renameSync( `${ target }~`, target );
	}
	const old = [ 'assets', 'client', 'types' ]
		.map( ( name ) => path.join( directory, name ) )
		.filter( fs.existsSync )
		.flatMap( ( name ) => fs.readdirSync( name, { recursive: true, withFileTypes: true } ).filter( ( file ) => file.isFile() ) )
		.map( ( file ) => path.join( file.parentPath, file.name ) );
	[ path.join( directory, 'client.php' ), ...old ].filter( ( file ) => ! files.has( path.relative( directory, file ).split( path.sep ).join( '/' ) ) ).forEach( ( file ) => fs.rmSync( file, { force: true } ) );
}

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

/** Changes when the file does. */
const getVersion = ( file ) => {
	const { mtimeMs, size } = fs.statSync( file, { throwIfNoEntry: false } ) ?? {};
	return `${ mtimeMs } ${ size }`;
};

/**
 * @param {Object}  options
 * @param {string}  options.entry  The file or the directory with the components.
 * @param {string}  options.out    The directory for the result.
 * @param {string}  options.name   The name of the app.
 * @param {boolean} options.minify
 * @param {?string} options.watch  The URL of `reload.js`, while someone works on the app.
 * @param {Map}     options.cache  Give the same one to each build of an app, to do again only what changed.
 */
async function build( { entry, out, name, minify = true, watch = null, cache = new Map() } ) {
	const [ { rolldown }, utils ] = await loadRolldown();
	entry = path.resolve( entry );
	out = path.resolve( out );
	if ( ! fs.existsSync( entry ) ) {
		throw new Error( `There is no ${ path.relative( process.cwd(), entry ) }.` );
	}
	const blocks = fs.statSync( entry ).isDirectory() ? findBlocks( entry ) : null;
	blocks?.forEach( ( block ) => ( block.uses = checkBlock( utils, block, PRIMITIVES, DIRECTIVE ) ) );
	const base = blocks ? entry : path.dirname( entry );
	const entryCode = blocks ? blocks.map( ( { file, exported } ) => `export { default as ${ exported } } from ${ js( file ) };\n` ).join( '' ) : `export { default } from ${ js( entry ) };`;
	let refreshes = false;
	const clients = new Map(); // By file: the id and the names of the exports.
	const actions = new Map(); // By file: the id and the names of the exports.
	const parts = new Map(); // The file and the name of components that PHP renders for the editor, by their id.
	const styles = new Map(); // By file.
	const importsOf = new Map(); // By file: the files that it imports, in the order of the code.
	const texts = new Map(); // By file: what `translations()` found.
	const editorTexts = [];
	const editorBlocks = ( blocks ?? [] ).filter( ( { isInEditor } ) => isInEditor );
	const files = new Set(); // Everything that the app is made of, for `watch.js`.
	const graph = new Map(); // What the modules of the server import.
	let hasPrimitives = false;
	const packageStyles = new Map(); // By file: the styles of packages that it imports, as handles or files.
	const clientFiles = new Map(); // What the bundles of client components have read: the version of each file.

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
				files.add( file );
				if ( side === 'client' || side === 'browser' ) {
					clientFiles.set( file, getVersion( file ) );
				}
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
				if ( side === 'browser' && code.includes( '@wordpress/i18n' ) ) {
					texts.set( file, translations( utils, file, code, moduleType ) );
				}
				if ( side === 'editor' && code.includes( '@wordpress/i18n' ) ) {
					editorTexts.push( ...translations( utils, file, code, moduleType ) );
				}
				if ( type === 'client' && hasPrimitives && blocks?.some( ( block ) => block.file === file ) && ( side === 'client' || side === 'browser' ) ) {
					return { code: `import { provide } from ${ js( path.join( primitivesDir, 'attributes.js' ) ) };\nimport Component from ${ js( file + '?original' ) };\nexport * from ${ js( file + '?original' ) };\nexport default provide( Component );`, moduleType: 'js' };
				}
				return { code, moduleType: moduleType === 'js' ? 'jsx' : moduleType };
			},
		},
		buildEnd() {
			const toFile = ( id ) => id.replace( /\?original$/, '' );
			for ( const id of this.getModuleIds() ) {
				const { importedIds, dynamicallyImportedIds } = this.getModuleInfo( id );
				if ( side === 'server' ) {
					graph.set( id, importedIds );
				}
				const imports = importsOf.get( toFile( id ) ) ?? new Set();
				[ ...importedIds, ...dynamicallyImportedIds ].forEach( ( imported ) => imports.add( toFile( imported ) ) );
				importsOf.set( toFile( id ), imports );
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

	/** Finds packages of WordPress that the app did not install itself, and the one that all of its blocks use for classes. */
	const wordpressPackages = {
		name: 'wordpress-packages',
		async resolveId( source, importer ) {
			if ( ( ! source.startsWith( '@wordpress/' ) && source !== 'clsx' ) || isPhpModule( source ) ) {
				return null;
			}
			const directory = source === 'clsx' ? null : findPackage( source.split( '/' ).slice( 0, 2 ).join( '/' ) );
			const style = directory && path.join( directory, 'build-style/style.css' );
			if ( directory && fs.existsSync( path.join( directory, 'src/style.scss' ) ) ) {
				const file = importer.replace( /\?original$/, '' );
				packageStyles.set( file, ( packageStyles.get( file ) ?? new Set() ).add( scriptOf( source ) ? `wp-${ source.slice( 11 ) }` : style ) );
			}
			// Blocks have `clsx` for their classes without installing it.
			return ( await this.resolve( source, importer, { skipSelf: true } ) ) ?? this.resolve( source.replace( /^@wordpress\/[^/]+$/, ( name ) => findPackage( name ) ?? name ), resolveFrom, { skipSelf: true } );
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

	/** `@wordpress/icons` only needs a few lines of these packages. As scripts, they would need three more. */
	const iconModules = {
		name: 'icon-modules',
		resolveId( source, importer ) {
			if ( source === '@wordpress/primitives' ) {
				return wordpressPackages.resolveId.call( this, source, importer );
			}
			return source === '@wordpress/element' && /\/(icons|primitives)\/(src|build-module)\//.test( importer ) ? { id: 'react', external: true } : null;
		},
	};

	/** The script for the editor is not a module, so it gets the others from global variables. */
	const editorScripts = new Set();
	const editorModules = {
		name: 'editor-modules',
		resolveId( source, importer ) {
			if ( source === SERVER && path.dirname( importer ) !== primitivesDir ) {
				return path.join( primitivesDir, 'react-server.editor.js' );
			}
			const script = scriptOf( source );
			if ( ! script ) {
				return null;
			}
			editorScripts.add( script[ 1 ] );
			return `\0global:${ script[ 0 ] }`;
		},
		load: ( id ) => ( id.startsWith( '\0global:' ) ? { code: `module.exports = window.${ id.slice( 8 ) };`, moduleType: 'js' } : null ),
	};

	const bundle = async ( side, options, output ) => {
		const build = await rolldown( {
			platform: 'browser',
			logLevel: 'warn',
			checks: { bundlerTimings: false }, // People cannot change how long our plugins take.
			tsconfig: false, // Its paths are for types.
			// This is what `boundaries()` is for.
			onLog: ( level, log, handle ) => log.code !== 'MODULE_LEVEL_DIRECTIVE' && handle( level, log ),
			...options,
			resolve: { conditionNames: side === 'server' ? [ 'react-server', 'import', 'module', 'default' ] : [ 'browser', 'import', 'module', 'default' ].slice( side === 'client' ? 1 : 0 ), mainFields: [ 'module', 'main' ] },
			transform: { jsx: { runtime: 'automatic' }, define: { 'process.env.NODE_ENV': '"production"', ...( side === 'browser' || side === 'editor' ? {} : { 'typeof window': '"undefined"', 'typeof document': '"undefined"' } ) } },
		} );
		try {
			return ( await build.generate( { format: 'esm', ...output } ) ).output;
		} finally {
			await build.close();
		}
	};
	const output = new Map();
	const write = ( file, content ) => output.set( file, content );

	// This comes first, because it finds the components that PHP has to render for the editor.
	let editor = null;
	if ( editorBlocks.length ) {
		const others = blocks.filter( ( { type, isInEditor } ) => type === 'component' && ! isInEditor ).map( ( { name: block } ) => block );
		const imports = editorBlocks.map( ( { file, controls }, index ) => `import b${ index } from ${ js( file ) };\n${ controls ? `import controls${ index } from ${ js( controls ) };\n` : '' }` );
		const items = editorBlocks.map( ( block, index ) => {
			let icon = null;
			if ( /^core\//.test( block.icon ) ) {
				icon = `icons.${ camelCase( block.icon.slice( 5 ) ) }`;
				imports.push( `import * as icons from '@wordpress/icons';\n` );
			} else if ( path.isAbsolute( block.icon ?? '' ) ) {
				files.add( block.icon );
				icon = `toIcon( ${ js( fs.readFileSync( block.icon, 'utf8' ) ) } )`;
			}
			return `[ ${ js( block.name ) }, b${ index }, { ...${ js( block.settings ) }${ icon ? `, icon: ${ icon }` : '' } }, ${ block.controls ? `controls${ index }` : null } ]`;
		} );
		const code = `import { register, toIcon } from ${ js( path.join( primitivesDir, 'editor.jsx' ) ) };\n${ [ ...new Set( imports ) ].join( '' ) }register( [ ${ items.join( ', ' ) } ], ${ js( others ) } );`;
		// A script, because it needs others that are not modules. One file keeps the contexts of blocks the same.
		const [ file ] = await bundle( 'editor', { input: '\0entry', plugins: [ onlyOnServer, editorModules, wordpressPackages, virtual( code ), boundaries( 'editor' ) ] }, { format: 'iife', minify, entryFileNames: 'editor-[hash].js', codeSplitting: false } );
		// PHP must not render what no block uses.
		[ ...parts.keys() ].filter( ( id ) => ! [ '"', "'", '`' ].some( ( quote ) => file.code.includes( quote + id + quote ) ) ).forEach( ( id ) => parts.delete( id ) );
		editor = {
			script: `assets/${ file.fileName }`,
			scripts: [ ...editorScripts ].sort(),
			blocks: editorBlocks.map( ( block ) => block.name ),
			// What PHP has to know to write their markup.
			replaces: editorBlocks.filter( ( { settings } ) => settings.replaceEdit ).map( ( block ) => block.name ),
			leaves: editorBlocks.filter( ( block ) => ! showsInnerBlocks( block.file ) ).map( ( block ) => block.name ),
			parts: Object.fromEntries( [ ...parts.keys() ].sort().map( ( id, index ) => [ id, `p${ index }` ] ) ),
			texts: [ ...new Set( editorTexts.map( js ) ) ].sort().map( ( text ) => JSON.parse( text ) ),
		};
		write( editor.script, file.code );
	}
	const partsCode = [ ...parts ].map( ( [ id, { file, exported } ] ) => `export { ${ exported } as ${ editor.parts[ id ] } } from ${ js( file ) };\n` ).join( '' );

	// Server functions can return elements, so that they can add client components, and the other way around.
	let server, client, browser, clientCode;

	/** The order in which files load is not always the same, but the result has to be. */
	const sortByFile = ( modules ) => {
		const sorted = [ ...modules ].sort( ( [ a ], [ b ] ) => ( a < b ? -1 : 1 ) );
		modules.clear();
		sorted.forEach( ( [ file, module ] ) => modules.set( file, module ) );
	};

	/**
	 * Returns the bundles of the client components from the cache, if no file in them has changed. They take most of
	 * the time, and most changes are somewhere else.
	 */
	const reuse = async ( key, create ) => {
		const maps = { styles, importsOf, texts, packageStyles };
		const known = cache.get( key );
		if ( known?.versions.every( ( [ file, version ] ) => version === getVersion( file ) ) ) {
			// What they have found out about their files.
			for ( const [ map, entries ] of Object.entries( known.found ) ) {
				entries.forEach( ( [ file, value ] ) => maps[ map ].set( file, value instanceof Set ? new Set( [ ...( maps[ map ].get( file ) ?? [] ), ...value ] ) : value ) );
			}
			known.actions.forEach( ( [ file, module ] ) => actions.set( file, module ) );
			known.versions.forEach( ( [ file ] ) => files.add( file ) );
			hasPrimitives ||= known.hasPrimitives;
			refreshes ||= known.refreshes;
			return known.result;
		}
		clientFiles.clear();
		const result = await create();
		const versions = [ ...clientFiles ].filter( ( [ file ] ) => path.isAbsolute( file ) );
		const found = Object.fromEntries( Object.entries( maps ).map( ( [ map, values ] ) => [ map, [ ...values ].filter( ( [ file ] ) => clientFiles.has( file ) ).map( ( [ file, value ] ) => [ file, value instanceof Set ? new Set( value ) : value ] ) ] ) );
		cache.set( key, { result, versions, found, actions: [ ...actions ], hasPrimitives, refreshes } );
		return result;
	};
	for ( let known = -1; known !== clients.size + actions.size + hasPrimitives;  ) {
		known = clients.size + actions.size + hasPrimitives;
		sortByFile( actions );
		const imports = [ ...actions.keys() ].map( ( file ) => `import ${ js( file ) };\n` ).join( '' );
		[ server ] = await bundle( 'server', {
			input: '\0entry',
			plugins: [ externalModules( ( id ) => id === 'wordpress' || isPhpModule( id ) ), wordpressPackages, virtual( imports + entryCode + partsCode ), boundaries( 'server' ) ],
		} );
		if ( ! clients.size ) {
			break;
		}
		sortByFile( clients );
		sortByFile( actions );
		[ ...clients.values() ].forEach( ( module, index ) => ( module.prefix = `c${ index }_` ) );
		[ client, browser, clientCode ] = await reuse( JSON.stringify( [ minify, hasPrimitives, ...clients, ...actions ] ), async () => {
			const input = Object.fromEntries( [ ...clients ].map( ( [ file, { prefix } ] ) => [ prefix + path.basename( file ).replace( SOURCE, '' ), file ] ) );
			const bundleClients = ( side, plugins, output ) => bundle( side, { input, preserveEntrySignatures: 'strict', plugins: [ loadLater, ...plugins, wordpressPackages, boundaries( side ) ] }, { chunkFileNames: 'chunk-[hash].js', ...output } );
			const pureFinder = createPureFinder();
			const [ forPhp, forBrowser ] = await Promise.all( [
				bundleClients( 'client', [ externalModules( isPhpModule ), serverVersions, pureFinder.plugin ], { entryFileNames: '[name].js' } ),
				bundleClients( 'browser', [ onlyOnServer, iconModules, externalModules( scriptOf ), globalVariables( utils ) ], { minify, entryFileNames: '[name]-[hash].js' } ),
			] );
			return [ forPhp, forBrowser, compileFiles( forPhp.map( ( file ) => ( { ...file, pure: pureFinder.find( file ) } ) ), `${ name }/client` ) ];
		} );
	}

	const [ needsBrowser ] = utils.parseSync( 'server.js', server.code ).module.staticImports.filter( ( { moduleRequest } ) => moduleRequest.value === 'react' ).flatMap( ( { entries } ) => entries.map( ( { importName } ) => importName.name ) ).filter( ( imported ) => BROWSER_ONLY.has( imported ) );
	if ( needsBrowser ) {
		const file = [ ...graph.keys() ].find( ( id ) => files.has( id ) && ! clients.has( id ) && ! id.includes( 'node_modules' ) && new RegExp( `\\b${ needsBrowser }\\b` ).test( fs.readFileSync( id, 'utf8' ) ) );
		throw new Error( `${ path.relative( process.cwd(), file ?? entry ) } uses \`${ needsBrowser }\`, which only works in the browser. Add \`'use client';\` as the first line of the file. To load less JavaScript, move what needs it to a component in another file.` );
	}

	const sameIds = Map.groupBy( [ ...clients, ...actions ], ( [ , { id } ] ) => id );
	for ( const [ first, second ] of sameIds.values() ) {
		if ( second ) {
			throw new Error( `${ path.relative( base, first[ 0 ] ) } and ${ path.relative( base, second[ 0 ] ) } need names that are more different, because both would be ${ first[ 1 ].id }.` );
		}
	}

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
	const modulesOf = ( chunks ) => sortedSet( chunks.flatMap( ( { moduleIds } ) => moduleIds ).map( ( id ) => id.replace( /\?original$/, '' ) ) );
	const stylesOf = ( modules, areFiles = false ) => sortedSet( modules.flatMap( ( id ) => [ ...( packageStyles.get( id ) ?? [] ) ] ).filter( ( style ) => path.isAbsolute( style ) === areFiles ) );

	const exportsOf = ( type ) => ( blocks ?? [] ).filter( ( block ) => block.type === type ).map( ( block ) => [ block.name, block.exported ] );
	const manifest = { format: 2, name, blocks: Object.fromEntries( exportsOf( 'component' ) ), filters: exportsOf( 'filter' ), refresh: refreshes, clients: {}, actions: [ name, ...[ ...actions.values() ].map( ( { id } ) => id ) ], styles: stylesOf( modulesOf( [ server ] ).filter( ( file ) => ! clients.has( file ) ) ), style: null, texts: [], editor, types: [], ...( watch && { watch } ) };
	const allTexts = new Map();
	if ( clients.size ) {
		clientCode.forEach( ( { file, code } ) => write( `client/${ file }`, code ) );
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
		return found;
	};
	/** Returns the files in the order in which their code runs: what a file imports comes before it. */
	const runOrder = ( file = '\0entry', found = new Set(), order = [] ) => {
		if ( ! found.has( file ) ) {
			found.add( file );
			importsOf.get( file )?.forEach( ( imported ) => runOrder( imported, found, order ) );
			order.push( file );
		}
		return order;
	};
	const componentCode = new Map( ( client ?? [] ).flatMap( ( { modules = {} } ) => Object.entries( modules ).map( ( [ id, { code } ] ) => [ id.replace( /\?original$/, '' ), code ?? '' ] ) ) );
	// WordPress does not have the styles of all packages. The app comes later, so that it can change them.
	const bundledStyles = stylesOf( modulesOf( [ server, ...( browser ?? [] ) ] ), true );
	// Packages such as `@wordpress/ui` add their styles when their code runs. A big app has them in its file, so that
	// browsers keep them. PHP prints those that a block needs. They care for right-to-left languages themselves.
	const componentStyles = new Map( blocks ? [] : runOrder().flatMap( ( id ) => [ ...( componentCode.get( id ) ?? '' ).matchAll( COMPONENT_STYLE ) ] ).map( ( [ , id, css ] ) => [ JSON.parse( id ), JSON.parse( css ).replace( '@charset "UTF-8";', '' ) ] ) );
	const clientList = Object.values( manifest.clients );
	if ( componentStyles.size && clientList.length && clientList.every( ( item ) => item.styles.includes( 'wp-components' ) ) ) {
		const componentsScript = path.join( __dirname, '../../../gutenberg/build/scripts/components/index.js' );
		if ( fs.existsSync( componentsScript ) ) {
			for ( const match of fs.readFileSync( componentsScript, 'utf8' ).matchAll( COMPONENT_STYLE ) ) {
				componentStyles.delete( JSON.parse( match[ 1 ] ) );
			}
		}
	}
	manifest.hashes = [ ...componentStyles.keys() ];
	if ( styles.size || bundledStyles.length || componentStyles.size ) {
		const css = [ '/*rtl:begin:ignore*/', ...componentStyles.values(), '/*rtl:end:ignore*/', ...bundledStyles.map( ( file ) => fs.readFileSync( file, 'utf8' ) ), ...[ ...sortStyles( '\0entry' ) ].flatMap( ( file ) => styles.get( file ) ?? [] ) ].join( '\n' );
		manifest.style = `assets/style-${ hash( css ) }.css`;
		const [ postcss, cssnano ] = [ 'postcss', 'cssnano' ].map( requireTool );
		const save = async ( file, text ) => write( file, minify ? ( await postcss( [ cssnano() ] ).process( text, { from: undefined } ) ).css : text );
		// Comments such as `rtl:ignore` have to be there until the styles for right-to-left languages are done.
		await Promise.all( [ save( manifest.style, css ), save( manifest.style.replace( '.css', '-rtl.css' ), require( 'rtlcss' ).process( css ) ) ] );
	}
	for ( const { metadata, source, uses } of ( blocks ?? [] ).filter( ( { type, metadata } ) => type === 'component' && metadata.title ) ) {
		const directory = path.join( out, 'types', metadata.name );
		manifest.types.push( `types/${ metadata.name }` );
		// What people edit in place is content, which they can also change where the design is locked.
		for ( const [ attribute, { primitive } ] of Object.entries( uses ) ) {
			if ( primitive !== 'Query' && primitive !== 'Pagination' ) {
				metadata.attributes[ attribute ].role ??= 'content';
			}
		}
		addPrimitives( ( metadata.attributes ??= {} ), uses );
		// Other files are still next to the original.
		const toRelative = ( key, value ) => ( typeof value === 'string' && value.startsWith( 'file:' ) ? `file:${ path.relative( directory, path.resolve( path.dirname( source ), value.slice( 5 ) ) ) }` : value );
		write( `types/${ metadata.name }/block.json`, JSON.stringify( metadata, toRelative, '\t' ) + '\n' );
	}
	if ( blocks ) {
		write( 'types.d.ts', createTypes( blocks.filter( ( { type } ) => type === 'component' ) ) );
	}
	write( 'index.php', `<?php\n// This file is generated. Do not edit it.\nreturn ${ php( manifest ) };\n` );
	replaceFiles( out, output );

	/** Returns the size of what the browser loads at most for a module and everything that it imports. */
	const getSize = ( file ) => {
		const chunks = new Set();
		const add = ( fileName ) => {
			const chunk = browser.find( ( item ) => item.fileName === fileName );
			if ( chunk && ! chunks.has( chunk ) ) {
				chunks.add( chunk );
				chunk.imports.forEach( add );
			}
		};
		const seen = new Set();
		const visit = ( id ) => {
			if ( ! seen.has( id ) ) {
				seen.add( id );
				if ( clients.has( id ) ) {
					add( manifest.clients[ clients.get( id ).id ].assets[ 0 ].replace( 'assets/', '' ) );
				}
				( graph.get( id ) ?? [] ).forEach( visit );
			}
		};
		visit( file );
		return [ ...chunks ].reduce( ( size, { code } ) => size + gzipSync( code ).length, 0 );
	};
	return {
		blocks: blocks ?? [],
		files: [ ...files ].filter( ( file ) => ! file.includes( 'node_modules' ) && ! file.startsWith( primitivesDir ) ),
		manifest,
		sizes: Object.fromEntries( blocks ? blocks.map( ( { name: block, file } ) => [ block, getSize( file ) ] ) : [ [ name, getSize( entry ) ] ] ),
	};
}

/** Tells how much JavaScript the visitors of the site load at most. */
function report( { sizes } ) {
	const width = Math.max( ...Object.keys( sizes ).map( ( { length } ) => length ) );
	return Object.entries( sizes )
		.map( ( [ name, size ] ) => `  ${ name.padEnd( width ) }  ${ size ? `React and ${ ( size / 1024 ).toFixed( 1 ) } KB of JavaScript` : 'no JavaScript' }` )
		.join( '\n' );
}

module.exports = { build, externalModules, report };

if ( require.main === module ) {
	const { positionals, values } = require( 'util' ).parseArgs( {
		allowPositionals: true,
		options: { out: { type: 'string' }, name: { type: 'string' }, 'no-minify': { type: 'boolean' }, watch: { type: 'boolean' } },
	} );
	if ( positionals.length !== 1 || ! values.out || ! /^[a-z0-9-]+\/[a-z0-9-]+$/.test( values.name ?? '' ) ) {
		console.error( 'Usage: build.js <file or directory> --out <directory> --name <plugin>/<app> [--watch] [--no-minify]' );
		process.exit( 1 );
	}
	const options = { entry: positionals[ 0 ], out: values.out, name: values.name, minify: ! values[ 'no-minify' ] };
	if ( values.watch ) {
		require( './watch' ).watch( options );
	} else {
		build( options ).then(
			( result ) => console.log( `Built ${ values.name }. On the site, visitors load:\n${ report( result ) }` ),
			( error ) => {
				console.error( error.message );
				process.exit( 1 );
			}
		);
	}
}
