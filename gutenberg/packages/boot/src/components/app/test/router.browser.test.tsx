import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import { render } from 'vitest-browser-react';
import Router from '../router';
import RootSinglePage from '../../root/single-page';

const ROUTES = [
	{
		path: '/settings/general',
		content_module: new URL(
			'./fixtures/settings-general.tsx',
			import.meta.url
		).href,
	},
];

describe( 'Router', () => {
	afterEach( () => {
		vi.unstubAllGlobals();
	} );

	it( 'loads the route when the site data request fails', async () => {
		vi.stubGlobal(
			'fetch',
			vi.fn(
				async () =>
					new Response(
						JSON.stringify( {
							code: 'test_failure',
							message: 'Test failure.',
						} ),
						{
							status: 503,
							headers: { 'Content-Type': 'application/json' },
						}
					)
			)
		);
		window.history.replaceState( null, '', '?p=/settings/general' );

		await render(
			<Router routes={ ROUTES } rootComponent={ RootSinglePage } />
		);

		expect(
			await screen.findByRole( 'region', { name: 'General' } )
		).toBeVisible();
	} );

	it( 'uses the URLs of the admin when its routes are admin screens', async () => {
		const url = window.location.href;
		const data = document.createElement( 'script' );
		data.type = 'application/json';
		data.id = 'wp-script-module-data-@wordpress/boot';
		data.textContent = JSON.stringify( {
			adminApp: { basePath: '/wp-admin', screens: [ '/edit.php' ] },
		} );
		document.body.append( data );
		window.history.replaceState( null, '', '/wp-admin/edit.php?paged=2' );

		await render(
			<Router
				routes={ [ { ...ROUTES[ 0 ], path: '/edit.php' } ] }
				rootComponent={ RootSinglePage }
			/>
		);

		expect(
			await screen.findByRole( 'region', { name: 'General' } )
		).toBeVisible();
		expect( window.location.search ).toBe( '?paged=2' );

		data.remove();
		window.history.replaceState( null, '', url );
	} );
} );
