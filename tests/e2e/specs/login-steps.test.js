/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

/**
 * Whether the browser has a cookie that says that someone is logged in.
 *
 * @param {import('@playwright/test').Page} page
 */
async function hasLoginCookie( page ) {
	const cookies = await page.context().cookies();
	return cookies.some( ( { name } ) =>
		/^wordpress_(logged_in_|sec_|[0-9a-f]{32}$)/.test( name )
	);
}

test.describe( 'Steps of the login', () => {
	let user;

	test.beforeEach( async ( { muPlugin, userFactory } ) => {
		await muPlugin.write(
			'login-steps.php',
			readFileSync(
				join( __dirname, '../assets/login-steps.php' ),
				'utf8'
			)
		);
		user = await userFactory.create( {
			username: `stepper-${ randomUUID() }`,
			roles: [ 'administrator' ],
		} );
	} );

	async function logIn( page ) {
		// WordPress focuses the name, or the password when it knows the name, a moment after the page is there. It
		// clears the password then.
		await expect(
			page.locator( '#user_login:focus, #user_pass:focus' )
		).toBeVisible();
		await page
			.getByLabel( 'Username or Email Address' )
			.fill( user.username );
		await page
			.getByLabel( 'Password', { exact: true } )
			.fill( user.password );
		await page.getByRole( 'button', { name: 'Log In' } ).click();
	}

	async function doSteps( page ) {
		await expect( page ).toHaveTitle( /Enter the code/ );
		expect( await hasLoginCookie( page ) ).toBe( false );
		await page.getByLabel( 'Code' ).fill( '1234' );
		await page.getByRole( 'button', { name: 'Continue' } ).click();
		await expect( page ).toHaveTitle( /New terms/ );
		expect( await hasLoginCookie( page ) ).toBe( false );
		await page.getByRole( 'button', { name: 'Accept' } ).click();
	}

	test( 'nobody is logged in before the last one', async ( {
		loggedOutPage: page,
	} ) => {
		await page.goto( '/wp-admin/edit.php?post_type=page' );
		await logIn( page );
		await expect( page ).toHaveTitle( /Enter the code/ );

		// The admin leads back to the step, and the REST API sees nobody.
		await page.goto( '/wp-admin/options-general.php' );
		await expect( page ).toHaveTitle( /Enter the code/ );
		const me = await page.request.get( '/?rest_route=/wp/v2/users/me' );
		expect( me.status() ).toBe( 401 );
		const heartbeat = await page.request.post( '/wp-admin/admin-ajax.php', {
			form: {
				action: 'heartbeat',
				screen_id: 'front',
				has_focus: 'true',
			},
		} );
		expect( ( await heartbeat.json() )[ 'wp-auth-check' ] ).toBe( false );

		// A wrong answer stays at the step.
		await page.getByLabel( 'Code' ).fill( '0000' );
		await page.getByRole( 'button', { name: 'Continue' } ).click();
		await expect( page.locator( '#login_error' ) ).toHaveText(
			'This code is wrong.'
		);

		await doSteps( page );
		await expect( page ).toHaveURL( /options-general\.php$/ );
		expect( await hasLoginCookie( page ) ).toBe( true );

		// The same browser is not asked again, while someone is logged in.
		await page.goto( '/wp-login.php' );
		await logIn( page );
		await expect( page ).toHaveURL( /\/wp-admin\// );
	} );

	test( 'someone can go back to the login, and use the site', async ( {
		loggedOutPage: page,
	} ) => {
		await page.goto( '/wp-login.php' );
		await logIn( page );
		await expect( page ).toHaveTitle( /Enter the code/ );

		// Who has seen the step can look at the site.
		await page.goto( '/?account=1' );
		await expect( page.getByRole( 'heading' ) ).toHaveText(
			'Hello visitor'
		);

		await page.goto( '/wp-login.php' );
		await expect( page ).toHaveTitle( /Enter the code/ );
		await page.getByRole( 'link', { name: 'Back to log in' } ).click();
		await expect(
			page.getByLabel( 'Username or Email Address' )
		).toBeVisible();
		await page.goto( '/wp-login.php?action=login_step' );
		await expect( page.locator( '#login-message' ) ).toContainText(
			'took too long'
		);
	} );

	test( 'an answer without the key of the form does not count', async ( {
		loggedOutPage: page,
	} ) => {
		await page.goto( '/wp-login.php' );
		await logIn( page );
		await expect( page ).toHaveTitle( /Enter the code/ );
		const response = await page.request.post(
			'/wp-login.php?action=login_step',
			{ form: { e2e_code: '1234', login_step_key: 'x' } }
		);
		expect( await response.text() ).toContain( 'Enter the code' );
	} );

	for ( const [ name, logInThere ] of [
		[
			'a form on the site',
			async ( page ) => {
				await page.goto( '/?account=1' );
				await page.getByLabel( 'Name' ).fill( user.username );
				await page.getByLabel( 'Password' ).fill( user.password );
				await page
					.getByRole( 'button', { name: 'Log in', exact: true } )
					.click();
			},
		],
		[
			'a form with JavaScript',
			async ( page ) => {
				await page.goto( '/?account=1' );
				await page.getByLabel( 'Name' ).fill( user.username );
				await page.getByLabel( 'Password' ).fill( user.password );
				await page
					.getByRole( 'button', { name: 'Log in with a script' } )
					.click();
			},
		],
		[
			'another way to log in',
			( page ) =>
				page.goto( `/?e2e_login=provider&user=${ user.username }` ),
		],
		[
			'another way that does not fire wp_login',
			( page ) =>
				page.goto(
					`/?e2e_login=quiet-provider&user=${ user.username }`
				),
		],
	] ) {
		test( `${ name } leads to the steps, and back`, async ( {
			loggedOutPage: page,
		} ) => {
			// WordPress forgets the steps of a plugin from another test here.
			await page.goto( '/wp-login.php' );
			await logInThere( page );
			await doSteps( page );
			await expect( page ).toHaveURL( /\?account=1$/ );
			await expect( page.getByRole( 'heading' ) ).toHaveText(
				`Hello ${ user.username }`
			);
		} );
	}

	for ( const where of [ 'login', 'site' ] ) {
		test( `they show when a plugin leads away from the ${ where }`, async ( {
			loggedOutPage: page,
			baseURL,
		} ) => {
			await page.context().addCookies( [
				{ name: 'e2e_redirects', value: where, url: baseURL },
				{ name: 'e2e_user', value: user.username, url: baseURL },
			] );
			await page.goto( '/wp-admin/edit.php' );

			await expect( page ).toHaveTitle( /Enter the code/ );
			await page.getByLabel( 'Code' ).fill( '0000' );
			await page.getByRole( 'button', { name: 'Continue' } ).click();
			await expect( page.locator( '#login_error' ) ).toBeVisible();
			await doSteps( page );
			await expect( page ).toHaveURL( /\?account=1$/ );
			await expect( page.getByRole( 'heading' ) ).toHaveText(
				`Hello ${ user.username }`
			);
			await page.goto( '/wp-admin/edit.php' );
			await expect( page ).toHaveURL( /edit\.php$/ );
		} );
	}

	test( 'they work with a login at another address', async ( {
		loggedOutPage: page,
		baseURL,
	} ) => {
		await page
			.context()
			.addCookies( [
				{ name: 'e2e_other_address', value: '1', url: baseURL },
			] );
		await page.goto( '/secret-door/' );
		await logIn( page );
		await expect( page ).toHaveURL( /secret-door\/\?action=login_step/ );
		await doSteps( page );
		await expect( page ).toHaveURL( /\/wp-admin\// );
		expect( ( await page.goto( '/wp-login.php' ) ).status() ).toBe( 404 );
	} );

	test( 'they work in the dialog for a session that has ended', async ( {
		loggedOutPage: page,
	} ) => {
		await page.goto( '/wp-login.php' );
		await logIn( page );
		await doSteps( page );
		await expect( page ).toHaveURL( /\/wp-admin\// );
		await page.goto( '/wp-admin/options-general.php' );

		await page.context().clearCookies( { name: /^wordpress_/ } );
		await page.evaluate( () => window.wp.heartbeat.connectNow() );
		const dialog = page.frameLocator( '#wp-auth-check-frame' );
		await dialog
			.getByLabel( 'Username or Email Address' )
			.fill( user.username );
		await dialog
			.getByLabel( 'Password', { exact: true } )
			.fill( user.password );
		await dialog.getByRole( 'button', { name: 'Log In' } ).click();
		await dialog.getByLabel( 'Code' ).fill( '1234' );
		await dialog.getByRole( 'button', { name: 'Continue' } ).click();

		// The dialog stays while steps are open.
		await expect(
			dialog.getByRole( 'button', { name: 'Accept' } )
		).toBeVisible();
		await page.evaluate( () => window.wp.heartbeat.connectNow() );
		await expect( page.locator( '#wp-auth-check' ) ).toBeVisible();
		await dialog.getByRole( 'button', { name: 'Accept' } ).click();
		await expect( page.locator( '#wp-auth-check' ) ).toBeHidden();
		expect( await hasLoginCookie( page ) ).toBe( true );
	} );

	test( 'XML-RPC refuses the password', async ( { request } ) => {
		const response = await request.post( '/xmlrpc.php', {
			headers: { 'Content-Type': 'text/xml' },
			data: `<?xml version="1.0"?><methodCall><methodName>wp.getUsersBlogs</methodName><params><param><value>${ user.username }</value></param><param><value>${ user.password }</value></param></params></methodCall>`,
		} );
		expect( await response.text() ).toContain( '<int>403</int>' );
	} );
} );
