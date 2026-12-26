import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { Run } from '../types';

const base: Run & { events: any[] } = {
	id: 'x',
	type: 'test/work',
	label: 'Work',
	state: 'running' as const,
	since: '2026-01-01T00:00:00',
	title: '',
	context: {},
	changes: 0,
	time_limit: 3600,
	input: null,
	progress: null,
	result: null,
	error: null,
	questions: {},
	ahead: 0,
	events: [],
};
const event = ( seq: number ) => ( {
	seq,
	time: seq,
	type: 'text',
	data: seq,
} );
const encode = ( message: unknown ) =>
	`data: ${ JSON.stringify( message ) }\n\n`;

/**
 * Makes a stream from pieces. A number waits, 'break' breaks the connection, and 'hang' never ends.
 *
 * @param pieces The pieces.
 * @param signal Ends the stream.
 */
function respond( pieces: Array< string | number >, signal?: AbortSignal ) {
	const encoder = new TextEncoder();
	return new Response(
		new ReadableStream( {
			async start( controller ) {
				signal?.addEventListener( 'abort', () => {
					try {
						controller.error( new Error( 'aborted' ) );
					} catch {}
				} );
				for ( const piece of pieces ) {
					if ( piece === 'hang' ) {
						return;
					}
					if ( piece === 'break' ) {
						// An error throws away what nobody has read yet.
						await new Promise( ( resolve ) =>
							setTimeout( resolve, 10 )
						);
						controller.error( new Error( 'broken' ) );
						return;
					}
					controller.enqueue( encoder.encode( piece as string ) );
					await Promise.resolve();
				}
				controller.close();
			},
		} )
	);
}

