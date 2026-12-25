/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { markPage } from '../utils/admin-app';

const getApp = ( page ) => page.locator( '#wp-admin-app' );

const title = ( page ) =>
	getApp( page ).getByRole( 'heading', { level: 1 } );

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Errors in the admin app', () => {
	test( 'have the frame of every other screen, and a way on', async ( {
		loggedOutPage: page,
		userFactory,
	} ) => {
		const errors = [];
		page.on( 'pageerror', ( { message } ) => errors.push( message ) );
		const { username, password } = await userFactory.create( {
			roles: [ 'subscriber' ],
		} );
		await page.goto( '/wp-login.php' );
		await page.getByLabel( 'Username or Email Address' ).fill( username );
		await page.getByLabel( 'Password', { exact: true } ).fill( password );
		await page.getByRole( 'button', { name: 'Log In' } ).click();
		await expect( title( page ) ).toHaveText( 'Profile' );

		// WordPress refuses this one before the toolbar is there, and the next one after its screen has started.
		for ( const [ path, name ] of [
			[
				'options-general.php',
				'Sorry, you are not allowed to access this page',
			],
			[ 'users.php', 'You need a higher level of permission' ],
			// This file has no toolbar and no menu when it works.
			[ 'customize.php', 'You need a higher level of permission' ],
		] ) {
			const response = await page.goto( `/wp-admin/${ path }` );
			expect( response.status() ).toBe( 403 );
			await expect( title( page ) ).toHaveText( name );
			await expect( page.locator( '#wp-admin-app' ) ).toHaveCount( 1 );
			await expect(
				page.locator( '#wp-admin-bar-my-account' )
			).toBeVisible();
		}
		await expect( getApp( page ) ).toContainText(
			'Sorry, you are not allowed to customize this site.'
		);

		// The other screens open from here without a page load.
		const checkPage = await markPage( page );
		await page
			.locator( '#adminmenu' )
			.getByRole( 'link', { name: 'Profile', exact: true } )
			.first()
			.click();
		await expect( title( page ) ).toHaveText( 'Profile' );
		await checkPage();
		expect( errors ).toEqual( [] );
	} );

	test( 'go back to where the user was', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'tools.php' );
		await page.goto(
			'/wp-admin/comment.php?action=approvecomment&c=1&_wpnonce=old',
			{ referer: page.url() }
		);
		await expect( title( page ) ).toHaveText(
			'The link you followed has expired'
		);
		await expect(
			getApp( page ).getByRole( 'link', { name: 'Please try again' } )
		).toHaveAttribute( 'href', /tools\.php/ );
		await getApp( page ).getByRole( 'button', { name: 'Go back' } ).click();
		await expect( page ).toHaveURL( /tools\.php/ );
	} );

	test( 'show for a comment that does not exist', async ( { page } ) => {
		await page.goto(
			'/wp-admin/comment.php?action=editcomment&c=99999999'
		);
		await expect( title( page ) ).toHaveText( 'Something went wrong' );
		await expect( getApp( page ) ).toContainText( 'Invalid comment ID.' );
	} );
} );
