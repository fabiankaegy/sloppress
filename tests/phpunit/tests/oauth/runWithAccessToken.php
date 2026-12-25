<?php
/**
 * Tests that work of an app keeps the limits of its token after the request.
 *
 * @package WordPress
 * @subpackage OAuth
 *
 * @group oauth
 *
 * @covers ::wp_run_with_access_token
 * @covers WP_Access_Token_Guard::run
 * @covers WP_Connected_Apps::verify_connection
 */
class Tests_OAuth_RunWithAccessToken extends WP_UnitTestCase {

	/**
	 * @var int
	 */
	private static $admin;

	/**
	 * What the token was for when the work started.
	 *
	 * @var array
	 */
	private $claims;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin = $factory->user->create( array( 'role' => 'administrator' ) );
	}

	public function set_up() {
		parent::set_up();
		update_option( 'home', 'https://example.org' );
		update_option( 'connected_apps_enabled', 1 );
		$this->set_permalink_structure( '/%postname%/' );
		unset( $GLOBALS['wp_protected_resources'] );
		$this->claims = $this->start( array( 'read', 'write' ) );
	}

	public function tear_down() {
		WP_Access_Token_Guard::reset();
		unset( $GLOBALS['wp_protected_resources'] );
		parent::tear_down();
	}

	/**
	 * Connects an app, and returns what the work that it starts keeps, as it comes back from the database.
	 */
	private function start( $scopes ) {
		$verifier = str_repeat( 'a', 43 );
		$code     = WP_Connected_Apps::create_code(
			self::$admin,
			array(
				'client'       => array(
					'id'   => 'app',
					'name' => 'App',
					'host' => '',
				),
				'redirect_uri' => 'https://app.example.com/',
				'challenge'    => rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ),
				'resource'     => 'https://example.org/wp-json/',
				'scopes'       => $scopes,
			)
		);
		$tokens   = WP_Connected_Apps::exchange_code( $code, 'app', 'https://app.example.com/', $verifier, '' );
		$this->assertTrue( WP_Access_Token_Guard::authenticate( array( 'AUTHORIZATION' => 'Bearer ' . $tokens['access_token'] ) ) );
		$claims = json_decode( wp_json_encode( wp_get_current_access_token() ), true );
		$this->assertStringNotContainsString( substr( $tokens['access_token'], -20 ), wp_json_encode( $claims ) );

		// The request ends here. Later, a task of the server goes on.
		WP_Access_Token_Guard::reset();
		wp_set_current_user( 0 );
		return $claims;
	}

	private function assertEnded( $claims ) {
		$has_run = false;
		$result  = wp_run_with_access_token(
			$claims,
			static function () use ( &$has_run ) {
				$has_run = true;
			}
		);
		$this->assertWPError( $result );
		$this->assertSame( 'access_token_ended', $result->get_error_code() );
		$this->assertFalse( $has_run );
	}

	public function test_later_work_has_the_same_limits() {
		wp_set_current_user( self::$admin );
		$this->assertTrue( current_user_can( 'manage_options' ) );

		$result   = wp_run_with_access_token(
			$this->claims,
			static fn() => array(
				'user'     => get_current_user_id(),
				'content'  => current_user_can( 'edit_posts' ),
				'settings' => current_user_can( 'manage_options' ),
				'password' => current_user_can( 'create_app_password', get_current_user_id() ),
				'script'   => str_contains( apply_filters( 'content_save_pre', '<script>x</script>' ), '<script>' ),
			)
		);
		$expected = array(
			'user'     => self::$admin,
			'content'  => true,
			'settings' => false,
			'password' => false,
			'script'   => false,
		);
		$this->assertSame( $expected, $result );
		$this->assertTrue( current_user_can( 'manage_options' ), 'After it, the user has all rights again.' );
	}

	public function test_requests_inside_of_later_work_need_the_scopes() {
		$claims = $this->start( array( 'read' ) );
		$status = wp_run_with_access_token(
			$claims,
			static fn() => array(
				rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/users/me' ) )->get_status(),
				rest_do_request( new WP_REST_Request( 'POST', '/wp/v2/posts' ) )->get_status(),
			)
		);
		$this->assertSame( array( 200, 403 ), $status );
	}

	public function test_connection_that_ended_stops_the_work() {
		$this->assertSame( 1, wp_run_with_access_token( $this->claims, static fn() => 1 ) );
		WP_Connected_Apps::end( $this->claims['connection'] );
		$this->assertEnded( $this->claims );
	}

	public function test_connection_with_fewer_rights_counts() {
		global $wpdb;
		$row           = json_decode( get_metadata_by_mid( 'user', $this->claims['connection'] )->meta_value, true );
		$row['scopes'] = array( 'read', 'manage' );
		$wpdb->update( $wpdb->usermeta, array( 'meta_value' => wp_json_encode( $row ) ), array( 'umeta_id' => $this->claims['connection'] ) );

		$scopes = wp_run_with_access_token( $this->claims, static fn() => wp_get_current_access_token()['scopes'] );
		$this->assertSame( array( 'read' ), $scopes, 'Without the scope that is gone, and without one that is new.' );
	}

	public function test_server_that_is_off_and_a_new_password_stop_the_work() {
		update_option( 'connected_apps_enabled', 0 );
		$this->assertEnded( $this->claims );
		update_option( 'connected_apps_enabled', 1 );
		$this->assertSame( 1, wp_run_with_access_token( $this->claims, static fn() => 1 ) );
		wp_set_password( 'new', self::$admin );
		$this->assertEnded( $this->claims );
	}

	/**
	 * @dataProvider data_changed_claims
	 */
	public function test_anything_that_is_not_clear_is_refused( $change ) {
		$this->assertEnded( is_array( $change ) ? $change + $this->claims : $change );
	}

	public function data_changed_claims() {
		return array(
			'null'           => array( null ),
			'false'          => array( false ),
			'zero'           => array( 0 ),
			'empty text'     => array( '' ),
			'object'         => array( new stdClass() ),
			'true'           => array( true ),
			'text'           => array( 'x' ),
			'other user'     => array( array( 'user_id' => 1 ) ),
			'other client'   => array( array( 'client' => 'x' ) ),
			'other resource' => array( array( 'resource' => 'https://example.org/wp-json/x' ) ),
			'other issuer'   => array( array( 'issuer' => 'https://login.example.com' ) ),
			'no connection'  => array( array( 'connection' => null ) ),
			'other row'      => array( array( 'connection' => 1 ) ),
			'no scopes'      => array( array( 'scopes' => null ) ),
		);
	}

	public function test_empty_list_is_refused() {
		$this->assertEnded( array() );
	}

	/**
	 * The user of the request has all rights here. A broken record must not give them to the work.
	 */
	public function test_broken_record_does_not_give_all_rights() {
		wp_set_current_user( self::$admin );
		$records = array( get_option( 'missing' ), json_decode( '{"broken' ), json_decode( '[]', true ), array( 'user_id' => self::$admin ), array( $this->claims ) );
		foreach ( $records as $record ) {
			$this->assertEnded( $record );
		}
	}

	public function test_another_server_has_to_answer_for_its_connection() {
		$claims = array(
			'issuer'     => 'https://login.example.com',
			'connection' => 'abc',
		) + $this->claims;
		add_filter( 'wp_protected_resource_authorization_servers', static fn() => array( 'https://login.example.com' ) );
		$this->assertEnded( $claims );

		add_filter( 'wp_verify_access_token_connection', static fn() => $claims );
		$this->assertSame( 1, wp_run_with_access_token( $claims, static fn() => 1 ) );

		update_option( 'connected_apps_enabled', 0 );
		$this->assertEnded( $claims );
	}

	public function test_exception_ends_the_limits() {
		wp_set_current_user( self::$admin );
		try {
			wp_run_with_access_token(
				$this->claims,
				static function () {
					throw new RuntimeException( 'Paused' );
				}
			);
			$this->fail( 'There is no exception.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'Paused', $e->getMessage() );
		}
		$this->assertNull( wp_get_current_access_token() );
		$this->assertSame( self::$admin, get_current_user_id() );
		$this->assertTrue( current_user_can( 'manage_options' ) );
	}

	/**
	 * The request of one app can go on with the work of another one.
	 */
	public function test_work_inside_of_a_request_with_another_token() {
		$reader = $this->start( array( 'read' ) );
		$result = wp_run_with_access_token(
			$reader,
			function () {
				return array(
					wp_current_access_token_allows( 'write' ),
					wp_run_with_access_token( $this->claims, static fn() => wp_current_access_token_allows( 'write' ) ),
					wp_current_access_token_allows( 'write' ),
					current_user_can( 'manage_options' ),
				);
			}
		);
		$this->assertSame( array( false, true, false, false ), $result );
	}

	/**
	 * @group ms-required
	 */
	public function test_user_who_left_the_site_stops_the_work() {
		remove_user_from_blog( self::$admin, get_current_blog_id() );
		$this->assertEnded( $this->claims );
	}
}
