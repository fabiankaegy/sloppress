/**
 * External dependencies
 */
import { join } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { readPlugins } from '../utils/documented-plugins';

const GUIDE = join(
	__dirname,
	'../../../gutenberg/docs/how-to-guides/adding-a-way-to-log-in.md'
);
const ACME = 'https://login.acme.example';

/** The code from the guide, only for the browser with the cookie, because other tests run on the same site. */
const [ { blocks } ] = readPlugins( GUIDE );
const plugin = blocks[ 0 ].code.replace(
	' */\n',
	" */\nif ( ! isset( $_COOKIE['e2e_acme'] ) ) { return; }\n"
);

/** The server of the provider. It only answers the plugin when the plugin does everything right. */
const provider = `<?php
if ( isset( $_COOKIE['e2e_acme'] ) ) {
	define( 'ACME_ID', 'the-site' );
	define( 'ACME_SECRET', 'the-secret' );
	add_filter( 'pre_http_request', static function ( $answer, $args, $url ) {
		$get  = static fn( $data, $status = 200 ) => array( 'headers' => array(), 'cookies' => array(), 'response' => array( 'code' => $status, 'message' => '' ), 'body' => wp_json_encode( $data ) );
		$back = site_url( 'wp-login.php?action=acme' );
		if ( '${ ACME }/token' === $url ) {
			$right = array( 'grant_type' => 'authorization_code', 'code' => 'the-code', 'redirect_uri' => $back, 'client_id' => 'the-site', 'client_secret' => 'the-secret' );
			return $right === $args['body'] ? $get( array( 'access_token' => 'the-token' ) ) : $get( array( 'error' => 'invalid_grant' ), 400 );
		}
		if ( '${ ACME }/userinfo' === $url ) {
			$is_right = 'Bearer the-token' === ( $args['headers']['Authorization'] ?? '' );
			return $is_right ? $get( json_decode( wp_unslash( $_COOKIE['e2e_acme'] ), true ) ) : $get( array( 'error' => 'invalid_token' ), 401 );
		}
		return $answer;
	}, 10, 3 );

	// The website of the provider, where somebody says yes. Playwright can not answer the address of a redirect.
	add_filter( 'wp_redirect', static fn( $url ) => str_replace( '${ ACME }/authorize?', home_url( '/?e2e_acme_website=1&' ), $url ) );
	add_action( 'init', static function () {
		if ( isset( $_GET['e2e_acme_website'] ) && 'the-site' === $_GET['client_id'] ) {
			$answer = array( 'code' => $_COOKIE['e2e_acme_code'], 'state' => rawurlencode( wp_unslash( $_GET['state'] ) ) );
			exit( '<!DOCTYPE html><title>Acme</title><a href="' . esc_url( add_query_arg( $answer, wp_unslash( $_GET['redirect_uri'] ) ) ) . '">Yes, that is me</a>' );
		}
	} );
}`;

test.describe( 'The guide for a way to log in', () => {
	let user;

	test.beforeEach( async ( { muPlugin, userFactory } ) => {
		await muPlugin.write( 'acme-provider.php', provider );
		await muPlugin.write( 'acme-login.php', plugin );
		( { user } = await userFactory.create( { roles: [ 'editor' ] } ) );
	} );

	/** Opens the login in a browser that knows the provider, which says who the person is. */
	async function openLogin( page, baseURL, person, code = 'the-code' ) {
		await page.context().addCookies( [
			{
				name: 'e2e_acme',
				value: encodeURIComponent( JSON.stringify( person ) ),
				url: baseURL,
			},
			{ name: 'e2e_acme_code', value: code, url: baseURL },
		] );
		await page.goto( '/wp-admin/edit.php' );
		await page.getByRole( 'link', { name: 'Continue with Acme' } ).click();
	}

	test( 'the plugin is as short as the guide says', () => {
		const lines = blocks[ 0 ].code
			.replace( /^.*?\*\/\n/s, '' )
			.split( '\n' )
			.filter( ( line ) => line.trim() );
		expect( lines.length ).toBeLessThanOrEqual( 30 );
	} );

	test( 'someone logs in, and gets to the page that they wanted', async ( {
		loggedOutPage: page,
		baseURL,
	} ) => {
		await openLogin( page, baseURL, {
			email: user.email,
			email_verified: true,
		} );
		await page.getByRole( 'link', { name: 'Yes, that is me' } ).click();
		await expect( page ).toHaveURL( /wp-admin\/edit\.php/ );
	} );

	for ( const [ title, getPerson, code ] of [
		[
			'an email address that nobody has checked',
			() => ( { email: user.email, email_verified: false } ),
		],
		[
			'an address without an account',
			() => ( { email: 'nobody@example.org', email_verified: true } ),
		],
		[
			'a wrong code',
			() => ( { email: user.email, email_verified: true } ),
			'another-code',
		],
	] ) {
		test( `nobody gets in with ${ title }`, async ( {
			loggedOutPage: page,
			baseURL,
		} ) => {
			await openLogin( page, baseURL, getPerson(), code );
			await page.getByRole( 'link', { name: 'Yes, that is me' } ).click();
			await expect( page.locator( '#login_error' ) ).toContainText(
				'Acme does not know an account for you here.'
			);
			await page.goto( '/wp-admin/' );
			await expect( page ).toHaveURL( /wp-login\.php/ );
		} );
	}

	test( 'nobody gets in with a login of another browser', async ( {
		loggedOutPage: page,
		baseURL,
	} ) => {
		await openLogin( page, baseURL, {
			email: user.email,
			email_verified: true,
		} );
		await page.goto(
			'/wp-login.php?action=acme&code=the-code&state=of-somebody-else'
		);
		await expect( page.locator( '#login_error' ) ).toContainText(
			'was not started in this browser'
		);
	} );
} );
