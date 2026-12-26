<?php

/**
 * Tests tasks in other services, with the two example connectors, and the rules for writing.
 *
 * @group connectors
 */
class Connectors_Tasks_Test extends WP_UnitTestCase {

	private static $editor;

	/** The requests to the services. */
	private $requests = array();

	public static function set_up_before_class() {
		parent::set_up_before_class();
		// The login of Fern is on this computer, which is only possible on a local site.
		putenv( 'WP_ENVIRONMENT_TYPE=local' );
		foreach ( array( 'services', 'services-tasks', 'elm-boards', 'fern-issues' ) as $file ) {
			require_once dirname( __DIR__, 4 ) . "/tools/slopfork/connectors-demo/$file.php";
		}
		$GLOBALS['wp_filter']['wp_connectors_init']->do_action( array( WP_Connector_Registry::get_instance() ) );
		self::$answers = array_column( $GLOBALS['wp_filter']['pre_http_request']->callbacks[10], 'function' );
		self::$editor  = self::factory()->user->create( array( 'role' => 'editor' ) );
	}

	/** The functions that answer as the services. The hooks are gone after the first test. */
	private static $answers;

	public static function tear_down_after_class() {
		// WordPress remembers the last one, so it has to see another one before this is gone.
		putenv( 'WP_ENVIRONMENT_TYPE=production' );
		wp_get_environment_type();
		putenv( 'WP_ENVIRONMENT_TYPE' );
		foreach ( array_keys( wp_get_connectors() ) as $id ) {
			if ( in_array( $id, array( 'elm-boards', 'fern-issues', 'acme-pages' ), true ) ) {
				WP_Connector_Registry::get_instance()->unregister( $id );
			}
		}
		parent::tear_down_after_class();
	}

	public function set_up() {
		parent::set_up();
		remove_all_filters( 'pre_http_request' );
		foreach ( self::$answers as $answer ) {
			add_filter( 'pre_http_request', $answer, 10, 3 );
		}
		$this->requests = array();
		add_filter(
			'pre_http_request',
			function ( $response, $args, $url ) {
				$this->requests[] = array( $args['method'], $url );
				return $response;
			},
			5,
			3
		);
		_wp_register_default_connector_uses();
		wp_set_current_user( self::$editor );
	}

	private function connect( $id, $user = 0 ) {
		if ( 'elm-boards' === $id ) {
			$this->assertTrue( wp_connect_connector( $id, 'elm_token_demo' ) );
			return;
		}
		_wp_run_with_connector_owner(
			$user,
			static function () use ( $id, $user ) {
				_wp_start_connector_connection(
					$id,
					wp_json_encode(
						array(
							'access'  => ( $user ? 'ana.' : 'team.' ) . ( time() + HOUR_IN_SECONDS ) . '.x',
							'refresh' => '',
							'expires' => 0,
						)
					)
				);
				wp_check_connector( $id );
			}
		);
		$this->assertSame( 'connected', wp_get_connector_state( $id, $user )['state'] );
	}

	private function ask( $ability, $input = array(), $args = array() ) {
		return wp_ask_connector( 'core/agents-tasks', "core/$ability", $input, $args );
	}

