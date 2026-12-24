/**
 * Runs the official tests of the web platform, https://github.com/web-platform-tests/wpt, with the PHP that the compiler
 * makes.
 *
 *     WPT=path/to/wpt npm run test:wpt [-- pattern]
 *
 * It runs the tests that need no document and no Python, and counts every test in a file. `pattern` is a regular
 * expression for the paths of files, and `FAILURES=20` lists the most common failures. Nothing in CI needs this. It
 * shows what is missing, and what a change breaks.
 */

import { spawn } from 'node:child_process';
import fs from 'node:fs';
import http from 'node:http';
import { createRequire } from 'node:module';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const { Compiler } = createRequire( import.meta.url )( '../../tools/slopfork/react/compiler.js' );
const here = path.dirname( fileURLToPath( import.meta.url ) );
const suite = path.resolve( process.env.WPT ?? 'wpt' );
const php = [ ...( process.env.PHP ?? 'php' ).split( ' ' ), '-d', 'memory_limit=1G', '-d', 'error_reporting=-1', '-d', 'display_errors=0', '-d', 'log_errors=0' ];

const DIRECTORIES = [ 'FileAPI/blob', 'FileAPI/file', 'compression', 'dom/abort', 'dom/events', 'encoding', 'fetch/api/headers', 'fetch/api/request', 'fetch/api/response', 'html/webappapis/atob', 'html/webappapis/structured-clone', 'streams', 'url', 'webidl/ecmascript-binding/es-exceptions', 'webmessaging/message-channels' ];

/** What needs a browser, a server that runs Python, or workers. */
const SKIPPED = {
	paths: /tentative|garbage-collection|video-frame|idlharness|worker|crossorigin|request-cache|request-bad-port|send-file-formdata|transfer-source-port|forbidden-method/,
	code: /\.py\b|\bcreateRealm|\bnew Worker\(/,
};

if ( ! fs.existsSync( path.join( suite, 'resources/testharness.js' ) ) ) {
	throw new Error( `There are no tests in ${ suite }. Clone them, and set WPT to their path.` );
}

const pattern = new RegExp( process.argv[ 2 ] ?? '.' );
const files = DIRECTORIES.flatMap( ( directory ) => fs.readdirSync( path.join( suite, directory ), { recursive: true } ).map( ( file ) => `${ directory }/${ file }` ) )
	.filter( ( file ) => file.endsWith( '.any.js' ) && pattern.test( file ) && ! SKIPPED.paths.test( file ) )
	.sort();

// The files that tests load.
const server = http.createServer( ( request, response ) => {
	const file = path.join( suite, path.normalize( new URL( request.url, 'http://localhost' ).pathname ) );
	fs.readFile( file, ( error, content ) => response.writeHead( error ? 404 : 200, { 'Content-Type': file.endsWith( '.json' ) ? 'application/json' : 'text/plain' } ).end( content ) );
} );
await new Promise( ( resolve ) => server.listen( 0, '127.0.0.1', resolve ) );
const origin = `http://127.0.0.1:${ server.address().port }`;

const directory = fs.mkdtempSync( path.join( os.tmpdir(), 'wpt-' ) );
const compile = ( name, code ) => {
	const file = path.join( directory, `${ name }.php` );
	fs.writeFileSync( file, new Compiler( code, { name } ).compile() );
	return file;
};
const harness = compile( 'harness', fs.readFileSync( path.join( suite, 'resources/testharness.js' ), 'utf8' ) );

const failures = {};
const groups = {};
const count = ( file, passed, message, name = '' ) => {
	const group = ( groups[ file.split( '/' ).slice( 0, -1 ).join( '/' ) ] ??= { pass: 0, fail: 0 } );
	group[ passed ? 'pass' : 'fail' ]++;
	if ( ! passed ) {
		( failures[ ( message ?? '' ).replace( /"[^"]*"/g, '""' ).replace( /\d+/g, '0' ).replace( /\n/g, ' ' ).slice( 0, 140 ) ] ??= [] ).push( `${ file }: ${ name }` );
	}
};

const tests = [];
let skipped = 0;
files.forEach( ( file, index ) => {
	const source = fs.readFileSync( path.join( suite, file ), 'utf8' );
	const scripts = [ ...source.matchAll( /^\/\/ META: script=(.*)$/gm ) ].map( ( [ , script ] ) => fs.readFileSync( path.join( suite, script.startsWith( '/' ) ? '' : path.dirname( file ), script ), 'utf8' ) );
	if ( [ source, ...scripts ].some( ( code ) => SKIPPED.code.test( code ) ) ) {
		skipped++;
		return;
	}
	try {
		tests.push( { file, url: `${ origin }/${ file }`, compiled: compile( `test-${ index }`, [ ...scripts, source ].join( '\n;' ) ) } );
	} catch ( error ) {
		count( file, false, `Compiler: ${ error.message.split( '\n' )[ 0 ] }` );
	}
} );

const processes = Math.max( 1, Math.min( tests.length, os.availableParallelism() - 2 ) );
await Promise.all(
	Array.from( { length: processes }, ( _, index ) => {
		const list = path.join( directory, `${ index }.json` );
		fs.writeFileSync( list, JSON.stringify( tests.filter( ( test, position ) => position % processes === index ) ) );
		const child = spawn( php[ 0 ], [ ...php.slice( 1 ), path.join( here, 'hosts/wpt.php' ), harness, list ], { stdio: [ 'ignore', 'pipe', 'inherit' ] } );
		let output = '';
		child.stdout.on( 'data', ( data ) => ( output += data ) );
		return new Promise( ( resolve ) =>
			child.on( 'close', () => {
				output
					.split( '\n' )
					.filter( Boolean )
					.map( ( line ) => JSON.parse( line ) )
					.forEach( ( { file, results } ) => results.forEach( ( { name, passed, message } ) => count( file, passed, message, name ) ) );
				resolve();
			} )
		);
	} )
);
server.close();
fs.rmSync( directory, { recursive: true } );

const sum = ( status ) => Object.values( groups ).reduce( ( total, group ) => total + group[ status ], 0 );
for ( const [ name, { pass, fail } ] of Object.entries( groups ).sort( ( a, b ) => b[ 1 ].fail - a[ 1 ].fail ) ) {
	console.log( `${ String( fail ).padStart( 5 ) } of ${ String( pass + fail ).padEnd( 5 ) } fail  ${ name }` );
}
const reasons = Object.entries( failures ).sort( ( a, b ) => b[ 1 ].length - a[ 1 ].length );
for ( const [ reason, names ] of reasons.slice( 0, Number( process.env.FAILURES ?? 0 ) ) ) {
	console.log( `\n${ names.length } × ${ reason }\n  ${ names.slice( 0, 3 ).join( '\n  ' ) }` );
}
console.log( `\n${ sum( 'pass' ) } pass, ${ sum( 'fail' ) } fail (${ ( ( 100 * sum( 'pass' ) ) / ( sum( 'pass' ) + sum( 'fail' ) ) ).toFixed( 2 ) } %) in ${ files.length - skipped } files, ${ skipped } files skipped.` );
