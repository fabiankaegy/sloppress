import { render, renderHook } from 'vitest-browser-react';
import { page, userEvent } from 'vitest/browser';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import '@wordpress/theme/design-tokens.css';
import '@wordpress/components/src/style.scss';
import { registerBundle } from '../bundles';
import { showMessage, useMessages, type Message } from '../messages';
import * as overlays from '../overlays';
import { AdminScreen, type HeaderAction, type ScreenData } from '../screen';
import type { AdminScreenState } from '../use-admin-screen';
import '../style.css';

const screen = {
	title: 'General Settings',
	colorScheme: 'modern',
	hasScreenSettings: false,
	listWidth: { name: 'test', value: 0 },
	hasHelp: true,
	primaryAction: { label: 'Add Post', url: '#add' },
	classicUrl: '#classic',
	classicLabel: 'Switch to the classic screen',
} as ScreenData;

const Frame = ( {
	messages = [],
	removeMessage = () => {},
	...props
}: Partial< Pick< AdminScreenState, 'messages' | 'removeMessage' > > & {
	actions?: HeaderAction[];
	footer?: string;
	title?: React.ReactNode;
	navigation?: React.ComponentProps< typeof AdminScreen >[ 'navigation' ];
} ) => (
	<AdminScreen
		{ ...props }
		admin={
			{ screen, messages, removeMessage } as unknown as AdminScreenState
		}
	>
		<p>Content</p>
	</AdminScreen>
);

const options = () =>
	page.getByRole( 'button', { name: 'Options', exact: true } );
const item = ( name: string ) => page.getByRole( 'menuitem', { name } );

/** What WordPress prints for the help. */
beforeEach( () => {
	const html = document.createElement( 'div' );
	html.id = 'server-html';
	html.innerHTML = `<button id="contextual-help-link">Help</button>
		<div><div id="contextual-help-wrap" class="hidden"><a href="#more">More about this</a></div></div>`;
	html.hidden = true;
	document.body.append( html );
} );
afterEach( () => {
	document.getElementById( 'server-html' )?.remove();
	vi.useRealTimers();
} );

// This has to be the first one, because the overlays stay.
describe( 'The frame before its overlays have loaded', () => {
	it( 'keeps a button that someone uses, and opens the menu when it is there', async () => {
		( window as any ).wpAdminAppBundles = { overlays: [] };
		await render( <Frame /> );
		const button = options().element() as HTMLElement;
		button.focus();
		registerBundle( 'overlays', undefined );
		expect( button ).toHaveFocus();

		await options().click();
		await expect.element( item( 'Help' ) ).not.toBeInTheDocument();
		registerBundle( 'overlays', overlays );
		await expect.element( item( 'Help' ) ).toBeVisible();
		await userEvent.keyboard( '{Escape}' );
		await expect.element( options() ).toHaveFocus();
	} );
} );

describe( 'The frame', () => {
	beforeEach( () => registerBundle( 'overlays', overlays ) );

	it( 'has icons of 24 pixels in buttons of 32', async () => {
		await render( <Frame /> );
		for ( const button of [
			page.getByRole( 'link', { name: 'Add Post' } ).element(),
			options().element(),
		] ) {
			const { width, height } = button
				.querySelector( 'svg' )!
				.getBoundingClientRect();
			expect( [ width, height ] ).toEqual( [ 24, 24 ] );
			const box = button.getBoundingClientRect();
			expect( box.height ).toBe( 32 );
			expect( button.scrollWidth ).toBeLessThanOrEqual( box.width );
		}
	} );

	it( 'has a menu that works with the keyboard', async () => {
		await render( <Frame /> );
		( options().element() as HTMLElement ).focus();
		await userEvent.keyboard( '{Enter}' );
		await expect.element( item( 'Help' ) ).toHaveFocus();
		await userEvent.keyboard( '{ArrowDown}' );
		await expect
			.element( item( 'Switch to the classic screen' ) )
			.toHaveFocus();
		await userEvent.keyboard( '{ArrowDown}' );
		await expect.element( item( 'Help' ) ).toHaveFocus();
		await userEvent.keyboard( '{End}' );
		await expect
			.element( item( 'Switch to the classic screen' ) )
			.toHaveFocus();
		await userEvent.keyboard( '{Escape}' );
		await expect.element( item( 'Help' ) ).not.toBeInTheDocument();
		await expect.element( options() ).toHaveFocus();
	} );

	it( 'shows the help, and gives it and the focus back', async () => {
		await render( <Frame /> );
		const help = document.getElementById( 'contextual-help-wrap' )!;
		const place = help.parentElement;
		await options().click();
		await item( 'Help' ).click();
		const dialog = page.getByRole( 'dialog', { name: 'Help' } );
		await expect.element( dialog ).toHaveFocus();
		expect( dialog.element().contains( help ) ).toBe( true );
		await expect
			.element( page.getByText( 'More about this' ) )
			.toBeVisible();

		await userEvent.keyboard( '{Escape}' );
		await expect.element( dialog ).not.toBeInTheDocument();
		await expect.element( options() ).toHaveFocus();
		expect( help.parentElement ).toBe( place );
		expect( help ).toHaveClass( 'hidden' );
	} );

	it( 'has quiet links to the other views', async () => {
		await render(
			<Frame
				navigation={ {
					currentHref: '#all',
					items: [
						{ label: 'All', href: '#all' },
						{ label: 'Drafts', href: '#drafts' },
					],
				} }
			/>
		);
		const getColor = ( name: string ) =>
			getComputedStyle( page.getByRole( 'link', { name } ).element() )
				.color;
		expect( getColor( 'Drafts' ) ).toBe( 'rgb(110, 110, 110)' );
		expect( getColor( 'All' ) ).toBe( 'rgb(30, 30, 30)' );
	} );

	it( 'has what the screens of the site need', async () => {
		// On a phone, only the main button stays in the header.
		await page.viewport( 1280, 800 );
		await render(
			<Frame
				title={ <em>Styles</em> }
				footer="Two changes"
				actions={ [
					{
						id: 'save',
						label: 'Save',
						isPrimary: true,
						variant: 'primary',
						onClick: () => {},
					},
					{
						id: 'add',
						label: 'Add font',
						isPrimary: true,
						hasPlus: true,
						onClick: () => {},
					},
				] }
			/>
		);
		await expect
			.element( page.getByRole( 'heading', { name: 'Styles' } ) )
			.toBeVisible();
		await expect.element( page.getByText( 'Two changes' ) ).toBeVisible();
		const hasIcon = ( name: string ) =>
			!! page
				.getByRole( 'button', { name } )
				.element()
				.querySelector( 'svg' );
		expect( hasIcon( 'Save' ) ).toBe( false );
		expect( hasIcon( 'Add font' ) ).toBe( true );
	} );
} );

