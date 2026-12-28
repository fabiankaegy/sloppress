/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

// The login leads to the admin app.
test.use( { extraHTTPHeaders: {} } );

const LOGIN = '/wp-login.php';

/** Counts what the browser sends to the login. */
const countPosts = ( page ) => {
	const posts = [];
	page.on( 'request', ( request ) => {
		if ( 'POST' === request.method() && request.url().includes( LOGIN ) ) {
			posts.push( request.url() );
		}
	} );
	return posts;
};

const logIn = async ( page, name, password ) => {
	await page.getByLabel( 'Username or email address' ).fill( name );
	await page.getByLabel( 'Password', { exact: true } ).fill( password );
	await page.getByRole( 'button', { name: 'Log in', exact: true } ).click();
};

/** Opens the login, and marks the page, so that a test sees when it loads again. */
const open = async ( page, url = LOGIN ) => {
	await page.goto( url );
	await expect( page.locator( '#user_login' ) ).toBeFocused();
	await page.evaluate( () => ( window.isSamePage = true ) );
};
const isSamePage = ( page ) => page.evaluate( () => !! window.isSamePage );

/**
 * Writes a plugin that only does something for this page, because the site keeps it for the tests after this one.
 */
const usePlugin = async ( page, muPlugin, name, php ) => {
	await muPlugin.write(
		`${ name }.php`,
		`<?php if ( '${ name }' === ( $_COOKIE['login_test'] ?? '' ) ) { ${ php } }`
	);
	await page.context().addCookies( [
		{
			name: 'login_test',
			value: name,
			url: test.info().project.use.baseURL,
		},
	] );
};

