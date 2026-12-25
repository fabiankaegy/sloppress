import { useSyncExternalStore } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { changePendingComments } from './comment-count';
import { getUndo, showMessage } from './message';
import {
	getNotifications,
	getReason,
	postpone,
	runAction,
	undoAction,
} from './requests';
import type { Action, Answer, Item, Kind, PageQuery } from './types';

/** `all`, `broken`, or the name of a kind. */
export type Filter = string;

interface List {
	items: Item[];
	next: PageQuery | null;
}

/** Why an action did not work. */
export interface Problem {
	reason: string;
	action: Action;
	text?: string;
}

export interface State {
	/** The notifications that are here already, for each filter that someone used. */
	lists: Record< Filter, List >;
	filter: Filter;
	/** Which one of the list shows. */
	index: number;
	kinds: Kind[];
	later: number;
	/** The actions that still run, by the ID of their notification. */
	busy: Record< string, Action >;
	problems: Record< string, Problem >;
	/** Why nothing is here. */
	error?: string;
}

const EMPTY: List = { items: [], next: null };

// The order of the server. See `wp_get_notifications()`.
export const compareItems = ( a: Item, b: Item ) =>
	Number( b.isBroken ) - Number( a.isBroken ) ||
	Number( b.date === null ) - Number( a.date === null ) ||
	( b.date ?? 0 ) - ( a.date ?? 0 ) ||
	b.id.localeCompare( a.id, 'en', { numeric: true } );

export const isInFilter = ( item: Item, filter: Filter ) =>
	filter === 'all' ||
	( filter === 'broken' ? item.isBroken : item.kind === filter );

// How many there are, also those that are not here yet.
export const getTotal = (
	{ kinds, filter: current }: State,
	filter = current
) =>
	kinds
		.filter(
			( { name, isBroken } ) =>
				filter === 'all' ||
				( filter === 'broken' ? isBroken : name === filter )
		)
		.reduce( ( sum, { count } ) => sum + count, 0 );

export const getItems = ( state: State ) =>
	( state.lists[ state.filter ] ?? EMPTY ).items;

// Goes back to all of them when nothing of the kind is left.
function tidy( state: State ): State {
	const isEmpty = ! getItems( state ).length && ! getTotal( state );
	const filter = isEmpty ? 'all' : state.filter;
	const count = ( state.lists[ filter ] ?? EMPTY ).items.length;
	return {
		...state,
		filter,
		index: Math.max( 0, Math.min( state.index, count - 1 ) ),
	};
}

const addToCount = ( kinds: Kind[], name: string, number: number ) =>
	kinds.map( ( kind ) =>
		kind.name === name
			? { ...kind, count: Math.max( 0, kind.count + number ) }
			: kind
	);

/**
 * Takes a notification out.
 *
 * @param state The state.
 * @param item  The notification.
 */
export function withoutItem( state: State, item: Item ): State {
	const before = getItems( state ).findIndex( ( { id } ) => id === item.id );
	const lists = Object.fromEntries(
		Object.entries( state.lists ).map( ( [ filter, list ] ) => [
			filter,
			{
				...list,
				items: list.items.filter( ( { id } ) => id !== item.id ),
			},
		] )
	);
	const { [ item.id ]: problem, ...problems } = state.problems;
	return tidy( {
		...state,
		lists,
		problems,
		kinds: addToCount( state.kinds, item.kind, -1 ),
		index:
			before >= 0 && before < state.index ? state.index - 1 : state.index,
	} );
}

/**
 * Puts a notification back.
 *
 * @param state    The state.
 * @param item     The notification.
 * @param position `show` for the one that shows now, or `next` for the one after that.
 */
export function withItem(
	state: State,
	item: Item,
	position: 'show' | 'next'
): State {
	const filter =
		position === 'next' || isInFilter( item, state.filter )
			? state.filter
			: 'all';
	const lists = Object.fromEntries(
		Object.entries( state.lists ).map( ( [ name, list ] ) => {
			if ( ! isInFilter( item, name ) ) {
				return [ name, list ];
			}
			const items = list.items.filter( ( { id } ) => id !== item.id );
			if ( position === 'next' && name === filter ) {
				items.splice( state.index + 1, 0, item );
				return [ name, { ...list, items } ];
			}
			return [
				name,
				{ ...list, items: [ ...items, item ].sort( compareItems ) },
			];
		} )
	);
	const next = {
		...state,
		lists,
		filter,
		kinds: addToCount( state.kinds, item.kind, 1 ),
	};
	return position === 'show'
		? {
				...next,
				index: getItems( next ).findIndex(
					( { id } ) => id === item.id
				),
			}
		: next;
}

