/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { CONNECT } from '../utils/connect-app';

const SCREEN = '/wp-admin/options-connectors.php';

/**
 * Asks the server for its name, as an app does first.
 *
 * @param {Object} request What sends requests, without a login.
 * @param {string} url     Address of the server.
 */
const discover = ( request, url ) =>
	request.post( url, {
		headers: {
			Accept: 'application/json, text/event-stream',
			'MCP-Protocol-Version': '2026-07-28',
			'Mcp-Method': 'server/discover',
		},
		data: { jsonrpc: '2.0', id: 1, method: 'server/discover' },
	} );

test.use( { extraHTTPHeaders: {} } );

test.describe( 'The switch for connected apps', () => {
	test.beforeEach( async ( { page, muPlugin } ) => {
		// Another test can have left it on, or a connection.
		await addPagePlugin(
			page,
			muPlugin,
			'e2e-mcp',
			`add_action( 'admin_init', function () {
				if ( isset( $_GET['e2e-reset'] ) ) {
					update_option( 'connected_apps_enabled', 0 );
					WP_Connected_Apps::end_all( get_current_user_id() );
				}
			}, 1 );`
		);
		await page.goto( `${ SCREEN }?e2e-reset=1` );
	} );

	test( 'opens the site for apps, gives the address, and closes it again', async ( {
		page,
		playwright,
	} ) => {
		const turnOn = page.getByRole( 'button', {
			name: 'Turn on connected apps',
		} );
		await turnOn.click();
		await page
			.getByRole( 'button', { name: 'Connect Claude Code' } )
			.click();

		const panel = page.locator( '.admin-app__panel.can-close' );
		await expect( panel ).toBeFocused();
		await panel.getByRole( 'radio', { name: 'Another app' } ).check();
		const address = panel
			.getByRole( 'region', { name: 'Another app' } )
			.getByRole( 'group', { name: 'Text to copy' } );
		await expect( address ).toHaveText( /\/wp\/v2\/mcp$/ );
		const url = await address.innerText();

		// Nobody is logged in, so the app gets a request to log in, and no "not found".
		const visitor = await playwright.request.newContext();
		expect( ( await discover( visitor, url ) ).status() ).toBe( 401 );

		// It is still on after a reload.
		await page.goto( SCREEN );
		await page
			.getByRole( 'button', { name: 'Connect Another app' } )
			.click();
		await expect( address ).toHaveText( url );

		await page
			.getByRole( 'button', { name: 'Options', exact: true } )
			.click();
		await page
			.getByRole( 'menuitem', { name: 'Turn off connected apps' } )
			.click();
		const question = page.getByRole( 'dialog', {
			name: 'Turn off connected apps?',
		} );
		// It says what this does not stop.
		await expect(
			question.getByRole( 'link', { name: 'Remove the password' } )
		).toBeVisible();
		await question.getByRole( 'button', { name: 'Turn off' } ).click();
		await expect( question ).toBeHidden();
		await expect( turnOn ).toBeVisible();
		await expect( address ).toBeHidden();
		await expect
			.poll( async () => ( await discover( visitor, url ) ).status() )
			.toBe( 404 );
		await visitor.dispose();
	} );

	test( 'asks before connections from before work again', async ( {
		page,
		muPlugin,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e-connection',
			CONNECT
		);
		await page.goto( `${ SCREEN }?e2e-connect=1` );
		await page.goto( SCREEN );

		const turnOn = page.getByRole( 'button', {
			name: 'Turn on connected apps',
		} );
		await turnOn.click();
		const question = page.getByRole( 'dialog', {
			name: 'Turn on connected apps?',
		} );
		await expect( question ).toContainText(
			'1 connection from before works again immediately.'
		);
		// It is in the list, so that somebody can end it first.
		await expect(
			page.getByText( 'Connected apps are off. These connections' )
		).toBeVisible();
		await question.getByRole( 'button', { name: 'Cancel' } ).click();
		await expect( turnOn ).toBeVisible();

		await turnOn.click();
		await question.getByRole( 'button', { name: 'Turn on' } ).click();
		await expect( question ).toBeHidden();
		await expect(
			page.getByText( 'Connected apps are off. These connections' )
		).toBeHidden();
	} );
} );
