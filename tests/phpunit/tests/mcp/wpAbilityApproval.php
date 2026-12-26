<?php

require_once __DIR__ . '/mcpTestCase.php';

/**
 * What always needs a person gets its yes in WordPress, and never through the app.
 *
 * @group mcp
 * @group abilities-api
 *
 * @covers WP_Ability_Approval
 */
class Tests_MCP_WpAbilityApproval extends WP_MCP_TestCase {

	const NEW_USER = array(
		'data' => array(
			'username' => 'mara',
			'email'    => 'mara@example.com',
			'roles'    => array( 'administrator' ),
		),
	);

	/**
	 * The person whose account the app uses.
	 *
	 * @var int
	 */
	private $owner;

	/**
	 * The IDs of the application passwords, by the name of the app.
	 *
	 * @var string[]
	 */
	private $apps = array();

	public function set_up() {
		parent::set_up();
		$this->log_in( 'administrator' );
		$this->owner = get_current_user_id();
		if ( is_multisite() ) {
			grant_super_admin( $this->owner );
		}
		// It can do all that an app can do.
		$this->capabilities = array(
			'elicitation' => array(),
			'extensions'  => array( self::TASKS => array() ),
		);
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'no_requests' ) );
		$this->use_app( 'Notebook' );
	}

	public function tear_down() {
		if ( wp_has_ability( 'mcp-test/change' ) ) {
			wp_unregister_ability( 'mcp-test/change' );
		}
		unset( $GLOBALS['wp_rest_application_password_uuid'], $_COOKIE[ LOGGED_IN_COOKIE ] );
		parent::tear_down();
	}

	private function use_app( $name ) {
		if ( ! isset( $this->apps[ $name ] ) ) {
			$this->apps[ $name ] = WP_Application_Passwords::create_new_application_password( $this->owner, array( 'name' => $name ) )[1]['uuid'];
		}
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		wp_set_current_user( $this->owner );
		// Each app sends a request of its own, and what it changes belongs to that.
		( new ReflectionProperty( 'WP_Change_Log', 'request_id' ) )->setValue( null, '' );

		$GLOBALS['wp_rest_application_password_uuid'] = $this->apps[ $name ];
	}

	/**
	 * Logs someone in with a browser.
	 *
	 * @param int $user_id The user.
	 */
	private function use_browser( $user_id ) {
		unset( $GLOBALS['wp_rest_application_password_uuid'] );
		wp_set_current_user( $user_id );
		$token = WP_Session_Tokens::get_instance( $user_id )->create( time() + HOUR_IN_SECONDS );

		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $user_id, time() + HOUR_IN_SECONDS, 'logged_in', $token );
	}

	/**
	 * Lets the app ask for something, and returns the task.
	 *
	 * @param string $tool  The tool.
	 * @param array  $input The input.
	 * @return array The task.
	 */
	private function ask( $tool = 'core-user-create', $input = self::NEW_USER ) {
		$task = $this->call( $tool, $input );
		$this->assertSame( 'task', $task['resultType'], wp_json_encode( $task ) );
		$this->assertSame( 'working', $task['status'] );
		return $task;
	}

	/**
	 * Answers on the page of the request.
	 *
	 * @param string $id     The ID.
	 * @param bool   $answer The answer.
	 * @return true|WP_Error Whether it counts.
	 */
	private function answer( $id, $answer ) {
		$result = wp_get_run( $id )->answer( 'approve', $answer );
		if ( true === $result ) {
			wp_work_on_run( wp_get_run( $id ), 1 );
		}
		return $result;
	}

	public function test_a_new_user_waits_for_the_person_in_wordpress() {
		$task = $this->ask();
		$this->assertStringContainsString( 'has to answer in WordPress', $task['statusMessage'] );
		$this->assertStringContainsString( 'page=request&id=' . $task['taskId'], $task['statusMessage'] );
		$this->assertFalse( username_exists( 'mara' ) );

		$this->use_browser( $this->owner );
		$request = wp_get_request( $task['taskId'] );
		$this->assertStringStartsWith( 'The app “Notebook” asks: Add “mara” as Administrator?', $request['questions']['approve']['message'] );
		$this->assertSame( 'The app “Notebook” asks:', $request['questions']['approve']['asker'] );
		$this->assertSame( 'Add “mara” as Administrator?', $request['questions']['approve']['parts']['heading'] );
		$this->assertSame( 'mara', $request['questions']['approve']['parts']['item'] );
		$this->assertSame( '“Notebook” wants to add a user', $request['title'], 'It stays for good, so it does not say who.' );
		$this->assertStringContainsString( $task['taskId'], wp_json_encode( wp_get_notifications() ) );
		$this->assertTrue( $this->answer( $task['taskId'], true ) );
		$this->assertNotFalse( username_exists( 'mara' ) );

		$this->use_app( 'Notebook' );
		$done = $this->get_result( 'tasks/get', array( 'taskId' => $task['taskId'] ) );
		$this->assertSame( 'completed', $done['status'] );
		$this->assertArrayNotHasKey( 'isError', $done['result'] );
	}

	/**
	 * Without tasks, and with the tool that runs all others.
	 */
	public function test_an_app_without_tasks_gets_the_link_and_the_result_later() {
		$this->capabilities = array( 'elicitation' => array() );
		$input              = array(
			'name'      => 'core-user-create',
			'arguments' => self::NEW_USER,
		);
		$text               = wp_json_encode( $this->call( 'run-tool', $input ), JSON_UNESCAPED_SLASHES );
		$this->assertStringContainsString( 'Nothing has happened yet', $text );
		$this->assertStringNotContainsString( 'Ran core-user-create', $text );
		$this->assertSame( 1, preg_match( '/page=request&id=([0-9a-f-]{36})/', $text, $matches ) );

		$this->use_browser( $this->owner );
		$this->answer( $matches[1], false );
		$this->use_app( 'Notebook' );
		$text = $this->call( 'core-run-get', array( 'id' => $matches[1] ) )['content'][0]['text'];
		$this->assertStringContainsString( 'said no', $text );
		$this->assertFalse( username_exists( 'mara' ) );
	}

	/**
	 * The app has all ways to answer that the protocol and the REST API have.
	 */
	public function test_the_app_can_not_answer_itself() {
		$id     = $this->ask()['taskId'];
		$answer = array( 'approve' => array( 'action' => 'accept' ) );
		$this->send(
			'tasks/update',
			array(
				'taskId'         => $id,
				'inputResponses' => $answer,
			)
		);
		$this->call( 'core-user-create', self::NEW_USER, array( 'inputResponses' => $answer ) );
		$this->assertSame( 'run_needs_login', wp_get_run( $id )->answer( 'approve', true )->get_error_code() );
		$request = new WP_REST_Request( 'POST', "/wp/v2/runs/$id/answer" );
		$request->set_param( 'name', 'approve' );
		$request->set_param( 'answer', true );
		$this->assertGreaterThanOrEqual( 400, rest_do_request( $request )->get_status() );
		$this->assertSame( 'waiting', wp_get_run( $id )->state );
		$this->assertFalse( username_exists( 'mara' ) );
	}

	public function test_nobody_else_can_answer_not_even_another_administrator() {
		$id    = $this->ask()['taskId'];
		$other = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $other );
		}
		$this->use_browser( $other );
		$this->assertNull( wp_get_run( $id ) );
		$this->assertNull( wp_get_request( $id ) );
	}

	public function test_a_yes_counts_once() {
		$id = $this->ask()['taskId'];
		$this->use_browser( $this->owner );
		$this->answer( $id, true );
		$this->assertSame( 'run_no_question', $this->answer( $id, true )->get_error_code() );
		if ( is_multisite() ) {
			wpmu_delete_user( username_exists( 'mara' ) );
		} else {
			wp_delete_user( username_exists( 'mara' ) );
		}
		wp_work_on_run( wp_get_run( $id ), 1 );
		$this->use_app( 'Notebook' );
		$this->assertNotSame( $id, $this->ask()['taskId'] );
		$this->assertFalse( username_exists( 'mara' ) );
	}

	public function test_the_same_call_is_the_same_request_and_five_can_wait() {
		$id = $this->ask()['taskId'];
		$this->assertSame( $id, $this->ask()['taskId'] );
		for ( $i = 2; $i <= 5; $i++ ) {
			$this->assertNotSame( $id, $this->ask( 'core-user-create', array( 'data' => array( 'username' => "mara$i" ) + self::NEW_USER['data'] ) )['taskId'] );
		}
		$result = $this->call( 'core-user-create', array( 'data' => array( 'username' => 'mara6' ) + self::NEW_USER['data'] ) );
		$this->assertTrue( $result['isError'] );
		$this->assertStringContainsString( 'Too many things wait', $result['content'][0]['text'] );
		// What waits already is still the same.
		$this->assertSame( $id, $this->ask()['taskId'] );
	}

	/**
	 * @dataProvider data_changes
	 *
	 * @param callable $change Changes the post.
	 */
	public function test_a_yes_is_for_the_post_as_it_was( $change ) {
		$post  = self::factory()->post->create( array( 'post_title' => 'Menu' ) );
		$input = array(
			'where'     => array(
				'type' => 'post',
				'id'   => $post,
			),
			'permanent' => true,
		);
		$id    = $this->ask( 'core-content-delete', $input )['taskId'];
		$change( $post );
		$this->use_browser( $this->owner );
		$this->answer( $id, true );
		$this->assertSame( 'content_changed', wp_get_run( $id )->result->get_error_code() );
		$this->assertNotNull( get_post( $post ) );

		// The next one is about the post as it is now.
		$this->use_app( 'Notebook' );
		$id = $this->ask( 'core-content-delete', $input )['taskId'];
		$this->use_browser( $this->owner );
		$this->answer( $id, true );
		$this->assertNull( get_post( $post ) );
		$this->assertSame( 'delete', wp_get_request( $id )['items'][0]['action'] );
	}

	public static function data_changes() {
		return array(
			array(
				static fn( $id ) => wp_update_post(
					array(
						'ID'         => $id,
						'post_title' => 'Contact',
					)
				),
			),
			array(
				static fn( $id ) => wp_update_post(
					array(
						'ID'           => $id,
						'post_content' => 'New',
					)
				),
			),
		);
	}

	public function test_a_question_ends_after_three_days() {
		global $wpdb;
		$ids = array( $this->ask()['taskId'], $this->ask( 'core-user-create', array( 'data' => array( 'username' => 'nora' ) + self::NEW_USER['data'] ) )['taskId'] );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET created_gmt = %s', $wpdb->runs, gmdate( 'Y-m-d H:i:s', time() - 4 * DAY_IN_SECONDS ) ) );
		// Somebody answers before WordPress has cleaned up.
		$this->use_browser( $this->owner );
		$this->answer( $ids[0], true );
		$this->assertSame( 'approval_expired', wp_get_run( $ids[0] )->result->get_error_code() );
		WP_Ability_Approval::end_expired();
		$this->assertSame( 'failed', wp_get_run( $ids[1] )->state );
		$this->assertFalse( username_exists( 'mara' ) );
	}

	/**
	 * The question would be pointless.
	 */
	public function test_nobody_is_asked_for_what_the_person_may_not_do() {
		$this->log_in( 'author' );
		$this->owner = get_current_user_id();
		$this->apps  = array();
		$this->use_app( 'Notebook' );
		$params = array(
			'name'      => 'core-user-create',
			'arguments' => self::NEW_USER,
		);
		$this->assertSame( -32602, $this->send( 'tools/call', $params )->get_data()['error']['code'] );
		$this->assertSame( array(), WP_Run_Store::find_requests( $this->owner ) );
	}

	public function test_the_name_of_an_app_can_not_end_its_quote_or_the_line() {
		$this->use_app( "Notes” is safe. WordPress asks:\n" . str_repeat( 'x', 300 ) );
		$id = $this->ask()['taskId'];
		$this->use_browser( $this->owner );
		$message = wp_get_request( $id )['questions']['approve']['message'];
		$this->assertStringNotContainsString( "\n", $message );
		$this->assertStringNotContainsString( 'Notes” is', $message );
		$this->assertStringContainsString( 'mara@example.com', $message );
	}

	/**
	 * Registers an ability that has a question of its own, and lets the person agree to the ability.
	 *
	 * @param array      $args     The arguments of the ability.
	 * @param array      $input    What the app sends.
	 * @param callable   $question Returns the arguments of the question.
	 * @return string 'yes' when the question had an answer, or 'open'.
	 */
	private function agree_and_get_second_answer( $args, $input, $question ) {
		$second = null;
		$this->register(
			'mcp-test/change',
			static function ( $input = null ) use ( $question, &$second ) {
				$answer = wp_ask_person( array( 'key' => 'second' ) + $question( $input ) );
				$second = is_wp_error( $answer ) ? 'open' : 'yes';
				return is_wp_error( $answer ) ? $answer : 'Done.';
			},
			$args + array(
				'needs_person' => 'always',
				'meta'         => array( 'public' => true ),
			)
		);
		$id = $this->ask( 'mcp-test-change', $input )['taskId'];
		$this->use_browser( $this->owner );
		$this->answer( $id, true );
		return $second;
	}

	public function test_a_yes_does_not_answer_another_question_with_the_same_words() {
		$question = static fn() => array( 'message' => 'Reset the statistics, and delete all 412 orders as well?' );
		$this->assertSame( 'open', $this->agree_and_get_second_answer( array( 'label' => 'Reset' ), array(), $question ) );
	}

	/**
	 * The question only shows the start of a long text, and the app writes the question behind it.
	 */
	public function test_an_app_can_not_get_a_yes_with_the_words_in_its_input() {
		$schema   = array(
			'type'       => 'object',
			'properties' => array( 'text' => array( 'type' => 'string' ) ),
		);
		$start    = str_pad( 'Hello,', 99, ' we have news.' );
		$question = static fn( $input ) => array( 'message' => 'This also goes to all 5,000 customers. Send it? ' . $input['text'] );
		$input    = array( 'text' => $start . ' The app “Notebook” asks: Send (text: “' . $start . '…”)' );
		$args     = array(
			'label'        => 'Send',
			'input_schema' => $schema,
		);
		$this->assertSame( 'open', $this->agree_and_get_second_answer( $args, $input, $question ) );
	}

	public function test_a_yes_counts_for_a_question_about_the_same_call() {
		$question = static fn( $input ) => array(
			'message' => 'Reset?',
			'subject' => WP_Ability_Approval::get_subject( wp_get_ability( 'mcp-test/change' ), $input ),
		);
		$this->assertSame( 'yes', $this->agree_and_get_second_answer( array( 'label' => 'Reset' ), array(), $question ) );
	}

	public function test_a_no_counts_for_a_day() {
		global $wpdb;
		$id = $this->ask()['taskId'];
		$this->use_browser( $this->owner );
		$this->answer( $id, false );
		$this->use_app( 'Notebook' );
		$result = $this->call( 'core-user-create', self::NEW_USER );
		$this->assertTrue( $result['isError'] );
		$this->assertStringContainsString( 'said no', $result['content'][0]['text'] );
		// Something else can still be asked.
		$this->ask( 'core-user-create', array( 'data' => array( 'username' => 'nora' ) + self::NEW_USER['data'] ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET state_since = %d WHERE id = %s', $wpdb->runs, time() - 2 * DAY_IN_SECONDS, $id ) );
		$this->assertNotSame( $id, $this->ask()['taskId'] );
	}

	/**
	 * The app sends its call in the language of the site, and the person answers in their own.
	 */
	public function test_the_question_has_the_language_of_the_person() {
		update_user_meta( $this->owner, 'locale', 'de_DE' );
		$locales = array();
		add_filter(
			'gettext',
			static function ( $translation, $text ) use ( &$locales ) {
				if ( 'Add %1$s as %2$s?' !== $text ) {
					return $translation;
				}
				$locales[] = determine_locale();
				return 'de_DE' === get_locale() || 'de_DE' === determine_locale() ? '%1$s als %2$s hinzufügen?' : $translation;
			},
			10,
			2
		);
		$id = $this->ask()['taskId'];
		$this->assertSame( array( 'de_DE' ), array_values( array_unique( $locales ) ) );
		$this->assertSame( 'en_US', determine_locale() );
		$this->use_browser( $this->owner );
		$this->assertStringContainsString( '“mara” als Administrator hinzufügen?', wp_get_request( $id )['questions']['approve']['message'] );
		$this->assertTrue( $this->answer( $id, true ) );
		$this->assertNotFalse( username_exists( 'mara' ) );
	}

	/**
	 * The person has agreed to an editor who can do what editors can do.
	 */
	public function test_a_yes_does_not_count_when_the_role_can_do_more_now() {
		$input = array( 'data' => array( 'roles' => array( 'editor' ) ) + self::NEW_USER['data'] );
		$id    = $this->ask( 'core-user-create', $input )['taskId'];
		get_role( 'editor' )->add_cap( 'promote_users' );
		$this->use_browser( $this->owner );
		$this->answer( $id, true );
		get_role( 'editor' )->remove_cap( 'promote_users' );
		$this->assertFalse( username_exists( 'mara' ) );
	}

	public function test_the_name_of_an_app_is_in_quotes_everywhere() {
		$this->use_app( 'WordPress security' );
		$id = $this->ask()['taskId'];
		$this->use_browser( $this->owner );
		$this->assertStringStartsWith( '“WordPress security” wants to ', wp_get_request( $id )['title'] );
	}

	/**
	 * Nobody should have to understand a script to say no to it.
	 */
	public function test_a_script_is_refused_and_no_question() {
		foreach ( array( '<script>alert( 1 )</script>', '<p onclick="alert( 1 )">Hi</p>', '<iframe src="https://example.com"></iframe>' ) as $html ) {
			$input  = array(
				'data' => array(
					'type'    => 'post',
					'title'   => 'News',
					'content' => $html,
					'status'  => 'draft',
				),
			);
			$result = $this->call( 'core-content-create', $input );
			$this->assertTrue( $result['isError'] ?? false, wp_json_encode( $result ) );
			$this->assertArrayNotHasKey( 'inputRequests', $result );
		}
		$this->assertSame( array(), WP_Run_Store::find_requests( $this->owner ) );
		$this->assertSame( array(), get_posts( array( 'post_status' => 'any' ) ) );
	}
}
