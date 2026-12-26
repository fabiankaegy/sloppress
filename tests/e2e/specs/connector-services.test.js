/**
 * External dependencies
 */
import { readFileSync } from 'node:fs';
import path from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

const DEMO = path.join( __dirname, '../../../tools/slopfork/connectors-demo' );

// The example plugins, and the services that they connect to. Each one is a file with its own `<?php`.
const PLUGIN = `
	if ( isset( $_GET['e2e-reset'] ) ) {
		// A test that failed can have left them.
		array_map( 'delete_option', array( 'wp_connector_acme-pages', 'wp_connector_harbor-files', 'wp_connector_choices', 'demo_services_mode' ) );
	}
	// The browser also has the plugins of the tests before.
	if ( ! function_exists( 'demo_services_answer' ) ) {
	${ [ 'services', 'acme-pages', 'harbor-files' ]
		.map( ( name ) =>
			readFileSync( path.join( DEMO, `${ name }.php` ), 'utf8' ).replace(
				/^<\?php/,
				''
			)
		)
		.join( '\n' ) }
	}`;

const getCard = ( page, name ) =>
	page.getByRole( 'listitem' ).filter( {
		has: page.getByRole( 'heading', { name, level: 2 } ),
	} );

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Connectors that answer for their service', () => {
	test.beforeEach( async ( { admin, page, muPlugin } ) => {
		await addPagePlugin( page, muPlugin, 'e2e-services', PLUGIN );
		await page.request.get( '/?e2e-reset=1' );
		await admin.visitAdminPage( 'options-connectors.php' );
	} );

	const connectAcme = async ( page ) => {
		await getCard( page, 'Acme Pages' )
			.getByRole( 'button', { name: 'Connect' } )
			.click();
		await page
			.getByLabel( 'Secret of the connection' )
			.fill( 'acme_secret_demo' );
		await page.keyboard.press( 'Enter' );
	};

	test( 'says "Connected" only when the service answered', async ( {
		page,
	} ) => {
		const card = getCard( page, 'Acme Pages' );
		const use = page.getByRole( 'listitem' ).filter( {
			has: page.getByRole( 'heading', {
				name: 'AI and apps read documents',
			} ),
		} );
		await expect( use ).toContainText( 'Needs a service with documents' );
		await card.getByRole( 'button', { name: 'Connect' } ).click();
		await expect(
			page.getByText( 'Editors of this site can read everything' ).first()
		).toBeVisible();

		const field = page.getByLabel( 'Secret of the connection' );
		await expect( field ).toBeFocused();
		await field.fill( 'wrong' );
		await page.keyboard.press( 'Enter' );
		await expect(
			page.getByText( 'Acme Pages did not accept this key.' ).first()
		).toBeVisible();
		await expect( card ).toContainText( 'Not connected' );

		await field.fill( 'acme_secret_demo' );
		await page.keyboard.press( 'Enter' );
		await expect( card ).toContainText( 'Connected as Harbour magazine' );
		await expect( use ).toContainText( 'Acme Pages' );
		// It is only read out, because the panel shows it.
		await expect(
			page.getByText( 'Acme Pages is connected.' ).first()
		).toBeAttached();
	} );

	test( 'keeps a key when the service is down, and says when it stops working', async ( {
		page,
		admin,
	} ) => {
		const card = getCard( page, 'Acme Pages' );
		await page.goto( '/?demo-services=down' );
		await admin.visitAdminPage( 'options-connectors.php' );
		await connectAcme( page );
		await expect( card ).toContainText( 'No answer yet' );

		await page.goto( '/?demo-services=normal' );
		await admin.visitAdminPage( 'options-connectors.php' );
		await card.getByRole( 'button', { name: 'Edit' } ).click();
		await page.getByRole( 'button', { name: 'Try again' } ).click();
		await expect( card ).toContainText( 'Connected as' );

		await page.goto( '/?demo-services=ended' );
		await admin.visitAdminPage( 'options-connectors.php' );
		await card.getByRole( 'button', { name: 'Edit' } ).click();
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( card ).toContainText( 'Not working' );
		await expect(
			page.getByText( 'does not accept the key anymore' ).first()
		).toBeVisible();
		await expect(
			page.getByLabel( 'Secret of the connection' )
		).toBeVisible();
	} );

	test( 'lets a person choose between two services', async ( { page } ) => {
		await connectAcme( page );
		await expect( getCard( page, 'Acme Pages' ) ).toContainText(
			'Connected as'
		);

		const key = await page.request.get( '/?demo-services=harbor-key' );
		const card = getCard( page, 'Harbor Files' );
		await card.getByRole( 'button', { name: 'Connect' } ).click();
		await page.locator( 'input[type=file]' ).setInputFiles( {
			name: 'harbor-key.json',
			mimeType: 'application/json',
			buffer: await key.body(),
		} );
		await expect( page.getByText( 'harbor-key.json' ) ).toBeVisible();
		await page
			.getByRole( 'button', { name: 'Connect', exact: true } )
			.last()
			.click();
		await expect( card ).toContainText(
			'Connected as website@drafts.harbor.example'
		);

		await expect( page.getByText( 'Not chosen yet' ) ).toBeVisible();
		await page
			.getByRole( 'button', { name: /^Choose the service for/ } )
			.click();
		await page.getByRole( 'combobox', { name: 'Service' } ).click();
		await page.getByRole( 'option', { name: 'Harbor Files' } ).click();
		await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect( page.getByText( 'Not chosen yet' ) ).toBeHidden();

		await card.getByRole( 'button', { name: 'Edit' } ).click();
		await page.getByRole( 'button', { name: 'Disconnect' } ).click();
		const dialog = page.getByRole( 'dialog', {
			name: 'Disconnect Harbor Files?',
		} );
		await expect( dialog ).toContainText( 'AI and apps read documents' );
		await dialog.getByRole( 'button', { name: 'Disconnect' } ).click();
		await expect( card ).toContainText( 'Not connected' );
		// The other one does not take its place.
		await expect(
			page.getByText( 'Harbor Files is not connected anymore' )
		).toBeVisible();
	} );
} );
