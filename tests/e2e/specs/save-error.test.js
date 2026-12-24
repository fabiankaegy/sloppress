/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

const getHeader = ( page ) => page.getByRole( 'region', { name: 'Editor top bar' } );
const getButton = ( page ) => getHeader( page ).getByRole( 'button', { name: 'Not saved' } );
const getPopover = ( page ) => page.locator( '.editor-save-error__popover' );
const save = ( page, name ) => getHeader( page ).getByRole( 'button', { name, exact: true } ).click();

/** Lets the server refuse to save posts, until the returned function runs. */
const breakSaving = async ( page, response = { status: 500, json: { code: 'broken', message: 'The disk is full.' } } ) => {
	const isPost = ( url ) => /\/wp\/v2\/posts\/\d+/.test( decodeURIComponent( url.href ) );
	await page.route( isPost, ( route ) =>
		route.request().method() === 'GET'
			? route.fallback()
			: response ? route.fulfill( response ) : route.abort()
	);
	return () => page.unroute( isPost );
};

test.describe( 'A post that can not be saved', () => {
	test( 'says so at the button, until it is saved', async ( { admin, editor, page } ) => {
		await admin.createNewPost( { title: 'Test' } );
		const repair = await breakSaving( page );
		await save( page, 'Save draft' );

		await expect( getPopover( page ) ).toContainText( 'Saving failed.' );
		await expect( page.locator( '#a11y-speak-assertive' ) ).toContainText( 'Saving failed.' );
		await expect( getHeader( page ).getByRole( 'button', { name: 'Saved', exact: true } ) ).toHaveCount( 0 );
		// Only there, and not above the content, too.
		await expect( page.locator( '.editor-notices' ) ).not.toContainText( 'Saving failed.' );
		await getPopover( page ).getByRole( 'button', { name: 'Show details' } ).click();
		await expect( getPopover( page ) ).toContainText( 'The disk is full.' );

		// It does not get in the way of writing.
		await editor.canvas.getByRole( 'textbox', { name: 'Add title' } ).fill( 'Changed' );
		await expect( getPopover( page ) ).toBeVisible();

		// The post is still not saved, so closing it only hides it.
		await getPopover( page ).getByRole( 'button', { name: 'Close' } ).click();
		await expect( getPopover( page ) ).toBeHidden();
		await getButton( page ).click();
		await expect( getPopover( page ) ).toBeVisible();

		await repair();
		await getPopover( page ).getByRole( 'button', { name: 'Try again' } ).click();
		await expect( getButton( page ) ).toHaveCount( 0 );
		await expect( getPopover( page ) ).toHaveCount( 0 );
		await expect( getHeader( page ).getByRole( 'button', { name: 'Saved' } ) ).toBeVisible();
	} );

	for ( const [ name, response, reason, hasDetails ] of [
		[ 'the server does not answer', null, 'The server did not answer.', false ],
		[ 'the server has a problem', { status: 500, json: { code: 'x', message: 'The disk is full.' } }, 'The server had a problem.', true ],
		[ 'the user can not do it', { status: 403, json: { code: 'x', message: 'Locked.', data: { status: 403 } } }, 'You are not allowed to do this.', true ],
		[ 'the user is logged out', { status: 401, json: { code: 'rest_not_logged_in', message: 'No.', data: { status: 401 } } }, 'You are logged out.', false ],
	] ) {
		test( `says why when ${ name }`, async ( { admin, page } ) => {
			await admin.createNewPost( { title: 'Test' } );
			await breakSaving( page, response );
			await save( page, 'Save draft' );
			await expect( getPopover( page ) ).toContainText( `Saving failed. ${ reason }` );
			await expect( getPopover( page ) ).toContainText( 'Keep this page open, or your changes will be lost.' );
			await expect( getPopover( page ).getByRole( 'button', { name: 'Show details' } ) ).toHaveCount( hasDetails ? 1 : 0 );
		} );
	}

	test( 'opens again when saving by hand fails again', async ( { admin, page } ) => {
		await admin.createNewPost( { title: 'Test' } );
		await breakSaving( page );
		await save( page, 'Save draft' );
		await getPopover( page ).getByRole( 'button', { name: 'Close' } ).click();
		await expect( getPopover( page ) ).toBeHidden();
		await save( page, 'Save draft' );
		await expect( getPopover( page ) ).toBeVisible();
	} );

	test( 'says so in the panel that publishes', async ( { admin, page } ) => {
		await admin.createNewPost( { title: 'Test' } );
		const repair = await breakSaving( page );
		await save( page, 'Publish' );
		const panel = page.getByRole( 'region', { name: 'Editor publish' } );
		await panel.getByRole( 'button', { name: 'Publish', exact: true } ).click();
		await expect( panel ).toContainText( 'Publishing failed.' );
		await expect( getPopover( page ) ).toHaveCount( 0 );
		await panel.getByRole( 'button', { name: 'Cancel' } ).click();
		await expect( getPopover( page ) ).toContainText( 'Publishing failed.' );
		await save( page, 'Publish' );

		await repair();
		await panel.getByRole( 'button', { name: 'Try again' } ).click();
		await expect( page.getByTestId( 'snackbar' ) ).toContainText( 'Post published.' );
		await expect( getButton( page ) ).toHaveCount( 0 );
	} );

	test( 'has room on a phone', async ( { admin, page } ) => {
		await admin.createNewPost( { title: 'Test' } );
		await page.setViewportSize( { width: 320, height: 700 } );
		await breakSaving( page );
		await getHeader( page ).getByRole( 'button', { name: /^Save/ } ).click();
		await expect( getPopover( page ) ).toBeVisible();
		const { x, width } = await getPopover( page ).boundingBox();
		expect( x ).toBeGreaterThanOrEqual( 0 );
		expect( x + width ).toBeLessThanOrEqual( 320 );
	} );

	test( 'stays above the content without a header', async ( { admin, page, editor } ) => {
		await admin.createNewPost( { title: 'Test' } );
		await editor.setPreferences( 'core', { distractionFree: true } );
		await breakSaving( page );
		await page.keyboard.press( 'ControlOrMeta+s' );
		await expect( page.locator( '.editor-notices' ) ).toContainText( 'Saving failed.' );
		await editor.setPreferences( 'core', { distractionFree: false } );
	} );
} );
