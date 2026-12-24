import { __, _x } from '@wordpress/i18n';
import type { Group, Item } from './menu';

const inSection = ( items: Item[], section?: string ) =>
	items.filter( ( item ) => item.section === section );

/**
 * Sorts everything that can be done with a block into the groups of the Options
 * menu.
 *
 * @param entries        The controls of the toolbar.
 * @param settingsGroups The groups of the block settings menu.
 * @param blockTitle     The name of the block.
 * @param parent         The controls that the block has from its parent.
 */
export function getOptionsGroups(
	entries: Item[],
	settingsGroups: Group[],
	blockTitle: string,
	parent: Group
): Group[] {
	const settings = settingsGroups.flatMap( ( { items } ) => items );
	// For several blocks, there are more ways to group them.
	const groupItems = inSection( entries, 'group' );

	const submenu = ( id: string, label: string, groups: Item[][] ): Item[] => {
		const filled = groups.filter( ( items ) => items.length );
		return filled.length
			? [
					{
						id,
						label,
						isFolder: id !== 'styles',
						groups: filled.map( ( items, index ) => ( {
							id: `${ index }`,
							items,
						} ) ),
					},
				]
			: [];
	};

	const groups: Group[] = [
		// Also everything from plugins that does not say where it belongs.
		{ id: 'block', label: blockTitle, items: inSection( entries ) },
		{
			id: 'align',
			label: __( 'Align' ),
			items: [
				...inSection( entries, 'align' ),
				...inSection( entries, 'align-block' ),
			],
		},
		{
			id: 'change',
			items: [
				...submenu( 'format', __( 'Format' ), [
					inSection( entries, 'format' ),
				] ),
				...submenu( 'styles', __( 'Styles' ), [
					inSection( entries, 'styles' ),
					inSection( settings, 'styles' ),
				] ),
				...submenu( 'insert', _x( 'Insert', 'verb' ), [
					inSection( entries, 'insert' ),
					inSection( settings, 'insert' ),
				] ),
			],
		},
		{
			...parent,
			// They change the parent, and not this block.
			items: parent.items.map( ( item: Item ) => ( {
				...item,
				label: item.name ?? item.label,
			} ) ),
		},
		...settingsGroups.map( ( { id, label, items } ) => ( {
			id: `settings-${ id }`,
			label,
			items: items.flatMap( ( item: Item ) => {
				if ( item.section === 'group' ) {
					return groupItems.length
						? submenu( 'group', item.label, [ groupItems ] )
						: [ item ];
				}
				return item.section ? [] : [ item ];
			} ),
		} ) ),
		{
			id: 'more',
			items: submenu( 'more', __( 'More' ), [
				inSection( settings, 'more' ),
			] ),
		},
	];

	return groups.filter( ( { items } ) => items.length );
}

/**
 * Returns the controls that belong to the Layout button.
 *
 * @param entries     The controls of the toolbar.
 * @param isContainer Whether the block arranges the blocks inside.
 */
export function getLayoutEntries( entries: Item[], isContainer: boolean ) {
	const layout = inSection( entries, 'layout' );
	return isContainer || layout.length
		? [ ...inSection( entries, 'align-block' ), ...layout ]
		: [];
}

/**
 * Puts the options of all these controls into one menu, below each other.
 *
 * @param entries The controls that belong to the Layout button.
 */
export function getLayoutGroups( entries: Item[] ): Group[] {
	return entries.flatMap( ( { id, section, label, groups = [] } ) => {
		const heading = section === 'align-block' ? __( 'Block width' ) : label;
		return groups.map( ( group: Group, index: number ) => ( {
			...group,
			id: `${ id }-${ group.id }`,
			label: index === 0 ? heading : group.label,
		} ) );
	} );
}
