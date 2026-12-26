/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { signIn } from '../fixtures/user';

const plugin = `<?php
add_filter( 'pre_wp_mail', static function ( $sent, $mail ) {
	$mails = get_option( 'e2e_account_mails', array() );
	$mails[ $mail['to'] ] = $mail['message'];
	update_option( 'e2e_account_mails', $mails );
	return true;
}, 10, 2 );
add_action( 'init', static function () {
	if ( isset( $_GET['e2e_account_mail'] ) ) {
		wp_send_json( get_option( 'e2e_account_mails', array() )[ $_GET['e2e_account_mail'] ] ?? '' );
	}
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
			await expect( page ).toHaveURL( /wp-admin/ );

			await page.goto( '/wp-admin/profile.php' );
			const confirmation = page.getByLabel( 'Your current password' );
			const save = page.locator( '#submit' );
			await expect( confirmation ).toBeHidden();
			await page.locator( '#first_name' ).fill( 'Mara' );
			await expect( confirmation ).toBeHidden();

			const address = `new-${ user.email }`;
			await page.locator( '#email' ).fill( address );
			await expect( confirmation ).toBeVisible();
			await confirmation.fill( 'wrong' );
			await save.click();
			await expect(
				page.getByText( 'This password is not correct.' ).first()
			).toBeVisible();
			expect( await getMail( address ) ).toBe( '' );

			await page.locator( '#email' ).fill( address );
			await confirmation.fill( password );
			await save.click();
			await expect(
				page.getByText( `pending change of your email to` ).first()
			).toBeVisible();
			expect( await getMail( address ) ).toContain( 'newuseremail' );

			// It counts for the next change too.
			await page.reload();
			await page.locator( '#email' ).fill( `other-${ user.email }` );
			await expect( confirmation ).toHaveCount( 0 );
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
			await expect( page ).toHaveURL( /wp-admin/ );
			await page.goto( '/wp-admin/profile.php' );
			await page
				.getByRole( 'button', { name: /Set new password/i } )
				.click();
			await page
				.getByRole( 'link', { name: 'Confirm in another way' } )
				.click();
			await expect( page ).toHaveTitle( /Confirm that it is you/ );
			await page
				.getByRole( 'link', { name: 'Send a code by email' } )
				.click();
			await expect( page.getByLabel( 'Code' ) ).toBeVisible();
			const mail = await (
				await page.request.get(
					`/?e2e_account_mail=${ encodeURIComponent( user.email ) }`
				)
			).json();
			await page
				.getByLabel( 'Code' )
				.fill( mail.match( /(?<!\d)\d{6}(?!\d)/ )[ 0 ] );
			await page.getByRole( 'button', { name: 'Continue' } ).click();
			await expect( page ).toHaveURL( /profile\.php/ );
			await expect( page.locator( '#account_confirmation' ) ).toHaveCount(
				0
			);
		} );
	} );
}
