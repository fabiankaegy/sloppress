import { __ } from '@wordpress/i18n';
import {
	answerRun,
	cancelRun,
	createItems,
	deleteConversation,
	getConversation,
	getConversations,
	say,
	watchRun,
	type Conversation,
	type ConversationState as State,
	type ConversationSummary,
	type ConversationTurn as Turn,
	type Run,
	type RunEvent,
} from '@wordpress/runs';
import { createReferences, getMessage } from './references';
import type { Context } from './types';

export interface AssistantState {
	/** Null for a new request. */
	conversation: Conversation | null;
	isLoading: boolean;
	/** Why the conversation did not load. */
	loadError: string;
	/** Why the last words did not arrive. They are back in the field then. */
	sendError: string;
	/** Whether the site can not be reached. The work goes on. */
	isOffline: boolean;
	/** What the person has just added to the work. The server puts it into the turn. */
	added: string[];
	/** What the person has written and not sent. */
	draft: string;
	/** Older requests. Null until they are there. */
	list: ConversationSummary[] | null;
}

export const isOver = ( state: State ) =>
	[ 'completed', 'failed', 'stopped' ].includes( state );

const getState = ( { state }: Run ): State =>
	state === 'canceled' ? 'stopped' : state;

/** What a browser sends twice when it does not get an answer, the server does once. */
const createKey = () =>
	window.crypto.randomUUID?.() ??
	Array.from( window.crypto.getRandomValues( new Uint8Array( 16 ) ), ( n ) =>
		n.toString( 16 ).padStart( 2, '0' )
	).join( '' );

/**
 * One conversation, as the server has it, and what the person does with it. The panel and the page use the same.
 *
 * @param onOpen Called with the ID of the conversation that is open, or an empty string.
 */
