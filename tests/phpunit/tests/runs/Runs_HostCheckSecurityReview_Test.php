<?php

/**
 * Tests from the security review of the test in Site Health. Each one asserts the safe behavior.
 *
 * @group runs
 */
class Runs_HostCheckSecurityReview_Test extends WP_UnitTestCase {

	/** What somebody without a login gets: always the same, also without a test that runs. */
	private function get_answer( $word ): string {
		$_POST = array( 'probe' => $word );
		try {
			wp_ajax_nopriv_continue_run();
		} catch ( WPDieException $error ) {
			return $error->getMessage() . '|' . $error->getCode();
		} finally {
			$_POST = array();
		}
		return 'accepted';
	}

	public function set_up() {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';
	}

	public function test_only_the_right_word_counts() {
		$answers = array();
		foreach ( array( false, 'right-word', '' ) as $stored ) {
			false === $stored ? delete_transient( WP_Run_Host_Check::PROBE ) : set_transient( WP_Run_Host_Check::PROBE, $stored, 60 );
			foreach ( array( 'x', '0', 'right-wor', 'RIGHT-WORD', "right-word\0", ' right-word' ) as $word ) {
				$answers[] = $this->get_answer( $word );
			}
		}
		$this->assertCount( 1, array_unique( $answers ), wp_json_encode( $answers ) );
		$this->assertStringNotContainsString( 'accepted', $answers[0] );
	}

	public function test_wrong_words_write_nothing() {
		set_transient( WP_Run_Host_Check::PROBE, 'right-word', 60 );
		$writes = array();
		$see    = static function ( $query ) use ( &$writes ) {
			if ( ! preg_match( '/^\s*SELECT/i', $query ) ) {
				$writes[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $see );
		$this->get_answer( 'x' );
		$this->assertSame( array(), $writes );
		$this->assertSame( 'right-word', get_transient( WP_Run_Host_Check::PROBE ), 'A stranger can not use it up' );
	}

	/** Two people open Site Health at the same moment. The site answers both, and one of them with 409. */
	public function test_two_tests_at_the_same_time_do_not_turn_it_off() {
		add_filter(
			'pre_http_request',
			static function ( $before, $args ) {
				// The other test starts now.
				set_transient( WP_Run_Host_Check::PROBE, 'another word', 60 );
				$is_right = get_transient( WP_Run_Host_Check::PROBE ) === $args['body']['probe'];
				return array(
					'headers'  => array(),
					'body'     => '',
					'cookies'  => array(),
					'response' => array(
						'code'    => $is_right ? 202 : 409,
						'message' => '',
					),
				);
			},
			10,
			2
		);
		WP_Run_Host_Check::get_result();
		$this->assertTrue( WP_Run_Worker::has_loopback(), 'For an hour, no work starts the next part itself.' );
	}
}
