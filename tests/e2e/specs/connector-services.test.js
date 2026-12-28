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
		array_map( 'delete_option', array( 'wp_connector_acme-pages', 'wp_connector_harbor-files', 'wp_connector.choices', 'demo_services_mode', 'wp_connector_cedar-notes', 'wp_connector.app.cedar-notes', 'wp_connector_dune-docs', 'wp_connector.app.dune-docs' ) );
		delete_user_option( get_current_user_id(), 'wp_connector_cedar-notes' );
	}
	// The browser also has the plugins of the tests before.
	if ( ! function_exists( 'demo_services_answer' ) ) {
	${ [ 'services', 'acme-pages', 'harbor-files', 'cedar-notes', 'dune-docs' ]
		.map( ( name ) =>
			readFileSync( path.join( DEMO, `${ name }.php` ), 'utf8' ).replace(
				/^<\?php/,
				''
			)
		)
		.join( '\n' ) }
	}`;

// The row of a service that the site uses.
const getRow = ( page, name ) =>
	page
		.getByRole( 'region', { name: 'Services this site uses' } )
		.getByRole( 'listitem' )
		.filter( { hasText: name } )
		.first();
const openRow = ( page, name ) =>
	getRow( page, name )
		.getByRole( 'button', { name: new RegExp( `^${ name }` ) } )
		.click();

/**
 * Opens the panel of a service that the site does not use yet.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {string}                          name The name of the service.
 */
async function connect( page, name ) {
	const button = page.getByRole( 'button', { name: `Connect ${ name }` } );
	const add = page.getByRole( 'button', { name: 'Add a service' } );
	await expect( button.or( add ) ).toBeVisible();
	if ( ! ( await button.isVisible() ) ) {
		await add.click();
	}
	await button.click();
}
const READ = 'AI and apps read documents';

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Services that answer, in Settings → Connections', () => {
	test.beforeEach( async ( { admin, page, muPlugin } ) => {
		await addPagePlugin( page, muPlugin, 'e2e-services', PLUGIN );
		await page.request.get( '/?e2e-reset=1' );
		await admin.visitAdminPage( 'options-connectors.php' );
	} );

	const connectAcme = async ( page ) => {
		await connect( page, 'Acme Pages' );
		await page
			.getByLabel( 'Secret of the connection' )
			.fill( 'acme_secret_demo' );
		await page.keyboard.press( 'Enter' );
	};

	test( 'says "Connected" only when the service answered', async ( {
		page,
	} ) => {
		const card = getRow( page, 'Acme Pages' );
		await expect(
			page.getByText( `${ READ }: Needs a service with documents` )
		).toBeVisible();
		await connect( page, 'Acme Pages' );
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
		await expect( field ).toHaveValue( 'wrong' );

		await field.fill( 'acme_secret_demo' );
		await page.keyboard.press( 'Enter' );
		await expect( card ).toContainText( 'Connected as Harbour magazine' );
		// What it is for is in its row now, and not in one of its own.
		await expect( card ).toContainText( READ );
		await expect(
			page.getByText( 'Needs a service with documents' )
		).toBeHidden();
		// It is only read out, because the panel shows it.
		await expect(
			page.getByText( 'Connected to Acme Pages.' ).first()
		).toBeAttached();
	} );

	test( 'keeps a key when the service is down, and says when it stops working', async ( {
		page,
		admin,
	} ) => {
		const card = getRow( page, 'Acme Pages' );
		await page.goto( '/?demo-services=down' );
		await admin.visitAdminPage( 'options-connectors.php' );
		await connectAcme( page );
		await expect( card ).toContainText( 'No answer yet' );

		await page.goto( '/?demo-services=normal' );
		await admin.visitAdminPage( 'options-connectors.php' );
		await openRow( page, 'Acme Pages' );
		await page.getByRole( 'button', { name: 'Try again' } ).click();
		await expect( card ).toContainText( 'Connected as' );

		await page.goto( '/?demo-services=ended' );
		await admin.visitAdminPage( 'options-connectors.php' );
		await openRow( page, 'Acme Pages' );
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
		await expect( getRow( page, 'Acme Pages' ) ).toContainText(
			'Connected as'
		);

		const key = await page.request.get( '/?demo-services=harbor-key' );
		const card = getRow( page, 'Harbor Files' );
		await connect( page, 'Harbor Files' );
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

		await expect(
			page.getByText( `${ READ }: No service chosen yet` )
		).toBeVisible();
		await page
			.getByRole( 'button', {
				name: `Choose the service for “${ READ }”`,
			} )
			.click();
		await page.getByRole( 'combobox', { name: 'Service' } ).click();
		await page.getByRole( 'option', { name: 'Harbor Files' } ).click();
		await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect( page.getByText( 'No service chosen yet' ) ).toBeHidden();
		await expect( card ).toContainText( READ );

		await openRow( page, 'Harbor Files' );
		await expect(
			page.getByRole( 'button', { name: /^Choose the service for/ } )
		).toBeVisible();
		await page.getByRole( 'button', { name: 'Disconnect' } ).click();
		const dialog = page.getByRole( 'dialog', {
			name: 'Disconnect Harbor Files?',
		} );
		await expect( dialog ).toContainText( 'AI and apps read documents' );
		await dialog.getByRole( 'button', { name: 'Disconnect' } ).click();
		// The other one does not take its place.
		await expect(
			page.getByText( 'Harbor Files is not connected anymore' )
		).toBeVisible();
	} );

	test( 'connects the site and a person with a login', async ( {
		page,
		admin,
	} ) => {
		const card = getRow( page, 'Cedar Notes' );
		await connect( page, 'Cedar Notes' );
		await expect( page.getByLabel( 'Redirect URL' ) ).toHaveValue(
			/admin-post\.php\?action=connector_login&connector=cedar-notes$/
		);
		await page.getByLabel( 'App ID' ).fill( 'cedar-app' );
		await page.getByLabel( 'App secret' ).fill( 'cedar-app-secret' );
		await page.getByRole( 'button', { name: 'Save', exact: true } ).click();

		const logIn = page.getByRole( 'link', {
			name: 'Connect with Cedar Notes',
		} );
		await logIn.click();
		await page.getByRole( 'link', { name: 'Cancel' } ).click();
		await expect(
			page.getByText( 'Nothing changed, because you did not agree.' )
		).toBeVisible();

		await logIn.click();
		await page.getByRole( 'link', { name: 'Allow as Web team' } ).click();
		await expect( card ).toContainText( 'Connected as Web team' );

		await admin.visitAdminPage( 'profile.php' );
		const row = page
			.locator( '#connected-services, .user-connected-services-wrap' )
			.first();
		await expect( row ).toContainText( 'Not connected' );
		await logIn.click();
		await page.getByRole( 'link', { name: 'Allow as Ana Costa' } ).click();
		await expect(
			page.getByText( 'Connected as Ana Costa' )
		).toBeVisible();
		await page
			.getByRole( 'link', { name: 'Disconnect Cedar Notes' } )
			.click();
		await expect( logIn ).toBeVisible();

		// The one of the site is still there.
		await admin.visitAdminPage( 'options-connectors.php' );
		await expect( card ).toContainText( 'Connected as Web team' );

		// The question says what happens to a login, and to those of people.
		await openRow( page, 'Cedar Notes' );
		await page.getByRole( 'button', { name: 'Disconnect' } ).click();
		const dialog = page.getByRole( 'dialog', {
			name: 'Disconnect Cedar Notes?',
		} );
		await expect( dialog ).toContainText( 'asks Cedar Notes to end it' );
		await expect( dialog ).toContainText( 'stay connected' );
		await dialog.getByRole( 'button', { name: 'Disconnect' } ).click();
		// Without another service, the ones to add are in the list, and this is one of them.
		await expect( page.getByText( 'Connected as Web team' ) ).toBeHidden();
	} );

	test( 'connects with one click, and stops when a tool has changed', async ( {
		page,
		admin,
	} ) => {
		const card = getRow( page, 'Dune Docs' );
		await connect( page, 'Dune Docs' );
		await page
			.getByRole( 'link', { name: 'Connect with Dune Docs' } )
			.click();
		await page.getByRole( 'link', { name: 'Allow as Web team' } ).click();
		await expect( card ).toContainText( 'Connected' );

		await page.goto( '/?demo-services=changed' );
		await admin.visitAdminPage( 'options-connectors.php' );
		await openRow( page, 'Dune Docs' );
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( card ).toContainText( 'Not working' );
		await expect(
			page.getByText( 'Dune Docs works in another way now' ).first()
		).toBeVisible();

		await page.goto( '/?demo-services=normal' );
		await admin.visitAdminPage( 'options-connectors.php' );
		await openRow( page, 'Dune Docs' );
		await page.getByRole( 'button', { name: 'Try again' } ).click();
		await expect( card ).toContainText( 'Connected' );
	} );
} );
