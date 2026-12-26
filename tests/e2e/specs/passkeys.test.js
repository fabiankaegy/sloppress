/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { signIn } from '../fixtures/user';

// The settings are a screen of the admin app.
test.use( { extraHTTPHeaders: {} } );

test.describe( 'Passkeys', () => {
	test.skip(
		( { browserName } ) => browserName !== 'chromium',
		'Only Chromium has a device for tests.'
	);

	/** Gives the browser a device. It answers when `setIsThere( true )` says that somebody is there. */
	async function addDevice( page ) {
		const client = await page.context().newCDPSession( page );
		await client.send( 'WebAuthn.enable' );
		const { authenticatorId } = await client.send(
			'WebAuthn.addVirtualAuthenticator',
			{
				options: {
					protocol: 'ctap2',
					transport: 'internal',
					hasResidentKey: true,
					hasUserVerification: true,
					isUserVerified: true,
					automaticPresenceSimulation: false,
				},
			}
		);
		const set = ( name, values ) =>
			client.send( `WebAuthn.${ name }`, { authenticatorId, ...values } );
		return {
			setIsThere: ( enabled ) =>
				set( 'setAutomaticPresenceSimulation', { enabled } ),
			setIsRight: ( isUserVerified ) =>
				set( 'setUserVerified', { isUserVerified } ),
			getPasskeys: async () =>
				( await set( 'getCredentials' ) ).credentials,
		};
	}

	/** Adds the first passkey, and says yes or no to the second step. Returns the recovery codes. */
	async function addPasskey( page, device, password, isSecondStep ) {
		await page.goto( '/wp-admin/profile.php' );
		await page
			.locator( '.user-two-factor-wrap' )
			.getByRole( 'link', { name: 'Set up' } )
			.click();
		await page.getByRole( 'button', { name: 'Add passkey' } ).click();
		const question = page.getByRole( 'dialog', { name: 'Confirm' } );
		await question.getByLabel( 'Password' ).fill( password );
		await question.getByRole( 'button', { name: 'Continue' } ).click();
		const dialog = page.getByRole( 'dialog', { name: 'Add a passkey' } );
		await expect(
			dialog.getByText( 'only works at localhost' )
		).toBeVisible();
		await dialog.getByLabel( 'Name' ).fill( 'My laptop' );
		await device.setIsThere( true );
		await dialog.getByRole( 'button', { name: 'Create passkey' } ).click();
		const offer = page.getByRole( 'dialog', {
			name: 'Your passkey works',
		} );
		await expect(
			offer.getByText( 'Your password alone still works too' )
		).toBeVisible();
		await device.setIsThere( false );
		if ( ! isSecondStep ) {
			await offer.getByRole( 'button', { name: 'Not now' } ).click();
			await expect(
				page.getByRole( 'button', { name: 'Turn on two-factor' } )
			).toBeFocused();
			await expect(
				page.getByRole( 'heading', {
					name: 'Two-factor authentication is off',
				} )
			).toBeVisible();
			return [];
		}
		await offer
			.getByRole( 'button', { name: 'Turn on two-factor' } )
			.click();
		await expect(
			page.getByRole( 'heading', {
				name: 'Two-factor authentication is on',
			} )
		).toBeVisible();
		const codes = await page
			.locator( '.two-factor__codes code' )
			.allInnerTexts();
		expect( codes ).toHaveLength( 10 );
		await page.getByRole( 'button', { name: 'I have saved them' } ).click();
		return codes;
	}

	const logInWithPasskey = ( page ) =>
		page.getByRole( 'button', { name: 'Use a passkey' } );

	test( 'someone adds one, and logs in with it', async ( {
		loggedOutPage: page,
		userFactory,
	} ) => {
		const device = await addDevice( page );
		const { username, password } = await userFactory.create( {
			roles: [ 'editor' ],
		} );
		await signIn( page, username, password );
		await expect( page ).toHaveURL( /\/wp-admin\// );
		await addPasskey( page, device, password );
		const [ passkey ] = await device.getPasskeys();
		expect( passkey ).toMatchObject( {
			rpId: 'localhost',
			isResidentCredential: true,
			userName: username,
		} );

		// Its name is only for the person.
		await expect( page.getByText( 'Not used yet' ) ).toBeVisible();
		await page
			.getByRole( 'button', { name: 'Actions for My laptop' } )
			.click();
		await page.getByRole( 'menuitem', { name: 'Rename' } ).click();
		await page.getByLabel( 'Name', { exact: true } ).fill( 'Work' );
		await page.getByRole( 'button', { name: 'Save' } ).click();
		await expect(
			page.getByRole( 'heading', { name: 'Work' } )
		).toBeVisible();

		// A name can be one long word, also on a phone.
		await page.setViewportSize( { width: 390, height: 844 } );
		await page.getByRole( 'button', { name: 'Actions for Work' } ).click();
		await page.getByRole( 'menuitem', { name: 'Rename' } ).click();
		await page
			.getByLabel( 'Name', { exact: true } )
			.fill( 'W'.repeat( 60 ) );
		await page.getByRole( 'button', { name: 'Save' } ).click();
		await expect(
			page.getByRole( 'button', { name: /^Actions for WWW/ } )
		).toBeInViewport( { ratio: 1 } );
		await page.setViewportSize( { width: 1280, height: 720 } );

		// The password goes on as before, and the offer does not come back.
		await page.context().clearCookies();
		await signIn( page, username, password );
		await expect( page ).toHaveURL( /\/wp-admin\// );
		await page.goto( '/wp-admin/profile.php?page=two-factor' );
		await expect(
			page.getByRole( 'button', { name: 'Turn on two-factor' } )
		).toBeVisible();
		await expect( page.getByRole( 'dialog' ) ).toHaveCount( 0 );

		// Without a name or a password, and to the page that they wanted to see. The browser does not offer it in the
		// field for the name here, because the device would answer that before the click.
		await page.addInitScript( () => {
			window.PublicKeyCredential.isConditionalMediationAvailable =
				async () => false;
		} );
		await page.context().clearCookies();
		await page.goto( '/wp-admin/edit.php' );
		await expect( logInWithPasskey( page ) ).toBeVisible();
		await device.setIsRight( false );
		await device.setIsThere( true );
		await logInWithPasskey( page ).click();
		await expect( page.getByText( 'No passkey was used' ) ).toBeVisible();
		await device.setIsRight( true );
		await logInWithPasskey( page ).click();
		await expect( page ).toHaveURL( /wp-admin\/edit\.php/ );
	} );

	test( 'adding one works again after the connection was lost', async ( {
		loggedOutPage: page,
		userFactory,
	} ) => {
		const device = await addDevice( page );
		const { username, password } = await userFactory.create( {
			roles: [ 'editor' ],
		} );
		await signIn( page, username, password );
		await expect( page ).toHaveURL( /\/wp-admin\// );
		await page.goto( '/wp-admin/profile.php?page=two-factor' );
		await page.getByRole( 'button', { name: 'Add passkey' } ).click();
		await page.getByLabel( 'Password' ).fill( password );
		await page.getByRole( 'button', { name: 'Continue' } ).click();
		const dialog = page.getByRole( 'dialog', { name: 'Add a passkey' } );
		const create = dialog.getByRole( 'button', { name: 'Create passkey' } );
		await expect( create ).toBeEnabled();
		await device.setIsThere( true );

		// The question for the next try fails, too.
		await page.context().setOffline( true );
		await create.click();
		await expect(
			dialog.getByText( 'The server could not be reached.' )
		).toBeVisible();
		await page.context().setOffline( false );
		await create.click();
		await expect(
			page.getByRole( 'dialog', { name: 'Your passkey works' } )
		).toBeVisible();
	} );

	test( 'a new password in the profile says which ones still work', async ( {
		loggedOutPage: page,
		userFactory,
	} ) => {
		const device = await addDevice( page );
		const { username, password } = await userFactory.create( {
			roles: [ 'editor' ],
		} );
		await signIn( page, username, password );
		await expect( page ).toHaveURL( /\/wp-admin\// );
		await addPasskey( page, device, password );

		const message = page.getByText(
			'1 passkey can still log in: My laptop.'
		);
		await page.goto( '/wp-admin/profile.php' );
		await expect( message ).toHaveCount( 0 );
		// Its script turns the field for the password off first.
		await expect( page.locator( '#pass1' ) ).toBeDisabled();
		await page.waitForLoadState();
		await page.getByRole( 'button', { name: /Set new password/i } ).click();
		await page.locator( '#submit' ).click();
		// Where the person is, and not at the start of the page.
		await expect( message ).toBeInViewport();
		await page.getByRole( 'link', { name: 'Check it' } ).click();
		await expect(
			page.getByRole( 'heading', { name: 'My laptop' } )
		).toBeVisible();
	} );

	test( 'a password is not enough after turning on two-factor', async ( {
		loggedOutPage: page,
		userFactory,
	} ) => {
		const device = await addDevice( page );
		const { username, password } = await userFactory.create( {
			roles: [ 'editor' ],
		} );
		await signIn( page, username, password );
		await expect( page ).toHaveURL( /\/wp-admin\// );
		const codes = await addPasskey( page, device, password, true );

		await page.context().clearCookies();
		await signIn( page, username, password );
		await expect( page ).toHaveTitle( /Use your passkey/ );
		await device.setIsThere( true );
		await page.getByRole( 'button', { name: 'Use passkey' } ).click();
		await expect( page ).toHaveURL( /\/wp-admin\// );
		await device.setIsThere( false );

		await page.context().clearCookies();
		await signIn( page, username, password );
		await page.getByRole( 'link', { name: 'Use a recovery code' } ).click();
		await page.getByLabel( 'Recovery code' ).fill( codes[ 0 ] );
		await page.getByRole( 'button', { name: 'Verify' } ).click();
		await expect( page ).toHaveURL( /\/wp-admin\// );

		// The browser offers it in the field for the name.
		await page.context().clearCookies();
		await page.goto( '/wp-login.php' );
		await expect( page.locator( '#user_login' ) ).toHaveAttribute(
			'autocomplete',
			'username webauthn'
		);
		await device.setIsThere( true );
		await page.goto( '/wp-login.php' );
		await expect( page ).toHaveURL( /\/wp-admin\// );

		// Also in the dialog for a session that has ended.
		await page.context().clearCookies();
		await page.goto( '/wp-login.php?interim-login=1' );
		await expect( page.locator( '.interim-login-success' ) ).toBeVisible();
	} );

	test( 'it confirms a change, and the last one turns two-factor off', async ( {
		loggedOutPage: page,
		page: administrator,
		userFactory,
		muPlugin,
	} ) => {
		await muPlugin.write(
			'passkey-session.php',
			`<?php
			add_action( 'admin_init', static function () {
				if ( isset( $_GET['e2e_forget_passkey'] ) ) {
					$sessions = WP_Session_Tokens::get_instance( get_current_user_id() );
					$session  = $sessions->get( wp_get_session_token() );
					unset( $session['two_factor'], $session['login_steps'], $session['login_method'] );
					$sessions->update( wp_get_session_token(), $session );
				}
			} );`
		);
		const device = await addDevice( page );
		const { username, password } = await userFactory.create( {
			roles: [ 'editor' ],
		} );
		await signIn( page, username, password );
		await expect( page ).toHaveURL( /\/wp-admin\// );
		await addPasskey( page, device, password, true );
		await device.setIsThere( true );

		await page.goto( '/wp-admin/?e2e_forget_passkey=1' );
		await page.goto( '/wp-admin/authorize-application.php?app_name=App' );
		await expect( page ).toHaveTitle( /Confirm that it is you/ );
		await page.getByRole( 'button', { name: 'Continue' } ).click();
		await expect( page ).toHaveURL( /authorize-application/ );

		// Someone who changes the address of the site has to know it.
		await administrator.goto( '/wp-admin/options-general.php' );
		await expect(
			administrator.getByText( 'nothing else as a second step' )
		).toBeVisible();

		await page.goto( '/wp-admin/?e2e_forget_passkey=1' );
		await page.goto( '/wp-admin/profile.php?page=two-factor' );
		await page
			.getByRole( 'button', { name: 'Actions for My laptop' } )
			.click();
		await page.getByRole( 'menuitem', { name: 'Remove' } ).click();
		await page.getByRole( 'button', { name: 'Use a passkey' } ).click();
		const question = page.getByRole( 'dialog', { name: 'My laptop' } );
		await expect(
			question.getByText( 'It is the last one' )
		).toBeVisible();
		await question.getByRole( 'button', { name: 'Remove' } ).click();
		await expect(
			page.getByRole( 'heading', {
				name: 'Two-factor authentication is off',
			} )
		).toBeVisible();
	} );
} );
