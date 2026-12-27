/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { signIn } from '../fixtures/user';

const plugin = `<?php
add_filter( 'pre_wp_mail', static function ( $sent, $mail ) {
	update_option( 'e2e_account_mail_' . md5( $mail['to'] ), $mail['message'] );
	return true;
}, 10, 2 );
add_action( 'init', static function () {
	if ( isset( $_GET['e2e_account_mail'] ) ) {
		wp_send_json( get_option( 'e2e_account_mail_' . md5( $_GET['e2e_account_mail'] ), '' ) );
	}
} );
// A field that only the form of the page knows.
add_action( 'show_user_profile', static function () {
	// Tests that run at the same time each have this plugin.
	if ( did_action( 'e2e_team' ) ) {
		return;
	}
	do_action( 'e2e_team' );
	echo '<table class="form-table"><tr><th><label for="e2e_team">Team</label></th><td><input type="text" id="e2e_team" name="e2e_team" value="" /></td></tr></table>';
} );`;

for ( const { name, headers } of [
	{ name: 'admin app', headers: {} },
	{ name: 'classic screen', headers: undefined },
] ) {
	test.describe( `A new password or email address in the ${ name }`, () => {
		if ( headers ) {
			test.use( { extraHTTPHeaders: headers } );
		}

		test( 'needs to know who it is', async ( {
			loggedOutPage: page,
			userFactory,
			muPlugin,
		} ) => {
			await muPlugin.write( 'account-mails.php', plugin );
			const { user, username, password } = await userFactory.create( {
				roles: [ 'editor' ],
			} );
			const getMail = async ( address ) =>
				await (
					await page.request.get(
						`/?e2e_account_mail=${ encodeURIComponent( address ) }`
					)
				).json();
			await signIn( page, username, password );
			await expect( page ).toHaveURL( /\/wp-admin\// );

			await page.goto( '/wp-admin/profile.php' );
			const confirmation = page.locator( '#account_confirmation_email' );
			const save = page.locator( '#submit' );
			await expect( confirmation ).toBeHidden();
			await page.locator( '#first_name' ).fill( 'Mara' );
			await page.locator( '#e2e_team' ).fill( 'Design' );
			await expect( confirmation ).toBeHidden();

			const address = `new-${ user.email }`;
			await page.locator( '#email' ).fill( address );
			// The question is right below the address.
			await expect( confirmation ).toBeVisible();
			await expect( confirmation ).toBeInViewport();
			const distance =
				( await confirmation.boundingBox() ).y -
				( await page.locator( '#email' ).boundingBox() ).y;
			expect( distance ).toBeGreaterThan( 0 );
			expect( distance ).toBeLessThan( 250 );

			// Someone who misses it, or makes a typo, loses nothing.
			const expectNothingLost = async () => {
				await expect( confirmation ).toBeFocused();
				await expect( confirmation ).toBeInViewport();
				await expect( page.locator( '#email' ) ).toHaveValue( address );
				await expect( page.locator( '#first_name' ) ).toHaveValue(
					'Mara'
				);
				await expect( page.locator( '#e2e_team' ) ).toHaveValue(
					'Design'
				);
				expect( await getMail( address ) ).toBe( '' );
			};
			await save.click();
			await expect(
				page.getByText( 'Please enter your password.' )
			).toBeVisible();
			await expectNothingLost();
			await confirmation.fill( 'wrong' );
			await save.click();
			await expect(
				page.getByText( 'This password is not correct.' )
			).toBeVisible();
			await expectNothingLost();

			await confirmation.fill( password );
			await save.click();
			await expect(
				page.getByText( `pending change of your email to` ).first()
			).toBeVisible();
			expect( await getMail( address ) ).toContain( 'newuseremail' );

			// It counts for the next change too.
			await page.reload();
			await page.locator( '#email' ).fill( `other-${ user.email }` );
			await expect( confirmation ).toBeHidden();
			await expect( page.locator( '#first_name' ) ).toHaveValue( 'Mara' );
		} );

		test( 'asks again when the last answer is too old', async ( {
			loggedOutPage: page,
			userFactory,
			muPlugin,
		} ) => {
			await muPlugin.write(
				'account-mails.php',
				`${ plugin }
add_action( 'init', static function () {
	if ( isset( $_GET['e2e_old_answer'] ) ) {
		$sessions = WP_Session_Tokens::get_instance( get_current_user_id() );
		$session  = $sessions->get( wp_get_session_token() );
		$session['identity_confirmed'] = time() - DAY_IN_SECONDS;
		$sessions->update( wp_get_session_token(), $session );
		exit;
	}
} );`
			);
			const { user, username, password } = await userFactory.create( {
				roles: [ 'editor' ],
			} );
			await signIn( page, username, password );
			await expect( page ).toHaveURL( /\/wp-admin\// );
			await page.goto( '/wp-admin/profile.php' );
			const confirmation = page.locator( '#account_confirmation_email' );
			const save = page.locator( '#submit' );
			const pending = page
				.getByText( `pending change of your email to` )
				.first();
			await page.locator( '#email' ).fill( `new-${ user.email }` );
			await confirmation.fill( password );
			await save.click();
			await expect( pending ).toContainText( `new-${ user.email }` );

			await page.reload();
			await page.setViewportSize( { width: 390, height: 844 } );
			const address = `newer-${ user.email }`;
			await page.locator( '#email' ).fill( address );
			await expect( confirmation ).toBeHidden();
			await page.request.get( '/?e2e_old_answer=1' );
			await save.click();
			await expect( confirmation ).toBeFocused();
			// Nothing covers it, also not the bar with the button.
			await expect
				.poll( () =>
					confirmation.evaluate( ( element ) => {
						const { x, y, width, height } =
							element.getBoundingClientRect();
						return (
							document.elementFromPoint(
								x + width / 2,
								y + height / 2
							) === element
						);
					} )
				)
				.toBe( true );
			await expect( page.locator( '#email' ) ).toHaveValue( address );
			await confirmation.fill( password );
			await save.click();
			await expect( pending ).toContainText( address );
		} );

		test( 'works with a code by email', async ( {
			loggedOutPage: page,
			userFactory,
			muPlugin,
		} ) => {
			await muPlugin.write( 'account-mails.php', plugin );
			const { user, username, password } = await userFactory.create( {
				roles: [ 'editor' ],
			} );
			await signIn( page, username, password );
			await expect( page ).toHaveURL( /\/wp-admin\// );
			await page.goto( '/wp-admin/profile.php' );
			await page.locator( '#first_name' ).fill( 'Mara' );
			await page
				.getByRole( 'button', { name: /Set new password/i } )
				.click();
			// It has a tab of its own, so that nothing here gets lost.
			const opened = page.waitForEvent( 'popup' );
			await page
				.getByRole( 'link', { name: 'Confirm in another way' } )
				.click();
			const tab = await opened;
			await expect( tab ).toHaveTitle( /Confirm that it is you/ );
			await tab
				.getByRole( 'link', { name: 'Send a code by email' } )
				.click();
			await expect( tab.getByLabel( 'Code' ) ).toBeVisible();
			const mail = await (
				await page.request.get(
					`/?e2e_account_mail=${ encodeURIComponent( user.email ) }`
				)
			).json();
			await tab
				.getByLabel( 'Code' )
				.fill( mail.match( /(?<!\d)\d{6}(?!\d)/ )[ 0 ] );
			await tab.keyboard.press( 'Enter' );
			await expect( tab ).toHaveURL( /profile\.php/ );
			// The pages of a test always have the focus.
			await page.evaluate( () =>
				window.dispatchEvent( new Event( 'focus' ) )
			);
			await expect(
				page.locator( '#account_confirmation' )
			).toBeHidden();
			await expect.poll( () => tab.isClosed() ).toBe( true );
			await expect( page.locator( '#first_name' ) ).toHaveValue( 'Mara' );
			await page.locator( '#submit' ).click();
			await expect( page.locator( '#pass1' ) ).toBeHidden();
			await page.reload();
			await expect( page.locator( '#first_name' ) ).toHaveValue( 'Mara' );
		} );
	} );
}
