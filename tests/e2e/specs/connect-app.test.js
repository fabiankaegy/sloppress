/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { CONNECT } from '../utils/connect-app';

const SCREEN = '/wp-admin/users.php?page=connected-apps';

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Connect an app', () => {
	test.beforeEach( async ( { page, muPlugin } ) => {
		// The option of the site stays as it is, because other tests need it.
		await addPagePlugin(
			page,
			muPlugin,
			'e2e-connect-app',
			`add_filter( 'pre_option_connected_apps_enabled', fn() => 1 );
			add_filter( 'wp_is_mcp_enabled', fn() => ! isset( $_COOKIE['e2e-nothing'] ) );
			add_action( 'admin_init', function () {
				if ( isset( $_GET['e2e-reset'] ) ) {
					WP_Connected_Apps::end_all( get_current_user_id() );
					delete_user_option( get_current_user_id(), 'user-settings' );
					setcookie( 'wp-settings-' . get_current_user_id(), '', 1, SITECOOKIEPATH );
					die( 'Done.' );
				}
			}, 1 );`
		);
		await addPagePlugin( page, muPlugin, 'e2e-connection', CONNECT );
		await page.goto( `${ SCREEN }&e2e-reset` );
	} );

	test( 'says how, notices when it worked, and says what is next', async ( {
		page,
		context,
	} ) => {
		await context.grantPermissions( [ 'clipboard-read', 'clipboard-write' ] );
		await page.goto( SCREEN );

		// The test site is only on this computer.
		const getApp = ( name ) =>
			page.getByRole( 'radio', { name, exact: true } );
		await expect( getApp( 'Claude Code Terminal' ) ).toBeChecked();
		const guide = page.locator( '.admin-app__connect' );
		const { height } = await guide.boundingBox();
		await page.keyboard.press( 'Tab' );
		await getApp( 'Claude Code Terminal' ).focus();
		await page.keyboard.press( 'ArrowUp' );
		await expect( getApp( 'Claude Can’t reach this site' ) ).toBeChecked();
		await expect(
			page.getByText( 'Claude runs on the internet, and this site' )
		).toBeVisible();
		expect( ( await guide.boundingBox() ).height ).toBe( height );

		await getApp( 'Codex Terminal and desktop app' ).check();
		const steps = page.getByRole( 'region', { name: 'Codex' } );
		await steps.getByRole( 'button', { name: 'Copy' } ).click();
		expect(
			await page.evaluate( () => navigator.clipboard.readText() )
		).toMatch( /^codex mcp add [a-z0-9-]+ --url "http.+\/mcp"$/ );
		await expect( steps.getByText( 'Waiting for Codex…' ) ).toBeVisible();
		expect( ( await guide.boundingBox() ).height ).toBe( height );

		// The app gets its token in the meantime.
		await page.request.get( `${ SCREEN }&e2e-connect` );
		const done = page.getByRole( 'heading', {
			name: 'Example is connected',
		} );
		await expect( done ).toBeFocused( { timeout: 15_000 } );
		await expect( page.getByText( 'See your content' ) ).toBeVisible();
		// What it was about before is over.
		await expect(
			page.getByRole( 'heading', { name: 'Connect an app' } )
		).toHaveCount( 0 );

		await page.getByRole( 'button', { name: 'See connected apps' } ).click();
		await expect(
			page.getByRole( 'row' ).filter( { hasText: 'Example' } )
		).toBeVisible();

		// The next one has a panel, which starts with the same app.
		await page.reload();
		await page.getByRole( 'button', { name: 'Connect an app' } ).click();
		await expect(
			getApp( 'Codex Terminal and desktop app' )
		).toBeChecked();
		await getApp( 'Claude Code Terminal' ).check();
		await page.reload();
		await page.getByRole( 'button', { name: 'Connect an app' } ).click();
		// The focus is in the panel, and not at the button.
		await expect(
			page.locator( '.admin-app__panel.can-close' )
		).toBeFocused();
		await expect( getApp( 'Claude Code Terminal' ) ).toBeChecked();
		await page.keyboard.press( 'Escape' );
		await expect(
			page.getByRole( 'button', { name: 'Connect an app' } )
		).toBeFocused();
	} );

	test( 'shows the chosen app without colors, and says when nobody has one', async ( {
		page,
	} ) => {
		await page.emulateMedia( { forcedColors: 'active' } );
		await page.goto( `${ SCREEN }&view=everyone` );
		await expect(
			page.getByText( 'Nobody has connected an app yet.' )
		).toBeVisible();
		await page.getByRole( 'radio', { name: /^Codex/ } ).check();
		const getOutline = ( name ) =>
			page
				.locator( 'label', { hasText: name } )
				.first()
				.evaluate( ( label ) => getComputedStyle( label ).outlineStyle );
		expect( await getOutline( 'Codex' ) ).toBe( 'solid' );
		expect( await getOutline( 'Grok Build' ) ).toBe( 'none' );
	} );

	test( 'shows all columns of the list at 1440 pixels', async ( { page } ) => {
		await page.setViewportSize( { width: 1440, height: 900 } );
		await page.request.get( `${ SCREEN }&e2e-connect=write` );
		await page.goto( `${ SCREEN }&view=everyone` );
		await expect(
			page.getByRole( 'columnheader', { name: 'Ends' } )
		).toBeVisible();
		// What does not fit is behind the column with the actions.
		await expect
			.poll( () =>
				page
					.getByRole( 'table' )
					.evaluate(
						( { parentElement } ) =>
							parentElement.scrollWidth -
							parentElement.clientWidth
					)
			)
			.toBe( 0 );
	} );

	test( 'gives no address when nothing is there for apps', async ( {
		page,
		context,
		baseURL,
	} ) => {
		await context.addCookies( [
			{ name: 'e2e-nothing', value: '1', url: baseURL },
		] );
		await page.goto( SCREEN );
		await expect(
			page.getByText( 'Nothing here is for apps yet' )
		).toBeVisible();
		await expect( page.getByRole( 'radio' ) ).toHaveCount( 0 );
	} );
} );
