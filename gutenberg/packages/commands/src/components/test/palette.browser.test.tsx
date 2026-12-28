import { afterEach, describe, expect, it, vi } from 'vitest';
import { page, userEvent } from 'vitest/browser';
import { render } from 'vitest-browser-react';
import { dispatch } from '@wordpress/data';
import { StrictMode } from '@wordpress/element';
import { plus } from '@wordpress/icons';
import { store as commandsStore } from '../../store';
import { CommandMenu } from '../palette';
import type { CommandConfig } from '../../store/types';
import '../palette.scss';

const NAME = 'test/command';

async function openWithIcon(
	icon: unknown,
	category?: CommandConfig[ 'category' ]
) {
	dispatch( commandsStore ).registerCommand( {
		name: NAME,
		label: 'Test command',
		icon,
		category,
		callback: () => {},
	} as CommandConfig );
	dispatch( commandsStore ).open();
	await render( <CommandMenu /> );
	await userEvent.fill( page.getByRole( 'combobox' ), 'Test' );

	// The icon is decorative, so there is no role to query it by.
	const item = page
		.getByRole( 'option', { name: /^Test command/ } )
		.element()
		.querySelector( '.commands-command-menu__item' );
	return {
		hasIconClass: !! item?.classList.contains( 'has-icon' ),
		icon: item?.querySelector( 'svg, .dashicon' ),
	};
}

