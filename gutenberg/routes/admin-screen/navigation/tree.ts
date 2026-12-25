import type { MenuItem } from './types';

export type Position = 'before' | 'after' | 'inside';

/** The deepest level that an item can be on. The first level is 0. */
export const MAX_LEVEL = 5;

/** An item with its place in the tree. */
export interface Row {
	item: MenuItem;
	level: number;
	/** The position between its siblings, from 0. */
	index: number;
	siblings: MenuItem[];
	parent: MenuItem | null;
}

/**
 * Lists all items of a tree in the order in which they show.
 *
 * @param items  The items of one level.
 * @param level  The level.
 * @param parent The item that they are in.
 */
export function getRows(
	items: MenuItem[],
	level = 0,
	parent: MenuItem | null = null
): Row[] {
	return items.flatMap( ( item, index ) => [
		{ item, level, index, siblings: items, parent },
		...getRows( item.children, level + 1, item ),
	] );
}

export const findRow = ( items: MenuItem[], uid: string ) =>
	getRows( items ).find( ( row ) => row.item.uid === uid );

/**
 * Whether an item can have a submenu. Blocks and the home link can not.
 *
 * @param item The item.
 */
export const canHaveSubmenu = ( item: MenuItem ) => ! item.content;

/** The blocks that a submenu can have, apart from links. The same as in the editor. */
const BLOCKS_IN_SUBMENUS = [ 'core/page-list', 'core/loginout' ];

/**
 * Whether an item can be on a level, with its own submenu.
 *
 * @param item  The item.
 * @param level The level.
 */
export const canGoTo = ( item: MenuItem, level: number ) =>
	getRows( [ item ], level ).every( ( row ) => row.level <= MAX_LEVEL ) &&
	( level === 0 ||
		item.info?.kind !== 'block' ||
		BLOCKS_IN_SUBMENUS.includes( item.name ) );

/**
 * Whether an item can go into the submenu of another one, with its own submenu.
 *
 * @param item   The item.
 * @param target The row of the other one.
 */
export const canNest = ( item: MenuItem, target: Row ) =>
	canHaveSubmenu( target.item ) && canGoTo( item, target.level + 1 );

export function remove( items: MenuItem[], uid: string ): MenuItem[] {
	return items
		.filter( ( item ) => item.uid !== uid )
		.map( ( item ) =>
			item.children.length
				? { ...item, children: remove( item.children, uid ) }
				: item
		);
}

/**
 * Removes an item, and puts what is in its submenu in its place.
 *
 * @param items The tree.
 * @param uid   The item.
 */
export function unwrap( items: MenuItem[], uid: string ): MenuItem[] {
	return items.flatMap( ( item ) =>
		item.uid === uid
			? item.children
			: { ...item, children: unwrap( item.children, uid ) }
	);
}

/**
 * Returns those of some items that are not in the submenu of another one of them, in their order.
 *
 * @param items The tree.
 * @param uids  The items.
 */
export const getOutermost = (
	items: MenuItem[],
	uids: ReadonlySet< string >
): MenuItem[] =>
	items.flatMap( ( item ) =>
		uids.has( item.uid ) ? [ item ] : getOutermost( item.children, uids )
	);

/**
 * Moves several items with their submenus.
 *
 * @param items    The tree.
 * @param moved    The items. See `getOutermost()`.
 * @param target   The item that they go next to, or null for the end of the menu.
 * @param position Where they go.
 */
export function moveAll(
	items: MenuItem[],
	moved: MenuItem[],
	target: string | null,
	position: Position = 'after'
): MenuItem[] {
	if (
		target &&
		getRows( moved ).some( ( { item } ) => item.uid === target )
	) {
		return items;
	}
	let next = moved.reduce( ( rest, { uid } ) => remove( rest, uid ), items );
	let place = target;
	for ( const item of moved ) {
		next = insert( next, item, place, position );
		if ( position !== 'inside' && place ) {
			place = item.uid;
			position = 'after';
		}
	}
	return next;
}

/**
 * Replaces an item with a changed one.
 *
 * @param items  The tree.
 * @param uid    The item.
 * @param change Returns the changed one.
 */
export function update(
	items: MenuItem[],
	uid: string,
	change: ( item: MenuItem ) => MenuItem
): MenuItem[] {
	return items.map( ( item ) => {
		if ( item.uid === uid ) {
			return change( item );
		}
		return item.children.length
			? { ...item, children: update( item.children, uid, change ) }
			: item;
	} );
}

/**
 * Adds an item next to another one, or as the last one of its submenu.
 *
 * @param items    The tree.
 * @param item     The new item.
 * @param target   The other item, or null for the end of the menu.
 * @param position Where to add it.
 */
export function insert(
	items: MenuItem[],
	item: MenuItem,
	target: string | null,
	position: Position = 'after'
): MenuItem[] {
	if ( ! target ) {
		return [ ...items, item ];
	}
	return items.flatMap( ( current ) => {
		if ( current.uid !== target ) {
			return {
				...current,
				children: insert( current.children, item, target, position ),
			};
		}
		if ( position === 'inside' ) {
			return { ...current, children: [ ...current.children, item ] };
		}
		return position === 'before' ? [ item, current ] : [ current, item ];
	} );
}

/**
 * Moves an item with its submenu. It can not move into itself.
 *
 * @param items    The tree.
 * @param uid      The item.
 * @param target   The item that it goes next to, or null for the end of the menu.
 * @param position Where it goes.
 */
export function move(
	items: MenuItem[],
	uid: string,
	target: string | null,
	position: Position = 'after'
): MenuItem[] {
	const row = findRow( items, uid );
	if (
		! row ||
		uid === target ||
		( target && findRow( row.item.children, target ) )
	) {
		return items;
	}
	return insert( remove( items, uid ), row.item, target, position );
}
