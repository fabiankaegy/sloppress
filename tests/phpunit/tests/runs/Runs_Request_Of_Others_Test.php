<?php

/**
 * Tests that work which goes on in the request of somebody else does not see what they sent.
 *
 * @group runs
 *
 * @covers WP_Run_Request
 * @covers WP_Run_Worker
 */
class Runs_Request_Of_Others_Test extends WP_UnitTestCase {

	/**
	 * What the plugin stored, by where it was from.
	 *
	 * @var array<string, mixed>
	 */
	private array $stored = array();

	/**
	 * The globals from before the test.
	 *
	 * @var array<string, mixed>
	 */
	private array $server;

	private WP_Run $run;

	public function set_up() {
		parent::set_up();
		$this->server = $_SERVER;
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'no', 'timed out' ) );

		$post = self::factory()->post->create();
		// Many plugins have such a function, and some forget the nonce.
		add_action(
			'save_post',
			function () {
				if ( ! current_user_can( 'manage_options' ) ) {
					return;
				}
				parse_str( $_SERVER['QUERY_STRING'], $query );
				parse_str( (string) wp_parse_url( $_SERVER['REQUEST_URI'], PHP_URL_QUERY ), $address );
				$this->stored = array_filter(
					array(
						'get'           => $_GET['my_field'] ?? null,
						'post'          => $_POST['my_field'] ?? null,
						'request'       => $_REQUEST['my_field'] ?? null,
						'cookie'        => $_COOKIE['my_field'] ?? null,
						'files'         => $_FILES['my_field'] ?? null,
						'session'       => $_SESSION['my_field'] ?? null,
						'query'         => $query['my_field'] ?? null,
						'address'       => $address['my_field'] ?? null,
						'body'          => WP_REST_Server::get_raw_data(),
						'header'        => $_SERVER['HTTP_X_MY_FIELD'] ?? null,
						'authorization' => $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? $_SERVER['PHP_AUTH_USER'] ?? $_SERVER['REMOTE_USER'] ?? null,
						'ip'            => '203.0.113.9' === $_SERVER['REMOTE_ADDR'] ? 'yes' : null,
						'host'          => 'evil.example' === $_SERVER['HTTP_HOST'] ? 'yes' : null,
						'query_var'     => get_query_var( 's' ),
						'self'          => str_contains( $_SERVER['PHP_SELF'] . ( $_SERVER['DOCUMENT_URI'] ?? '' ) . ( $_SERVER['AUTH_USER'] ?? '' ), 'my_field' ) ? 'yes' : null,
						'global'        => $GLOBALS['s'] ?? null,
						'wp'            => $GLOBALS['wp']->query_vars['s'] ?? null,
					)
				);
			}
		);
		wp_register_run_type(
			'test/others',
			array(
				'permission_callback' => '__return_true',
				'callback'            => static function () use ( $post ) {
					wp_update_post(
						array(
							'ID'           => $post,
							'post_content' => 'New',
						)
					);
					return 'done';
				},
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->run_of_admin();
	}

	public function tear_down() {
		$_SERVER = $this->server;
		$_GET    = array();
		$_POST   = array();
		$_COOKIE = array();
		$_FILES  = array();
		unset( $_SESSION, $GLOBALS['s'], $GLOBALS['HTTP_RAW_POST_DATA'] );
		$_REQUEST = array();
		wp_unregister_run_type( 'test/others' );
		parent::tear_down();
	}

	private function run_of_admin(): void {
		$this->run = wp_start_run( 'test/others' );
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->runs, array( 'wanted_until' => 0 ), array( 'id' => $this->run->id ) );
	}

	/**
	 * What a stranger can send.
	 */
	private function send( string $method = 'GET' ): void {
		$field                                  = array( 'my_field' => 'from a stranger' );
		$_GET                                   = $field;
		$_POST                                  = 'POST' === $method ? $field : array();
		$_REQUEST                               = $field;
		$_COOKIE                                = $field;
		$_FILES                                 = 'POST' === $method ? $field : array();
		$_SESSION                               = $field;
		$_SERVER['REQUEST_METHOD']              = $method;
		$_SERVER['QUERY_STRING']                = 'my_field=1';
		$_SERVER['REQUEST_URI']                 = '/?my_field=1';
		$_SERVER['HTTP_X_MY_FIELD']             = '1';
		$_SERVER['HTTP_HOST']                   = 'evil.example';
		$_SERVER['HTTP_AUTHORIZATION']          = 'Basic 1';
		$_SERVER['REDIRECT_HTTP_AUTHORIZATION'] = 'Basic 1';
		$_SERVER['PHP_AUTH_USER']               = 'stranger';
		$_SERVER['REMOTE_USER']                 = 'stranger';
		$_SERVER['REMOTE_ADDR']                 = '203.0.113.9';
		$_SERVER['PHP_SELF']                    = '/index.php/my_field';
		$_SERVER['DOCUMENT_URI']                = '/index.php/my_field';
		$_SERVER['AUTH_USER']                   = 'my_field';
		$GLOBALS['s']                           = 'my_field';
		$_SERVER['DB_PASSWORD']                 = 'of the server';
		$GLOBALS['HTTP_RAW_POST_DATA']          = 'my_field=1';
		$GLOBALS['wp']->query_vars['s']         = 'my_field';
		$GLOBALS['wp_query']->set( 's', 'my_field' );
		wp_set_current_user( 0 );
	}

	/**
	 * The ways to work in the request of somebody else.
	 *
	 * @return array<string, array{ callable }>
	 */
	public static function data_ways(): array {
		return array(
			'a visit, when it is due'      => array(
				static function () {
					WP_Run_Worker::set_loopback_error( '403' );
					WP_Run_Worker::continue_after_visit( true );
				},
			),
			'WP-Cron, which anybody opens' => array( static fn() => WP_Run_Worker::continue_runs() ),
			'any other'                    => array( static fn( WP_Run $run ) => WP_Run_Worker::work( $run->id, 5 ) ),
		);
	}

	/**
	 * @dataProvider data_ways
	 *
	 * @param callable $work Works on the run.
	 */
	public function test_the_work_does_not_see_what_somebody_sent( callable $work ) {
		( new ReflectionProperty( 'WP_Run_Worker', 'has_looked' ) )->setValue( null, false );
		$this->send();
		$work( $this->run );

		$this->run->refresh();
		$this->assertSame( 'done', $this->run->result, 'The test itself' );
		$this->assertSame( array(), $this->stored );
		$this->assertSame( array( array(), array(), 0 ), array( $_GET, $_COOKIE, get_current_user_id() ), 'Nothing brings it back.' );
		$this->assertSame( 'of the server', $_SERVER['DB_PASSWORD'] );
	}

	/**
	 * PHP can not forget a body: filter_input() and php://input still have it.
	 */
	public function test_a_request_with_a_body_does_not_work_for_others() {
		WP_Run_Worker::set_loopback_error( '403' );
		foreach ( array(
			'continue_after_visit' => true,
			'continue_runs'        => null,
		) as $way => $argument ) {
			( new ReflectionProperty( 'WP_Run_Worker', 'has_looked' ) )->setValue( null, false );
			$this->send( 'POST' );
			WP_Run_Worker::$way( $argument );
			$this->run->refresh();
			$this->assertSame( 'queued', $this->run->state, $way );
		}
		$this->assertLessThanOrEqual( time(), wp_next_scheduled( WP_Run_Worker::CRON_HOOK ), 'The next one does it.' );
	}

	/**
	 * WordPress opens wp-cron.php with wp_remote_post(), without a body.
	 */
	public function test_wp_cron_works_with_an_empty_post() {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['CONTENT_LENGTH'] = '0';
		WP_Run_Worker::continue_runs();
		$this->run->refresh();
		$this->assertSame( 'done', $this->run->result );
	}

	/**
	 * The code that waits for a run goes on with its own request after that.
	 */
	public function test_who_works_on_a_run_in_between_keeps_the_request() {
		$user = get_current_user_id();
		$this->send( 'POST' );
		wp_set_current_user( $user );
		$before = array( $_GET, $_POST, $_REQUEST, $_COOKIE, $_FILES, $_SERVER, $_SESSION, $GLOBALS['HTTP_RAW_POST_DATA'], $GLOBALS['wp_query'], $GLOBALS['wp'] );
		wp_work_on_run( $this->run );

		$this->assertSame( array( 'done', array() ), array( $this->run->result, $this->stored ) );
		$this->assertSame( $before, array( $_GET, $_POST, $_REQUEST, $_COOKIE, $_FILES, $_SERVER, $_SESSION, $GLOBALS['HTTP_RAW_POST_DATA'], $GLOBALS['wp_query'], $GLOBALS['wp'] ) );
		$this->assertSame( array( 'my_field', 'my_field' ), array( get_query_var( 's' ), $GLOBALS['s'] ) );
	}

	/**
	 * Otherwise, two requests that wait for a PHP worker take each other's ticket forever.
	 */
	public function test_visits_at_the_same_moment_send_one_request() {
		$sent = array();
		add_filter(
			'pre_http_request',
			static function ( $answer, $args ) use ( &$sent ) {
				$sent[] = $args['body'];
				return $answer;
			},
			20,
			2
		);
		$has_looked = new ReflectionProperty( 'WP_Run_Worker', 'has_looked' );
		for ( $i = 0; $i < 3; $i++ ) {
			$has_looked->setValue( null, false );
			WP_Run_Worker::continue_after_visit( false );
		}
		$this->assertCount( 1, $sent );

		// One that is refused ends without another one.
		$has_looked->setValue( null, false );
		require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';
		$_POST = array( 'ticket' => 'wrong' ) + $sent[0];
		try {
			wp_ajax_nopriv_continue_run();
			$this->fail( 'It is not refused.' );
		} catch ( WPDieException $end ) {
			WP_Run_Worker::continue_after_visit( false );
		}
		$this->assertCount( 1, $sent );
		$this->assertTrue( WP_Run_Store::use_ticket( $sent[0]['run'], $sent[0]['ticket'] ), 'The first one is still good.' );
	}

	/**
	 * Otherwise, somebody who keeps sending them could hold back a run.
	 */
	public function test_a_body_to_wp_cron_takes_no_ticket() {
		$ticket = WP_Run_Store::create_ticket( $this->run->id );
		$this->send( 'POST' );
		WP_Run_Worker::continue_runs();
		$this->assertTrue( WP_Run_Store::use_ticket( $this->run->id, $ticket ) );
	}

	public function test_a_visit_replaces_an_old_ticket() {
		$this->assertNotSame( '', WP_Run_Store::create_ticket( $this->run->id, 10 ) );
		$this->assertSame( '', WP_Run_Store::create_ticket( $this->run->id, 10 ) );
		$this->assertNotSame( '', WP_Run_Store::create_ticket( $this->run->id ), 'A worker that ends always gets one.' );
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->runs, array( 'ticket' => ( time() - 11 ) . '-x' ), array( 'id' => $this->run->id ) );
		$this->assertNotSame( '', WP_Run_Store::create_ticket( $this->run->id, 10 ) );
	}
}