export function createAssistant( onOpen: ( id: string ) => void ) {
	let state: AssistantState = {
		conversation: null,
		isLoading: false,
		loadError: '',
		sendError: '',
		isOffline: false,
		added: [],
		draft: '',
		list: null,
	};
	const listeners = new Set< () => void >();
	let watching: AbortController | undefined;
	/** What was sent, while the server has not answered. */
	let sending: Promise< unknown > = Promise.resolve();

	const set = ( change: Partial< AssistantState > ) => {
		state = { ...state, ...change };
		listeners.forEach( ( listener ) => listener() );
	};
	const references = createReferences( () => state.conversation?.id ?? '' );

	const setTurn = ( id: string, change: ( turn: Turn ) => Turn ) => {
		const { conversation } = state;
		if ( conversation ) {
			set( {
				conversation: {
					...conversation,
					turns: conversation.turns.map( ( turn ) =>
						turn.id === id ? change( turn ) : turn
					),
				},
			} );
		}
	};

	function stopWatching() {
		watching?.abort();
		watching = undefined;
	}

	/**
	 * Follows a turn until it is over.
	 *
	 * @param turn       The turn.
	 * @param turn.id
	 * @param turn.last
	 * @param turn.items
	 */
	async function watch( { id, last, items: loaded }: Turn ) {
		stopWatching();
		const controller = new AbortController();
		const { signal } = controller;
		watching = controller;
		// A word is an event. All that arrive together show together.
		let events: RunEvent[] = [];
		const items = createItems( loaded );
		let frame = 0;
		const flush = () => {
			window.cancelAnimationFrame( frame );
			frame = 0;
			const all = events;
			events = [];
			if ( ! all.length || signal.aborted ) {
				return;
			}
			setTurn( id, ( turn ) => ( {
				...turn,
				items: items.add( ...all ),
				last: all.at( -1 )!.seq,
			} ) );
			for ( const { type, data } of all ) {
				if ( type === 'said' && state.added.includes( data.said ) ) {
					const index = state.added.indexOf( data.said );
					set( { added: state.added.toSpliced( index, 1 ) } );
				}
			}
		};
		const update = ( run: Run ) => {
			flush();
			if ( ! signal.aborted ) {
				setTurn( id, ( turn ) => ( {
					...turn,
					state: getState( run ),
					error: run.error ?? '',
				} ) );
			}
		};
		try {
			const run = await watchRun( id, {
				after: last,
				signal,
				onEvent( event ) {
					events.push( event );
					// A tab that nobody sees has no frames.
					if ( document.hidden ) {
						flush();
					} else {
						frame ||= window.requestAnimationFrame( flush );
					}
				},
				onChange: update,
				onConnection: ( error ) => set( { isOffline: !! error } ),
			} );
			if ( run ) {
				update( run );
				references.refresh();
			}
		} catch ( error ) {
			flush();
			if ( ! signal.aborted ) {
				setTurn( id, ( turn ) => ( {
					...turn,
					state: 'failed',
					error: getMessage( error ),
				} ) );
			}
		}
	}

	const watchLast = () => {
		const turn = state.conversation?.turns.at( -1 );
		if ( turn && ! isOver( turn.state ) ) {
			void watch( turn );
		}
	};

	async function open( id: string ) {
		stopWatching();
		references.clear();
		set( {
			conversation: null,
			isLoading: !! id,
			loadError: '',
			sendError: '',
			isOffline: false,
			added: [],
		} );
		onOpen( id );
		if ( ! id ) {
			return;
		}
		const controller = new AbortController();
		watching = controller;
		try {
			const conversation = await getConversation( id );
			if ( controller.signal.aborted ) {
				return;
			}
			set( { conversation, isLoading: false } );
			watchLast();
		} catch ( error: any ) {
			if ( controller.signal.aborted ) {
				return;
			}
			if ( error?.data?.status === 404 ) {
				// It was deleted in another tab.
				onOpen( '' );
			}
			set( { isLoading: false, loadError: getMessage( error ) } );
		}
	}

	/**
	 * Sends something to the conversation that is open, or starts a new one.
	 *
	 * @param text    What the person said. Empty to go on after a stop.
	 * @param context What is open.
	 */
	async function send( text: string, context?: Context ) {
		const before = state.conversation;
		const key = createKey();
		const last = before?.turns.at( -1 );
		const isAdding = !! last && ! isOver( last.state );
		const now = Math.floor( Date.now() / 1000 );
		const pending: Turn = {
			id: key,
			said: text,
			at: now,
			state: 'queued',
			last: 0,
			items: [],
			error: '',
			missing: '',
			forgets: 0,
			undo: null,
		};
		// It shows at once, where it is going to stay.
		if ( isAdding ) {
			set( { added: [ ...state.added, text ] } );
		} else {
			set( {
				conversation: before
					? { ...before, turns: [ ...before.turns, pending ] }
					: {
							id: '',
							title: text.slice( 0, 80 ),
							state: 'queued',
							turns: [ pending ],
							more: false,
						},
			} );
		}
		set( { draft: '', sendError: '' } );

		const isOpen = () =>
			!! state.conversation &&
			state.conversation.id === ( before?.id ?? '' );
		try {
			const sent = await say( text, {
				key,
				conversation: before?.id,
				goOn: ! text,
				...( context && {
					context: {
						screen: context.screen,
						...( context.id && {
							type: context.type,
							id: context.id,
						} ),
					},
				} ),
			} );
			if ( ! isOpen() ) {
				return;
			}
			if ( ! before ) {
				set( {
					conversation: {
						...state.conversation!,
						id: sent.conversation,
					},
					list: null,
				} );
				onOpen( sent.conversation );
			}
			if ( sent.is_new === isAdding ) {
				// The turn has ended, or one has started in another tab, at the same moment.
				await open( sent.conversation );
			} else if ( sent.is_new ) {
				setTurn( key, ( turn ) => ( {
					...turn,
					id: sent.turn,
					state: sent.state,
				} ) );
				watchLast();
			}
		} catch ( error ) {
			if ( ! isOpen() ) {
				return;
			}
			// The words are back in the field, so that nobody has to write them again.
			const { conversation } = state;
			set( {
				conversation: before
					? {
							...conversation!,
							turns: conversation!.turns.filter(
								( { id } ) => id !== key
							),
						}
					: null,
				added: state.added.filter( ( added ) => added !== text ),
				draft: state.draft || text,
				sendError: getMessage( error ),
			} );
		}
	}

	return {
		references,
		getState: () => state,
		subscribe( listener: () => void ) {
			listeners.add( listener );
			return () => void listeners.delete( listener );
		},
		open: ( id: string ) => void open( id ),
		setDraft: ( draft: string ) => set( { draft } ),
		send( text: string, context?: Context ) {
			// One after another, so that the second one knows the conversation of the first.
			sending = sending.then( () => send( text, context ) );
			return sending;
		},
		/** Stops the work. What is there stays. */
		async stop() {
			const turn = state.conversation?.turns.at( -1 );
			if ( ! turn || isOver( turn.state ) ) {
				return;
			}
			const { state: old } = turn;
			setTurn( turn.id, ( t ) => ( { ...t, state: 'stopped' } ) );
			stopWatching();
			try {
				await cancelRun( turn.id );
				set( { added: [] } );
				// What arrived in the meantime.
				const { id } = state.conversation!;
				const conversation = await getConversation( id );
				if ( state.conversation?.id === id ) {
					set( { conversation } );
				}
			} catch ( error ) {
				setTurn( turn.id, ( t ) => ( { ...t, state: old } ) );
				set( { sendError: getMessage( error ) } );
				watchLast();
			}
		},
		/**
		 * Answers a question.
		 *
		 * @param turn     The turn.
		 * @param question The question.
		 * @param answer   The answer.
		 */
		async answer( turn: string, question: string, answer: unknown ) {
			const setAnswer = ( value: unknown ) =>
				setTurn( turn, ( t ) => ( {
					...t,
					items: t.items.map( ( item ) =>
						item.type === 'question' && item.id === question
							? {
									...item,
									answer: value,
									at:
										value === null
											? null
											: Date.now() / 1000,
								}
							: item
					),
				} ) );
			setAnswer( answer );
			try {
				await answerRun( turn, question, answer );
			} catch ( error ) {
				setAnswer( null );
				set( { sendError: getMessage( error ) } );
			}
		},
		async loadOlder() {
			const { conversation } = state;
			const first = conversation?.turns[ 0 ];
			if ( ! conversation?.more || ! first ) {
				return;
			}
			try {
				const { turns, more } = await getConversation(
					conversation.id,
					first.id
				);
				if ( state.conversation?.turns[ 0 ]?.id === first.id ) {
					set( {
						conversation: {
							...state.conversation,
							turns: [ ...turns, ...state.conversation.turns ],
							more,
						},
					} );
				}
			} catch ( error ) {
				set( { sendError: getMessage( error ) } );
			}
		},
		async loadList() {
			try {
				set( { list: await getConversations() } );
			} catch {
				// A new request works without the older ones.
				set( { list: state.list ?? [] } );
			}
		},
		async remove( id: string ) {
			await deleteConversation( id );
			set( {
				list: state.list?.filter( ( c ) => c.id !== id ) ?? null,
			} );
			if ( state.conversation?.id === id ) {
				void open( '' );
			}
		},
	};
}

export type Assistant = ReturnType< typeof createAssistant >;

/**
 * Says how a request in the list is, in as few words as possible. Empty when nothing is special.
 *
 * @param conversation          The request.
 * @param conversation.state
 * @param conversation.question
 * @param conversation.done
 * @param conversation.total
 */
export function describeState( {
	state,
	question,
	done,
	total,
}: ConversationSummary ) {
	if ( question ) {
		return { type: 'question' as const, text: __( 'Question' ) };
	}
	if ( isOver( state ) ) {
		return state === 'failed'
			? { type: 'failed' as const, text: __( 'Failed' ) }
			: null;
	}
	return done !== null && total
		? { type: 'progress' as const, done, total }
		: { type: 'working' as const, text: __( 'Working' ) };
}
