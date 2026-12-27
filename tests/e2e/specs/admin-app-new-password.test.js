/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { signIn } from '../fixtures/user';

const field = ( page ) => page.locator( '#pass1' );
const save = ( page ) => page.locator( '#submit' );

/** Asks for a new password, and returns it. WordPress asks once in an hour for the current one of the person. */
async function openPassword( page, current ) {
	// The script turns the field off when it is ready.
	await expect( field( page ) ).toBeDisabled();
	// WordPress gets the next one then, and would show this one again until it is there.
	const next = page.waitForResponse( ( response ) =>
		response.request().postData()?.includes( 'generate-password' )
	);
	await page.getByRole( 'button', { name: /^Set new password/i } ).click();
	await expect( field( page ) ).toHaveValue( /.{12,}/ );
	await next;
	const confirmation = page.locator( '#account_confirmation' );
	if ( await confirmation.isVisible() ) {
		await confirmation.fill( current );
	}
	return field( page ).inputValue();
}

async function expectSaved( page ) {
	await expect( save( page ) ).toHaveValue( 'Saved' );
	// As after a reload.
	await expect( field( page ) ).toBeHidden();
	await expect( field( page ) ).toBeDisabled();
	await expect(
		page.getByRole( 'button', { name: /^Set new password/i } )
	).toHaveAttribute( 'aria-expanded', 'false' );
}

async function expectLogin( browser, username, password ) {
	const context = await browser.newContext( {
		storageState: { cookies: [], origins: [] },
	} );
	const page = await context.newPage();
	await signIn( page, username, password );
	await expect( page ).toHaveURL( /\/wp-admin\// );
	await context.close();
}

test.describe( 'A new password in the admin app', () => {
	test.use( { extraHTTPHeaders: {} } );

	test( 'can be saved after another change, and twice in a row', async ( {
		browser,
		loggedOutPage: page,
		userFactory,
	} ) => {
		const { username, password } = await userFactory.create( {
			roles: [ 'editor' ],
		} );
		await signIn( page, username, password );
		await expect( page ).toHaveURL( /\/wp-admin\// );
		await page.goto( '/wp-admin/profile.php' );
		await page.locator( '#first_name' ).fill( 'Mara' );
		await save( page ).click();
		await expectSaved( page );

		const first = await openPassword( page, password );
		await save( page ).click();
		await expectSaved( page );
		await expectLogin( browser, username, first );

		const second = await openPassword( page, password );
		expect( second ).not.toBe( first );
		await save( page ).click();
		await expectSaved( page );
		await expectLogin( browser, username, second );

		// Another change does not change it.
		await page.locator( '#first_name' ).fill( 'Tom' );
		await save( page ).click();
		await expectSaved( page );
		await expectLogin( browser, username, second );
	} );

	test( 'can be saved when it is the first click', async ( {
		browser,
		loggedOutPage: page,
		userFactory,
	} ) => {
		const { username, password } = await userFactory.create( {
			roles: [ 'editor' ],
		} );
		await signIn( page, username, password );
		await expect( page ).toHaveURL( /\/wp-admin\// );
		// What looks for changes loads with the first click, and here only after it.
		let load;
		const canLoad = new Promise( ( resolve ) => ( load = resolve ) );
		await page.route( '**/admin-app-forms*.js*', async ( route ) => {
			await canLoad;
			await route.continue();
		} );
		await page.goto( '/wp-admin/profile.php' );
		await expect( field( page ) ).toBeDisabled();
		const next = await openPassword( page, password );
		load();
		await save( page ).click();
		await expectSaved( page );
		await expectLogin( browser, username, next );
	} );

	test( 'can be saved for somebody else', async ( {
		admin,
		browser,
		page,
		userFactory,
	} ) => {
		const { user, username } = await userFactory.create( {
			roles: [ 'editor' ],
		} );
		await admin.visitAdminPage( 'user-edit.php', `user_id=${ user.id }` );
		await page.locator( '#first_name' ).fill( 'Mara' );
		await save( page ).click();
		await expectSaved( page );
		const password = await openPassword( page, 'password' );
		await save( page ).click();
		await expectSaved( page );
		await expectLogin( browser, username, password );
	} );

	test( 'stays for a new user after a mistake in the form', async ( {
		admin,
		browser,
		page,
		userFactory,
	} ) => {
		const username = `e2e-user-${ randomUUID() }`;
		await userFactory.adopt( username );
		await admin.visitAdminPage( 'user-new.php' );
		await expect( field( page ) ).toHaveValue( /.{12,}/ );
		await page.locator( '#user_login' ).fill( username );
		const add = page.locator( '#createusersub' );
		await page.locator( '#email' ).fill( 'not-an-address@example' );
		await add.click();
		await expect(
			page.getByText( 'The email address is not correct' ).first()
		).toBeVisible();
		await page.locator( '#email' ).fill( `${ username }@example.org` );
		await expect( field( page ) ).toHaveValue( /.{12,}/ );
		const password = await field( page ).inputValue();
		await add.click();
		await expect(
			page.getByText( 'New user created.' ).first()
		).toBeVisible();
		await expectLogin( browser, username, password );
	} );
} );

test( 'A new password can be saved on the classic screen', async ( {
	browser,
	loggedOutPage: page,
	userFactory,
} ) => {
	const { username, password } = await userFactory.create( {
		roles: [ 'editor' ],
	} );
	await signIn( page, username, password );
	await expect( page ).toHaveURL( /\/wp-admin\// );
	await page.goto( '/wp-admin/profile.php?admin_screen=classic' );
	const cancel = page.locator( '.wp-cancel-pw' );
	await openPassword( page, password );
	await cancel.click();
	await expect( field( page ) ).toBeHidden();
	await page.locator( '#first_name' ).fill( 'Mara' );
	await save( page ).click();
	await expect( page.getByText( 'Profile updated.' ) ).toBeVisible();
	const next = await openPassword( page, password );
	await save( page ).click();
	await expect( page.getByText( 'Profile updated.' ) ).toBeVisible();
	await expect( field( page ) ).toBeHidden();
	await expectLogin( browser, username, next );
} );
