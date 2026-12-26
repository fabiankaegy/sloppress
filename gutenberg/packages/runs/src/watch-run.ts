import type { Delivery, Request, Run, RunEvent, WatchOptions } from './types';

/** How long the start of a stream may take. After that, a server on the way keeps it back. */
const OPEN_TIMEOUT = 2500;
const POLL_INTERVAL = 1000;
/** For a tab that nobody sees, and while the run waits for a person. */
const SLOW_POLL_INTERVAL = 4000;
const MAX_RETRY_INTERVAL = 15000;
/** How many events the server sends at once. */
const PAGE = 500;

/** What worked on this site, so that the next run does not have to find out again. */
let knownDelivery: Delivery = 'stream';

const isOver = ( run: Pick< Run, 'state' > ) =>
	[ 'completed', 'failed', 'canceled' ].includes( run.state );

function wait( milliseconds: number, signal?: AbortSignal ): Promise< void > {
	return new Promise( ( resolve ) => {
		const timer = setTimeout( resolve, milliseconds );
		signal?.addEventListener(
			'abort',
			() => {
				clearTimeout( timer );
				resolve();
			},
			{ once: true }
		);
	} );
}

/** Tells those who watch a run that something is new, by the ID of the run. */
const watchers = new Map< string, Set< () => void > >();

/**
 * Lets everyone on this page who watches a run look at it now, because something is different.
 *
 * @param id ID of the run.
 */
export function wakeUp( id: string ) {
	watchers.get( id )?.forEach( ( callback ) => callback() );
}

/**
 * Reads the messages of a stream.
 *
 * @param response The response.
 * @return The parsed messages.
 */
async function* readMessages( response: Response ): AsyncGenerator< any > {
	const reader = response.body!.getReader();
	const decoder = new TextDecoder();
	let buffer = '';
	for (;;) {
		const { done, value } = await reader.read();
		if ( done ) {
			return;
		}
		buffer += decoder.decode( value, { stream: true } );
		let end;
		while ( ( end = buffer.indexOf( '\n\n' ) ) !== -1 ) {
			const message = buffer.slice( 0, end );
			buffer = buffer.slice( end + 2 );
			// The other lines are padding, or keep the connection open.
			if ( message.startsWith( 'data: ' ) ) {
				yield JSON.parse( message.slice( 6 ).split( '\n', 1 )[ 0 ] );
			}
		}
	}
}

/**
 * Watches a run until it is over.
 *
 * The browser asks for a stream, and that request also does the work. When the stream does not arrive in pieces, it
 * asks for one with padding, and when that does not help either, it asks for new events every second. When the
 * connection breaks, it goes on after the last event.
 *
 * @param request Sends requests.
 * @param id      ID of the run.
 * @param options What to call, and where to start.
 * @return The run when it is over, or as it was when the signal stopped watching.
 */
