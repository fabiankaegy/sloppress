import type { ListChange } from '@wordpress/routes-admin-app';
import { getStatus } from './list-view';
import { getTitleStates, Status, Title } from './post-cells';
import type { Item, Screen, ViewListEntry } from './types';

/**
 * Returns what a post adds to the number of posts in the views, when it has another status.
 *
 * @param viewList The views of the post type.
 * @param before   The status before, or undefined when the post was not there.
 * @param after    The status after, or undefined when it is gone.
 * @return The numbers, by the slug of the view.
 */
function getCounts(
	viewList: ViewListEntry[],
	before: string | undefined,
	after: string | undefined
) {
	return Object.fromEntries(
		viewList.map( ( entry ) => {
			const filter = getStatus( entry );
			const has = ( status?: string ) => {
				if ( ! status ) {
					return 0;
				}
				if ( filter ) {
					return Number( [ filter ].flat().includes( status ) );
				}
				// The server counts the others, such as the posts of one author.
				return Number( entry.slug === 'all' && status !== 'trash' );
			};
			return [ entry.slug, has( after ) - has( before ) ];
		} )
	);
}

/** The names of the actions that move a post out of the list, and the status that it has then. */
const STATUS_AFTER: Record< string, string | undefined > = {
	'move-to-trash': 'trash',
	// What it was before the trash is something only the server knows.
	restore: 'draft',
	'permanently-delete': undefined,
};

/**
 * Returns what an action changes in the list.
 *
 * @param screen          The data of the screen.
 * @param screen.viewList
 * @param action          The name of the action.
 * @param items           The posts.
 * @param value           The new title, or the new order.
 */
export function getActionChange(
	{ viewList }: Screen,
	action: string,
	items: Item[],
	value = ''
): ListChange< Item > {
	const ids = new Set( items.map( ( { id } ) => id ) );
	if ( action in STATUS_AFTER ) {
		return {
			update: ( item ) => ( ids.has( item.id ) ? null : item ),
			getCounts: ( { status } ) =>
				getCounts( viewList, status, STATUS_AFTER[ action ] ),
		};
	}
	if ( action === 'rename-post' ) {
		return getEdit( { viewList }, items, { title: value } );
	}
	// The others change what only the server can show.
	return {};
}

/**
 * Returns what an edit changes in the list.
 *
 * @param screen              The data of the screen.
 * @param screen.viewList
 * @param items               The posts.
 * @param changes             The new values.
 * @param changes.title
 * @param changes.status
 * @param changes.statusLabel The name of the status.
 * @param shownStatus         The status of the posts in the open view, when it does not have all.
 */
export function getEdit(
	{ viewList }: Pick< Screen, 'viewList' >,
	items: Item[],
	{
		title,
		status,
		statusLabel = '',
	}: { title?: string; status?: string; statusLabel?: string },
	shownStatus?: string | string[]
): ListChange< Item > {
	const ids = new Set( items.map( ( { id } ) => id ) );
	return {
		update: ( item ) => {
			if (
				! ids.has( item.id ) ||
				( ( title ?? item.title ) === item.title &&
					( status ?? item.status ) === item.status )
			) {
				return item;
			}
			if (
				status &&
				shownStatus &&
				! [ shownStatus ].flat().includes( status )
			) {
				return null;
			}
			const changed = {
				...item,
				title: title ?? item.title,
				status: status ?? item.status,
				...( status && item.statusLabel && { statusLabel } ),
			};
			return {
				...changed,
				cells: {
					...item.cells,
					title: (
						<Title
							title={ changed.title }
							states={ getTitleStates( changed ) }
						/>
					),
					...( status && {
						status: (
							<Status
								status={ status }
								statusLabel={ statusLabel }
							/>
						),
					} ),
				},
			};
		},
		getCounts: ( item ) =>
			getCounts( viewList, item.status, status ?? item.status ),
	};
}
