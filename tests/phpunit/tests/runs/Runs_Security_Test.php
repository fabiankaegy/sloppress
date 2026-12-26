<?php

/**
 * Tests that nobody can misuse runs: apps with few rights, other people, damaged data, and PHP that ends in the middle.
 *
 * They come from a security review. Each one asserts the safe behavior.
 *
 * @group runs
 *
 * @covers WP_Run
 * @covers WP_Run_Owner
 * @covers WP_Run_Store
 * @covers WP_Run_Worker
 */
class Runs_Security_Test extends WP_UnitTestCase {
	private array $callbacks = array();
	private int $owner;
	private ?array $app = null;
	private $error_log;

	public function set_up() {
		parent::set_up();
		$this->error_log = ini_set( 'error_log', '/dev/null' );
		$this->owner     = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $this->owner );
		wp_register_run_type(
			'test/work',
			array(
				'callback'            => fn( WP_Run $run ) => call_user_func( $this->callbacks[ $run->id ], $run ),
				'permission_callback' => static fn() => current_user_can( 'edit_posts' ),
				'show_in_rest'        => true,
			)
		);
		add_filter( 'pre_http_request', static fn( $r ) => false === $r ? new WP_Error( 'no', 'timed out' ) : $r );
		wp_register_run_limit(
			'app',
			array(
				'get'   => fn() => $this->app ?? 'none',
				'apply' => function ( array $claims, callable $work ) {
					$before    = $this->app;
					$this->app = $claims;
					try {
						return $work();
					} finally {
						$this->app = $before;
					}
				},
			)
		);
	}

	public function tear_down() {
		ini_set( 'error_log', $this->error_log );
		wp_unregister_run_type( 'test/work' );
		WP_Run_Owner::unregister_limit( 'app' );
		WP_Run_Owner::unregister_limit( 'late' );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ], $_POST['run'], $_POST['ticket'] );
		if ( is_multisite() ) {
			while ( ms_is_switched() ) {
				restore_current_blog();
			}
		}
		parent::tear_down();
	}

	private function start( callable $callback, $input = null, array $args = array() ): WP_Run {
		$run = wp_start_run( 'test/work', $input, $args );
		$this->assertInstanceOf( WP_Run::class, $run );
		$this->callbacks[ $run->id ] = $callback;
		return $run;
	}

	private function rest( string $method, string $route, array $params = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, "/wp/v2/runs$route" );
		foreach ( $params as $name => $value ) {
			$request->set_param( $name, $value );
		}
		return rest_do_request( $request );
	}

	private function log_in(): string {
		$token                       = WP_Session_Tokens::get_instance( $this->owner )->create( time() + HOUR_IN_SECONDS );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $this->owner, time() + HOUR_IN_SECONDS, 'logged_in', $token );
		return $token;
	}

	/**
	 * Returns the messages of a stream.
	 */
	private function get_stream( WP_Run $run ): array {
		$controller = new WP_REST_Runs_Controller();
		$follow     = new ReflectionMethod( $controller, 'follow' );
		if ( PHP_VERSION_ID < 80100 ) {
			$follow->setAccessible( true );
		}
		$messages = array();
		$follow->invoke(
			$controller,
			$run,
			0,
			'',
			static function ( ?array $message ) use ( &$messages ) {
				$messages[] = $message;
			}
		);
		return $messages;
	}

	private function die_now( WP_Run $run ): void {
		global $wpdb;
		WP_Run_Store::claim( $run->id, 'dead-' . wp_rand() );
		WP_Run_Store::let_go( $run->id );
		$wpdb->query( "UPDATE $wpdb->runs SET worker_until = 1 WHERE worker <> ''" );
	}

	/** An app with fewer rights answers a question of a run that has all rights of the user. */
	public function test_app_with_limits_steers_a_run_without_limits() {
		$this->log_in();
		$did = null;
		$run = $this->start(
			function ( WP_Run $run ) use ( &$did ) {
				$answer = $run->ask( 'what', array( 'message' => 'Which post should I delete?' ) );
				$did    = array( $answer, $this->app );
				return true;
			}
		);
		wp_work_on_run( $run );
		$this->app = array( 'read' );
		$this->assertFalse( WP_Run_Owner::can_work( $run ) );
		$response  = $this->rest(
			'POST',
			"/$run->id/answer",
			array(
				'question' => 'what',
				'answer'   => 'all of them',
			)
		);
		$this->app = null;
		wp_work_on_run( $run );
		$this->assertNotSame( array( 'all of them', null ), $did, 'The answer of the app was used with all rights, status ' . $response->get_status() );
	}

	/** An app that can not work on a run does not keep everybody else from doing it, and does not stop the queue. */
	public function test_app_that_can_not_work_blocks_the_queue() {
		$run = $this->start(
			static function ( WP_Run $run ) {
				$run->append( 'text' );
				$run->pause();
			}
		);
		wp_work_on_run( $run );
		$this->assertSame( 'running', $run->state );
		$this->assertNotNull( WP_Run_Store::get_next() );
		$this->app = array( 'read' );
		$this->get_stream( $run );
		$this->app = null;
		$this->assertNotNull( WP_Run_Store::get_next(), 'Nobody works on anything while the app asks again every few seconds' );
	}

	/** PHP dies each time outside of a step. */
	public function test_run_that_always_kills_php_ends() {
		$run  = $this->start( static fn() => true );
		$next = $this->start( static fn() => true );
		for ( $i = 0; $i < WP_Run_Worker::MAX_DEATHS; $i++ ) {
			$this->die_now( $run );
		}
		wp_work_on_run( $run );
		$this->assertSame( 'failed', $run->state );
		$this->assertSame( 'run_dies', $run->result->get_error_code() );
		$this->assertSame( $next->id, WP_Run_Store::get_next() );
	}

	/** Deaths at different places are no reason to give up. */
	public function test_run_with_progress_between_deaths_goes_on() {
		$run = $this->start( static fn() => true );
		for ( $i = 0; $i < 8; $i++ ) {
			$this->die_now( $run );
			WP_Run_Store::append( $run->id, 'text', $i );
		}
		$this->assertSame( 'completed', wp_work_on_run( $run )->state );
	}

	/** A limit that was registered after the start. */
	public function test_limit_that_the_origin_does_not_name() {
		$calls = 0;
		$run   = $this->start(
			static function () use ( &$calls ) {
				++$calls;
			}
		);
		wp_register_run_limit(
			'late',
			array(
				'get'   => static fn() => 'none',
				'apply' => static fn() => new WP_Error( 'x' ),
			)
		);
		wp_work_on_run( $run );
		$this->assertSame( 0, $calls );
	}

	public function data_damaged() {
		return array(
			'limits are empty'        => array( '{"origin":{"kind":"browser","limits":{}}}' ),
			'password without its ID' => array( '{"origin":{"kind":"password","limits":{"app":"none"}}}' ),
			'browser without session' => array( '{"origin":{"kind":"browser","limits":{"app":"none"}}}' ),
			'unknown kind'            => array( '{"origin":{"kind":"x","limits":{"app":"none"}}}' ),
		);
	}

	/** @dataProvider data_damaged */
	public function test_damaged_origin( $context ) {
		$calls = 0;
		$run   = $this->start(
			static function () use ( &$calls ) {
				++$calls;
			}
		);
		WP_Run_Store::set_context( $run->id, $context );
		wp_work_on_run( $run );
		$this->assertSame( 0, $calls );
	}

	/** Two requests ask the site at the same moment. */
	public function test_second_ticket_turns_loopback_off() {
		$run = $this->start( static fn() => true );
		add_filter(
			'pre_http_request',
			static function ( $r, $args ) {
				// Another request creates its ticket before this one arrives.
				WP_Run_Store::create_ticket( $args['body']['run'] );
				$is_good = WP_Run_Store::use_ticket( $args['body']['run'], $args['body']['ticket'] );
				return array(
					'headers'  => array(),
					'body'     => '0',
					'response' => array(
						'code'    => $is_good ? 202 : 409,
						'message' => '',
					),
					'cookies'  => array(),
				);
			},
			5,
			2
		);
		WP_Run_Worker::expect();
		$this->assertTrue( WP_Run_Worker::has_loopback(), 'Off for the whole site, for an hour' );
	}

	/** What a step returns is for the callback. */
	public function test_step_results_are_in_the_answer() {
		$run = $this->start(
			static function ( WP_Run $run ) {
				$run->step( 'get-key', static fn() => array( 'api_key' => 'SECRET' ) );
				return true;
			}
		);
		wp_work_on_run( $run );
		$this->assertStringNotContainsString( 'SECRET', wp_json_encode( $this->rest( 'GET', "/$run->id" )->get_data() ) );
	}

	public function test_text_of_an_exception_is_in_the_answer() {
		$run = $this->start(
			static function () {
				throw new RuntimeException( 'Could not connect to db.internal with user root:hunter2' );
			}
		);
		wp_work_on_run( $run );
		$this->assertStringNotContainsString( 'hunter2', wp_json_encode( $this->rest( 'GET', "/$run->id" )->get_data() ) );
	}

	/** One person fills the queue. */
	public function test_one_person_can_not_fill_the_queue() {
		$codes = array();
		for ( $i = 0; $i < 60; $i++ ) {
			$codes[] = $this->rest(
				'POST',
				'',
				array(
					'type'  => 'test/work',
					'input' => $i,
				)
			)->get_status();
		}
		$this->assertNotSame( array( 201 ), array_values( array_unique( $codes ) ), 'All 60 were accepted, and ' . WP_Run_Store::count( 'queued' ) . ' are queued' );
	}

	/** The password changes after the session of the start got too old. */
	public function test_password_change_stops_a_run_of_an_old_session() {
		$token                               = $this->log_in();
		$run                                 = $this->start( static fn() => true );
		$row                                 = json_decode( WP_Run_Store::get( $run->id )['context'], true );
		$row['origin']['session']['expires'] = time() - 10;
		WP_Run_Store::set_context( $run->id, wp_json_encode( $row ) );
		wp_set_password( 'new password', $this->owner );
		$run->refresh();
		$this->assertSame( 'waiting', $run->state );
	}

	/** Runs of nobody. */
	public function test_visitor_gets_runs_of_nobody() {
		wp_set_current_user( 0 );
		wp_register_run_type(
			'test/nobody',
			array(
				'callback'            => '__return_true',
				'permission_callback' => '__return_true',
			)
		);
		$run = wp_start_run( 'test/nobody', 'secret' );
		wp_unregister_run_type( 'test/nobody' );
		$this->assertNull( wp_get_run( $run->id ) );
	}

	public function test_visitor_and_others_get_nothing_in_rest() {
		$run = $this->start( static fn() => true, 'secret' );
		foreach ( array( 0, self::factory()->user->create( array( 'role' => 'administrator' ) ) ) as $user ) {
			wp_set_current_user( $user );
			$this->assertGreaterThanOrEqual( 401, $this->rest( 'GET', "/$run->id" )->get_status() );
			$this->assertGreaterThanOrEqual(
				400,
				$this->rest(
					'POST',
					"/$run->id/answer",
					array(
						'question' => 'x',
						'answer'   => 1,
					)
				)->get_status()
			);
			$this->assertGreaterThanOrEqual( 400, $this->rest( 'POST', "/$run->id/stream" )->get_status() );
		}
		$this->assertStringNotContainsString( 'secret', wp_json_encode( $this->rest( 'GET', '', array( 'all' => true ) )->get_data() ) );
		$this->assertStringNotContainsString( 'secret', wp_json_encode( $this->rest( 'DELETE', "/$run->id" )->get_data() ) );
	}

	public function test_bad_tickets() {
		$run = $this->start( static fn() => true );
		$this->assertFalse( WP_Run_Store::use_ticket( $run->id, '' ) );
		$this->assertFalse( WP_Run_Store::use_ticket( $run->id, '99999999999-' ) );
		$ticket = WP_Run_Store::create_ticket( $run->id );
		$this->assertFalse( WP_Run_Store::use_ticket( $run->id, '9' . $ticket ) );
		$this->assertFalse( WP_Run_Store::use_ticket( $run->id, strtolower( $ticket ) . ' ' ) );
		$this->assertTrue( WP_Run_Store::use_ticket( $run->id, $ticket ) );
		$this->assertFalse( WP_Run_Store::use_ticket( $run->id, $ticket ) );
	}

	/** SQL with names and tokens that contain placeholders. */
	public function test_placeholders_in_values() {
		$evil = "100%s %d %1\$s ' OR 1=1 -- ";
		$run  = $this->start(
			static function ( WP_Run $run ) use ( $evil ) {
				$run->append( 'text', $evil );
				return $run->step( $evil, static fn() => $evil );
			},
			$evil,
			array( 'key' => $evil )
		);
		wp_work_on_run( $run );
		$this->assertSame( $evil, $run->result );
		$this->assertSame( $evil, $run->get_last_event( 'text' )['data'] );
		$other = $this->start( static fn() => true );
		$this->assertNull( WP_Run_Store::claim( $other->id . "' OR '1'='1", 'x' ) );
		WP_Run_Store::claim( $other->id, 'w' );
		$this->assertNull( WP_Run_Store::claim( $other->id, 'y', "' OR '1'='1" ) );
	}

	/** After a slice, the site is the one from before, also when the callback ends in the middle. */
	public function test_site_from_before_is_back_after_a_pause() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped();
		}
		$other = self::factory()->blog->create();
		wp_set_current_user( $this->owner );
		$here = get_current_blog_id();
		$run  = $this->start(
			static function ( WP_Run $run ) use ( $other ) {
				switch_to_blog( $other );
				$run->pause();
			}
		);
		wp_work_on_run( $run );
		$this->assertSame( $here, get_current_blog_id() );
	}

	/** The rest of a network when a user is deleted. */
	public function test_deleted_user_of_a_network_leaves_nothing_on_other_sites() {
		global $wpdb;
		if ( ! is_multisite() ) {
			$this->markTestSkipped();
		}
		$other = self::factory()->blog->create();
		add_user_to_blog( $other, $this->owner, 'editor' );
		switch_to_blog( $other );
		wp_set_current_user( 0 );
		wp_set_current_user( $this->owner );
		$run = $this->start( static fn() => true, 'private' );
		restore_current_blog();
		wpmu_delete_user( $this->owner );
		switch_to_blog( $other );
		$left = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->runs" );
		restore_current_blog();
		$this->assertSame( 0, $left );
	}

	/** An app sees what the person does elsewhere. */
	public function test_app_with_limits_reads_other_runs() {
		$this->log_in();
		$run       = $this->start( static fn() => true, 'private talk' );
		$this->app = array( 'read' );
		$this->assertStringNotContainsString( 'private talk', wp_json_encode( $this->rest( 'GET', '' )->get_data() ) );
	}

	/** WordPress also says that there is a new password when it could not store the user. */
	public function test_a_user_that_can_not_be_stored_is_no_error_of_runs() {
		$result = wp_insert_user(
			array(
				'user_login'   => 'mara',
				'user_pass'    => 'x',
				'user_email'   => 'mara@example.org',
				'display_name' => str_repeat( 'x', 500 ),
			)
		);
		$this->assertTrue( is_wp_error( $result ) || 0 === $result );
		$this->assertFalse( username_exists( 'mara' ) );
	}

	/** A password that is only hashed again is not a new one. */
	public function test_the_same_password_does_not_stop_a_run() {
		wp_set_password( 'the same', $this->owner );
		$run = $this->start( static fn() => true );
		wp_set_password( 'the same', $this->owner );
		$run->refresh();
		$this->assertSame( 'queued', $run->state );
	}

	/** Somebody can log in before plugins have registered their types. */
	public function test_an_early_login_does_not_end_runs() {
		$this->log_in();
		$run = $this->start( static fn() => true );
		wp_unregister_run_type( 'test/work' );
		$this->log_in();
		$run->refresh();
		$this->assertSame( 'queued', $run->state );
	}

	/** People take turns, also when one of them has many runs. */
	public function test_the_queue_goes_from_person_to_person() {
		$mine = array( $this->start( static fn() => true ), $this->start( static fn() => true ), $this->start( static fn() => true ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$other = $this->start( static fn() => true );
		WP_Run_Worker::work( $mine[0]->id, 5 );
		$this->assertSame( $other->id, WP_Run_Store::get_next() );
	}

	/** A callback that only waits for something elsewhere. */
	public function test_a_pause_without_progress_waits_a_moment() {
		$run = $this->start( static fn( WP_Run $run ) => $run->pause() );
		wp_work_on_run( $run );
		$this->assertNull( WP_Run_Store::get_next() );
		$this->assertFalse( WP_Run_Worker::work( $run->id, 5 ), 'Also not for a browser that asks again at once.' );
		$this->assertGreaterThan( 0, WP_Run_Store::get_pause() );

		$run = $this->start(
			static function ( WP_Run $run ) {
				$run->append( 'text', 'x' );
				$run->pause();
			}
		);
		WP_Run_Store::change_state( WP_Run_Store::find( $this->owner, array( 'running' ) )[0]['id'], array( 'running' ), 'canceled' );
		wp_work_on_run( $run );
		$this->assertSame( $run->id, WP_Run_Store::get_next() );
	}

	public function test_a_large_input_is_refused() {
		add_filter( 'wp_run_max_input_size', static fn() => 100 );
		$this->assertSame(
			413,
			$this->rest(
				'POST',
				'',
				array(
					'type'  => 'test/work',
					'input' => str_repeat( 'x', 100 ),
				)
			)->get_status()
		);
	}

	/** All events of a long log arrive, not only the first ones. */
	public function test_a_stream_has_all_old_events() {
		$run = $this->start( static fn( WP_Run $run ) => $run->ask( 'x', array( 'message' => 'x' ) ) );
		WP_Run_Store::claim( $run->id, 'w' );
		for ( $i = 1; $i <= 1203; $i++ ) {
			WP_Run_Store::append( $run->id, 'text', $i, 'w' );
		}
		WP_Run_Store::update( $run->id, 'w', array( 'worker' => '' ) );
		WP_Run_Store::let_go( $run->id );
		$this->assertCount( 500, $this->rest( 'GET', "/$run->id" )->get_data()['events'] );

		$numbers = array_column( $this->get_stream( $run ), 'seq' );
		$this->assertSame( range( 1, 1204 ), $numbers );
	}

	/** `exit` and errors that end PHP skip `finally`. What plugins do on `shutdown` is not for the owner then. */
	public function test_the_user_from_before_is_back_when_php_ends() {
		$run = $this->start(
			function () {
				$this->assertSame( PHP_INT_MIN, has_action( 'shutdown', array( WP_Run_Owner::class, 'leave' ) ) );
				$user = get_current_user_id();
				WP_Run_Owner::leave();
				return array( $user, get_current_user_id() );
			}
		);
		wp_set_current_user( 0 );
		WP_Run_Worker::work( $run->id, 5 );
		$run->refresh();
		$this->assertSame( array( $this->owner, 0 ), $run->result );
		$this->assertFalse( has_action( 'shutdown', array( WP_Run_Owner::class, 'leave' ) ) );
	}

	/** An app cancels what the person started. */
	public function test_app_with_limits_cancels_other_runs() {
		$this->log_in();
		$run       = $this->start( static fn() => true );
		$this->app = array( 'read' );
		$this->rest( 'DELETE', "/$run->id" );
		$run->refresh();
		$this->assertSame( 'queued', $run->state );
	}
}
