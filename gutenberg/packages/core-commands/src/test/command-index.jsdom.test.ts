import {
	act,
	fireEvent,
	renderHook,
	screen,
	waitFor,
} from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { store as commandsStore } from '@wordpress/commands';
import { select } from '@wordpress/data';
import { useAdminNavigationCommands } from '../admin-navigation-commands';
import * as commandIndex from '../command-index';

const URL = '/wp-admin/admin.php?action=wp-command-index';
const INDEX = {
	commands: [
		{ name: 'edit.php', label: 'Posts', url: 'edit.php', type: 'screen' },
	],
	icons: {},
};

/** Loads the module again, like the next page does. */
async function openPage() {
	vi.resetModules();
	return import( '../command-index' );
}

describe( 'command index', () => {
	let answer: ( body: string, ok?: boolean ) => void;

	beforeEach( () => {
		window.sessionStorage.clear();
		window.requestIdleCallback = vi.fn();
		window.fetch = vi.fn(
			() =>
				new Promise< Response >( ( resolve ) => {
					answer = ( body, ok = true ) =>
						resolve( {
							ok,
							text: async () => body,
						} as Response );
				} )
		);
	} );

	it( 'loads once in a session, when the browser has nothing to do', async () => {
		const first = await openPage();
		first.prepareCommandIndex( { url: URL, version: 'a' } );
		expect( window.fetch ).not.toHaveBeenCalled();
		const [ [ load ] ] = vi.mocked( window.requestIdleCallback ).mock.calls;
		load( {} as IdleDeadline );
		expect( window.fetch ).toHaveBeenCalledTimes( 1 );
		answer( JSON.stringify( INDEX ) );
		await waitFor( () =>
			expect( window.sessionStorage ).toHaveLength( 1 )
		);

		const second = await openPage();
		second.prepareCommandIndex( { url: URL, version: 'a' } );
		expect( window.requestIdleCallback ).toHaveBeenCalledTimes( 1 );

		// The user, the menu or the plugins are different.
		second.prepareCommandIndex( { url: URL, version: 'b' } );
		expect( window.requestIdleCallback ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'loads at once when the pointer is on the button', async () => {
		// The pages of the other tests listen too.
		const getRequests = () =>
			vi
				.mocked( window.fetch )
				.mock.calls.filter( ( [ url ] ) => url === '/hovered' );
		const { prepareCommandIndex } = await openPage();
		prepareCommandIndex( { url: '/hovered', version: 'a' } );
		document.body.innerHTML =
			'<p>Text</p><div id="menu-search"><button>Search</button></div>';
		fireEvent.pointerOver( screen.getByText( 'Text' ) );
		expect( getRequests() ).toHaveLength( 0 );
		fireEvent.pointerOver( screen.getByRole( 'button' ) );
		fireEvent.pointerOver( screen.getByRole( 'button' ) );
		expect( getRequests() ).toHaveLength( 1 );
	} );

	it( 'has no index of another version, and works without one', async () => {
		const { prepareCommandIndex, useCommandIndex } = commandIndex;
		prepareCommandIndex( { url: URL, version: 'a' } );
		const { result, rerender } = renderHook( useCommandIndex, {
			initialProps: true,
		} );
		expect( result.current ).toBeUndefined();
		await act( async () => answer( JSON.stringify( INDEX ) ) );
		expect( result.current ).toEqual( INDEX );

		act( () => prepareCommandIndex( { url: URL, version: 'b' } ) );
		expect( result.current ).toBeUndefined();
		rerender( false );
		rerender( true );
		await act( async () => answer( '<p>Log in</p>', false ) );
		expect( result.current?.commands ).toEqual( [] );

		// It tries again the next time.
		rerender( false );
		rerender( true );
		await act( async () => answer( JSON.stringify( INDEX ) ) );
		expect( result.current ).toEqual( INDEX );
	} );

	it( 'gives an open palette the commands when they arrive', async () => {
		commandIndex.prepareCommandIndex( { url: URL, version: 'open' } );
		renderHook( () => useAdminNavigationCommands() );
		const loader = select( commandsStore )
			.getCommandLoaders( false )
			.find( ( { name } ) => name === 'core/admin-index' )!;
		// The palette renders the hook of the loader on its own.
		const { result } = renderHook( () => loader.hook( { search: '' } ) );
		expect( result.current?.isLoading ).toBe( true );
		void commandIndex.loadCommandIndex( { url: URL, version: 'open' } );
		await act( async () => answer( JSON.stringify( INDEX ) ) );
		expect( result.current?.isLoading ).toBe( false );
		expect( result.current?.commands ).toHaveLength( 1 );
	} );
} );
