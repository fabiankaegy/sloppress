/**
 * Compares the React server renderer in PHP with React itself.
 *
 *     npm run test:react [-- language fetch web modules fizz versions lazy flight forms build reply]
 *
 * The same code runs in Node.js with the packages of React, and as PHP that the compiler makes of it.
 * Delays in the cases are five times as long, so that a busy computer does not change their order.
 * `ONLY` is a pattern for the names of cases, and `PHP` is the command for PHP.
 */

import { spawn } from 'node:child_process';
import fs from 'node:fs';
import { createRequire } from 'node:module';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { start } from './fetch/server.mjs';
import { rolldown } from '../../gutenberg/packages/wp-build/node_modules/rolldown/dist/index.mjs';

const require = createRequire( import.meta.url );
const { build: buildApp, externalModules } = require( '../../tools/slopfork/react/build.js' );
const { compileStreams, target } = require( '../../tools/slopfork/react/build-web.js' );
const { Compiler, compileFiles } = require( '../../tools/slopfork/react/compiler.js' );
const { createPureFinder } = require( '../../tools/slopfork/react/lazy.js' );
const { serverVersionFiles, serverVersions, usedServerVersions } = require( '../../tools/slopfork/react/server-versions/index.js' );
const here = path.dirname( fileURLToPath( import.meta.url ) );
const out = path.join( here, 'out' );
const only = new RegExp( process.env.ONLY ?? '' );
const php = [ ...( process.env.PHP ?? 'php' ).split( ' ' ), '-d', 'memory_limit=1G', '-d', 'error_reporting=-1', '-d', 'display_errors=stderr' ];

/** Differences that cannot or do not have to be the same. */
const KNOWN = {
	'fizz/rendersInside string': 'React cannot use renderToString() inside of itself.',
	'fizz/rendersInside static': 'React cannot use renderToString() inside of itself.',
	'flight/lateValue html': 'The case shows the internals of a lazy component.',
	'flight/promiseCycle html': 'React overflows its stack.',
	'flight/fails html': 'React drops values that nothing read before the error.',
	'flight/refusesValue html': 'React drops values that nothing read before the error.',
	'flight/locked errors': 'Node.js has another message.',
	'flight/actions html': 'React retries the component, which changes the numbers of the fields.',
};

const problems = [];
const known = [];
let checks = 0;

function compare( name, expected, actual ) {
	checks++;
	if ( expected === actual ) {
		return;
	}
	if ( KNOWN[ name ] ) {
		known.push( name );
		return;
	}
	let index = 0;
	while ( index < ( expected?.length ?? 0 ) && expected[ index ] === actual?.[ index ] ) {
		index++;
	}
	const excerpt = ( text ) => JSON.stringify( text?.slice( Math.max( 0, index - 80 ), index + 200 ) );
	problems.push( `${ name } is different at ${ index }\n  React: ${ excerpt( expected ) }\n  PHP:   ${ excerpt( actual ) }` );
}

function compareLines( name, expected, actual ) {
	const lines = actual.split( '\n' );
	expected.split( '\n' ).forEach( ( line, index ) => compare( `${ name } line ${ index + 1 }`, line, lines[ index ] ) );
}

/** Runs a script, and returns its output. Its errors are problems. */
function run( command, ...args ) {
	return new Promise( ( resolve ) => {
		const child = spawn( command[ 0 ], [ ...command.slice( 1 ), ...args ], { env: { ...process.env, NODE_ENV: 'production', TZ: 'UTC' }, timeout: 60_000 } );
		let stdout = '';
		let stderr = '';
		child.stdout.on( 'data', ( data ) => ( stdout += data ) );
		child.stderr.on( 'data', ( data ) => ( stderr += data ) );
		child.on( 'close', ( code ) => {
			if ( code || stderr.trim() ) {
				problems.push( `${ [ command[ 0 ], ...args ].map( ( arg ) => path.basename( arg ) ).join( ' ' ) } ended with ${ code }\n${ stderr.slice( 0, 2000 ) }` );
			}
			resolve( stdout );
		} );
	} );
}

