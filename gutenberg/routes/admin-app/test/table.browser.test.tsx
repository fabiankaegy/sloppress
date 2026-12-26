import { render } from 'vitest-browser-react';
import { page, userEvent } from 'vitest/browser';
import type { Action, Field, View } from '@wordpress/dataviews';
import { useState } from '@wordpress/element';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import '@wordpress/theme/design-tokens.css';
import '../../../packages/dataviews/src/style.scss';
import '../../../../src/wp-admin/css/admin-design.css';
import '../style.css';
import '../content-limits.css';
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
	{ id: 'copy', label: 'Copy', supportsBulk: true, callback: () => {} },
];

function List( props: {
	phoneFields?: () => string[];
	getPhoneUnit?: ( item: Item, field: string ) => string | undefined;
	fields?: Field< Item >[];
	isLoading?: boolean;
} ) {
	const [ view, setView ] = useState< View >( {
		type: 'table',
		titleField: 'title',
		fields: [ 'owner', 'count' ],
		layout: { styles: { count: { align: 'end' } } },
	} );
	return (
		<div className="admin-app">
			<div
				style={ {
					flex: 1,
					height: 500,
					containerType: 'inline-size',
				} }
			>
				<AdminList< Item >
					data={ ITEMS }
					fields={ FIELDS }
					actions={ ACTIONS }
					view={ view }
					onChangeView={ setView }
					paginationInfo={ { totalItems: 2, totalPages: 1 } }
					defaultLayouts={ { table: {} } }
					{ ...props }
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

it( 'keeps a long text of a column that phones show in its cell', async () => {
	await page.viewport( 1280, 800 );
	const fields = FIELDS.map( ( field ) =>
		field.id === 'owner'
			? { ...field, getValue: () => 'Northern Region '.repeat( 20 ) }
			: field
	);
	await render(
		<div style={ { container: 'admin-app-surface / inline-size' } }>
			<List fields={ fields } phoneFields={ () => [ 'owner' ] } />
		</div>
	);
	const value = document.querySelector( '.admin-app__phone-value' )!;
	const { right, height } = value.getBoundingClientRect();
	expect( right ).toBeLessThanOrEqual(
		value.closest( 'td' )!.getBoundingClientRect().right
	);
	// Three lines.
	expect( height ).toBeLessThan( 60 );
} );

describe( 'The actions of a row', () => {
	beforeEach( async () => {
		await page.viewport( 1000, 600 );
		// Another file can leave it where the row is going to be.
		await leave();
	} );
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
		const link = getRow().getByRole( 'link', { name: '12' } );
		( link.element() as HTMLElement ).focus();
		expect( isShown() ).toBe( false );
		await userEvent.keyboard( '{Tab}' );
		await expect.element( getReply() ).toHaveFocus();
		expect( isShown() ).toBe( true );
	} );
} );

describe( 'A list on a phone', () => {
	beforeEach( () => page.viewport( 390, 600 ) );
	afterEach( () => page.viewport( 1000, 600 ) );

	const getTop = ( text: string | RegExp ) =>
		getRow()
			.getByText( text )
			.element()
			.closest( 'td' )!
			.getBoundingClientRect().top;

	it( 'has the first two columns below the title, and no header', async () => {
		await render( <List /> );
		await expect.element( getRow().getByText( 'Ana' ) ).toBeVisible();
		expect( getTop( 'Ana' ) ).toBeGreaterThan( getTop( 'Two' ) );
		// A number has its label.
		await expect.element( getRow().getByText( 'Count' ) ).toBeVisible();
		await expect.element( getRow().getByText( '12' ) ).toBeVisible();
		expect( document.querySelector( 'thead' )!.checkVisibility() ).toBe(
			false
		);
		const container = document.querySelector(
			'.dataviews-layout__container'
		)!;
		expect( container.scrollWidth ).toBe( container.clientWidth );
	} );

	it( 'has a long title that ends before the menu', async () => {
		const fields = FIELDS.map( ( field ) =>
			field.id === 'title'
				? {
						...field,
						getValue: () => 'Donaudampfschifffahrt'.repeat( 4 ),
					}
				: field
		);
		await render( <List fields={ fields } /> );
		const title = document.querySelector( '.dataviews-title-field' )!;
		const menu = page
			.getByRole( 'button', { name: 'Actions' } )
			.first()
			.element();
		expect( title.getBoundingClientRect().right ).toBeLessThanOrEqual(
			menu.getBoundingClientRect().left
		);
	} );

	it( 'only has what its list has chosen', async () => {
		await render( <List phoneFields={ () => [ 'count' ] } /> );
		await expect.element( getRow().getByText( '12' ) ).toBeVisible();
		await expect.element( getRow().getByText( 'Ana' ) ).not.toBeVisible();
	} );

	it( 'has the values on one line, with what a number counts', async () => {
		await render(
			<List
				getPhoneUnit={ ( _item, field ) =>
					field === 'count' ? 'replies' : undefined
				}
			/>
		);
		await expect
			.element( getRow().getByText( '12 replies' ) )
			.toBeVisible();
		await expect
			.element( getRow().getByText( 'Count' ) )
			.not.toBeInTheDocument();
		expect( getTop( '12 replies' ) ).toBe( getTop( 'Ana' ) );
		// There is a dot between two values, and none after the last one.
		const getEnd = ( text: string ) =>
			getComputedStyle(
				getRow()
					.getByText( text )
					.element()
					.closest( '.admin-app__phone-value' )!,
				'::after'
			).content;
		expect( getEnd( 'Ana' ) ).toContain( '·' );
		expect( getEnd( '12 replies' ) ).toBe( 'none' );
	} );

	it( 'keeps its cells and the focus when the server sends the same fields again', async () => {
		const { rerender } = await render( <List /> );
		const link = getRow().getByRole( 'link', { name: '12' } );
		const element = link.element() as HTMLElement;
		element.focus();

		await rerender(
			<List fields={ FIELDS.map( ( field ) => ( { ...field } ) ) } />
		);

		expect( link.element() ).toBe( element );
		await expect.element( link ).toHaveFocus();
	} );

	it( 'gives the focus back when it has loaded', async () => {
		const { rerender } = await render( <List /> );
		const link = getRow().getByRole( 'link', { name: '12' } );
		const element = link.element() as HTMLElement;
		element.focus();

		await rerender( <List isLoading /> );
		// The browser takes it away.
		await expect.poll( () => element.matches( ':focus' ) ).toBe( false );
		await rerender( <List /> );

		await expect.element( link ).toHaveFocus();
	} );

	it( 'has the actions for selected items at the bottom, and nothing moves', async () => {
		await render( <List /> );
		await expect.element( getRow().getByText( 'Two' ) ).toBeVisible();
		const cells = getCells();
		await getRow().getByRole( 'checkbox' ).click();
		const bar = page.getByRole( 'button', { name: '1 item selected' } );
		await expect.element( bar ).toBeVisible();
		expect( getCells() ).toEqual( cells );
		expect( bar.element().getBoundingClientRect().top ).toBeGreaterThan(
			getRow().element().getBoundingClientRect().bottom
		);
	} );
} );
