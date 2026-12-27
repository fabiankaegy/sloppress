/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { signIn } from '../fixtures/user';

// The settings are a screen of the admin app.
test.use( { extraHTTPHeaders: {} } );

/**
 * The rule is only for the browser with the cookie, because it counts for the whole site, and other tests run at the same
 * time.
 */
const plugin = `<?php
if ( isset( $_COOKIE['e2e_rule'] ) ) {
	add_filter( 'pre_option_two_factor_required', static fn() => array(
		'roles' => array( 'author' => time() - (int) $_COOKIE['e2e_rule'] * DAY_IN_SECONDS ),
		'days'  => 7,
	) );
}
add_filter( 'pre_wp_mail', static function ( $sent, $mail ) {
	update_option( 'e2e_rule_mail_' . md5( $mail['to'] ), $mail['message'] );
	return true;
}, 10, 2 );
add_action( 'init', static function () {
	if ( isset( $_GET['e2e_rule_mail'] ) ) {
		wp_send_json( get_option( 'e2e_rule_mail_' . md5( $_GET['e2e_rule_mail'] ) ) );
	}
	// The code that an authenticator app shows for the key on the page.
	if ( isset( $_GET['e2e_rule_code'] ) ) {
		wp_send_json( WP_Two_Factor::get_code( $_GET['e2e_rule_code'], intdiv( time(), 30 ) ) );
	}
} );`;

test.describe( 'The rule that some roles need two-factor authentication', () => {
	async function start( { page, muPlugin, userFactory, baseURL }, days ) {
		await muPlugin.write( 'two-factor-rule.php', plugin );
		const { user, username, password } = await userFactory.create( {
			roles: [ 'author' ],
		} );
		// The plugin has created the user now, and the days count from that moment.
		await page
			.context()
			.addCookies( [
				{ name: 'e2e_rule', value: String( days ), url: baseURL },
			] );
		return { user, username, password };
	}

	test( 'it reminds people, and leads to the setup', async ( {
		loggedOutPage: page,
		muPlugin,
		userFactory,
		baseURL,
	} ) => {
		const { username, password } = await start(
			{ page, muPlugin, userFactory, baseURL },
			1
		);
		await signIn( page, username, password );
		await expect( page ).toHaveTitle( /Protect your account/ );
		await page.getByRole( 'button', { name: 'Later' } ).click();
		await expect( page ).toHaveURL( /\/wp-admin\// );
		await page.goto( '/wp-admin/profile.php?page=two-factor' );
		await expect(
			page.getByText( 'This site requires it for your role' )
		).toBeVisible();

		await page.goto( '/wp-login.php?loggedout=true&reauth=1' );
		await signIn( page, username, password );
		await page.getByRole( 'button', { name: 'Set up now' } ).click();
		await expect( page ).toHaveURL( /page=two-factor/ );
	} );

	test( 'the setup is a part of the login after the deadline', async ( {
		loggedOutPage: page,
		muPlugin,
		userFactory,
		baseURL,
	} ) => {
		await muPlugin.write(
			'two-factor-old-user.php',
			`<?php add_filter( 'pre_user_registered', static fn() => '2020-01-01 00:00:00' );
			add_filter( 'wp_pre_insert_user_data', static fn( $data ) => array( 'user_registered' => '2020-01-01 00:00:00' ) + $data );`
		);
		const { user, username, password } = await start(
			{ page, muPlugin, userFactory, baseURL },
			8
		);
		await page.goto( '/wp-admin/edit.php' );
		// WordPress focuses a field a moment after the page is there, and clears the password then.
		await expect(
			page.locator( '#user_login:focus, #user_pass:focus' )
		).toBeVisible();
		await page.getByLabel( 'Username or Email Address' ).fill( username );
		await page.getByLabel( 'Password', { exact: true } ).fill( password );
		await page.locator( '#wp-submit' ).click();

		// Whoever only has the password does not get further.
		await expect( page ).toHaveTitle( /Check your email/ );
		const mail = await (
			await page.request.get(
				`/?e2e_rule_mail=${ encodeURIComponent( user.email ) }`
			)
		).json();
		await page
			.getByLabel( 'Code' )
			.fill( mail.match( /(?<!\d)\d{6}(?!\d)/ )[ 0 ] );
		await page.getByRole( 'button', { name: 'Verify' } ).click();

		await expect( page ).toHaveTitle( /Set up an authenticator app/ );
		await expect(
			page.getByRole( 'img', { name: 'QR code' } )
		).toBeVisible();
		const key = ( await page.locator( '.login-key' ).innerText() ).replace(
			/\s/g,
			''
		);
		await page.getByLabel( 'Authentication code' ).fill( '000000' );
		await page.getByRole( 'button', { name: 'Continue' } ).click();
		await expect( page.locator( '#login_error' ) ).toBeVisible();
		await page
			.getByLabel( 'Authentication code' )
			.fill(
				await (
					await page.request.get( `/?e2e_rule_code=${ key }` )
				).json()
			);
		await page.getByRole( 'button', { name: 'Continue' } ).click();

		await expect( page ).toHaveTitle( /Save your recovery codes/ );
		await expect( page.locator( '.login-codes li' ) ).toHaveCount( 10 );
		await page.getByRole( 'button', { name: 'I have saved them' } ).click();
		await expect( page ).toHaveURL( /wp-admin\/edit\.php/ );

		// Nobody with the rule can turn it off.
		await page.goto( '/wp-admin/profile.php?page=two-factor' );
		await expect(
			page.getByRole( 'heading', {
				name: 'Two-factor authentication is on',
			} )
		).toBeVisible();
		await expect(
			page.getByRole( 'button', { name: 'Turn off two-factor' } )
		).toHaveCount( 0 );
	} );

	test( 'only someone who has it can turn the rule on', async ( {
		page,
	} ) => {
		await page.goto( '/wp-admin/options-general.php' );
		await expect(
			page.getByText( 'Turn on two-factor authentication for yourself' )
		).toBeVisible();
		await expect( page.getByLabel( 'Administrator' ) ).toBeDisabled();
	} );

	test( 'the setting leads to the people who have not set it up yet', async ( {
		page,
		muPlugin,
		userFactory,
		baseURL,
	} ) => {
		const { username } = await start(
			{ page, muPlugin, userFactory, baseURL },
			1
		);
		await page.goto( '/wp-admin/options-general.php' );
		await expect( page.getByText( 'not set it up yet' ) ).toBeVisible();
		await page.getByRole( 'link', { name: 'Show them' } ).click();
		await expect( page ).toHaveURL( /two_factor=missing/ );
		await expect(
			page.getByRole( 'link', { name: /Without two-factor/ } )
		).toBeVisible();
		await expect(
			page.getByRole( 'link', { name: username, exact: true } )
		).toBeVisible();
		await expect(
			page.getByRole( 'link', { name: 'admin', exact: true } )
		).toHaveCount( 0 );
	} );
} );
