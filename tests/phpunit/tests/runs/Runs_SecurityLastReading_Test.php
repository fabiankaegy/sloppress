<?php

/**
 * Tests from the last reading of the security review of runs. Each one asserts the safe behavior.
 *
 * @group runs
 *
 * @covers WP_Run
 * @covers WP_Run_Owner
 * @covers WP_Run_Store
 * @covers WP_Run_Worker
 */
class Runs_SecurityLastReading_Test extends WP_UnitTestCase {
	private array $callbacks = array();
	private int $owner;
	private ?array $app = null;
	private $is_same    = null;

	public function set_up() {
		parent::set_up();
		$this->owner = self::factory()->user->create( array( 'role' => 'editor' ) );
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
				'get'     => fn() => $this->app ?? 'none',
				'is_same' => null,
				'apply'   => function ( array $claims, callable $work ) {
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

	private function die_now( WP_Run $run ): void {
		global $wpdb;
		WP_Run_Store::claim( $run->id, 'dead-' . wp_rand() );
		WP_Run_Store::let_go( $run->id );
		$wpdb->query( "UPDATE $wpdb->runs SET worker_until = 1 WHERE worker <> ''" );
	}


	private function with_is_same( $is_same ) {
		wp_register_run_limit(
			'app',
			array(
				'get'     => fn() => $this->app ?? 'none',
				'apply'   => static fn( $c, $work ) => $work(),
				'is_same' => $is_same,
			)
		);
	}

	/** M1, L3: another app gets nothing, the same app and the person do. */
	public function test_m1_l3() {
		$this->log_in();
		$ask       = static fn( WP_Run $run ) => $run->ask( 'q', array( 'message' => '?' ) );
		$this->app = array( 'id' => 1 );
		$mine      = $this->start( $ask, 'mine', array( 'title' => 'mine' ) );
		$this->app = null;
		$person    = $this->start( $ask, 'person', array( 'title' => 'person' ) );
		wp_work_on_run( $mine );
		wp_work_on_run( $person );
		$this->assertSame( 'waiting', $mine->state );
		$this->app = array( 'id' => 1 );
		$list      = wp_json_encode( $this->rest( 'GET', '' )->get_data() );
		$this->assertStringContainsString( '"mine"', $list );
		$this->assertStringNotContainsString( '"person"', $list );
		foreach ( array( array( 'GET', '' ), array( 'POST', '/answer' ), array( 'POST', '/stream' ), array( 'DELETE', '' ) ) as list( $method, $route ) ) {
			$this->assertSame(
				404,
				$this->rest(
					$method,
					"/$person->id$route",
					array(
						'question' => 'q',
						'answer'   => 1,
					)
				)->get_status()
			);
		}
		$this->assertWPError( $person->answer( 'q', 1 ) );
		$this->assertWPError( $person->cancel() );
		$this->assertSame(
			200,
			$this->rest(
				'POST',
				"/$mine->id/answer",
				array(
					'question' => 'q',
					'answer'   => 'a',
				)
			)->get_status()
		);
		$this->app = null;
		$this->assertInstanceOf( WP_Run::class, wp_get_run( $mine->id ) );
		wp_work_on_run( $mine );
		$this->assertSame( 'a', $mine->result );
	}

	public function data_is_same() {
		return array(
			'missing, equal'      => array( null, array( 'id' => 1 ), true ),
			'missing, new token'  => array(
				null,
				array(
					'id'  => 1,
					'exp' => 2,
				),
				false,
			),
			'missing, other type' => array( null, array( 'id' => '1' ), false ),
			'no'                  => array( static fn() => false, array( 'id' => 1 ), false ),
			'1 is not true'       => array( static fn() => 1, array( 'id' => 1 ), false ),
			'an error'            => array( static fn() => new WP_Error( 'x' ), array( 'id' => 1 ), false ),
			'null'                => array( static fn() => null, array( 'id' => 1 ), false ),
			'compares the ID'     => array(
				static fn( $a, $b ) => $a['id'] === $b['id'],
				array(
					'id'  => 1,
					'exp' => 2,
				),
				true,
			),
			'yes to all, no app'  => array( '__return_true', null, false ),
		);
	}

	/** @dataProvider data_is_same */
	public function test_is_same( $is_same, $other, $expected ) {
		$this->with_is_same( $is_same );
		$this->app = $other;
		// The last case is the run of the person, which has no limit: not even "yes" makes it the one of an app.
		$run       = $this->start( static fn() => true );
		$this->app = array( 'id' => 1 );
		$this->assertSame( $expected, wp_get_run( $run->id ) instanceof WP_Run );
	}

	public function test_is_same_that_throws_opens_nothing() {
		$this->with_is_same(
			static function () {
				throw new RuntimeException( 'x' );
			}
		);
		$this->app = array( 'id' => 1 );
		$ran       = false;
		$run       = $this->start(
			static function () use ( &$ran ) {
				$ran = true;
			}
		);
		foreach ( array( static fn() => wp_get_run( $run->id ), static fn() => wp_work_on_run( $run ), static fn() => $run->cancel() ) as $try ) {
			try {
				$try();
				$this->fail( 'It went on.' );
			} catch ( RuntimeException $e ) {
				$this->assertSame( 'x', $e->getMessage() );
			}
		}
		$this->assertFalse( $ran );
		$this->app = null;
		$run->refresh();
		$this->assertSame( 'queued', $run->state );
	}

	/** An app gets the run of the person with its key. */
	public function test_key_gives_no_run_of_another_origin() {
		$this->log_in();
		$this->start( static fn() => true, 'private talk', array( 'key' => 'daily' ) );
		$this->app = array( 'id' => 1 );
		$r         = $this->rest(
			'POST',
			'',
			array(
				'type'  => 'test/work',
				'key'   => 'daily',
				'input' => 'x',
			)
		);
		$this->assertStringNotContainsString( 'private talk', wp_json_encode( $r->get_data() ), 'Status ' . $r->get_status() );
	}

	/** M3: the complete ones still work. */
	public function test_m3_complete_origins() {
		foreach ( array( 'browser', 'cron', 'other', 'app' ) as $kind ) {
			$cron = static fn() => true;
			'browser' === $kind && $this->log_in();
			'cron' === $kind && add_filter( 'wp_doing_cron', $cron );
			$this->app = 'app' === $kind ? array( 'id' => 1 ) : null;
			$run       = $this->start( static fn() => true );
			remove_filter( 'wp_doing_cron', $cron );
			$this->app = null;
			wp_work_on_run( $run );
			$this->assertSame( 'completed', $run->state, $kind );
			unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		}
	}

	/** M5: a new event each time, and then PHP dies. */
	public function test_run_that_says_something_and_dies() {
		$run  = $this->start( static fn() => true );
		$next = $this->start( static fn() => true );
		global $wpdb;
		for ( $i = 0; $i < 30; $i++ ) {
			$row = WP_Run_Store::claim( $run->id, "dead-$i" );
			$this->assertNotNull( $row );
			if ( (int) $row['deaths'] >= WP_Run_Worker::MAX_DEATHS ) {
				return;
			}
			WP_Run_Store::append( $run->id, 'progress', array( 'done' => 0 ), "dead-$i" );
			WP_Run_Store::let_go( $run->id );
			$wpdb->query( "UPDATE $wpdb->runs SET worker_until = 1 WHERE worker <> ''" );
		}
		$this->fail( 'After 30 deaths, the next one still waits: ' . var_export( WP_Run_Store::get_next() === $run->id, true ) );
	}

	/** M5: really ends, and only then. */
	public function test_m5_ends_after_five() {
		$run = $this->start( static fn() => true );
		for ( $i = 0; $i < 4; $i++ ) {
			$this->die_now( $run );
		}
		$this->die_now( $run );
		wp_work_on_run( $run );
		$this->assertSame( 'failed', $run->state );
		$this->assertSame( 'run_dies', $run->result->get_error_code() );
	}

	/** The connection of the browser breaks, and PHP is fine. */
	public function test_broken_connections_do_not_end_a_run() {
		$run  = $this->start( static fn() => true );
		$dead = '';
		for ( $i = 0; $i < 6; $i++ ) {
			$row = WP_Run_Store::claim( $run->id, "alive-$i", $dead );
			$this->assertNotNull( $row );
			$dead = "alive-$i";
		}
		$this->assertLessThan( WP_Run_Worker::MAX_DEATHS, (int) $row['deaths'] );
	}

	/** M7: the callback still gets it. */
	public function test_m7() {
		$n   = 0;
		$run = $this->start(
			static function ( WP_Run $run ) use ( &$n ) {
				$key = $run->step( 'key', static fn() => array( 'k' => 'SECRET' ) );
				if ( ! $n++ ) {
					$run->append( 'text', 'x' );
					$run->pause();
				}
				return 'SECRET' === $key['k'];
			}
		);
		wp_work_on_run( $run );
		wp_work_on_run( $run );
		$this->assertTrue( $run->result );
		$this->assertStringNotContainsString( 'SECRET', wp_json_encode( $this->rest( 'GET', "/$run->id" )->get_data() ) );
		$user = get_userdata( $this->owner );
		$this->assertStringNotContainsString( 'SECRET', wp_json_encode( _wp_export_runs( $user->user_email ) ) );
	}

	/** L1: with the address of the stream, someone gets a turn although it is the one of another person. */
	public function test_turn_belongs_to_the_other_person() {
		$first = $this->start( static fn() => true );
		$again = $this->start( static fn() => true );
		wp_work_on_run( $first );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$other = $this->start( static fn() => true );
		$this->assertSame( $other->id, WP_Run_Store::get_next(), 'The queue knows whose turn it is' );
		wp_set_current_user( $this->owner );
		$this->assertFalse( WP_Run_Worker::work( $again->id, 5 ) );
	}

	private function old_session_run( ?callable $callback = null ): WP_Run {
		$this->log_in();
		$run                                 = $this->start( $callback ?? static fn() => true );
		$row                                 = json_decode( WP_Run_Store::get( $run->id )['context'], true );
		$row['origin']['session']['expires'] = time() - 10;
		WP_Run_Store::set_context( $run->id, wp_json_encode( $row ) );
		$run->refresh();
		return $run;
	}

	/** L4: both ways, and the same password again. */
	public function test_l4() {
		$run = $this->old_session_run();
		wp_set_password( 'one', $this->owner );
		$run->refresh();
		$this->assertSame( 'waiting', $run->state );
		$this->assertCount( 1, $run->get_questions() );

		$run = $this->old_session_run();
		wp_set_password( 'one', $this->owner );
		$run->refresh();
		$this->assertSame( 'queued', $run->state, 'The same password' );
		wp_update_user(
			array(
				'ID'        => $this->owner,
				'user_pass' => 'two',
			)
		);
		$run->refresh();
		$this->assertSame( 'waiting', $run->state );
		$this->assertCount( 1, $run->get_questions() );
	}

	/** A plugin sets the password on init, sends the person on, and exits. */
	public function test_new_password_on_init_with_exit() {
		$run                            = $this->old_session_run();
		$GLOBALS['wp_current_filter'][] = 'init';
		wp_set_password( 'new', $this->owner );
		array_pop( $GLOBALS['wp_current_filter'] );
		// The request ends here, before wp_loaded. The next one works on the run.
		remove_all_actions( 'wp_loaded' );
		wp_work_on_run( $run );
		$this->assertSame( 'waiting', $run->state );
	}

	public function test_new_password_on_init_with_the_rest_of_the_request() {
		$run = $this->old_session_run();
		remove_all_actions( 'wp_loaded' );
		$GLOBALS['wp_current_filter'][] = 'init';
		wp_set_password( 'new', $this->owner );
		array_pop( $GLOBALS['wp_current_filter'] );
		do_action( 'wp_loaded' );
		$run->refresh();
		$this->assertSame( 'waiting', $run->state );
	}

	/** The type is not registered in the request with the new password. */
	public function test_new_password_without_the_type() {
		$run  = $this->old_session_run();
		$type = WP_Run_Types_Registry::get_instance()->get( 'test/work' );
		wp_unregister_run_type( 'test/work' );
		wp_set_password( 'new', $this->owner );
		wp_register_run_type( 'test/work', $type );
		wp_work_on_run( $run );
		$this->assertSame( 'waiting', $run->state );
	}

	/** One that waits for an answer already. */
	public function test_new_password_while_it_waits() {
		$run = $this->old_session_run( static fn( WP_Run $run ) => $run->ask( 'q', array( 'message' => '?' ) ) );
		wp_work_on_run( $run );
		wp_set_password( 'new', $this->owner );
		$run->refresh();
		$this->log_in();
		$run->answer( 'q', 'yes' );
		wp_work_on_run( $run );
		$this->assertSame( 'waiting', $run->state );
	}

	/** What should end still ends when the check comes late or not at all. */
	public function test_lost_role_and_logout_on_init_with_exit() {
		foreach ( array(
			'role'   => 'failed',
			'logout' => 'waiting',
		) as $how => $state ) {
			$this->log_in();
			$run                            = $this->start( static fn() => true );
			$GLOBALS['wp_current_filter'][] = 'init';
			'role' === $how ? get_userdata( $this->owner )->set_role( 'subscriber' ) : WP_Session_Tokens::get_instance( $this->owner )->destroy_all();
			array_pop( $GLOBALS['wp_current_filter'] );
			remove_all_actions( 'wp_loaded' );
			wp_work_on_run( $run );
			$this->assertSame( $state, $run->state, $how );
			get_userdata( $this->owner )->set_role( 'editor' );
			wp_set_current_user( 0 );
			wp_set_current_user( $this->owner );
		}
	}

	/** A type that is gone for good. */
	public function test_type_that_is_gone_ends_the_run() {
		$run = $this->start( static fn() => true );
		wp_unregister_run_type( 'test/work' );
		wp_work_on_run( $run );
		$this->assertSame( 'failed', $run->state );
	}

	/** A plugin with a limit is only active on this site. */
	public function test_limit_of_this_site_does_not_end_runs_of_another_one() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped();
		}
		$other = self::factory()->blog->create();
		add_user_to_blog( $other, $this->owner, 'editor' );
		switch_to_blog( $other );
		wp_set_current_user( 0 );
		wp_set_current_user( $this->owner );
		$run = $this->start( static fn() => true );
		restore_current_blog();
		wp_register_run_limit(
			'late',
			array(
				'get'   => static fn() => 'none',
				'apply' => static fn( $c, $w ) => $w(),
			)
		);
		wp_set_password( 'new', $this->owner );
		switch_to_blog( $other );
		$run->refresh();
		$state = $run->state;
		restore_current_blog();
		$this->assertSame( 'waiting', $state );
	}

