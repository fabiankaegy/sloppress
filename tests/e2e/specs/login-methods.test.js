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

// The settings are a screen of the admin app.
test.use( { extraHTTPHeaders: {} } );

test.describe( 'Other ways to log in', () => {
	let admin;
	let editor;

	test.beforeEach( async ( { muPlugin, userFactory } ) => {
		await muPlugin.write(
			'login-methods.php',
			readFileSync(
				join( __dirname, '../assets/login-methods.php' ),
				'utf8'
			)
		);
		admin = await userFactory.create( { roles: [ 'administrator' ] } );
		editor = await userFactory.create( { roles: [ 'editor' ] } );
	} );

	const setCookies = ( page, baseURL, values ) =>
		page.context().addCookies(
			Object.entries( values ).map( ( [ name, value ] ) => ( {
				name,
				value,
				url: baseURL,
			} ) )
		);

	async function answerAsAcme( page, name, hasFactor = false ) {
		await expect( page ).toHaveTitle( 'Acme' );
		await page.getByLabel( 'Name' ).fill( name );
		await page
			.getByLabel( 'With a second factor' )
			.setChecked( hasFactor );
		await page.getByRole( 'button' ).click();
	}

	async function logIn( page, { username, password } ) {
		await expect(
			page.locator( '#user_login:focus, #user_pass:focus' )
		).toBeVisible();
		await page.getByLabel( 'Username or Email Address' ).fill( username );
		await page.getByLabel( 'Password', { exact: true } ).fill( password );
		await page.getByRole( 'button', { name: 'Log In' } ).click();
	}

	async function getMails( page, { user } ) {
		const response = await page.request.get(
			`/?e2e_mails_of=${ encodeURIComponent( user.email ) }`
		);
		return response.json();
	}

	test( 'a button leads to the company, and back to the page', async ( {
		loggedOutPage: page,
		baseURL,
	} ) => {
		await page.goto( '/wp-login.php' );
		await expect( page.locator( '.login-methods' ) ).toHaveCount( 0 );

		await setCookies( page, baseURL, { e2e_company: 'works' } );
		await page.goto( '/wp-admin/edit.php?post_type=page' );
		await expect(
			page.getByLabel( 'Username or Email Address' )
		).toBeVisible();
		await page.getByRole( 'link', { name: 'Continue with Acme' } ).click();
		await answerAsAcme( page, editor.username );
		await expect( page ).toHaveURL( /edit\.php\?post_type=page$/ );
	} );

	test( 'an error of the company shows on the login', async ( {
		loggedOutPage: page,
		baseURL,
	} ) => {
		await setCookies( page, baseURL, { e2e_company: 'works' } );
		await page.goto( '/wp-login.php' );
		await page.getByRole( 'link', { name: 'Continue with Acme' } ).click();
		await answerAsAcme( page, 'nobody' );
		await expect( page.locator( '#login_error' ) ).toHaveText(
			'Acme does not know you.'
		);

		await page.goto(
			'/wp-login.php?login_error=Call+this+number&login_error_key=x'
		);
		await expect( page.locator( '#login_error' ) ).toHaveCount( 0 );
	} );

	test( 'the second factor of the company counts when it says so', async ( {
		loggedOutPage: page,
		baseURL,
	} ) => {
		await setCookies( page, baseURL, {
			e2e_company: 'works',
			e2e_second_factor: '1',
		} );
		await page.goto( '/wp-login.php' );
		await page.getByRole( 'link', { name: 'Continue with Acme' } ).click();
		await answerAsAcme( page, editor.username );
		await expect( page ).toHaveTitle( /Second factor/ );
		await page.getByRole( 'button', { name: 'Continue' } ).click();
		await expect( page ).toHaveURL( /\/wp-admin\// );

		await page.context().clearCookies( { name: /^wordpress_/ } );
		await page.goto( '/wp-login.php' );
		await page.getByRole( 'link', { name: 'Continue with Acme' } ).click();
		await answerAsAcme( page, editor.username, true );
		await expect( page ).toHaveURL( /\/wp-admin\// );
	} );

	test( 'a site can allow only the company', async ( {
		loggedOutPage: page,
		baseURL,
	} ) => {
		await setCookies( page, baseURL, {
			e2e_company: 'works',
			e2e_only_company: '1',
		} );
		await page.goto( '/wp-admin/edit.php' );
		await answerAsAcme( page, editor.username );
		await expect( page ).toHaveURL( /edit\.php$/ );

		// After logging out, nobody is sent back at once.
		await page.context().clearCookies( { name: /^wordpress_/ } );
		await page.goto( '/wp-login.php?loggedout=true' );
		await expect(
			page.getByRole( 'link', { name: 'Continue with Acme' } )
		).toBeVisible();
		await expect( page.locator( '#loginform' ) ).toHaveCount( 0 );

		// The password of an editor does not work, also without the form.
		const response = await page.request.post( '/wp-login.php', {
			form: { log: editor.username, pwd: editor.password },
		} );
		expect( await response.text() ).toContain( 'people log in with Acme' );
		await page.goto( '/wp-admin/' );
		await expect( page ).toHaveTitle( 'Acme' );
	} );

	for ( const company of [ 'fails', 'sends-back-an-error' ] ) {
		test( `an administrator gets in when the company ${ company }`, async ( {
			loggedOutPage: page,
			baseURL,
		} ) => {
			await setCookies( page, baseURL, {
				e2e_company: company,
				e2e_only_company: '1',
			} );
			await page.goto( '/wp-admin/edit.php' );
			await expect( page.locator( '#login_error' ) ).toBeVisible();
			await page.getByRole( 'link', { name: 'administrator' } ).click();

			const posts = [];
			page.on( 'request', ( request ) => {
				if (
					request.method() === 'POST' &&
					request.url().includes( 'login_step' )
				) {
					posts.push( request.url() );
				}
			} );
			// A browser can fill in a code before the script of the page runs.
			await page.addInitScript( () => {
				const observer = new MutationObserver( () => {
					const field = document.getElementById( 'two_factor_code' );
					if ( field ) {
						observer.disconnect();
						field.value = '000000';
					}
				} );
				observer.observe( document, { childList: true, subtree: true } );
			} );
			await logIn( page, admin );

			// A code with all of its digits sends itself, but not again after the error.
			await expect( page ).toHaveTitle( /Check your email/ );
			await expect( page.locator( '#login_error' ) ).toBeVisible();
			await page.waitForLoadState();
			await expect( page.getByLabel( 'Code' ) ).toHaveValue( '000000' );
			expect( posts ).toHaveLength( 1 );

			let mails = await getMails( page, admin );
			const [ first ] = mails.at( -1 ).match( /\b\d{6}\b/ );
			await page
				.getByRole( 'button', { name: 'Send a new code' } )
				.click();
			// Here it is the old one, so only what someone enters is sent, and only once.
			await expect( page.locator( '#login-message' ) ).toBeVisible();
			await page.waitForLoadState();
			await expect( page.getByLabel( 'Code' ) ).toHaveValue( '000000' );
			expect( posts ).toHaveLength( 2 );

			// Someone stops the request, and can send it again.
			posts.length = 0;
			const states = await page
				.getByLabel( 'Code' )
				.evaluate( ( field, code ) => {
					const { form } = field;
					const enter = () => {
						field.value = code;
						field.dispatchEvent(
							new Event( 'input', { bubbles: true } )
						);
						return form.getAttribute( 'aria-busy' );
					};
					const before = enter();
					window.stop();
					field.dispatchEvent(
						new KeyboardEvent( 'keydown', {
							key: 'Escape',
							bubbles: true,
						} )
					);
					const stopped = form.getAttribute( 'aria-busy' );
					const after = enter();
					form.requestSubmit(); // The Enter key.
					return [ before, stopped, after ];
				}, first );
			expect( states ).toEqual( [ 'true', 'false', 'true' ] );
			await expect( page.locator( '#login_error' ) ).toBeVisible();
			expect( posts ).toHaveLength( 1 );

			mails = await getMails( page, admin );
			const [ second ] = mails.at( -1 ).match( /\b\d{6}\b/ );
			// Not after a wrong one. The Enter key is for "Verify" and not for another code.
			await page.getByLabel( 'Code' ).fill( second );
			await page.getByLabel( 'Code' ).press( 'Enter' );
			await expect( page ).toHaveURL( /edit\.php$/ );
			expect( ( await getMails( page, admin ) ).at( -1 ) ).toContain(
				'with a password'
			);
		} );
	}

	test( 'an administrator gets in when the company is gone', async ( {
		loggedOutPage: page,
		baseURL,
	} ) => {
		await setCookies( page, baseURL, {
			e2e_company: 'is-gone',
			e2e_only_company: '1',
		} );
		// The browser shows its own error, so people go back to the login.
		for ( let i = 0; i < 3; i++ ) {
			await page.goto( '/wp-login.php' ).catch( () => {} );
		}
		// The browser can still be on its way to its own error.
		await expect( async () => {
			await page.goto( '/wp-login.php' );
		} ).toPass();
		await page.getByRole( 'link', { name: 'administrator' } ).click();
		await logIn( page, editor );
		await expect( page.locator( '#login_error' ) ).toContainText(
			'Only administrators'
		);
		await logIn( page, admin );
		await expect( page ).toHaveTitle( /Check your email/ );
	} );

	test( 'an administrator gets in when the plugin is gone', async ( {
		loggedOutPage: page,
		baseURL,
	} ) => {
		await setCookies( page, baseURL, { e2e_only_company: '1' } );
		await page.goto( '/wp-login.php' );
		await expect(
			page.getByText( 'it is not available at the moment' )
		).toBeVisible();
		await page.getByRole( 'link', { name: 'administrator' } ).click();
		await logIn( page, admin );
		await expect( page ).toHaveTitle( /Check your email/ );
	} );

	test( 'the general settings decide it', async ( { page, baseURL } ) => {
		await setCookies( page, baseURL, {
			e2e_company: 'works',
			e2e_stored_setting: '1',
		} );
		await page.goto( '/wp-admin/options-general.php' );
		const setting = page.getByLabel( 'Ways to log in' );
		async function save( value ) {
			// A run that was stopped can have left a value.
			if ( ( await setting.inputValue() ) === value ) {
				return;
			}
			await setting.selectOption( value );
			await page.getByRole( 'button', { name: 'Save' } ).click();
			await expect(
				page.getByRole( 'button', { name: 'Saved' } )
			).toBeVisible();
		}
		await save( '' );
		await save( 'e2e/acme' );
		await page.reload();
		await expect( setting ).toHaveValue( 'e2e/acme' );
		await save( '' );
	} );
} );