/**
 * The notifications, and what the user does with them.
 *
 * @param onNumber Gets how many there are, for the bell.
 * @param isOpen   Whether the user sees them.
 * @param onReturn Runs when "Undo" has brought one back.
 * @param hasItems Whether there are any. Otherwise, the box says so before the server does.
 */
export function createStore(
	onNumber: ( number: number, isBroken: boolean ) => void,
	isOpen: () => boolean,
	onReturn: () => void,
	hasItems = true
) {
	let state: State = {
		lists: hasItems ? {} : { all: EMPTY },
		filter: 'all',
		index: 0,
		kinds: [],
		later: 0,
		busy: {},
		problems: {},
	};
	const listeners = new Set< () => void >();
	/** Increases with each change, so that an answer from before it does not bring something back. */
	let version = 0;
	let lastChange: Promise< unknown > = Promise.resolve();
	let changes = 0;
	/** Increases when the user goes to another one or finishes one. */
	let steps = 0;
	const loading = new Map< string, Promise< void > >();
	/** Take away the messages about those that come back tomorrow. */
	const laterMessages = new Set< () => void >();

	function set( newState: Partial< State > ) {
		state = { ...state, ...newState };
		listeners.forEach( ( listener ) => listener() );
	}

	/** After the user changed something. Before that, the number of the server is right. */
	const tellNumber = () =>
		onNumber(
			getTotal( state, 'all' ),
			state.kinds.some( ( { isBroken, count } ) => isBroken && count > 0 )
		);

	/**
	 * Makes a change on the server, after those before it.
	 *
	 * @param save Sends the requests.
	 */
	function change< Result >( save: () => Promise< Result > ) {
		version++;
		changes++;
		const result = lastChange.then( save );
		lastChange = result
			.catch( () => {} )
			.then( () => {
				changes--;
				if ( ! changes ) {
					// The list behind the box can have the same things. An answer from before the next change is old.
					const before = version;
					( window as any ).wp?.adminApp
						?.refreshScreen?.( () => before === version )
						.catch( () => {} );
				}
			} );
		return result;
	}

	// An action that shows its result before the server has it. Another screen waits for it.
	function changeNow< Result >( save: () => Promise< Result > ) {
		const result = change( save );
		( window as any ).wp?.adminApp?.trackChange?.( result );
		return result;
	}

	/**
	 * Asks the server, until nothing has changed in the meantime.
	 *
	 * @param query What to ask for.
	 */
	async function ask( query: PageQuery ): Promise< Answer > {
		for (;;) {
			await lastChange;
			const before = version;
			const answer = await getNotifications( query );
			if ( before === version ) {
				return answer;
			}
		}
	}

	const getQuery = ( filter: Filter ): PageQuery => {
		if ( filter === 'all' ) {
			return {};
		}
		return {
			kinds:
				filter === 'broken'
					? state.kinds
							.filter( ( { isBroken } ) => isBroken )
							.map( ( { name } ) => name )
					: [ filter ],
		};
	};

	/**
	 * Runs only once at a time.
	 *
	 * @param name What it loads.
	 * @param load Loads it.
	 */
	function once( name: string, load: () => Promise< void > ) {
		if ( ! loading.has( name ) ) {
			loading.set(
				name,
				load()
					.catch( ( error ) => set( { error: getReason( error ) } ) )
					.finally( () => loading.delete( name ) )
			);
		}
		return loading.get( name )!;
	}

	// Gets the first ones of a list again. The one that shows stays, when it still exists.
	const refresh = ( filter: Filter = state.filter ) => {
		if ( state.error ) {
			set( { error: undefined } );
		}
		return once( filter, async () => {
			const { items, next, kinds, later } = await ask(
				getQuery( filter )
			);
			const current = getItems( state )[ state.index ];
			// The others are from before.
			const lists = { [ filter ]: { items, next } };
			const isCurrent = filter === state.filter;
			const index = items.findIndex( ( { id } ) => id === current?.id );
			// Someone works on one that is further down, or that did not work.
			const known =
				current &&
				( state.index >= items.length ||
					state.busy[ current.id ] ||
					state.problems[ current.id ] );
			if ( isCurrent && index < 0 && known && next ) {
				set( { kinds, later, error: undefined } );
				return;
			}
			set(
				tidy( {
					...state,
					lists: isCurrent ? lists : { ...state.lists, ...lists },
					kinds,
					later,
					error: undefined,
					index: isCurrent && index >= 0 ? index : state.index,
				} )
			);
			tellNumber();
		} );
	};

	/** Gets the ones after those that are here. */
	function loadMore() {
		const { filter } = state;
		const list = state.lists[ filter ];
		if ( ! list?.next ) {
			return;
		}
		void once( filter, async () => {
			const answer = await ask( {
				...getQuery( filter ),
				...list.next,
			} );
			const items = state.lists[ filter ]?.items ?? [];
			const known = new Set( items.map( ( { id } ) => id ) );
			set( {
				lists: {
					...state.lists,
					[ filter ]: {
						items: [
							...items,
							...answer.items.filter(
								( { id } ) => ! known.has( id )
							),
						],
						next: answer.next,
					},
				},
				kinds: answer.kinds,
				later: answer.later,
			} );
		} );
	}

	function select( index: number ) {
		steps++;
		const { items } = state.lists[ state.filter ] ?? EMPTY;
		set( { index: Math.max( 0, Math.min( index, items.length - 1 ) ) } );
		if ( state.index > items.length - 6 ) {
			loadMore();
		}
	}

	function setFilter( filter: Filter ) {
		steps++;
		const items = ( state.lists.all ?? EMPTY ).items.filter( ( item ) =>
			isInFilter( item, filter )
		);
		set( {
			filter,
			index: 0,
			lists: {
				...state.lists,
				[ filter ]: state.lists[ filter ] ?? { items, next: null },
			},
		} );
		if ( items.length < getTotal( state ) && filter !== 'all' ) {
			void refresh( filter );
		}
	}

	/**
	 * Puts back what did not work. It shows again, or comes next when the user already went on.
	 *
	 * @param item    The notification.
	 * @param problem Why it did not work.
	 * @param isNext  Whether the user went on.
	 */
	function putBack( item: Item, problem: Problem, isNext: boolean ) {
		set( {
			...withItem( state, item, isNext ? 'next' : 'show' ),
			problems: { ...state.problems, [ item.id ]: problem },
		} );
		tellNumber();
		if ( isNext || ! isOpen() ) {
			showMessage( { content: `${ item.title }: ${ problem.reason }` } );
		}
	}

	// Checks whether a notification still waits. Someone else can have finished it.
	const getAgain = async ( { id }: Item ) =>
		( await getNotifications( { include: [ id ] } ) ).items[ 0 ];

	const showGone = () =>
		showMessage( { content: __( 'Someone else has already done that' ) } );

	/**
	 * Shows right away that a notification is finished.
	 *
	 * @param item    The notification.
	 * @param content The message.
	 * @param save    Sends it to the server. Returns whether it was still there.
	 * @param undo    Takes it back.
	 * @param retry   What "Try again" does.
	 * @return Takes the message away.
	 */
	function finish(
		item: Item,
		content: string,
		save: () => Promise< boolean >,
		undo: () => Promise< unknown >,
		retry: Action
	) {
		const step = ++steps;
		// It still waits when it only comes back later.
		const countComment = ( number: number ) =>
			retry !== LATER && changePendingComments( item, number );
		set( withoutItem( state, item ) );
		tellNumber();
		countComment( -1 );
		if ( state.index > getItems( state ).length - 6 ) {
			loadMore();
		}
		const saved = changeNow( save );
		const removeMessage = showMessage( {
			content,
			actions: [
				getUndo( async () => {
					// When it did not work, it is back already.
					if ( ! ( await saved.catch( () => false ) ) ) {
						return true;
					}
					const taken = changeNow( undo );
					set( withItem( state, item, 'show' ) );
					tellNumber();
					countComment( 1 );
					onReturn();
					try {
						await taken;
						return true;
					} catch ( error ) {
						set( withoutItem( state, item ) );
						tellNumber();
						countComment( -1 );
						showMessage( { content: getReason( error ) } );
						return false;
					}
				} ),
			],
		} );
		saved.then(
			( wasThere ) => {
				if ( ! wasThere ) {
					removeMessage();
					showGone();
				}
			},
			( error ) => {
				removeMessage();
				countComment( 1 );
				putBack(
					item,
					{ reason: getReason( error ), action: retry },
					step !== steps
				);
			}
		);
		return removeMessage;
	}

	const LATER: Action = { label: __( 'Tomorrow' ) };

	const postponeItem = ( item: Item ) => {
		const removeMessage = finish(
			item,
			__( 'It comes back tomorrow at 9:00' ),
			async () => {
				await postpone( item.id, true );
				set( { later: state.later + 1 } );
				return true;
			},
			async () => {
				await postpone( item.id, false );
				set( { later: Math.max( 0, state.later - 1 ) } );
			},
			LATER
		);
		laterMessages.add( removeMessage );
	};

	/**
	 * Does what the user chose.
	 *
	 * @param item   The notification.
	 * @param action One of its actions.
	 * @param text   What the user wrote, for an action with a field.
	 * @return Whether it is finished now.
	 */
	async function run( item: Item, action: Action, text?: string ) {
		if ( action === LATER ) {
			postponeItem( item );
			return true;
		}
		const { undo, done = action.label } = action;
		if ( undo ) {
			finish(
				item,
				done,
				async () => {
					if ( ! ( await getAgain( item ) ) ) {
						return false;
					}
					await runAction( action, text );
					return true;
				},
				() => undoAction( undo ),
				action
			);
			return true;
		}

		// There is no way back, so it stays until the server has done it.
		const { [ item.id ]: problem, ...problems } = state.problems;
		set( { problems, busy: { ...state.busy, [ item.id ]: action } } );
		const end = ( more: Partial< State > ) => {
			const { [ item.id ]: old, ...busy } = state.busy;
			set( { ...more, busy } );
			tellNumber();
		};
		try {
			await change( async () => {
				if ( ! problem && ! ( await getAgain( item ) ) ) {
					showGone();
					return;
				}
				await runAction( action, text );
				changePendingComments( item, -1 );
				showMessage( { content: done } );
			} );
			end( withoutItem( state, item ) );
			return true;
		} catch ( error ) {
			const reason = getReason( error );
			// Some of it can be done, such as one of two updates.
			const actual = action.goesOn
				? await getAgain( item ).catch( () => item )
				: item;
			const isListed =
				actual &&
				getItems( state ).some( ( { id } ) => id === item.id );
			const again =
				actual?.actions.find( ( { label, short } ) =>
					[ label, short ].includes( action.short ?? action.label )
				) ?? action;
			const without = withoutItem( state, item );
			const position = getItems( state ).findIndex(
				( { id } ) => id === item.id
			);
			end( {
				...( actual && isListed
					? {
							lists: Object.fromEntries(
								Object.entries( state.lists ).map(
									( [ name, list ] ) => [
										name,
										{
											...list,
											items: list.items.map( ( other ) =>
												other.id === item.id
													? actual
													: other
											),
										},
									]
								)
							),
							index:
								state.index === position
									? position
									: state.index,
						}
					: without ),
				problems: actual
					? {
							...state.problems,
							[ item.id ]: { reason, action: again, text },
						}
					: state.problems,
			} );
			if ( ! isOpen() ) {
				showMessage( { content: `${ item.title }: ${ reason }` } );
			}
			return false;
		}
	}

	/** Brings all of them back that were for tomorrow. */
	async function showLater() {
		laterMessages.forEach( ( remove ) => remove() );
		laterMessages.clear();
		try {
			await change( () => postpone( '', false ) );
			set( { later: 0 } );
			await refresh();
		} catch ( error ) {
			showMessage( { content: getReason( error ) } );
		}
	}

	/** Starts from the beginning, unless something is not finished. */
	function reset() {
		const current = getItems( state )[ state.index ];
		if (
			! current ||
			( ! state.busy[ current.id ] && ! state.problems[ current.id ] )
		) {
			set( { index: 0, filter: 'all' } );
		}
	}

	window.addEventListener( 'beforeunload', ( event ) => {
		// The browser would stop the requests.
		if ( changes ) {
			event.preventDefault();
		}
	} );

	return {
		getState: () => state,
		subscribe( listener: () => void ) {
			listeners.add( listener );
			return () => void listeners.delete( listener );
		},
		loadMore,
		postponeItem,
		refresh,
		reset,
		run,
		select,
		setFilter,
		showLater,
	};
}

export type Store = ReturnType< typeof createStore >;

export const useStore = ( store: Store ) =>
	useSyncExternalStore( store.subscribe, store.getState );

/**
 * Returns the number for a sentence, such as "3 of 40".
 *
 * @param state The state.
 */
export const getPosition = ( state: State ) => {
	const language = document.documentElement.lang || undefined;
	return sprintf(
		/* translators: 1: Number, 2: Number. */
		__( '%1$s of %2$s' ),
		( state.index + 1 ).toLocaleString( language ),
		Math.max( getTotal( state ), getItems( state ).length ).toLocaleString(
			language
		)
	);
};
