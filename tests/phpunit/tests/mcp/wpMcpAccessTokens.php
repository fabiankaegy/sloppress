<?php

/**
 * What an app can do with an access token.
 *
 * @group mcp
 */
class Tests_MCP_Access_Tokens extends WP_MCP_TestCase {

	public function set_up() {
		parent::set_up();
		$GLOBALS['wp_protected_resources'] = null;
		add_filter( 'wp_protected_resource_authorization_servers', static fn() => array( 'https://login.example' ) );
	}

	public function tear_down() {
		WP_Access_Token_Guard::reset();
		$GLOBALS['wp_protected_resources'] = null;
		parent::tear_down();
	}

	/**
	 * Logs in as an administrator, with an app that has only some scopes.
	 *
	 * @param string[] $scopes The scopes.
	 */
	private function connect( $scopes ) {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		add_filter(
			'wp_verify_access_token',
			static fn() => array(
				'issuer'   => 'https://login.example',
				'user_id'  => $user_id,
				'resource' => wp_get_protected_resource_url( '/wp/v2/mcp' ),
				'scopes'   => $scopes,
			)
		);
		$this->assertTrue( WP_Access_Token_Guard::authenticate( array( 'AUTHORIZATION' => 'Bearer abc' ) ) );
	}

	/**
	 * @dataProvider data_calls
	 *
	 * @param string $name      The tool.
	 * @param array  $arguments The arguments.
	 */
	public function test_a_change_needs_the_scope_for_it( $name, $arguments ) {
		$this->connect( array( 'read' ) );
		$post = self::factory()->post->create();
		if ( isset( $arguments['arguments']['where'] ) ) {
			$arguments['arguments']['where']['id'] = $post;
		}
		$response = $this->send( 'tools/call', compact( 'name', 'arguments' ) );
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'insufficient_scope', $response->get_data()['code'] );
		$this->assertSame( 'write', WP_Access_Token_Guard::get_current()->get_missing_scope() );
		$this->assertSame( 'publish', get_post_status( $post ) );
	}

	public function data_calls() {
		$delete = array( 'where' => array( 'type' => 'post' ) );
		return array(
			'a tool'                     => array( 'core-content-create', array( 'data' => array( 'type' => 'post' ) ) ),
			'inside of run-tool'         => array( 'run-tool', array( 'name' => 'core-content-delete', 'arguments' => $delete ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			'with the name of WordPress' => array( 'run-tool', array( 'name' => 'core/content-delete', 'arguments' => $delete ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		);
	}

	public function test_reading_works_and_never_changes_anything() {
		$this->connect( array( 'read' ) );
		$this->assertContains( 'find-tools', $this->get_tool_names() );
		$query = array( 'where' => array( 'type' => 'post' ) );
		$this->assertArrayNotHasKey( 'isError', $this->call( 'core-content-query', $query ) );
		// What only reads needs no other scope, also when somebody runs it with the tool for changes.
		$this->assertArrayNotHasKey( 'isError', $this->call( 'run-tool', array( 'name' => 'core-content-query', 'arguments' => $query ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertTrue( $this->call( 'run-read-only-tool', array( 'name' => 'core/content-delete' ) )['isError'] );
	}

	/**
	 * Only an ability that says that it reads counts as reading, whatever the method of the protocol is.
	 */
	public function test_a_resource_and_a_prompt_need_the_scope_of_their_ability() {
		$this->connect( array( 'read' ) );
		$ran = 0;
		foreach ( array( 'resource', 'prompt' ) as $type ) {
			$this->register(
				"mcp-test/$type",
				static function () use ( &$ran ) {
					++$ran;
					return 'ok';
				},
				array(
					'meta' => array(
						'public' => true,
						'mcp'    => array(
							'type' => $type,
							'uri'  => 'test://reset',
						),
					),
				)
			);
		}
		$requests = array(
			'resources/read' => array( 'uri' => 'test://reset' ),
			'prompts/get'    => array( 'name' => 'mcp-test-prompt' ),
		);
		foreach ( $requests as $method => $params ) {
			$response = $this->send( $method, $params );
			$this->assertSame( 403, $response->get_status(), $method );
			$this->assertSame( 'insufficient_scope', $response->get_data()['code'], $method );
		}
		wp_unregister_ability( 'mcp-test/resource' );
		wp_unregister_ability( 'mcp-test/prompt' );
		$this->assertSame( 0, $ran );
	}

	/**
	 * A tool that says that it only reads can not be a way around the scope for what it runs.
	 */
	public function test_an_ability_inside_of_another_one_needs_its_own_scope() {
		$this->connect( array( 'read' ) );
		$this->setExpectedIncorrectUsage( 'WP_Ability::execute' );
		$ran = false;
		$this->register(
			'mcp-test/wipe',
			static function () use ( &$ran ) {
				$ran = true;
				return 'ok';
			},
			array( 'meta' => array( 'public' => true ) )
		);
		$this->register( 'mcp-test/helper', static fn() => wp_get_ability( 'mcp-test/wipe' )->execute() );
		$result = $this->call( 'run-read-only-tool', array( 'name' => 'mcp-test-helper' ) );
		wp_unregister_ability( 'mcp-test/helper' );
		wp_unregister_ability( 'mcp-test/wipe' );
		$this->assertTrue( $result['isError'] );
		$this->assertFalse( $ran );
	}

	public function test_writing_works_with_the_scope_and_managing_does_not() {
		$this->connect( array( 'read', 'write' ) );
		$result = $this->call( 'core-content-create', array( 'data' => array( 'type' => 'post', 'title' => 'Boat' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertArrayNotHasKey( 'isError', $result );
		$this->assertStringNotContainsString( 'settings', $this->call( 'find-tools' )['content'][0]['text'] );
	}

	/**
	 * Connects an app with the login of WordPress.
	 *
	 * @param int      $user_id The user.
	 * @param string   $host    The host of the app.
	 * @param string[] $scopes  The scopes.
	 * @return string[] The headers of its requests.
	 */
	private function get_token( $user_id, $host, $scopes ) {
		remove_all_filters( 'wp_protected_resource_authorization_servers' );
		add_filter( 'wp_protected_resource_authorization_servers', '_wp_add_oauth_server' );
		update_option( 'home', 'https://example.org' );
		$url    = wp_get_protected_resource_url( '/wp/v2/mcp' );
		$args   = array(
			'client'       => array(
				'id'   => "https://$host/client.json",
				'name' => 'App',
				'host' => $host,
			),
			'redirect_uri' => "https://$host/callback",
			'challenge'    => 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
			'resource'     => $url,
			'scopes'       => $scopes,
		);
		$code   = WP_Connected_Apps::create_code( $user_id, $args );
		$tokens = WP_Connected_Apps::exchange_code( $code, $args['client']['id'], $args['redirect_uri'], 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk', $url );
		return array( 'AUTHORIZATION' => 'Bearer ' . $tokens['access_token'] );
	}

	/**
	 * Long work belongs to the connection that started it, and ends with it.
	 */
	public function test_a_task_is_only_for_the_connection_that_started_it() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$first   = $this->get_token( $user_id, 'first.example', array( 'read', 'write' ) );
		$second  = $this->get_token( $user_id, 'second.example', array( 'read', 'write' ) );
		$use     = function ( $header ) {
			WP_Access_Token_Guard::reset();
			wp_set_current_user( 0 );
			$this->assertTrue( WP_Access_Token_Guard::authenticate( $header ) );
		};
		$ids     = self::factory()->post->create_many( 2, array( 'post_status' => 'draft' ) );
		$input   = array(
			'where' => array(
				'type' => 'post',
				'ids'  => $ids,
			),
			'data'  => array( 'status' => 'pending' ),
		);

		$this->capabilities = array( 'extensions' => array( 'io.modelcontextprotocol/tasks' => array() ) );
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'no_requests' ) );
		add_filter( 'wp_ask_person_answer', static fn() => array( 'action' => 'accept' ), 20 );
		// Nothing is over before the app hears about it.
		add_filter( 'wp_mcp_seconds_until_task', '__return_zero' );

		$use( $first );
		$task = $this->call( 'core-content-update-many', $input );
		$this->assertSame( 'task', $task['resultType'] ?? null, wp_json_encode( $task ) );
		$params = array( 'taskId' => $task['taskId'] );

		$use( $second );
		foreach ( array( 'tasks/get', 'tasks/cancel' ) as $method ) {
			$this->assertSame( -32602, $this->send( $method, $params )->get_data()['error']['code'] );
		}
		$use( $first );
		$this->assertSame( 'completed', $this->get_result( 'tasks/get', $params )['status'] );
		$this->assertSame( array( 'pending', 'pending' ), array_map( 'get_post_status', $ids ) );

		// When the person ends the connection, nothing goes on without it.
		$input['data']['status'] = 'draft';
		$id                      = $this->call( 'core-content-update-many', $input )['taskId'];
		foreach ( WP_Connected_Apps::get_connections( array( 'user_id' => $user_id ) ) as $connection ) {
			WP_Connected_Apps::end( $connection['id'], $user_id );
		}
		WP_Access_Token_Guard::reset();
		wp_set_current_user( $user_id );
		wp_work_on_run( wp_get_run( $id ), 1 );
		$this->assertSame( 'failed', wp_get_run( $id )->state );
		$this->assertSame( array( 'pending', 'pending' ), array_map( 'get_post_status', $ids ) );
	}

	/**
	 * Nobody gets in while apps may not connect: not with the login of WordPress, another one, or a password.
	 */
	public function test_nobody_can_use_it_while_connected_apps_are_off() {
		$header = $this->get_token( self::factory()->user->create( array( 'role' => 'administrator' ) ), 'app.example', array( 'read' ) );
		$url    = wp_get_protected_resource_url( '/wp/v2/mcp' );
		$this->assertTrue( WP_Access_Token_Guard::authenticate( $header ) );
		$this->assertSame( 200, $this->send( 'tools/list' )->get_status() );

		wp_admin_app_turn_on_connected_apps( false );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 1, wp_admin_app_get_apps_of_connections()['total'], 'The question before turning it on again needs the number.' );
		WP_Access_Token_Guard::reset();
		wp_set_current_user( 0 );
		$this->start_server();
		$this->assertNotTrue( WP_Access_Token_Guard::authenticate( $header ) );
		$this->assertSame( 404, $this->send( 'tools/list' )->get_status() );

		// The login of a company.
		WP_Access_Token_Guard::reset();
		add_filter( 'wp_protected_resource_authorization_servers', static fn() => array( 'https://login.example' ) );
		add_filter(
			'wp_verify_access_token',
			static fn() => array(
				'issuer'   => 'https://login.example',
				'user_id'  => 1,
				'resource' => $url,
				'scopes'   => array( 'read' ),
			)
		);
		WP_Access_Token_Guard::authenticate( array( 'AUTHORIZATION' => 'Bearer abc' ) );
		$this->assertSame( 404, $this->send( 'tools/list' )->get_status() );

		// An application password logs in as the user.
		WP_Access_Token_Guard::reset();
		$this->log_in( 'administrator' );
		$this->assertSame( 404, $this->send( 'tools/list' )->get_status() );
	}
}
