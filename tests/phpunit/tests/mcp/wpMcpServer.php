<?php

require_once __DIR__ . '/mcpTestCase.php';

/**
 * The MCP server: who can use it, both versions of the protocol, and the tools.
 *
 * @group mcp
 * @covers WP_MCP_Server
 * @covers WP_MCP_Abilities
 * @covers WP_REST_MCP_Controller
 */
class Tests_MCP_Server extends WP_MCP_TestCase {

	public function test_it_is_off_by_default() {
		delete_option( 'connected_apps_enabled' );
		$this->start_server();
		$this->log_in( 'administrator' );
		$this->assertSame( 404, $this->send( 'tools/list' )->get_status() );
	}

	public function test_nobody_can_use_it_without_a_login() {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->send( 'server/discover' )->get_status() );
	}

	public function test_refuses_other_websites() {
		$this->log_in( 'administrator' );
		$this->assertSame( 403, $this->send( 'tools/list', array(), array( 'Origin' => 'https://evil.example' ) )->get_status() );
		$this->assertSame( 200, $this->send( 'tools/list', array(), array( 'Origin' => 'http://' . WP_TESTS_DOMAIN ) )->get_status() );
	}

	public function test_only_takes_post() {
		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/mcp' ) );
		$this->assertSame( 405, $response->get_status() );
		$this->assertSame( 'POST', $response->get_headers()['Allow'] );
	}

	public function test_says_what_it_can_do() {
		$this->log_in( 'administrator' );
		$result = $this->get_result( 'server/discover' );
		$this->assertSame( array( '2026-07-28', '2025-11-25', '2025-06-18' ), $result['supportedVersions'] );
		$this->assertSame( 'complete', $result['resultType'] );
		$this->assertArrayHasKey( self::SKILLS, $result['capabilities']['extensions'] );
	}

	/**
	 * @dataProvider data_wrong_requests
	 */
	public function test_says_what_is_wrong_with_a_request( $message, $headers, $status, $code ) {
		$this->log_in( 'administrator' );
		$response = $this->post( $message, $headers );
		$this->assertSame( $status, $response->get_status() );
		$this->assertSame( $code, $response->get_data()['error']['code'] );
	}

	public function data_wrong_requests() {
		$get_message = static fn( $method, $version = '2026-07-28', $params = array() ) => array(
			'jsonrpc' => '2.0',
			'id'      => 1,
			'method'  => $method,
			'params'  => $params + array(
				'_meta' => array(
					'io.modelcontextprotocol/protocolVersion'    => $version,
					'io.modelcontextprotocol/clientCapabilities' => (object) array(),
				),
			),
		);
		$get_headers = static fn( $method, $version = '2026-07-28', $name = null ) => array(
			'MCP-Protocol-Version' => $version,
			'Mcp-Method'           => $method,
			'Mcp-Name'             => $name,
		);
		return array(
			'no JSON'                => array( '{', array(), 400, -32700 ),
			'no message'             => array( array( 'a' => 1 ), array(), 400, -32600 ),
			'unknown method'         => array( $get_message( 'nope' ), $get_headers( 'nope' ), 404, -32601 ),
			'version of the future'  => array( $get_message( 'tools/list', '2099-01-01' ), $get_headers( 'tools/list', '2099-01-01' ), 400, -32022 ),
			'other version in _meta' => array( $get_message( 'tools/list' ), $get_headers( 'tools/list', '2099-01-01' ), 400, -32020 ),
			'other method in header' => array( $get_message( 'tools/list' ), $get_headers( 'tools/call' ), 400, -32020 ),
			'other name in header'   => array( $get_message( 'tools/call', '2026-07-28', array( 'name' => 'find-tools' ) ), $get_headers( 'tools/call', '2026-07-28', 'run-tool' ), 400, -32020 ),
		);
	}

	public function test_the_version_before_works_with_a_session() {
		$this->log_in( 'administrator' );
		$response = $this->post(
			array(
				'jsonrpc' => '2.0',
				'id'      => 1,
				'method'  => 'initialize',
				'params'  => array(
					'protocolVersion' => '2025-11-25',
					'capabilities'    => array( 'extensions' => array( self::VIEWS => (object) array() ) ),
				),
			)
		);
		$this->assertSame( '2025-11-25', $response->get_data()['result']['protocolVersion'] );
		$this->assertArrayNotHasKey( 'resultType', $response->get_data()['result'] );

		$list    = array(
			'jsonrpc' => '2.0',
			'id'      => 2,
			'method'  => 'tools/list',
		);
		$headers = array( 'MCP-Protocol-Version' => '2025-11-25' );
		$names   = array_column( $this->post( $list, $headers + array( 'Mcp-Session-Id' => $response->get_headers()['Mcp-Session-Id'] ) )->get_data()['result']['tools'], 'name' );
		$this->assertContains( 'core-content-preview', $names, 'The session knows that the app has views.' );
		$this->assertNotContains( 'core-content-preview', array_column( $this->post( $list, $headers )->get_data()['result']['tools'], 'name' ) );
	}

	/**
	 * Each tool costs space in every conversation, so the list has a limit.
	 */
	public function test_the_list_of_tools_is_short() {
		$this->log_in( 'administrator' );
		$tools = $this->get_result( 'tools/list' )['tools'];
		$this->assertLessThan( 16, count( $tools ) );
		$this->assertLessThan( 48 * KB_IN_BYTES, strlen( wp_json_encode( $tools ) ) );
		foreach ( $tools as $tool ) {
			$this->assertMatchesRegularExpression( '/^[a-z0-9_-]{1,64}$/', $tool['name'] );
			$this->assertSame( 'object', $tool['inputSchema']['type'], $tool['name'] );
		}
	}

	public function test_the_list_has_no_tools_that_the_person_can_not_use() {
		$this->log_in( 'subscriber' );
		$this->assertSame( array(), preg_grep( '/create|update|delete/', $this->get_tool_names() ) );
		$text = $this->call( 'find-tools' )['content'][0]['text'];
		$this->assertStringNotContainsString( 'user-delete', $text );
		$this->log_in( 'administrator' );
		$this->assertStringContainsString( 'user-delete', $this->call( 'find-tools' )['content'][0]['text'] );
	}

	/**
	 * @dataProvider data_searches
	 */
	public function test_finds_tools_by_what_someone_wants_to_do( $search, $expected ) {
		$this->log_in( 'administrator' );
		$found = json_decode( $this->call( 'find-tools', array( 'search' => $search ) )['content'][0]['text'], true );
		$this->assertContains( $expected, array_column( $found['tools'], 'name' ) );
	}

	public function data_searches() {
		return array(
			array( 'add a category', 'core-term-create' ),
			array( 'remove a person', 'core-user-delete' ),
			array( 'change the site title', 'core-settings-update' ),
			array( 'move post to the trash', 'core-content-delete' ),
			array( 'find images', 'core-media-query' ),
		);
	}

	public function test_a_search_without_a_result_tells_plugins() {
		$this->log_in( 'administrator' );
		$action = new MockAction();
		add_action( 'wp_mcp_no_tool_found', array( $action, 'action' ) );
		$this->assertStringContainsString( 'No tool fits', $this->call( 'find-tools', array( 'search' => 'zeppelin' ) )['content'][0]['text'] );
		$this->assertSame( array( array( 'zeppelin' ) ), $action->get_args() );
	}

	public function test_an_error_says_how_to_go_on() {
		$this->log_in( 'administrator' );
		$result = $this->call( 'core-content-create', array( 'title' => 'Hi' ) );
		$this->assertTrue( $result['isError'] );
		$this->assertStringContainsString( 'data (object, required)', $result['content'][0]['text'] );
		$this->assertStringContainsString( 'Correct it and call again', $result['content'][0]['text'] );
	}

	/**
	 * An agent can then correct all mistakes at once.
	 */
	public function test_an_error_has_all_of_its_messages() {
		$this->log_in( 'administrator' );
		$error = new WP_Error( 'first', 'The first mistake.' );
		$error->add( 'second', 'The second mistake.' );
		add_filter( 'wp_pre_execute_ability', static fn() => $error );
		$result = $this->call( 'core-content-query', array( 'where' => array( 'type' => 'post' ) ) );
		$this->assertTrue( $result['isError'] );
		$this->assertStringContainsString( "The first mistake.\nThe second mistake.", $result['content'][0]['text'] );
	}

	public function test_the_runner_for_reading_never_changes_anything() {
		$this->log_in( 'administrator' );
		$post_id = self::factory()->post->create();
		$result  = $this->call( 'run-read-only-tool', $this->get_delete_call( $post_id ) );
		$this->assertTrue( $result['isError'] );
		$this->assertSame( 'publish', get_post_status( $post_id ) );
	}

	private function get_delete_call( $post_id ) {
		return array(
			'name'      => 'core-content-delete',
			'arguments' => array(
				'where' => array(
					'type' => 'post',
					'id'   => $post_id,
				),
			),
		);
	}

	public function test_a_person_has_to_agree_before_something_is_deleted() {
		$this->log_in( 'administrator' );
		$post_id            = self::factory()->post->create();
		$this->capabilities = array( 'elicitation' => (object) array() );

		$asked = $this->call( 'run-tool', $this->get_delete_call( $post_id ) );
		$this->assertSame( 'input_required', $asked['resultType'] );
		$this->assertSame( 'publish', get_post_status( $post_id ) );
		$key    = array_key_first( $asked['inputRequests'] );
		$answer = static fn( $action, $state ) => array(
			'requestState'   => $state,
			'inputResponses' => array( $key => array( 'action' => $action ) ),
		);

		// Answers without the state do not count, because nobody was asked.
		$without = $answer( 'accept', '' );
		unset( $without['requestState'] );
		$this->assertSame( 'input_required', $this->call( 'run-tool', $this->get_delete_call( $post_id ), $without )['resultType'] );

		$declined = $this->call( 'run-tool', $this->get_delete_call( $post_id ), $answer( 'decline', $asked['requestState'] ) );
		$this->assertTrue( $declined['isError'] );
		$this->assertSame( 'publish', get_post_status( $post_id ) );

		// The answer is only for this post, and only for this person.
		$other = self::factory()->post->create();
		$error = $this->send(
			'tools/call',
			array(
				'name'      => 'run-tool',
				'arguments' => $this->get_delete_call( $other ),
			) + $answer( 'accept', $asked['requestState'] )
		)->get_data();
		$this->assertSame( -32602, $error['error']['code'] );
		$this->assertSame( 'publish', get_post_status( $other ) );

		// After a no, the person has to be asked again.
		$this->assertSame( 'input_required', $this->call( 'run-tool', $this->get_delete_call( $post_id ), $answer( 'accept', $asked['requestState'] ) )['resultType'] );
		$asked = $this->call( 'run-tool', $this->get_delete_call( $post_id ) );
		$this->assertArrayNotHasKey( 'isError', $this->call( 'run-tool', $this->get_delete_call( $post_id ), $answer( 'accept', $asked['requestState'] ) ) );
		$this->assertSame( 'trash', get_post_status( $post_id ) );
	}

	public function test_without_a_way_to_ask_the_agent_gets_the_place_where_the_person_can_do_it() {
		$this->log_in( 'administrator' );
		$post_id = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$result  = $this->call(
			'core-content-create',
			array(
				'data' => array(
					'type'   => 'post',
					'title'  => 'News',
					'status' => 'publish',
				),
			)
		);
		$this->assertTrue( $result['isError'] );
		$this->assertStringContainsString( 'Create it as a draft instead', $result['content'][0]['text'] );
		$this->assertSame( array(), get_posts( array( 'title' => 'News' ) ) );
		$this->assertSame( 'draft', get_post_status( $post_id ) );
	}

	/**
	 * Otherwise, the answer of the person would also count for what runs next.
	 */
	public function test_a_tool_that_throws_leaves_nothing_behind() {
		$this->log_in( 'administrator' );
		$this->capabilities = array( 'elicitation' => array() );
		$this->register(
			'mcp-test/throw',
			static function () {
				$answer = wp_ask_person(
					array(
						'key'     => 'sure',
						'message' => 'Sure?',
					)
				);
				if ( is_wp_error( $answer ) ) {
					return $answer;
				}
				throw new Exception( 'No boats.' );
			}
		);
		add_filter( 'wp_trigger_error_trigger_error', '__return_false' );
		$log = ini_set( 'error_log', '/dev/null' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Only for this test.
		// WordPress catches what an ability throws. The agent only hears that it failed, because the reason can be private.
		$question = $this->call( 'mcp-test-throw' );
		$answers  = array(
			'inputResponses' => array( 'sure' => array( 'action' => 'accept' ) ),
			'requestState'   => $question['requestState'],
		);
		$result   = $this->call( 'mcp-test-throw', array(), $answers );
		ini_set( 'error_log', $log ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$this->assertTrue( $result['isError'] );
		$this->assertStringContainsString( 'mcp-test/throw', $result['content'][0]['text'] );
		$this->assertStringNotContainsString( 'No boats.', wp_json_encode( $result ) );
		$this->assertFalse( has_filter( 'wp_ask_person_answer' ) );

		// It does not catch what a plugin throws in a hook around it.
		add_filter(
			'wp_ability_execute_result',
			static function () {
				throw new Exception( 'Broken.' );
			}
		);
		$message = '';
		try {
			$this->call( 'mcp-test-throw', array(), $answers );
		} catch ( Exception $e ) {
			$message = $e->getMessage();
		}
		wp_unregister_ability( 'mcp-test/throw' );
		$this->assertSame( 'Broken.', $message );
		$this->assertFalse( has_filter( 'wp_ask_person_answer' ) );
	}

	/**
	 * A site can have its own roles, and take capabilities away from an administrator.
	 */
	public function test_only_capabilities_count_and_no_roles() {
		$this->log_in( 'subscriber' );
		$this->assertStringNotContainsString( 'core-content-create', $this->call( 'find-tools' )['content'][0]['text'] );
		wp_get_current_user()->add_cap( 'edit_posts' );
		$this->assertContains( 'core-content-create', $this->get_tool_names() );

		$this->log_in( 'administrator' );
		add_filter( 'user_has_cap', static fn( $caps ) => array_intersect_key( $caps, array( 'read' => true ) ) );
		if ( is_multisite() ) {
			// As a token does it for a super admin, who has all capabilities without a role.
			grant_super_admin( get_current_user_id() );
			add_filter( 'map_meta_cap', static fn( $caps, $cap ) => 'read' === $cap ? $caps : array( 'do_not_allow' ), 10, 2 );
		}
		$this->assertNotContains( 'core-content-create', $this->get_tool_names() );
	}

	public function test_a_long_result_is_refused() {
		$this->log_in( 'administrator' );
		$this->register( 'mcp-test/long', static fn() => str_repeat( 'a', 200000 ) );
		$result = $this->call( 'run-read-only-tool', array( 'name' => 'mcp-test-long' ) );
		wp_unregister_ability( 'mcp-test/long' );
		$this->assertTrue( $result['isError'] );
		$this->assertLessThan( 500, strlen( $result['content'][0]['text'] ) );
	}

	public function test_only_a_change_needs_the_right_to_write() {
		$this->log_in( 'administrator' );
		$is_change = static fn( $name, $arguments = array() ) => WP_MCP_Server::is_change(
			array(
				'method' => 'tools/call',
				'params' => compact( 'name', 'arguments' ),
			)
		);
		$this->assertTrue( $is_change( 'core-content-create' ) );
		$this->assertTrue( $is_change( 'run-tool', array( 'name' => 'core-content-delete' ) ) );
		// What the server runs under this name, the token has to allow too.
		$this->assertTrue( $is_change( 'run-tool', array( 'name' => 'core/content-delete' ) ) );
		$this->assertTrue( $is_change( 'core-content-approve' ) );
		$this->assertFalse( $is_change( 'core-content-query' ) );
		$this->assertFalse( $is_change( 'find-tools' ) );
	}
}
