/**
 * WordPress dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

// The other tests are for the classic screens.
test.use( { extraHTTPHeaders: {} } );

const getBoxes = ( page ) =>
	page
		.locator( '.admin-app__panel' )
		.evaluateAll( ( panels ) =>
			panels
				.map( ( panel ) => panel.getBoundingClientRect().toJSON() )
				.filter( ( { width } ) => width )
		);

test.describe( 'Panels of the admin app', () => {
	test( 'are next to each other on the frame, with their headers in line', async ( {
		admin,
		page,
	} ) => {
		await page.setViewportSize( { width: 1440, height: 900 } );
		await admin.visitAdminPage( 'edit-tags.php', 'taxonomy=category' );
		await expect(
			page.getByRole( 'region', { name: 'Add Category' } )
		).toBeVisible();

		const [ list, form ] = await getBoxes( page );
		expect( form.left - list.right ).toBe( 8 );
		expect( form.width ).toBe( 356 );
		expect( form.height ).toBe( list.height );
		const lines = await page
			.locator( '.admin-app__page > :first-child' )
			.evaluateAll( ( headers ) =>
				headers.map(
					( header ) => header.getBoundingClientRect().bottom
				)
			);
		expect( lines[ 0 ] ).toBe( lines[ 1 ] );

		// The form is there already, so nothing has to open it.
		const buttons = page
			.locator( '#wp-admin-app' )
			.getByRole( 'button', { name: 'Add Category' } );
		await expect( buttons ).toHaveCount( 1 );
		await expect(
			page.getByRole( 'button', { name: 'Back' } )
		).toBeHidden();
	} );

	test( 'end with the window, also below the bar of a plugin', async ( {
		admin,
		muPlugin,
		page,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_bar',
			`add_action( 'in_admin_header', function () {
				echo '<div style="height:60px">Bar</div>';
			} );`
		);
		await page.setViewportSize( { width: 1440, height: 900 } );
		await admin.visitAdminPage( 'edit-tags.php', 'taxonomy=category' );
		const boxes = await getBoxes( page );
		expect( boxes ).toHaveLength( 2 );
		for ( const { top, bottom } of boxes ) {
			expect( top ).toBe( 92 );
			expect( bottom ).toBe( 892 );
		}
	} );

	test( 'show one at a time without room, and keep the focus', async ( {
		admin,
		page,
	} ) => {
		await page.setViewportSize( { width: 390, height: 844 } );
		await admin.visitAdminPage( 'edit-tags.php', 'taxonomy=category' );
		const list = page.getByRole( 'region', { name: 'Categories' } );
		const form = page.getByRole( 'region', { name: 'Add Category' } );
		const open = list.getByRole( 'button', { name: 'Add Category' } );
		await expect( open ).toBeVisible();
		await expect( form ).toBeHidden();
		expect( await getBoxes( page ) ).toHaveLength( 1 );

		await open.press( 'Enter' );
		await expect( form ).toBeVisible();
		await expect( list ).toBeHidden();
		await page.keyboard.press( 'Tab' );
		const back = form.getByRole( 'button', { name: 'Back' } );
		await expect( back ).toBeFocused();

		// What someone wrote stays when there is room again.
		await form.getByLabel( 'Name', { exact: true } ).fill( 'A name' );
		await page.setViewportSize( { width: 1440, height: 900 } );
		await expect( list ).toBeVisible();
		await expect( form.getByLabel( 'Name', { exact: true } ) ).toHaveValue(
			'A name'
		);

		await page.setViewportSize( { width: 390, height: 844 } );
		await back.press( 'Enter' );
		await expect( list ).toBeVisible();
		await expect( open ).toBeFocused();
	} );
} );
