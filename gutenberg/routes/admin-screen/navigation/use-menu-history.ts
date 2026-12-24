import { useCallback, useState } from '@wordpress/element';
import type { MenuState } from './types';

/** All states since someone saved the menu. The first one is the one that is saved. */
interface History {
	entries: { state: MenuState; key?: string }[];
	current: number;
}

const startHistory = ( state: MenuState ): History => ( {
	entries: [ { state } ],
	current: 0,
} );

/**
 * Holds the menu with the changes that nobody saved.
 *
 * @param saved The menu that is saved.
 */
export function useMenuHistory( saved: MenuState ) {
	const [ { entries, current }, setHistory ] = useState( () =>
		startHistory( saved )
	);

	/**
	 * Changes the menu. Several changes in a row with the same key are one step for undo, such as
	 * the letters of a name.
	 */
	const change = useCallback(
		( changes: Partial< MenuState >, key?: string ) =>
			setHistory( ( old ) => {
				const last = old.entries[ old.current ];
				const names = Object.keys( changes ) as ( keyof MenuState )[];
				if (
					names.every(
						( name ) => changes[ name ] === last.state[ name ]
					)
				) {
					return old;
				}
				const state = { ...last.state, ...changes };
				const start = old.current + ( key && last.key === key ? 0 : 1 );
				return {
					entries: [
						...old.entries.slice( 0, start ),
						{ state, key },
					],
					current: start,
				};
			} ),
		[]
	);
	const undo = useCallback(
		( steps: number ) =>
			setHistory( ( old ) => ( {
				...old,
				current: Math.min(
					Math.max( old.current + steps, 0 ),
					old.entries.length - 1
				),
			} ) ),
		[]
	);
	const reset = useCallback(
		( state: MenuState ) => setHistory( startHistory( state ) ),
		[]
	);

	return {
		state: entries[ current ].state,
		change,
		undo,
		reset,
		canUndo: current > 0,
		canRedo: current < entries.length - 1,
	};
}