describe( 'CommandMenu', () => {
	afterEach( () => {
		dispatch( commandsStore ).unregisterCommand( 'test/broken' );
		dispatch( commandsStore ).unregisterCommand( 'test/ask' );
		dispatch( commandsStore ).unregisterCommand( NAME );
		dispatch( commandsStore ).close();
	} );

	it( 'renders an element icon', async () => {
		const { hasIconClass, icon } = await openWithIcon( plus );

		expect( hasIconClass ).toBe( true );
		expect( icon?.tagName ).toBe( 'svg' );
	} );

	it( 'renders a dashicon name at the same size as an element icon', async () => {
		const { hasIconClass, icon } = await openWithIcon( 'admin-site' );

		expect( hasIconClass ).toBe( true );
		expect( icon?.classList.contains( 'dashicons-admin-site' ) ).toBe(
			true
		);
		expect( icon?.getBoundingClientRect().width ).toBe( 24 );
	} );

	it.each( [ false, '' ] )(
		'falls back to the category icon for %j',
		async ( value ) => {
			const { hasIconClass, icon } = await openWithIcon( value, 'view' );

			expect( hasIconClass ).toBe( true );
			expect( icon?.tagName ).toBe( 'svg' );
		}
	);

	it( 'renders no icon for an invalid value without a category icon', async () => {
		const { hasIconClass, icon } = await openWithIcon( false );

		expect( hasIconClass ).toBe( false );
		expect( icon ).toBeFalsy();
	} );

	it( 'moves the focus to the search field, and back when it closes', async () => {
		await render(
			<StrictMode>
				<button>Before</button>
				<CommandMenu />
			</StrictMode>
		);
		const button = page.getByRole( 'button', { name: 'Before' } );
		await userEvent.click( button );
		void dispatch( commandsStore ).open();
		await expect.element( page.getByRole( 'combobox' ) ).toHaveFocus();
		await userEvent.keyboard( '{Escape}' );
		await expect.element( button ).toHaveFocus();
	} );

	it( 'does nothing by accident when Enter comes first', async () => {
		const callback = vi.fn();
		dispatch( commandsStore ).registerCommand( {
			name: NAME,
			label: 'Test command',
			context: 'root',
			callback,
		} );
		dispatch( commandsStore ).open();
		await render( <CommandMenu /> );
		const option = page.getByRole( 'option', { name: 'Test command' } );
		await expect.element( option ).toBeVisible();
		await userEvent.keyboard( '{Enter}' );
		expect( callback ).not.toHaveBeenCalled();
		expect( option.element().ariaSelected ).toBe( 'false' );

		await userEvent.keyboard( '{ArrowDown}{Enter}' );
		expect( callback ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'keeps the first row selected when more come above it', async () => {
		const register = ( command: Partial< CommandConfig > ) =>
			dispatch( commandsStore ).registerCommand( {
				context: 'root',
				url: `#${ command.name }`,
				...command,
			} as CommandConfig );
		register( { name: 'test/broken', label: 'Second' } );
		dispatch( commandsStore ).open();
		await render( <CommandMenu /> );
		const option = ( name: string ) =>
			page.getByRole( 'option', { name, exact: true } );
		const isSelected = [ 'aria-selected', 'true' ] as const;
		await expect
			.element( option( 'Second' ) )
			.toHaveAttribute( ...isSelected );

		// The way back is always the first row.
		register( { name: NAME, label: 'First', category: 'edit' } );
		await expect
			.element( option( 'First' ) )
			.toHaveAttribute( ...isSelected );
		await userEvent.keyboard( '{ArrowDown}' );
		await expect
			.element( option( 'Second' ) )
			.toHaveAttribute( ...isSelected );
	} );

	it( 'selects nothing when a click opens it', async () => {
		dispatch( commandsStore ).registerCommand( {
			name: NAME,
			label: 'Test command',
			context: 'root',
			category: 'view',
			callback: () => {},
		} );
		await render(
			<>
				<button onClick={ () => void dispatch( commandsStore ).open() }>
					Open
				</button>
				<CommandMenu />
			</>
		);
		const button = page.getByRole( 'button', { name: 'Open' } );
		const option = page.getByRole( 'option', { name: 'Test command' } );
		await userEvent.click( button );
		await expect.element( option ).toBeVisible();
		expect( option.element().ariaSelected ).toBe( 'false' );

		await userEvent.keyboard( '{Escape}' );
		await expect.element( button ).toHaveFocus();
		await userEvent.keyboard( '{Enter}' );
		await expect
			.element( option )
			.toHaveAttribute( 'aria-selected', 'true' );
	} );

	it( 'starts with what is open, and has what deletes it last', async () => {
		const names = [ 'test/delete', 'test/other', NAME ];
		names.forEach( ( name ) =>
			dispatch( commandsStore ).registerCommand( {
				name,
				label: name,
				context: 'root',
				category: name === NAME ? 'view' : 'command',
				callback: () => {},
			} )
		);
		dispatch( commandsStore ).open();
		await render( <CommandMenu /> );
		await expect
			.element( page.getByRole( 'option', { name: NAME } ) )
			.toBeVisible();
		expect(
			page
				.getByRole( 'option' )
				.elements()
				.map( ( { textContent } ) => textContent )
		).toEqual( [ NAME, 'test/other', 'test/delete' ] );
		names.forEach( ( name ) =>
			dispatch( commandsStore ).unregisterCommand( name )
		);
	} );

	it( 'goes to the first screen of a menu, also when the screen has an action of it', async () => {
		const register = ( command: Partial< CommandConfig > ) =>
			dispatch( commandsStore ).registerCommand( {
				menu: 'users.php',
				...command,
			} as CommandConfig );
		// Another name than in the tests before, because of "Recent".
		register( { name: 'test/users', label: 'Users', url: 'users.php' } );
		register( {
			name: 'test/broken',
			label: 'Add User',
			url: 'user-new.php',
			path: 'Users',
			context: 'root',
		} );
		dispatch( commandsStore ).open();
		await render( <CommandMenu /> );
		const group = page.getByRole( 'group', { name: 'Go to' } );
		await expect.element( group ).toHaveTextContent( /Users$/ );
		expect( group.getByRole( 'option' ).elements() ).toHaveLength( 1 );
		dispatch( commandsStore ).unregisterCommand( 'test/users' );
	} );

	it( 'works when a plugin has a command without a label', async () => {
		dispatch( commandsStore ).registerCommand( {
			name: 'test/broken',
			callback: () => {},
		} as unknown as CommandConfig );
		await openWithIcon( plus );
		expect( page.getByRole( 'option' ).elements() ).toHaveLength( 1 );
	} );

	it( 'offers what adds something only when nothing matches', async () => {
		dispatch( commandsStore ).registerCommand( {
			name: 'test/broken',
			label: 'Add Test',
			isFallback: true,
			callback: () => {},
		} );
		await openWithIcon( plus );
		expect( page.getByRole( 'option' ).elements() ).toHaveLength( 1 );
		await userEvent.fill( page.getByRole( 'combobox' ), 'zzz' );
		await expect
			.element( page.getByRole( 'option', { name: 'Add Test' } ) )
			.toBeVisible();
	} );

	it( 'has what takes any text below the results', async () => {
		const callback = vi.fn();
		dispatch( commandsStore ).registerCommand( {
			name: 'test/ask',
			label: 'Ask something',
			isForAnyText: true,
			callback,
		} );
		await openWithIcon( plus );
		const all = page.getByRole( 'option' );
		expect( all.elements() ).toHaveLength( 2 );
		expect( all.elements()[ 1 ] ).toHaveTextContent( 'Ask something' );
		await userEvent.fill( page.getByRole( 'combobox' ), '' );
		await expect.element( all.first() ).not.toHaveTextContent( 'Ask' );
		await userEvent.fill( page.getByRole( 'combobox' ), 'zzz' );
		await page.getByRole( 'option', { name: 'Ask something' } ).click();
		expect( callback ).toHaveBeenCalledOnce();
	} );

	it( 'does not wait for a slow loader with what takes any text', async () => {
		const callback = vi.fn();
		dispatch( commandsStore ).registerCommand( {
			name: 'test/ask',
			label: 'Ask something',
			isForAnyText: true,
			callback,
		} );
		dispatch( commandsStore ).registerCommandLoader( {
			name: 'test/slow',
			hook: () => ( { commands: [], isLoading: true } ),
		} );
		await openWithIcon( plus );
		await userEvent.fill( page.getByRole( 'combobox' ), 'zzz' );
		await expect
			.element( page.getByRole( 'option', { name: 'Ask something' } ) )
			.toBeVisible();
		// Nobody chose it, so Enter does nothing.
		await userEvent.keyboard( '{Enter}' );
		expect( callback ).not.toHaveBeenCalled();
		await userEvent.keyboard( '{ArrowDown}{Enter}' );
		expect( callback ).toHaveBeenCalledOnce();
		dispatch( commandsStore ).unregisterCommandLoader( 'test/slow' );
	} );
} );
