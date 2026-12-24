/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { markPage } from '../utils/admin-app';

test.use( { extraHTTPHeaders: {} } );

// The other tests only run in Chromium.
for ( const name of [ 'chromium', 'firefox', 'webkit' ] ) {
	test( `The admin app opens screens without a page load in ${ name }`, async ( {
		playwright,
		baseURL,
		postFactory,
	} ) => {
		await postFactory.create( { title: 'Icons', status: 'publish' } );
		const browser = await playwright[ name ].launch();
		try {
			const page = await browser.newPage();
			const messages = [];
			page.on( 'pageerror', ( error ) => messages.push( error.message ) );
			page.on( 'console', ( message ) => {
				if ( /import map/i.test( message.text() ) ) {
					messages.push( message.text() );
				}
			} );
			await page.goto( new URL( 'wp-admin/edit.php', baseURL ).href );
			await markPage( page );

			const app = page.locator( '#wp-admin-app' );
			const menu = page.locator( '#adminmenu' );
			const title = ( text ) =>
				app.getByRole( 'heading', { level: 1, name: text } );
			await expect( title( 'Posts' ) ).toBeVisible();
			// An icon without a size of its own disappears in WebKit.
			const icon = app.locator( 'tbody .admin-post-list__icon svg' );
			expect( ( await icon.first().boundingBox() ).width ).toBe( 24 );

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
