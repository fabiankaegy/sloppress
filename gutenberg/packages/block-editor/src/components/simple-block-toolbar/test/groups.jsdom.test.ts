import { describe, expect, it } from 'vitest';
import { getLayoutEntries, getOptionsGroups } from '../groups';
import type { Group, Item } from '../menu';

const item = ( id: string, section?: string ): Item => ( {
	id,
	label: id,
	section,
} );
const NO_PARENT: Group = { id: 'parent', items: [] };
const outline = ( items: Item[] ): any[] =>
	items.map( ( { id, groups } ) =>
		groups
			? {
					[ id ]: groups.map( ( group: Group ) =>
						outline( group.items )
					),
				}
			: id
	);

describe( 'getOptionsGroups', () => {
	it( 'sorts controls and settings, and leaves out empty groups', () => {
		const groups = getOptionsGroups(
			[
				item( 'Bold', 'format' ),
				item( 'From a plugin' ),
				item( 'Width', 'align-block' ),
				item( 'Text', 'align' ),
			],
			[
				{ id: '0', items: [ item( 'Copy' ), item( 'Lock', 'more' ) ] },
				{ id: '1', items: [ item( 'Add before', 'insert' ) ] },
			],
			'Paragraph',
			NO_PARENT
		);
		expect(
			groups.map( ( { label, items } ) => [ label, outline( items ) ] )
		).toEqual( [
			[ 'Paragraph', [ 'From a plugin' ] ],
			[ 'Align', [ 'Text', 'Width' ] ],
			[
				undefined,
				[
					{ format: [ [ 'Bold' ] ] },
					{ insert: [ [ 'Add before' ] ] },
				],
			],
			[ undefined, [ 'Copy' ] ],
			[ undefined, [ { more: [ [ 'Lock' ] ] } ] ],
		] );
	} );
} );

describe( 'getOptionsGroups for blocks with a parent, or several blocks', () => {
	it( 'shows the controls of the parent under its name', () => {
		const groups = getOptionsGroups( [], [], 'Button', {
			id: 'parent',
			label: 'Buttons',
			items: [
				{
					...item( 'vertical', 'layout' ),
					label: 'Vertical',
					name: 'Align vertically',
				},
			],
		} );
		expect(
			groups.map( ( { label, items } ) => [
				label,
				items.map( ( { label: itemLabel }: Item ) => itemLabel ),
			] )
		).toEqual( [ [ 'Buttons', [ 'Align vertically' ] ] ] );
	} );

	it( 'has one item for all ways to group blocks', () => {
		const settings = [
			{ id: '0', items: [ item( 'Copy' ), item( 'Group', 'group' ) ] },
		];
		const getItems = ( entries: Item[] ) =>
			outline(
				getOptionsGroups( entries, settings, 'Blocks', NO_PARENT )[ 0 ]
					.items
			);
		expect( getItems( [] ) ).toEqual( [ 'Copy', 'Group' ] );
		expect(
			getItems( [ item( 'As group', 'group' ), item( 'Row', 'group' ) ] )
		).toEqual( [ 'Copy', { group: [ [ 'As group', 'Row' ] ] } ] );
	} );
} );

describe( 'getLayoutEntries', () => {
	const width = item( 'Width', 'align-block' );
	const justify = item( 'Justification', 'layout' );

	it( 'has the width only for blocks that arrange others', () => {
		expect( getLayoutEntries( [ justify, width ], true ) ).toEqual( [
			width,
			justify,
		] );
		expect( getLayoutEntries( [ width ], false ) ).toEqual( [] );
	} );
} );
