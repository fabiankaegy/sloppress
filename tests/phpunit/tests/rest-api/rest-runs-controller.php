<?php

/**
 * Tests the routes of runs. The stream itself is tested on a real server.
 *
 * @group restapi
 * @group runs
 *
 * @covers WP_REST_Runs_Controller
 */
class WP_Test_REST_Runs_Controller extends WP_Test_REST_TestCase {

	private static int $owner;
	private static int $admin;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$owner = $factory->user->create( array( 'role' => 'editor' ) );
		self::$admin = $factory->user->create( array( 'role' => 'administrator' ) );
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::$owner );
		foreach ( array( 'test/open', 'test/closed' ) as $name ) {
			wp_register_run_type(
				$name,
				array(
					'callback'            => static fn( WP_Run $run ) => $run->ask( 'who', array( 'message' => 'Who?' ) ) . $run->input,
					'permission_callback' => static fn() => current_user_can( 'edit_posts' ),
					'show_in_rest'        => 'test/open' === $name,
				)
			);
		}
	}

	public function tear_down() {
		wp_unregister_run_type( 'test/open' );
		wp_unregister_run_type( 'test/closed' );
		parent::tear_down();
	}

	private function request( string $method, string $path, array $params = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/wp/v2/runs' . $path );
		foreach ( $params as $name => $value ) {
			$request->set_param( $name, $value );
		}
		return rest_get_server()->dispatch( $request );
	}

	private function start(): string {
		$response = $this->request(
			'POST',
			'',
			array(
				'type'  => 'test/open',
				'input' => 'secret',
			)
		);
		$this->assertSame( 201, $response->get_status() );
		return $response->get_data()['id'];
	}

	public function test_register_routes() {
		$routes = rest_get_server()->get_routes();
		$this->assertArrayHasKey( '/wp/v2/runs', $routes );
		$this->assertArrayHasKey( '/wp/v2/runs/(?P<id>[0-9a-f-]{36})/stream', $routes );
	}

	public function test_a_run_from_start_to_end() {
		$id   = $this->start();
		$data = $this->request( 'GET', "/$id" )->get_data();
		$this->assertSame( 'queued', $data['state'] );
		$this->assertSame( array(), $data['events'] );
		$this->assertNull( WP_Run_Store::get_next(), 'It waits for the browser.' );

		wp_work_on_run( wp_get_run( $id ) );
		$data = $this->request( 'GET', "/$id" )->get_data();
		$this->assertSame( 'waiting', $data['state'] );
		$this->assertSame( 'Who?', $data['questions']->who['message'] );
		$last = end( $data['events'] )['seq'];

		$response = $this->request(
			'POST',
			"/$id/answer",
			array(
				'question' => 'who',
				'answer'   => 'my ',
			)
		);
		$this->assertSame( 'queued', $response->get_data()['state'] );

		wp_work_on_run( wp_get_run( $id ) );
		$data = $this->request( 'GET', "/$id", array( 'after' => $last ) )->get_data();
		$this->assertSame( 'my secret', $data['result'] );
		$this->assertSame( array( 'answer', 'completed' ), array_column( $data['events'], 'type' ) );
	}

	public function test_says_how_many_come_first() {
		$first  = $this->start();
		$second = $this->start();
		WP_Run_Store::claim( $first, 'worker' );
		$this->assertSame( 1, $this->request( 'GET', "/$second" )->get_data()['ahead'] );
	}

	public function test_only_types_for_the_rest_api_can_start() {
		$this->assertSame( 400, $this->request( 'POST', '', array( 'type' => 'test/closed' ) )->get_status() );
	}

	public function test_somebody_who_is_not_logged_in_gets_nothing() {
		$id = $this->start();
		wp_set_current_user( 0 );
		foreach ( array( array( 'GET', '' ), array( 'POST', '' ), array( 'GET', "/$id" ), array( 'DELETE', "/$id" ), array( 'POST', "/$id/stream" ), array( 'POST', "/$id/answer" ) ) as list( $method, $path ) ) {
			$response = $this->request(
				$method,
				$path,
				array(
					'type'     => 'test/open',
					'question' => 'who',
					'answer'   => 'x',
				)
			);
			$this->assertSame( 401, $response->get_status(), "$method $path" );
		}
	}

	public function test_an_administrator_can_cancel_but_not_read() {
		$id = $this->start();
		wp_set_current_user( self::$admin );

		foreach ( array( array( 'GET', "/$id" ), array( 'POST', "/$id/stream" ) ) as list( $method, $path ) ) {
			$this->assertSame( 404, $this->request( $method, $path )->get_status() );
		}
		$this->assertSame( array(), $this->request( 'GET', '' )->get_data() );

		$list = $this->request( 'GET', '', array( 'all' => true ) )->get_data();
		$this->assertSame( $id, $list[0]['id'] );
		$this->assertSame( array( 'id', 'type', 'label', 'state', 'author', 'created' ), array_keys( $list[0] ) );

		$data = $this->request( 'DELETE', "/$id" )->get_data();
		$this->assertSame( 'canceled', $data['state'] );
		$this->assertArrayNotHasKey( 'input', $data );
	}

	public function test_another_editor_gets_nothing() {
		$id = $this->start();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, $this->request( 'GET', '', array( 'all' => true ) )->get_status() );
		$this->assertSame( 404, $this->request( 'GET', "/$id" )->get_status() );
		$this->assertSame( 404, $this->request( 'DELETE', "/$id" )->get_status() );
		$this->assertSame( 'queued', WP_Run_Store::get( $id )['state'] );
	}
}
