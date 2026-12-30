<?php
/**
 * Tests the tokens of the authorization server: codes, refresh, reuse, and what ends a connection.
 *
 * @package WordPress
 * @subpackage OAuth
 *
 * @group oauth
 *
 * @covers WP_Connected_Apps
 * @covers ::_wp_oauth_token_endpoint
 * @covers ::_wp_oauth_revocation_endpoint
 */
class Tests_OAuth_ConnectedApps extends WP_UnitTestCase {

	const CLIENT   = 'https://app.example.com/client.json';
	const REDIRECT = 'https://app.example.com/callback';
	const VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
	const API      = 'https://example.org/wp-json/';

	/**
	 * @var int
	 */
	private static $user_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$user_id = $factory->user->create( array( 'role' => 'editor' ) );
	}

	public function set_up() {
		parent::set_up();
		update_option( 'home', 'https://example.org' );
		update_option( 'connected_apps_enabled', 1 );
		$this->set_permalink_structure( '/%postname%/' );
		unset( $GLOBALS['wp_protected_resources'] );
		$GLOBALS['wp_rest_server'] = null;
		reset_phpmailer_instance();
	}

	public function tear_down() {
		unset( $GLOBALS['wp_protected_resources'] );
		$GLOBALS['wp_rest_server'] = null;
		reset_phpmailer_instance();
		parent::tear_down();
	}

	private function create_code( $args = array(), $user_id = null ) {
		return WP_Connected_Apps::create_code(
			$user_id ?? self::$user_id,
			$args + array(
				'client'       => array(
					'id'   => self::CLIENT,
					'name' => 'Ünicode "App" \\ 🙂',
					'host' => 'app.example.com',
				),
				'redirect_uri' => self::REDIRECT,
				'challenge'    => 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
				'resource'     => self::API,
				'scopes'       => array( 'read', 'write' ),
			)
		);
	}

	/**
	 * Sends a request to the token endpoint.
	 *
	 * @return array The data, with the status.
	 */
	private function request( $params, $endpoint = 'token' ) {
		$request = new WP_REST_Request( 'POST', "/wp-oauth/v1/$endpoint" );
		$request->set_body_params( $params );
		$response = rest_do_request( $request );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );
		return $response->get_data() + array( 'status' => $response->get_status() );
	}

	private function exchange( $code, $params = array() ) {
		return $this->request(
			$params + array(
				'grant_type'    => 'authorization_code',
				'client_id'     => self::CLIENT,
				'code'          => $code,
				'redirect_uri'  => self::REDIRECT,
				'code_verifier' => self::VERIFIER,
				'resource'      => self::API,
			)
		);
	}

	private function refresh( $token, $params = array() ) {
		return $this->request(
			$params + array(
				'grant_type'    => 'refresh_token',
				'client_id'     => self::CLIENT,
				'refresh_token' => $token,
			)
		);
	}

	private function is_valid( $token ) {
		return is_array( apply_filters( 'wp_verify_access_token', null, $token ) );
	}

	private function count_connections( $user_id = null ) {
		return count( WP_Connected_Apps::get_connections( array( 'user_id' => $user_id ?? self::$user_id ) ) );
	}

	/**
	 * Makes a connection older, as if time had passed.
	 */
	private function let_time_pass( $seconds ) {
		global $wpdb;
		foreach ( $wpdb->get_results( "SELECT * FROM $wpdb->usermeta WHERE meta_key LIKE '%connect%app'" ) as $meta ) {
			$row = json_decode( $meta->meta_value, true );
			array_walk_recursive(
				$row,
				static function ( &$value, $key ) use ( $seconds ) {
					if ( in_array( $key, array( 'expires', 'until', 'used', 'created' ), true ) ) {
						$value -= $seconds;
					}
				}
			);
			$wpdb->update( $wpdb->usermeta, array( 'meta_value' => wp_json_encode( $row ) ), array( 'umeta_id' => $meta->umeta_id ) );
		}
	}

	public function test_code_becomes_tokens() {
		$code = $this->create_code();
		$this->assertSame( 0, $this->count_connections(), 'A code is no connection.' );

		$tokens = $this->exchange( $code );
		$this->assertSame( 200, $tokens['status'] );
		$this->assertSame( 'Bearer', $tokens['token_type'] );
		$this->assertSame( 'read write', $tokens['scope'] );
		$this->assertEqualsWithDelta( HOUR_IN_SECONDS, $tokens['expires_in'], 2 );

		$claims = apply_filters( 'wp_verify_access_token', null, $tokens['access_token'] );
		$this->assertSame( self::$user_id, $claims['user_id'] );
		$this->assertSame( self::API, $claims['resource'] );
		$this->assertSame( 'https://example.org/wp-json/wp-oauth/v1', $claims['issuer'] );

		$connection = WP_Connected_Apps::get_connections()[0];
		$this->assertSame( 'Ünicode "App" \\ 🙂', $connection['name'] );
		$this->assertSame( 'app.example.com', $connection['return_to'] );
	}

	public function test_user_gets_an_email() {
		$this->exchange( $this->create_code() );
		$mail = tests_retrieve_phpmailer_instance()->get_sent();
		$this->assertStringContainsString( 'app.example.com', $mail->body );
		$this->assertStringContainsString( 'profile.php?page=connections', $mail->body );
	}

	/**
	 * @dataProvider data_wrong_exchanges
	 */
	public function test_code_needs_everything_to_match( $params, $error ) {
		$code   = $this->create_code();
		$answer = $this->exchange( $code, $params );
		$this->assertSame( $error, $answer['error'] );
		$this->assertSame( 0, $this->count_connections() );
		// Someone who has only seen the code can not stop the app.
		$this->assertSame( 200, $this->exchange( $code )['status'] );
	}

	public function data_wrong_exchanges() {
		return array(
			'other verifier'       => array( array( 'code_verifier' => str_repeat( 'a', 43 ) ), 'invalid_grant' ),
			'short verifier'       => array( array( 'code_verifier' => 'a' ), 'invalid_grant' ),
			'no verifier'          => array( array( 'code_verifier' => '' ), 'invalid_request' ),
			'challenge as plain'   => array( array( 'code_verifier' => 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM' ), 'invalid_grant' ),
			'other client'         => array( array( 'client_id' => 'https://evil.example.com/client.json' ), 'invalid_grant' ),
			'no client'            => array( array( 'client_id' => '' ), 'invalid_request' ),
			'other address'        => array( array( 'redirect_uri' => 'https://app.example.com/callback/' ), 'invalid_grant' ),
			'unknown resource'     => array( array( 'resource' => 'https://example.org/wp-json/none' ), 'invalid_target' ),
			'a list as the code'   => array( array( 'code' => array( 'x' ) ), 'invalid_request' ),
			'client with a secret' => array( array( 'client_secret' => 'x' ), 'invalid_client' ),
			'other grant type'     => array( array( 'grant_type' => 'password' ), 'unsupported_grant_type' ),
		);
	}

	public function test_code_without_the_address_is_enough() {
		// The code is still only for the app that has the verifier.
		$code = $this->create_code();
		$this->assertSame(
			'invalid_grant',
			$this->exchange(
				$code,
				array(
					'redirect_uri'  => '',
					'code_verifier' => str_repeat( 'a', 43 ),
				)
			)['error']
		);
		$this->assertSame( 200, $this->exchange( $code, array( 'redirect_uri' => '' ) )['status'] );
	}

	public function test_request_without_a_grant_type() {
		$this->assertSame( 'invalid_request', $this->request( array() )['error'] );
		$this->assertSame( 'invalid_request', $this->request( array( 'grant_type' => '' ) )['error'] );
	}

	/**
	 * @dataProvider data_same_scopes
	 */
	public function test_refresh_with_the_same_scopes( $scope ) {
		$tokens = $this->refresh( $this->exchange( $this->create_code() )['refresh_token'], array( 'scope' => $scope ) );
		$this->assertSame( 200, $tokens['status'] );
		$this->assertSame( 'read write', $tokens['scope'] );
		$this->assertSame( array( 'read', 'write' ), apply_filters( 'wp_verify_access_token', null, $tokens['access_token'] )['scopes'] );
	}

	public function data_same_scopes() {
		return array( array( '' ), array( 'read write' ), array( 'write  read' ), array( 'read read write' ) );
	}

	/**
	 * @dataProvider data_other_scopes
	 */
	public function test_refresh_with_other_scopes_changes_nothing( $scope ) {
		$first = $this->exchange( $this->create_code() );
		$this->assertSame( 'invalid_scope', $this->refresh( $first['refresh_token'], array( 'scope' => $scope ) )['error'] );
		$this->assertTrue( $this->is_valid( $first['access_token'] ) );

		// Later than the grace period, so the token was really not used.
		$this->let_time_pass( WP_Connected_Apps::GRACE_PERIOD + 5 );
		$this->assertSame( 200, $this->refresh( $first['refresh_token'] )['status'] );
	}

	public function data_other_scopes() {
		return array( array( 'read' ), array( 'read write manage' ), array( 'manage' ), array( 'read openid' ) );
	}

	public function test_code_for_one_resource_gives_no_token_for_another() {
		add_action( 'wp_protected_resources_init', static fn() => wp_register_protected_resource( '/test/v1/a', array( 'title' => 'A' ) ) );
		$this->assertSame( 'invalid_target', $this->exchange( $this->create_code(), array( 'resource' => 'https://example.org/wp-json/test/v1/a' ) )['error'] );
	}

	public function test_parameters_in_the_address_do_not_count() {
		$request = new WP_REST_Request( 'POST', '/wp-oauth/v1/token' );
		$request->set_query_params( array( 'grant_type' => 'refresh_token' ) );
		$this->assertSame( 'invalid_request', rest_do_request( $request )->get_data()['error'] );
	}

	public function test_code_works_once_and_the_second_time_ends_the_connection() {
		$code   = $this->create_code();
		$tokens = $this->exchange( $code );
		$this->assertTrue( $this->is_valid( $tokens['access_token'] ) );

		$this->assertSame( 'invalid_grant', $this->exchange( $code, array( 'code_verifier' => str_repeat( 'a', 43 ) ) )['error'] );
		$this->assertTrue( $this->is_valid( $tokens['access_token'] ), 'A request that is not valid ends nothing.' );

		$this->assertSame( 'invalid_grant', $this->exchange( $code )['error'] );
		$this->assertFalse( $this->is_valid( $tokens['access_token'] ) );
		$this->assertSame( 'invalid_grant', $this->refresh( $tokens['refresh_token'] )['error'] );
	}

	public function test_code_expires() {
		$code = $this->create_code();
		$this->let_time_pass( WP_Connected_Apps::CODE_LIFETIME + 1 );
		$this->assertSame( 'invalid_grant', $this->exchange( $code )['error'] );
	}

	public function test_refresh_replaces_both_tokens() {
		$first  = $this->exchange( $this->create_code() );
		$second = $this->refresh( $first['refresh_token'] );

		$this->assertSame( 200, $second['status'] );
		$this->assertNotSame( $first['access_token'], $second['access_token'] );
		$this->assertNotSame( $first['refresh_token'], $second['refresh_token'] );
		$this->assertTrue( $this->is_valid( $second['access_token'] ) );
		$this->assertTrue( $this->is_valid( $first['access_token'] ), 'A request that is already on its way still works.' );

		$this->let_time_pass( WP_Connected_Apps::GRACE_PERIOD + 1 );
		$this->assertFalse( $this->is_valid( $first['access_token'] ) );
		$this->assertTrue( $this->is_valid( $second['access_token'] ) );
		$this->assertSame( 1, $this->count_connections() );
	}

	public function test_refresh_again_after_a_lost_answer_has_the_same_answer() {
		$first  = $this->exchange( $this->create_code() );
		$second = $this->refresh( $first['refresh_token'] );
		$again  = $this->refresh( $first['refresh_token'] );

		$this->assertSame( $second['access_token'], $again['access_token'] );
		$this->assertSame( $second['refresh_token'], $again['refresh_token'] );
	}

	/**
	 * Moves the end of the grace period.
	 */
	private function set_end_of_grace_period( $time ) {
		global $wpdb;
		$id  = WP_Connected_Apps::get_connections()[0]['id'];
		$row = json_decode( $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM $wpdb->usermeta WHERE umeta_id = %d", $id ) ), true );
		foreach ( array( 'old_refresh', 'old_access' ) as $name ) {
			$this->assertSame( $row['used'] + 30, $row[ $name ]['until'], 'The period has 30 seconds.' );
			$row[ $name ]['until'] = $time;
		}
		$wpdb->update( $wpdb->usermeta, array( 'meta_value' => wp_json_encode( $row ) ), array( 'umeta_id' => $id ) );
	}

	public function test_grace_period_has_30_seconds_and_an_end() {
		$this->assertSame( 30, WP_Connected_Apps::GRACE_PERIOD );

		$first  = $this->exchange( $this->create_code() );
		$second = $this->refresh( $first['refresh_token'] );
		$this->set_end_of_grace_period( time() + 5 );
		$this->assertTrue( $this->is_valid( $first['access_token'] ) );
		$this->assertSame( $second['refresh_token'], $this->refresh( $first['refresh_token'] )['refresh_token'] );
		$this->assertSame( 1, $this->count_connections() );
		WP_Connected_Apps::end_all( self::$user_id );

		$first = $this->exchange( $this->create_code() );
		$this->refresh( $first['refresh_token'] );
		$this->set_end_of_grace_period( time() - 1 );
		$this->assertFalse( $this->is_valid( $first['access_token'] ) );
		$this->assertSame( 'invalid_grant', $this->refresh( $first['refresh_token'] )['error'] );
		$this->assertSame( 0, $this->count_connections() );
	}

	public function test_refresh_token_that_is_used_again_later_ends_the_connection() {
		$first  = $this->exchange( $this->create_code() );
		$second = $this->refresh( $first['refresh_token'] );
		$this->let_time_pass( WP_Connected_Apps::GRACE_PERIOD + 1 );

		$this->assertSame( 'invalid_grant', $this->refresh( $first['refresh_token'] )['error'] );
		$this->assertFalse( $this->is_valid( $second['access_token'] ) );
		$this->assertSame( 'invalid_grant', $this->refresh( $second['refresh_token'] )['error'] );
		$this->assertSame( 0, $this->count_connections() );
	}

	public function test_refresh_token_before_the_last_one_ends_the_connection_at_once() {
		$first  = $this->exchange( $this->create_code() );
		$second = $this->refresh( $first['refresh_token'] );
		$third  = $this->refresh( $second['refresh_token'] );
		$this->assertSame( 200, $third['status'] );

		$this->assertSame( 'invalid_grant', $this->refresh( $first['refresh_token'] )['error'] );
		$this->assertFalse( $this->is_valid( $third['access_token'] ) );
	}

	public function test_foreign_refresh_token_does_not_end_a_connection() {
		$tokens                         = $this->exchange( $this->create_code() );
		list( , $id, $family, $secret ) = explode( '_', $tokens['refresh_token'] );
		$zeros                          = str_repeat( '0', 64 );

		foreach ( array( "wpr_{$id}_{$zeros}_{$secret}", "wpr_{$id}_{$zeros}_{$zeros}", "wpr_{$id}_{$secret}", $tokens['access_token'], 'x' ) as $token ) {
			$this->assertSame( 'invalid_grant', $this->refresh( $token )['error'] );
		}
		$this->assertSame( 'invalid_grant', $this->refresh( "wpr_{$id}_{$family}_{$zeros}", array( 'client_id' => 'other' ) )['error'] );
		$this->assertTrue( $this->is_valid( $tokens['access_token'] ) );
	}

	public function test_refresh_for_another_resource_is_refused() {
		add_action( 'wp_protected_resources_init', static fn() => wp_register_protected_resource( '/test/v1/a', array( 'title' => 'A' ) ) );
		$tokens = $this->exchange( $this->create_code() );
		$this->assertSame( 'invalid_target', $this->refresh( $tokens['refresh_token'], array( 'resource' => 'https://example.org/wp-json/test/v1/a' ) )['error'] );
	}

	/**
	 * The other request comes between the moment when the first one reads the row, and when it replaces it. The
	 * object cache has the old row all the time, like a persistent one can.
	 */
	public function test_refresh_of_two_requests_at_the_same_moment() {
		$first = $this->exchange( $this->create_code() );
		get_user_meta( self::$user_id );
		$old_cache = wp_cache_get( self::$user_id, 'user_meta' );

		$other  = null;
		$filter = function ( $query ) use ( &$filter, &$other, $first, $old_cache ) {
			if ( str_starts_with( $query, 'UPDATE' ) && str_contains( $query, 'connected_app' ) ) {
				remove_filter( 'query', $filter );
				$other = $this->refresh( $first['refresh_token'] );
				wp_cache_set( self::$user_id, $old_cache, 'user_meta' );
			}
			return $query;
		};
		add_filter( 'query', $filter );
		$one = $this->refresh( $first['refresh_token'] );

		$this->assertSame( 200, $other['status'] );
		$this->assertSame( $other['refresh_token'], $one['refresh_token'], 'Both have the same tokens.' );
		$this->assertTrue( $this->is_valid( $one['access_token'] ) );
		$this->assertSame( 200, $this->refresh( $one['refresh_token'] )['status'] );
	}

	public function test_code_of_two_requests_at_the_same_moment() {
		$code   = $this->create_code();
		$other  = null;
		$filter = function ( $query ) use ( &$filter, &$other, $code ) {
			if ( str_starts_with( $query, 'UPDATE' ) && str_contains( $query, 'connected_app' ) ) {
				remove_filter( 'query', $filter );
				$other = $this->exchange( $code );
			}
			return $query;
		};
		add_filter( 'query', $filter );
		$one = $this->exchange( $code );

		$this->assertSame( 200, $other['status'] );
		$this->assertSame( 'invalid_grant', $one['error'] );
		$this->assertFalse( $this->is_valid( $other['access_token'] ), 'One of the two is not the app.' );
	}

	public function test_cache_can_not_keep_a_connection_alive() {
		$tokens = $this->exchange( $this->create_code() );
		get_user_meta( self::$user_id );
		$old_cache = wp_cache_get( self::$user_id, 'user_meta' );
		WP_Connected_Apps::end( WP_Connected_Apps::get_connections()[0]['id'] );
		wp_cache_set( self::$user_id, $old_cache, 'user_meta' );

		$this->assertFalse( $this->is_valid( $tokens['access_token'] ) );
		$this->assertSame( 'invalid_grant', $this->refresh( $tokens['refresh_token'] )['error'] );
	}

	public function test_access_token_expires_and_the_connection_goes_on() {
		$tokens = $this->exchange( $this->create_code() );
		$this->let_time_pass( HOUR_IN_SECONDS + 1 );
		$this->assertFalse( $this->is_valid( $tokens['access_token'] ) );
		$this->assertSame( 200, $this->refresh( $tokens['refresh_token'] )['status'] );
	}

	public function test_connection_ends_without_use() {
		$tokens = $this->exchange( $this->create_code() );
		$this->create_code();
		$this->let_time_pass( WP_Connected_Apps::IDLE_LIFETIME + 1 );
		$this->assertSame( 'invalid_grant', $this->refresh( $tokens['refresh_token'] )['error'] );
		$this->assertSame( 0, $this->count_connections() );

		$this->exchange( $this->create_code() );
		WP_Connected_Apps::delete_expired();
		global $wpdb;
		$this->assertSame( '1', $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->usermeta WHERE meta_key LIKE '%connect%app'" ) );
	}

	/**
	 * Somebody who refreshes in step with the app, within the 30 seconds, is not found. So a connection has an end.
	 *
	 * @dataProvider data_lifetimes
	 */
	public function test_connection_ends_also_when_it_is_used( $scopes, $lifetime ) {
		$tokens = $this->exchange( $this->create_code( array( 'scopes' => $scopes ) ) );
		$end    = WP_Connected_Apps::get_connections()[0]['ends'];
		$this->assertEqualsWithDelta( time() + $lifetime, $end, 5 );

		// The app is active each time before 30 days are over.
		$rest = $lifetime;
		while ( $rest > 20 * DAY_IN_SECONDS ) {
			$this->let_time_pass( 20 * DAY_IN_SECONDS );
			$rest  -= 20 * DAY_IN_SECONDS;
			$tokens = $this->refresh( $tokens['refresh_token'] );
			$this->assertSame( 200, $tokens['status'] );
		}
		$this->assertTrue( $this->is_valid( $tokens['access_token'] ) );
		$this->let_time_pass( $rest - 60 );
		$tokens = $this->refresh( $tokens['refresh_token'] );
		$this->assertLessThanOrEqual( 60, $tokens['expires_in'], 'No token is longer than the connection.' );
		$this->let_time_pass( 61 );
		$this->assertFalse( $this->is_valid( $tokens['access_token'] ) );
		$this->assertSame( 'invalid_grant', $this->refresh( $tokens['refresh_token'] )['error'] );
	}

	public function data_lifetimes() {
		return array(
			'content' => array( array( 'read', 'write' ), 365 * DAY_IN_SECONDS ),
			'manage'  => array( array( 'read', 'manage' ), 90 * DAY_IN_SECONDS ),
		);
	}

	/**
	 * @dataProvider data_tokens
	 */
	public function test_app_can_end_its_connection( $type ) {
		$tokens = $this->exchange( $this->create_code() );
		$this->request(
			array(
				'token'     => $tokens[ $type ],
				'client_id' => 'other',
			),
			'revoke'
		);
		$this->assertSame( 1, $this->count_connections() );

		$answer = $this->request(
			array(
				'token'     => $tokens[ $type ],
				'client_id' => self::CLIENT,
			),
			'revoke'
		);
		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( 0, $this->count_connections() );
		$this->assertSame( $answer, $this->request( array( 'token' => 'unknown' ), 'revoke' ) );
	}

	public function data_tokens() {
		return array( array( 'access_token' ), array( 'refresh_token' ) );
	}

	public function test_user_can_only_end_own_connections() {
		$this->exchange( $this->create_code() );
		$id = WP_Connected_Apps::get_connections()[0]['id'];
		$this->assertFalse( WP_Connected_Apps::end( $id, self::$user_id + 1 ) );
		$this->assertTrue( WP_Connected_Apps::end( $id, self::$user_id ) );
	}

	public function test_only_rows_of_connections_can_be_ended() {
		$id = add_user_meta( self::$user_id, 'something', 'else' );
		$this->assertFalse( WP_Connected_Apps::end( $id ) );
		$this->assertSame( 'else', get_user_meta( self::$user_id, 'something', true ) );
	}

	/**
	 * @dataProvider data_password_changes
	 */
	public function test_password_change_ends_connections( $change ) {
		$tokens = $this->exchange( $this->create_code() );
		$code   = $this->create_code();
		$change( self::$user_id );
		$this->assertFalse( $this->is_valid( $tokens['access_token'] ) );
		$this->assertSame( 'invalid_grant', $this->exchange( $code )['error'] );
	}

	public function data_password_changes() {
		return array(
			'profile'       => array(
				static fn( $id ) => wp_update_user(
					array(
						'ID'        => $id,
						'user_pass' => 'new',
					)
				),
			),
			'lost password' => array( static fn( $id ) => reset_password( get_userdata( $id ), 'new' ) ),
		);
	}

	/**
	 * A plugin that saves the hash itself, so that WordPress does not know of a new password.
	 */
	public function test_password_changed_with_its_hash_ends_connections() {
		$tokens = $this->exchange( $this->create_code() );
		$user   = get_userdata( self::$user_id )->to_array();
		wp_insert_user( array( 'display_name' => 'New' ) + $user );
		$this->assertTrue( $this->is_valid( $tokens['access_token'] ) );
		wp_insert_user( array( 'user_pass' => wp_hash_password( 'new' ) ) + $user );
		$this->assertFalse( $this->is_valid( $tokens['access_token'] ) );
	}

	public function test_same_password_with_a_new_hash_ends_nothing() {
		wp_set_password( 'same', self::$user_id );
		$this->exchange( $this->create_code() );
		wp_set_password( 'same', self::$user_id );
		$this->assertSame( 1, $this->count_connections() );
	}

	public function test_other_changes_of_the_user_end_nothing() {
		$tokens = $this->exchange( $this->create_code() );
		wp_update_user(
			array(
				'ID'           => self::$user_id,
				'display_name' => 'New',
				'role'         => 'subscriber',
			)
		);
		WP_Session_Tokens::get_instance( self::$user_id )->destroy_all();
		$this->assertTrue( $this->is_valid( $tokens['access_token'] ) );
	}

	/**
	 * Sends a request to the REST API with a token.
	 */
	private function call( $token, $method, $route, $params = array() ) {
		WP_Access_Token_Guard::reset();
		$this->assertTrue( WP_Access_Token_Guard::authenticate( array( 'AUTHORIZATION' => "Bearer $token" ) ) );
		$request = new WP_REST_Request( $method, $route );
		$request->set_body_params( $params );
		$status = rest_do_request( $request )->get_status();
		WP_Access_Token_Guard::reset();
		wp_set_current_user( 0 );
		return $status;
	}

	public function test_role_that_is_taken_away_counts_at_once() {
		$token = $this->exchange( $this->create_code() )['access_token'];
		$post  = self::factory()->post->create();
		$this->assertSame( 200, $this->call( $token, 'POST', "/wp/v2/posts/$post", array( 'title' => 'New' ) ) );
		$this->assertSame( 200, $this->call( $token, 'GET', '/wp/v2/users/me' ) );

		get_userdata( self::$user_id )->set_role( 'subscriber' );
		$this->assertSame( 403, $this->call( $token, 'POST', "/wp/v2/posts/$post", array( 'title' => 'Newer' ) ) );
		$this->assertSame( 'New', get_post( $post )->post_title );
		$this->assertSame( 200, $this->call( $token, 'GET', '/wp/v2/users/me' ) );
	}

	/**
	 * @group ms-required
	 */
	public function test_member_and_super_admin_of_a_network() {
		$token = $this->exchange( $this->create_code() )['access_token'];
		$this->assertSame( 200, $this->call( $token, 'GET', '/wp/v2/users/me' ) );

		// A super admin can use a site without being a member, and still only with the scopes of the token.
		$super = self::factory()->user->create();
		grant_super_admin( $super );
		remove_user_from_blog( $super, get_current_blog_id() );
		$token = $this->exchange( $this->create_code( array(), $super ) )['access_token'];
		$this->assertSame( 201, $this->call( $token, 'POST', '/wp/v2/posts', array( 'title' => 'A' ) ) );
		$this->assertSame( 403, $this->call( $token, 'GET', '/wp/v2/settings' ) );

		revoke_super_admin( $super );
		WP_Access_Token_Guard::reset();
		$this->assertWPError( WP_Access_Token_Guard::authenticate( array( 'AUTHORIZATION' => "Bearer $token" ) ) );
	}

	public function test_user_who_is_blocked_gets_no_new_tokens() {
		$tokens = $this->exchange( $this->create_code() );
		$code   = $this->create_code();
		add_filter( 'wp_can_use_access_tokens', '__return_false' );
		$this->assertSame( 'invalid_grant', $this->refresh( $tokens['refresh_token'] )['error'] );
		$this->assertSame( 'invalid_grant', $this->exchange( $code )['error'] );
	}

	public function test_deleted_user_has_no_connection() {
		$user_id = self::factory()->user->create();
		$tokens  = $this->exchange( $this->create_code( array(), $user_id ) );
		self::delete_user( $user_id );
		$this->assertFalse( $this->is_valid( $tokens['access_token'] ) );
		$this->assertSame( 0, $this->count_connections( $user_id ) );
	}

	/**
	 * @group ms-required
	 */
	public function test_token_of_one_site_is_unknown_on_another() {
		$tokens = $this->exchange( $this->create_code() );
		$code   = $this->create_code();
		$other  = self::factory()->blog->create();
		add_user_to_blog( $other, self::$user_id, 'administrator' );

		switch_to_blog( $other );
		update_option( 'connected_apps_enabled', 1 );
		update_option( 'home', 'https://example.org' );
		$is_valid = $this->is_valid( $tokens['access_token'] );
		$refresh  = WP_Connected_Apps::refresh( $tokens['refresh_token'], self::CLIENT, '' );
		$exchange = WP_Connected_Apps::exchange_code( $code, self::CLIENT, self::REDIRECT, self::VERIFIER, '' );
		$list     = WP_Connected_Apps::get_connections();
		restore_current_blog();

		$this->assertFalse( $is_valid );
		$this->assertWPError( $refresh );
		$this->assertWPError( $exchange );
		$this->assertSame( array(), $list );
		$this->assertTrue( $this->is_valid( $tokens['access_token'] ) );
	}

	/**
	 * @group ms-required
	 */
	public function test_user_who_leaves_a_site_loses_the_connections_there() {
		$here  = $this->exchange( $this->create_code() );
		$other = self::factory()->blog->create();
		add_user_to_blog( $other, self::$user_id, 'editor' );
		switch_to_blog( $other );
		$this->create_and_connect_here();
		$count = $this->count_connections();
		restore_current_blog();
		$this->assertSame( 1, $count );

		remove_user_from_blog( self::$user_id, $other );
		switch_to_blog( $other );
		$count = $this->count_connections();
		restore_current_blog();
		$this->assertSame( 0, $count );
		$this->assertTrue( $this->is_valid( $here['access_token'] ) );
	}

	/**
	 * @group ms-required
	 */
	public function test_password_change_ends_connections_on_all_sites() {
		$other = self::factory()->blog->create();
		add_user_to_blog( $other, self::$user_id, 'editor' );
		switch_to_blog( $other );
		$this->create_and_connect_here();
		restore_current_blog();

		wp_set_password( 'new', self::$user_id );
		switch_to_blog( $other );
		$count = $this->count_connections();
		restore_current_blog();
		$this->assertSame( 0, $count );
	}

	private function create_and_connect_here() {
		$this->assertIsArray( WP_Connected_Apps::exchange_code( $this->create_code(), self::CLIENT, self::REDIRECT, self::VERIFIER, '' ) );
	}

	public function test_server_that_is_off_accepts_nothing() {
		$tokens = $this->exchange( $this->create_code() );
		update_option( 'connected_apps_enabled', 0 );
		unset( $GLOBALS['wp_protected_resources'] );
		$GLOBALS['wp_rest_server'] = null;

		$this->assertFalse( $this->is_valid( $tokens['access_token'] ) );
		$this->assertSame( 404, rest_do_request( new WP_REST_Request( 'POST', '/wp-oauth/v1/token' ) )->get_status() );
		$this->assertSame( array(), wp_get_protected_resources() );
	}

	public function test_connections_go_on_when_the_server_is_on_again() {
		$tokens = $this->exchange( $this->create_code() );
		update_option( 'connected_apps_enabled', 0 );
		$this->assertFalse( $this->is_valid( $tokens['access_token'] ) );
		update_option( 'connected_apps_enabled', 1 );
		$this->assertTrue( $this->is_valid( $tokens['access_token'] ) );

		// One that someone has ended in the meantime stays that way.
		update_option( 'connected_apps_enabled', 0 );
		$this->assertTrue( WP_Connected_Apps::end( WP_Connected_Apps::get_connections()[0]['id'] ) );
		update_option( 'connected_apps_enabled', 1 );
		$this->assertFalse( $this->is_valid( $tokens['access_token'] ) );
	}

	public function test_server_needs_an_encrypted_connection() {
		update_option( 'home', 'http://example.org' );
		$this->assertFalse( wp_is_oauth_server_enabled() );
	}

	public function test_too_many_connections_end_the_oldest() {
		$tokens = $this->exchange( $this->create_code() );
		$this->let_time_pass( 60 );
		for ( $i = 0; $i < WP_Connected_Apps::MAX_CONNECTIONS; $i++ ) {
			$last = $this->exchange( $this->create_code() );
		}
		$this->assertSame( WP_Connected_Apps::MAX_CONNECTIONS, $this->count_connections() );
		$this->assertFalse( $this->is_valid( $tokens['access_token'] ) );
		$this->assertTrue( $this->is_valid( $last['access_token'] ) );
	}

	public function test_no_token_is_stored_or_shown() {
		global $wpdb;
		$tokens  = $this->exchange( $this->create_code() );
		$secrets = array_merge( explode( '_', $tokens['access_token'] ), array_slice( explode( '_', $tokens['refresh_token'] ), 2 ) );
		$secrets = array_filter( $secrets, static fn( $part ) => 64 === strlen( $part ) );
		$this->assertCount( 3, $secrets );

		$stored = implode( ' ', $wpdb->get_col( "SELECT meta_value FROM $wpdb->usermeta" ) );
		foreach ( $secrets as $secret ) {
			$this->assertStringNotContainsString( $secret, $stored );
		}

		// Also the hashes stay out of what others see.
		wp_set_current_user( self::$user_id );
		$request = new WP_REST_Request( 'GET', '/wp/v2/users/me' );
		$request->set_param( 'context', 'edit' );
		$public = wp_json_encode( array( rest_do_request( $request )->get_data(), WP_Connected_Apps::get_connections(), wp_user_personal_data_exporter( get_userdata( self::$user_id )->user_email ) ) );
		$this->assertStringNotContainsString( '$generic$', $public );
		$this->assertStringNotContainsString( 'challenge', $public );
	}

	public function test_errors_do_not_contain_tokens() {
		$tokens = $this->exchange( $this->create_code() );
		$answer = $this->refresh( $tokens['refresh_token'], array( 'client_id' => 'other' ) );
		$this->assertStringNotContainsString( 'wpr_', wp_json_encode( $answer ) );
	}
}