describe( 'A message of the frame', () => {
	const message = { id: '1', content: 'Saved.' };
	const undo = { label: 'Undo', onClick: () => {} };

	it( 'goes away, and later when it has a button', async () => {
		vi.useFakeTimers();
		const removeMessage = vi.fn();
		await render(
			<Frame
				messages={ [
					message,
					{ id: '2', content: 'Deleted.', actions: [ undo ] },
				] }
				removeMessage={ removeMessage }
			/>
		);
		vi.advanceTimersByTime( 5900 );
		expect( removeMessage ).not.toHaveBeenCalled();
		vi.advanceTimersByTime( 200 );
		expect( removeMessage.mock.calls ).toEqual( [ [ '1' ] ] );
		vi.advanceTimersByTime( 4000 );
		expect( removeMessage ).toHaveBeenLastCalledWith( '2' );
	} );

	it( 'waits while someone reads it', async () => {
		vi.useFakeTimers();
		const removeMessage = vi.fn();
		await render(
			<Frame messages={ [ message ] } removeMessage={ removeMessage } />
		);
		const snackbar = page.getByTestId( 'snackbar' ).element();
		( snackbar as HTMLElement ).focus();
		await expect.element( page.getByTestId( 'snackbar' ) ).toHaveFocus();
		vi.advanceTimersByTime( 60000 );
		expect( removeMessage ).not.toHaveBeenCalled();
		( snackbar as HTMLElement ).blur();
		await vi.advanceTimersByTimeAsync( 100 );
		vi.advanceTimersByTime( 6000 );
		expect( removeMessage ).toHaveBeenCalledWith( '1' );
	} );

	it( 'closes with a click, and keeps the focus when it was on it', async () => {
		const removeMessage = vi.fn();
		await render(
			<Frame
				messages={ [ { ...message, actions: [ undo ] } ] }
				removeMessage={ removeMessage }
			/>
		);
		await page.getByRole( 'button', { name: 'Undo' } ).click();
		expect( removeMessage.mock.calls ).toEqual( [ [ '1' ] ] );
		await expect
			.element( page.getByTestId( 'snackbar-list' ) )
			.toHaveFocus();
	} );

	it( 'does not show without a text', async () => {
		const { result, act } = await renderHook( () => useMessages() );
		await act( () => {
			// The answer of a server that somebody took for a message.
			showMessage( { id: 1 } as unknown as Message );
			showMessage( '' );
			showMessage( 'Saved.' );
		} );
		expect( result.current.map( ( { content } ) => content ) ).toEqual( [
			'Saved.',
		] );
	} );

	it( 'lets its action move the focus', async () => {
		const onClick = () => ( options().element() as HTMLElement ).focus();
		await render(
			<Frame
				messages={ [
					{ ...message, actions: [ { ...undo, onClick } ] },
				] }
			/>
		);
		await page.getByRole( 'button', { name: 'Undo' } ).click();
		await expect.element( options() ).toHaveFocus();
	} );
} );
