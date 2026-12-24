/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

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

const getCard = ( page, name ) =>
	page.getByRole( 'listitem' ).filter( {
		has: page.getByRole( 'heading', { name, level: 2 } ),
	} );

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Connectors in the admin app', () => {
	test.beforeEach( async ( { admin, page, muPlugin } ) => {
		await addPagePlugin( page, muPlugin, 'e2e-connectors', PLUGIN );
		await admin.visitAdminPage( 'options-connectors.php', 'e2e-reset=1' );
	} );

	test( 'has the providers of WordPress, also without JavaScript', async ( {
		browser,
		page,
	} ) => {
		for ( const name of [ 'Anthropic', 'Google', 'OpenAI' ] ) {
			await expect( getCard( page, name ) ).toContainText(
				'Not installed'
			);
		}
		const context = await browser.newContext( {
			javaScriptEnabled: false,
			storageState: await page.context().storageState(),
		} );
		const plain = await context.newPage();
		await plain.goto( page.url() );
		await expect( getCard( plain, 'Anthropic' ) ).toBeVisible();
		await context.close();
	} );

	test( 'connects with a key, and removes it again', async ( { page } ) => {
		const card = getCard( page, 'Harbour mail' );
		await expect( card ).toContainText( 'Not connected' );
		await card.getByRole( 'button', { name: 'Connect' } ).click();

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
		await expect( card ).toContainText( 'Connected' );
		await expect( field ).toBeHidden();

		await card.getByRole( 'button', { name: 'Edit' } ).click();
		await expect( page.getByText( /•+1234/ ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'Remove key' } ).click();
		await expect( card ).toContainText( 'Not connected' );
		await expect( field ).toBeVisible();
	} );

	test( 'connects with an application password', async ( { page } ) => {
		const card = getCard( page, 'Harbour site' );
		await card.getByRole( 'button', { name: 'Connect' } ).click();
		await page.getByRole( 'textbox', { name: 'Username' } ).fill( 'ada' );
		await page
			.getByLabel( 'Application password', { exact: true } )
			.fill( 'abcd efgh' );
		await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect( card ).toContainText( 'Connected' );

		await card.getByRole( 'button', { name: 'Edit' } ).click();
		await page.getByRole( 'button', { name: 'Remove password' } ).click();
		await expect( card ).toContainText( 'Not connected' );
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
			.getByRole( 'link', { name: 'Connectors' } )
			.click();
		await expect(
			page.getByRole( 'button', { name: 'Light the lamp' } )
		).toBeVisible();
	} );
} );
