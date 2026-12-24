/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

// The other tests only run in Chromium.
for ( const name of [ 'chromium', 'firefox', 'webkit' ] ) {
	test( `The admin app opens screens without a page load in ${ name }`, async ( {
		playwright,
		baseURL,
	} ) => {
		const browser = await playwright[ name ].launch();
		try {
			const context = await browser.newContext( {
				storageState: process.env.STORAGE_STATE_PATH,
			} );
			const page = await context.newPage();
			const messages = [];
			page.on( 'pageerror', ( error ) => messages.push( error.message ) );
			page.on( 'console', ( message ) => {
				if ( /import map/i.test( message.text() ) ) {
					messages.push( message.text() );
				}
			} );
			await page.goto( new URL( 'wp-admin/edit.php', baseURL ).href );
			await page.evaluate( () => ( window.isSameDocument = true ) );

			const app = page.locator( '#wp-admin-app' );
			const menu = page.locator( '#adminmenu' );
			const title = ( text ) =>
				app.getByRole( 'heading', { level: 1, name: text } );
			await expect( title( 'Posts' ) ).toBeVisible();

			await menu.getByRole( 'link', { name: /^Users/ } ).click();
			await expect( title( 'Users' ) ).toBeVisible();

			await menu.getByRole( 'link', { name: /^Settings/ } ).click();
			await expect( title( 'General Settings' ) ).toBeVisible();

			expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
				true
			);
			expect( messages ).toEqual( [] );
		} finally {
			await browser.close();
		}
	} );
}
