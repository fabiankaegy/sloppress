/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { openWithoutRequests } from '../utils/admin-app';

const MODULE = `
	import { __experimentalRegisterConnector as register, __experimentalConnectorItem as Item } from '@wordpress/connectors';
	const h = window.React.createElement;
	register( 'e2e-lighthouse', { render: ( { name, description } ) => h( Item, { name, description }, h( 'button', { type: 'button' }, 'Light the lamp' ) ) } );
	register( 'e2e-only-js', { name: 'Fog horn', description: 'Only in JavaScript.', render: ( { name, description } ) => h( Item, { name, description } ) } );
`;

const PLUGIN = `
	if ( isset( $_GET['e2e-reset'] ) ) {
		// A test that failed can have left its keys.
		delete_option( 'e2e_mail_key' );
		delete_option( 'e2e_site_credentials' );
	}
	if ( isset( $_GET['e2e-connector'] ) ) {
		header( 'Content-Type: text/javascript' );
		echo <<<'JS'
${ MODULE }
JS;
		exit;
	}
	add_action( 'wp_connectors_init', function ( $registry ) {
		$registry->register( 'e2e-mail', array(
			'name' => 'Harbour mail', 'description' => 'Sends letters.', 'type' => 'mail',
			'authentication' => array( 'method' => 'api_key', 'setting_name' => 'e2e_mail_key', 'credentials_url' => 'https://example.org/keys' ),
		) );
		$registry->register( 'e2e-site', array(
			'name' => 'Harbour site', 'description' => 'Another site.', 'type' => 'content_source',
			'authentication' => array( 'method' => 'application_password', 'setting_name' => 'e2e_site_credentials' ),
		) );
		$registry->register( 'e2e-lighthouse', array( 'name' => 'Lighthouse', 'description' => 'Drawn by a plugin.', 'type' => 'light', 'authentication' => array( 'method' => 'none' ) ) );
	} );
	add_filter( 'rest_post_dispatch', function ( $response, $server, $request ) {
		if ( 'wrong' === $request->get_param( 'e2e_mail_key' ) ) {
			update_option( 'e2e_mail_key', '' );
			$response->set_data( array( 'e2e_mail_key' => '' ) + $response->get_data() );
		}
		return $response;
	}, 9, 3 );
	add_action( 'admin_enqueue_scripts', function () {
		if ( 'options-connectors' === get_current_screen()->id ) {
			wp_enqueue_script_module( 'e2e-connector', home_url( '/?e2e-connector=1' ), array( '@wordpress/connectors' ) );
		}
	} );`;

const getRow = ( page, name ) =>
	page
		.getByRole( 'region', { name: 'Services this site uses' } )
		.getByRole( 'listitem' )
		.filter( { hasText: name } );

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Services in Settings → Connections', () => {
	test.beforeEach( async ( { admin, page, muPlugin } ) => {
		await addPagePlugin( page, muPlugin, 'e2e-connectors', PLUGIN );
		await admin.visitAdminPage( 'options-connectors.php', 'e2e-reset=1' );
	} );

	test( 'has the providers of WordPress without a request', async ( {
		page,
	} ) => {
		await openWithoutRequests( page, page.url(), async () => {
			for ( const name of [ 'Anthropic', 'Google', 'OpenAI' ] ) {
				await expect(
					page.getByRole( 'button', {
						name: `Install the plugin for ${ name }`,
					} )
				).toBeVisible();
			}
		} );
	} );

	test( 'connects with a key, and removes it again', async ( { page } ) => {
		const row = getRow( page, 'Harbour mail' );
		await page
			.getByRole( 'button', { name: 'Connect Harbour mail' } )
			.click();

		const field = page.getByRole( 'textbox', { name: 'API key' } );
		await expect( field ).toBeFocused();
		await field.fill( 'wrong' );
		await page.keyboard.press( 'Enter' );
		await expect(
			page.getByText( 'The service did not accept this key.' ).first()
		).toBeVisible();
		await expect( field ).toHaveValue( 'wrong' );

		await field.fill( 'a-secret-key-1234' );
		await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect( row ).toContainText( 'Connected' );
		// Who has entered the key.
		await expect( row ).toContainText( 'admin' );
		await expect( field ).toBeHidden();

		await row.getByRole( 'button' ).click();
		await expect( page ).toHaveURL( /open=connector%3Ae2e-mail$/ );
		await expect( page.getByText( /•+1234/ ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'Remove key' } ).click();
		await expect( field ).toBeVisible();
		await page.keyboard.press( 'Escape' );
		await expect(
			page.getByRole( 'button', { name: 'Connect Harbour mail' } )
		).toBeVisible();
	} );

	test( 'connects with an application password', async ( { page } ) => {
		const row = getRow( page, 'Harbour site' );
		await page
			.getByRole( 'button', { name: 'Connect Harbour site' } )
			.click();
		await page.getByRole( 'textbox', { name: 'Username' } ).fill( 'ada' );
		await page
			.getByLabel( 'Application password', { exact: true } )
			.fill( 'abcd efgh' );
		await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect( row ).toContainText( 'Connected' );

		await row.getByRole( 'button' ).click();
		await page.getByRole( 'button', { name: 'Remove password' } ).click();
		await page.keyboard.press( 'Escape' );
		await expect(
			page.getByRole( 'button', { name: 'Connect Harbour site' } )
		).toBeVisible();
	} );

	test( 'shows what plugins draw in JavaScript', async ( {
		page,
		admin,
	} ) => {
		await expect(
			page.getByRole( 'button', { name: 'Light the lamp' } )
		).toBeVisible();
		await expect(
			page.getByRole( 'heading', { name: 'Fog horn' } )
		).toBeVisible();

		// Also without a page load.
		await admin.visitAdminPage( 'users.php' );
		await page.evaluate( () => ( window.isSamePage = true ) );
		await page.locator( '#menu-settings > a' ).hover();
		await page
			.locator( '#adminmenu' )
			.getByRole( 'link', { name: 'Connections' } )
			.click();
		await expect(
			page.getByRole( 'button', { name: 'Light the lamp' } )
		).toBeVisible();
	} );
} );
