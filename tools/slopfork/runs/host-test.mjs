#!/usr/bin/env node
/**
 * Tests on a real host that long work does not get lost.
 *
 * 1. Copy host-test.php to wp-content/plugins of a test site, and activate it.
 * 2. Create an application password for an administrator.
 * 3. node tools/slopfork/runs/host-test.mjs https://example.org admin "abcd efgh …"
 *
 * Options:
 *   --runs=6         How many runs.
 *   --parallel=1     How many at the same time. The site needs WP_MAX_RUNS for more than one to work.
 *   --seconds=20     How long each one takes.
 *   --kill="<cmd>"   A command that stops the PHP worker of a run. It gets the ID of the run as its last argument, and
 *                    is called one to three times in each run, at random moments. Without it, only the browser leaves.
 *
 * Each run also loses its browser once, for a random time. After it, the log has to be complete and without doubles,
 * and what must not happen twice must not have happened twice.
 */
import { spawn } from 'node:child_process';
import { watchRun } from '../../../gutenberg/packages/runs/src/watch-run.ts';

const options = { runs: 6, parallel: 1, seconds: 20, kill: '' };
const [ site, user, password ] = process.argv.slice( 2 ).filter( ( argument ) => {
	const option = argument.match( /^--(\w+)=(.*)$/s );
	if ( option ) {
		options[ option[ 1 ] ] = 'kill' === option[ 1 ] ? option[ 2 ] : Number( option[ 2 ] );
	}
	return ! option;
} );
if ( ! password ) {
	console.error( 'Usage: host-test.mjs <site> <user> <application password> [--runs=6] [--kill="<command>"]' );
	process.exit( 1 );
}

const wait = ( milliseconds ) => new Promise( ( resolve ) => setTimeout( resolve, milliseconds ) );
const random = ( from, to ) => from + Math.random() * ( to - from );

async function request( path, { method = 'GET', data, signal } = {} ) {
	const [ route, query ] = path.split( '?' );
	const response = await fetch( `${ site }/?rest_route=${ route }${ query ? '&' + query : '' }`, {
		method,
		signal,
		body: data && JSON.stringify( data ),
		headers: {
			Authorization: 'Basic ' + Buffer.from( `${ user }:${ password }` ).toString( 'base64' ),
			...( data && { 'Content-Type': 'application/json' } ),
		},
	} );
	if ( ! response.ok ) {
		throw Object.assign( new Error( `${ response.status }: ${ ( await response.text() ).slice( 0, 200 ) }` ), { status: response.status } );
	}
	return response;
}

async function getLog( id ) {
	const log = [];
	for (;;) {
		const { events } = await ( await request( `/wp/v2/runs/${ id }?after=${ log.at( -1 )?.seq ?? 0 }` ) ).json();
		if ( ! events.length ) {
			return log;
		}
		log.push( ...events );
	}
}

async function test( number ) {
	const interval = 100;
	const pieces = Math.round( ( options.seconds * 1000 ) / interval );
	const steps = 10;
	const run = await (
		await request( '/wp/v2/runs', { method: 'POST', data: { type: 'host-test/work', input: { pieces, interval, steps } } } )
	).json();

	const received = [];
	const delays = [];
	const kills = [];
	let isWorking = false;
	let answers = 0;
	const watch = ( signal ) =>
		watchRun( request, run.id, {
			signal,
			after: received.at( -1 )?.seq ?? 0,
			onEvent( event ) {
				received.push( event );
				isWorking = true;
				if ( event.type === 'text' ) {
					delays.push( Date.now() - Number( event.data.text.match( /\|(\d+)\] $/ )[ 1 ] ) );
				}
			},
			onChange( { state, questions } ) {
				if ( 'waiting' === state ) {
					// PHP died in the middle of something that must not happen twice. Leave it out.
					for ( const question of Object.keys( questions ) ) {
						answers++;
						request( `/wp/v2/runs/${ run.id }/answer`, { method: 'POST', data: { question, answer: false } } ).catch( () => {} );
					}
				}
			},
		} );

	const killer = async () => {
		while ( ! isWorking ) {
			await wait( 100 );
		}
		const moments = Array.from( { length: Math.ceil( Math.random() * 3 ) }, () => random( 0, options.seconds * 1000 ) ).sort( ( a, b ) => a - b );
		const start = Date.now();
		for ( const moment of moments ) {
			await wait( start + moment - Date.now() );
			kills.push(
				await new Promise( ( resolve ) => {
					let said = '';
					const command = spawn( `${ options.kill } ${ run.id }`, { shell: true, stdio: [ 'ignore', 'pipe', 'ignore' ] } );
					command.stdout.on( 'data', ( text ) => ( said += text ) );
					command.on( 'close', () => resolve( said.trim() ) );
				} )
			);
		}
	};
	const killing = options.kill ? killer() : null;

	// The browser leaves for a while.
	const leaving = new AbortController();
	const timer = setTimeout( () => leaving.abort(), random( 1, options.seconds ) * 1000 );
	let result = await watch( leaving.signal );
	clearTimeout( timer );
	if ( ! [ 'completed', 'failed' ].includes( result?.state ) ) {
		await wait( random( 0, 10000 ) );
		result = await watch();
	}
	await killing;

	const log = await getLog( run.id );
	const numbers = [ ...log.filter( ( { type } ) => 'text' === type ).map( ( { data } ) => data.text ).join( '' ).matchAll( /\[(\d+)\|/g ) ].map( ( match ) => Number( match[ 1 ] ) );
	const once = result.result?.once ?? [];
	const problems = [];
	if ( 'completed' !== result.state ) {
		problems.push( `${ result.state }: ${ result.error }` );
	}
	if ( numbers.length !== pieces || numbers.some( ( piece, index ) => piece !== index + 1 ) ) {
		problems.push( `text: ${ numbers.length } of ${ pieces } pieces, ${ numbers.length - new Set( numbers ).size } doubles` );
	}
	if ( new Set( once ).size !== once.length ) {
		problems.push( `happened twice: ${ once }` );
	}
	if ( once.length < steps - answers ) {
		problems.push( `did not happen: ${ once }` );
	}
	if ( JSON.stringify( received.map( ( { seq } ) => seq ) ) !== JSON.stringify( log.map( ( { seq } ) => seq ) ) ) {
		problems.push( `the browser got ${ received.length } of ${ log.length } events` );
	}
	delays.sort( ( a, b ) => a - b );
	const died = kills.filter( ( said ) => said.startsWith( 'killed' ) ).length;
	console.log( `${ problems.length ? 'FAILED' : 'ok' } run ${ number }: ${ died } kills, ${ answers } questions, delay ${ Math.round( delays[ delays.length >> 1 ] / 100 ) / 10 } s${ problems.length ? ' – ' + problems.join( '; ' ) + ' ' + run.id : '' }` );
	return { died, problems, answers };
}

const results = [];
let next = 0;
await Promise.all(
	Array.from( { length: options.parallel }, async () => {
		while ( next < options.runs ) {
			const number = ++next;
			results.push( await test( number ).catch( ( error ) => ( console.log( `FAILED run ${ number }: ${ error.message }` ), { died: 0, answers: 0, problems: [ error.message ] } ) ) );
		}
	} )
);
const failed = results.filter( ( { problems } ) => problems.length ).length;
console.log( `${ results.length - failed } of ${ results.length } runs complete, without doubles. ${ results.reduce( ( sum, { died } ) => sum + died, 0 ) } kills, ${ results.reduce( ( sum, { answers } ) => sum + answers, 0 ) } questions.` );
process.exit( failed ? 1 : 0 );
