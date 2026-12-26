<?php

/**
 * Tests what Site Health says about long work.
 *
 * @group runs
 * @group site-health
 *
 * @covers WP_Run_Host_Check
 * @covers WP_Run_Worker::set_loopback_error
 */
class Runs_HostCheck_Test extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_register_run_type(
			'test/health',
			array(
				'callback'            => '__return_true',
				'permission_callback' => '__return_true',
			)
		);
		// The tasks of WordPress are on time.
		_set_cron_array( array() );
		wp_schedule_single_event( time() + HOUR_IN_SECONDS, 'test_event' );
	}

	public function tear_down() {
		wp_unregister_run_type( 'test/health' );
		parent::tear_down();
	}

	private function answer_with( $response ): void {
		add_filter(
			'pre_http_request',
			static fn() => is_int( $response ) ? array(
				'headers'  => array(),
				'body'     => '',
				'cookies'  => array(),
				'response' => array(
					'code'    => $response,
					'message' => '',
				),
			) : $response
		);
	}

	public function test_the_test_is_only_there_when_something_uses_runs() {
		$get_tests = static fn() => WP_Run_Host_Check::add_test( array( 'async' => array() ) )['async'];
		$this->assertArrayHasKey( 'long_work', $get_tests() );
		wp_unregister_run_type( 'test/health' );
		if ( WP_Run_Types_Registry::get_instance()->is_empty() ) {
			$this->assertSame( array(), $get_tests() );
		}
	}

	public function test_all_is_well() {
		$this->answer_with( 202 );
		$result = WP_Run_Host_Check::get_result();
		$this->assertSame( 'good', $result['status'] );
		$this->assertStringNotContainsString( 'What you can do', $result['description'] );
	}

	public function test_without_requests_to_itself_it_depends_on_the_scheduled_tasks() {
		$this->answer_with( new WP_Error( 'http', 'Connection <refused>' ) );
		$result = WP_Run_Host_Check::get_result();
		$this->assertSame( array( 'recommended', 'Long work is slow after you close the tab' ), array( $result['status'], $result['label'] ) );
		$this->assertStringContainsString( 'What you can do', $result['description'] );
		$this->assertStringContainsString( 'Connection &lt;refused&gt;', $result['description'] );

		wp_schedule_single_event( time() - HOUR_IN_SECONDS, 'late_event' );
		$this->assertSame( 'Long work stops after you close the tab', WP_Run_Host_Check::get_result()['label'] );
	}

	public function test_long_work_uses_what_the_test_finds() {
		$this->answer_with( 403 );
		WP_Run_Host_Check::get_result();
		$this->assertFalse( WP_Run_Worker::has_loopback() );

		remove_all_filters( 'pre_http_request' );
		$this->answer_with( 202 );
		WP_Run_Host_Check::get_result();
		$this->assertTrue( WP_Run_Worker::has_loopback(), 'Not only an hour later.' );
	}

	public function test_a_known_time_limit_is_explained() {
		$this->answer_with( 202 );
		update_option(
			WP_Run_Worker::HOST_OPTION,
			array(
				'limit'       => 50,
				'limit_until' => time() + DAY_IN_SECONDS,
			)
		);
		$result = WP_Run_Host_Check::get_result();
		$this->assertSame( 'good', $result['status'] );
		$this->assertStringContainsString( 'after about 50 seconds', $result['description'] );
	}

	public function test_only_people_who_can_see_site_health_can_run_it() {
		$this->answer_with( 202 );
		$request = new WP_REST_Request( 'GET', '/wp-site-health/v1/tests/long-work' );
		$this->assertSame( 401, rest_do_request( $request )->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		is_multisite() && grant_super_admin( $admin );
		wp_set_current_user( $admin );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
	}

	public function test_nobody_else_gets_the_answer_of_the_test_request() {
		$this->expectException( WPDieException::class );
		WP_Run_Host_Check::answer_probe( '' );
	}
}