export async function watchRun< Result = any >(
	request: Request,
	id: string,
	options: WatchOptions = {}
): Promise< Run< Result > | null > {
	const { onEvent, onChange, onConnection, after = 0, signal } = options;
	let last = after;
	let current: Run | null = null;
	let changes = '';
	let delivery = knownDelivery;
	// The worker of a stream that broke. The next one does not have to wait until the site notices that it is gone.
	let dead = '';
	let failures = 0;
	let isConnected = true;
	let hasMore = false;

	const receive = ( event: RunEvent ) => {
		if ( event.seq > last ) {
			last = event.seq;
			onEvent?.( event );
		}
	};
	const update = ( { events, ...run }: Run & { events?: RunEvent[] } ) => {
		events?.forEach( receive );
		hasMore = ( events?.length ?? 0 ) >= PAGE;
		current = run as Run;
		const now = JSON.stringify( [
			current.state,
			current.ahead,
			current.questions,
		] );
		if ( now !== changes ) {
			changes = now;
			onChange?.( current );
		}
	};
	const connected = () => {
		failures = 0;
		if ( ! isConnected ) {
			isConnected = true;
			onConnection?.( null );
		}
	};

	// Somebody on this page can answer at any moment, also while a request is on its way.
	let hasNews = false;
	let endPause = () => {};
	const onNews = () => {
		hasNews = true;
		endPause();
	};
	const pause = async ( milliseconds: number ) => {
		if ( ! hasNews ) {
			const controller = new AbortController();
			endPause = () => controller.abort();
			signal?.addEventListener( 'abort', endPause, { once: true } );
			await wait( milliseconds, controller.signal );
			signal?.removeEventListener( 'abort', endPause );
		}
		hasNews = false;
	};
	watchers.set( id, ( watchers.get( id ) ?? new Set() ).add( onNews ) );

	const isQuiet = () =>
		current?.state === 'waiting' ||
		( typeof document !== 'undefined' && document.hidden );

	/**
	 * Follows a stream.
	 *
	 * @return Whether this request did the work.
	 */
	const stream = async (): Promise< boolean > => {
		const controller = new AbortController();
		const abort = () => controller.abort();
		signal?.addEventListener( 'abort', abort, { once: true } );
		let isOpen = false;
		let isLate = false;
		let hasEnded = false;
		let worker = '';
		const timer = setTimeout( () => {
			isLate = true;
			abort();
		}, OPEN_TIMEOUT );

		try {
			const data = {
				after: last,
				dead,
				isPadded: delivery === 'padded',
			};
			dead = '';
			const response = await request( `/wp/v2/runs/${ id }/stream`, {
				method: 'POST',
				data,
				signal: controller.signal,
			} );
			for await ( const message of readMessages( response ) ) {
				if ( ! isOpen ) {
					isOpen = true;
					clearTimeout( timer );
					knownDelivery = delivery;
					connected();
				}
				if ( message.worker ) {
					worker = message.worker;
					update( message.run );
				} else if ( message.type === 'end' ) {
					hasEnded = true;
					update( message.run );
				} else if ( message.seq ) {
					receive( message );
				}
			}
		} catch ( error ) {
			if ( isLate ) {
				delivery = delivery === 'stream' ? 'padded' : 'poll';
				knownDelivery = delivery;
				return true;
			}
			if ( signal?.aborted ) {
				return true;
			}
			if ( ! isOpen ) {
				throw error;
			}
		} finally {
			clearTimeout( timer );
			signal?.removeEventListener( 'abort', abort );
		}

		if ( ! hasEnded && worker ) {
			dead = worker;
		}
		return !! worker;
	};

	const watch = async () => {
		while ( ! signal?.aborted ) {
			try {
				// A run that waits has no work to do.
				const isWaiting = isQuiet();
				let isWorking = false;
				if ( delivery === 'poll' || isWaiting ) {
					const response = await request(
						`/wp/v2/runs/${ id }?after=${ last }`,
						{ signal }
					);
					update( await response.json() );
					connected();
				} else {
					isWorking = await stream();
				}

				const run = current as Run | null;
				if ( hasMore ) {
					continue;
				}
				if ( run && isOver( run ) ) {
					return run;
				}
				// When the person has answered, the work goes on right away.
				if ( ! isWorking && ( isQuiet() || ! isWaiting ) ) {
					await pause(
						isWaiting ? SLOW_POLL_INTERVAL : POLL_INTERVAL
					);
				}
			} catch ( error: any ) {
				if ( signal?.aborted ) {
					break;
				}
				// Somebody logged out, or the run is gone.
				const status = error?.status ?? error?.data?.status;
				if ( status >= 400 && status < 500 && status !== 429 ) {
					throw error;
				}
				failures++;
				if ( isConnected && failures > 1 ) {
					isConnected = false;
					onConnection?.( error );
				}
				await wait(
					Math.min( 500 * 2 ** failures, MAX_RETRY_INTERVAL ),
					signal
				);
			}
		}

		return current;
	};

	try {
		return await watch();
	} finally {
		watchers.get( id )?.delete( onNews );
		if ( ! watchers.get( id )?.size ) {
			watchers.delete( id );
		}
	}
}