const node = ( host, ...args ) => run( [ process.execPath ], path.join( here, 'hosts', host ), ...args );
const phpHost = ( host, ...args ) => run( php, path.join( here, 'hosts', host ), ...args );

/** Reads the cases that a script printed, one on each line. */
function read( output ) {
	const cases = output
		.split( '\n' )
		.filter( Boolean )
		.map( ( line ) => JSON.parse( line ) );
	return Object.fromEntries( cases.filter( ( { name } ) => only.test( name ) ).map( ( result ) => [ result.name, result ] ) );
}

/** Writes a module for Node.js and as PHP. */
async function build( file, define = {} ) {
	const bundle = await rolldown( {
		input: path.join( here, file ),
		plugins: [ externalModules( ( id ) => /^(react|react-dom)($|\/)|^@wordpress\/(date|react-server)$/.test( id ) ) ],
		platform: 'neutral',
		transform: { jsx: { runtime: 'automatic' }, define: { 'process.env.NODE_ENV': '"production"', ...define } },
		logLevel: 'silent',
	} );
	const { output } = await bundle.generate( { format: 'esm' } );
	const code = output[ 0 ].code;
	const name = file.replace( /\.\w+$/, '' ).replace( '/', '-' );
	const files = { js: path.join( out, `${ name }.mjs` ), php: path.join( out, `${ name }.php` ), name };
	fs.writeFileSync( files.js, code.replace( '"@wordpress/react-server"', '"../hosts/react-server.mjs"' ).replace( '"@wordpress/date"', '"./packages/date.mjs"' ) );
	fs.writeFileSync( files.php, new Compiler( code, { name } ).compile() );
	return files;
}

/** Bundles the packages of WordPress that PHP has its own version of. */
async function buildPackages() {
	const source = ( name ) => path.join( here, '../../gutenberg/packages', name, 'src/index.ts' );
	const bundle = await rolldown( {
		input: { date: source( 'date' ) },
		plugins: [ { name: 'packages', resolveId: ( id ) => ( id.startsWith( '@wordpress/' ) ? source( id.slice( 11 ) ) : null ) } ],
		platform: 'node',
		logLevel: 'silent',
	} );
	await bundle.write( { format: 'esm', dir: path.join( out, 'packages' ), entryFileNames: '[name].mjs' } );
}

const fixtures = ( directory ) =>
	fs
		.readdirSync( path.join( here, directory ) )
		.map( ( file ) => `${ directory }/${ file }` )
		.sort();

