<?php
/**
 * Tests that an access token only works for the route that it is for, and only for what it allows.
 *
 * The tokens come from a server that is not the one of WordPress, because the resources must not know which
 * one it is. `connectedApps.php` tests the one of WordPress.
 *
 * @package WordPress
 * @subpackage OAuth
 *
 * @group oauth
 * @group restapi
 *
 * @covers WP_Access_Token_Guard
 * @covers ::wp_register_protected_resource
 * @covers ::wp_get_protected_resource_for_route
 * @covers ::wp_get_protected_resource_for_url
 */
class Tests_OAuth_ProtectedResources extends WP_UnitTestCase {

	const ISSUER = 'https://login.example.com';

	/**
	 * @var int[]
	 */
	private static $users;

	/**
	 * What the server knows about each token.
	 *
	 * @var array[]
	 */
	private $tokens = array();

	/**
	 * The routes whose handlers ran, with the user.
	 *
	 * @var array[]
	 */
	private $calls = array();

	/**
	 * @var array
	 */
	private $server_vars;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$users = array(
			'admin'      => $factory->user->create( array( 'role' => 'administrator' ) ),
			'editor'     => $factory->user->create( array( 'role' => 'editor' ) ),
			'subscriber' => $factory->user->create( array( 'role' => 'subscriber' ) ),
		);
	}

	public function set_up() {
		parent::set_up();
		update_option( 'connected_apps_enabled', 1 );
		$this->server_vars = $_SERVER;
		$this->set_permalink_structure( '/%postname%/' );

		unset( $GLOBALS['wp_protected_resources'] );
		add_action(
			'wp_protected_resources_init',
			function () {
				wp_register_protected_resource( '/', array( 'title' => 'Everything' ) );
				wp_register_protected_resource( '/test/v1/a', array( 'title' => 'A' ) );
				wp_register_protected_resource( '/test/v1/b', array( 'title' => 'B' ) );
				wp_register_protected_resource(
					'/test/v1/rpc',
					array(
						'title'          => 'RPC',
						'scope_callback' => static fn( $request ) => 'change' === $request['do'] ? 'write' : 'read',
					)
				);
			}
		);
		add_filter( 'wp_protected_resource_authorization_servers', fn() => array( self::ISSUER ) );
		add_filter( 'wp_verify_access_token', fn( $claims, $token ) => $this->tokens[ $token ] ?? $claims, 10, 2 );

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_filter( 'wp_rest_server_class', static fn() => 'Spy_REST_Server' );
		$GLOBALS['wp_rest_server'] = null;
		rest_get_server();

		// The constant REST_REQUEST can not be set in a test, because it stays for all tests after it.
		add_filter(
			'rest_authentication_errors',
			static fn( $result ) => $result ?? WP_Access_Token_Guard::authenticate( rest_get_server()->get_headers( $_SERVER ) ),
			5
		);
	}

	public function tear_down() {
		WP_Access_Token_Guard::reset();
		unset( $GLOBALS['wp_protected_resources'] );
		$GLOBALS['wp_rest_server'] = null;
		$_SERVER                   = $this->server_vars;
		$_GET                      = array();
		$_POST                     = array();
		parent::tear_down();
	}

	public function register_routes() {
		foreach ( array( 'a', 'b', 'rpc', 'other', 'open' ) as $name ) {
			register_rest_route(
				'test/v1',
				"/$name",
				array(
					'methods'             => array( 'GET', 'POST', 'DELETE' ),
					'allow_batch'         => array( 'v1' => true ),
					'permission_callback' => 'open' === $name ? '__return_true' : 'is_user_logged_in',
					'callback'            => function ( $request ) use ( $name ) {
						$this->calls[] = array( $name, $request->get_method(), get_current_user_id() );
						$response      = new WP_REST_Response( array( 'name' => $name ) );
						if ( isset( $request['inside'] ) ) {
							$inside = rest_do_request( new WP_REST_Request( $request['inside_method'] ?? 'GET', $request['inside'] ) );
							$response->set_data( array( 'inside' => $inside->get_status() ) );
						}
						$response->add_link( 'related', rest_url( 'test/v1/b' ), array( 'embeddable' => true ) );
						$response->add_link( 'self', rest_url( 'test/v1/a' ), array( 'embeddable' => true ) );
						return $response;
					},
				)
			);
		}
	}

	/**
	 * Creates a token.
	 */
	private function create_token( $route, $scopes = array( 'read', 'write' ), $user = 'editor', $claims = array() ) {
		$token                  = 'token-' . count( $this->tokens );
		$this->tokens[ $token ] = $claims + array(
			'issuer'   => self::ISSUER,
			'user_id'  => self::$users[ $user ],
			'resource' => wp_get_protected_resource_url( $route ),
			'scopes'   => $scopes,
		);
		return $token;
	}

	/**
	 * Serves a request like WordPress does.
	 *
	 * @return array The status, the data and the headers.
	 */
	private function serve( $route, $token = null, $method = 'GET', $get = array(), $post = array() ) {
		WP_Access_Token_Guard::reset();
		$this->calls               = array();
		$_SERVER['REQUEST_METHOD'] = $method;
		$_GET                      = $get;
		$_POST                     = $post;
		unset( $_SERVER['HTTP_AUTHORIZATION'] );
		if ( null !== $token ) {
			$_SERVER['HTTP_AUTHORIZATION'] = "Bearer $token";
		}

		$server               = rest_get_server();
		$server->sent_headers = array();
		$server->serve_request( $route );
		return array(
			'status'  => $server->status,
			'data'    => json_decode( $server->sent_body, true ),
			'headers' => $server->sent_headers,
		);
	}

	private function assertRefused( $response, $message = '' ) {
		$this->assertSame( 401, $response['status'], $message );
		$this->assertSame( array(), $this->calls, $message );
	}

	public function test_token_logs_in_its_user_for_its_resource() {
		$response = $this->serve( '/test/v1/a', $this->create_token( '/test/v1/a' ) );

		$this->assertSame( 200, $response['status'] );
		$this->assertSame( array( array( 'a', 'GET', self::$users['editor'] ) ), $this->calls );
	}

	/**
	 * @dataProvider data_other_routes
	 */
	public function test_token_does_not_work_for_another_resource( $token_route, $route ) {
		$this->assertRefused( $this->serve( $route, $this->create_token( $token_route ) ) );
	}

	public function data_other_routes() {
		return array(
			'another resource'             => array( '/test/v1/a', '/test/v1/b' ),
			'a route that is none'         => array( '/test/v1/a', '/test/v1/other' ),
			'a route without a check'      => array( '/test/v1/a', '/test/v1/open' ),
			'core'                         => array( '/test/v1/a', '/wp/v2/users/me' ),
			'the index'                    => array( '/test/v1/a', '/' ),
			'a batch'                      => array( '/test/v1/a', '/batch/v1' ),
			'a longer route'               => array( '/test/v1/a', '/test/v1/a/b' ),
			'everything is not a resource' => array( '/', '/test/v1/a' ),
			'upper case'                   => array( '/', '/TEST/v1/A' ),
			'a line break at the end'      => array( '/', "/test/v1/a\n" ),
			'both'                         => array( '/', "/Test/V1/a\n" ),
		);
	}

	public function test_route_in_upper_case_is_the_same_resource() {
		$this->serve( '/TEST/v1/A', $this->create_token( '/test/v1/a' ) );
		$this->assertCount( 1, $this->calls );
	}

	public function test_token_for_the_rest_api_works_for_all_other_routes() {
		$token = $this->create_token( '/' );
		$this->assertSame( 200, $this->serve( '/test/v1/other', $token )['status'] );
		$this->assertSame( self::$users['editor'], $this->serve( '/wp/v2/users/me', $token )['data']['id'] );
	}

	public function test_batch_can_not_reach_another_resource() {
		$requests = array(
			array( 'path' => '/test/v1/other' ),
			array( 'path' => '/test/v1/a' ),
			array( 'path' => '/TEST/v1/b' ),
		);
		$response = $this->serve( '/batch/v1', $this->create_token( '/' ), 'POST', array(), array( 'requests' => $requests ) );

		$this->assertSame( 207, $response['status'] );
		$this->assertSame( array( 200, 401, 401 ), wp_list_pluck( $response['data']['responses'], 'status' ) );
		$this->assertSame( array( 'other' ), wp_list_pluck( $this->calls, 0 ) );
	}

	public function test_batch_ignores_tokens_of_its_requests() {
		$requests = array(
			array(
				'path'    => '/test/v1/a',
				'headers' => array( 'Authorization' => 'Bearer ' . $this->create_token( '/test/v1/a' ) ),
			),
		);
		$this->serve( '/batch/v1', $this->create_token( '/' ), 'POST', array(), array( 'requests' => $requests ) );
		$this->assertSame( array(), $this->calls );
	}

	public function test_batch_inside_of_a_batch_can_not_reach_another_resource() {
		$requests = array(
			array(
				'path' => '/batch/v1',
				'body' => array( 'requests' => array( array( 'path' => '/test/v1/a' ) ) ),
			),
		);
		$this->serve( '/batch/v1', $this->create_token( '/' ), 'POST', array(), array( 'requests' => $requests ) );
		$this->assertSame( array(), $this->calls );
	}

	public function test_embed_can_not_reach_another_resource() {
		$response = $this->serve( '/test/v1/a', $this->create_token( '/test/v1/a' ), 'GET', array( '_embed' => '1' ) );

		$this->assertSame( array( 'a', 'a' ), wp_list_pluck( $this->calls, 0 ) );
		$this->assertSame( 'invalid_token', $response['data']['_embedded']['related'][0]['code'] );
		$this->assertSame( 'a', $response['data']['_embedded']['self'][0]['name'] );
	}

	public function test_envelope_changes_nothing() {
		$response = $this->serve( '/test/v1/b', $this->create_token( '/test/v1/a' ), 'GET', array( '_envelope' => '1' ) );
		$this->assertSame( 401, $response['data']['status'] );
		$this->assertSame( array(), $this->calls );
	}

	public function test_changed_route_is_the_one_that_counts() {
		add_filter(
			'rest_pre_dispatch',
			static function ( $result, $server, $request ) {
				$request->set_route( '/test/v1/b' );
				return $result;
			},
			10,
			3
		);
		$this->assertRefused( $this->serve( '/test/v1/a', $this->create_token( '/test/v1/a' ) ) );
	}

	public function test_changed_route_after_the_last_check_is_refused_too() {
		add_filter(
			'rest_pre_dispatch',
			static function ( $result, $server, $request ) {
				$request->set_route( '/test/v1/b' );
				return $result;
			},
			PHP_INT_MAX,
			3
		);
		// The guard adds its hooks later than this one, so change the order.
		add_filter(
			'rest_authentication_errors',
			static function ( $result ) {
				add_filter(
					'rest_pre_dispatch',
					static function ( $response, $server, $request ) {
						$request->set_route( '/test/v1/b' );
						return $response;
					},
					PHP_INT_MAX,
					3
				);
				return $result;
			},
			99
		);
		$this->assertRefused( $this->serve( '/test/v1/a', $this->create_token( '/test/v1/a' ) ) );
	}

	public function test_nothing_answers_for_another_resource() {
		add_filter( 'rest_pre_dispatch', static fn() => array( 'secret' => 1 ) );
		$response = $this->serve( '/test/v1/b', $this->create_token( '/test/v1/a' ) );
		$this->assertSame( 'invalid_token', $response['data']['code'] );
	}

	public function test_code_of_the_resource_can_use_other_routes() {
		$token = $this->create_token( '/test/v1/a' );
		$this->assertSame( 200, $this->serve( '/test/v1/a', $token, 'GET', array( 'inside' => '/wp/v2/users/me' ) )['data']['inside'] );
		// After it, the limit is there again.
		$this->assertSame( 401, rest_do_request( new WP_REST_Request( 'GET', '/test/v1/b' ) )->get_status() );
	}

	public function test_code_of_the_resource_can_not_get_around_the_scopes() {
		$token    = $this->create_token( '/test/v1/a', array( 'read' ) );
		$response = $this->serve(
			'/test/v1/a',
			$token,
			'GET',
			array(
				'inside'        => '/test/v1/b',
				'inside_method' => 'POST',
			)
		);
		$this->assertSame( 403, $response['data']['inside'] );
		$this->assertSame( array( 'a' ), wp_list_pluck( $this->calls, 0 ) );
	}

	/**
	 * The callback of `rpc` wants `write` for this GET, also when the code of another resource calls it.
	 */
	public function test_scope_callback_counts_inside_of_another_resource() {
		$get = array( 'do' => 'change' );
		$this->assertSame( 403, $this->serve( '/test/v1/rpc', $this->create_token( '/test/v1/rpc', array( 'read' ) ), 'GET', $get )['status'] );

		$status = array();
		$route  = array(
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'callback'            => static function () use ( &$status ) {
				foreach ( array( 'GET', 'POST' ) as $method ) {
					$inside = new WP_REST_Request( $method, '/test/v1/rpc' );
					$inside->set_query_params( array( 'do' => 'change' ) );
					$status[ $method ] = rest_do_request( $inside )->get_status();
				}
				$status['allowed'] = wp_current_access_token_allows( 'write' );
				return array();
			},
		);
		register_rest_route( 'test/v1', '/a', $route, true );
		$this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', array( 'read' ) ) );
		$expected = array(
			'GET'     => 403,
			'POST'    => 403,
			'allowed' => false,
		);
		$this->assertSame( $expected, $status );
	}

	/**
	 * @dataProvider data_methods
	 */
	public function test_method_that_is_dispatched_needs_its_scope( $method, $get, $header, $expected ) {
		$_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] = $header;
		if ( ! $header ) {
			unset( $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] );
		}
		$token = $this->create_token( '/test/v1/a', array( 'read' ) );
		$this->assertSame( $expected, $this->serve( '/test/v1/a', $token, $method, $get )['status'] );
		$this->assertCount( 200 === $expected ? 1 : 0, $this->calls );
	}

	public function data_methods() {
		return array(
			'GET'                             => array( 'GET', array(), '', 200 ),
			'POST'                            => array( 'POST', array(), '', 403 ),
			'DELETE'                          => array( 'DELETE', array(), '', 403 ),
			'GET that is a POST'              => array( 'GET', array( '_method' => 'POST' ), '', 403 ),
			'GET that is a delete'            => array( 'GET', array( '_method' => 'delete' ), '', 403 ),
			'GET with a header'               => array( 'GET', array(), 'DELETE', 403 ),
			'POST that WordPress runs as GET' => array( 'POST', array( '_method' => 'GET' ), '', 200 ),
		);
	}

	public function test_missing_scope_says_which_one() {
		$response = $this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', array( 'read' ) ), 'POST' );
		$this->assertStringContainsString( 'error="insufficient_scope", scope="write"', $response['headers']['WWW-Authenticate'] );
	}

	public function test_resource_can_decide_which_scope_a_request_needs() {
		$token = $this->create_token( '/test/v1/rpc', array( 'read' ) );
		$this->assertSame( 200, $this->serve( '/test/v1/rpc', $token, 'POST', array(), array( 'do' => 'look' ) )['status'] );
		$this->assertSame( 403, $this->serve( '/test/v1/rpc', $token, 'POST', array(), array( 'do' => 'change' ) )['status'] );
	}

	public function test_early_user_of_another_plugin_does_not_count() {
		wp_set_current_user( self::$users['admin'] );
		$this->serve( '/test/v1/a', $this->create_token( '/test/v1/a' ) );
		$this->assertSame( self::$users['editor'], $this->calls[0][2] );
	}

	public function test_early_user_does_not_help_a_token_that_is_not_valid() {
		wp_set_current_user( self::$users['admin'] );
		$this->tokens['old'] = new WP_Error( 'expired', 'Secret reason' );
		$response            = $this->serve( '/test/v1/a', 'old' );
		$this->assertRefused( $response );
		$this->assertStringContainsString( 'error="invalid_token"', $response['headers']['WWW-Authenticate'] );
		$this->assertStringNotContainsString( 'Secret', wp_json_encode( $response ) );
		$this->assertSame( 0, get_current_user_id() );
	}

	public function test_token_of_someone_else_is_left_alone() {
		add_filter( 'rest_authentication_errors', static fn( $result ) => $result ?? true, 6 );
		wp_set_current_user( self::$users['subscriber'] );
		$this->serve( '/test/v1/a', 'unknown' );
		$this->assertSame( self::$users['subscriber'], $this->calls[0][2] );
	}

	/**
	 * @dataProvider data_claims
	 */
	public function test_token_needs_valid_claims( $claims ) {
		$this->assertRefused( $this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', array( 'read' ), 'editor', $claims ) ) );
	}

	public function data_claims() {
		return array(
			'other issuer'     => array( array( 'issuer' => 'https://evil.example.com' ) ),
			'no issuer'        => array( array( 'issuer' => null ) ),
			'other site'       => array( array( 'resource' => 'https://example.com/wp-json/test/v1/a' ) ),
			'no resource'      => array( array( 'resource' => null ) ),
			'list of others'   => array( array( 'resource' => array( 'https://example.com', 5 ) ) ),
			'user who is gone' => array( array( 'user_id' => 999999 ) ),
			'no user'          => array( array( 'user_id' => 0 ) ),
			'scopes as a text' => array( array( 'scopes' => 'read' ) ),
		);
	}

	public function test_token_without_scopes_can_do_nothing() {
		$this->assertSame( 403, $this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', array() ) )['status'] );
		$this->assertSame( array(), $this->calls );
	}

	public function test_token_in_the_address_does_not_count() {
		$token = $this->create_token( '/test/v1/a' );
		$this->assertRefused( $this->serve( '/test/v1/a', null, 'GET', array( 'access_token' => $token ) ) );
	}

	public function test_token_does_nothing_outside_of_the_rest_api() {
		$token                         = $this->create_token( '/' );
		$_SERVER['HTTP_AUTHORIZATION'] = "Bearer $token";
		$_SERVER['REQUEST_URI']        = '/wp-json/wp/v2/users/me';
		$GLOBALS['current_user']       = null;
		$this->assertSame( 0, wp_get_current_user()->ID );
		$this->assertNull( _wp_authenticate_access_token( null ) );
	}

	public function test_visitor_learns_where_to_get_a_token() {
		$response = $this->serve( '/test/v1/a' );
		$this->assertSame( 401, $response['status'] );
		$this->assertSame(
			'Bearer resource_metadata="http://example.org/wp-json/wp-oauth/v1/resource/test/v1/a", scope="read write"',
			$response['headers']['WWW-Authenticate']
		);

		$metadata = $this->serve( '/wp-oauth/v1/resource/test/v1/a' );
		$this->assertSame( 200, $metadata['status'] );
		$this->assertSame( 'http://example.org/wp-json/test/v1/a', $metadata['data']['resource'] );
		$this->assertSame( array( self::ISSUER ), $metadata['data']['authorization_servers'] );
	}

	public function test_nothing_says_where_to_get_a_token_without_a_server() {
		remove_all_filters( 'wp_protected_resource_authorization_servers' );
		$response = $this->serve( '/test/v1/a' );
		$this->assertArrayNotHasKey( 'WWW-Authenticate', $response['headers'] );
		$this->assertSame( 404, $this->serve( '/wp-oauth/v1/resource/test/v1/a' )['status'] );
		$this->assertRefused( $this->serve( '/test/v1/a', $this->create_token( '/test/v1/a' ) ) );
	}

	public function test_well_known_only_answers_for_own_resources() {
		$this->assertSame( 'http://example.org/wp-json/test/v1/a', _wp_get_oauth_well_known( 'oauth-protected-resource', '/wp-json/test/v1/a' )['resource'] );
		$this->assertSame( 'http://example.org/wp-json/', _wp_get_oauth_well_known( 'oauth-protected-resource', '/wp-json' )['resource'] );
		$this->assertNull( _wp_get_oauth_well_known( 'oauth-protected-resource', '/wp-json/other/v1' ) );
		$this->assertNull( _wp_get_oauth_well_known( 'oauth-authorization-server', '/wp-json/wp-oauth/v1' ) );
	}

	/**
	 * @dataProvider data_urls
	 */
	public function test_resource_for_url( $url, $expected ) {
		$resource = wp_get_protected_resource_for_url( $url );
		$this->assertSame( $expected, $resource ? $resource['route'] : null );
	}

	public function data_urls() {
		return array(
			'pretty'                => array( 'http://example.org/wp-json/test/v1/a', '/test/v1/a' ),
			'slash at the end'      => array( 'http://example.org/wp-json/test/v1/a/', '/test/v1/a' ),
			'host in upper case'    => array( 'HTTP://Example.org/wp-json/test/v1/a', '/test/v1/a' ),
			'default port'          => array( 'http://example.org:80/wp-json/test/v1/a', '/test/v1/a' ),
			'plain'                 => array( 'http://example.org/?rest_route=/test/v1/a', '/test/v1/a' ),
			'plain with index.php'  => array( 'http://example.org/index.php?rest_route=/test/v1/a', '/test/v1/a' ),
			'plain, encoded'        => array( 'http://example.org/?rest_route=%2Ftest%2Fv1%2Fa', '/test/v1/a' ),
			'index.php'             => array( 'http://example.org/index.php/wp-json/test/v1/a', '/test/v1/a' ),
			'REST API'              => array( 'http://example.org/wp-json/', '/' ),
			'the site'              => array( 'http://example.org', null ),
			'path and query'        => array( 'http://example.org/wp-json/test/v1/a?rest_route=/test/v1/b', null ),
			'two queries'           => array( 'http://example.org/?rest_route=/test/v1/a&rest_route=/test/v1/b', null ),
			'another query'         => array( 'http://example.org/wp-json/test/v1/a?x=1', null ),
			'fragment'              => array( 'http://example.org/wp-json/test/v1/a#b', null ),
			'user in the address'   => array( 'http://x@example.org/wp-json/test/v1/a', null ),
			'another host'          => array( 'http://example.com/wp-json/test/v1/a', null ),
			'another port'          => array( 'http://example.org:81/wp-json/test/v1/a', null ),
			'another scheme'        => array( 'https://example.org/wp-json/test/v1/a', null ),
			'part of another path'  => array( 'http://example.org/x/wp-json/test/v1/a', null ),
			'prefix that is longer' => array( 'http://example.org/wp-jsonx/test/v1/a', null ),
			'route that is none'    => array( 'http://example.org/wp-json/test/v1/other', null ),
			'no address'            => array( 'test', null ),
			'a list'                => array( array( 'http://example.org/wp-json/test/v1/a' ), null ),
		);
	}

	public function test_resource_for_url_of_a_site_in_a_folder() {
		update_option( 'home', 'http://example.org/blog' );
		$this->assertSame( '/test/v1/a', wp_get_protected_resource_for_url( wp_get_protected_resource_url( '/test/v1/a' ) )['route'] );
		$this->assertNull( wp_get_protected_resource_for_url( 'http://example.org/wp-json/test/v1/a' ) );
		$this->assertNull( wp_get_protected_resource_for_url( 'http://example.org/blogs/wp-json/test/v1/a' ) );
	}

	public function test_resource_url_with_plain_permalinks() {
		$this->set_permalink_structure( '' );
		$this->assertSame( 'http://example.org/index.php?rest_route=/test/v1/a', wp_get_protected_resource_url( '/test/v1/a' ) );
		// A token from before the change still works, also the other way.
		$this->assertSame( '/test/v1/a', wp_get_protected_resource_for_url( 'http://example.org/wp-json/test/v1/a' )['route'] );
	}

	/**
	 * @dataProvider data_capabilities
	 */
	public function test_scopes_take_away_capabilities( $scopes, $cap, $expected ) {
		register_post_type(
			'plugin_log',
			array(
				'capabilities' => array(
					'edit_posts'   => 'manage_plugin',
					'delete_posts' => 'manage_options',
				),
			)
		);
		register_post_type( 'plugin_book', array( 'capability_type' => 'book' ) );
		$admin = get_userdata( self::$users['admin'] );
		foreach ( array( 'manage_plugin', 'plugin_settings', 'edit_books' ) as $plugin_cap ) {
			$admin->add_cap( $plugin_cap );
		}
		$this->assertTrue( user_can( $admin->ID, $cap ) || ( is_multisite() && 'unfiltered_html' === $cap ), 'The user has the capability.' );

		$this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', $scopes, 'admin' ) );
		$this->assertSame( $expected, current_user_can( $cap ) );
	}

	public function data_capabilities() {
		$content = array( 'edit_posts', 'publish_pages', 'delete_others_posts', 'upload_files', 'moderate_comments', 'manage_categories', 'edit_theme_options', 'edit_books' );
		$manage  = array( 'manage_options', 'switch_themes', 'list_users', 'edit_dashboard', 'export', 'manage_plugin', 'plugin_settings' );
		$data    = array();
		foreach ( $content as $cap ) {
			$data[ $cap ] = array( array( 'read', 'write' ), $cap, true );
		}
		foreach ( $manage as $cap ) {
			$data[ $cap ]            = array( array( 'read', 'write' ), $cap, false );
			$data[ "$cap, allowed" ] = array( array( 'read', 'write', 'manage' ), $cap, true );
		}
		return $data;
	}

	public function test_scopes_never_give_a_capability() {
		$this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', array( 'read', 'write', 'manage' ), 'subscriber' ) );
		$this->assertFalse( current_user_can( 'edit_posts' ) );
		$this->assertFalse( current_user_can( 'manage_options' ) );
	}

	public function test_html_is_filtered_without_the_scope_to_manage() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Administrators of a site in a network never have unfiltered_html.' );
		}
		// `removedHtml.php` tests that a save says what would be lost.
		$html = '<b>A</b><script>alert(1)</script>';
		$this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', array( 'read', 'write' ), 'admin' ) );
		$this->assertStringNotContainsString( '<script>', apply_filters( 'content_save_pre', $html ) );

		$this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', array( 'read', 'write', 'manage' ), 'admin' ) );
		$this->assertSame( $html, apply_filters( 'content_save_pre', $html ) );
	}

	public function test_html_is_filtered_when_the_same_user_was_set_early() {
		wp_set_current_user( self::$users['admin'] );
		$this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', array( 'read', 'write' ), 'admin' ) );
		$this->assertStringNotContainsString( '<script>', apply_filters( 'content_save_pre', '<b>A</b><script>alert(1)</script>' ) );
	}

	/**
	 * @dataProvider data_all_scopes
	 */
	public function test_no_new_credentials( $scopes ) {
		$admin = self::$users['admin'];
		$this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', $scopes, 'admin' ) );
		foreach ( array( 'create_app_password', 'list_app_passwords', 'edit_app_password', 'delete_app_passwords' ) as $cap ) {
			$this->assertFalse( current_user_can( $cap, $admin ), $cap );
		}
	}

	public function data_all_scopes() {
		return array(
			'write'  => array( array( 'read', 'write' ) ),
			'manage' => array( array( 'read', 'write', 'manage' ) ),
		);
	}

	/**
	 * @dataProvider data_all_scopes
	 */
	public function test_token_can_not_change_the_own_account( $scopes ) {
		if ( is_multisite() ) {
			grant_super_admin( self::$users['admin'] );
		}
		$token = $this->create_token( '/', $scopes, 'admin' );
		foreach ( array( 'password', 'email', 'name' ) as $field ) {
			$data     = array( $field => 'new@example.org' );
			$response = $this->serve( '/wp/v2/users/me', $token, 'POST', array(), $data );
			$this->assertSame( 403, $response['status'] );
			$this->assertArrayNotHasKey( 'WWW-Authenticate', $response['headers'], 'No scope would help.' );
		}
		$this->assertSame( in_array( 'manage', $scopes, true ), current_user_can( 'edit_user', self::$users['editor'] ) );
	}

	public function test_own_account_as_an_object() {
		if ( is_multisite() ) {
			grant_super_admin( self::$users['admin'] );
		}
		$this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', array( 'read', 'write', 'manage' ), 'admin' ) );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- PHP warns when WordPress turns the object into a number.
		$this->assertFalse( @current_user_can( 'edit_user', wp_get_current_user() ) );
		$this->assertFalse( current_user_can( 'edit_user', (string) self::$users['admin'] ) );
		$this->assertTrue( current_user_can( 'edit_user', (string) self::$users['editor'] ) );
	}

	/**
	 * WordPress creates a menu when someone reads it and there is none.
	 */
	public function test_reading_creates_no_menu() {
		$get_count = static fn() => count(
			get_posts(
				array(
					'post_type'   => 'wp_navigation',
					'post_status' => 'any',
				)
			)
		);
		$this->serve( '/wp-block-editor/v1/navigation-fallback', $this->create_token( '/', array( 'read' ), 'admin' ) );
		$this->assertSame( 0, $get_count() );
		$this->serve( '/wp-block-editor/v1/navigation-fallback', $this->create_token( '/', array( 'read', 'write' ), 'admin' ) );
		$this->assertSame( 1, $get_count() );
	}

	public function test_reading_deletes_nothing_on_a_route_with_get() {
		$post = self::factory()->post->create();
		register_rest_route(
			'test/v1',
			'/clean',
			array(
				'methods'             => 'GET',
				'permission_callback' => static fn() => current_user_can( 'delete_post', $post ),
				'callback'            => static fn() => (bool) wp_delete_post( $post, true ),
			)
		);
		$response = $this->serve( '/test/v1/clean', $this->create_token( '/', array( 'read' ), 'admin' ) );
		$this->assertInstanceOf( 'WP_Post', get_post( $post ) );
		$this->assertStringContainsString( 'scope="write"', $response['headers']['WWW-Authenticate'] );
		foreach ( array( 'publish_posts', 'upload_files', 'delete_others_pages' ) as $cap ) {
			$this->assertFalse( current_user_can( $cap ), $cap );
		}
		$this->assertTrue( current_user_can( 'edit_post', $post ), 'This is needed to read a draft.' );
	}

	public function test_inner_resource_that_needs_manage() {
		wp_get_protected_resources();
		wp_register_protected_resource(
			'/test/v1/other',
			array(
				'title'          => 'Admin',
				'scope_callback' => static fn() => 'manage',
			)
		);
		$data = array(
			'inside'        => '/test/v1/other',
			'inside_method' => 'POST',
		);
		$this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', array( 'read', 'write' ), 'admin' ), 'POST', array(), $data );
		$this->assertSame( array( 'a' ), array_column( $this->calls, 0 ) );
		$this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', array( 'read', 'write', 'manage' ), 'admin' ), 'POST', array(), $data );
		$this->assertSame( array( 'a', 'other' ), array_column( $this->calls, 0 ) );
	}

	/**
	 * Code that runs tools often catches what they throw. After it, a batch must not reach another resource.
	 */
	public function test_caught_exception_does_not_open_other_resources() {
		$throw = static function () {
			throw new RuntimeException( 'Broken' );
		};
		$tool  = static function () {
			try {
				rest_do_request( '/test/v1/boom' );
			} catch ( RuntimeException $e ) {
				return array( 'inside' => rest_do_request( '/test/v1/b' )->get_status() );
			}
		};
		foreach ( array(
			'/boom' => $throw,
			'/tool' => $tool,
		) as $route => $callback ) {
			$args = array(
				'methods'             => array( 'GET', 'POST' ),
				'allow_batch'         => array( 'v1' => true ),
				'permission_callback' => '__return_true',
				'callback'            => $callback,
			);
			register_rest_route( 'test/v1', $route, $args );
		}
		$requests = array( array( 'path' => '/test/v1/tool' ), array( 'path' => '/test/v1/a' ) );
		$response = $this->serve( '/batch/v1', $this->create_token( '/' ), 'POST', array(), array( 'requests' => $requests ) );
		$this->assertSame( array( 'inside' => 200 ), $response['data']['responses'][0]['body'], 'The tool itself goes on.' );
		$this->assertSame( 401, $response['data']['responses'][1]['status'] );
		$this->assertSame( array( 'b' ), array_column( $this->calls, 0 ) );
	}

	public function test_code_that_asks_for_a_role_is_limited() {
		$this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', array( 'read', 'write' ), 'admin' ) );
		$user = wp_get_current_user();
		$this->assertSame( array(), $user->roles );
		$this->assertArrayNotHasKey( 'manage_options', $user->allcaps );
		$this->assertArrayNotHasKey( 'administrator', $user->allcaps );
		$this->assertTrue( $user->allcaps['publish_posts'] );
		$this->assertFalse( current_user_can( 'administrator' ) );
		$this->assertFalse( user_can( $user->ID, 'manage_options' ), 'Also by the ID.' );
		$this->assertFalse( user_can( get_userdata( $user->ID ), 'manage_options' ), 'Also with another object.' );

		// Someone sets the same user again.
		wp_set_current_user( 0 );
		wp_set_current_user( self::$users['admin'] );
		$this->assertSame( array(), wp_get_current_user()->roles );

		$this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', array( 'read' ), 'admin' ) );
		$this->assertArrayNotHasKey( 'publish_posts', wp_get_current_user()->allcaps );
		$this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', array( 'read', 'manage' ), 'admin' ) );
		$this->assertContains( 'administrator', wp_get_current_user()->roles );
	}

	public function test_roles_in_the_database_stay_the_same() {
		global $wpdb;
		$admin  = self::$users['admin'];
		$key    = $wpdb->get_blog_prefix() . 'capabilities';
		$before = get_user_meta( $admin, $key, true );
		$this->assertSame( array( 'administrator' => true ), $before );
		$this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', array( 'read', 'write' ), 'admin' ) );

		// Everything that saves the current user, with the object that has no roles.
		wp_update_user( wp_get_current_user() );
		wp_update_user(
			array(
				'ID'           => $admin,
				'display_name' => 'New',
			)
		);
		wp_insert_user( wp_get_current_user()->to_array() );
		wp_get_current_user()->update_user_level_from_caps();
		clean_user_cache( $admin );
		$this->assertSame( $before, get_user_meta( $admin, $key, true ) );
		$this->assertSame( array( 'administrator' ), get_userdata( $admin )->roles );

		// This is how code can change the role in a request with a token.
		get_userdata( $admin )->set_role( 'editor' );
		$this->assertSame( array( 'editor' => true ), get_user_meta( $admin, $key, true ) );
		$this->assertFalse( current_user_can( 'delete_users' ) );
		get_userdata( $admin )->set_role( 'administrator' );

		// WordPress reads the roles again for this, and adds to the real ones.
		wp_get_current_user()->add_cap( 'something' );
		clean_user_cache( $admin );
		$this->assertSame( $before + array( 'something' => true ), get_user_meta( $admin, $key, true ) );
	}

	/**
	 * @group ms-required
	 */
	public function test_other_site_of_the_network_has_the_same_limits() {
		$admin = self::$users['admin'];
		grant_super_admin( $admin );
		$other = self::factory()->blog->create();
		add_user_to_blog( $other, $admin, 'administrator' );
		$this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', array( 'read', 'write' ), 'admin' ) );
		switch_to_blog( $other );
		$there = array( wp_get_current_user()->roles, current_user_can( 'manage_options' ), current_user_can( 'edit_posts' ) );
		restore_current_blog();
		$this->assertSame( array( array(), false, true ), $there );
		$this->assertSame( array(), wp_get_current_user()->roles );
		$this->assertFalse( current_user_can( 'manage_network' ) );
		// Not covered, and written in the notes: current_user_can() needs the real answer.
		$this->assertTrue( is_super_admin() );
	}

	/**
	 * @dataProvider data_capabilities_of_post_types
	 */
	public function test_post_type_does_not_make_every_capability_one_for_content( $cap ) {
		register_post_type( 'plugin_config', array( 'capabilities' => array( 'delete_posts' => $cap ) ) );
		register_taxonomy( 'plugin_group', 'plugin_config', array( 'capabilities' => array( 'manage_terms' => $cap ) ) );
		get_userdata( self::$users['admin'] )->add_cap( $cap );
		$this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', array( 'read', 'write' ), 'admin' ) );
		$this->assertFalse( current_user_can( $cap ) );
	}

	public function data_capabilities_of_post_types() {
		$caps = array( 'administrator', 'editor', 'plugin_manage_options', 'manage_plugin', 'plugin_options_edit', 'activate_plugins', 'update_php' );
		return array_combine( $caps, array_map( static fn( $cap ) => array( $cap ), $caps ) );
	}

	/**
	 * @dataProvider data_odd_user_ids
	 */
	public function test_odd_user_id_is_nobody( $user_id ) {
		$claims = array( 'user_id' => $user_id );
		$this->assertRefused( $this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', array( 'read' ), 'admin', $claims ) ) );
		$this->assertSame( 0, get_current_user_id() );
	}

	public function data_odd_user_ids() {
		return array(
			'list'         => array( array( 1 ) ),
			'true'         => array( true ),
			'number, text' => array( '1abc' ),
			'decimal'      => array( 1.0 ),
			'negative'     => array( -1 ),
			'zeros'        => array( '01' ),
			'line break'   => array( "1\n" ),
			'too large'    => array( '99999999999999999999999' ),
			'null'         => array( null ),
		);
	}

	public function test_user_id_as_text_is_fine() {
		$claims = array( 'user_id' => (string) self::$users['admin'] );
		$this->assertSame( 200, $this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', array( 'read' ), 'admin', $claims ) )['status'] );
		$this->assertFalse( current_user_can( 'manage_options' ) );
	}

	/**
	 * One switch for all apps, also for those that log in somewhere else.
	 */
	public function test_no_token_works_while_apps_may_not_connect() {
		$token = $this->create_token( '/test/v1/a' );
		$this->assertSame( 200, $this->serve( '/test/v1/a', $token )['status'] );

		update_option( 'connected_apps_enabled', 0 );
		$this->assertFalse( wp_can_apps_connect() );
		$response = $this->serve( '/test/v1/a', $token );
		$this->assertRefused( $response );
		$this->assertArrayNotHasKey( 'WWW-Authenticate', $response['headers'], 'There is no login to lead to.' );
		$this->assertSame( array(), wp_get_protected_resource_authorization_servers( wp_get_protected_resource_for_route( '/test/v1/a' ) ) );

		update_option( 'connected_apps_enabled', 1 );
		$this->assertSame( 200, $this->serve( '/test/v1/a', $token )['status'] );
	}

	public function test_plugin_can_block_the_tokens_of_a_user() {
		$token = $this->create_token( '/test/v1/a' );
		add_filter( 'wp_can_use_access_tokens', static fn( $can_use, $user ) => $can_use && self::$users['editor'] !== $user->ID, 10, 2 );
		$this->assertRefused( $this->serve( '/test/v1/a', $token ) );
		$this->assertSame( 200, $this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', array( 'read' ), 'admin' ) )['status'] );
	}

	/**
	 * Script in everything that an administrator can write over REST.
	 *
	 * @dataProvider data_routes_with_html
	 */
	public function test_no_script_is_stored( $route, $body ) {
		global $wpdb;
		switch_theme( 'block-theme' );
		if ( isset( $body['post'] ) ) {
			$body['post'] = self::factory()->post->create();
		}
		$this->serve( $route, $this->create_token( '/', array( 'read', 'write' ), 'admin' ), 'POST', array(), $body );

		$found = array();
		foreach ( array( "SELECT CONCAT( post_title, post_content, post_excerpt ) FROM $wpdb->posts", "SELECT meta_value FROM $wpdb->postmeta", "SELECT description FROM $wpdb->term_taxonomy", "SELECT name FROM $wpdb->terms", "SELECT comment_content FROM $wpdb->comments" ) as $sql ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The queries above have no input.
			$found = array_merge( $found, preg_grep( '/<script|onerror=/i', $wpdb->get_col( $sql ) ) );
		}
		$this->assertSame( array(), $found );
	}

	public function data_routes_with_html() {
		$evil = '<script>x()</script><img src=x onerror=x()>';
		$post = array(
			'title'   => $evil,
			'content' => "<!-- wp:html -->$evil<!-- /wp:html -->",
			'status'  => 'publish',
		);
		return array(
			'post'       => array(
				'/wp/v2/posts',
				array(
					'excerpt' => $evil,
					'meta'    => array( 'footnotes' => $evil ),
				) + $post,
			),
			'footnotes'  => array(
				'/wp/v2/posts',
				array(
					'title' => 'A',
					'meta'  => array( 'footnotes' => $evil ),
				),
			),
			'pattern'    => array( '/wp/v2/blocks', $post ),
			'navigation' => array( '/wp/v2/navigation', $post ),
			'part'       => array( '/wp/v2/template-parts', array( 'slug' => 'evil' ) + $post ),
			'template'   => array(
				'/wp/v2/templates',
				array(
					'slug'        => 'evil',
					'description' => $evil,
				) + $post,
			),
			'menu item'  => array(
				'/wp/v2/menu-items',
				array(
					'title'       => $evil,
					'url'         => 'https://example.org/',
					'description' => $evil,
					'attr_title'  => $evil,
				),
			),
			'category'   => array(
				'/wp/v2/categories',
				array(
					'name'        => "x$evil",
					'description' => $evil,
				),
			),
			'comment'    => array(
				'/wp/v2/comments',
				array(
					'post'    => 0,
					'content' => "x$evil",
				),
			),
		);
	}

	public function test_answers_are_not_cached() {
		foreach ( array( '/', '/test/v1/b' ) as $route ) {
			$response = $this->serve( '/wp/v2/posts', $this->create_token( $route, array( 'read' ), 'admin' ) );
			$this->assertStringContainsString( 'no-store', $response['headers']['Cache-Control'] );
		}
	}

	public function test_missing_capability_is_no_missing_scope() {
		$response = $this->serve( '/wp/v2/settings', $this->create_token( '/' ) );
		$this->assertSame( 403, $response['status'] );
		$this->assertArrayNotHasKey( 'WWW-Authenticate', $response['headers'] );
	}

	public function test_ability_that_changes_something_needs_the_scope() {
		$names = array();
		foreach ( array( true, false, null ) as $readonly ) {
			$ability = new WP_Ability(
				'test/' . wp_json_encode( $readonly ),
				array(
					'label'               => 'Test',
					'description'         => 'Test',
					'category'            => 'test',
					'execute_callback'    => static fn() => 'done',
					'permission_callback' => '__return_true',
					'meta'                => array( 'annotations' => array( 'readonly' => $readonly ) ),
				)
			);
			$this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', array( 'read' ) ) );
			if ( true === $ability->check_permissions() ) {
				$names[] = $ability->get_name();
			}
			$this->serve( '/test/v1/a', $this->create_token( '/test/v1/a' ) );
			$this->assertTrue( $ability->check_permissions() );
		}
		$this->assertSame( array( 'test/true' ), $names );
	}

	public function test_current_access_token() {
		$this->assertNull( wp_get_current_access_token() );
		$this->assertTrue( wp_current_access_token_allows( 'manage' ) );

		$this->serve( '/test/v1/a', $this->create_token( '/test/v1/a', array( 'read' ), 'editor', array( 'client_name' => 'App' ) ) );
		$this->assertSame( 'App', wp_get_current_access_token()['client_name'] );
		$this->assertTrue( wp_current_access_token_allows( 'read' ) );
		$this->assertFalse( wp_current_access_token_allows( 'write' ) );
	}

	/**
	 * @group ms-required
	 */
	public function test_user_who_left_the_site_can_not_use_a_token() {
		$token = $this->create_token( '/test/v1/a' );
		$this->assertSame( 200, $this->serve( '/test/v1/a', $token )['status'] );
		remove_user_from_blog( self::$users['editor'], get_current_blog_id() );
		$this->assertRefused( $this->serve( '/test/v1/a', $token ) );
	}

	/**
	 * @expectedIncorrectUsage wp_register_protected_resource
	 */
	public function test_register_refuses_routes_with_placeholders() {
		$this->assertFalse( wp_register_protected_resource( '/test/v1/(?P<id>\d+)', array( 'title' => 'X' ) ) );
	}
}
