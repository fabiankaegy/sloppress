/**
 * WordPress dependencies
 */
import { test, expect } from '../fixtures';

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
			page.getByRole( 'region', { name: 'Add category' } )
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
			.getByRole( 'button', { name: 'Add category' } );
		await expect( buttons ).toHaveCount( 1 );
		await expect(
			page.getByRole( 'button', { name: 'Back' } )
		).toBeHidden();
	} );

	test( 'show one at a time without room, and keep the focus', async ( {
		admin,
		page,
	} ) => {
		await page.setViewportSize( { width: 390, height: 844 } );
		await admin.visitAdminPage( 'edit-tags.php', 'taxonomy=category' );
		const list = page.getByRole( 'region', { name: 'Categories' } );
		const form = page.getByRole( 'region', { name: 'Add category' } );
		const open = list.getByRole( 'button', { name: 'Add category' } );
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

	test( 'have the footer of a short form at their end', async ( {
		admin,
		page,
	} ) => {
		await page.setViewportSize( { width: 1440, height: 1000 } );
		await admin.visitAdminPage( 'edit-tags.php', 'taxonomy=post_tag' );
		const panel = page.locator(
			'.admin-app__panel:has( .admin-app__side )'
		);
		const footer = panel.locator( '.admin-app__form-footer' );
		await expect( footer ).toBeVisible();
		const [ { bottom }, end ] = await Promise.all(
			[ footer, panel ].map( ( locator ) =>
				locator.evaluate( ( element ) => {
					const box = element.getBoundingClientRect();
					return { bottom: box.bottom, top: box.top };
				} )
			)
		);
		expect( bottom ).toBeCloseTo( end.bottom, 0 );
	} );

	test( 'end with the window, also below a bar of a plugin', async ( {
		admin,
		page,
	} ) => {
		for ( const size of [
			{ width: 1280, height: 800 },
			{ width: 390, height: 800 },
		] ) {
			await page.setViewportSize( size );
			await admin.visitAdminPage( 'options-general.php' );
			const save = page
				.locator( '#wp-admin-app' )
				.getByRole( 'button', { name: 'Save', exact: true } );
			await expect( save ).toBeInViewport( { ratio: 1 } );
			// The toolbar is in the same element.
			await page
				.locator( '#wp-admin-bar-site-name > a' )
				.click( { trial: true } );
			await page.evaluate( () => {
				const bar = document.createElement( 'div' );
				bar.style.height = '60px';
				document.getElementById( 'wpbody' ).before( bar );
			} );
			await expect( save ).toBeInViewport( { ratio: 1 } );
		}
	} );
} );
