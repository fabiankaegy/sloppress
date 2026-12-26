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
class Runs_TimeLimit_Test extends WP_UnitTestCase {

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
			'test/time',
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
		wp_unregister_run_type( 'test/time' );
		parent::tear_down();
	}

	/**
	 * Logs the person in, as a browser does it.
	 */
	private function log_in(): void {
		$user_id                     = get_current_user_id();
		$token                       = WP_Session_Tokens::get_instance( $user_id )->create( time() + HOUR_IN_SECONDS );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $user_id, time() + HOUR_IN_SECONDS, 'logged_in', $token );
	}

	/**
	 * Starts a run with the REST API, and returns the answer.
	 */
	private function request_run( int $seconds ): array {
		$request = new WP_REST_Request( 'POST', '/wp/v2/runs' );
		$request->set_body_params(
			array(
				'type'       => 'test/time',
				'time_limit' => $seconds,
			)
		);
		return rest_do_request( $request )->get_data();
	}

	private function use_app_password(): void {
		list( , $item ) = WP_Application_Passwords::create_new_application_password( get_current_user_id(), array( 'name' => 'App' ) );

		$GLOBALS['wp_rest_application_password_uuid'] = $item['uuid'];
	}

	public function test_the_site_has_a_default_and_a_highest_value() {
		$this->log_in();
		$this->assertSame( HOUR_IN_SECONDS, wp_start_run( 'test/time' )->time_limit );
		$this->assertSame( 90 * MINUTE_IN_SECONDS, wp_start_run( 'test/time', null, array( 'time_limit' => 90 * MINUTE_IN_SECONDS ) )->time_limit );
		$this->assertSame( 4 * HOUR_IN_SECONDS, wp_start_run( 'test/time', null, array( 'time_limit' => YEAR_IN_SECONDS ) )->time_limit );
		$this->assertSame( MINUTE_IN_SECONDS, wp_start_run( 'test/time', null, array( 'time_limit' => -5 ) )->time_limit );

		add_filter( 'wp_max_run_time_limit', static fn() => 10 * MINUTE_IN_SECONDS );
		$run = wp_start_run( 'test/time' );
		remove_all_filters( 'wp_max_run_time_limit' );
		$this->assertSame( 10 * MINUTE_IN_SECONDS, $run->time_limit, 'It is the one from its start.' );
	}

	public function test_a_person_can_choose_more_than_the_default() {
		$this->log_in();
		$run = $this->request_run( 3 * HOUR_IN_SECONDS );
		$this->assertSame( 3 * HOUR_IN_SECONDS, $run['time_limit'] );
		$this->assertArrayNotHasKey( 'time_limit_note', $run );

		$run = $this->request_run( 9 * HOUR_IN_SECONDS );
		$this->assertSame( 4 * HOUR_IN_SECONDS, $run['time_limit'] );
		$this->assertStringContainsString( 'the site does not allow more', $run['time_limit_note'] );
	}

	public function test_an_app_gets_the_default_at_most_and_learns_it() {
		// A browser of the same person can send its cookie too, and it is still the app that asks.
		$this->log_in();
		$this->use_app_password();
		$run = $this->request_run( 3 * HOUR_IN_SECONDS );
		$this->assertSame( HOUR_IN_SECONDS, $run['time_limit'] );
		$this->assertStringContainsString( 'Only a person who is logged in', $run['time_limit_note'] );

		$run = $this->request_run( 10 * MINUTE_IN_SECONDS );
		$this->assertSame( 10 * MINUTE_IN_SECONDS, $run['time_limit'], 'Less is always possible.' );
		$this->assertArrayNotHasKey( 'time_limit_note', $run );

		add_filter( 'wp_default_run_time_limit', static fn() => 2 * HOUR_IN_SECONDS );
		$this->assertSame( 2 * HOUR_IN_SECONDS, $this->request_run( 3 * HOUR_IN_SECONDS )['time_limit'], 'It is the default of the site.' );
	}

	/**
	 * Nobody is logged in with a browser, such as in WP-Cron.
	 */
	public function test_code_without_a_person_gets_the_default_at_most() {
		$this->assertSame( HOUR_IN_SECONDS, wp_start_run( 'test/time', null, array( 'time_limit' => 3 * HOUR_IN_SECONDS ) )->time_limit );
	}

	/**
	 * Only the time counts in which it works.
	 */
	public function test_waiting_does_not_count() {
		global $wpdb;
		$later      = static fn( int $seconds ) => $wpdb->query( $wpdb->prepare( 'UPDATE %i SET state_since = state_since - %d, worker_seen = GREATEST( %d, worker_seen ) - %d', $wpdb->runs, $seconds, $seconds, $seconds ) );
		$this->work = static function ( WP_Run $run ) use ( $later ) {
			if ( ! $run->has_step( 'long' ) ) {
				$run->step( 'long', static fn() => $later( 100 ) );
			}
			$run->ask( 'q', array( 'message' => 'Go on?' ) );
			return $run->get_worked();
		};
		$run        = wp_start_run( 'test/time' );
		$later( 5000 );
		$this->assertSame( 0, $run->get_worked() );

		wp_work_on_run( $run );
		$this->assertSame( 'waiting', $run->state );
		$later( 5000 );
		$this->assertEqualsWithDelta( 100, $run->get_worked(), 3 );

		$this->assertTrue( $run->answer( 'q', true ) );
		$later( 5000 );
		$this->assertEqualsWithDelta( 100, wp_work_on_run( $run )->result, 3 );
	}

	/**
	 * On a site without visits, nobody notices for hours that PHP died.
	 */
	public function test_the_time_without_a_worker_does_not_count() {
		global $wpdb;
		$this->work = static fn( WP_Run $run ) => $run->get_worked();
		$run        = wp_start_run( 'test/time' );
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET state = 'running', state_since = UNIX_TIMESTAMP() - 9100, worker = 'dead', worker_since = UNIX_TIMESTAMP() - 9100, worker_seen = UNIX_TIMESTAMP() - 9000, worker_until = UNIX_TIMESTAMP() - 8985", $wpdb->runs ) );
		$this->assertEqualsWithDelta( 160, wp_work_on_run( $run )->result, 3 );
	}

	public function test_an_early_question_does_not_stop_the_work() {
		$this->work = function ( WP_Run $run ) {
			$ask = static fn() => $run->ask_early( 'later', array( 'message' => 'And after that?' ) );
			$this->assertNull( $ask() );
			$this->assertNull( $ask() );

			$other = wp_get_run( $run->id );
			$this->assertSame( 'running', $other->state );
			$this->assertSame( array( 'later' ), array_keys( $other->get_questions() ) );
			$notifications = _wp_get_request_notifications(
				array(
					'exclude' => array(),
					'include' => null,
					'before'  => null,
					'number'  => 10,
				)
			);
			$this->assertSame( array( 'Goes on meanwhile', 'And after that?' ), array( $notifications[ $run->id ]['line'], $notifications[ $run->id ]['text'] ) );

			$this->assertTrue( $other->answer( 'later', 'Rest' ) );
			$this->assertSame( 'running', $other->state );
			$this->assertSame( array(), $other->get_questions() );
			$this->assertSame( 0, _wp_count_request_notifications( array() ) );
			$this->assertSame( 'run_no_question', $other->answer( 'later', 'Work' )->get_error_code() );
			return $ask() . $run->ask( 'later', array( 'message' => 'Now?' ) );
		};
		$this->assertSame( 'RestRest', wp_work_on_run( wp_start_run( 'test/time' ) )->result );
	}

	/**
	 * Both can be open. An answer to one of them must not lose the other.
	 */
	public function test_an_early_question_next_to_another_one() {
		$this->work = static function ( WP_Run $run ) {
			$run->ask_early( 'later', array( 'message' => 'And after that?' ) );
			return $run->ask( 'now', array( 'message' => 'Which one?' ) ) . $run->ask( 'later', array( 'message' => 'Now?' ) );
		};
		$run        = wp_work_on_run( wp_start_run( 'test/time' ) );
		$this->assertSame( array( 'later', 'now' ), array_keys( $run->get_questions() ) );

		$this->assertTrue( $run->answer( 'later', 'B' ) );
		wp_work_on_run( $run );
		$this->assertSame( array( 'waiting', array( 'now' ) ), array( $run->state, array_keys( $run->get_questions() ) ) );
		$this->assertTrue( $run->answer( 'now', 'A' ) );
		$this->assertSame( 'AB', wp_work_on_run( $run )->result );
	}

	public function test_nothing_is_open_when_it_is_over() {
		$this->work = static function ( WP_Run $run ) {
			$run->ask_early( 'later', array( 'message' => 'And after that?' ) );
			return 'Done.';
		};
		$run        = wp_work_on_run( wp_start_run( 'test/time' ) );
		$this->assertSame( array( 'completed', array(), 0 ), array( $run->state, $run->get_questions(), _wp_count_request_notifications( array() ) ) );
	}

	/**
	 * What a model wrote goes away with the conversation.
	 */
	public function test_the_short_record_has_no_text_of_the_model() {
		$this->work = static fn() => new WP_Error( 'agent_stopped', 'It was stopped.', array( 'missing' => 'Two pages.' ) );
		$run        = wp_work_on_run( wp_start_run( 'test/time' ) );
		$request    = wp_get_request( $run->id );
		$this->assertSame( array( true, 'Two pages.' ), array( $request['is_stopped'], $request['missing'] ) );

		WP_Run_Record::shorten( $run );
		$request = wp_get_request( $run->id );
		$this->assertSame( array( true, '', 'It was stopped.' ), array( $request['is_stopped'], $request['missing'], $request['error'] ) );
	}
}
