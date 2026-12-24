/**
 * Runs the official tests of JavaScript, https://github.com/tc39/test262, with the PHP that the compiler makes.
 *
 *     TEST262=path/to/test262 npm run test:test262 [-- pattern]
 *
 * `pattern` is a regular expression for the paths of tests. `EVERY=4` runs every fourth test, and `FAILURES=20` lists the
 * most common failures. Nothing in CI needs this. It shows what is missing, and what a change breaks.
 */

import { spawn } from 'node:child_process';
import fs from 'node:fs';
import { createRequire } from 'node:module';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { isMainThread, parentPort, Worker, workerData } from 'node:worker_threads';

const here = path.dirname( fileURLToPath( import.meta.url ) );
const suite = path.resolve( process.env.TEST262 ?? 'test262' );
const every = Number( process.env.EVERY ?? 1 );
const php = [ ...( process.env.PHP ?? 'php' ).split( ' ' ), '-d', 'memory_limit=512M', '-d', 'error_reporting=-1', '-d', 'display_errors=0', '-d', 'log_errors=0' ];

/** What the compiler does not support on purpose, or what is not part of the language yet. */
const SKIPPED = {
	paths: /\/(eval-code|global-code|directive-prologue|Temporal|SharedArrayBuffer|Atomics|ShadowRealm|AbstractModuleSource)\/|_FIXTURE/,
	features:
		/^(SharedArrayBuffer|Atomics.*|ShadowRealm|Temporal|cross-realm|IsHTMLDDA|tail-call-optimization|source-phase-imports.*|import-(defer|text|bytes)|immutable-arraybuffer|decorators|host-gc-required|Function-constructor|canonical-tz|caller|legacy-regexp|AbstractModuleSource|nonextensible-applies-to-private|await-dictionary|joint-iteration|iterator-includes|error-stack-accessor)$/,
	// Sloppy mode, and code that has to be wrong.
	meta: /flags:.*\b(noStrict|raw|CanBlockIsTrue)\b|^\s*negative:/m,
	code: /\$262\.(createRealm|evalScript|agent|gc|IsHTMLDDA|AbstractModuleSource)|\beval\(|\bFunction\(|_FIXTURE|(Async|Generator)Function\(|fnGlobalObject/,
};

/** Returns the items of a list in the description of a test, which is YAML. */
function list( meta, key ) {
	const match = meta.match( new RegExp( `^\\s*${ key }:\\s*(\\[[^\\]]*\\]|(?:\\s*\\n\\s*- .*)+)`, 'm' ) );
	return match
		? match[ 1 ]
				.replace( /[[\]]/g, '' )
				.split( /[,\n]/ )
				.map( ( item ) => item.replace( /^\s*-?\s*/, '' ).trim() )
				.filter( Boolean )
		: [];
}

async function main() {
	if ( ! fs.existsSync( path.join( suite, 'harness' ) ) ) {
		throw new Error( `There is no test262 in ${ suite }. Clone it, and set TEST262 to its path.` );
	}
	const pattern = new RegExp( process.argv[ 2 ] ?? '.' );
	const files = [ 'language', 'built-ins', 'intl402' ]
		.flatMap( ( directory ) => fs.readdirSync( path.join( suite, 'test', directory ), { recursive: true } ).map( ( file ) => `${ directory }/${ file }` ) )
		.filter( ( file ) => file.endsWith( '.js' ) && ! SKIPPED.paths.test( file ) && pattern.test( file ) )
		.sort()
		.filter( ( file, index ) => index % every === 0 );

	const count = Math.min( files.length, Math.max( 1, os.availableParallelism() - 2 ) );
	const results = await Promise.all(
		Array.from( { length: count }, ( _, index ) => {
			const worker = new Worker( new URL( import.meta.url ), { workerData: files.filter( ( file, position ) => position % count === index ) } );
			return new Promise( ( resolve, reject ) => worker.on( 'message', resolve ).on( 'error', reject ) );
		} )
	);

	const groups = {};
	const failures = {};
	for ( const { file, status, message } of results.flat() ) {
		const group = ( groups[ file.split( '/' ).slice( 0, 2 ).join( '/' ) ] ??= { pass: 0, fail: 0, skip: 0 } );
		group[ status ]++;
		if ( status === 'fail' ) {
			const reason = message.replace( /«[^»]*»/g, '«»' ).replace( /\d+/g, '0' ).replace( /\n/g, ' ' ).slice( 0, 120 );
			( failures[ reason ] ??= [] ).push( file );
		}
	}
	const total = ( status ) => Object.values( groups ).reduce( ( sum, group ) => sum + group[ status ], 0 );
	for ( const [ name, { pass, fail } ] of Object.entries( groups ).sort( ( a, b ) => b[ 1 ].fail - a[ 1 ].fail ) ) {
		if ( fail ) {
			console.log( `${ String( fail ).padStart( 5 ) } of ${ String( pass + fail ).padEnd( 5 ) } fail  ${ name }` );
		}
	}
	const reasons = Object.entries( failures ).sort( ( a, b ) => b[ 1 ].length - a[ 1 ].length );
	for ( const [ reason, tests ] of reasons.slice( 0, Number( process.env.FAILURES ?? 0 ) ) ) {
		console.log( `\n${ tests.length } × ${ reason }\n  ${ tests.slice( 0, 3 ).join( '\n  ' ) }` );
	}
	const [ pass, fail, skip ] = [ total( 'pass' ), total( 'fail' ), total( 'skip' ) ];
	console.log( `\n${ pass } pass, ${ fail } fail (${ ( ( 100 * pass ) / ( pass + fail ) ).toFixed( 2 ) } %), ${ skip } skipped.` );
}

function work( files ) {
	const { Compiler } = createRequire( import.meta.url )( '../../tools/slopfork/react/compiler.js' );
	const directory = fs.mkdtempSync( path.join( os.tmpdir(), 'test262-' ) );
	const harness = {};
	const include = ( name ) => ( harness[ name ] ??= fs.readFileSync( path.join( suite, 'harness', name ), 'utf8' ) );
	const results = [];
	const tests = [];

	files.forEach( ( file, index ) => {
		const source = fs.readFileSync( path.join( suite, 'test', file ), 'utf8' );
		const meta = source.match( /\/\*---([\s\S]*?)---\*\// )?.[ 1 ] ?? '';
		const includes = list( meta, 'includes' );
		const isSkipped =
			SKIPPED.meta.test( meta ) ||
			SKIPPED.code.test( source ) ||
			list( meta, 'features' ).some( ( feature ) => SKIPPED.features.test( feature ) ) ||
			includes.some( ( name ) => /createRealm|new Function/.test( include( name ) ) );
		if ( isSkipped ) {
			results.push( { file, status: 'skip' } );
			return;
		}
		const isAsync = list( meta, 'flags' ).includes( 'async' );
		const code = [ 'assert.js', 'sta.js', ...( isAsync ? [ 'doneprintHandle.js' ] : [] ), ...includes ].map( include ).join( '\n' );
		try {
			const compiled = path.join( directory, `${ index }.php` );
			fs.writeFileSync( compiled, new Compiler( `${ code.replace( /^"use strict";/gm, '' ) }\n;${ source.replace( /^((?:assert[\w.]*|verifyProperty)\((?:typeof )?)this\b/gm, '$1globalThis' ) }`, { name: 'test' } ).compile() );
			tests.push( { file, compiled, isAsync } );
		} catch ( error ) {
			results.push( { file, status: 'fail', message: `Compiler: ${ error.message.split( '\n' )[ 0 ] }` } );
		}
	} );

	const names = path.join( directory, 'tests.json' );
	fs.writeFileSync( names, JSON.stringify( tests ) );
	const child = spawn( php[ 0 ], [ ...php.slice( 1 ), path.join( here, 'hosts/test262.php' ), names ], { stdio: [ 'ignore', 'pipe', 'inherit' ] } );
	let output = '';
	child.stdout.on( 'data', ( data ) => ( output += data ) );
	child.on( 'close', () => {
		fs.rmSync( directory, { recursive: true } );
		parentPort.postMessage( [ ...results, ...output.split( '\n' ).filter( Boolean ).map( JSON.parse ) ] );
	} );
}

if ( isMainThread ) {
	await main();
} else {
	work( workerData );
}
