/**
 * External dependencies
 */
import { createHmac } from 'node:crypto';
import { readFileSync } from 'node:fs';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { signIn } from '../fixtures/user';

// The settings are a screen of the admin app.
test.use( { extraHTTPHeaders: {} } );

/**
 * Returns the code that an authenticator app shows.
 *
 * @param {string} secret The secret, in Base32.
 * @param {number} offset How many times 30 seconds later. Each code works once, so a test needs several.
 */
function getCode( secret, offset = 0 ) {
	const bits = [ ...secret ]
		.map( ( letter ) =>
			'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'
				.indexOf( letter )
				.toString( 2 )
				.padStart( 5, '0' )
		)
		.join( '' );
	const key = Buffer.from(
		bits.match( /.{8}/g ).map( ( byte ) => parseInt( byte, 2 ) )
	);
	const time = Buffer.alloc( 8 );
	time.writeBigUInt64BE(
		BigInt( Math.floor( Date.now() / 30000 ) + offset )
	);
	const hash = createHmac( 'sha1', key ).update( time ).digest();
	// eslint-disable-next-line no-bitwise
	const start = hash[ 19 ] & 15;
	// eslint-disable-next-line no-bitwise
	const number = hash.readUInt32BE( start ) & 0x7fffffff;
	return String( number % 1000000 ).padStart( 6, '0' );
}

