/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';
import { markPage } from '../utils/admin-app';

const PASSWORDS = '/wp/v2/users/me/application-passwords';

/** Six groups of four characters, as WordPress shows it. */
const PASSWORD = /^\w{4}( \w{4}){5}$/;

const getApp = ( page ) => page.locator( '#wp-admin-app' );

/**
 * Opens the screen where an application asks for access.
 *
 * @param {Object} admin The fixture for the admin.
 * @param {Object} args  The request of the application.
 * @return {Promise<void>}
 */
const visitRequest = async ( admin, args ) => {
	await admin.page.goto(
		`/wp-admin/authorize-application.php?${ new URLSearchParams( args ) }`
	);
	// WordPress has to know that it is them, once in an hour.
	if ( admin.page.url().includes( 'confirm_two_factor' ) ) {
		await admin.page
			.getByLabel( 'Your current password' )
			.fill( 'password' );
		await admin.page.getByRole( 'button', { name: 'Continue' } ).click();
		await admin.page.waitForURL( /authorize-application\.php/ );
	}
};

test.use( { extraHTTPHeaders: {} } );

test.describe( 'Authorize Application in the admin app', () => {
	let name;

	test.beforeEach( () => {
		name = `Application ${ randomUUID() }`;
	} );

	test.afterEach( async ( { requestUtils } ) => {
		const passwords = await requestUtils.rest( { path: PASSWORDS } );
		for ( const password of passwords ) {
			if ( password.name.startsWith( name ) ) {
				await requestUtils.rest( {
					method: 'DELETE',
					path: `${ PASSWORDS }/${ password.uuid }`,
				} );
			}
		}
	} );

	test( 'sends the password to the application after the user confirms it', async ( {
		admin,
		page,
		muPlugin,
		requestUtils,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_authorize',
			`add_action( 'wp_authorize_application_password_form', function ( $request ) {
				?>
				<p class="form-field"><label for="e2e_reason">Reason of <?php echo esc_html( $request['app_name'] ); ?></label> <input type="text" id="e2e_reason"></p>
				<?php
			} );
			add_action( 'admin_enqueue_scripts', function () {
				wp_add_inline_script(
					'auth-app',
					"wp.hooks.addFilter( 'wp_application_passwords_approve_app_request', 'e2e', ( request, { userLogin } ) => ( { ...request, name: [ request.name, jQuery( '#e2e_reason' ).val(), userLogin ].join( '|' ) } ) );"
				);
			} );`
		);
		await page.route( 'https://example.com/**', ( route ) =>
			route.fulfill( { contentType: 'text/html', body: 'Connected' } )
		);
		await visitRequest( admin, {
			app_name: name,
			app_id: randomUUID(),
			success_url: 'https://example.com/callback?state=1',
		} );
		const app = getApp( page );
		await expect( app.getByRole( 'heading', { level: 1 } ) ).toHaveText(
			'Authorize application'
		);
		await expect( app.getByRole( 'heading', { name } ) ).toBeVisible();
		await expect(
			app.locator( 'code', { hasText: 'example.com' } )
		).toBeVisible();

		const approve = app.getByRole( 'button', { name: 'Yes, I approve' } );
		await expect( approve ).toBeDisabled();
		await app.getByLabel( `Reason of ${ name }` ).fill( 'Backup' );
		await app.getByRole( 'checkbox', { name: 'I understand' } ).check();
		await expect( approve ).toBeEnabled();
		await approve.click();

		await page.waitForURL( 'https://example.com/callback?**' );
		const { searchParams } = new URL( page.url() );
		expect( searchParams.get( 'state' ) ).toBe( '1' );
		expect( searchParams.get( 'site_url' ) ).toBeTruthy();
		expect( searchParams.get( 'user_login' ) ).toBe( 'admin' );
		expect( searchParams.get( 'password' ) ).toMatch( PASSWORD );
		const passwords = await requestUtils.rest( { path: PASSWORDS } );
		expect( passwords.map( ( password ) => password.name ) ).toContain(
			`${ name }|Backup|admin`
		);
	} );

	test( 'shows the password when the application has no address', async ( {
		admin,
		page,
	} ) => {
		await visitRequest( admin, { app_name: name } );
		const app = getApp( page );
		await app
			.getByLabel( 'New application password name' )
			.fill( `${ name } on a phone` );
		await app.getByRole( 'button', { name: 'Yes, I approve' } ).click();

		const password = app.getByLabel( `Your new password for ${ name }` );
		await expect( password ).toHaveValue( PASSWORD );
		await expect( password ).toBeFocused();
		await expect( password ).toHaveAttribute( 'readonly' );
		await expect(
			app.getByRole( 'link', { name: 'Manage application passwords' } )
		).toBeVisible();
	} );

	test( 'creates no password when the user or the server refuses', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await page.route(
			( url ) => url.href.includes( 'application-passwords' ),
			( route ) =>
				route.fulfill( {
					status: 409,
					json: { code: 'e2e', message: 'Not on this site.' },
				} )
		);
		await visitRequest( admin, { app_name: name } );
		const app = getApp( page );
		await app.getByRole( 'button', { name: 'Yes, I approve' } ).click();
		await expect( app.getByRole( 'alert' ) ).toContainText(
			'Not on this site.'
		);

		await app
			.getByRole( 'button', { name: 'No, I do not approve' } )
			.click();
		await expect( app.getByRole( 'alert' ) ).toContainText(
			'You have not approved this connection.'
		);
		await expect(
			app.getByRole( 'button', { name: 'Yes, I approve' } )
		).toBeHidden();
		const passwords = await requestUtils.rest( { path: PASSWORDS } );
		expect(
			passwords.filter( ( password ) => password.name === name )
		).toEqual( [] );
	} );
} );

