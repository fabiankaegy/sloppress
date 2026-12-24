/**
 * External dependencies
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { markPage } from '../utils/admin-app';

const muPlugin = path.join(
	process.cwd(),
	process.env.LOCAL_DIR ?? 'src',
	'wp-content/mu-plugins/admin-app-example.php'
);

test.use( { extraHTTPHeaders: {} } );

/*
 * The example of the guide in gutenberg/routes/admin-screen/README.md. It is also the
 * test for what every new screen of the admin app uses.
 */
test.describe( 'A new screen of the admin app', () => {
	test.beforeAll( () => {
		fs.mkdirSync( path.dirname( muPlugin ), { recursive: true } );
		fs.copyFileSync(
			path.join( __dirname, '../assets/admin-app-example.php' ),
			muPlugin
		);
	} );

	test.afterAll( () => {
		fs.rmSync( muPlugin, { force: true } );
	} );

	test( 'opens from the menu, and changes something at once', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'users.php' );
		await expect(
			page.getByRole( 'heading', { name: 'Users', level: 1 } )
		).toBeVisible();
		await markPage( page );
		await page.locator( '#menu-tools > a' ).hover();
		await page
			.locator( '#menu-tools .wp-submenu' )
			.getByRole( 'link', { name: 'Notes' } )
			.click();
		await expect(
			page.getByRole( 'heading', { name: 'Notes', level: 1 } )
		).toBeVisible();
		await expect( page ).toHaveURL( /tools\.php\?page=admin-app-example$/ );
		await expect( page.locator( '#menu-tools' ) ).toHaveClass(
			/wp-has-current-submenu/
		);

		const list = page.locator( '#wp-admin-app .dataviews-wrapper' );
		await page.getByLabel( 'New note' ).fill( 'Call back' );
		await page.getByRole( 'button', { name: 'Add', exact: true } ).click();
		await expect( list.getByText( 'Call back' ) ).toBeVisible();
		await expect( page.getByLabel( 'New note' ) ).toHaveValue( '' );

		// The server has not answered yet.
		let answer;
		const isAllowed = new Promise( ( resolve ) => ( answer = resolve ) );
		await page.route( '**/*admin-app-example*', async ( route ) => {
			await isAllowed;
			await route.continue();
		} );
		const remove = async ( note ) => {
			const row = list.getByRole( 'row', { name: note } );
			await row.hover();
			await row.getByRole( 'button', { name: 'Remove' } ).click();
		};
		await remove( 'Call back' );
		await expect( list.getByText( 'Call back' ) ).toBeHidden();
		answer();

		// The server does not remove this one, so it comes back.
		await remove( 'Locked' );
		await expect(
			page.locator( '.components-snackbar' ).getByText( 'The note could not be removed.' )
		).toBeVisible();
		await expect( list.getByText( 'Locked' ) ).toBeVisible();
		await expect( list.getByText( 'Call back' ) ).toBeHidden();
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe( true );

		await page.reload();
		await expect( list.getByText( 'Locked' ) ).toBeVisible();
		await expect( list.getByText( 'Call back' ) ).toBeHidden();
	} );

	test( 'says that it needs JavaScript', async ( { admin, page, browser } ) => {
		await admin.visitAdminPage( 'users.php' );
		const context = await browser.newContext( {
			storageState: await page.context().storageState(),
			javaScriptEnabled: false,
		} );
		const plain = await context.newPage();
		await plain.goto(
			new URL( 'tools.php?page=admin-app-example', page.url() ).href
		);
		await expect(
			// The search for text leaves out this element.
			plain.locator( 'noscript p' )
		).toHaveText( 'This screen needs JavaScript.' );
		await context.close();
	} );
} );
