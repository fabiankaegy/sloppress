/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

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

test.describe( 'Connected apps in Connectors', () => {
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

		const panel = page
			.getByRole( 'region', { name: 'Connected apps' } )
			.last();
		const address = panel.getByRole( 'textbox', {
			name: 'Address of this site for apps',
		} );
		await expect( address ).toHaveValue( /\/wp\/v2\/mcp$/ );
		await expect( address ).toBeFocused();
		const url = await address.inputValue();

		// Nobody is logged in, so the app gets a request to log in, and no "not found".
		const visitor = await playwright.request.newContext();
		expect( ( await discover( visitor, url ) ).status() ).toBe( 401 );

		// It is still on after a reload.
		await page.goto( SCREEN );
		await page
			.getByRole( 'button', { name: 'Manage connected apps' } )
			.click();
		await expect( address ).toHaveValue( url );

		await page.getByRole( 'button', { name: 'Turn off' } ).click();
		await expect( turnOn ).toBeVisible();
		await expect( address ).toBeHidden();
		await expect(
			page
				.getByTestId( 'snackbar' )
				.getByText( 'Connected apps are off. Apps that use an' )
		).toBeVisible();
		await expect
			.poll( async () => ( await discover( visitor, url ) ).status() )
			.toBe( 404 );

		// The message stays when it is off, but would be wrong now.
		await turnOn.click();
		await expect( address ).toBeVisible();
		await expect( page.getByTestId( 'snackbar' ) ).toBeHidden();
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
			`add_action( 'admin_init', function () {
				if ( ! isset( $_GET['e2e-connect'] ) ) {
					return;
				}
				$app  = array( 'id' => 'https://app.example/client.json', 'name' => 'Example', 'host' => 'app.example' );
				$back = 'https://app.example/callback';
				$url  = rest_url( 'wp/v2/mcp' );
				$code = WP_Connected_Apps::create_code( get_current_user_id(), array( 'client' => $app, 'redirect_uri' => $back, 'challenge' => 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM', 'resource' => $url, 'scopes' => array( 'read' ) ) );
				WP_Connected_Apps::exchange_code( $code, $app['id'], $back, 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk', $url );
				die( 'Connected.' );
			} );`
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
		await expect(
			question.getByRole( 'link', { name: 'See connected apps' } )
		).toBeVisible();
		await question.getByRole( 'button', { name: 'Cancel' } ).click();
		await expect( turnOn ).toBeVisible();

		await turnOn.click();
		await question.getByRole( 'button', { name: 'Turn on' } ).click();
		await expect( question ).toBeHidden();
		await expect(
			page.getByRole( 'textbox', {
				name: 'Address of this site for apps',
			} )
		).toBeVisible();
	} );
} );