	/** M2: an app that asks does not reserve the run, also when it gets as far as the stream. */
	public function test_m2() {
		$n   = 0;
		$run = $this->start(
			static function ( WP_Run $run ) use ( &$n ) {
				$run->append( 'text', ++$n );
				$run->pause();
			}
		);
		wp_work_on_run( $run );
		$this->assertSame( $run->id, WP_Run_Store::get_next() );
		$follow    = new ReflectionMethod( 'WP_REST_Runs_Controller', 'follow' );
		$this->app = array( 'read' );
		$follow->invoke( new WP_REST_Runs_Controller(), $run, 0, '', '__return_null' );
		$this->app = null;
		$this->assertSame( 1, $n );
		$this->assertSame( $run->id, WP_Run_Store::get_next() );
	}

	/** L2: the real handler says 409, and that does not turn it off. A firewall still does. */
	public function test_l2() {
		$this->start( static fn() => true );
		require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';
		$codes  = new ArrayObject();
		$status = 0;
		foreach ( array( 'wp_die_handler', 'wp_die_ajax_handler', 'wp_die_json_handler' ) as $hook ) {
			add_filter(
				$hook,
				static fn() => static function ( $m, $t, $a ) use ( $codes ) {
				$codes[] = $a['response'] ?? $t;
				throw new RuntimeException( 'died' );
				},
				PHP_INT_MAX
			);
		}
		try {
			$_POST = array(
				'run'    => wp_generate_uuid4(),
				'ticket' => time() . '-x',
			);
			wp_ajax_nopriv_continue_run();
		} catch ( RuntimeException $e ) {
			$this->assertSame( array( 409 ), $codes->getArrayCopy(), get_class( $e ) . ' ' . $e->getMessage() );
		}
		add_filter(
			'pre_http_request',
			static function () use ( &$status ) {
				return array(
					'headers'  => array(),
					'body'     => '0',
					'response' => array(
						'code'    => $status,
						'message' => '',
					),
					'cookies'  => array(),
				);
			},
			5
		);
		$status = 409;
		WP_Run_Worker::expect();
		$this->assertTrue( WP_Run_Worker::has_loopback() );
		$status = 403;
		WP_Run_Worker::expect();
		$this->assertFalse( WP_Run_Worker::has_loopback() );
	}
}
