<?php

/**
 * Tests from the security review of what connects runs and access tokens. Each one asserts the safe behavior.
 *
 * @group runs
 * @group oauth
 *
 * @covers ::_wp_register_default_run_limits
 * @covers WP_Run_Owner
 * @covers WP_Run_Worker
 */
class Runs_SecurityReviewToken_Test extends WP_UnitTestCase {

	private static int $admin;

	/**
	 * The connection of the last token.
	 *
	 * @var int|string
	 */
	private $connection;

	/**
	 * What each slice was allowed to do.
	 */
	private array $slices = array();

	/** The limits of WordPress, which some tests replace. */
	private array $limits;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin = $factory->user->create( array( 'role' => 'administrator' ) );
	}

	public function set_up() {
		parent::set_up();
		$this->limits = ( new ReflectionProperty( WP_Run_Owner::class, 'limits' ) )->getValue();
		update_option( 'home', 'https://example.org' );
		update_option( 'connected_apps_enabled', 1 );
		$this->set_permalink_structure( '/%postname%/' );
		unset( $GLOBALS['wp_protected_resources'] );
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'no', 'timed out' ) );
		wp_register_run_type(
			'test/token',
			array(
				'show_in_rest'        => true,
				'permission_callback' => static fn() => current_user_can( 'edit_posts' ),
				'callback'            => function ( WP_Run $run ) {
					$token          = wp_get_current_access_token();
					$this->slices[] = array(
						'user'       => get_current_user_id(),
						'content'    => current_user_can( 'edit_posts' ),
						'settings'   => current_user_can( 'manage_options' ),
						'scopes'     => $token['scopes'] ?? null,
						'connection' => $token['connection'] ?? null,
					);
					if ( count( $this->slices ) < 3 ) {
						$run->append( 'text', 'x' );
						$run->pause();
					}
					return true;
				},
			)
		);
	}

	public function tear_down() {
		$this->end_request();
		( new ReflectionProperty( WP_Run_Owner::class, 'limits' ) )->setValue( null, $this->limits );
		wp_unregister_run_type( 'test/token' );
		wp_unregister_run_type( 'test/own' );
		unset( $GLOBALS['wp_protected_resources'] );
		parent::tear_down();
	}

	private function end_request(): void {
		WP_Access_Token_Guard::reset();
		wp_set_current_user( 0 );
	}

	/**
	 * Starts a request of a new app with these scopes.
	 */
	private function connect( array $scopes ): string {
		$client   = 'app-' . wp_rand();
		$verifier = str_repeat( 'a', 43 );
		$code     = WP_Connected_Apps::create_code(
			self::$admin,
			array(
				'client'       => array(
					'id'   => $client,
					'name' => 'App',
					'host' => '',
				),
				'redirect_uri' => 'https://app.example.com/',
				'challenge'    => rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ),
				'resource'     => 'https://example.org/wp-json/',
				'scopes'       => $scopes,
			)
		);
		$tokens   = WP_Connected_Apps::exchange_code( $code, $client, 'https://app.example.com/', $verifier, '' );
		$this->assertIsArray( $tokens );
		$this->use_token( $tokens['access_token'] );
		$this->connection = wp_get_current_access_token()['connection'];
		return $tokens['access_token'];
	}

	private function use_token( string $token ): void {
		$this->end_request();
		$this->assertTrue( WP_Access_Token_Guard::authenticate( array( 'AUTHORIZATION' => "Bearer $token" ) ) );
	}

	/**
	 * Works on it in a request without a token, such as one of the site to itself.
	 */
	private function work_later( WP_Run $run ): void {
		$this->end_request();
		WP_Run_Worker::work( $run->id, 5 );
		$run->refresh();
	}


	/** What the current code may do. */
	private static function rights(): array {
		$token = wp_get_current_access_token();
		return array( get_current_user_id(), current_user_can( 'edit_posts' ), current_user_can( 'manage_options' ), current_user_can( 'unfiltered_html' ), $token['scopes'] ?? null, $token['connection'] ?? null );
	}

	private function register( callable $callback, array $args = array() ): void {
		wp_register_run_type(
			'test/own',
			$args + array(
				'show_in_rest'        => true,
				'permission_callback' => static fn() => current_user_can( 'edit_posts' ),
				'callback'            => $callback,
			)
		);
	}

	private function limits_of( WP_Run $run ): array {
		return $run->get_origin()['limits'];
	}

	/* The registration. */

	/** A plugin copies the example from the documentation of wp_register_run_limit(), which has the same name. */
	public function test_the_example_of_the_documentation_does_not_remove_the_limit() {
		add_filter( 'doing_it_wrong_trigger_error', '__return_false' );
		remove_action( 'doing_it_wrong_run', array( $this, 'doing_it_wrong_run' ) );
		wp_register_run_limit(
			'access-token',
			array(
				// The plugin has its own tokens, and this request has none of them.
				'get'   => static fn() => null ?? 'none',
				'apply' => static fn( array $claims, callable $work ) => $work(),
			)
		);
		$this->connect( array( 'read', 'write' ) );
		$run = wp_start_run( 'test/token' );
		if ( $run instanceof WP_Run ) {
			$this->work_later( $run );
		}
		$this->assertFalse( $this->slices[0]['settings'] ?? false, 'The app may not manage the site.' );
	}

	public function test_no_run_starts_without_the_registration() {
		WP_Run_Owner::unregister_limit( 'access-token' );
		$this->connect( array( 'read', 'write' ) );
		$run = wp_start_run( 'test/token' );
		if ( $run instanceof WP_Run ) {
			$this->work_later( $run );
		}
		$this->assertFalse( $this->slices[0]['settings'] ?? false, 'The app may not manage the site.' );
	}

	/** Registered at the start, and gone later. */
	public function test_registration_that_goes_away_ends_the_run() {
		$this->connect( array( 'read', 'write' ) );
		$run = wp_start_run( 'test/token' );
		WP_Run_Owner::unregister_limit( 'access-token' );
		$this->work_later( $run );
		$this->assertSame( 'failed', $run->state );
		$this->assertSame( array(), $this->slices );
	}

	/* The table. */

	public function data_changed() {
		return array(
			'more scopes'        => array( static fn( $c ) => array( 'scopes' => array( 'read', 'write', 'manage' ) ) + $c ),
			'other user as text' => array( static fn( $c ) => array( 'user_id' => (string) $c['user_id'] ) + $c ),
			'scopes as text'     => array( static fn( $c ) => array( 'scopes' => 'read write manage' ) + $c ),
			'no issuer'          => array( static fn( $c ) => array( 'issuer' => null ) + $c ),
			'other resource'     => array( static fn( $c ) => array( 'resource' => 'https://example.org/wp-json/wp/v2/posts' ) + $c ),
			'other client'       => array( static fn( $c ) => array( 'client' => 'x' ) + $c ),
			'connection as text' => array( static fn( $c ) => array( 'connection' => (string) $c['connection'] ) + $c ),
			'true'               => array( static fn() => true ),
			'list'               => array( static fn() => array( 'none' ) ),
		);
	}

	/** Never more than the connection has, whatever is in the table. @dataProvider data_changed */
	public function test_changed_claims_never_give_more( callable $change ) {
		$this->connect( array( 'read', 'write' ) );
		$run     = wp_start_run( 'test/token' );
		$context = json_decode( WP_Run_Store::get( $run->id )['context'], true );
		$context['origin']['limits']['access-token'] = $change( $context['origin']['limits']['access-token'] );
		WP_Run_Store::set_context( $run->id, wp_json_encode( $context ) );
		$this->work_later( $run );
		foreach ( $this->slices as $slice ) {
			$this->assertFalse( $slice['settings'] );
			$this->assertSame( array( 'read', 'write' ), $slice['scopes'] );
		}
		$this->assertContains( $run->state, array( 'failed', 'running' ) );
	}

	/** The connection has fewer scopes today, or another server says that it has more. */
	public function test_scopes_of_today() {
		$now = array( 'read' );
		add_filter(
			'wp_verify_access_token_connection',
			static function ( $claims ) use ( &$now ) {
				return array( 'scopes' => $now ) + $claims;
			},
			99
		);
		$this->connect( array( 'read', 'write' ) );
		$run = wp_start_run( 'test/token' );
		$this->end_request();
		$seen = array();
		foreach ( array( array( 'read', 'write', 'manage' ), array( 'read' ), array(), array( 'manage' ) ) as $now ) {
			$rights = WP_Run_Owner::run_as( $run, static fn() => array( current_user_can( 'publish_posts' ), current_user_can( 'manage_options' ), wp_get_current_access_token()['scopes'] ) );
			$seen[] = is_wp_error( $rights ) ? 'error' : $rights;
		}
		$this->assertSame( array( array( true, false, array( 'read', 'write' ) ), array( false, false, array( 'read' ) ), array( false, false, array() ), array( false, false, array() ) ), $seen );
	}

	/** The access token has expired and the app has a new one. */
	public function test_expired_and_refreshed_tokens() {
		global $wpdb;
		$token                  = $this->connect( array( 'read', 'write' ) );
		$run                    = wp_start_run( 'test/token' );
		$row                    = json_decode( $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM $wpdb->usermeta WHERE umeta_id = %d", $this->connection ) ), true );
		$row['access']['until'] = time() - 10;
		$wpdb->update( $wpdb->usermeta, array( 'meta_value' => wp_json_encode( $row, JSON_UNESCAPED_SLASHES ) ), array( 'umeta_id' => $this->connection ) );
		$this->end_request();
		$this->assertWPError( WP_Access_Token_Guard::authenticate( array( 'AUTHORIZATION' => "Bearer $token" ) ) );
		$this->work_later( $run );
		$this->assertCount( 1, $this->slices );
		$this->assertFalse( $this->slices[0]['settings'] );

		// The connection itself gets too old.
		$row['expires'] = time() - 10;
		$wpdb->update( $wpdb->usermeta, array( 'meta_value' => wp_json_encode( $row, JSON_UNESCAPED_SLASHES ) ), array( 'umeta_id' => $this->connection ) );
		$this->work_later( $run );
		$this->assertSame( 'failed', $run->state );
		$this->assertCount( 1, $this->slices );
	}

	/* Answers, and other apps. */

	public function test_answer_of_the_person_does_not_give_more_rights() {
		$seen = array();
		$this->register(
			static function ( WP_Run $run ) use ( &$seen ) {
				$seen[] = self::rights();
				$run->ask( 'go', array( 'message' => 'Go on?' ) );
				$seen[] = self::rights();
				return true;
			}
		);
		$this->connect( array( 'read', 'write' ) );
		$run = wp_start_run( 'test/own' );
		$this->work_later( $run );
		$this->assertSame( 'waiting', $run->state );

		// The administrator, in the browser, and the work in the same request.
		wp_set_current_user( self::$admin );
		$run = wp_get_run( $run->id );
		$this->assertTrue( $run->answer( 'go', true ) );
		wp_work_on_run( $run );
		$this->assertSame( 'completed', $run->state );
		foreach ( $seen as $rights ) {
			$this->assertSame( array( self::$admin, true, false, false, array( 'read', 'write' ), $this->connection ), $rights );
		}
		$this->assertTrue( current_user_can( 'manage_options' ), 'And the person has theirs back.' );
		$this->assertNull( wp_get_current_access_token() );
	}

	/** The question after a logout puts the session of the person into the run. */
	public function test_question_after_a_new_password_keeps_the_limit() {
		$this->connect( array( 'read', 'write' ) );
		$run    = wp_start_run( 'test/token' );
		$before = $this->limits_of( $run );
		$this->end_request();
		update_user_meta( self::$admin, WP_Run_Owner::PASSWORD_META, microtime( true ) + 1 );
		$this->work_later( $run );
		$this->assertSame( 'waiting', $run->state );
		$token = WP_Session_Tokens::get_instance( self::$admin )->create( time() + 1000 );
		wp_set_current_user( self::$admin );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( self::$admin, time() + 1000, 'logged_in', $token );
		$answer                      = $run->answer( array_key_first( $run->get_questions() ), true );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		$this->assertTrue( $answer );
		$this->assertSame( $before, $this->limits_of( $run ) );
	}

	public function data_apps() {
		return array(
			'fewer scopes' => array( array( 'read', 'write', 'manage' ), array( 'read' ) ),
			'more scopes'  => array( array( 'read' ), array( 'read', 'write', 'manage' ) ),
			'same scopes'  => array( array( 'read', 'write' ), array( 'read', 'write' ) ),
		);
	}

	/** Every way to touch the run of another connection, through the REST API. @dataProvider data_apps */
	public function test_another_app_can_not_touch_it( array $first, array $second ) {
		do_action( 'rest_api_init', rest_get_server() );
		$this->register( static fn( WP_Run $run ) => $run->ask( 'go', array( 'message' => 'Go on?' ) ), array( 'permission_callback' => '__return_true' ) );
		$this->connect( $first );
		$run = wp_start_run( 'test/own', 'secret', array( 'key' => 'daily' ) );
		$this->work_later( $run );
		$this->assertSame( 'waiting', $run->state );

		$this->connect( $second );
		$this->assertNull( wp_get_run( $run->id ) );
		$this->assertWPError( $run->answer( 'go', true ) );
		$this->assertWPError( $run->cancel() );
		$this->assertFalse( WP_Run_Worker::work( $run->id, 5 ) );
		$this->assertWPError( wp_start_run( 'test/own', 'x', array( 'key' => 'daily' ) ) );
		foreach ( array( array( 'GET', '' ), array( 'DELETE', '' ), array( 'POST', '/answer' ), array( 'POST', '/stream' ) ) as list( $method, $path ) ) {
			$request = new WP_REST_Request( $method, "/wp/v2/runs/$run->id$path" );
			$request->set_body_params(
				array(
					'question' => 'go',
					'answer'   => true,
				)
			);
			$response = rest_get_server()->dispatch( $request );
			$this->assertContains( $response->get_status(), array( 403, 404 ), "$method $path" );
			$this->assertStringNotContainsString( 'secret', wp_json_encode( $response->get_data() ) );
		}
		foreach ( array( false, true ) as $all ) {
			$request = new WP_REST_Request( 'GET', '/wp/v2/runs' );
			$request->set_query_params( array( 'all' => $all ) );
			$this->assertStringNotContainsString( $run->id, wp_json_encode( rest_get_server()->dispatch( $request )->get_data() ) );
		}
		$run->refresh();
		$this->assertSame( 'waiting', $run->state );
	}

	/** The database can give the ID of a deleted connection to a new one: MySQL 5.7 after a restart, or after a backup. */
	public function test_same_number_of_another_app() {
		$this->connect( array( 'read' ) );
		$claims  = wp_get_current_access_token();
		$is_same = $this->limits['access-token']['is_same'];
		$this->assertTrue( $is_same( $claims, $claims ) );
		$this->assertFalse( $is_same( array( 'client' => 'another' ) + $claims, $claims ) );
	}

	public function test_odd_claims_are_not_the_same() {
		$this->connect( array( 'read', 'write' ) );
		$claims  = wp_get_current_access_token();
		$is_same = $this->limits['access-token']['is_same'];
		foreach ( array( 'issuer', 'user_id', 'resource', 'connection', 'scopes' ) as $name ) {
			foreach ( array( null, '', 0, array() ) as $value ) {
				$this->assertFalse( $is_same( array( $name => $value ) + $claims, array( $name => $value ) + $claims ), $name );
				if ( 'scopes' !== $name || is_array( $value ) || null === $value ) {
					$this->assertFalse( $is_same( $claims, array( $name => $value ) + $claims ), $name );
				}
			}
		}
		$this->assertFalse( $is_same( array(), array() ) );
	}

	/** One damaged row must not break the list of an app. */
	public function test_damaged_scopes_do_not_break_the_list() {
		$this->connect( array( 'read', 'write' ) );
		$run     = wp_start_run( 'test/token' );
		$context = json_decode( WP_Run_Store::get( $run->id )['context'], true );
		$context['origin']['limits']['access-token']['scopes'] = 'read';
		WP_Run_Store::set_context( $run->id, wp_json_encode( $context ) );
		try {
			$this->assertNull( wp_get_run( $run->id ) );
		} catch ( TypeError $error ) {
			$this->fail( $error->getMessage() );
		}
	}

	/* A run in a run. */

	public function test_run_in_a_run() {
		$seen  = array();
		$child = null;
		wp_register_run_type(
			'test/child',
			array(
				'permission_callback' => '__return_true',
				'callback'            => static function () use ( &$seen ) {
					$seen['child'] = self::rights();
					return true;
				},
			)
		);
		$this->register(
			static function ( WP_Run $run ) use ( &$seen, &$child ) {
				$child = $run->step( 'start', static fn() => wp_start_run( 'test/child' )->id );
				// In the same slice, and the rights of the parent are the same after it.
				wp_work_on_run( new WP_Run( WP_Run_Store::get( $child ) ) );
				$seen['parent'] = self::rights();
				return $child;
			}
		);
		add_filter( 'wp_max_runs', static fn() => 5 );
		$this->connect( array( 'read', 'write' ) );
		$run = wp_start_run( 'test/own' );
		$this->work_later( $run );
		$expected = array( self::$admin, true, false, false, array( 'read', 'write' ), $this->connection );
		$child    = new WP_Run( WP_Run_Store::get( $child ) );
		$this->assertSame( $this->limits_of( $run ), $this->limits_of( $child ) );
		if ( ! isset( $seen['child'] ) ) {
			$this->work_later( $child );
		}
		wp_unregister_run_type( 'test/child' );
		$this->assertSame(
			array(
				'child'  => $expected,
				'parent' => $expected,
			),
			array(
				'child'  => $seen['child'],
				'parent' => $seen['parent'],
			)
		);
	}

	/** A slice that changes the user before it starts something. */
	public function test_child_of_another_user_gets_no_rights() {
		$other = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$child = null;
		$this->register(
			static function ( WP_Run $run ) use ( &$child, $other ) {
				wp_set_current_user( $other );
				$child = wp_start_run( 'test/token' );
				return true;
			}
		);
		$this->connect( array( 'read', 'write' ) );
		$run = wp_start_run( 'test/own' );
		$this->work_later( $run );
		$this->assertInstanceOf( WP_Run::class, $child );
		$this->work_later( $child );
		$this->assertSame( 'failed', $child->state );
		$this->assertSame( array(), $this->slices );
	}

	/** WP-Cron, and a visitor whose request looks after the runs. */
	public function test_cron_and_visitors() {
		$this->connect( array( 'read', 'write' ) );
		$run = wp_start_run( 'test/token' );
		$this->end_request();
		add_filter( 'wp_doing_cron', '__return_true' );
		WP_Run_Worker::continue_runs();
		$this->assertCount( 1, $this->slices );
		$this->assertFalse( $this->slices[0]['settings'] );
		$this->assertNull( wp_get_current_access_token() );
		$this->assertSame( 0, get_current_user_id() );
	}

	/** The request of an app, whose end looks after the run that the person started. */
	public function test_app_does_not_work_for_the_person_with_its_limits() {
		wp_set_current_user( self::$admin );
		$run = wp_start_run( 'test/token' );
		$this->connect( array( 'read' ) );
		WP_Run_Worker::continue_runs();
		$run->refresh();
		$this->assertSame( array(), $this->slices );
		$this->assertSame( 'queued', $run->state );
	}

	/** While an app is there, something checks all runs of the user. */
	public function test_app_does_not_end_the_run_of_the_person() {
		$this->register( '__return_true', array( 'permission_callback' => static fn() => current_user_can( 'publish_posts' ) ) );
		wp_set_current_user( self::$admin );
		$run = wp_start_run( 'test/own' );
		$this->connect( array( 'read' ) );
		// What an update of the roles, of sessions or of application passwords does, or a disconnected app.
		WP_Connected_Apps::end( $this->connection );
		$run->refresh();
		$this->assertSame( 'queued', $run->state );
	}

	/* Disconnecting in the middle. */

	private function write_in_two_steps( callable $between ): array {
		$log = array();
		$this->register(
			static function ( WP_Run $run ) use ( &$log, $between ) {
				$run->step(
					'one',
					static function () use ( &$log, $between ) {
						$between();
						$log[] = 'one:' . ( is_int( wp_insert_post( array( 'post_title' => 'one' ) ) ) && current_user_can( 'edit_posts' ) ? 'written' : 'no' );
					}
				);
				$run->step(
					'two',
					static function () use ( &$log ) {
						$log[] = 'two';
					}
				);
				return 'done';
			}
		);
		$this->connect( array( 'read', 'write' ) );
		$run = wp_start_run( 'test/own' );
		$this->work_later( $run );
		return array( $log, $run );
	}

	public function test_no_step_starts_after_disconnecting() {
		list( $log, $run ) = $this->write_in_two_steps( fn() => WP_Connected_Apps::end( $this->connection ) );
		$this->assertNotContains( 'two', $log );
		$this->assertSame( 'failed', $run->state );
		// The step that runs already goes on to its end. This documents it.
		$this->assertSame( array( 'one:written' ), $log );
	}

	/** The switch for all apps. */
	public function test_no_step_starts_after_the_switch_is_off() {
		list( $log ) = $this->write_in_two_steps( static fn() => update_option( 'connected_apps_enabled', 0 ) );
		$this->assertNotContains( 'two', $log );
	}

	/** Turning apps on again does not bring back what somebody has stopped in an emergency. */
	public function test_runs_of_apps_end_at_once_with_the_switch() {
		wp_set_current_user( self::$admin );
		$browser = wp_start_run( 'test/token' );
		$this->connect( array( 'read', 'write' ) );
		$app = wp_start_run( 'test/token' );
		$this->end_request();
		update_option( 'connected_apps_enabled', 0 );
		update_option( 'connected_apps_enabled', 1 );
		$app->refresh();
		$browser->refresh();
		$this->assertSame( array( 'failed', 'queued' ), array( $app->state, $browser->state ) );
	}

	/** Another person takes the user out of the site. */
	public function test_no_step_starts_after_the_role_is_gone() {
		list( $log ) = $this->write_in_two_steps( static fn() => get_userdata( self::$admin )->set_role( '' ) );
		$this->assertNotContains( 'two', $log );
	}

	/** The result of a slice that ends after that is not stored. */
	public function test_result_after_disconnecting_is_lost() {
		$this->register(
			function () {
				WP_Connected_Apps::end( $this->connection );
				return 'result';
			}
		);
		$this->connect( array( 'read', 'write' ) );
		$run = wp_start_run( 'test/own' );
		$this->work_later( $run );
		$this->assertSame( 'failed', $run->state );
		$this->assertWPError( $run->result );
	}

	/** A plugin disconnects on `init`, for example with a new password, before others have registered their limits. */
	public function test_disconnecting_on_init_does_not_end_runs_of_the_person() {
		wp_register_run_limit(
			'plugin/limit',
			array(
				'get'   => static fn() => array( 'x' => 1 ),
				'apply' => static fn( $data, $work ) => $work(),
			)
		);
		wp_set_current_user( self::$admin );
		$run = wp_start_run( 'test/token' );
		WP_Run_Owner::unregister_limit( 'plugin/limit' );
		$this->connect( array( 'read' ) );
		$this->end_request();
		$done = $GLOBALS['wp_actions']['init'];
		unset( $GLOBALS['wp_actions']['init'] );
		WP_Connected_Apps::end( $this->connection );
		$GLOBALS['wp_actions']['init'] = $done;
		$run->refresh();
		$this->assertSame( 'queued', $run->state );
	}

	/* A network. */

	public function test_run_on_another_site_gets_no_rights() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped();
		}
		$site = self::factory()->blog->create( array( 'user_id' => self::$admin ) );
		$this->connect( array( 'read', 'write' ) );
		switch_to_blog( $site );
		update_option( 'connected_apps_enabled', 1 );
		$run = wp_start_run( 'test/token' );
		if ( $run instanceof WP_Run ) {
			$this->work_later( $run );
			$this->assertSame( 'failed', $run->state );
		}
		restore_current_blog();
		$this->assertSame( array(), $this->slices );
	}

	/** A slice goes to another site. */
	public function test_slice_on_another_site_has_the_limit() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped();
		}
		$site = self::factory()->blog->create( array( 'user_id' => self::$admin ) );
		$seen = null;
		$this->register(
			static function () use ( $site, &$seen ) {
				switch_to_blog( $site );
				$seen = self::rights();
				restore_current_blog();
				return true;
			}
		);
		$this->connect( array( 'read', 'write' ) );
		$run = wp_start_run( 'test/own' );
		$this->work_later( $run );
		$this->assertSame( array( true, false, false ), array_slice( $seen, 1, 3 ) );
	}
}
