import { afterEach, describe, expect, it, vi } from 'vitest';
import { page, userEvent } from 'vitest/browser';
import { render } from 'vitest-browser-react';
import { dispatch } from '@wordpress/data';
import { StrictMode } from '@wordpress/element';
import { plus } from '@wordpress/icons';
import { store as commandsStore } from '../../store';
import { CommandMenu } from '../command-menu';
import type { CommandConfig } from '../../store/types';
import '../style.scss';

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
} );
