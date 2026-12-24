import { act, renderHook, waitFor } from '@testing-library/react';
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

	it( 'loads once in a session, for each version', async () => {
		const first = await openPage();
		first.prepareCommandIndex( { url: URL, version: 'a' } );
		first.prepareCommandIndex( { url: URL, version: 'a' } );
		expect( window.fetch ).toHaveBeenCalledTimes( 1 );
		answer( JSON.stringify( INDEX ) );
		await waitFor( () =>
			expect( window.sessionStorage ).toHaveLength( 1 )
		);

		const second = await openPage();
		second.prepareCommandIndex( { url: URL, version: 'a' } );
		expect( window.fetch ).toHaveBeenCalledTimes( 1 );

		// The user, the menu or the plugins are different.
		second.prepareCommandIndex( { url: URL, version: 'b' } );
		expect( window.fetch ).toHaveBeenCalledTimes( 2 );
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