test.describe( 'All Settings in the admin app', () => {
	test( 'only sends the options that are different', async ( {
		admin,
		page,
		muPlugin,
	} ) => {
		await addPagePlugin(
			page,
			muPlugin,
			'e2e_admin_app_options',
			`add_option( 'e2e_app_tea', 'Green' );
			add_option( 'e2e_app_lines', "One\\nTwo" );
			add_option( 'e2e_app_list', array( 'Green' ) );
			add_option( 'e2e.app.dots', 'Green' );`
		);
		// The plugin adds the options in the first request.
		await admin.visitAdminPage( 'options.php' );
		await admin.visitAdminPage( 'options.php' );
		await markPage( page );
		const app = getApp( page );
		await app.getByRole( 'searchbox' ).fill( 'e2e' );
		const tea = app.getByLabel( 'e2e_app_tea' );
		await expect( tea ).toBeVisible();
		await expect( app.getByLabel( 'e2e_app_lines' ) ).toHaveValue(
			'One\nTwo'
		);
		await expect( app.getByLabel( 'blogname' ) ).toBeHidden();
		// Nobody can change these here without breaking them.
		await expect(
			app.getByRole( 'row', { name: 'e2e_app_list' } )
		).toContainText( 'SERIALIZED DATA' );
		await expect( app.getByLabel( 'e2e.app.dots' ) ).toBeHidden();

		const save = app.getByRole( 'button', { name: 'Save' } );
		await expect( save ).toBeDisabled();
		const value = `Tea & "milk" ${ randomUUID() }`;
		await tea.fill( value );
		await expect( app ).toContainText( 'You have unsaved changes.' );
		// It is still different when the search does not find it anymore.
		await app.getByRole( 'searchbox' ).fill( 'e2e_app_lines' );
		await expect( tea ).toBeHidden();
		await expect( save ).toBeEnabled();
		await app.getByRole( 'searchbox' ).fill( 'e2e' );
		await expect( tea ).toHaveValue( value );

		const [ request ] = await Promise.all( [
			page.waitForRequest(
				( sent ) =>
					sent.method() === 'POST' &&
					sent.url().includes( '/options.php' )
			),
			tea.press( 'Enter' ),
		] );
		const body = request.postData();
		expect( body ).toContain( value );
		expect( body ).not.toContain( 'e2e_app_lines' );
		expect( body ).not.toContain( 'blogname' );
		await expect( tea ).toHaveValue( value );
		await expect(
			app.getByRole( 'button', { name: 'Saved' } )
		).toBeDisabled();
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
			true
		);

		await page.reload();
		await app.getByRole( 'searchbox' ).fill( 'e2e_app_tea' );
		await expect( tea ).toHaveValue( value );
	} );
} );

test.describe( 'The screens about WordPress in the admin app', () => {
	test( 'show the text of the release and open without a page load', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'about.php' );
		await markPage( page );
		const app = getApp( page );
		await expect( app.locator( '.about__section' ).first() ).toBeVisible();

		for ( const [ tab, title ] of [
			[ 'Freedoms', 'The Four Freedoms' ],
			[ 'Privacy', 'Privacy' ],
			[ 'Get involved', 'Get involved' ],
			[ 'Credits', 'Contributors' ],
		] ) {
			await app
				.getByRole( 'link', { name: tab, exact: true } )
				.first()
				.click();
			await expect( app.getByRole( 'heading', { level: 1 } ) ).toHaveText(
				title
			);
			await expect(
				app.locator( '.about__section' ).first()
			).toBeVisible();
		}
		expect( await page.evaluate( () => window.isSameDocument ) ).toBe(
			true
		);
	} );
} );
