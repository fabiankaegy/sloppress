import { speak } from '@wordpress/a11y';
import { flushSync, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { inOrder, type AdminScreenState } from '@wordpress/routes-admin-app';
import type { List, Row } from '../types';
import { getSiblings, moveRow, type Block } from './order';
import { moveTableRow } from './plugin-sorting';

/** How the user moves rows. */
export interface RowOrder {
	getSiblings: ( id: string ) => Block[];
	/** Moves a row to a place among its siblings. */
	move: ( id: string, place: number ) => void;
}

/**
 * Lets the user move the rows of a list that the script of a plugin sorts. A row is in its new
 * place right away, and goes back when the plugin could not save it.
 *
 * @param list         The list.
 * @param rows         The rows that show.
 * @param admin        What `useAdminScreen()` returned.
 * @param admin.change
 * @return The rows in their order, and how to move them. There is no way for a list that has another order.
 */
export function useRowOrder(
	list: List,
	rows: Row[],
	{ change }: AdminScreenState
): [ Row[], RowOrder | undefined ] {
	const [ state, setState ] = useState< { list: List; ids: string[] } >();
	// The server has the new order in the next version of the list.
	const ids = state?.list === list ? state.ids : undefined;
	const sorted = useMemo( () => {
		if ( ! ids ) {
			return rows;
		}
		const places = new Map( ids.map( ( id, index ) => [ id, index ] ) );
		return [ ...rows ].sort(
			( a, b ) => places.get( a.id )! - places.get( b.id )!
		);
	}, [ rows, ids ] );

	const order = useMemo(
		(): RowOrder => ( {
			getSiblings: ( id ) => getSiblings( sorted, id ),
			move: ( id, place ) => {
				const before = sorted.map( ( row ) => row.id );
				const after = moveRow( sorted, id, place );
				// Now, so that the row does not jump back after a drag.
				flushSync( () => setState( { list, ids: after.rows } ) );
				speak(
					sprintf(
						/* translators: 1: Name of an item. 2: Its place. 3: Number of items. */
						__( '%1$s is number %2$d of %3$d.' ),
						sorted.find( ( row ) => row.id === id )!.title,
						place + 1,
						after.siblings.length
					),
					'assertive'
				);
				change(
					() =>
						inOrder( () =>
							moveTableRow( id, after.siblings, after.rows )
						).catch( ( error ) => {
							setState( { list, ids: before } );
							throw error;
						} ),
					__( 'The order is as it was before.' )
				);
			},
		} ),
		[ list, sorted, change ]
	);
	return [ sorted, list.isSortable ? order : undefined ];
}
