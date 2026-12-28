<?php
/**
 * @group runs
 */
class Runs_WakeSecurityReview_Test extends WP_UnitTestCase {
	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'x' ) );
		wp_register_run_type(
			'test/wake',
			array(
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_Run $run ) {
					$run->ask( 'first', array( 'message' => '?' ) );
					return $run->ask( 'second', array( 'message' => '?' ) );
				},
			)
		);
	}

	public function tear_down() {
		wp_unregister_run_type( 'test/wake' );
		parent::tear_down();
	}

	/** Waits for its first question, or with an old answer for its second one. */
	private function wait( bool $has_old_answer, int $since ): string {
		global $wpdb;
		$run = wp_start_run( 'test/wake' );
		$this->assertInstanceOf( WP_Run::class, $run );
		WP_Run_Store::append(
			$run->id,
			'question',
			array(
				'name'     => 'first',
				'question' => array( 'message' => '?' ),
			)
		);
		if ( $has_old_answer ) {
			WP_Run_Store::append(
				$run->id,
				'answer',
				array(
					'name'   => 'first',
					'answer' => 1,
					'user'   => 1,
				)
			);
			WP_Run_Store::append(
				$run->id,
				'question',
				array(
					'name'     => 'second',
					'question' => array( 'message' => '?' ),
				)
			);
		}
		$wpdb->update(
			$wpdb->runs,
			array(
				'state'       => 'waiting',
				'state_since' => $since,
			),
			array( 'id' => $run->id )
		);
		return $run->id;
	}

	/** L3: it waited for a week, somebody answers, PHP dies. 100 others that wait since then and are fine come first. */
	public function test_l3_a_hundred_others_hide_it() {
		$old = $this->wait( false, time() - WEEK_IN_SECONDS );
		for ( $i = 0; $i < 100; $i++ ) {
			if ( 0 === $i % 10 ) {
				// One person can not have that many.
				wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
			}
			$this->wait( true, time() - HOUR_IN_SECONDS );
		}
		usleep( 5000 );
		WP_Run_Store::append(
			$old,
			'answer',
			array(
				'name'   => 'first',
				'answer' => 1,
				'user'   => 1,
			)
		);
		WP_Run_Store::wake_answered();
		$this->assertSame( 'queued', WP_Run_Store::get( $old )['state'] );
	}

	/** Good: a wake-up that comes too late, when the run waits for the next question already, does no harm. */
	public function test_ok_wake_up_too_late() {
		$run = wp_work_on_run( wp_start_run( 'test/wake' ) );
		$run->answer( 'first', 1 );
		wp_work_on_run( $run );
		WP_Run_Store::change_state( $run->id, array( 'waiting' ), 'queued' );
		wp_work_on_run( $run );
		$run->refresh();
		$this->assertSame( array( 'waiting', array( 'second' ) ), array( $run->state, array_keys( $run->get_questions() ) ) );
		$run->answer( 'second', 'yes' );
		wp_work_on_run( $run );
		$run->refresh();
		$this->assertSame( array( 'completed', 'yes' ), array( $run->state, $run->result ) );
	}
}
