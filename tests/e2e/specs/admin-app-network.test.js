/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const getApp = ( page ) => page.locator( '#wp-admin-app' );

const heading = ( page, name ) =>
	getApp( page ).getByRole( 'heading', { name, exact: true } );

const row = ( page, text ) =>
	getApp( page )
		.locator( '.dataviews-view-table tr' )
		.filter( { hasText: text } );

/** What a screen reader reads out when the screen shows the result already. */
const status = ( page, text ) =>
	page.locator( '.admin-app [role="status"]' ).filter( { hasText: text } );

const snackbar = ( page, text ) =>
	page.getByTestId( 'snackbar' ).filter( { hasText: text } );

const openMenu = ( page, text ) =>
	row( page, text ).getByRole( 'button', { name: 'Actions' } ).click();

const runRowAction = async ( page, text, name ) => {
	await openMenu( page, text );
	// The ones that ask first have dots after their name.
	await page
		.getByRole( 'menuitem', { name: new RegExp( `^${ name }(…|\\.{3})?$` ) } )
		.click();
};

const confirm = ( page, name ) =>
	page.getByRole( 'dialog' ).getByRole( 'button', { name } ).click();

/**
 * Opens a screen, and waits until React is there.
 *
 * @param {Object} page The page.
 * @param {string} path The path in the network admin.
 * @return {Promise<Function>} Checks that the page did not load again.
 */
const open = async ( page, path ) => {
	await page.goto( `/wp-admin/network/${ path }` );
	await page.waitForFunction( () =>
		Object.keys( document.querySelector( '#wp-admin-app h1' ) ).some(
			( key ) => key.startsWith( '__reactFiber' )
		)
	);
	await page.evaluate( () => ( window.isSameDocument = true ) );
	return async () =>
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
			true
		);
};

test.use( { extraHTTPHeaders: {} } );

// These screens only exist in a network. Run it on one, because the site of the tests is none.
test.describe( 'Network admin in the admin app', () => {
	let errors;

	test.beforeEach( async ( { page } ) => {
		errors = [];
		page.on( 'pageerror', ( { message } ) => errors.push( message ) );
		await page.setViewportSize( { width: 1440, height: 1000 } );
		const { ok } = await page.request
			.get( '/wp-admin/network/sites.php' )
			.then( ( response ) => ( { ok: response.ok() } ) );
		test.skip( ! ok, 'The site is not a network.' );
	} );

	test.afterEach( () => {
		expect( errors ).toEqual( [] );
	} );

	test( 'adds a site, archives it, and deletes it', async ( { page } ) => {
		const name = `e2e${ randomUUID().slice( 0, 8 ) }`;
		let expectSamePage = await open( page, 'site-new.php' );
		await getApp( page ).locator( '[name="blog[domain]"]' ).fill( name );
		await getApp( page )
			.locator( '[name="blog[title]"]' )
			.fill( `Shop ${ name }` );
		await getApp( page )
			.locator( '[name="blog[email]"]' )
			.fill( 'shop@example.org' );
		await getApp( page ).getByRole( 'button', { name: 'Add Site' } ).click();
		await expect(
			page.getByText( 'Site added.', { exact: false } ).first()
		).toBeVisible();
		await expectSamePage();

		expectSamePage = await open( page, `sites.php?s=${ name }` );
		await runRowAction( page, name, 'Archive' );
		await confirm( page, 'Archive' );
		await expect( row( page, name ) ).toContainText( 'Archived' );
		await expect( snackbar( page, 'Site archived.' ) ).toBeVisible();
		await runRowAction( page, name, 'Unarchive' );
		await expect( row( page, name ) ).not.toContainText( 'Archived' );

		await runRowAction( page, name, 'Delete Permanently' );
		await confirm( page, 'Delete Permanently' );
		await expect( row( page, name ) ).toHaveCount( 0 );
		await expect( snackbar( page, 'Site permanently deleted.' ) ).toBeVisible();
		await expectSamePage();
	} );

	test( 'marks a user as spam, and deletes them', async ( { page } ) => {
		const name = `e2e${ randomUUID().slice( 0, 8 ) }`;
		await open( page, 'user-new.php' );
		await getApp( page ).locator( '[name="user[username]"]' ).fill( name );
		await getApp( page )
			.locator( '[name="user[email]"]' )
			.fill( `${ name }@example.org` );
		await getApp( page ).getByRole( 'button', { name: 'Add User' } ).click();
		await expect( page.getByText( /User added\./ ).first() ).toBeVisible();

		const expectSamePage = await open( page, `users.php?s=${ name }` );
		await runRowAction( page, name, 'Mark as spam' );
		await expect( row( page, name ) ).toContainText( 'Spam' );
		await expect(
			snackbar( page, 'Users marked as spam.' )
		).toBeVisible();
		await expect( page ).not.toHaveURL( /action=/ );

		await openMenu( page, name );
		await expect(
			page.getByRole( 'menuitem', { name: 'Mark as spam' } )
		).toHaveCount( 0 );
		await page.getByRole( 'menuitem', { name: 'Not spam' } ).click();
		await expect( row( page, name ) ).toContainText( 'Active' );

		await runRowAction( page, name, 'Delete' );
		await expect( heading( page, 'Delete Users' ) ).toBeVisible();
		await expect( getApp( page ) ).toContainText( name );
		await getApp( page )
			.getByRole( 'button', { name: 'Confirm Deletion' } )
			.click();
		await expect( snackbar( page, 'User deleted.' ) ).toBeVisible();
		await expect( row( page, name ) ).toHaveCount( 0 );
		await expectSamePage();
	} );

	test( 'saves the settings of the network', async ( { page } ) => {
		const expectSamePage = await open( page, 'settings.php' );
		const title = getApp( page ).locator( '#site_name' );
		const before = await title.inputValue();
		for ( const value of [ `Network ${ randomUUID() }`, before ] ) {
			await title.fill( value );
			await getApp( page )
				.getByRole( 'button', { name: 'Save' } )
				.click();
			await expect( status( page, 'Settings saved.' ) ).toHaveCount( 1 );
			await expect( title ).toHaveValue( value );
		}
		await expectSamePage();
	} );
} );