	/**
	 * @dataProvider data_services
	 */
	public function test_a_task_from_the_start_to_the_end( $id, $list_id, $has_canceled, $labels ) {
		$this->connect( $id );
		$lists = wp_list_pluck( $this->ask( 'task-list-query' )['items'], 'id' );
		$this->assertContains( $list_id, $lists );
		$people = wp_list_pluck( $this->ask( 'task-person-query', array( 'list' => $list_id ) )['items'], 'name', 'id' );
		$this->assertSame( 'Jonas Weber', $people['p-jonas'] );

		$task = $this->ask(
			'task-create',
			array(
				'list'   => $list_id,
				'title'  => 'Footer covers the form',
				'text'   => "On a phone.\nhttps://example.org/?p=1",
				'person' => 'p-jonas',
				'due'    => '2027-01-31',
			)
		);
		$this->assertNotWPError( $task );
		$this->assertSame( array( 'open', 'Jonas Weber', '2027-01-31', $list_id ), array( $task['status'], $task['person']['name'], $task['due'], $task['list']['id'] ) );
		$this->assertNotEmpty( $task['url'] );

		foreach ( array( 'doing', 'done', 'open' ) as $status ) {
			$changed = $this->ask(
				'task-update',
				array(
					'id'     => $task['id'],
					'status' => $status,
				)
			);
			$this->assertSame( array( $status, $labels[ $status ] ), array( $changed['status'], $changed['status_label'] ) );
			$this->assertSame( 'Footer covers the form', $changed['title'] );
		}
		$canceled = $this->ask(
			'task-update',
			array(
				'id'     => $task['id'],
				'status' => 'canceled',
				'person' => null,
				'title'  => 'Another title',
			)
		);
		$this->assertSame( array( $has_canceled ? 'canceled' : 'done', null, 'Another title' ), array( $canceled['status'], $canceled['person'], $canceled['title'] ) );

		$this->assertNotEmpty(
			$this->ask(
				'task-comment',
				array(
					'id'   => $task['id'],
					'text' => 'It is online.',
				)
			)['id']
		);
		$all = $this->ask( 'task-get', array( 'id' => $task['id'] ) );
		$this->assertStringContainsString( 'On a phone.', $all['text'] );
		$this->assertSame( 'It is online.', $all['comments'][0]['text'] );

		$found = $this->ask( 'task-query', array( 'ids' => array( $task['id'], 'nothing' ) ) );
		$this->assertSame( array( $task['id'] ), wp_list_pluck( $found['items'], 'id' ) );
		$this->assertSame(
			array(),
			$this->ask(
				'task-query',
				array(
					'search' => 'Footer',
					'list'   => $list_id,
				)
			)['items']
		);
		$this->assertSame( 'connector_not_found', $this->ask( 'task-get', array( 'id' => 'nothing' ) )->get_error_code() );
		$this->assertSame(
			'connector_invalid',
			$this->ask(
				'task-create',
				array(
					'list'  => 'nothing',
					'title' => 'A',
				)
			)->get_error_code()
		);
	}

	public static function data_services() {
		return array(
			'columns with free names' => array(
				'elm-boards',
				'b-web',
				false,
				array(
					'open'  => 'To do',
					'doing' => 'With Jonas',
					'done'  => 'Online',
				),
			),
			'a fixed workflow'        => array(
				'fern-issues',
				't-web',
				true,
				array(
					'open'  => 'Todo',
					'doing' => 'In progress',
					'done'  => 'Done',
				),
			),
		);
	}

	public function test_the_same_task_is_not_created_twice() {
		$this->connect( 'elm-boards' );
		$create = fn( $key, $title = 'Once' ) => $this->ask(
			'task-create',
			array(
				'list'  => 'b-web',
				'title' => $title,
			),
			array( 'key' => $key )
		);
		$count  = static fn() => count( get_option( 'demo_tasks' ) );
		$first  = $create( 'note-1' );
		$before = $count();
		$this->assertSame( array( 'is_repeated' => true ) + $first, $create( 'note-1' ) );
		$this->assertSame( $before, $count() );
		// Another time, or another text.
		$create( 'note-2' );
		$create( 'note-1', 'Something else' );
		$this->assertSame( $before + 2, $count() );
	}

	public function test_a_lost_answer_is_not_a_no() {
		$this->connect( 'elm-boards' );
		$lose   = static fn( $response, $args ) => 'POST' === $args['method'] ? new WP_Error( 'http_request_failed', 'Timeout' ) : $response;
		add_filter( 'pre_http_request', $lose, 20, 2 );
		$create = fn() => $this->ask(
			'task-create',
			array(
				'list'  => 'b-web',
				'title' => 'Lost',
			),
			array( 'key' => 'note-1' )
		);
		$this->assertSame( 'connector_unknown', $create()->get_error_code() );
		remove_filter( 'pre_http_request', $lose, 20 );
		$count = count( get_option( 'demo_tasks' ) );
		// It was there already, and nobody tries it again without a look.
		$this->assertSame( 'connector_unknown', $create()->get_error_code() );
		$this->assertCount( $count, get_option( 'demo_tasks' ) );
	}

