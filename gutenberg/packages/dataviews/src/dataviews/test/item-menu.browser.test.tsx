import { render } from 'vitest-browser-react';
import { page, userEvent } from 'vitest/browser';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { useState } from '@wordpress/element';
import '@wordpress/theme/design-tokens.css';
import DataViews from '../index';
import type { Action, Field } from '../../types';
import '../../style.scss';

const initialViewport = {
	width: window.innerWidth,
	height: window.innerHeight,
};
beforeEach( async () => {
	await page.viewport( 1280, 900 );
} );
afterEach( async () => {
	await page.viewport( initialViewport.width, initialViewport.height );
} );

type Post = { id: string; title: string; author: string };
const posts: Post[] = [ '1', '2', '3' ].map( ( id ) => ( {
	id,
	title: `Post ${ id }`,
	author: `Author ${ id }`,
} ) );
const fields: Field< Post >[] = [
	{ id: 'title', label: 'Title', type: 'text' },
	{ id: 'author', label: 'Author', type: 'text' },
];
const defaultLayouts = {
	table: true,
	grid: true,
	list: true,
	activity: true,
} as const;

function Posts( {
	type,
	onAction = () => {},
	initialSelection = [],
	isLinked = false,
}: {
	type: keyof typeof defaultLayouts;
	onAction?: ( id: string, items: Post[] ) => void;
	initialSelection?: string[];
	isLinked?: boolean;
} ) {
	const [ selection, setSelection ] = useState( initialSelection );
	const actions: Action< Post >[] = [
		{
			id: 'edit',
			label: 'Edit',
			callback: ( items ) => onAction( 'edit', items ),
		},
		{
			id: 'trash',
			label: 'Trash',
			supportsBulk: true,
			// The last one is locked.
			isEligible: ( { id } ) => id !== '3',
			callback: ( items ) => onAction( 'trash', items ),
		},
		{
			id: 'move',
			label: 'Move',
			supportsBulk: true,
			RenderModal: ( { items } ) => <p>{ `Moves ${ items.length }` }</p>,
		},
	];
	return (
		<DataViews
			data={ posts }
			fields={ fields }
			view={ { type, titleField: 'title', fields: [ 'author' ] } }
			onChangeView={ () => {} }
			actions={ actions }
			selection={ selection }
			onChangeSelection={ setSelection }
			isItemClickable={ () => isLinked }
			renderItemLink={ ( { item, ...props } ) => (
				<a { ...props } href={ `#${ item.id }` }>
					{ props.children }
				</a>
			) }
			paginationInfo={ { totalItems: 3, totalPages: 1 } }
			defaultLayouts={ defaultLayouts }
		/>
	);
}

const getMenuItems = () =>
	page
		.getByRole( 'menuitem' )
		.elements()
		.map( ( { textContent } ) => textContent );

/** Sends the event like a browser, and returns whether its own menu shows. */
function rightClick( element: Element, init: MouseEventInit = {} ) {
	const { x, y } = element.getBoundingClientRect();
	const options = {
		bubbles: true,
		cancelable: true,
		button: 2,
		clientX: x + 4,
		clientY: y + 4,
		...init,
	};
	element.dispatchEvent( new MouseEvent( 'mousedown', options ) );
	return element.dispatchEvent( new MouseEvent( 'contextmenu', options ) );
}

it.each( [ 'table', 'grid', 'list', 'activity' ] as const )(
	'opens the actions of an item in the layout %s',
	async ( type ) => {
		const user = userEvent.setup();
		const onAction = vi.fn();
		await render( <Posts type={ type } onAction={ onAction } /> );

		// In a list, an invisible button is above the text.
		await user.click( page.getByText( 'Author 2' ), {
			button: 'right',
			...( type === 'list' && { force: true } ),
		} );
		await expect
			.element( page.getByRole( 'menuitem', { name: 'Trash' } ) )
			.toBeVisible();
		expect( getMenuItems() ).toEqual( [ 'Edit', 'Trash', 'Move…' ] );
		await user.click( page.getByRole( 'menuitem', { name: 'Trash' } ) );
		expect( onAction ).toHaveBeenCalledExactlyOnceWith( 'trash', [
			posts[ 1 ],
		] );
		await expect
			.element( page.getByRole( 'menu' ) )
			.not.toBeInTheDocument();

		// Only what the item has.
		await user.click( page.getByText( 'Author 3' ), {
			button: 'right',
			...( type === 'list' && { force: true } ),
		} );
		await expect
			.element( page.getByRole( 'menuitem', { name: 'Edit' } ) )
			.toBeVisible();
		expect( getMenuItems() ).toEqual( [ 'Edit', 'Move…' ] );
	}
);

it( 'opens the actions for all selected items on one of them', async () => {
	const user = userEvent.setup();
	const onAction = vi.fn();
	await render(
		<Posts
			type="table"
			onAction={ onAction }
			initialSelection={ [ '1', '3' ] }
		/>
	);
	await user.click( page.getByText( 'Author 3' ), { button: 'right' } );
	const menu = page.getByRole( 'menu' );
	await expect.element( menu.getByText( '2 items selected' ) ).toBeVisible();
	expect( getMenuItems() ).toEqual( [ 'Trash', 'Move…' ] );
	await user.click( menu.getByRole( 'menuitem', { name: 'Trash' } ) );
	// Not for the one that is locked.
	expect( onAction ).toHaveBeenCalledExactlyOnceWith( 'trash', [
		posts[ 0 ],
	] );

	await user.click( page.getByText( 'Author 2' ), { button: 'right' } );
	await user.click( menu.getByRole( 'menuitem', { name: 'Edit' } ) );
	expect( onAction ).toHaveBeenLastCalledWith( 'edit', [ posts[ 1 ] ] );
} );

it( 'returns the focus to the item, also after a dialog', async () => {
	const user = userEvent.setup();
	await render( <Posts type="table" /> );
	const checkbox = page.getByRole( 'checkbox', { name: 'Select Post 2' } );
	await user.click( page.getByText( 'Author 2' ), { button: 'right' } );
	await expect.element( page.getByRole( 'menu' ) ).toBeVisible();
	await user.keyboard( '{Escape}' );
	await expect.element( checkbox ).toHaveFocus();

	await user.click( page.getByText( 'Author 2' ), { button: 'right' } );
	await user.click( page.getByRole( 'menuitem', { name: 'Move…' } ) );
	await expect.element( page.getByText( 'Moves 1' ) ).toBeVisible();
	await user.keyboard( '{Escape}' );
	await expect.element( checkbox ).toHaveFocus();
} );

it( 'leaves the menu of the browser on links and selected text, and with Shift', async () => {
	await render( <Posts type="table" isLinked /> );
	const text = page.getByText( 'Author 2' ).element();
	expect(
		rightClick( page.getByRole( 'link', { name: 'Post 2' } ).element() )
	).toBe( true );
	expect( rightClick( text, { shiftKey: true } ) ).toBe( true );
	document.getSelection()?.selectAllChildren( text );
	expect( rightClick( text ) ).toBe( true );
	expect( getMenuItems() ).toEqual( [] );

	// Text that is selected somewhere else does not matter, and neither does a word that
	// the browser selects between the two events.
	document
		.getSelection()
		?.selectAllChildren( page.getByText( 'Author 1' ).element() );
	const selectWord = () => document.getSelection()?.selectAllChildren( text );
	document.addEventListener( 'mousedown', selectWord, { once: true } );
	expect( rightClick( text ) ).toBe( false );
	await expect.element( page.getByRole( 'menu' ) ).toBeVisible();
	expect( document.getSelection()?.type ).not.toBe( 'Range' );
} );
