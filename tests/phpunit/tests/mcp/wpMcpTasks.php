<?php

/**
 * Work that takes longer than a request, as tasks of the protocol.
 *
 * @group mcp
 */
class Tests_MCP_Tasks extends WP_MCP_TestCase {

	/**
	 * How often the callback of the test ran.
	 *
	 * @var int
	 */
	private $slices = 0;

	public function set_up() {
		parent::set_up();
		$this->log_in( 'administrator' );
		$this->capabilities = array(
			'elicitation' => array(),
			'extensions'  => array( self::TASKS => array() ),
		);
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'no_requests' ) );
		add_filter( 'wp_mcp_seconds_until_task', fn() => 0.5 );
	}

	public function tear_down() {
		if ( wp_has_ability( 'mcp-test/work' ) ) {
			wp_unregister_ability( 'mcp-test/work' );
			wp_unregister_run_type( 'mcp-test/work' );
		}
		parent::tear_down();
	}

	/**
	 * Registers long work, and an ability that starts it.
	 *
	 * @param callable $callback The work.
	 */
	private function register_work( $callback ) {
		wp_register_run_type(
			'mcp-test/work',
			array(
				'label'               => 'Work',
				'permission_callback' => 'is_user_logged_in',
				'callback'            => $callback,
			)
		);
		$this->register( 'mcp-test/work', static fn() => wp_start_run( 'mcp-test/work' ) );
	}

	/**
	 * Registers work that is over in the second request.
	 *
	 * @param mixed $result Its result.
	 */
	private function register_slow_work( $result = 'Done.' ) {
		$this->slices = 0;
		$this->register_work(
			function ( $run ) use ( $result ) {
				if ( 1 === ++$this->slices ) {
					$run->append(
						'progress',
						array(
							'done'  => 1,
							'total' => 2,
						)
					);
					$run->pause();
				}
				return $result;
			}
		);
	}

	private function get_task( $id ) {
		return $this->get_result( 'tasks/get', array( 'taskId' => $id ) );
	}

	public function test_what_is_fast_is_a_normal_answer() {
		$this->register_work( static fn() => array( 'imported' => 3 ) );
		$result = $this->call( 'mcp-test-work' );
		$this->assertSame( 'complete', $result['resultType'] );
		$this->assertSame( '{"imported":3}', $result['content'][0]['text'] );
	}

	public function test_a_task_from_start_to_end() {
		$this->register_slow_work();
		$task = $this->call( 'mcp-test-work' );
		$this->assertSame( 'task', $task['resultType'] );
		$this->assertSame( 'working', $task['status'] );
		$this->assertSame( '1 of 2', $task['statusMessage'] );
		$this->assertNull( $task['ttlMs'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $task['createdAt'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $task['lastUpdatedAt'] );
		$this->assertArrayNotHasKey( 'content', $task );

		$task = $this->get_task( $task['taskId'] );
		$this->assertSame( 'complete', $task['resultType'] );
		$this->assertSame( 'completed', $task['status'] );
		$this->assertSame( 'Done.', $task['result']['content'][0]['text'] );
		$this->assertGreaterThan( 0, $task['ttlMs'] );
	}

	public function test_a_mistake_of_the_tool_is_a_result() {
		$this->register_slow_work( new WP_Error( 'no_file', 'The file is empty.' ) );
		$task = $this->get_task( $this->call( 'mcp-test-work' )['taskId'] );
		$this->assertSame( 'completed', $task['status'] );
		$this->assertTrue( $task['result']['isError'] );
		$this->assertStringContainsString( 'The file is empty.', $task['result']['content'][0]['text'] );
	}

	public function test_work_that_breaks_has_failed() {
		$this->register_work(
			function ( $run ) {
				if ( 1 === ++$this->slices ) {
					// Without progress, the next slice would wait for some seconds.
					$run->append( 'progress', array( 'done' => 1 ) );
					$run->pause();
				}
				throw new Exception( 'Broken.' );
			}
		);
		$task = $this->get_task( $this->call( 'mcp-test-work' )['taskId'] );
		$this->assertSame( 'failed', $task['status'] );
		$this->assertSame( -32603, $task['error']['code'] );
		$this->assertArrayNotHasKey( 'result', $task );
	}

	public function test_a_task_asks_the_person() {
		$this->register_work(
			static function ( $run ) {
				$is_sure = $run->ask( 'sure', array( 'message' => 'Import 3 posts?', 'schema' => array( 'type' => 'boolean' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
				$name    = $run->ask( 'name', array( 'message' => 'Which name?', 'schema' => array( 'type' => 'string' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
				return ( $is_sure ? 'yes ' : 'no ' ) . $name;
			}
		);
		$task = $this->call( 'mcp-test-work' );
		$this->assertSame( 'input_required', $task['status'] );
		$id     = $task['taskId'];
		$update = fn( $responses ) => $this->get_result( 'tasks/update', array( 'taskId' => $id, 'inputResponses' => $responses ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing

		$task = $this->get_task( $id );
		$this->assertSame( 'Import 3 posts?', $task['inputRequests']['sure']['params']['message'] );
		$this->assertSame( array(), $task['inputRequests']['sure']['params']['requestedSchema']['properties'] );
		$this->assertSame( array( 'resultType' ), array_keys( array_diff_key( $update( array( 'other' => array( 'action' => 'accept' ) ) ), array( '_meta' => 1 ) ) ) );
		$this->assertSame( 'input_required', $this->get_task( $id )['status'] );

		$update( array( 'sure' => array( 'action' => 'accept' ) ) );
		$task = $this->get_task( $id );
		$this->assertSame( array( 'name' ), array_keys( $task['inputRequests'] ) );
		$this->assertSame( array( 'answer' ), $task['inputRequests']['name']['params']['requestedSchema']['required'] );

		$update( array( 'name' => array( 'action' => 'accept', 'content' => array( 'answer' => 'Ana' ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( 'yes Ana', $this->get_task( $id )['result']['content'][0]['text'] );
		// The answer comes too late, and changes nothing.
		$update( array( 'sure' => array( 'action' => 'decline' ) ) );
		$this->assertSame( 'completed', $this->get_task( $id )['status'] );
	}

	public function test_an_app_that_can_not_ask_does_not_get_questions() {
		$this->register_work( static fn( $run ) => $run->ask( 'sure', array( 'message' => 'Sure?' ) ) ? 'yes' : 'no' );
		$id = $this->call( 'mcp-test-work' )['taskId'];
		unset( $this->capabilities['elicitation'] );
		$task = $this->get_task( $id );
		$this->assertSame( 'working', $task['status'] );
		$this->assertArrayNotHasKey( 'inputRequests', $task );
	}

	/**
	 * Otherwise, an agent could agree to its own work.
	 */
	public function test_an_app_can_not_answer_what_is_only_for_a_person() {
		$this->register_work(
			static function ( $run ) {
				$question = array(
					'message'       => 'Delete 3 posts?',
					'schema'        => array( 'type' => 'boolean' ),
					'is_for_person' => true,
				);
				return $run->ask( 'sure', $question ) ? 'Deleted.' : 'Kept.';
			}
		);
		$task = $this->call( 'mcp-test-work' );
		$this->assertSame( 'working', $task['status'] );
		$this->assertStringContainsString( 'has to answer in WordPress: "Delete 3 posts?" http', $task['statusMessage'] );

		$answers = array( 'sure' => array( 'action' => 'accept' ) );
		$this->get_result( 'tasks/update', array( 'taskId' => $task['taskId'], 'inputResponses' => $answers ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$task = $this->get_task( $task['taskId'] );
		$this->assertSame( 'working', $task['status'] );
		$this->assertArrayNotHasKey( 'inputRequests', $task );
		$this->assertSame( 'waiting', wp_get_run( $task['taskId'] )->state );

		// The tool for apps without tasks does not ask either.
		$this->capabilities = array( 'elicitation' => array() );
		$result             = $this->call( 'core-run-get', array( 'id' => $task['taskId'] ) );
		$this->assertStringContainsString( 'Delete 3 posts?', $result['content'][0]['text'] );
		$this->assertSame( 'waiting', wp_get_run( $task['taskId'] )->state );
	}

	public function test_stops_a_task() {
		$this->register_slow_work();
		$id = $this->call( 'mcp-test-work' )['taskId'];
		$this->get_result( 'tasks/cancel', array( 'taskId' => $id ) );
		$this->assertSame( 'cancelled', $this->get_task( $id )['status'] );
		// Again is fine.
		$this->get_result( 'tasks/cancel', array( 'taskId' => $id ) );
		$this->assertSame( 1, $this->slices );
	}

	public function test_nobody_sees_the_tasks_of_someone_else() {
		$this->register_slow_work();
		$id = $this->call( 'mcp-test-work' )['taskId'];
		$this->log_in( 'administrator' );
		foreach ( array( 'tasks/get', 'tasks/update', 'tasks/cancel' ) as $method ) {
			$this->assertSame( -32602, $this->send( $method, array( 'taskId' => $id ) )->get_data()['error']['code'] );
		}
	}

	public function test_an_app_without_tasks_waits_with_a_tool() {
		$this->register_slow_work();
		$this->capabilities = array();
		$this->assertSame( -32021, $this->send( 'tasks/get', array( 'taskId' => 'a' ) )->get_data()['error']['code'] );
		$result = $this->call( 'mcp-test-work' );
		$this->assertSame( 'complete', $result['resultType'] );
		$text = $result['content'][0]['text'];
		$this->assertStringContainsString( '1 of 2', $text );
		$this->assertSame( 1, preg_match( '/\{"id":"[^"]+"\}/', $text, $matches ) );
		$result = $this->call( 'run-read-only-tool', array( 'name' => 'core-run-get', 'arguments' => json_decode( $matches[0], true ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( 'Done.', $result['content'][0]['text'] );
	}

	public function test_only_apps_that_say_so_hear_about_tasks() {
		$this->assertArrayHasKey( self::TASKS, $this->get_result( 'server/discover' )['capabilities']['extensions'] );
	}

	/**
	 * Changes many posts, with the agreement of the person.
	 *
	 * @param array  $input  The input.
	 * @param string $action What the person does.
	 * @return array The question, and the result.
	 */
	private function update_many( $input, $action = 'accept' ) {
		$arguments = array(
			'name'      => 'core/content-update-many',
			'arguments' => $input,
		);
		$asked     = $this->call( 'run-tool', $arguments );
		$this->assertSame( 'input_required', $asked['resultType'], wp_json_encode( $asked ) );
		$key = array_key_first( $asked['inputRequests'] );
		return array(
			$asked['inputRequests'][ $key ]['params']['message'],
			$this->call(
				'run-tool',
				$arguments,
				array(
					'requestState'   => $asked['requestState'],
					'inputResponses' => array( $key => array( 'action' => $action ) ),
				)
			),
		);
	}

	public function test_registers_its_work_once() {
		// Without the message that it is there already.
		WP_Abilities_Content_Many::register_run_type();
		$this->assertIsArray( WP_Run_Types_Registry::get_instance()->get( 'core/content-update-many' ) );
	}

	public function test_changes_many_posts() {
		$ids   = self::factory()->post->create_many( 25, array( 'post_status' => 'draft', 'post_title' => 'Boat' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$page  = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$term  = self::factory()->category->create( array( 'name' => 'Harbour' ) );
		$input = array(
			'where' => array(
				'type' => 'post',
				'ids'  => array_merge( $ids, array( $page ) ),
			),
			'data'  => array(
				'status'   => 'publish',
				'addTerms' => array( 'category' => array( $term ) ),
			),
		);

		list( $question, $result ) = $this->update_many( $input, 'decline' );
		$this->assertSame( 'Change 26 items (Posts)? Status: Published. Add Categories: Harbour. They are: “Boat”, “Boat”, “Boat”, …', $question );
		$this->assertTrue( $result['isError'] );
		$this->assertSame( 'draft', get_post_status( $ids[0] ) );

		$result = $this->update_many( $input )[1];
		while ( 'working' === ( $result['status'] ?? '' ) ) {
			$result = $this->get_task( $result['taskId'] );
		}
		$content = $result['content'] ?? $result['result']['content'];
		$text    = end( $content )['text'];
		$data    = json_decode( $text, true );
		$this->assertSame( 25, $data['changed'], $text );
		$this->assertSame( $page, $data['failed'][0]['id'] );
		foreach ( $ids as $id ) {
			$this->assertSame( 'publish', get_post_status( $id ) );
			$this->assertTrue( has_category( $term, $id ) );
		}
	}

	public function test_changes_only_what_the_person_may_edit() {
		$this->log_in( 'author' );
		$own   = self::factory()->post->create( array( 'post_author' => get_current_user_id() ) );
		$other = self::factory()->post->create( array( 'post_author' => 1 ) );
		$input = array(
			'where' => array(
				'type' => 'post',
				'ids'  => array( $own, $other ),
			),
			'data'  => array( 'status' => 'draft' ),
		);
		$this->update_many( $input );
		$this->assertSame( 'draft', get_post_status( $own ) );
		$this->assertSame( 'publish', get_post_status( $other ) );
	}

	public function test_says_what_can_not_work_before_it_asks() {
		$input  = array(
			'where' => array(
				'type' => 'post',
				'ids'  => array( 1 ),
			),
			'data'  => array( 'addTerms' => array( 'category' => array( 99999 ) ) ),
		);
		$result = $this->call( 'core-content-update-many', $input );
		$this->assertTrue( $result['isError'] );
		$input['data'] = array( 'addTerms' => array( 'nothing' => array( 1 ) ) );
		$this->assertTrue( $this->call( 'core-content-update-many', $input )['isError'] );
	}
}