	public function test_only_one_of_several_requests_starts_a_change() {
		$this->assertTrue( _wp_start_connector_change( 'wp_connector_once_test' ) );
		$this->assertSame( 'started', get_transient( 'wp_connector_once_test' ) );
		$this->assertFalse( _wp_start_connector_change( 'wp_connector_once_test' ) );
		delete_transient( 'wp_connector_once_test' );
		$this->assertTrue( _wp_start_connector_change( 'wp_connector_once_test' ) );
	}

	public function test_the_same_status_can_be_set_again() {
		$this->connect( 'elm-boards' );
		$set = fn( $status ) => $this->ask(
			'task-update',
			array(
				'id'     => 'e1',
				'status' => $status,
			),
			array( 'key' => 'agent' )
		)['status'];
		$this->assertSame( array( 'done', 'open', 'done' ), array( $set( 'done' ), $set( 'open' ), $set( 'done' ) ) );
		$this->assertSame( 'done', $this->ask( 'task-get', array( 'id' => 'e1' ) )['status'] );
	}

	public function test_a_refused_change_can_be_tried_again() {
		$this->connect( 'elm-boards' );
		$create = fn() => $this->ask(
			'task-create',
			array(
				'list'  => 'b-web',
				'title' => 'Again',
			),
			array( 'key' => 'note-1' )
		);
		update_option( 'demo_services_mode', 'busy' );
		$this->assertSame( 'connector_try_later', $create()->get_error_code() );
		update_option( 'demo_services_mode', 'normal' );
		delete_transient( 'wp_connector_pause_elm-boards' );
		$this->assertSame( 'Again', $create()['title'] );
	}

	/**
	 * @expectedIncorrectUsage wp_connector_request
	 */
	public function test_only_an_ability_that_writes_can_change_something() {
		$this->connect( 'elm-boards' );
		$put = static fn() => wp_connector_request(
			'elm-boards',
			'cards/e1',
			array(
				'method' => 'PUT',
				'body'   => array( 'name' => 'Changed' ),
			)
		);
		$this->assertWPError( $put() );

		// Also not during a question that only reads, and never with DELETE.
		$results = array();
		add_filter(
			'pre_http_request',
			static function ( $response, $args, $url ) use ( &$results, $put ) {
				if ( str_contains( $url, 'boards' ) && ! $results ) {
					$results['reading'] = $put();
				} elseif ( 'POST' === $args['method'] ) {
					$results['deleting'] = wp_connector_request( 'elm-boards', 'cards/e1', array( 'method' => 'DELETE' ) );
				}
				return $response;
			},
			30,
			3
		);
		$this->ask( 'task-list-query', array(), array( 'is_fresh' => true ) );
		$this->ask(
			'task-create',
			array(
				'list'  => 'b-web',
				'title' => 'A',
			)
		);
		$this->assertWPError( $results['reading'] );
		$this->assertWPError( $results['deleting'] );
		$this->assertNotContains( 'DELETE', array_column( $this->requests, 0 ) );
		$this->assertFalse( $GLOBALS['wp_connector_is_writing'] );
	}

	public function test_people_see_in_whose_name_it_is_written() {
		$this->connect( 'fern-issues' );
		$sender = wp_get_connector_sender( 'core/agents-tasks', self::$editor );
		$this->assertSame( array( 'Fern Issues', 'Web team', false ), array( $sender['name'], $sender['account'], $sender['is_personal'] ) );

		$this->connect( 'fern-issues', self::$editor );
		$sender = wp_get_connector_sender( 'core/agents-tasks', self::$editor );
		$this->assertSame( array( 'Ana Costa', true ), array( $sender['account'], $sender['is_personal'] ) );

		$this->ask(
			'task-comment',
			array(
				'id'   => 'f1',
				'text' => 'Mine',
			),
			array( 'user' => self::$editor )
		);
		$this->ask(
			'task-comment',
			array(
				'id'   => 'f1',
				'text' => 'Ours',
			)
		);
		$this->assertSame( array( 'Ana Costa', 'Web team' ), wp_list_pluck( $this->ask( 'task-get', array( 'id' => 'f1' ) )['comments'], 'author' ) );
	}