describe( 'watchRun', () => {
	let watchRun: typeof import( '../watch-run' ).watchRun;
	let wakeUp: ( id: string ) => void;

	beforeEach( async () => {
		vi.useFakeTimers();
		// It remembers what worked.
		vi.resetModules();
		( { watchRun, wakeUp } = await import( '../watch-run' ) );
	} );
	afterEach( () => {
		vi.useRealTimers();
	} );

	/**
	 * Answers requests in turn.
	 *
	 * @param answers What each request gets.
	 */
	function server(
		...answers: Array< ( options: any ) => Response | Promise< Response > >
	) {
		const requests: any[] = [];
		const request = vi.fn( async ( path: string, options: any = {} ) => {
			requests.push( { path, ...options.data } );
			const answer = answers.shift();
			if ( ! answer ) {
				throw new Error( 'Nobody expected ' + path );
			}
			return answer( options );
		} );
		return { request, requests };
	}

	async function finish< T >( promise: Promise< T > ): Promise< T > {
		let isDone = false;
		promise.then(
			() => ( isDone = true ),
			() => ( isDone = true )
		);
		for ( let i = 0; i < 500 && ! isDone; i++ ) {
			await vi.advanceTimersByTimeAsync( 100 );
		}
		return promise;
	}

	it( 'gets the events of a stream once and in order', async () => {
		const { request } = server( ( { signal } ) =>
			respond(
				[
					encode( { type: 'open' } ),
					encode( { worker: 'w', run: base } ),
					// A message can come in two pieces, with padding.
					encode( event( 1 ) ).slice( 0, 9 ),
					encode( event( 1 ) ).slice( 9 ).trimEnd() +
						'\n:      \n\n:\n\n',
					encode( event( 1 ) ) + encode( event( 3 ) ),
					encode( {
						type: 'end',
						run: {
							...base,
							state: 'completed',
							result: 5,
							events: [ event( 3 ), event( 4 ) ],
						},
					} ),
				],
				signal
			)
		);
		const onEvent = vi.fn();
		const run = await finish( watchRun( request, 'x', { onEvent } ) );
		expect( run?.result ).toBe( 5 );
		expect( onEvent.mock.calls.map( ( [ { seq } ] ) => seq ) ).toEqual( [
			1, 3, 4,
		] );
	} );

	it( 'goes on after the last event when the connection breaks, and says which worker it had', async () => {
		const { request, requests } = server(
			() =>
				respond( [
					encode( { type: 'open' } ),
					encode( { worker: 'w1', run: base } ),
					encode( event( 1 ) ),
					'break',
				] ),
			() =>
				respond( [
					encode( { type: 'open' } ),
					encode( {
						type: 'end',
						run: { ...base, state: 'completed' },
					} ),
				] )
		);
		await finish( watchRun( request, 'x' ) );
		expect( requests[ 1 ] ).toMatchObject( { after: 1, dead: 'w1' } );
	} );

	it( 'tries padding and then asks again and again when a stream does not arrive', async () => {
		const hang = ( { signal }: any ) => respond( [ 'hang' ], signal );
		const json = ( run: any ) => () =>
			new Response( JSON.stringify( { ...base, ...run } ) );
		const { request, requests } = server(
			hang,
			hang,
			json( { events: [ event( 1 ) ] } ),
			json( { events: [ event( 2 ) ], state: 'completed' } )
		);
		const onEvent = vi.fn();
		await finish( watchRun( request, 'x', { onEvent } ) );
		expect( requests.map( ( { isPadded } ) => isPadded ) ).toEqual( [
			false,
			true,
			undefined,
			undefined,
		] );
		expect( requests[ 3 ].path ).toContain( 'after=1' );
		expect( onEvent ).toHaveBeenCalledTimes( 2 );

		// The next run starts with what worked.
		const next = server( json( { state: 'completed' } ) );
		await finish( watchRun( next.request, 'y' ) );
		expect( next.requests ).toHaveLength( 1 );
	} );

	it( 'says at the start that the work has begun', async () => {
		const states: string[] = [];
		const { request } = server( () =>
			respond( [
				encode( { type: 'open' } ),
				encode( { worker: 'w', run: base } ),
				encode( { type: 'end', run: { ...base, state: 'completed' } } ),
			] )
		);
		await finish(
			watchRun( request, 'x', {
				onChange: ( { state } ) => states.push( state ),
			} )
		);
		expect( states ).toEqual( [ 'running', 'completed' ] );
	} );

	it( 'gets all of a long log before it ends', async () => {
		const page = ( from: number, to: number ) => () =>
			respond( [
				encode( { type: 'open' } ),
				encode( {
					type: 'end',
					run: {
						...base,
						state: 'completed',
						events: Array.from(
							{ length: to - from + 1 },
							( _, i ) => event( from + i )
						),
					},
				} ),
			] );
		const { request } = server( page( 1, 500 ), page( 501, 900 ) );
		const onEvent = vi.fn();
		await finish( watchRun( request, 'x', { onEvent } ) );
		expect( onEvent ).toHaveBeenCalledTimes( 900 );
	} );

	it( 'waits a moment when somebody else does the work', async () => {
		const end = ( state: string ) => () =>
			respond( [
				encode( { type: 'open' } ),
				encode( { type: 'end', run: { ...base, state } } ),
			] );
		const { request } = server( end( 'running' ), end( 'completed' ) );
		const promise = watchRun( request, 'x' );
		await vi.advanceTimersByTimeAsync( 900 );
		expect( request ).toHaveBeenCalledTimes( 1 );
		await finish( promise );
		expect( request ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'goes on right after an answer on this page', async () => {
		const send = ( state: string ) => () =>
			new Response( JSON.stringify( { ...base, state } ) );
		const { request } = server(
			() =>
				respond( [
					encode( { type: 'open' } ),
					encode( {
						type: 'end',
						run: { ...base, state: 'waiting' },
					} ),
				] ),
			// Asked before the answer, and here after it.
			() => {
				wakeUp( 'x' );
				return send( 'waiting' )();
			},
			send( 'queued' ),
			() =>
				respond( [
					encode( { type: 'open' } ),
					encode( {
						type: 'end',
						run: { ...base, state: 'completed' },
					} ),
				] )
		);
		const promise = watchRun( request, 'x' );
		await vi.advanceTimersByTimeAsync( 100 );
		expect( request ).toHaveBeenCalledTimes( 1 );
		wakeUp( 'x' );
		wakeUp( 'another' );
		await vi.advanceTimersByTimeAsync( 100 );
		expect( request ).toHaveBeenCalledTimes( 4 );
		expect( ( await promise )?.state ).toBe( 'completed' );
	} );

	it( 'says when the site can not be reached, and tries again', async () => {
		const offline = () => Promise.reject( new Error( 'offline' ) );
		const onConnection = vi.fn();
		const { request } = server( offline, offline, offline, () =>
			respond( [
				encode( { type: 'open' } ),
				encode( { type: 'end', run: { ...base, state: 'completed' } } ),
			] )
		);
		await finish( watchRun( request, 'x', { onConnection } ) );
		expect( onConnection.mock.calls ).toEqual( [
			[ expect.any( Error ) ],
			[ null ],
		] );
	} );

	it( 'does not try again when the run is not there', async () => {
		const { request } = server( () =>
			Promise.reject( Object.assign( new Error(), { status: 404 } ) )
		);
		await expect( finish( watchRun( request, 'x' ) ) ).rejects.toThrow();
		expect( request ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'stops watching with the signal', async () => {
		const controller = new AbortController();
		const { request } = server( ( { signal } ) =>
			respond( [ encode( { type: 'open' } ), 'hang' ], signal )
		);
		const promise = watchRun( request, 'x', { signal: controller.signal } );
		await vi.advanceTimersByTimeAsync( 100 );
		controller.abort();
		expect( await finish( promise ) ).toBeNull();
		expect( request ).toHaveBeenCalledTimes( 1 );
	} );
} );
