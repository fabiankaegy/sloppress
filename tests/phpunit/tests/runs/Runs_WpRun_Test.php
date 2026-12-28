<?php

if ( ! function_exists( 'fpm_get_status' ) ) {
	/**
	 * PHP-FPM has this function, and the command line does not.
	 */
	function fpm_get_status() {
		return $GLOBALS['test_fpm_status'] ?? false;
	}
}

/**
 * Tests work that takes longer than a request.
 *
 * Each call of wp_work_on_run() is a request here.
 *
 * @group runs
 *
 * @covers ::wp_start_run
 * @covers ::wp_get_run
 * @covers ::wp_work_on_run
 * @covers WP_Run
 * @covers WP_Run_Worker
 * @covers WP_Run_Store
 * @covers WP_Run_Owner
 */
class Runs_WpRun_Test extends WP_UnitTestCase {

	/**
	 * What each run does, by its ID.
	 *
	 * @var array<string, callable>
	 */
	private array $callbacks = array();

	/**
	 * Where errors go outside of these tests.
	 *
	 * @var string|false
	 */
	private $error_log;

	/**
	 * ID of the owner.
	 */
	private static int $owner;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$owner = $factory->user->create( array( 'role' => 'editor' ) );
	}

	public function set_up() {
		parent::set_up();
		// Exceptions go there.
		$this->error_log = ini_set( 'error_log', '/dev/null' );
		wp_set_current_user( self::$owner );
		wp_register_run_type(
			'test/work',
			array(
				'callback'            => fn( WP_Run $run ) => call_user_func( $this->callbacks[ $run->id ], $run ),
				'permission_callback' => static fn() => current_user_can( 'edit_posts' ),
				'cancel_callback'     => static fn( WP_Run $run ) => do_action( 'test_run_canceled', $run->id ),
			)
		);
		// The tests do not send requests.
		add_filter( 'pre_http_request', fn() => new WP_Error( 'no', 'timed out' ) );
	}

	public function tear_down() {
		ini_set( 'error_log', $this->error_log );
		wp_unregister_run_type( 'test/work' );
		wp_unregister_run_type( 'test/inner' );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		parent::tear_down();
	}

	/**
	 * Starts a run.
	 *
	 * @param callable $callback What it does.
	 */
	private function start( callable $callback, $input = null, array $args = array() ): WP_Run {
		$run = wp_start_run( 'test/work', $input, $args );
		$this->assertInstanceOf( WP_Run::class, $run );
		$this->callbacks[ $run->id ] = $callback;
		return $run;
	}

	/**
	 * Does what happens when the host stops PHP in the middle of a step: nothing is written after that.
	 *
	 * @param WP_Run $run The run.
	 */
	private function die_in_step( WP_Run $run, string $name ): void {
		global $wpdb;
		WP_Run_Store::claim( $run->id, 'dead-worker' );
		WP_Run_Store::let_go( $run->id );
		WP_Run_Store::append(
			$run->id,
			'step',
			array(
				'name'   => $name,
				'deaths' => count( array_filter( $run->get_events(), static fn( $event ) => 'step' === $event['type'] ) ),
			),
			'dead-worker'
		);
		$wpdb->query( "UPDATE $wpdb->runs SET worker_until = 1 WHERE worker <> ''" );
	}

	/**
	 * Continues a run that paused without anything new, which has to wait a moment otherwise.
	 */
	private function work_again( WP_Run $run ): WP_Run {
		global $wpdb;
		$wpdb->query( "UPDATE $wpdb->runs SET not_before = 0" );
		return wp_work_on_run( $run );
	}

	private function get_types( WP_Run $run ): array {
		return array_column( $run->get_events(), 'type' );
	}

	public function test_a_run_ends_with_what_the_callback_returns() {
		$run = $this->start( static fn( WP_Run $run ) => array( 'sum' => array_sum( $run->input ) ), array( 1, 2 ), array( 'context' => array( 'client' => 'x' ) ) );

		$this->assertSame( 'queued', $run->state );
		wp_work_on_run( $run );
		$this->assertSame( 'completed', $run->state );
		$this->assertSame( array( 'sum' => 3 ), $run->result );
		$this->assertSame( array( 'client' => 'x' ), $run->context );
		$this->assertSame( array( 'completed' ), $this->get_types( $run ) );
		$this->assertGreaterThan( time(), $run->expires );
	}

	public function test_an_error_and_an_exception_fail() {
		$run = wp_work_on_run( $this->start( static fn() => new WP_Error( 'nope', 'Not today.', array( 'a' => 1 ) ) ) );
		$this->assertSame( 'failed', $run->state );
		$this->assertSame( 'nope', $run->result->get_error_code() );
		$this->assertSame( array( 'a' => 1 ), $run->result->get_error_data() );

		$run = wp_work_on_run(
			$this->start(
				static function () {
					throw new Error( 'Broken.' );
				}
			)
		);
		$this->assertSame( 'failed', $run->state );
		$this->assertSame( 'run_exception', $run->result->get_error_code() );
		$this->assertStringNotContainsString( 'Broken.', $run->result->get_error_message(), 'It is only in the error log.' );
	}

	public function test_steps_run_once_over_many_requests() {
		$calls  = array();
		$paused = array();
		$run    = $this->start(
			static function ( WP_Run $run ) use ( &$calls, &$paused ) {
				$results = array();
				foreach ( array( 'a', 'b', 'c' ) as $name ) {
					$results[] = $run->step(
						$name,
						static function () use ( &$calls, $name ) {
							$calls[] = $name;
							return strtoupper( $name );
						}
					);
					if ( 'c' !== $name && ! in_array( $name, $paused, true ) ) {
						$paused[] = $name;
						$run->pause();
					}
				}
				return $results;
			}
		);

		$requests = 0;
		while ( ! $run->is_over() && $requests < 10 ) {
			wp_work_on_run( $run );
			++$requests;
		}
		$this->assertSame( 3, $requests );
		$this->assertSame( array( 'a', 'b', 'c' ), $calls );
		$this->assertSame( array( 'A', 'B', 'C' ), $run->result );
	}

	public function test_no_step_starts_without_time() {
		$run = $this->start( static fn( WP_Run $run ) => $run->step( 'a', static fn() => 1 ) );
		wp_work_on_run( $run, 0 );
		$this->assertSame( 'running', $run->state );
		$this->assertSame( array(), $run->get_events() );
		$this->assertSame( 1, wp_work_on_run( $run )->result );
	}

	public function test_a_callback_can_not_keep_the_end_of_a_request_from_happening() {
		$run = $this->start(
			static function ( WP_Run $run ) {
				try {
					$run->step( 'a', static fn() => 1 );
				} catch ( Throwable $error ) {
					return 'wrong';
				}
				return 'right';
			}
		);
		wp_work_on_run( $run, 0 );
		$this->assertSame( 'running', $run->state );
		$this->assertSame( 'right', wp_work_on_run( $run )->result );
	}

	public function test_a_step_can_end_in_the_middle_and_continue() {
		$run = $this->start(
			static fn( WP_Run $run ) => $run->step(
				'long',
				static function () use ( $run ) {
					$run->save( ( $run->saved ?? 0 ) + 1 );
					return $run->saved < 3 ? $run->pause() : $run->saved;
				}
			)
		);
		wp_work_on_run( wp_work_on_run( $run ) );
		$this->assertSame( 'running', $run->state );
		$this->assertSame( 3, wp_work_on_run( $run )->result );
	}

	public function test_a_person_decides_about_a_step_in_which_php_died() {
		$calls = 0;
		$run   = $this->start(
			static fn( WP_Run $run ) => $run->step(
				'send',
				static function () use ( &$calls ) {
					return ++$calls;
				}
			)
		);
		$this->die_in_step( $run, 'send' );

		wp_work_on_run( $run );
		$this->assertSame( 'waiting', $run->state );
		$this->assertSame( 0, $calls );
		$this->assertStringContainsString( '"send"', $run->get_questions()['step:send:1']['message'] );

		$this->assertTrue( $run->answer( 'step:send:1', true ) );
		$this->assertSame( 1, wp_work_on_run( $run )->result );
	}

	public function test_a_person_can_leave_out_a_step_in_which_php_died() {
		$run = $this->start( static fn( WP_Run $run ) => $run->step( 'send', static fn() => 1 ) );
		$this->die_in_step( $run, 'send' );
		$this->assertTrue( wp_work_on_run( $run )->answer( 'step:send:1', false ) );
		$this->assertSame( 'run_step_unknown', wp_work_on_run( $run )->result->get_error_code() );
	}

	public function test_a_step_repeats_only_as_often_as_it_may() {
		$run = $this->start( static fn( WP_Run $run ) => $run->step( 'pay', static fn() => 'paid', array( 'repeat' => 1 ) ) );
		$this->die_in_step( $run, 'pay' );
		$this->die_in_step( $run, 'pay' );
		wp_work_on_run( $run );
		$this->assertSame( array( 'step:pay:2' ), array_keys( $run->get_questions() ) );

		$run->cancel();
		$run = $this->start( static fn( WP_Run $run ) => $run->step( 'pay', static fn() => 'paid', array( 'repeat' => 1 ) ) );
		$this->die_in_step( $run, 'pay' );
		$this->assertSame( 'paid', wp_work_on_run( $run )->result );
	}

	public function test_a_run_waits_for_a_valid_answer() {
		$run = $this->start(
			static fn( WP_Run $run ) => $run->ask(
				'tone',
				array(
					'message' => 'Which tone?',
					'schema'  => array(
						'type' => 'string',
						'enum' => array( 'warm', 'dry' ),
					),
				)
			)
		);
		wp_work_on_run( $run );
		$this->assertSame( 'waiting', $run->state );
		$this->assertSame( array( 'tone' ), array_keys( $run->get_questions() ) );
		$this->assertFalse( WP_Run_Worker::work( $run->id, 5 ), 'It takes no worker.' );

		$this->assertWPError( $run->answer( 'tone', 'loud' ) );
		$this->assertWPError( $run->answer( 'other', 'warm' ) );
		$this->assertTrue( $run->answer( 'tone', 'dry' ) );
		$this->assertWPError( $run->answer( 'tone', 'warm' ), 'Only the first answer counts.' );
		$this->assertSame( 'dry', wp_work_on_run( $run )->result );
	}

	/**
	 * Data provider. Each writes an answer without the state after it.
	 *
	 * @return array<string, array{callable}>
	 */
	public static function data_answers_before_a_death(): array {
		return array(
			'the run waits already'      => array( static fn( WP_Run $run ) => $run->ask( 'go', array( 'message' => 'Go?' ) ) ),
			'an early question is open'  => array(
				static function ( WP_Run $run ) {
					$run->ask_early( 'more', array( 'message' => 'More?' ) );
					return $run->ask( 'go', array( 'message' => 'Go?' ) );
				},
			),
			'it was an early one before' => array(
				static function ( WP_Run $run ) {
					$run->ask_early( 'go', array( 'message' => 'Go?' ) );
					return $run->ask( 'go', array( 'message' => 'Go?' ) );
				},
			),
		);
	}

	/**
	 * @dataProvider data_answers_before_a_death
	 */
	public function test_an_answer_counts_when_php_dies_right_after_it( callable $callback ) {
		$run = $this->start( $callback );
		wp_work_on_run( $run );
		$this->store_answer( $run, 'go' );
		$this->assertSame( 'waiting', $run->state );

		WP_Run_Worker::continue_runs();
		$run->refresh();
		$this->assertSame( 'completed', $run->state );
		$this->assertSame( 'yes', $run->result );
	}

	public function test_a_run_without_an_answer_keeps_waiting() {
		$new  = $this->start( static fn( WP_Run $run ) => $run->ask( 'go', array( 'message' => 'Go?' ) ) );
		$next = $this->start(
			static function ( WP_Run $run ) {
				$run->ask( 'first', array( 'message' => 'Go?' ) );
				return $run->ask( 'second', array( 'message' => 'Go on?' ) );
			}
		);
		wp_work_on_run( $new );
		wp_work_on_run( $next );
		$this->assertTrue( $next->answer( 'first', 'yes' ) );
		wp_work_on_run( $next );
		// Another run does its work.
		$replaced = $this->start( static fn() => 1 );
		WP_Run_Store::change_state( $replaced->id, array( 'queued' ), 'waiting' );

		$this->assertFalse( WP_Run_Store::wake_answered() );
		foreach ( array( $new, $next, $replaced ) as $run ) {
			$run->refresh();
			$this->assertSame( 'waiting', $run->state );
		}
	}

	public function test_somebody_looks_after_the_run_before_an_answer_is_stored() {
		$run = $this->start( static fn( WP_Run $run ) => $run->ask( 'go', array( 'message' => 'Go?' ) ) );
		wp_work_on_run( $run );
		wp_clear_scheduled_hook( WP_Run_Worker::CRON_HOOK );
		$is_scheduled = null;
		$look         = static function ( $query ) use ( &$is_scheduled ) {
			if ( str_starts_with( $query, 'INSERT' ) && str_contains( $query, "'answer'" ) ) {
				$is_scheduled = (bool) wp_next_scheduled( WP_Run_Worker::CRON_HOOK );
			}
			return $query;
		};
		add_filter( 'query', $look );
		$run->answer( 'go', 'yes' );
		remove_filter( 'query', $look );
		$this->assertTrue( $is_scheduled );
	}

	public function test_an_old_answer_counts_before_old_runs_are_deleted() {
		global $wpdb;
		$run = $this->start( static fn( WP_Run $run ) => $run->ask( 'go', array( 'message' => 'Go?' ) ) );
		wp_work_on_run( $run );
		$this->store_answer( $run, 'go' );
		$wpdb->update( $wpdb->runs, array( 'state_since' => time() - 2 * MONTH_IN_SECONDS ), array( 'id' => $run->id ) );
		do_action( 'wp_scheduled_delete' );
		$run->refresh();
		$this->assertSame( 'queued', $run->state );
	}

	/**
	 * Stores an answer as if PHP died right after it.
	 */
	private function store_answer( WP_Run $run, string $name ): void {
		WP_Run_Store::append(
			$run->id,
			'answer',
			array(
				'name'   => $name,
				'answer' => 'yes',
				'user'   => self::$owner,
			)
		);
	}

	/**
	 * A line about the progress is not worth the work of an hour. Everything else is.
	 */
	public function test_only_the_progress_may_be_missing_in_the_log() {
		add_filter( 'query', static fn( $query ) => preg_match( "/^\s*INSERT.*run_events.*'(progress|note)'/s", $query ) ? 'NO SQL' : $query );
		$run = wp_work_on_run( $this->start( static fn( WP_Run $run ) => array( $run->append( 'progress', array( 'done' => 1 ) ), 'done' ) ) );
		$this->assertSame( array( 0, 'done' ), $run->result );
		$this->assertSame( 'failed', wp_work_on_run( $this->start( static fn( WP_Run $run ) => $run->append( 'note', 1 ) ) )->state );
	}

	public function test_only_one_worker_has_a_run() {
		$run = $this->start( static fn() => 1 );
		$this->assertNotNull( WP_Run_Store::claim( $run->id, 'one' ) );
		$this->assertNull( WP_Run_Store::claim( $run->id, 'two' ) );
		$this->assertSame( 1, WP_Run_Store::append( $run->id, 'text', 'a', 'one' ) );
		$this->assertSame( 0, WP_Run_Store::append( $run->id, 'text', 'b', 'two' ) );
	}

	public function test_a_worker_that_lost_the_run_can_not_write() {
		$run = $this->start(
			static function ( WP_Run $run ) {
				$run->append( 'text', 'mine' );
				// The browser says that this worker is dead, but it is not.
				WP_Run_Store::claim( $run->id, 'new-worker', WP_Run_Store::get( $run->id )['worker'] );
				$run->append( 'text', 'not mine anymore' );
				return 'wrong';
			}
		);
		wp_work_on_run( $run );
		$this->assertSame( 'running', $run->state );
		$this->assertSame( array( 'mine' ), array_column( $run->get_events(), 'data' ) );
	}

	public function test_a_run_continues_after_the_lease_of_a_dead_worker() {
		global $wpdb;
		$run = $this->start( static fn() => 'done' );
		WP_Run_Store::claim( $run->id, 'dead' );
		WP_Run_Store::let_go( $run->id );
		$this->assertSame( 'running', wp_work_on_run( $run )->state );
		$wpdb->query( "UPDATE $wpdb->runs SET worker_until = 1 WHERE worker <> ''" );
		$this->assertSame( 'done', wp_work_on_run( $run )->result );
	}

	public function test_canceling_stops_the_work_and_what_goes_on_elsewhere() {
		$action = new MockAction();
		add_action( 'test_run_canceled', array( $action, 'action' ) );
		$run = $this->start(
			static function ( WP_Run $run ) {
				wp_get_run( $run->id )->cancel();
				$run->append( 'text', 'too late' );
				return 'wrong';
			}
		);
		wp_work_on_run( $run );
		$this->assertSame( 'canceled', $run->state );
		$this->assertSame( array( 'canceled' ), $this->get_types( $run ) );
		$this->assertSame( 1, $action->get_call_count() );
		$this->assertWPError( $run->cancel() );
	}

	public function test_the_next_run_waits_until_there_is_room() {
		$first  = $this->start( static fn( WP_Run $run ) => $run->ask( 'x', array( 'message' => 'x' ) ) );
		$second = $this->start( static fn() => 1 );
		WP_Run_Store::claim( $first->id, 'one' );

		$this->assertSame( 'queued', wp_work_on_run( $second )->state );
		$this->assertNull( WP_Run_Store::get_next(), 'There is no room.' );

		$first->cancel();
		$this->assertSame( $second->id, WP_Run_Store::get_next() );
		$this->assertSame( 'completed', wp_work_on_run( $second )->state );
	}

	public function test_a_site_can_allow_more_runs() {
		add_filter( 'wp_max_runs', static fn() => 2 );
		$first  = $this->start( static fn() => 1 );
		$second = $this->start( static fn() => 1 );
		$third  = $this->start( static fn() => 1 );
		$this->assertNotNull( WP_Run_Store::claim( $first->id, 'one' ) );
		$this->assertNotNull( WP_Run_Store::claim( $second->id, 'two' ) );
		$this->assertNull( WP_Run_Store::claim( $third->id, 'three' ) );
	}

	public function test_waiting_for_another_run_inside_of_a_run_fails_at_once() {
		$other = $this->start( static fn() => 1 );
		$run   = $this->start(
			static function () use ( $other ) {
				do {
					wp_work_on_run( $other, 20, 20 );
				} while ( ! $other->is_over() );
			}
		);
		$this->assertSame( 'failed', wp_work_on_run( $run )->state );
		$this->assertStringContainsString( 'WP_Run::run()', $run->result->get_error_message() );
		$this->assertSame( 'completed', wp_work_on_run( $other )->state );
	}

	/**
	 * An ability that starts a run does the same everywhere. It does not know who calls it.
	 */
	public function test_what_an_ability_starts_works_inside_of_the_run_that_calls_it() {
		$this->register_inner(
			static function ( WP_Run $run ) {
				update_option( 'blogname', $run->id );
				return $run->input . '!';
			}
		);
		$ability = static fn() => wp_work_on_run( wp_start_run( 'test/inner', 'a' ), 20, 20 );
		$this->assertSame( 'a!', $ability()->result );

		$run   = $this->start( static fn( WP_Run $run ) => $run->step( 'ability', $ability ) );
		$start = microtime( true );
		$this->assertSame( 'a!', wp_work_on_run( $run )->result );
		$this->assertLessThan( 1, microtime( true ) - $start );
		$change = current( wp_list_filter( $run->get_events(), array( 'type' => 'change' ) ) );
		$this->assertSame( array( 'ability', 'blogname' ), array( $change['part'], $change['data']['object']['id'] ) );
	}

	/**
	 * The permissions for AI hold for what an ability starts, also in later requests.
	 */
	public function test_what_is_around_a_step_is_around_the_run_that_it_starts() {
		$who  = 'person';
		$seen = array();
		$this->register_inner(
			static function ( WP_Run $run ) use ( &$who, &$seen ) {
				$seen[] = $who;
				$run->ask( 'go', array( 'message' => 'x' ) );
				$seen[] = $who;
				return 1;
			}
		);
		$around = static function ( callable $work ) use ( &$who ) {
			$who = 'ai';
			try {
				return $work();
			} finally {
				$who = 'person';
			}
		};
		$run    = $this->start( static fn( WP_Run $run ) => $run->step( 'ability', static fn() => wp_start_run( 'test/inner' ), array( 'around' => $around ) ) );
		wp_work_on_run( $run );
		$this->assertSame( 'person', $who );
		$run->answer( array_key_first( $run->get_questions() ), 'yes' );
		$this->assertSame( 1, wp_work_on_run( $run )->result );
		$this->assertSame( array( 'ai', 'ai', 'ai' ), $seen );
	}

	public function test_it_can_wait_while_somebody_else_works() {
		$run = $this->start( static fn() => 'mine' );
		WP_Run_Store::claim( $run->id, 'other' );
		WP_Run_Store::let_go( $run->id );
		$start = microtime( true );
		$this->assertSame( 'running', wp_work_on_run( $run, 20, 1 )->state );
		$this->assertGreaterThan( 0.9, microtime( true ) - $start );

		// The other one dies.
		$GLOBALS['wpdb']->query( "UPDATE {$GLOBALS['wpdb']->runs} SET worker_until = 1" );
		$this->assertSame( 'mine', wp_work_on_run( $run, 20, 5 )->result );
	}

	/**
	 * Registers a type that works inside of others.
	 */
	private function register_inner( callable $callback, ?callable $cancel = null, bool $is_allowed = true ): void {
		wp_unregister_run_type( 'test/inner' );
		wp_register_run_type(
			'test/inner',
			array(
				'callback'            => $callback,
				'permission_callback' => static fn() => $is_allowed,
				'cancel_callback'     => $cancel,
			)
		);
	}

	public function test_a_type_works_inside_of_a_run_with_its_own_names() {
		$calls = array();
		$this->register_inner(
			static function ( WP_Run $run ) use ( &$calls ) {
				$run->step(
					'same-name',
					static function () use ( &$calls, $run ) {
						$calls[] = $run->input;
					}
				);
				$run->save( $run->saved . $run->input );
				$run->append( 'text', $run->input );
				if ( strlen( $run->saved ) < 2 ) {
					$run->pause();
				}
				return array( $run->saved, $run->get_last_event( 'text' )['data'] );
			}
		);
		$run = $this->start(
			static function ( WP_Run $run ) {
				$run->step( 'same-name', static fn() => 1 );
				$run->append( 'text', 'outer' );
				$results = array( $run->run( 'one', 'test/inner', 'a' ), $run->run( 'two', 'test/inner', 'b' ) );
				return array( $results, $run->saved, $run->get_last_event( 'text' )['data'] );
			}
		);
		for ( $i = 0; $i < 5 && ! $run->is_over(); $i++ ) {
			wp_work_on_run( $run );
		}
		$this->assertSame( array( array( array( 'aa', 'a' ), array( 'bb', 'b' ) ), null, 'outer' ), $run->result );
		$this->assertSame( array( 'a', 'b' ), $calls, 'Each step happens once.' );
		$this->assertSame( 3, $i );
		$parts = array_unique( wp_list_pluck( wp_list_filter( $run->get_events(), array( 'type' => 'text' ) ), 'part' ) );
		$this->assertSame( array( '', 'one', 'two' ), array_values( $parts ) );
	}

	public function test_a_run_that_a_step_starts_works_inside_of_it() {
		$this->register_inner( static fn( WP_Run $run ) => $run->ask( 'ok', array( 'message' => 'Ok?' ) ) . $run->input );
		$starts = 0;
		$start  = static function () use ( &$starts ) {
			++$starts;
			return wp_start_run( 'test/inner', '!' );
		};
		$run    = $this->start( static fn( WP_Run $run ) => $run->step( 'ability', $start ) );
		wp_work_on_run( $run );
		$this->assertSame( 'waiting', $run->state );
		$this->assertSame( array( 'ability/ok' ), array_keys( $run->get_questions() ), 'It is a question of the outer run.' );
		$this->assertCount( 1, WP_Run_Store::find( self::$owner ), 'There is only one run.' );

		$run->answer( 'ability/ok', 'yes' );
		$this->assertSame( 'yes!', wp_work_on_run( $run )->result );
		$this->assertSame( 1, $starts );
	}

	public function test_canceling_also_stops_what_works_inside() {
		$canceled = array();
		$this->register_inner(
			static fn( WP_Run $run ) => 'done' === $run->input ? 1 : $run->pause(),
			static function ( WP_Run $run ) use ( &$canceled ) {
				$canceled[] = $run->input;
			}
		);
		$run = $this->start(
			static function ( WP_Run $run ) {
				$run->run( 'one', 'test/inner', 'done' );
				$run->run( 'two', 'test/inner', 'open' );
			}
		);
		wp_work_on_run( $run )->cancel();
		$this->assertSame( array( 'open' ), $canceled );
	}

	public function test_work_inside_needs_the_rights_and_can_fail_alone() {
		$outer = static fn( WP_Run $run ) => $run->run( 'one', 'test/inner' )->get_error_code();
		$this->register_inner( static fn() => 1, null, false );
		$this->assertSame( 'run_forbidden', wp_work_on_run( $this->start( $outer ) )->result );

		$this->register_inner(
			static function () {
				throw new Error( 'x' );
			}
		);
		$this->assertSame( 'run_exception', wp_work_on_run( $this->start( $outer ) )->result );

		wp_unregister_run_type( 'test/inner' );
		$this->assertSame( 'run_unknown_type', wp_work_on_run( $this->start( $outer ) )->result );
	}

	public function test_a_long_run_lets_others_go_first() {
		global $wpdb;
		$long = $this->start( static fn( WP_Run $run ) => $run->pause() );
		$next = $this->start( static fn() => 1 );
		wp_work_on_run( $long );
		$this->assertSame( 'running', $long->state );
		$wpdb->query( $wpdb->prepare( "UPDATE $wpdb->runs SET state_since = state_since - IF( id = %s, 200, 100 )", $long->id ) );
		$this->work_again( $long );
		$this->assertSame( 'queued', $long->state );
		$this->assertSame( $next->id, WP_Run_Store::get_next() );
	}

	public function test_a_new_run_with_a_browser_goes_first_after_the_current_step() {
		$short = null;
		$done  = array();
		$long  = $this->start(
			function ( WP_Run $run ) use ( &$short, &$done ) {
				$run->step(
					'one',
					function () use ( &$short, &$done ) {
						$done[] = 'one';
						// Somebody asks for something short, and watches it.
						$short = $this->start( static fn() => 'short', null, array( 'watched' => true ) );
						usleep( 1100000 );
					}
				);
				$run->step(
					'two',
					static function () use ( &$done ) {
						$done[] = 'two';
					}
				);
				return 'long';
			}
		);
		wp_work_on_run( $long );
		$this->assertSame( array( 'one' ), $done );
		$this->assertSame( 'queued', $long->state );

		// The browser of the long one asks again at once, also for the same person.
		$this->assertFalse( WP_Run_Worker::work( $long->id, 5 ) );
		$this->assertSame( 'short', wp_work_on_run( $short )->result );
		$this->assertSame( 'long', wp_work_on_run( $long )->result );
		$this->assertSame( array( 'one', 'two' ), $done );
	}

	public function test_a_run_keeps_its_place_from_one_that_has_started_and_from_one_without_a_browser() {
		$other = $this->start( static fn() => 1 );
		$run   = $this->start( static fn() => 1 );
		WP_Run_Store::claim( $run->id, 'w' );
		WP_Run_Store::let_go( $run->id );
		if ( 'running' !== WP_Run_Store::get( $run->id )['state'] ) {
			WP_Run_Store::change_state( $run->id, array( 'queued' ), 'running' );
		}
		$this->assertFalse( WP_Run_Store::has_waiting( $run->id, true ), 'Nobody watches the other one.' );
		$this->assertTrue( WP_Run_Store::has_waiting( $run->id, false ), 'It gets a turn later.' );

		WP_Run_Store::want( $other->id );
		$this->assertTrue( WP_Run_Store::has_waiting( $run->id, true ) );
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->runs, array( 'worker_since' => 5 ), array( 'id' => $other->id ) );
		$this->assertFalse( WP_Run_Store::has_waiting( $run->id, true ), 'It is as long as this one, and both would only interrupt each other.' );

		add_filter( 'wp_max_runs', static fn() => 2 );
		$this->assertFalse( WP_Run_Store::has_waiting( $run->id, false ), 'There is another place.' );
	}

	/**
	 * A visit that has sent its answer. PHPUnit has no answer that it could end.
	 */
	private static function visit( bool $is_due = true ): void {
		( new ReflectionProperty( WP_Run_Worker::class, 'has_looked' ) )->setValue( null, false );
		WP_Run_Worker::continue_after_visit( $is_due );
	}

	public function test_a_visit_finds_a_new_worker_when_php_died() {
		$requests = 0;
		remove_all_filters( 'pre_http_request' );
		add_filter(
			'pre_http_request',
			static function ( $pre, $args ) use ( &$requests ) {
				$requests += 'continue_run' === ( $args['body']['action'] ?? '' ) ? 1 : 0;
				return new WP_Error( 'no', 'timed out' );
			},
			10,
			2
		);
		$run = $this->start( static fn() => 1 );
		$this->assertIsArray( WP_Run_Store::claim( $run->id, '1-alive' ) );
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->runs, array( 'wanted_until' => 0 ), array( 'id' => $run->id ) );
		self::visit();
		$this->assertSame( 0, $requests, 'Its worker is alive.' );

		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->runs, array( 'worker_until' => time() - 1 ), array( 'id' => $run->id ) );
		self::visit();
		$this->assertSame( 1, $requests );
		WP_Run_Worker::continue_after_visit( true );
		$this->assertSame( 1, $requests, 'Once in each request is enough.' );
		$this->assertFalse( $run->is_over(), 'The visit does not do it itself.' );
	}

	public function test_a_visit_goes_on_without_loopback_while_visitors_have_a_place() {
		WP_Run_Worker::set_loopback_error( '403' );
		$has_time = array();
		$run      = $this->start(
			static function ( WP_Run $run ) use ( &$has_time ) {
				$worker  = ( new ReflectionMethod( $run, 'worker' ) )->invoke( $run, 'test' );
				$started = new ReflectionProperty( $worker, 'started' );
				foreach ( array( 5, WP_Run_Worker::LIMIT_WITH_BROWSER + 1 ) as $seconds ) {
					$started->setValue( $worker, microtime( true ) - $seconds );
					foreach ( array( false, array( 'idle-processes' => 0 ), array( 'idle-processes' => 1 ) ) as $GLOBALS['test_fpm_status'] ) {
						$has_time[] = $run->has_time();
					}
				}
				$has_time[] = $run->has_time( WP_Run_Worker::get_limit() + 10 );
				return 1;
			}
		);
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->runs, array( 'wanted_until' => 0 ), array( 'id' => $run->id ) );
		$GLOBALS['test_fpm_status'] = array( 'idle-processes' => 0 );
		self::visit( false );
		$run->refresh();
		$this->assertSame( array( 'queued', array() ), array( $run->state, $has_time ), 'Somebody has worked a moment ago, and others need the place.' );
		self::visit();
		$run->refresh();
		$this->assertSame( 'completed', $run->state );
		$this->assertSame( array( true, true, true, false, false, true, false ), $has_time );
		unset( $GLOBALS['test_fpm_status'] );
	}

	public function test_the_next_visit_is_due_sooner_when_loopback_does_not_work() {
		wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, WP_Run_Worker::CRON_HOOK );
		WP_Run_Worker::set_loopback_error( null );
		$this->assertGreaterThan( time() + 4 * MINUTE_IN_SECONDS, wp_next_scheduled( WP_Run_Worker::CRON_HOOK ) );
		WP_Run_Worker::set_loopback_error( '403' );
		$this->assertLessThanOrEqual( time() + MINUTE_IN_SECONDS, wp_next_scheduled( WP_Run_Worker::CRON_HOOK ) );

		wp_clear_scheduled_hook( WP_Run_Worker::CRON_HOOK );
		WP_Run_Worker::set_loopback_error( '403' );
		$this->assertFalse( wp_next_scheduled( WP_Run_Worker::CRON_HOOK ), 'Nothing is scheduled on a site without runs.' );
	}

	public function test_a_visit_between_two_others_stops_when_somebody_needs_the_place() {
		WP_Run_Worker::set_loopback_error( '403' );
		$did                        = array();
		$GLOBALS['test_fpm_status'] = array( 'idle-processes' => 1 );
		$run                        = $this->start(
			static function ( WP_Run $run ) use ( &$did ) {
				$did[] = $run->has_time();
				// This one can not stop in the middle.
				$run->needs_long();
				$did[] = 'long';
				return 1;
			}
		);
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->runs, array( 'wanted_until' => 0 ), array( 'id' => $run->id ) );
		$due = time() + 30;
		wp_clear_scheduled_hook( WP_Run_Worker::CRON_HOOK );
		wp_schedule_single_event( $due, WP_Run_Worker::CRON_HOOK );
		self::visit( false );
		self::visit( false );
		$this->assertSame( array( true ), $did, 'The second visit knows that it can not do it.' );
		$this->assertSame( $due, wp_next_scheduled( WP_Run_Worker::CRON_HOOK ), 'Then a visit gets the place in any case.' );
		$GLOBALS['test_fpm_status'] = array( 'idle-processes' => 2 );
		self::visit( false );
		$this->assertSame( array( true, true, 'long' ), $did );
		unset( $GLOBALS['test_fpm_status'] );
	}

	public function test_cron_continues_runs_and_stops_when_there_are_none() {
		$this->start( static fn() => 1 );
		$this->assertIsInt( wp_next_scheduled( WP_Run_Worker::CRON_HOOK ) );
		do_action( WP_Run_Worker::CRON_HOOK );
		$this->assertSame( 1, WP_Run_Store::count( 'completed' ) );
		do_action( WP_Run_Worker::CRON_HOOK );
		wp_clear_scheduled_hook( WP_Run_Worker::CRON_HOOK );
		do_action( WP_Run_Worker::CRON_HOOK );
		$this->assertFalse( wp_next_scheduled( WP_Run_Worker::CRON_HOOK ) );
	}

	public function test_the_same_key_returns_the_same_run() {
		$first = $this->start( static fn() => 1, 'a', array( 'key' => 'k' ) );
		$this->assertSame( $first->id, $this->start( static fn() => 1, 'a', array( 'key' => 'k' ) )->id );
		$this->assertNotSame( $first->id, $this->start( static fn() => 1, 'a', array( 'key' => 'other' ) )->id );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertNotSame( $first->id, $this->start( static fn() => 1, 'a', array( 'key' => 'k' ) )->id );
	}

	public function test_a_run_is_only_for_its_owner() {
		$run = $this->start( static fn() => get_current_user_id() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$admin = get_current_user_id();
		$this->assertNull( wp_get_run( $run->id ) );

		WP_Run_Worker::work( $run->id, 5 );
		$this->assertSame( $admin, get_current_user_id(), 'The user from before is back.' );
		$run->refresh();
		$this->assertSame( self::$owner, $run->result, 'It works as its owner.' );
	}

	public function test_the_user_from_before_is_back_after_an_exception() {
		$run = $this->start(
			static function () {
				throw new Exception( 'x' );
			}
		);
		wp_set_current_user( 0 );
		WP_Run_Worker::work( $run->id, 5 );
		$this->assertSame( 0, get_current_user_id() );
	}

	public function test_somebody_without_the_right_can_not_start() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 'run_forbidden', wp_start_run( 'test/work' )->get_error_code() );
		$this->assertSame( 'run_unknown_type', wp_start_run( 'test/other' )->get_error_code() );
	}

	public function test_a_run_ends_when_its_owner_loses_the_right() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $user_id );
		$run = $this->start(
			static function ( WP_Run $run ) use ( $user_id ) {
				$run->append( 'text', 'a' );
				get_userdata( $user_id )->set_role( 'subscriber' );
				$run->append( 'text', 'b' );
				return 'wrong';
			}
		);
		wp_work_on_run( $run );
		$this->assertSame( 'failed', $run->state );
		$this->assertSame( 'run_forbidden', $run->result->get_error_code() );
		$this->assertSame( array( 'text', 'failed', 'change' ), $this->get_types( $run ), 'The new role is in the log, also when it ended the run.' );
	}

	public function test_a_run_ends_with_its_owner() {
		$action = new MockAction();
		add_action( 'test_run_canceled', array( $action, 'action' ) );
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $user_id );
		$run = $this->start(
			static function ( WP_Run $run ) use ( $user_id ) {
				$run->append( 'text', 'a' );
				self::delete_user( $user_id );
				$run->append( 'text', 'b' );
				return 'wrong';
			}
		);
		wp_work_on_run( $run );
		$this->assertNull( WP_Run_Store::get( $run->id ) );
		$this->assertSame( array(), WP_Run_Store::get_events( $run->id, 0, 10 ) );
		$this->assertSame( 1, $action->get_call_count() );
	}

	public function test_a_run_waits_when_its_owner_logs_out() {
		$log_in = static function () {
			$expires = time() + DAY_IN_SECONDS;
			$token   = WP_Session_Tokens::get_instance( self::$owner )->create( $expires );

			$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( self::$owner, $expires, 'logged_in', $token );
			return $token;
		};

		$token = $log_in();
		$run   = $this->start(
			static function ( WP_Run $run ) use ( $token ) {
				if ( ! $run->saved ) {
					$run->save( true );
					WP_Session_Tokens::get_instance( self::$owner )->destroy( $token );
				}
				$run->append( 'text', 'b' );
				return 'done';
			}
		);
		$this->assertStringNotContainsString( $token, (string) wp_json_encode( WP_Run_Store::get( $run->id ) ) );

		wp_work_on_run( $run );
		$this->assertSame( 'waiting', $run->state );
		$this->assertSame( array( 'question' ), $this->get_types( $run ) );

		$log_in();
		$this->assertTrue( $run->answer( array_key_first( $run->get_questions() ), true ) );
		$this->assertSame( 'done', wp_work_on_run( $run )->result );
	}

	public function test_a_session_that_gets_too_old_does_not_stop_a_run() {
		$expires                     = time() + 100;
		$token                       = WP_Session_Tokens::get_instance( self::$owner )->create( $expires );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( self::$owner, $expires, 'logged_in', $token );

		$run      = $this->start( static fn() => 'done' );
		$settings = json_decode( WP_Run_Store::get( $run->id )['context'], true );

		$settings['origin']['session']['expires'] = time() - 1;
		WP_Run_Store::set_context( $run->id, wp_json_encode( $settings ) );
		delete_user_meta( self::$owner, 'session_tokens' );
		$this->assertSame( 'done', wp_work_on_run( $run )->result );
	}

	public function test_a_run_ends_with_the_connection_of_its_app() {
		list( , $password ) = WP_Application_Passwords::create_new_application_password( self::$owner, array( 'name' => 'App' ) );

		$GLOBALS['wp_rest_application_password_uuid'] = $password['uuid'];

		$run = $this->start( static fn() => 1 );
		unset( $GLOBALS['wp_rest_application_password_uuid'] );
		$this->assertSame( 'queued', $run->state );

		WP_Application_Passwords::delete_application_password( self::$owner, $password['uuid'] );
		$run->refresh();
		$this->assertSame( 'failed', $run->state );
		$this->assertSame( 'run_disconnected', $run->result->get_error_code() );
	}

	/**
	 * Registers a limit like the one of an access token: without it, everything is allowed.
	 *
	 * @param string[] $current The scopes of this request. Changes with it.
	 */
	private function register_limit( ?array &$current ): void {
		wp_register_run_limit(
			'test-token',
			array(
				'get'   => static function () use ( &$current ) {
					return $current ?? 'none';
				},
				'apply' => static function ( array $scopes, callable $work ) use ( &$current ) {
					$before  = $current;
					$current = $scopes;
					try {
						return $work();
					} finally {
						$current = $before;
					}
				},
			)
		);
	}

	public function test_every_slice_has_the_limits_of_the_request_that_started_the_run() {
		$current = array( 'read' );
		$this->register_limit( $current );

		$seen    = array();
		$run     = $this->start(
			static function ( WP_Run $run ) use ( &$current, &$seen ) {
				$run->append( 'text' );
				$seen[] = $current;
				return count( $seen ) < 3 ? $run->pause() : true;
			}
		);
		$current = null;
		wp_work_on_run( wp_work_on_run( $run ) );
		$this->assertNull( $current, 'They end with the slice, also after an exception.' );

		wp_work_on_run( $run );
		$this->assertSame( array( array( 'read' ), array( 'read' ), array( 'read' ) ), $seen );
		WP_Run_Owner::unregister_limit( 'test-token' );
	}

	/**
	 * A browser starts a run while an app looks at it, and the other way around. Each run keeps its own limits.
	 */
	public function test_browser_and_app_do_not_mix_their_limits() {
		$current = null;
		$seen    = array();
		$this->register_limit( $current );
		$work = static function ( WP_Run $run ) use ( &$current, &$seen ) {
			$run->append( 'text' );
			$seen[ $run->input ][] = $current;
			return count( $seen[ $run->input ] ) < 2 ? $run->pause() : true;
		};

		$of_user = $this->start( $work, 'user' );
		wp_work_on_run( $of_user );
		$current = array( 'read' );
		$this->assertSame( 'running', wp_work_on_run( $of_user )->state, 'The app does not do it.' );
		$current = null;
		$this->assertSame( 'completed', wp_work_on_run( $of_user )->state );

		$current = array( 'read' );
		$of_app  = $this->start( $work, 'app' );
		wp_work_on_run( $of_app );
		$current = null;
		$this->assertSame( 'completed', wp_work_on_run( $of_app )->state );

		$this->assertSame(
			array(
				'user' => array( null, null ),
				'app'  => array( array( 'read' ), array( 'read' ) ),
			),
			$seen
		);
		WP_Run_Owner::unregister_limit( 'test-token' );
	}

	/**
	 * @dataProvider data_unknown_origins
	 */
	public function test_a_run_does_not_work_when_nobody_knows_its_origin( ?string $settings ) {
		$calls = 0;
		$run   = $this->start(
			static function () use ( &$calls ) {
				++$calls;
			}
		);
		WP_Run_Store::set_context( $run->id, (string) $settings );
		wp_work_on_run( $run );
		$this->assertSame( 'failed', $run->state );
		$this->assertContains( $run->result->get_error_code(), array( 'run_origin_unknown', 'run_limit_missing' ) );
		$this->assertSame( 0, $calls );
	}

	public function data_unknown_origins(): array {
		return array(
			'nothing'               => array( '' ),
			'no origin'             => array( '{"context":{}}' ),
			'broken JSON'           => array( '{"origin":{"kind":"browser","limits":[]' ),
			'no kind'               => array( '{"origin":{"limits":{}}}' ),
			'no limits'             => array( '{"origin":{"kind":"browser"}}' ),
			'a limit that is null'  => array( '{"origin":{"kind":"other","limits":{"x":null}}}' ),
			'a limit that is false' => array( '{"origin":{"kind":"other","limits":{"x":false}}}' ),
		);
	}

	public function test_no_run_starts_when_a_limit_is_unclear() {
		wp_register_run_limit(
			'test-token',
			array(
				'get'   => static fn() => null,
				'apply' => '__return_null',
			)
		);
		$run = wp_start_run( 'test/work' );
		WP_Run_Owner::unregister_limit( 'test-token' );
		$this->assertSame( 'run_limit_unclear', $run->get_error_code() );
	}

	public function test_every_run_says_where_it_is_from() {
		$this->assertSame( 'other', $this->start( static fn() => 1 )->get_origin()['kind'] );
		add_filter( 'wp_doing_cron', '__return_true' );
		$this->assertSame( 'cron', $this->start( static fn() => 1 )->get_origin()['kind'] );
	}

	public function test_a_run_that_a_run_starts_has_its_limits() {
		$current = array( 'read' );
		$this->register_limit( $current );
		$child   = null;
		$run     = $this->start(
			function () use ( &$child ) {
				$child = $this->start( static fn() => 1 );
			}
		);
		$current = null;
		wp_work_on_run( $run );
		$this->assertSame( array( 'read' ), $child->get_origin()['limits']['test-token'] );
		WP_Run_Owner::unregister_limit( 'test-token' );
	}

	public function test_a_run_does_not_work_without_its_limits() {
		$current = array( 'read' );
		$this->register_limit( $current );
		$calls = 0;
		$run   = $this->start(
			static function () use ( &$calls ) {
				++$calls;
			}
		);
		WP_Run_Owner::unregister_limit( 'test-token' );

		wp_work_on_run( $run );
		$this->assertSame( 'failed', $run->state );
		$this->assertSame( 'run_limit_missing', $run->result->get_error_code() );
		$this->assertSame( 0, $calls );
	}

	public function test_a_limit_can_refuse() {
		wp_register_run_limit(
			'test-token',
			array(
				'get'   => static fn() => array(),
				'apply' => static fn() => new WP_Error( 'disconnected', 'x' ),
			)
		);
		$run = wp_work_on_run( $this->start( static fn() => 'wrong' ) );
		WP_Run_Owner::unregister_limit( 'test-token' );
		$this->assertSame( 'disconnected', $run->result->get_error_code() );
	}

	public function test_the_one_who_starts_a_run_can_not_change_its_limits() {
		$current = array( 'read' );
		$this->register_limit( $current );
		$run = $this->start(
			static fn() => 1,
			null,
			array(
				'context' => array(
					'origin' => array(),
					'limits' => array(),
				),
			)
		);
		$this->assertSame( array( 'read' ), $run->get_origin()['limits']['test-token'] );
		WP_Run_Owner::unregister_limit( 'test-token' );
	}

	public function test_only_a_person_can_agree_when_the_question_says_so() {
		$run = wp_work_on_run(
			$this->start(
				static fn( WP_Run $run ) => $run->ask(
					'publish',
					array(
						'message'       => 'Publish?',
						'is_for_person' => true,
					)
				)
			)
		);
		$this->assertSame( 'run_needs_login', $run->answer( 'publish', true )->get_error_code() );

		$expires = time() + 100;
		$token   = WP_Session_Tokens::get_instance( self::$owner )->create( $expires );

		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( self::$owner, $expires, 'logged_in', $token );
		// What the run does is not the person, also when a browser started it.
		$answer = null;
		wp_work_on_run(
			$this->start(
				static function () use ( &$answer, $run ) {
					$answer = $run->answer( 'publish', true );
				}
			)
		);
		$this->assertSame( 'run_needs_login', $answer->get_error_code() );

		$this->assertTrue( $run->answer( 'publish', true ) );
	}

	public function test_has_the_newest_progress() {
		$run = $this->start(
			static function ( WP_Run $run ) {
				$run->append(
					'progress',
					array(
						'done'  => 1,
						'total' => 2,
					)
				);
				$run->append( 'progress', array( 'done' => 2 ) );
				$run->append( 'text', 'x' );
				return 'end';
			}
		);
		$this->assertNull( $run->get_progress() );
		$json = json_decode( wp_json_encode( wp_work_on_run( $run ) ), true );
		$this->assertSame( 2, $json['progress']['done'] );
		$this->assertEqualsWithDelta( time(), $json['progress']['time'], 5 );
		$this->assertSame( 'end', $json['result'] );
		$this->assertStringContainsString( '"questions":{}', wp_json_encode( $run ) );
	}

	public function test_a_ticket_is_good_once_and_for_one_run() {
		$run    = $this->start( static fn() => 1 );
		$other  = $this->start( static fn() => 1 );
		$ticket = WP_Run_Store::create_ticket( $run->id );

		$this->assertStringNotContainsString( $ticket, (string) wp_json_encode( WP_Run_Store::get( $run->id ) ) );
		$this->assertFalse( WP_Run_Store::use_ticket( $other->id, $ticket ) );
		$this->assertTrue( WP_Run_Store::use_ticket( $run->id, $ticket ) );
		$this->assertFalse( WP_Run_Store::use_ticket( $run->id, $ticket ) );
		$this->assertFalse( WP_Run_Store::use_ticket( $run->id, '' ) );

		$ticket = WP_Run_Store::create_ticket( $run->id );
		$this->assertFalse( WP_Run_Store::use_ticket( $run->id, ( time() - HOUR_IN_SECONDS ) . strstr( $ticket, '-' ) ) );
	}

	public function test_the_request_of_the_site_to_itself_says_nothing_in_its_address() {
		$request = null;
		remove_all_filters( 'pre_http_request' );
		add_filter(
			'pre_http_request',
			static function ( $response, $args, $url ) use ( &$request ) {
				$request = array( $url, $args );
				return new WP_Error( 'x', 'Could not connect' );
			},
			10,
			3
		);
		$run = $this->start( static fn() => 1 );
		WP_Run_Worker::expect();
		$this->assertStringNotContainsString( $run->id, $request[0] );
		$this->assertSame( array(), $request[1]['cookies'] );
		$this->assertSame( $run->id, $request[1]['body']['run'] );
		$this->assertFalse( WP_Run_Worker::has_loopback(), 'It does not try again for a while.' );
	}

	public function test_two_deaths_after_the_same_time_are_a_limit() {
		$learn = new ReflectionMethod( WP_Run_Worker::class, 'learn_from_death' );
		if ( PHP_VERSION_ID < 80100 ) {
			$learn->setAccessible( true );
		}
		$this->assertSame( 240, WP_Run_Worker::get_limit() );
		$learn->invoke( null, 58 );
		$learn->invoke( null, 12 );
		$this->assertSame( 240, WP_Run_Worker::get_limit() );
		$learn->invoke( null, 58 );
		$learn->invoke( null, 57 );
		$this->assertSame( 50, WP_Run_Worker::get_limit() );
	}

	public function test_old_runs_are_deleted() {
		global $wpdb;
		$old = wp_work_on_run( $this->start( static fn() => 1 ) );
		$new = wp_work_on_run( $this->start( static fn() => 1 ) );
		$wpdb->update( $wpdb->runs, array( 'expires' => 1 ), array( 'id' => $old->id ) );
		do_action( 'wp_scheduled_delete' );
		$this->assertNull( WP_Run_Store::get( $old->id ) );
		$this->assertSame( array(), $old->get_events() );
		$this->assertNotNull( WP_Run_Store::get( $new->id ) );
	}

	public function test_personal_data_can_be_exported_and_erased() {
		$run   = wp_work_on_run(
			$this->start(
				static function ( WP_Run $run ) {
					$run->append( 'text', 'What I said' );
				},
				'My question'
			)
		);
		$email = get_userdata( self::$owner )->user_email;

		$exporter = apply_filters( 'wp_privacy_personal_data_exporters', array() )['wordpress-runs'];
		$export   = call_user_func( $exporter['callback'], $email, 1 );
		$this->assertTrue( $export['done'] );
		$this->assertCount( 1, $export['data'] );
		$json = wp_json_encode( $export['data'] );
		$this->assertStringContainsString( 'My question', $json );
		$this->assertStringContainsString( 'What I said', $json );

		$eraser = apply_filters( 'wp_privacy_personal_data_erasers', array() )['wordpress-runs'];
		$this->assertSame( 1, call_user_func( $eraser['callback'], $email, 1 )['items_removed'] );
		$this->assertNull( WP_Run_Store::get( $run->id ) );
		$this->assertSame( array(), $run->get_events() );
	}
}