	public function test_an_agent_asks_before_it_writes_and_then_does_it_once() {
		$this->connect( 'elm-boards' );
		$ability = $this->register_ability( 'core/task-create' );
		$input   = array(
			'list'   => 'b-web',
			'title'  => 'From an agent',
			'text'   => 'The whole text.',
			'person' => 'p-jonas',
			'due'    => '2027-01-31',
		);
		$count   = count( demo_tasks_get( 'elm' ) );
		$error   = $ability->execute( $input );
		$this->assertSame( 'person_needed', $error->get_error_code() );
		$this->assertCount( $count, demo_tasks_get( 'elm' ) );
		$question = $error->get_error_data()['question'];
		foreach ( array( 'From an agent', 'Website', 'Elm Boards', 'The whole text.', 'Jonas Weber', '2027-01-31', 'Website of the harbour' ) as $part ) {
			$this->assertStringContainsString( $part, $question['message'] );
		}

		// A yes is only for this text.
		add_filter( 'wp_ask_person_answer', static fn( $answer, $args ) => $args['key'] === $question['key'] ? array( 'action' => 'accept' ) : $answer, 10, 2 );
		$this->assertSame( 'person_needed', $ability->execute( array( 'text' => 'Another text.' ) + $input )->get_error_code() );
		$task = $ability->execute( $input );
		$this->assertSame( 'From an agent', $task['title'] );
		$this->assertSame( $task['id'], $ability->execute( $input )['id'] );
		$this->assertCount( $count + 1, demo_tasks_get( 'elm' ) );

		// People see the task that changes, and not only its ID.
		$change  = $this->register_ability( 'core/task-update' )->execute(
			array(
				'id'     => $task['id'],
				'status' => 'done',
				'person' => null,
			)
		);
		$message = $change->get_error_data()['question']['message'];
		$this->assertStringContainsString( 'Change the task “From an agent” at Elm Boards?', $message );
		$this->assertMatchesRegularExpression( '/Person: –\s+Status: done/u', $message );

		$reading = $this->register_ability( 'core/task-query' );
		$this->assertNotWPError( $reading->execute( array() ) );
		$this->assertFalse( $ability->get_meta()['annotations']['readonly'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertNotSame( 'person_needed', $ability->execute( $input )->get_error_code() );
	}

	/** An agent of the site, or an app, runs them after its own question. */
	public function test_there_is_one_question_and_none_for_reading() {
		if ( ! method_exists( 'WP_Ability', 'is_decided' ) ) {
			$this->markTestSkipped( 'Nothing asks for an ability yet.' );
		}
		$this->connect( 'elm-boards' );
		$create = $this->register_ability( 'core/task-create' );
		$input  = array(
			'list'  => 'b-web',
			'title' => 'From an agent',
			'text'  => 'The whole text.' . str_repeat( ' And more.', 95 ) . ' The end.',
		);
		$count  = count( demo_tasks_get( 'elm' ) );
		$this->assertTrue( $create->needs_person( $input ) );
		foreach ( array( 'From an agent', 'Website', 'Elm Boards', 'The whole text.', 'The end.', 'Website of the harbour' ) as $part ) {
			$this->assertStringContainsString( $part, $create->describe( $input ) );
		}
		$this->assertStringNotContainsString( '…', $create->describe( $input ) );
		$this->assertSame( 'From an agent', $create->execute_decided( $input )['title'] );
		$this->assertCount( $count + 1, demo_tasks_get( 'elm' ) );
		// Whoever does not ask gets the question.
		$this->assertSame( 'person_needed', $create->execute( array( 'title' => 'Another one' ) + $input )->get_error_code() );

		$find = $this->register_ability( 'core/task-query' );
		$this->assertTrue( $find->get_meta()['annotations']['open_world'] );
		$this->assertFalse( $find->needs_person( array( 'search' => 'prices' ) ) );
		$this->assertNotWPError( $find->execute( array( 'search' => 'prices' ) ) );
	}

	public function test_an_agent_can_not_send_long_texts() {
		$this->connect( 'elm-boards' );
		$long = str_repeat( 'a', 201 );
		$this->assertSame( 'ability_invalid_input', $this->register_ability( 'core/task-query' )->execute( array( 'search' => $long ) )->get_error_code() );
		$comment = array(
			'id'   => 'e1',
			'text' => str_repeat( 'a', 1001 ),
		);
		$this->assertSame( 'ability_invalid_input', $this->register_ability( 'core/task-comment' )->execute( $comment )->get_error_code() );
	}

	public function test_an_agent_can_only_use_a_cursor_that_it_got() {
		$this->connect( 'elm-boards' );
		$find   = $this->register_ability( 'core/task-query' );
		$answer = $find->execute( array( 'limit' => 1 ) );
		$next   = $answer['next'];
		$this->assertNotEmpty( $next );
		$second = $find->execute(
			array(
				'limit'  => 1,
				'cursor' => $next,
			)
		);
		$this->assertNotSame( $answer['items'][0]['id'], $second['items'][0]['id'] );
		foreach ( array( "x$next", $next . 'x', 'secret text', '.' ) as $wrong ) {
			$this->assertSame( 'connector_invalid', $find->execute( array( 'cursor' => $wrong ) )->get_error_code() );
		}
		// Nobody else can use it.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 'connector_invalid', $find->execute( array( 'cursor' => $next ) )->get_error_code() );
		$this->assertSame( 'connector_invalid', $find->execute( array( 'ids' => array_fill( 0, 20, str_repeat( 'a', 200 ) ) ) )->get_error_code() );
	}

	public function test_an_agent_hears_why_reading_does_not_work() {
		$this->connect( 'elm-boards' );
		$this->assertSame( 'connector_not_found', $this->register_ability( 'core/task-get' )->execute( array( 'id' => 'nothing' ) )->get_error_code() );
		update_option( 'demo_services_mode', 'busy' );
		$error = $this->register_ability( 'core/task-query' )->execute( array() );
		update_option( 'demo_services_mode', 'normal' );
		$this->assertSame( 'connector_try_later', $error->get_error_code() );
	}

	public function test_after_many_readings_a_person_decides() {
		$this->connect( 'elm-boards' );
		$find = $this->register_ability( 'core/task-query' );
		for ( $i = 0; $i < 30; $i++ ) {
			$this->assertNotWPError( $find->execute( array( 'search' => 'prices' ) ) );
		}
		$error = $find->execute( array( 'search' => 'prices' ) );
		$this->assertSame( 'person_needed', $error->get_error_code() );
		$this->assertStringContainsString( 'Elm Boards', $error->get_error_data()['question']['message'] );
		$key  = $error->get_error_data()['question']['key'];
		$give = static fn( $answer, $args ) => $args['key'] === $key ? array( 'action' => 'accept' ) : $answer;
		add_filter( 'wp_ask_person_answer', $give, 10, 2 );
		// The same yes does not count for the next time.
		for ( $i = 0; $i < 30; $i++ ) {
			$this->assertNotWPError( $find->execute( array( 'search' => 'prices' ) ) );
		}
		$this->assertSame( 'person_needed', $find->execute( array( 'search' => 'prices' ) )->get_error_code() );
	}

	private function register_ability( $name ) {
		global $wp_current_filter;
		wp_get_abilities();
		if ( ! wp_has_ability( $name ) ) {
			$wp_current_filter[] = 'wp_abilities_api_categories_init';
			_wp_register_connector_ability_category();
			array_pop( $wp_current_filter );
			$wp_current_filter[] = 'wp_abilities_api_init';
			_wp_register_connector_abilities();
			array_pop( $wp_current_filter );
		}
		return wp_get_ability( $name );
	}

	public function test_a_login_only_asks_for_the_right_to_write_when_something_needs_it() {
		WP_Connector_Login::save_app( 'fern-issues', 'app', '' );
		$get_scope = static function () {
			parse_str( wp_parse_url( WP_Connector_Login::start( 'fern-issues', 0 ), PHP_URL_QUERY ), $query );
			return $query['scope'];
		};
		$this->assertSame( 'issues.read issues.write', $get_scope() );

		wp_unregister_connector_use( 'core/agents-tasks' );
		wp_register_connector_use(
			'test/list',
			array(
				'label' => 'A list of tasks',
				'needs' => array( 'core/task-query' ),
			)
		);
		$this->assertSame( 'issues.read', $get_scope() );
		wp_unregister_connector_use( 'test/list' );
		_wp_register_default_connector_uses();
	}
}
