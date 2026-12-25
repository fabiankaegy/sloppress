import { useCallback, useEffect, useRef } from '@wordpress/element';
// eslint-disable-next-line @typescript-eslint/no-restricted-imports -- `@wordpress/element` does not have it yet.
import { useOptimistic } from 'react';

export interface ListState< Row > {
	rows: Row[];
	/** The number of items on all pages. */
	total: number;
	/** The number of items in each view, by its name. */
	counts: Record< string, number | null | undefined >;
	/** Whether the server still has to make a change. */
	isChanged?: boolean;
}

/** A change of some rows. Each one says what is the case after it, because it can run twice. */
export interface ListChange< Row > {
	/** Returns the row after the change, the same one when it does not change, or null when it leaves the list. */
	update?: ( row: Row ) => Row | null;
	/** Rows that come back, with the place where they were. */
	insert?: { row: Row; index: number }[];
	/** How many rows the page can have after that. */
	limit?: number;
	/** What a row that changes adds to the number of items in the views. */
	getCounts?: ( row: Row ) => Record< string, number >;
	/** What rows on other pages that change too add to the number of items. */
	elsewhere?: { total: number; counts: Record< string, number > };
}

/**
 * Applies a change to a list.
 *
 * @param state            The list.
 * @param change
 * @param change.update
 * @param change.insert
 * @param change.limit
 * @param change.getCounts
 * @param change.elsewhere
 * @param getId            Returns the ID of a row.
 * @return The list after the change.
 */
export function changeList< Row extends object >(
	state: ListState< Row >,
	{ update, insert = [], limit, getCounts, elsewhere }: ListChange< Row >,
	getId: ( row: Row ) => string
): ListState< Row > {
	const counts = { ...state.counts };
	const addCounts = ( numbers: Record< string, number > = {} ) => {
		for ( const [ view, number ] of Object.entries( numbers ) ) {
			const before = counts[ view ];
			// A view has no number when nobody counted it.
			if ( typeof before === 'number' ) {
				counts[ view ] = Math.max( 0, before + number );
			}
		}
	};
	const count = ( row: Row ) => addCounts( getCounts?.( row ) );
	addCounts( elsewhere?.counts );

	const rows = state.rows.flatMap( ( row ) => {
		const changed = update ? update( row ) : row;
		if ( changed !== row ) {
			count( row );
		}
		return changed === null ? [] : [ changed ];
	} );
	const removed = state.rows.length - rows.length;

	const ids = new Set( rows.map( getId ) );
	const missing = insert.filter( ( { row } ) => ! ids.has( getId( row ) ) );
	for ( const { row, index } of missing ) {
		rows.splice( index, 0, row );
		count( row );
	}
	return {
		rows: rows.slice( 0, limit ),
		total: Math.max(
			0,
			state.total - removed + missing.length + ( elsewhere?.total ?? 0 )
		),
		counts,
		isChanged: true,
	};
}

/**
 * Returns what brings back the rows that a change took out of a list.
 *
 * @param change           The change.
 * @param change.getCounts
 * @param change.elsewhere
 * @param rows             The rows before the change.
 * @param removed          Those that come back.
 * @return The change that takes it back.
 */
export function revertChange< Row >(
	{ getCounts, elsewhere }: ListChange< Row >,
	rows: Row[],
	removed: Row[]
): ListChange< Row > {
	const negate = ( numbers: Record< string, number > ) =>
		Object.fromEntries(
			Object.entries( numbers ).map( ( [ view, number ] ) => [
				view,
				-number,
			] )
		);
	return {
		insert: removed.map( ( row ) => ( {
			row,
			index: rows.indexOf( row ),
		} ) ),
		limit: rows.length,
		getCounts: getCounts && ( ( row ) => negate( getCounts( row ) ) ),
		elsewhere: elsewhere && {
			total: -elsewhere.total,
			counts: negate( elsewhere.counts ),
		},
	};
}

/**
 * Moves the focus to a row, when it was in something that is gone, or on the button that brought
 * a row back.
 *
 * @param index The number of the row.
 */
export function focusRow( index: number ) {
	const { activeElement, body } = document;
	if (
		activeElement !== body &&
		! activeElement?.closest( '.admin-app__snackbars' )
	) {
		return;
	}
	const rows = document.querySelectorAll< HTMLElement >(
		'#wp-admin-app :is( .dataviews-view-table tbody tr, .dataviews-view-grid__card[tabindex] )'
	);
	const row = rows[ Math.min( index, rows.length - 1 ) ];
	// The last button opens the menu with all actions.
	const buttons = row?.querySelectorAll< HTMLElement >(
		'.dataviews-item-actions button'
	);
	const target = row?.matches( '[tabindex]' )
		? row
		: buttons?.[ buttons.length - 1 ];
	target?.focus( { preventScroll: true } );
	if ( target && target.ownerDocument.activeElement !== target ) {
		// The actions of a row are hidden while something is selected.
		row.querySelector< HTMLElement >( '[role="checkbox"]' )?.focus( {
			preventScroll: true,
		} );
	}
}

/**
 * The list of a screen, with changes that the server has not made yet.
 *
 * `show()` belongs into the function for `change()` or `submit()` of `useAdminScreen()`. The
 * change stays until that function is done. The server has sent the new list by then, or it
 * could not make the change, and the list is as it was before.
 *
 * @param list  What the server sent.
 * @param getId Returns the ID of a row. A function outside of the component.
 * @return The list, and the function that shows a change.
 */
export function useOptimisticList< Row extends object >(
	list: ListState< Row >,
	getId: ( row: Row ) => string
) {
	const reduce = useCallback(
		( state: ListState< Row >, change: ListChange< Row > ) =>
			changeList( state, change, getId ),
		[ getId ]
	);
	const [ state, show ] = useOptimistic( list, reduce );

	const rowsRef = useRef( state.rows );
	useEffect( () => {
		const before = rowsRef.current.map( getId );
		const after = state.rows.map( getId );
		rowsRef.current = state.rows;
		const index = Array.from( {
			length: Math.max( before.length, after.length ),
		} ).findIndex( ( _, i ) => before[ i ] !== after[ i ] );
		if ( state.isChanged && index !== -1 ) {
			focusRow( index );
		}
	}, [ state, getId ] );

	return [ state, show ] as const;
}
