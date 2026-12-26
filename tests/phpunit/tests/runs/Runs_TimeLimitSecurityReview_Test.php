<?php

/**
 * Tests how long a run may work, and questions that do not stop it.
 *
 * @group runs
 *
 * @covers ::wp_get_run_time_limit
 * @covers WP_Run
 * @covers WP_Run_Store::get_worked
 */
class Runs_TimeLimitSecurityReview_Test extends WP_UnitTestCase {

	/**
	 * What the run does.
	 *
	 * @var callable
	 */
	private $work;

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		wp_register_run_type(
			'test/time-review',
			array(
				'show_in_rest'        => true,
				'is_request'          => true,
				'permission_callback' => '__return_true',
				'callback'            => fn( WP_Run $run ) => ( $this->work )( $run ),
			)
		);
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'no', 'timed out' ) );
	}

	public function tear_down() {
		unset( $_COOKIE[ LOGGED_IN_COOKIE ], $GLOBALS['wp_rest_application_password_uuid'] );
		wp_unregister_run_type( 'test/time-review' );
		parent::tear_down();
	}

	private function as_person( int $user_id = 0 ): void {
		$user_id = $user_id ? $user_id : get_current_user_id();
		wp_set_current_user( $user_id );
		$token                       = WP_Session_Tokens::get_instance( $user_id )->create( time() + HOUR_IN_SECONDS );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $user_id, time() + HOUR_IN_SECONDS, 'logged_in', $token );
	}

	private const EARLY = array(
		'message'       => 'More time?',
		'schema'        => array( 'type' => 'boolean' ),
		'is_for_person' => true,
	);

	/** What WP_Run::answer() does in another request, at this moment. */
	private function answer_from_outside( WP_Run $run, string $name, bool $answer ): void {
		$fresh = new WP_Run( WP_Run_Store::get( $run->id ) );
		$this->assertArrayHasKey( $name, $fresh->get_questions(), 'The person can answer now.' );
		WP_Run_Store::append(
			$run->id,
			'answer',
			array(
				'name'   => $name,
				'answer' => $answer,
				'user'   => get_current_user_id(),
			)
		);
		WP_Run_Store::change_state( $run->id, array( 'waiting' ), 'queued' );
	}

	/** X1: PHP died right after the final question. The next worker has loaded the events, and then the person answers. */
	public function test_x1_an_answer_between_the_events_and_the_final_question_is_not_lost() {
		$slice      = 0;
		$this->work = function ( WP_Run $run ) use ( &$slice ) {
			++$slice;
			$early = $run->ask_early( 'time-1', self::EARLY );
			if ( 1 === $slice ) {
				// The final question is written, and PHP dies before the run waits: ask() has not changed the state.
				$worker = ( new ReflectionMethod( $run, 'worker' ) )->invoke( $run, 'test' );
				( new ReflectionMethod( $worker, 'write' ) )->invoke(
					$worker,
					'question',
					array(
						'name'     => 'time-1',
						'question' => self::EARLY,
					)
				);
				$run->pause();
			}
			if ( 2 === $slice ) {
				$this->answer_from_outside( $run, 'time-1', true );
			}
			return $run->ask( 'time-1', self::EARLY ) ? 'yes' : 'no';
		};
		$run        = wp_start_run( 'test/time-review' );
		for ( $i = 0; $i < 4 && ! $run->is_over(); $i++ ) {
			$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->runs, array( 'not_before' => 0 ), array( 'id' => $run->id ) );
			wp_work_on_run( $run );
		}
		$this->assertSame( array( 'completed', 'yes' ), array( $run->state, $run->result ), 'Open questions: ' . wp_json_encode( $run->get_questions() ) );
	}

	/** X2: the answer to the early question comes while the run waits for another one. */
	public function test_ok_an_early_answer_wakes_up_nothing_wrong() {
		$this->as_person();
		$asked      = 0;
		$this->work = static function ( WP_Run $run ) use ( &$asked ) {
			$run->ask_early( 'time-1', self::EARLY );
			++$asked;
			$other = $run->ask(
				'other',
				array(
					'message'       => 'Delete it?',
					'schema'        => array( 'type' => 'boolean' ),
					'is_for_person' => true,
				)
			);
			return array( $other, $run->ask_early( 'time-1', self::EARLY ) );
		};
		$run        = wp_work_on_run( wp_start_run( 'test/time-review' ) );
		$this->assertSame( array( 'time-1', 'other' ), array_keys( $run->get_questions() ) );
		$this->assertTrue( $run->answer( 'time-1', true ) );
		wp_work_on_run( $run );
		$this->assertSame( array( 'waiting', array( 'other' ) ), array( $run->state, array_keys( $run->get_questions() ) ) );
		$this->assertWPError( $run->answer( 'time-1', false ), 'Only once.' );
		$this->assertTrue( $run->answer( 'other', false ) );
		$this->assertSame( array( false, true ), wp_work_on_run( $run )->result );
	}

	/** X3: who can not answer. */
	public function test_ok_nobody_else_gives_more_time() {
		$owner = get_current_user_id();
		$this->as_person();
		$tries      = array();
		$this->work = static function ( WP_Run $run ) use ( &$tries, $owner ) {
			$run->ask_early( 'time-1', self::EARLY );
			// Code of an ability, in the work.
			$tries['inside'] = wp_get_run( $run->id ) ? wp_get_run( $run->id )->answer( 'time-1', true ) : null;
			$tries['append'] = $run->append(
				'answer',
				array(
					'name'   => 'time-1',
					'answer' => true,
				)
			);
			return $run->ask( 'time-1', self::EARLY );
		};
		$this->setExpectedIncorrectUsage( 'WP_Run::append' );
		$run = wp_work_on_run( wp_start_run( 'test/time-review' ) );
		$this->assertSame( 'run_needs_login', $tries['inside']->get_error_code() );
		$this->assertSame( 0, $tries['append'] );
		$this->assertSame( 'waiting', $run->state );

		// An app of the same person.
		list( , $item )                               = WP_Application_Passwords::create_new_application_password( $owner, array( 'name' => 'App' ) );
		$GLOBALS['wp_rest_application_password_uuid'] = $item['uuid'];
		$this->assertWPError( $run->answer( 'time-1', true ) );
		unset( $GLOBALS['wp_rest_application_password_uuid'] );
		// No cookie, such as WP-CLI or cron.
		$cookie = $_COOKIE[ LOGGED_IN_COOKIE ];
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		$this->assertWPError( $run->answer( 'time-1', true ) );
		// Another administrator.
		$this->as_person( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertNull( wp_get_run( $run->id ) );
		$this->as_person( $owner );
		$this->assertTrue( $run->answer( 'time-1', true ) );
		$this->assertTrue( wp_work_on_run( $run )->result );
	}

	/** X4: what an app can send as the time. */
	public function test_ok_the_time_that_an_app_sends() {
		foreach ( array( PHP_INT_MAX, '99999999999999999999', 1e15, -1, 0, 'x', array( 1 ), true, null ) as $value ) {
			$request = new WP_REST_Request( 'POST', '/wp/v2/runs' );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body(
				wp_json_encode(
					array(
						'type'       => 'test/time-review',
						'time_limit' => $value,
						'context'    => array( 'time_limit' => 9999999 ),
					)
				)
			);
			$data = rest_do_request( $request )->get_data();
			$got  = $data['time_limit'] ?? null;
			$this->assertTrue( null === $got || ( $got >= 60 && $got <= 4 * HOUR_IN_SECONDS ), wp_json_encode( array( $value, $got ) ) );
		}
		$request = new WP_REST_Request( 'POST', '/wp/v2/runs' );
		$request->set_body_params(
			array(
				'type'       => 'test/time-review',
				'key'        => 'a',
				'time_limit' => 60,
			)
		);
		rest_do_request( $request );
		$request->set_body_params(
			array(
				'type'       => 'test/time-review',
				'key'        => 'a',
				'time_limit' => 14400,
			)
		);
		$this->assertSame( 60, rest_do_request( $request )->get_data()['time_limit'], 'The same run keeps its time.' );
	}

	/** X5: the time in many slices, with dead workers and breaks, is never less than the work, and never negative. */
	public function test_ok_the_time_adds_up() {
		global $wpdb;
		$move = static fn( int $seconds, bool $is_working ) => $wpdb->query( $wpdb->prepare( 'UPDATE %i SET state_since = state_since - %d, worker_seen = GREATEST( %d, worker_seen ) - %d, worker_until = 0, not_before = 0', $wpdb->runs, $seconds, $seconds, $is_working ? 0 : $seconds ) );
		$run  = wp_start_run( 'test/time-review' );
		$real = 0;
		$gaps = 0;
		mt_srand( 7 );
		for ( $i = 1; $i <= 40; $i++ ) {
			$this->assertIsArray( WP_Run_Store::claim( $run->id, "w$i" ), "Slice $i" );
			$work  = mt_rand( 1, 200 );
			$real += $work;
			$move( $work, true );
			$gap = mt_rand( 0, 5000 );
			// A worker gives the lock back at its end, and the database does it when PHP dies.
			WP_Run_Store::let_go( $run->id );
			if ( 0 === $i % 3 ) {
				WP_Run_Store::change_state( $run->id, array( 'running' ), 'queued' );
			} else {
				// PHP died, and nobody came for a while. Up to a minute of that counts.
				$gaps += min( 60, $gap );
				$move( $gap, false );
			}
			$worked = $run->get_worked();
			$this->assertGreaterThanOrEqual( 0, $worked );
		}
		$this->assertIsArray( WP_Run_Store::claim( $run->id, 'last' ) );
		$this->assertGreaterThanOrEqual( $real - 5, $run->get_worked() );
		$this->assertLessThanOrEqual( $real + $gaps + 60, $run->get_worked() );
	}

	/** X6: the words of the model are gone after the run gets short, and the reason stays. */
	public function test_ok_the_words_of_the_model_go_away() {
		$this->work = static fn() => new WP_Error( 'agent_stopped', 'Time.', array( 'missing' => 'WORDS OF THE MODEL' ) );
		$run        = wp_work_on_run( wp_start_run( 'test/time-review' ) );
		$this->assertSame( 'WORDS OF THE MODEL', wp_get_request( $run->id )['missing'] );
		$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( 'UPDATE %i SET expires = 1 WHERE id = %s', $GLOBALS['wpdb']->runs, $run->id ) );
		_wp_delete_old_runs();
		$row = wp_json_encode( $GLOBALS['wpdb']->get_results( $GLOBALS['wpdb']->prepare( 'SELECT * FROM %i WHERE id = %s', $GLOBALS['wpdb']->runs, $run->id ) ) ) . wp_json_encode( $GLOBALS['wpdb']->get_results( $GLOBALS['wpdb']->prepare( 'SELECT * FROM %i WHERE run_id = %s', $GLOBALS['wpdb']->run_events, $run->id ) ) );
		$this->assertStringNotContainsString( 'WORDS', $row );
		$this->assertStringContainsString( 'Time.', $row );
	}
}
