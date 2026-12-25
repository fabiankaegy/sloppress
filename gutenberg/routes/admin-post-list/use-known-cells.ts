import { useState } from '@wordpress/element';
import type { Item, View } from './types';

/**
 * Adds the cells of an earlier answer to the ones of the posts that the server has sent now. It only
 * sends what the view shows, and a table without the rest would first be narrow and then move.
 *
 * @param items    The posts from the server.
 * @param view     The view that they are for.
 * @param previous The posts from before.
 * @return The posts, with more cells than the view shows.
 */
export function addKnownCells(
	items: Item[],
	view: View,
	previous: Item[]
): Item[] {
	const shown = new Set( [
		...( view.fields ?? [] ),
		...( view.showMedia || view.type === 'grid'
			? [ 'featured_media' ]
			: [] ),
	] );
	const known = new Map(
		previous.map( ( item ) => [ item.id, item.cells ] )
	);
	return items.map( ( item ) => ( {
		...item,
		cells: {
			...Object.fromEntries(
				Object.entries( known.get( item.id ) ?? {} ).filter(
					( [ id ] ) => ! shown.has( id )
				)
			),
			...item.cells,
		},
	} ) );
}

/**
 * Returns the posts from the server, with what is known about them from other views.
 *
 * @param serverItems The posts from the server.
 * @param view        The view that they are for.
 */
export function useKnownCells( serverItems: Item[], view: View ): Item[] {
	const [ last, setLast ] = useState( { serverItems, items: serverItems } );
	if ( last.serverItems === serverItems ) {
		return last.items;
	}
	const items = addKnownCells( serverItems, view, last.items );
	setLast( { serverItems, items } );
	return items;
}