test.describe( 'The login', () => {
	test( 'shows an error without a new page, and sends the password once', async ( {
		loggedOutPage: page,
	} ) => {
		const posts = countPosts( page );
		await open( page );
		await logIn( page, 'admin', 'wrong' );

		const error = page.getByRole( 'alert' );
		await expect( error ).toContainText( 'is incorrect' );
		await expect( page.locator( '#user_login' ) ).toHaveValue( 'admin' );
		const password = page.locator( '#user_pass' );
		await expect( password ).toBeFocused();
		await expect( password ).toHaveValue( '' );
		await expect( password ).toHaveAttribute( 'aria-invalid', 'true' );
		await expect( password ).toHaveAccessibleDescription( /is incorrect/ );
		expect( await isSamePage( page ) ).toBe( true );
		expect( posts ).toHaveLength( 1 );

		await logIn( page, 'admin', 'password' );
		await expect( page ).toHaveURL( /\/wp-admin\// );
		expect( posts ).toHaveLength( 2 );
	} );

	test( 'leaves the focus where someone is typing', async ( {
		loggedOutPage: page,
	} ) => {
		// WordPress focuses the name 200 ms after the form is there.
		await page.goto( LOGIN, { waitUntil: 'commit' } );
		await page.locator( '#user_pass' ).focus();
		await page.keyboard.type( 'my secret password', { delay: 40 } );
		await expect( page.locator( '#user_pass' ) ).toHaveValue(
			'my secret password'
		);
		await expect( page.locator( '#user_login' ) ).toHaveValue( '' );
	} );

	test( 'keeps a name with a typo, and selects it', async ( {
		loggedOutPage: page,
	} ) => {
		await open( page );
		const name = page.locator( '#user_login' );
		const getSelected = () =>
			name.evaluate( ( field ) =>
				field.value.slice( field.selectionStart, field.selectionEnd )
			);
		await logIn( page, 'amdin', 'password' );

		await expect( name ).toHaveAttribute( 'aria-invalid', 'true' );
		await expect( name ).toBeFocused();
		await expect( name ).toHaveValue( 'amdin' );
		expect( await getSelected() ).toBe( 'amdin' );

		// The same as a page of its own.
		await page.evaluate( () =>
			document.getElementById( 'login-in-place' ).remove()
		);
		await logIn( page, 'amdin@example.org', 'password' );
		await expect( page.getByText( 'Unknown email address' ) ).toBeVisible();
		expect( await isSamePage( page ) ).toBe( false );
		await expect( name ).toBeFocused();
		await expect.poll( getSelected ).toBe( 'amdin@example.org' );
	} );

	test( 'moves to the lost password and back', async ( {
		loggedOutPage: page,
	} ) => {
		await open( page, `${ LOGIN }?redirect_to=%2Fwp-admin%2Fprofile.php` );
		const { href } = new URL( page.url() );
		await page.locator( '#user_login' ).fill( 'someone' );
		await page.getByRole( 'link', { name: 'Lost your password?' } ).click();

		const heading = page.locator( '.login-title' );
		await expect( heading ).toHaveText( 'Lost password' );
		await expect( page ).toHaveURL( /action=lostpassword/ );
		await expect( page ).toHaveTitle( /Lost Password/ );
		await expect( page.locator( '#user_login' ) ).toBeFocused();
		await expect( page.locator( '#user_login' ) ).toHaveValue( 'someone' );

		await page.goBack();
		await expect( page.locator( '#loginform' ) ).toBeVisible();
		await page.goForward();
		await expect( heading ).toHaveText( 'Lost password' );

		await page.getByRole( 'link', { name: 'Back to log in' } ).click();
		await expect( page.locator( '#loginform' ) ).toBeVisible();
		await expect( page ).toHaveURL( href );
		expect( await isSamePage( page ) ).toBe( true );

		// The scripts of the form still work.
		await page.locator( '#user_pass' ).fill( 'secret' );
		await page.getByRole( 'button', { name: 'Show password' } ).click();
		await expect( page.locator( '#user_pass' ) ).toHaveAttribute(
			'type',
			'text'
		);
	} );

	test( 'does not send a password again when there is no answer', async ( {
		loggedOutPage: page,
	} ) => {
		await open( page );
		const posts = countPosts( page );
		await page.route( '**/wp-login.php', ( route ) => route.abort() );
		await logIn( page, 'admin', 'password' );

		await expect( page.getByRole( 'alert' ) ).toContainText(
			'please try again'
		);
		await expect( page.locator( '#user_pass' ) ).toHaveValue( 'password' );
		expect( posts ).toHaveLength( 1 );
	} );

	test( 'shows an answer of a plugin as a page, without another attempt', async ( {
		loggedOutPage: page,
		muPlugin,
	} ) => {
		await usePlugin(
			page,
			muPlugin,
			'login-second-step',
			`add_action( 'wp_login', function() {
				wp_clear_auth_cookie();
				login_header( 'One more step' );
				echo '<form id="loginform" method="post"><p><label for="code">Code</label><input class="input" name="code" id="code"></p></form>';
				echo '<script>document.getElementById( "code" ).value = "ready";</script>';
				login_footer();
				exit;
			} );`
		);
		await open( page );
		const posts = countPosts( page );
		await logIn( page, 'admin', 'password' );

		await expect( page.locator( '.login-title' ) ).toHaveText(
			'One more step'
		);
		await expect( page.getByLabel( 'Code' ) ).toHaveValue( 'ready' );
		expect( posts ).toHaveLength( 1 );
	} );

	test( 'loads a new page when a plugin has something in the form', async ( {
		loggedOutPage: page,
		muPlugin,
	} ) => {
		await usePlugin(
			page,
			muPlugin,
			'login-field',
			`add_action( 'login_form', function() { echo '<p id="acme">Acme</p>'; } );`
		);
		await open( page );
		await logIn( page, 'admin', 'wrong' );

		await expect( page.locator( '#login_error' ) ).toBeVisible();
		expect( await isSamePage( page ) ).toBe( false );
	} );

	test( 'keeps the look of a site that changed it', async ( {
		loggedOutPage: page,
		muPlugin,
	} ) => {
		const getStylesheets = () =>
			page.evaluate( () =>
				[
					...document.querySelectorAll( 'link[rel="stylesheet"]' ),
				].map( ( { id } ) => id )
			);
		await open( page );
		expect( await getStylesheets() ).toEqual( [
			'wp-theme-css',
			'login-design-css',
		] );

		const css = `add_action( 'login_head', function() { echo '<style>CSS</style>'; } );`;
		await usePlugin(
			page,
			muPlugin,
			'login-logo',
			css.replace( 'CSS', '#login h1 a { width: 200px; height: 50px }' )
		);
		await open( page );
		expect( await getStylesheets() ).toContain( 'login-design-css' );
		await expect( page.locator( '.wp-login-logo a' ) ).toHaveCSS(
			'width',
			'200px'
		);

		await usePlugin(
			page,
			muPlugin,
			'login-color',
			css.replace( 'CSS', 'body.login { background: #123 }' )
		);
		await open( page );
		expect( await getStylesheets() ).toContain( 'login-css' );
		expect( await getStylesheets() ).not.toContain( 'login-design-css' );
	} );

	test( 'works without JavaScript', async ( { browser, baseURL } ) => {
		const context = await browser.newContext( {
			baseURL,
			javaScriptEnabled: false,
			storageState: { cookies: [], origins: [] },
		} );
		const page = await context.newPage();
		await page.goto( LOGIN );
		await logIn( page, 'admin', 'wrong' );
		await expect( page.locator( '#login_error' ) ).toBeVisible();

		await page
			.getByRole( 'link', { name: 'Lost your password?' } )
			.first()
			.click();
		await expect( page.locator( '#lostpasswordform' ) ).toBeVisible();
		await context.close();
	} );
} );

// Someone has unsaved changes behind this dialog, so every browser has to get it right.
for ( const name of [ 'chromium', 'firefox', 'webkit' ] ) {
	test( `The dialog after a session has expired keeps unsaved changes in ${ name }`, async ( {
		playwright,
		baseURL,
		userFactory,
	} ) => {
		// All sessions of a user are in one row, and other tests log in as `admin` at the same moment.
		const { username, password } = await userFactory.create( {
			roles: [ 'administrator' ],
		} );
		const browser = await playwright[ name ].launch();
		try {
			// Without this, it has the login of the tests.
			const page = await browser.newPage( {
				baseURL,
				storageState: { cookies: [], origins: [] },
			} );
			await open( page );
			await logIn( page, username, password );
			await expect( page ).toHaveURL( /\/wp-admin\// );

			await page.goto( '/wp-admin/options-general.php' );
			const tagline = page.getByRole( 'textbox', { name: 'Tagline' } );
			const save = page
				.locator( '#wp-admin-app' )
				.getByRole( 'button', { name: 'Save', exact: true } );
			const before = await tagline.inputValue();
			const text = `Not saved in ${ name } ${ Date.now() }`;
			await tagline.fill( text );
			await expect( save ).toBeEnabled();

			await page.context().clearCookies();
			await page.evaluate( () =>
				window
					.jQuery( document )
					.trigger( 'heartbeat-tick', [ { 'wp-auth-check': false } ] )
			);
			const frame = page.locator( '#wp-auth-check-frame' );
			const dialog = page.frameLocator( '#wp-auth-check-frame' );
			await expect(
				dialog.getByRole( 'heading', {
					name: 'Your session has expired',
				} )
			).toBeVisible();

			await logIn( dialog, username, 'wrong' );
			await expect( dialog.locator( '#login_error' ) ).toContainText(
				'is incorrect'
			);
			await expect( dialog.locator( '#user_pass' ) ).toBeFocused();
			await logIn( dialog, username, password );
			await expect( frame ).toHaveCount( 0 );
			await expect( page.locator( '#wp-auth-check-wrap' ) ).toBeHidden();
			await expect( tagline ).toHaveValue( text );

			const saved = page.locator( '#a11y-speak-polite' );
			await save.click();
			await expect( saved ).toContainText( 'Settings saved.' );
			await page.reload();
			await expect( tagline ).toHaveValue( text );

			await tagline.fill( before );
			await save.click();
			await expect( saved ).toContainText( 'Settings saved.' );
		} finally {
			await browser.close();
		}
	} );
}
