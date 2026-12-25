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
	async function turnOn( page ) {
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
		await expect(
			page.getByRole( 'img', { name: 'QR code' } )
		).toBeVisible();
		const secret = (
			await page.locator( '.two-factor__key-value code' ).innerText()
		).replace( /\s/g, '' );

		const field = page.getByLabel( 'Authentication code' );
		await field.fill( '000 000' );
		await page.getByRole( 'button', { name: 'Turn on' } ).click();
		await expect(
			page.getByText( 'This code is not correct.' )
		).toBeVisible();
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

	test( 'someone sets it up, and logs in with it', async ( {
		loggedOutPage: page,
		userFactory,
	} ) => {
		const { username, password } = await userFactory.create( {
			roles: [ 'editor' ],
		} );
		await signIn( page, username, password );
		await expect( page ).toHaveURL( /wp-admin/ );
		const { secret, codes } = await turnOn( page );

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
		await page.getByLabel( 'Authentication code' ).fill( getCode( secret ) );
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
		await muPlugin.write(
			'two-factor-session.php',
			`<?php
			add_action( 'admin_init', static function () {
				if ( isset( $_GET['e2e_forget_second_factor'] ) ) {
					$sessions = WP_Session_Tokens::get_instance( get_current_user_id() );
					$session  = $sessions->get( wp_get_session_token() );
					unset( $session['two_factor'], $session['login_steps'] );
					$sessions->update( wp_get_session_token(), $session );
				}
			} );`
		);
		const { username, password } = await userFactory.create( {
			roles: [ 'subscriber' ],
		} );
		await signIn( page, username, password );
		await expect( page ).toHaveURL( /wp-admin/ );
		const { codes } = await turnOn( page );
		await page.getByRole( 'button', { name: 'I have saved them' } ).click();

		await page.getByRole( 'button', { name: 'Create new codes' } ).click();
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Create new codes' } )
			.click();
		const list = page.locator( '.two-factor__codes code' );
		await expect( list ).toHaveCount( 10 );
		const newCodes = await list.allInnerTexts();
		expect( newCodes ).not.toContain( codes[ 0 ] );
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
		await dialog
			.getByLabel( 'Authentication code' )
			.fill( newCodes[ 0 ] );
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
		await turnOn( loggedOutPage );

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
			page.getByRole( 'button', { name: 'Replace' } )
		).toHaveCount( 0 );
		await page
			.getByRole( 'button', { name: 'Turn off two-factor' } )
			.click();
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Turn off' } )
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
