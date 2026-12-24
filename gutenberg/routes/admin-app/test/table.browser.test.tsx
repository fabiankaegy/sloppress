import { render } from 'vitest-browser-react';
import { page, userEvent } from 'vitest/browser';
import type { Action, Field, View } from '@wordpress/dataviews';
import { useState } from '@wordpress/element';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import '@wordpress/theme/design-tokens.css';
import '../../../packages/dataviews/src/style.scss';
import '../../../../src/wp-admin/css/admin-design.css';
import '../style.css';
import { AdminList } from '../list';

interface Item {
	id: string;
	title: string;
	owner: string;
	count: string;
}

const ITEMS: Item[] = [ 'One', 'Two' ].map( ( title ) => ( {
	id: title,
	title,
	owner: 'Ana',
	count: '12',
} ) );
const FIELDS: Field< Item >[] = [
	{ id: 'title', label: 'Title', filterBy: false },
	{ id: 'owner', label: 'Owner', filterBy: false },
	{
		id: 'count',
		label: 'Count',
		filterBy: false,
		render: ( { item } ) => <a href="#count">{ item.count }</a>,
	},
];
const ACTIONS: Action< Item >[] = [
	{ id: 'reply', label: 'Reply', isPrimary: true, callback: () => {} },
	{ id: 'copy', label: 'Copy', callback: () => {} },
];

function List() {
	const [ view, setView ] = useState< View >( {
		type: 'table',
		titleField: 'title',
		fields: [ 'owner', 'count' ],
	} );
	return (
		<div className="admin-app">
			<div style={ { flex: 1, height: 500 } }>
				<AdminList< Item >
					data={ ITEMS }
					fields={ FIELDS }
					actions={ ACTIONS }
					view={ view }
					onChangeView={ setView }
					paginationInfo={ { totalItems: 2, totalPages: 1 } }
					defaultLayouts={ { table: {} } }
				/>
			</div>
		</div>
	);
}

const getRow = () => page.getByRole( 'row', { name: /Two/ } );
const getReply = () => getRow().getByRole( 'button', { name: 'Reply' } );
const getCells = () =>
	Array.from( getRow().element().children, ( cell ) => {
		const { x, y, width, height } = cell.getBoundingClientRect();
		return [ x, y, width, height ];
	} );

const isShown = () =>
	getReply().element().checkVisibility( {
		opacityProperty: true,
		visibilityProperty: true,
	} );

/** Moves the pointer below the list. */
const leave = () =>
	userEvent.hover( document.documentElement, {
		position: { x: 1, y: 590 },
	} );

describe( 'The actions of a row', () => {
	beforeEach( () => page.viewport( 1000, 600 ) );
	afterEach( leave );

	it( 'show on top of it, and nothing moves', async () => {
		await render( <List /> );
		const cells = getCells();
		const menu = getRow().getByRole( 'button', { name: 'Actions' } );
		// The menu, and the edge of the list.
		expect( cells.at( -1 )![ 2 ] ).toBeLessThan( 64 );
		expect( isShown() ).toBe( false );
		await expect.element( menu ).toBeVisible();

		await getRow().getByText( 'Ana' ).hover();
		expect( isShown() ).toBe( true );
		expect( getCells() ).toEqual( cells );
		const overlay = getReply().element().parentElement!;
		expect( getComputedStyle( overlay ).backgroundColor ).toMatch(
			/^rgb\(/
		);
		expect( overlay.getBoundingClientRect().left ).toBeLessThan(
			cells.at( -1 )![ 0 ]
		);
	} );

	it( 'show with the focus, but never cover what has it', async () => {
		await render( <List /> );
		await getRow().getByRole( 'link', { name: '12' } ).click();
		await leave();
		expect( isShown() ).toBe( false );
		await userEvent.keyboard( '{Tab}' );
		await expect.element( getReply() ).toHaveFocus();
		expect( isShown() ).toBe( true );
	} );
} );
