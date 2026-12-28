import apiFetch from '@wordpress/api-fetch';
import { useCallback, useSyncExternalStore } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { ChangeData, Resolved } from './types';

export type ReferenceState =
	{ state: 'loading' } | { state: 'error'; message: string } | Resolved;

export type Action = 'publish' | 'decline' | 'undo';

export interface Answer {
	reference: Resolved;
	message: string;
	/** What the person has to agree to first. */
	question: string;
}

const LOADING: ReferenceState = { state: 'loading' };
/** The server takes this many at once. */
const MAX = 100;

export const getMessage = ( error: any ): string =>
	typeof error?.message === 'string' && error.message
		? error.message
		: __( 'Something went wrong. Try again.' );

/**
 * Knows how the things in a text are right now. Everything that shows the same thing shows the same state.
 *
 * @param getConversation Returns the ID of the conversation. It has none before the first answer of the server.
 */
export function createReferences( getConversation: () => string ) {
	const states = new Map< string, ReferenceState >();
	const listeners = new Set< () => void >();
	const wanted = new Set< string >();
	/** Changes whose words all show, each with its version. */
	const seen = new Set< string >();
	/** Counts the changes of a person, because an answer from before must not replace what came of it. */
	const versions = new Map< string, number >();
	let timer: ReturnType< typeof setTimeout > | undefined;

	const set = ( key: string, state: ReferenceState ) => {
		if ( JSON.stringify( states.get( key ) ) !== JSON.stringify( state ) ) {
			states.set( key, state );
			listeners.forEach( ( listener ) => listener() );
		}
	};

	async function load() {
		timer = undefined;
		const all = [ ...wanted ];
		wanted.clear();
		for ( let i = 0; i < all.length; i += MAX ) {
			const references = all.slice( i, i + MAX );
			const before = references.map( ( key ) => versions.get( key ) );
			let answer: Record< string, Resolved > = {};
			let message = '';
			try {
				answer = await apiFetch( {
					path: '/wp/v2/references',
					method: 'POST',
					data: { conversation: getConversation(), references },
				} );
			} catch ( error ) {
				message = getMessage( error );
			}
			references.forEach( ( key, index ) => {
				if ( versions.get( key ) !== before[ index ] ) {
					return;
				}
				if ( answer[ key ] ) {
					set( key, answer[ key ] );
				} else if ( ( states.get( key ) ?? LOADING ) === LOADING ) {
					// What shows already stays, because it was true a moment ago.
					set( key, { state: 'error', message } );
				}
			} );
		}
	}

	const want = ( keys: string[] ) => {
		keys.forEach( ( key ) => wanted.add( key ) );
		if ( keys.length ) {
			// Those of one text go together.
			timer ??= setTimeout( () => void load(), 20 );
		}
	};

	return {
		subscribe( listener: () => void ) {
			listeners.add( listener );
			return () => void listeners.delete( listener );
		},
		get: ( key: string ): ReferenceState => states.get( key ) ?? LOADING,
		/**
		 * Returns the change of a page that the text is about, so that a preview can show its place.
		 *
		 * @param page The page.
		 */
		getChangeOf( page: number ): ChangeData | undefined {
			for ( const state of [ ...states.values() ].reverse() ) {
				if (
					state.state === 'ready' &&
					state.kind === 'change' &&
					state.data.page === page
				) {
					return state.data;
				}
			}
			return undefined;
		},
		/**
		 * Says whether all words of a change show in the text. Nobody can publish it before that.
		 *
		 * @param change         The change.
		 * @param change.id
		 * @param change.version
		 */
		isSeen: ( { id, version }: ChangeData ) =>
			seen.has( `${ id } ${ version }` ),
		/**
		 * Remembers that all words of a change show.
		 *
		 * @param change         The change.
		 * @param change.id
		 * @param change.version
		 */
		setSeen( { id, version }: ChangeData ) {
			const name = `${ id } ${ version }`;
			if ( ! seen.has( name ) ) {
				seen.add( name );
				listeners.forEach( ( listener ) => listener() );
			}
		},
		/**
		 * Looks things up that nobody has looked up yet.
		 *
		 * @param keys The things.
		 */
		need: ( keys: string[] ) =>
			want( keys.filter( ( key ) => ! states.has( key ) ) ),
		retry( key: string ) {
			set( key, LOADING );
			want( [ key ] );
		},
		/** Looks everything up again, because somebody else can have changed it. */
		refresh: () => want( [ ...states.keys() ] ),
		clear() {
			states.clear();
			wanted.clear();
		},
		/**
		 * Does what the person has chosen.
		 *
		 * @param key         The thing.
		 * @param action      What to do.
		 * @param version     What the person has seen.
		 * @param isConfirmed Whether they agreed to the question.
		 */
		async act(
			key: string,
			action: Action,
			version: string,
			isConfirmed = false
		): Promise< Answer > {
			versions.set( key, ( versions.get( key ) ?? 0 ) + 1 );
			try {
				const answer = await apiFetch< Answer >( {
					path: '/wp/v2/references/act',
					method: 'POST',
					data: {
						conversation: getConversation(),
						reference: key,
						action,
						version,
						is_confirmed: isConfirmed,
					},
				} );
				versions.set( key, versions.get( key )! + 1 );
				set( key, answer.reference );
				// The page with all requests says how many suggestions wait.
				document.dispatchEvent(
					new window.CustomEvent( 'wp-assistant-changed', {
						detail: { id: getConversation() },
					} )
				);
				return answer;
			} catch ( error ) {
				// Somebody else can have decided, or the page is another one now.
				want( [ key ] );
				throw error;
			}
		},
	};
}

export type References = ReturnType< typeof createReferences >;

/**
 * Follows whether all words of a change show.
 *
 * @param references Knows it.
 * @param change     The change.
 */
export const useIsSeen = ( references: References, change: ChangeData ) =>
	useSyncExternalStore(
		references.subscribe,
		useCallback( () => references.isSeen( change ), [ references, change ] )
	);

export const useReference = ( references: References, key: string ) =>
	useSyncExternalStore(
		references.subscribe,
		useCallback( () => references.get( key ), [ references, key ] )
	);