test.describe( 'Two-factor authentication', () => {
	async function turnOn( page, password, getMailCode ) {
		await page.goto( '/wp-admin/profile.php' );
		await page
			.locator( '.user-two-factor-wrap' )
			.getByRole( 'link', { name: 'Set up' } )
			.click();
		await expect(
			page.getByRole( 'heading', {
				name: 'Two-factor authentication is off',
			} )
		).toBeVisible();
		await page.getByRole( 'button', { name: 'Set up' } ).click();
		// Somebody with a stolen session does not know this.
		const question = page.getByRole( 'dialog', { name: 'Confirm' } );
		const submit = question.getByRole( 'button', { name: 'Continue' } );
		await question.getByLabel( 'Password' ).fill( 'wrong' );
		await submit.click();
		await expect( question.getByText( 'is not correct' ) ).toBeVisible();
		if ( getMailCode ) {
			await question
				.getByRole( 'button', { name: 'Send a code by email' } )
				.click();
			await question.getByLabel( 'Code' ).fill( await getMailCode() );
		} else {
			await question.getByLabel( 'Password' ).fill( password );
		}
		await submit.click();
		await expect(
			page.getByRole( 'img', { name: 'QR code' } )
		).toBeVisible();
		await expect(
			page.getByRole( 'heading', { name: '1. Scan the QR code' } )
		).toBeFocused();
		const secret = (
			await page.locator( '.two-factor__key-value code' ).innerText()
		).replace( /\s/g, '' );

		const field = page.getByLabel( 'Authentication code' );
		await field.fill( '000 000' );
		await page.getByRole( 'button', { name: 'Turn on' } ).click();
		await expect(
			page.getByText( 'This code is not correct.' )
		).toBeVisible();
		// The code from before, so that the current one is free for the login. It does not work anymore when the next 30
		// seconds start before it is there.
		const left = 30000 - ( Date.now() % 30000 );
		if ( left < 5000 ) {
			await page.waitForTimeout( left );
		}
		await field.fill( getCode( secret, -1 ) );
		await page.getByRole( 'button', { name: 'Turn on' } ).click();
		await expect(
			page.getByRole( 'heading', {
				name: 'Two-factor authentication is on',
			} )
		).toBeVisible();
		const codes = await page
			.locator( '.two-factor__codes code' )
			.allInnerTexts();
		expect( codes ).toHaveLength( 10 );
		return { secret, codes };
	}

	/** Adds addresses that change the session, as if some time had passed. */
	const addSessionPlugin = ( muPlugin ) =>
		muPlugin.write(
			'two-factor-session.php',
			`<?php
			add_filter( 'pre_option_connected_apps_enabled', static fn() => 1 );
			add_action( 'admin_init', static function () {
				if ( isset( $_GET['e2e_forget_second_factor'] ) ) {
					$sessions = WP_Session_Tokens::get_instance( get_current_user_id() );
					$session  = $sessions->get( wp_get_session_token() );
					unset( $session['two_factor'], $session['login_steps'] );
					$sessions->update( wp_get_session_token(), $session );
				}
				if ( isset( $_GET['e2e_use_codes'] ) ) {
					$codes           = get_user_meta( get_current_user_id(), WP_Two_Factor::RECOVERY_KEY, true );
					$codes['hashes'] = array_slice( $codes['hashes'], 0, 2 );
					update_user_meta( get_current_user_id(), WP_Two_Factor::RECOVERY_KEY, $codes );
				}
				// As after new salts, without recovery codes.
				if ( isset( $_GET['e2e_break_app'] ) ) {
					update_user_meta( get_current_user_id(), WP_Two_Factor::APP_KEY, array( 'secret' => 'x' ) );
					delete_user_meta( get_current_user_id(), WP_Two_Factor::RECOVERY_KEY );
				}
			} );
			add_filter( 'pre_wp_mail', static function ( $sent, $mail ) {
				update_option( 'e2e_2fa_mail_' . md5( $mail['to'] ), $mail['message'] );
				return true;
			}, 10, 2 );
			add_action( 'init', static function () {
				if ( isset( $_GET['e2e_2fa_mail'] ) ) {
					wp_send_json( get_option( 'e2e_2fa_mail_' . md5( $_GET['e2e_2fa_mail'] ) ) );
				}
			} );`
		);

	test( 'someone sets it up, and logs in with it', async ( {
		loggedOutPage: page,
		userFactory,
	} ) => {
		const { username, password } = await userFactory.create( {
			roles: [ 'editor' ],
		} );
		await signIn( page, username, password );
		await expect( page ).toHaveURL( /wp-admin/ );
		const { secret, codes } = await turnOn( page, password );

		// The codes can be saved as a file.
		const download = page.waitForEvent( 'download' );
		await page.getByRole( 'button', { name: 'Download' } ).click();
		const file = readFileSync( await ( await download ).path(), 'utf8' );
		codes.forEach( ( code ) => expect( file ).toContain( code ) );
		await page.getByRole( 'button', { name: 'I have saved them' } ).click();
		await expect( page.locator( '.two-factor__codes' ) ).toHaveCount( 0 );

		// This session stays, and the next login needs a code.
		await page.reload();
		await expect( page.getByText( '10 of 10 left' ) ).toBeVisible();
		await page.context().clearCookies();
		await signIn( page, username, password );
		await expect( page ).toHaveTitle( /Enter your code/ );
		await page
			.getByLabel( 'Authentication code' )
			.fill( getCode( secret ) );
		await page.getByRole( 'button', { name: 'Verify' } ).click();
		await expect( page ).toHaveURL( /wp-admin/ );

		// A recovery code works once.
		for ( const isUsed of [ false, true ] ) {
			await page.context().clearCookies();
			await signIn( page, username, password );
			await page
				.getByRole( 'link', { name: 'Use a recovery code' } )
				.click();
			await expect( page ).toHaveTitle( /Enter a recovery code/ );
			await page.getByLabel( 'Recovery code' ).fill( codes[ 0 ] );
			await page.getByRole( 'button', { name: 'Verify' } ).click();
			if ( isUsed ) {
				await expect( page.locator( '#login_error' ) ).toBeVisible();
				await expect( page ).toHaveTitle( /Enter a recovery code/ );
			} else {
				await expect( page ).toHaveURL( /wp-admin/ );
			}
		}
	} );

	test( 'new codes, turning it off, and a session that is not confirmed', async ( {
		loggedOutPage: page,
		userFactory,
		muPlugin,
	} ) => {
		await addSessionPlugin( muPlugin );
		const { username, password } = await userFactory.create( {
			roles: [ 'subscriber' ],
		} );
		await signIn( page, username, password );
		await expect( page ).toHaveURL( /wp-admin/ );
		const { codes } = await turnOn( page, password );
		await page.getByRole( 'button', { name: 'I have saved them' } ).click();

		// With two codes left, the bell says so, and stops right after there are new ones.
		await page.goto( '/wp-admin/?e2e_use_codes=1' );
		await page.goto( '/wp-admin/profile.php?page=two-factor' );
		const bell = page.locator( '#wp-admin-bar-notifications' );
		await expect( bell ).toContainText( '1' );
		await expect(
			page.getByText( 'You have only 2 recovery codes left' ).first()
		).toBeVisible();

		await page.getByRole( 'button', { name: 'Create new codes' } ).click();
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Create new codes' } )
			.click();
		const list = page.locator( '.two-factor__codes code' );
		await expect( list ).toHaveCount( 10 );
		const newCodes = await list.allInnerTexts();
		expect( newCodes ).not.toContain( codes[ 0 ] );
		await expect( bell ).not.toContainText( '1' );
		await page.getByRole( 'button', { name: 'I have saved them' } ).click();

		// Ten minutes after the last code, it asks for one first.
		await page.goto( '/wp-admin/?e2e_forget_second_factor=1' );
		await page.goto( '/wp-admin/profile.php?page=two-factor' );
		await page
			.getByRole( 'button', { name: 'Turn off two-factor' } )
			.click();
		const dialog = page.getByRole( 'dialog', { name: 'Confirm' } );
		await dialog.getByLabel( 'Authentication code' ).fill( 'wrong-code' );
		await dialog.getByRole( 'button', { name: 'Continue' } ).click();
		await expect( dialog.getByText( 'not correct' ) ).toBeVisible();
		await dialog.getByLabel( 'Authentication code' ).fill( newCodes[ 0 ] );
		await dialog.getByRole( 'button', { name: 'Continue' } ).click();
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Turn off' } )
			.click();
		await expect(
			page.getByRole( 'heading', {
				name: 'Two-factor authentication is off',
			} )
		).toBeVisible();
	} );

	test( 'another program only gets access after a code', async ( {
		loggedOutPage: page,
		userFactory,
		muPlugin,
	} ) => {
		await addSessionPlugin( muPlugin );
		const { username, password } = await userFactory.create( {
			roles: [ 'editor' ],
		} );
		await signIn( page, username, password );
		await expect( page ).toHaveURL( /wp-admin/ );
		const { codes } = await turnOn( page, password );
		await page.goto( '/wp-admin/?e2e_forget_second_factor=1' );

		// In the profile.
		await page.goto( '/wp-admin/profile.php' );
		const section = page.locator( '#application-passwords-section' );
		await section.getByRole( 'textbox' ).fill( 'My app' );
		await section.getByRole( 'textbox' ).press( 'Enter' );
		const code = section.getByLabel( 'Authentication code' );
		await expect( code ).toBeFocused();
		await code.fill( 'wrong-code' );
		await code.press( 'Enter' );
		await expect( section.getByText( 'not correct' ) ).toBeVisible();
		await code.fill( codes[ 0 ] );
		await code.press( 'Enter' );
		await expect(
			section.getByText( 'Your new password for My app is' )
		).toBeVisible();
		await expect( code ).toHaveCount( 0 );

		// On the page that an app opens.
		const address =
			'/wp-admin/authorize-application.php?app_name=Phone%20%26%20co';
		await page.goto( '/wp-admin/?e2e_forget_second_factor=1' );
		await page.goto( address );
		await expect( page ).toHaveTitle( /Confirm that it is you/ );
		await page.getByRole( 'link', { name: 'Use a recovery code' } ).click();
		await page.getByLabel( 'Recovery code' ).fill( codes[ 0 ] );
		await page.getByRole( 'button', { name: 'Continue' } ).click();
		await expect( page.locator( '#login_error' ) ).toBeVisible();
		await page.getByLabel( 'Recovery code' ).fill( codes[ 1 ] );
		await page.getByRole( 'button', { name: 'Continue' } ).click();
		await expect( page ).toHaveURL( /authorize-application\.php/ );
		await expect(
			page.getByLabel( 'New application password name' )
		).toHaveValue( 'Phone & co' );

		// And on the one that connects an app.
		await page.goto( '/wp-admin/?e2e_forget_second_factor=1' );
		await page.goto( '/wp-login.php?action=authorize_app&client_id=x' );
		await expect( page ).toHaveTitle( /Confirm that it is you/ );
	} );

	test( 'someone whose app is broken can set it up again', async ( {
		loggedOutPage: page,
		userFactory,
		muPlugin,
	} ) => {
		await addSessionPlugin( muPlugin );
		const { user, username, password } = await userFactory.create( {
			roles: [ 'editor' ],
		} );
		await signIn( page, username, password );
		await expect( page ).toHaveURL( /wp-admin/ );
		const getMailCode = async () => {
			let code;
			await expect( async () => {
				const mail = await (
					await page.request.get(
						`/?e2e_2fa_mail=${ encodeURIComponent( user.email ) }`
					)
				).text();
				code = mail.match( /(?<!\d)\d{6}(?!\d)/ )?.[ 0 ];
				expect( code ).toBeTruthy();
			} ).toPass( { timeout: 5000 } );
			return code;
		};
		await turnOn( page, password, getMailCode );
		await page.goto( '/wp-admin/?e2e_forget_second_factor=1' );
		await page.goto( '/wp-admin/?e2e_break_app=1' );
		await page.goto( '/wp-admin/profile.php?page=two-factor' );
		await page.getByRole( 'button', { name: 'Replace' } ).click();
		const dialog = page.getByRole( 'dialog', { name: 'Confirm' } );
		await expect( dialog.getByText( 'code by email' ) ).toBeVisible();
		await dialog.getByRole( 'link', { name: 'Log out' } ).click();

		await expect( page.locator( '#user_login' ) ).toBeVisible();
		await page.locator( '#user_login' ).fill( username );
		await page.locator( '#user_pass' ).fill( password );
		await page.locator( '#wp-submit' ).click();
		await expect(
			page.getByText( 'Enter the code that was sent' )
		).toBeVisible();
		await page.getByLabel( 'Code' ).fill( await getMailCode() );
		await page.locator( '#wp-submit' ).click();
		await expect( page ).toHaveURL( /page=two-factor/ );
		await page.getByRole( 'button', { name: 'Replace' } ).click();
		await expect(
			page.getByRole( 'img', { name: 'QR code' } )
		).toBeVisible();
	} );

	test( 'an administrator turns it off for someone else', async ( {
		page,
		loggedOutPage,
		userFactory,
	} ) => {
		const { user, username, password } = await userFactory.create( {
			roles: [ 'editor' ],
			name: 'Mara',
		} );
		await signIn( loggedOutPage, username, password );
		await expect( loggedOutPage ).toHaveURL( /wp-admin/ );
		await turnOn( loggedOutPage, password );

		// Other tests can have confirmed the session that all of them share.
		await page.context().clearCookies();
		await signIn( page, 'admin', 'password' );
		await expect( page ).toHaveURL( /wp-admin/ );
		await page.goto( `/wp-admin/user-edit.php?user_id=${ user.id }` );
		await page
			.locator( '.user-two-factor-wrap' )
			.getByRole( 'link', { name: 'View' } )
			.click();
		await expect(
			page.getByRole( 'heading', {
				name: 'Two-factor authentication is on',
			} )
		).toBeVisible();
		await expect(
			page.getByRole( 'heading', { name: 'Recovery codes' } )
		).toHaveCount( 0 );
		await page.getByRole( 'button', { name: 'Reset' } ).click();
		const question = page.getByRole( 'dialog', { name: 'Confirm' } );
		await question.getByLabel( 'Password' ).fill( 'password' );
		await question.getByRole( 'button', { name: 'Continue' } ).click();
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Reset' } )
			.click();
		await expect(
			page.getByRole( 'heading', {
				name: 'Two-factor authentication is off',
			} )
		).toBeVisible();

		// An editor can not see others.
		await loggedOutPage.goto(
			'/wp-admin/profile.php?page=two-factor&user_id=1'
		);
		await expect(
			loggedOutPage.getByText( 'not allowed to edit this user' )
		).toBeVisible();
	} );
} );
