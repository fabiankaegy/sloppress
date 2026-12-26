<?php
/**
 * Tests that WordPress reads an access token when it serves a request of the REST API.
 *
 * It is a class of its own, because the constant for that stays for all tests after it, and a test in another
 * process installs WordPress again.
 *
 * @package WordPress
 * @subpackage OAuth
 *
 * @group oauth
 * @group restapi
 *
 * @covers ::_wp_authenticate_access_token
 * @covers ::_wp_open_oauth_routes
 */
class Tests_OAuth_RestRequest extends WP_UnitTestCase {

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_token_works_in_a_rest_request() {
		update_option( 'connected_apps_enabled', 1 );
		define( 'REST_REQUEST', true );
		$user = self::factory()->user->create( array( 'role' => 'editor' ) );
		add_action( 'wp_protected_resources_init', static fn() => wp_register_protected_resource( '/', array( 'title' => 'REST API' ) ) );
		add_filter( 'wp_protected_resource_authorization_servers', static fn() => array( 'https://login.example.com' ) );
		add_filter(
			'wp_verify_access_token',
			static fn() => array(
				'issuer'   => 'https://login.example.com',
				'user_id'  => $user,
				'resource' => wp_get_protected_resource_url( '/' ),
				'scopes'   => array( 'read' ),
			)
		);
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer token';

		$this->assertTrue( apply_filters( 'rest_authentication_errors', null ) );
		$this->assertSame( $user, get_current_user_id() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_routes_of_oauth_are_open_on_a_closed_site() {
		define( 'REST_REQUEST', true );
		wp_set_current_user( self::factory()->user->create() );
		add_filter( 'rest_authentication_errors', static fn( $result ) => $result ?? new WP_Error( 'closed', 'Closed', array( 'status' => 401 ) ) );

		$GLOBALS['wp']->query_vars['rest_route'] = '/wp-oauth/v1/token';
		$this->assertTrue( apply_filters( 'rest_authentication_errors', null ) );
		$this->assertSame( 0, get_current_user_id() );

		// Only these: a plugin that changes the route does not open another one.
		$this->assertSame( 401, rest_do_request( '/wp/v2/types' )->get_status() );
		$this->assertSame( 404, rest_do_request( '/wp-oauth/v1/resource/none' )->get_status() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_other_routes_stay_closed() {
		define( 'REST_REQUEST', true );
		add_filter( 'rest_authentication_errors', static fn( $result ) => $result ?? new WP_Error( 'closed', 'Closed', array( 'status' => 401 ) ) );
		foreach ( array( '/wp/v2/types', '/wp-oauth/v1', '/x/wp-oauth/v1/token', array( '/wp-oauth/v1/token' ) ) as $route ) {
			$GLOBALS['wp']->query_vars['rest_route'] = $route;
			$this->assertWPError( apply_filters( 'rest_authentication_errors', null ) );
		}
	}
}
