<?php

/**
 * Tests logging in at the service of a connector.
 *
 * @group connectors
 */
class Connectors_Login_Test extends WP_UnitTestCase {

	/** The requests that the service got. */
	private $requests;

	/** What the service answers to a request for tokens. Null for new ones. */
	private $token_answer;

	/** The number of the last tokens. */
	private $count;

	private static $admin;
	private static $editor;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin  = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$editor = $factory->user->create( array( 'role' => 'editor' ) );
	}

	public function set_up() {
		parent::set_up();
		$this->requests     = array();
		$this->token_answer = null;
		$this->count        = 0;
		foreach ( array( 'cedar', 'other' ) as $id ) {
			$this->register( $id );
		}
		wp_register_connector_use(
			'test/drafts',
			array(
				'label' => 'Drafts',
				'needs' => array( 'core/document-get' ),
			)
		);
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
		wp_set_current_user( self::$admin );
		WP_Connector_Login::save_app( 'cedar', 'app', 'app-secret' );
		WP_Connector_Login::save_app( 'other', 'app', 'other-secret' );
	}

	public function tear_down() {
		foreach ( array( 'cedar', 'other' ) as $id ) {
			if ( wp_is_connector_registered( $id ) ) {
				WP_Connector_Registry::get_instance()->unregister( $id );
			}
		}
		wp_unregister_connector_use( 'test/drafts' );
		parent::tear_down();
	}

	/** What happens in another request, while the service gets the next one. */
	private $during;

	/** The name of the account at the service. */
	private $account = 'Ana';

	private function register( $id, $auth = array() ) {
		return WP_Connector_Registry::get_instance()->register(
			$id,
			array(
				'name'           => ucfirst( $id ),
				'type'           => 'service',
				'api'            => "https://api.$id.example/",
				'authentication' => $auth + array(
					'method'        => 'oauth',
					'authorize_url' => "https://login.$id.example/authorize",
					'token_url'     => "https://login.$id.example/token",
					'revoke_url'    => "https://login.$id.example/revoke",
					'scope'         => 'read',
					'for_people'    => true,
				),
				'test'           => static function ( $id ) {
					$me = wp_connector_request( $id, 'me' );
					return is_wp_error( $me ) ? $me : $me['name'];
				},
				'provides'       => array(
					'core/document-get' => static fn( $input, $id ) => wp_connector_request( $id, 'doc' ),
				),
			)
		);
	}

	public function answer( $response, $args, $url ) {
		$this->requests[] = array( $url, $args );
		$during           = $this->during;
		$this->during     = null;
		if ( $during ) {
			$during( $url );
		}
		$status = 200;
		$path   = basename( wp_parse_url( $url, PHP_URL_PATH ) );
		if ( 'token' === $path ) {
			++$this->count;
			$answer = $this->token_answer ?? array(
				'access_token'  => "access-$this->count",
				'token_type'    => 'bearer',
				'expires_in'    => 3600,
				'refresh_token' => "refresh-$this->count",
			);
			$status = isset( $answer['error'] ) ? 400 : 200;
		} elseif ( 'revoke' === $path ) {
			$answer = array();
		} else {
			$answer = array(
				'name'    => $this->account,
				'id'      => 'd1',
				'title'   => $args['headers']['Authorization'],
				'url'     => 'https://cedar.example/d1',
				'content' => '<p>A</p>',
			);
		}
		return array(
			'headers'  => array( 'content-type' => 'application/json' ),
			'body'     => wp_json_encode( $answer ),
			'response' => array(
				'code'    => $status,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	/** Starts a login, and returns the query of the address. */
	private function start( $owner = 0, $id = 'cedar' ) {
		$url = WP_Connector_Login::start( $id, $owner );
		$this->assertIsString( $url );
		parse_str( wp_parse_url( $url, PHP_URL_QUERY ), $query );
		return $query;
	}

	private function log_in( $owner = 0 ) {
		$query  = $this->start( $owner );
		$result = WP_Connector_Login::finish(
			'cedar',
			array(
				'state' => $query['state'],
				'code'  => 'code',
			)
		);
		$this->assertNotWPError( $result );
		return $query;
	}

	private function get( $user = 0 ) {
		return wp_ask_connector( 'test/drafts', 'core/document-get', array( 'id' => 'd1' ), array( 'user' => $user ) );
	}

	public function test_the_site_logs_in_with_pkce() {
		$query = $this->log_in();

		$this->assertSame( array( 'code', 'app', 'read', 'S256' ), array( $query['response_type'], $query['client_id'], $query['scope'], $query['code_challenge_method'] ) );
		$this->assertSame( admin_url( 'admin-post.php?action=connector_login&connector=cedar' ), $query['redirect_uri'] );
		$body = $this->requests[0][1]['body'];
		$this->assertSame( $query['code_challenge'], rtrim( strtr( base64_encode( hash( 'sha256', $body['code_verifier'], true ) ), '+/', '-_' ), '=' ) );
		$this->assertSame( array( $query['redirect_uri'], 'app-secret' ), array( $body['redirect_uri'], $body['client_secret'] ) );

		$state = wp_get_connector_state( 'cedar' );
		$this->assertSame( array( 'connected', 'Ana' ), array( $state['state'], $state['account'] ) );
		$this->assertSame( 'Bearer access-1', $this->get()['title'] );
		$stored = serialize( array( get_option( 'wp_connector_cedar' ), get_option( 'wp_connector.app.cedar' ) ) );
		foreach ( array( 'access-1', 'refresh-1', 'app-secret' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $stored );
		}
	}

	public function test_a_login_only_counts_once_for_the_one_who_started_it_and_for_its_service() {
		$query  = $this->start();
		$answer = array(
			'state' => $query['state'],
			'code'  => 'code',
		);
		$this->assertWPError( WP_Connector_Login::finish( 'other', $answer ) );
		// It is gone, also for the right one.
		$this->assertWPError( WP_Connector_Login::finish( 'cedar', $answer ) );

		$answer['state'] = $this->start()['state'];
		wp_set_current_user( self::$editor );
		$this->assertWPError( WP_Connector_Login::finish( 'cedar', $answer ) );

		$this->assertWPError( WP_Connector_Login::finish( 'cedar', array( 'code' => 'code' ) ) );
		$this->assertWPError(
			WP_Connector_Login::finish(
				'cedar',
				array(
					'state' => 'x',
					'code'  => 'code',
				)
			)
		);
		$this->assertSame( array(), $this->requests );
	}

	public function test_someone_who_lost_the_right_during_the_login_can_not_finish_it() {
		$query = $this->start();
		wp_get_current_user()->set_role( 'subscriber' );
		$this->assertWPError(
			WP_Connector_Login::finish(
				'cedar',
				array(
					'state' => $query['state'],
					'code'  => 'code',
				)
			)
		);
		$this->assertSame( array(), $this->requests );
		wp_get_current_user()->set_role( 'administrator' );
	}

	public function test_a_no_changes_nothing() {
		$this->log_in();
		$before = get_option( 'wp_connector_cedar' );
		$error  = WP_Connector_Login::finish(
			'cedar',
			array(
				'state' => $this->start()['state'],
				'error' => 'access_denied',
			)
		);
		$this->assertStringContainsString( 'did not agree', $error->get_error_message() );
		$this->assertSame( $before, get_option( 'wp_connector_cedar' ) );
	}

	public function test_only_administrators_connect_the_site() {
		wp_set_current_user( self::$editor );
		$this->assertFalse( WP_Connector_Login::can_connect( 'cedar', 0 ) );
		$this->assertTrue( WP_Connector_Login::can_connect( 'cedar', self::$editor ) );
		$this->assertFalse( WP_Connector_Login::can_connect( 'cedar', self::$admin ) );

		WP_Connector_Registry::get_instance()->unregister( 'cedar' );
		$this->register( 'cedar', array( 'for_people' => false ) );
		$this->assertFalse( WP_Connector_Login::can_connect( 'cedar', self::$editor ) );
	}

	public function test_the_connection_of_a_person_is_only_for_this_person() {
		wp_set_current_user( self::$editor );
		$this->log_in( self::$editor );

		$this->assertSame( 'none', wp_get_connector_state( 'cedar' )['state'] );
		$this->assertSame( 'connected', wp_get_connector_state( 'cedar', self::$editor )['state'] );
		$answer = $this->get( self::$editor );
		$this->assertSame( array( 'Bearer access-1', true ), array( $answer['title'], $answer['is_personal'] ) );
		$this->assertSame( 'connector_not_connected', $this->get()->get_error_code() );
		$this->assertSame( 'connector_not_connected', $this->get( self::$admin )->get_error_code() );

		wp_set_current_user( self::$admin );
		$this->log_in();
		$this->assertSame( array( 'Bearer access-2', false ), array( $this->get()['title'], $this->get()['is_personal'] ) );
		$this->assertSame( 'Bearer access-2', $this->get( self::$admin )['title'] );
		$this->assertSame( 'Bearer access-1', $this->get( self::$editor )['title'] );
		// Nothing of it stays for what runs after that.
		$this->assertSame( 0, (int) ( $GLOBALS['wp_connector_owner'] ?? 0 ) );
	}

	public function test_a_token_is_replaced_before_it_ends_and_when_the_service_refuses_it() {
		$this->token_answer = array(
			'access_token'  => 'short',
			'expires_in'    => 30,
			'refresh_token' => 'refresh-short',
		);
		$this->log_in();
		$this->token_answer = null;
		$this->assertSame( 'Bearer access-3', $this->get()['title'] );
		$count = $this->count;
		$this->get();
		$this->assertSame( $count, $this->count );

		add_filter( 'pre_http_request', static fn( $response, $args ) => 'Bearer access-3' === ( $args['headers']['Authorization'] ?? '' ) ? array( 'response' => array( 'code' => 401 ) ) + $response : $response, 20, 2 );
		$this->assertSame( 'Bearer access-4', $this->get()['title'] );
		$this->assertSame( 'refresh-3', $this->requests[ count( $this->requests ) - 2 ][1]['body']['refresh_token'] );
	}

	public function test_another_request_that_already_got_the_next_token_is_noticed() {
		$this->log_in();
		$read = wp_json_encode(
			array(
				'access'  => 'from-the-other',
				'refresh' => 'r',
				'expires' => time() + 3600,
			)
		);
		// While this one waits for the lock.
		$write = static function ( $query ) use ( $read ) {
			if ( str_contains( $query, 'INSERT IGNORE' ) && str_contains( $query, 'wp_connector_login_cedar.lock' ) ) {
				$GLOBALS['wpdb']->update(
					$GLOBALS['wpdb']->options,
					array(
						'option_value' => serialize(
							array(
								'key'   => _wp_encrypt_secret( $read, 'connector_cedar' ),
								'home'  => _wp_get_connector_home(),
								'state' => 'connected',
							)
						),
					),
					array( 'option_name' => 'wp_connector_cedar' )
				);
			}
			return $query;
		};
		add_filter( 'query', $write );
		$count = $this->count;
		$this->assertSame( 'from-the-other', WP_Connector_Login::get_token( 'cedar', true ) );
		$this->assertSame( $count, $this->count );
	}

	public function test_a_login_that_ended_is_said_but_a_service_that_is_down_loses_nothing() {
		$this->log_in();
		$tokens = get_option( 'wp_connector_cedar' )['key'];
		add_filter( 'pre_http_request', static fn( $response, $args, $url ) => str_contains( $url, 'login.' ) ? new WP_Error( 'http_request_failed', 'x' ) : ( str_contains( $url, 'api.' ) ? array( 'response' => array( 'code' => 401 ) ) + $response : $response ), 20, 3 );
		$this->assertSame( 'connector_failed', $this->get()->get_error_code() );
		$this->assertSame( $tokens, get_option( 'wp_connector_cedar' )['key'] );
		$this->assertSame( 'connected', wp_get_connector_state( 'cedar' )['state'] );

		remove_all_filters( 'pre_http_request', 20 );
		$this->token_answer = array( 'error' => 'invalid_grant' );
		add_filter( 'pre_http_request', static fn( $response, $args, $url ) => str_contains( $url, 'api.' ) ? array( 'response' => array( 'code' => 401 ) ) + $response : $response, 20, 3 );
		$this->assertSame( 'connector_refused', $this->get()->get_error_code() );
		$this->assertStringContainsString( 'login at Cedar ended', wp_get_connector_state( 'cedar' )['reason'] );
	}

	public function test_a_copy_of_the_site_never_uses_the_token_of_the_other_one() {
		$this->log_in();
		$this->requests = array();
		update_option( 'home', 'https://staging.example.org' );

		$this->assertSame( 'paused', wp_get_connector_state( 'cedar' )['state'] );
		$this->assertWPError( $this->get() );
		$this->assertWPError( wp_check_connector( 'cedar' ) );
		// A plugin can also ask on its own.
		$this->assertWPError( wp_connector_request( 'cedar', 'doc' ) );
		wp_disconnect_connector( 'cedar' );
		$this->assertSame( array(), $this->requests );
	}

	public function test_disconnecting_ends_the_login_at_the_service() {
		$this->log_in();
		wp_disconnect_connector( 'cedar' );
		$last = end( $this->requests );
		$this->assertSame( array( 'https://login.cedar.example/revoke', 'refresh-1' ), array( $last[0], $last[1]['body']['token'] ) );
		$this->assertSame( 'none', wp_get_connector_state( 'cedar' )['state'] );

		$user = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $user );
		$this->log_in( $user );
		if ( is_multisite() ) {
			wpmu_delete_user( $user );
		} else {
			wp_delete_user( $user );
		}
		$this->assertSame( 'refresh-2', end( $this->requests )[1]['body']['token'] );
	}

	/** What the person agreed to was that the app works with this site. */
	public function test_an_app_does_not_get_what_only_the_person_can_open() {
		$this->log_in( self::$admin );
		$this->assertSame( self::$admin, _wp_get_person_for_connectors() );
		$GLOBALS['wp_rest_application_password_uuid'] = 'x';
		$person                                       = _wp_get_person_for_connectors();
		unset( $GLOBALS['wp_rest_application_password_uuid'] );
		$this->assertSame( 0, $person );

		$verify = static fn() => array(
			'issuer'   => 'https://login.example',
			'user_id'  => self::$admin,
			'resource' => wp_get_protected_resource_url( '/' ),
			'scopes'   => array( 'read' ),
		);
		update_option( 'connected_apps_enabled', 1 );
		$this->set_permalink_structure( '/%postname%/' );
		unset( $GLOBALS['wp_protected_resources'] );
		add_action( 'wp_protected_resources_init', static fn() => wp_register_protected_resource( '/', array( 'title' => 'Site' ) ) );
		add_filter( 'wp_protected_resource_authorization_servers', static fn() => array( 'https://login.example' ) );
		add_filter( 'wp_verify_access_token', $verify );
		$this->assertTrue( WP_Access_Token_Guard::authenticate( array( 'AUTHORIZATION' => 'Bearer x' ) ) );
		$person = _wp_get_person_for_connectors();
		WP_Access_Token_Guard::reset();
		unset( $GLOBALS['wp_protected_resources'] );
		$this->assertSame( 0, $person );
	}

	private function let_token_end( $owner ) {
		_wp_run_with_connector_owner(
			$owner,
			static function () {
				$tokens            = json_decode( _wp_get_connector_key( 'cedar' ), true );
				$tokens['expires'] = 1;
				_wp_update_connector_connection( 'cedar', array( 'key' => _wp_encrypt_secret( wp_json_encode( $tokens ), 'connector_' . _wp_get_connection_name( 'cedar' ) ) ) );
			}
		);
		$this->requests = array();
	}

	public function test_a_connection_that_ended_meanwhile_does_not_come_back() {
		$this->log_in( self::$admin );
		$this->let_token_end( self::$admin );
		$this->during = static fn( $url ) => wp_disconnect_connector( 'cedar', self::$admin );
		$this->assertWPError( $this->get( self::$admin ) );
		$this->assertSame( 'none', wp_get_connector_state( 'cedar', self::$admin )['state'] );
		// The token that came after that is not left open.
		$this->assertSame( 'refresh-2', end( $this->requests )[1]['body']['token'] );
	}

	public function test_a_new_login_meanwhile_stays() {
		$this->log_in();
		$this->let_token_end( 0 );
		$new          = '';
		$this->during = function () use ( &$new ) {
			$this->log_in();
			$new = _wp_get_connector_token( 'cedar' );
		};
		$this->assertWPError( $this->get() );
		$this->assertSame( $new, _wp_get_connector_token( 'cedar' ) );
		$this->assertSame( 'connected', wp_get_connector_state( 'cedar' )['state'] );
	}

	/** The other request has its own memory, so this one only sees it in the database. */
	public function test_an_answer_that_comes_late_does_not_bring_a_connection_back() {
		global $wpdb;
		$this->log_in();
		$this->during = static fn() => $wpdb->delete( $wpdb->options, array( 'option_name' => 'wp_connector_cedar' ) );
		wp_check_connector( 'cedar' );
		wp_cache_delete( 'wp_connector_cedar', 'options' );
		$this->assertSame( 'none', wp_get_connector_state( 'cedar' )['state'] );
	}

	public function test_a_login_with_another_account_ends_the_first_one() {
		$this->log_in();
		$this->requests = array();
		$this->log_in();
		// Many services would end both.
		$this->assertStringNotContainsString( '/revoke', wp_json_encode( array_column( $this->requests, 0 ), JSON_UNESCAPED_SLASHES ) );
		$this->account = 'Ben';
		$this->log_in();
		$last = end( $this->requests );
		$this->assertSame( array( 'https://login.cedar.example/revoke', 'refresh-2' ), array( $last[0], $last[1]['body']['token'] ) );
		$this->assertSame( 'Ben', wp_get_connector_state( 'cedar' )['account'] );
	}

	public function test_a_login_that_does_not_work_keeps_the_one_that_does() {
		$this->log_in();
		$query  = $this->start();
		$refuse = static fn( $response, $args, $url ) => str_ends_with( $url, '/me' ) ? array(
			'headers'  => array(),
			'body'     => '',
			'response' => array(
				'code'    => 403,
				'message' => '',
			),
			'cookies'  => array(),
		) : $response;
		add_filter( 'pre_http_request', $refuse, 20, 3 );
		$answer = array(
			'state' => $query['state'],
			'code'  => 'code',
		);
		$this->assertWPError( WP_Connector_Login::finish( 'cedar', $answer ) );
		$this->assertSame( 'connected', wp_get_connector_state( 'cedar' )['state'] );
		$this->assertSame( 'access-1', _wp_get_connector_token( 'cedar' ) );
	}

	public function test_another_language_is_no_copy() {
		$this->log_in();
		add_filter( 'home_url', static fn( $url, $path ) => get_option( 'home' ) . '/de' . $path, 10, 2 );
		$this->assertSame( 'connected', wp_get_connector_state( 'cedar' )['state'] );
	}

	public function test_the_app_of_one_service_is_not_the_connection_of_another_one() {
		$this->register( 'app_cedar' );
		try {
			$this->assertSame( 'none', wp_get_connector_state( 'app_cedar' )['state'] );
			wp_disconnect_connector( 'app_cedar' );
			$this->assertSame( 'app', WP_Connector_Login::get_app( 'cedar' )['id'] );
		} finally {
			WP_Connector_Registry::get_instance()->unregister( 'app_cedar' );
		}
	}

	public function test_an_odd_answer_of_the_service_is_an_error() {
		$this->token_answer = array(
			'access_token' => 'x',
			'token_type'   => array( 'bearer' ),
		);
		$query              = $this->start();
		$answer             = array(
			'state' => $query['state'],
			'code'  => 'code',
		);
		$this->assertWPError( WP_Connector_Login::finish( 'cedar', $answer ) );
	}

	public function test_a_wrong_app_is_said() {
		$this->token_answer = array( 'error' => 'invalid_client' );
		$error              = WP_Connector_Login::finish(
			'cedar',
			array(
				'state' => $this->start()['state'],
				'code'  => 'code',
			)
		);
		$this->assertStringContainsString( 'does not know the app', $error->get_error_message() );
		$this->assertSame( 'none', wp_get_connector_state( 'cedar' )['state'] );
		$this->assertSame(
			'connector_no_app',
			( static function () {
				WP_Connector_Login::save_app( 'cedar', '', '' );
				return WP_Connector_Login::start( 'cedar', 0 );
			} )()->get_error_code()
		);
	}

	/**
	 * @expectedIncorrectUsage WP_Connector_Registry::prepare_service
	 */
	public function test_a_login_needs_encrypted_addresses() {
		WP_Connector_Registry::get_instance()->unregister( 'other' );
		$this->assertNull( $this->register( 'other', array( 'token_url' => 'http://login.other.example/token' ) ) );
		$this->assertNull( $this->register( 'other', array( 'authorize_url' => 'http://localhost.evil.example/' ) ) );
	}
}
