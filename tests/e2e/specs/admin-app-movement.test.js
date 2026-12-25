/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { markPage, waitForApp } from '../utils/admin-app';

test.use( {
	extraHTTPHeaders: {},
	contextOptions: { reducedMotion: 'no-preference', strictSelectors: true },
	viewport: { width: 1280, height: 900 },
} );

const getApp = ( page ) => page.locator( '#wp-admin-app' );

const openFromMenu = ( page, href ) =>
	page.locator( `#adminmenu a[href="${ href }"]` ).first().dispatchEvent( 'click' );

/**
 * Makes each movement take so long that a test can do something while it runs.
 *
 * @param {Object} page The page.
 */
const slowDown = ( page ) =>
	page.addStyleTag( { content: ':root { --wpds-motion-duration-md: 20s !important; }' } );

test.describe( 'Movement in the admin app', () => {
	test( 'never keeps a click from the new screen', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'options-general.php' );
		await waitForApp( page );
		await markPage( page );
		await slowDown( page );
		const edge = page.locator( '.admin-app__moving-edge' );

		await openFromMenu( page, 'edit-tags.php?taxonomy=category' );
		await expect( edge ).toHaveCount( 1 );
		// Where the edge has not been yet. `click()` would wait until nothing moves.
		const field = getApp( page ).getByRole( 'textbox', { name: 'Name', exact: true } );
		const { x, y, width, height } = await field.boundingBox();
		await page.mouse.click( x + width / 2, y + height / 2 );
		await expect( field ).toBeFocused();
		await expect( edge ).toHaveCount( 1 );

		// Another click takes the movement over.
		await openFromMenu( page, 'users.php' );
		await expect( getApp( page ).getByRole( 'heading', { level: 1 } ) ).toHaveText( 'Users' );
		await expect( edge ).toHaveCount( 1 );
		await expect( edge ).toHaveAttribute( 'data-to', 'end' );
	} );

	test( 'leaves nothing behind', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'options-general.php' );
		await waitForApp( page );
		await openFromMenu( page, 'edit-tags.php?taxonomy=category' );
		await expect( getApp( page ).getByRole( 'heading', { level: 1 } ) ).toHaveText( 'Categories' );
		await expect( page.locator( '.admin-app__moving-edge' ) ).toHaveCount( 0 );
	} );

	test( 'fades the content in, but not that of the first screen', async ( { admin, page } ) => {
		const getDuration = () =>
			page
				.locator( '.admin-app__page.is-main > *' )
				.first()
				.evaluate( ( element ) => window.getComputedStyle( element ).transitionDuration );
		await admin.visitAdminPage( 'options-general.php' );
		await waitForApp( page );
		// It also stays like that, because browsers would calculate the whole screen again.
		expect( await getDuration() ).toBe( '0s' );
		await openFromMenu( page, 'users.php' );
		await expect( getApp( page ).getByRole( 'heading', { level: 1 } ) ).toHaveText( 'Users' );
		expect( await getDuration() ).toMatch( /^0\.15s/ );
	} );

	test( 'only fades when someone wants less motion', async ( { admin, page } ) => {
		await page.emulateMedia( { reducedMotion: 'reduce' } );
		await admin.visitAdminPage( 'options-general.php' );
		await waitForApp( page );
		await slowDown( page );
		await openFromMenu( page, 'edit-tags.php?taxonomy=category' );
		await expect( getApp( page ).getByRole( 'heading', { level: 1 } ) ).toHaveText( 'Categories' );
		await expect( page.locator( '.admin-app__moving-edge' ) ).toHaveCount( 0 );
		expect(
			await page
				.locator( '.admin-app__panel:not(.is-main) > .admin-app__page > *' )
				.first()
				.evaluate( ( element ) => window.getComputedStyle( element ).transform )
		).toBe( 'none' );
	} );
} );