const suites = {
	/** What JavaScript prints. */
	async language() {
		await Promise.all(
			fixtures( 'language' ).map( async ( file ) => {
				const files = await build( file );
				compareLines( file, ...( await Promise.all( [ run( [ process.execPath ], files.js ), phpHost( 'language.php', files.php ) ] ) ) );
			} )
		);
	},

	/** The responses to requests. */
	async fetch() {
		const { port, stop } = await start();
		const files = await build( 'fetch/cases.mjs', { PORT: String( port ) } );
		// One after the other, because the server waits for what one client does.
		const expected = await run( [ process.execPath ], files.js );
		const actual = await phpHost( 'language.php', files.php );
		stop();
		compareLines( 'fetch', expected, actual );
	},

	/** Whether the compiled streams are from the current compiler and polyfill. */
	async web() {
		compare( 'web/streams', await compileStreams(), fs.readFileSync( target, 'utf8' ) );
	},

	/** What several files print that import each other. */
	async modules() {
		const bundle = await rolldown( { input: { first: path.join( here, 'modules/first.mjs' ), second: path.join( here, 'modules/second.mjs' ) }, preserveEntrySignatures: 'strict', platform: 'neutral', logLevel: 'silent' } );
		const { output } = await bundle.write( { format: 'esm', dir: path.join( out, 'modules' ), entryFileNames: '[name].js' } );
		fs.writeFileSync( path.join( out, 'modules/package.json' ), '{"type":"module"}' );
		compileFiles( output, 'modules' ).forEach( ( { file, code } ) => fs.writeFileSync( path.join( out, 'modules', file ), code ) );
		for ( const name of [ 'first', 'second' ] ) {
			const file = path.join( out, 'modules', name );
			const [ expected, actual ] = await Promise.all( [ run( [ process.execPath ], `${ file }.js` ), phpHost( 'language.php', `${ file }.php` ) ] );
			compare( `modules/${ name }`, expected, actual );
		}
	},

	/** The HTML of components, all at once and as a stream, and their errors. */
	async fizz() {
		await Promise.all(
			fixtures( 'fizz' ).map( async ( file ) => {
				const files = await build( file );
				const [ expected, actual ] = ( await Promise.all( [ node( 'fizz.mjs', files.js ), phpHost( 'fizz.php', files.php ) ] ) ).map( read );
				for ( const name in expected ) {
					for ( const part of [ 'all', 'stream', 'string', 'static', 'errors' ] ) {
						compare( `fizz/${ name } ${ part }`, expected[ name ][ part ], actual[ name ]?.[ part ] );
					}
				}
			} )
		);
	},

	/** Whether the modules that have a version for PHP render the same as the originals do in Node.js. */
	async versions() {
		usedServerVersions.clear();
		const bundle = async ( file, plugins ) => {
			const build = await rolldown( {
				input: path.join( here, file ),
				plugins: [
					externalModules( ( id ) => /^(react|react-dom)($|\/)|^wordpress:/.test( id ) ),
					...plugins,
					{
						name: 'packages',
						resolveId( id, importer ) {
							const name = importer?.startsWith( here ) && id.match( /^@?(wordpress|base-ui|clsx)(\/|$)/ )?.[ 1 ];
							return name ? this.resolve( id, path.join( here, '../../gutenberg/packages', name === 'base-ui' ? 'ui' : 'dataviews', 'package.json' ), { skipSelf: true } ) : null;
						},
					},
				],
				resolve: { conditionNames: [ 'import', 'module', 'default' ], mainFields: [ 'module', 'main' ] },
				transform: { jsx: { runtime: 'automatic' }, define: { 'process.env.NODE_ENV': '"production"', 'typeof window': '"undefined"', 'typeof document': '"undefined"' } },
				logLevel: 'silent',
			} );
			return ( await build.generate( { format: 'esm', codeSplitting: false } ) ).output[ 0 ].code;
		};
		await Promise.all(
			fixtures( 'versions' ).map( async ( file ) => {
				const [ original, version ] = await Promise.all( [ bundle( file, [] ), bundle( file, [ serverVersions ] ) ] );
				const name = file.replace( /\.\w+$/, '' ).replace( '/', '-' );
				const target = path.join( out, name );
				fs.writeFileSync( `${ target }.mjs`, original );
				fs.writeFileSync( `${ target }.php`, new Compiler( version, { name } ).compile() );
				const [ expected, actual ] = ( await Promise.all( [ node( 'fizz.mjs', `${ target }.mjs` ), phpHost( 'fizz.php', `${ target }.php` ) ] ) ).map( read );
				for ( const name in expected ) {
					compare( `versions/${ name }`, expected[ name ].all, actual[ name ]?.all );
				}
			} )
		);
		if ( ! process.env.ONLY ) {
			const unused = serverVersionFiles.filter( ( file ) => ! usedServerVersions.has( file ) );
			compare( 'versions/all-used', '', unused.join( '\n' ) );
		}
	},

	/** Code that PHP only runs when something needs it. */
	async lazy() {
		const pure = createPureFinder();
		const bundle = await rolldown( { input: path.join( here, 'lazy/cases.mjs' ), plugins: [ pure.plugin ], platform: 'neutral', logLevel: 'silent' } );
		const { output } = await bundle.generate( { format: 'esm' } );
		const target = path.join( out, 'lazy' );
		fs.writeFileSync( `${ target }.mjs`, output[ 0 ].code );
		fs.writeFileSync( `${ target }.php`, new Compiler( output[ 0 ].code, { name: 'lazy', pure: pure.find( output[ 0 ] ) } ).compile() );
		compareLines( 'lazy', ...( await Promise.all( [ run( [ process.execPath ], `${ target }.mjs` ), phpHost( 'language.php', `${ target }.php` ) ] ) ) );
	},

	/** The rows of server components, and the HTML that the clients of React and PHP make of them. */
	async flight() {
		const clients = await build( 'flight/clients.jsx' );
		await Promise.all(
			fixtures( 'flight' )
				.filter( ( file ) => file !== 'flight/clients.jsx' )
				.map( async ( file ) => {
					const files = await build( file );
					const outputs = await Promise.all( [
						run( [ process.execPath, '--conditions=react-server' ], path.join( here, 'hosts/flight.mjs' ), files.js ),
						phpHost( 'flight.php', files.php, clients.php ),
					] );
					const rows = outputs.map( ( output, index ) => {
						const target = path.join( out, `${ files.name }.${ index ? 'php' : 'react' }.jsonl` );
						fs.writeFileSync( target, output );
						return target;
					} );
					const [ react, both, reverse ] = (
						await Promise.all( [ node( 'flight-client.mjs', clients.js, rows[ 0 ] ), node( 'flight-client.mjs', clients.js, rows[ 1 ] ), phpHost( 'flight-client.php', clients.php, rows[ 1 ] ) ] )
					).map( read );
					const [ expected, actual ] = outputs.map( read );
					for ( const name in expected ) {
						// PHP does not wait for promises that are ready, so it needs fewer rows.
						if ( file !== 'flight/async.jsx' ) {
							compare( `flight/${ name } rows`, expected[ name ].rows, actual[ name ]?.rows );
						}
						compare( `flight/${ name } errors`, expected[ name ].errors, actual[ name ]?.errors );
						compare( `flight/${ name } html`, react[ name ]?.html, both[ name ]?.html );
						compare( `flight/${ name } html`, react[ name ]?.html, reverse[ name ]?.html );
					}
				} )
		);
	},

	/** The controls of the forms in the admin. The browser continues with the HTML of PHP, so it has to be the same. */
	async forms() {
		const packages = path.join( here, '../../gutenberg/packages' );
		const bundle = async ( external ) =>
			rolldown( {
				input: path.join( here, 'forms/fields.jsx' ),
				preserveEntrySignatures: 'strict',
				plugins: [
					externalModules( ( id ) => external.test( id ) ),
					{ name: 'styles', load: ( id ) => ( id.endsWith( '.css' ) ? { code: 'export default {}', moduleType: 'js' } : null ) },
					{
						name: 'packages',
						async resolveId( id, importer ) {
							return id.startsWith( '@wordpress/' ) ? ( await this.resolve( id, importer, { skipSelf: true } ) ) ?? this.resolve( path.join( packages, id.slice( 11 ) ), importer, { skipSelf: true } ) : null;
						},
					},
				],
				platform: 'browser',
				resolve: { conditionNames: [ 'import', 'module', 'default' ], mainFields: [ 'module', 'main' ] },
				transform: { jsx: { runtime: 'automatic' }, define: { 'process.env.NODE_ENV': '"production"', 'typeof window': '"undefined"', 'typeof document': '"undefined"' } },
				logLevel: 'silent',
			} );
		const directory = path.join( out, 'forms' );
		const [ forNode, forPhp ] = await Promise.all( [ bundle( /^(react|react-dom)($|\/)/ ), bundle( /^(react|react-dom)($|\/)|^@wordpress\/(date|react-server)$/ ) ] );
		await forNode.write( { format: 'esm', file: path.join( directory, 'fields.mjs' ), codeSplitting: false } );
		const { output } = await forPhp.generate( { format: 'esm', entryFileNames: 'fields.js', chunkFileNames: 'chunk-[hash].js' } );
		compileFiles( output, 'forms' ).forEach( ( { file, code } ) => fs.writeFileSync( path.join( directory, file ), code ) );
		const settings = path.join( directory, 'settings.json' );
		fs.writeFileSync( settings, JSON.stringify( ( await import( path.join( out, 'packages/date.mjs' ) ) ).getSettings() ) );

		const [ expected, actual ] = ( await Promise.all( [ node( 'forms.mjs', path.join( directory, 'fields.mjs' ) ), phpHost( 'forms.php', path.join( directory, 'fields.php' ), settings ) ] ) ).map( read );
		for ( const name in expected ) {
			compare( `forms/${ name }`, expected[ name ].html, actual[ name ]?.html );
		}
	},

	/** What a build says that each client module needs. */
	async build() {
		const needs = async ( entry ) => {
			const directory = path.join( out, `build-${ entry }` );
			await buildApp( { entry: path.join( here, `build/${ entry }.jsx` ), out: directory, name: `test/${ entry }` } );
			const app = JSON.parse( await run( php, path.join( here, 'hosts/manifest.php' ), directory ) );
			const clients = Object.entries( app.clients ).map( ( [ id, { scripts, styles, texts } ] ) => [ id.split( '/' ).pop(), { scripts, styles, texts: texts.map( ( index ) => app.texts[ index ][ 1 ] ) } ] );
			const [ css, rtl ] = app.style ? [ app.style, app.style.replace( '.css', '-rtl.css' ) ].map( ( file ) => fs.readFileSync( path.join( directory, file ), 'utf8' ) ) : [ '', '' ];
			return { styles: app.styles, css, rtl, ...Object.fromEntries( clients ) };
		};
		const button = { scripts: [ 'wp-components' ], styles: [ 'wp-components' ], texts: [] };
		const counter = { scripts: [ 'react', 'react-jsx-runtime', 'wp-i18n' ], styles: [], texts: [ 'Add', 'Later' ] };
		const [ separate, returned, styled, order ] = await Promise.all( [ needs( 'separate' ), needs( 'returned' ), needs( 'styled' ), needs( 'order' ) ] );
		compare( 'build/separate', JSON.stringify( { styles: [], css: '', rtl: '', button, counter } ), JSON.stringify( separate ) );
		compare( 'build/returned', JSON.stringify( { styles: [], css: '', rtl: '', counter } ), JSON.stringify( returned ) );
		const refused = await buildApp( { entry: path.join( here, 'build/same.jsx' ), out: path.join( out, 'build-same' ), name: 'test/same' } ).catch( ( { message } ) => message );
		compare( 'build/same', 'same/part.js and same/part.jsx need names that are more different, because both would be test/same/same/part.', refused );
		// The last import wins, even if its file loads first.
		compare( 'build/order', 'red blue', order.css.match( /red|blue/g ).join( ' ' ) );
		// WordPress does not have the styles of this package.
		compare( 'build/styled', 'true', String( styled.css.includes( '.interface-' ) && ! styled.styled.styles.includes( 'wp-interface' ) ) );
		compare( 'build/styled css', '.styled{margin-left:1px;padding-left:2px}', styled.css.slice( styled.css.indexOf( '.styled{' ) ) );
		compare( 'build/styled rtl', '.styled{margin-right:1px;padding-left:2px}', styled.rtl.slice( styled.rtl.indexOf( '.styled{' ) ) );
	},

	/** The arguments of server functions, and what PHP has to refuse. */
	async reply() {
		const file = path.join( out, 'reply.json' );
		fs.writeFileSync( file, await node( 'reply.mjs' ) );
		const cases = JSON.parse( fs.readFileSync( file, 'utf8' ) );
		const results = JSON.parse( await phpHost( 'reply.php', file ) );
		for ( const [ name, { expected, isOnce } ] of Object.entries( cases ) ) {
			compare( `reply/${ name }`, expected, results.decoded[ name ] );
			if ( ! isOnce ) {
				compare( `reply/${ name } again`, expected, results.again[ name ] );
			}
		}
		for ( const [ name, result ] of Object.entries( results.attacks ) ) {
			compare( `reply/${ name }`, 'refused', result );
		}
	},
};

const names = process.argv.slice( 2 );
fs.rmSync( out, { recursive: true, force: true } );
fs.mkdirSync( out );
await buildPackages();
await Promise.all( Object.keys( suites ).map( ( name ) => ( names.length && ! names.includes( name ) ? null : suites[ name ]() ) ) );

console.log( problems.slice( 0, 20 ).join( '\n\n' ) );
known.forEach( ( name ) => console.log( `Known: ${ name }. ${ KNOWN[ name ] }` ) );
console.log( `${ checks } checks, ${ problems.length } problems.` );
process.exit( problems.length || ! checks ? 1 : 0 );
