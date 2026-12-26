/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

// These pages only exist in a network. Run it on one, because the site of the tests is none.
test.describe( 'A new account in a network', () => {
	test.beforeEach( async ( { muPlugin, loggedOutPage: page } ) => {
		await muPlugin.write(
			'signup.php',
			`<?php
			add_filter( 'pre_site_option_registration', static fn() => 'user' );
			add_filter( 'pre_wp_mail', '__return_true' );
			// The theme of the tests is a classic one, which keeps its page.
			add_filter( 'use_signup_design', static fn( $use ) => isset( $_COOKIE['e2e_signup_design'] ) || $use );
			add_action( 'after_signup_user', static fn( $user, $email, $key ) => print( '<i id="e2e-key">' . $key . '</i>' ), 10, 3 );`
		);
		await page.goto( '/wp-signup.php' );
		test.skip(
			! page.url().includes( 'wp-signup.php' ),
			'The site is not a network.'
		);
	} );

	test( 'has the design of the login, from the form to the activation', async ( {
		loggedOutPage: page,
		baseURL,
	} ) => {
		await page
			.context()
			.addCookies( [
				{ name: 'e2e_signup_design', value: '1', url: baseURL },
			] );
		await page.goto( '/wp-signup.php' );
		await expect( page.locator( '#signup-design-css' ) ).toHaveCount( 1 );
		await expect( page ).toHaveTitle( /./ );

		await page.getByLabel( 'Username' ).fill( 'A b' );
		await page.getByLabel( 'Email Address' ).fill( 'nobody@example.com' );
		await page.getByRole( 'button', { name: 'Next' } ).click();
		await expect(
			page.locator( '#wp-signup-username-error' )
		).toBeVisible();

		const name = `e2e${ randomUUID().replace( /[^a-z0-9]/g, '' ) }`;
		await page.getByLabel( 'Username' ).fill( name );
		await page.getByLabel( 'Email Address' ).fill( `${ name }@example.com` );
		await page.getByRole( 'button', { name: 'Next' } ).click();
		await expect(
			page.getByRole( 'heading', { name: `${ name } is your new username` } )
		).toBeVisible();

		const key = await page.locator( '#e2e-key' ).textContent();
		await page.goto( '/wp-activate.php' );
		await page.getByLabel( 'Activation Key:' ).fill( key );
		await page.getByRole( 'button', { name: 'Activate' } ).click();
		await expect(
			page.getByRole( 'heading', { name: 'Your account is now active!' } )
		).toBeVisible();
		await expect( page.locator( '#signup-welcome' ) ).toContainText( name );
	} );
} );
