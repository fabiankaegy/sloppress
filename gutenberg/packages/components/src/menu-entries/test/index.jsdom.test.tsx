import { render } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { createMenuEntriesStore, readMenuItems } from '..';
import { searchMenuItems } from '../searchable-menu';
import MenuGroup from '../../menu-group';
import MenuItem from '../../menu-item';

describe( 'searchMenuItems', () => {
	const groups = [
		{
			id: 'align',
			items: [
				{
					id: 'text',
					label: 'Text',
					name: 'Align text',
					groups: [
						{
							id: '0',
							items: [
								{ id: 'left', label: 'Left' },
								{ id: 'center', label: 'Center' },
							],
						},
					],
				},
				{ id: 'recenter', label: 'Recenter' },
				{ id: 'cafe', label: 'Café', value: 'Open' },
			],
		},
	];
	const search = ( query: string ) =>
		searchMenuItems( groups, query ).map( ( { id, label, value } ) => [
			id,
			label,
			value,
		] );

	it( 'finds items of submenus, and names them with their submenu', () => {
		expect( search( 'cen' ) ).toEqual( [
			[ 'text/center', 'Align text: Center', undefined ],
			[ 'recenter', 'Recenter', undefined ],
		] );
	} );

	it( 'finds an item together with the name of its submenu', () => {
		expect( search( 'align left' ) ).toEqual( [
			[ 'text/left', 'Align text: Left', undefined ],
		] );
	} );

	it( 'ignores accents, and keeps the value', () => {
		expect( search( 'CAFE' ) ).toEqual( [ [ 'cafe', 'Café', 'Open' ] ] );
	} );

	it( 'finds nothing', () => {
		expect( search( 'zebra' ) ).toEqual( [] );
	} );
} );

describe( 'readMenuItems', () => {
	it( 'reads the items of a menu with their groups', () => {
		const onClick = vi.fn();
		const { container } = render(
			<>
				<MenuGroup label="Region">
					<MenuItem
						info="With Iceland"
						shortcut="⌘E"
						data-menu-section="more"
						onClick={ onClick }
					>
						Europe
					</MenuItem>
				</MenuGroup>
				<MenuItem role="menuitemcheckbox" isSelected disabled>
					Asia
				</MenuItem>
			</>
		);
		const groups = readMenuItems( container );
		expect( groups ).toMatchObject( [
			{
				label: 'Region',
				items: [
					{
						label: 'Europe',
						description: 'With Iceland',
						shortcut: '⌘E',
						section: 'more',
						isChecked: undefined,
						isDisabled: false,
					},
				],
			},
			{
				label: undefined,
				items: [ { label: 'Asia', isChecked: true, isDisabled: true } ],
			},
		] );
		groups[ 0 ].items[ 0 ].onSelect?.();
		expect( onClick ).toHaveBeenCalledTimes( 1 );
	} );
} );

describe( 'createMenuEntriesStore', () => {
	it( 'has the entries in the order of the page', () => {
		const store = createMenuEntriesStore();
		const [ first, second ] = [ 'first', 'second' ].map( ( id ) => {
			const element = document.createElement( 'span' );
			document.body.append( element );
			return { id, label: id, element };
		} );
		store.setEntry( second );
		store.setEntry( first );
		expect( store.getEntries() ).toEqual( [ first, second ] );
		store.removeEntry( 'first' );
		expect( store.getEntries() ).toEqual( [ second ] );
		first.element.remove();
		second.element.remove();
	} );
} );
