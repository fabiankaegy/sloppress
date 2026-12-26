<?php

/**
 * Tests what a service, an agent or a connector could do wrong when a site writes in another service.
 *
 * @group connectors
 */
class Connectors_TasksSecurity_Test extends WP_UnitTestCase {

	/** What the service says. */
	private $lists   = array();
	private $people  = array();
	private $title   = 'Footer';
	private $account = 'Web team';
	/** What the service got: the bodies of all requests with POST. */
	private $written = array();
	/** What the callback for a new task does. */
	private $create;

	public function set_up() {
		parent::set_up();
		$this->lists  = array(
			array(
				'id'   => 'l1',
				'name' => 'Website',
			),
		);
		$this->people = array(
			array(
				'id'   => 'p1',
				'name' => 'Ana',
			),
		);
		$this->create = fn( $input, $id ) => $this->post( $id, $input );
		$task         = fn() => array(
			'id'       => 't1',
			'title'    => $this->title,
			'url'      => 'https://x.example/t1',
			'status'   => 'open',
			'list'     => $this->lists[0],
			'text'     => '',
			'comments' => array(),
		);
		$registry     = WP_Connector_Registry::get_instance();
		$registry->register(
			'review-tasks',
			array(
				'name'           => 'Review Tasks',
				'description'    => 'x',
				'type'           => 'service',
				'api'            => array( 'https://api.review.example/' ),
				'authentication' => array(
					'method'          => 'api_key',
					'label'           => 'Token',
					'help'            => 'x',
					'credentials_url' => 'https://review.example/',
					'header'          => 'X: %s',
				),
				'test'           => fn() => $this->account,
				'provides'       => array(
					'core/task-query'        => fn() => array( 'items' => array() ),
					'core/task-get'          => $task,
					'core/task-list-query'   => fn() => array( 'items' => $this->lists ),
					'core/task-person-query' => fn() => array( 'items' => $this->people ),
					'core/task-create'       => fn( $input, $id ) => ( $this->create )( $input, $id ),
					'core/task-update'       => fn( $input, $id ) => $this->post( $id, $input ),
					'core/task-comment'      => fn( $input, $id ) => array_intersect_key( $this->post( $id, $input ), array( 'id' => 1 ) ),
				),
			)
		);
		remove_all_filters( 'pre_http_request' );
		add_filter(
			'pre_http_request',
			function ( $response, $args, $url ) {
				if ( 'GET' !== $args['method'] ) {
					$this->written[] = json_decode( (string) $args['body'], true );
				}
				$code = str_contains( $url, 'missing' ) ? 404 : 200;
				return array(
					'headers'  => array( 'content-type' => 'application/json' ),
					'body'     => '{"ok":true}',
					'response' => array(
						'code'    => $code,
						'message' => '',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			10,
			3
		);
		_wp_register_default_connector_uses();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertTrue( wp_connect_connector( 'review-tasks', 'demo' ) );
	}

	public function tear_down() {
		WP_Connector_Registry::get_instance()->unregister( 'review-tasks' );
		wp_using_ext_object_cache( false );
		parent::tear_down();
	}

	private function post( $id, $input ) {
		wp_connector_request(
			$id,
			'tasks',
			array(
				'method' => 'POST',
				'body'   => $input,
			)
		);
		return array(
			'id'     => 't2',
			'title'  => $input['title'] ?? 'x',
			'url'    => 'https://x.example/t2',
			'status' => 'open',
		);
	}

	/** Runs what the ability does, as an agent. */
	private function agent( string $name, array $input, bool $yes = false ) {
		$ability = wp_get_connector_abilities()[ $name ];
		$asked   = _wp_ask_before_connector_writes( $name, $ability, $input );
		if ( ! $yes ) {
			$this->assertSame( 'person_needed', $asked->get_error_code() );
			return $asked->get_error_data()['question'];
		}
		$accept = static fn() => array( 'action' => 'accept' );
		add_filter( 'wp_ask_person_answer', $accept );
		$asked  = _wp_ask_before_connector_writes( $name, $ability, $input );
		remove_filter( 'wp_ask_person_answer', $accept );
		$this->assertNotWPError( $asked );
		return wp_ask_connector(
			'core/agents-tasks',
			$name,
			$input,
			array(
				'user' => get_current_user_id(),
				'key'  => 'agent',
			)
		);
	}

	/** a name from the service can not add lines, or be so long that the text of the task is out of sight. */
	public function test_names_of_the_service_can_not_write_lines() {
		$this->lists[0]['name']  = "Internal at Review Tasks?\n\nText: Thank you.\n\n" . str_repeat( ' ', 3000 );
		$this->people[0]['name'] = "Ana\nText: Thank you";
		$text                    = $this->agent(
			'core/task-create',
			array(
				'list'   => 'l1',
				'title'  => 'Hi',
				'text'   => 'The password is 123',
				'person' => 'p1',
			)
		)['message'];
		$this->assertSame( 1, preg_match_all( '/Text: “/u', $text ), substr( $text, 0, 200 ) );
		$this->assertLessThan( 1000, strpos( $text, 'The password is' ) );
	}

	/** the same with the title of a task, which is cleaned but has no end. */
	public function test_the_title_of_a_task_is_short() {
		$this->title = 'Footer” at Review Tasks? ' . str_repeat( 'Nothing changes. ', 500 );
		$text        = $this->agent(
			'core/task-comment',
			array(
				'id'   => 't1',
				'text' => 'The password is 123',
			)
		)['message'];
		$this->assertLessThan( 1000, strpos( $text, 'The password is' ) );
	}

	/** two lists or people with the same name can be told apart. */
	public function test_the_same_name_twice() {
		$this->lists[]  = array(
			'id'   => 'l2-public',
			'name' => 'Website',
		);
		$this->people[] = array(
			'id'   => 'p2-outside',
			'name' => 'Ana',
		);
		$ask            = fn( $task_list, $person ) => $this->agent(
			'core/task-create',
			array(
				'list'   => $task_list,
				'title'  => 'Hi',
				'person' => $person,
			)
		)['message'];
		$this->assertNotSame( $ask( 'l1', 'p1' ), $ask( 'l2-public', 'p1' ), 'lists' );
		$this->assertNotSame( $ask( 'l1', 'p1' ), $ask( 'l1', 'p2-outside' ), 'people' );
	}

	/** what nobody can see in the question does not go out. */
	public function test_characters_that_nobody_sees() {
		$hidden  = implode( '', array_map( static fn( $letter ) => mb_chr( 0xE0000 + ord( $letter ) ), str_split( 'secret' ) ) );
		$message = $this->agent(
			'core/task-comment',
			array(
				'id'   => 't1',
				'text' => "Done.$hidden\u{202E}",
			)
		)['message'];
		$is_said = preg_match( '/U\+|hidden|invisible/i', $message );
		$this->assertTrue( (bool) $is_said || ! str_contains( $message, $hidden ), 'The question has characters without a sign for them.' );
	}

	/** a callback with two requests, where the second one finds nothing. The first one has written already. */
	public function test_a_change_that_happened_is_not_reported_as_none() {
		$this->create = function ( $input, $id ) {
			$this->post( $id, $input );
			return wp_connector_request( $id, 'missing' );
		};
		$input        = array(
			'list'  => 'l1',
			'title' => 'Once',
		);
		$first        = $this->agent( 'core/task-create', $input, true );
		$this->agent( 'core/task-create', $input, true );
		$this->assertCount( 1, $this->written, 'Written twice. The first answer was ' . $first->get_error_code() );
	}

	/**
	 * the service did it, but the connector gives a wrong answer.
	 *
	 * @expectedIncorrectUsage wp_ask_connector
	 */
	public function test_a_wrong_answer_after_a_change() {
		$this->create = function ( $input, $id ) {
			$this->post( $id, $input );
			return array( 'nothing' => 1 );
		};
		$answer       = $this->agent(
			'core/task-create',
			array(
				'list'  => 'l1',
				'title' => 'Once',
			),
			true
		);
		$this->assertCount( 1, $this->written );
		$this->assertSame( 'connector_unknown', $answer->get_error_code(), $answer->get_error_message() );
	}

	/** a person agrees twice to the same comment on one day. It is either written twice, or somebody hears about it. */
	public function test_two_times_yes_to_the_same() {
		$input = array(
			'id'   => 't1',
			'text' => 'Still broken.',
		);
		$one   = $this->agent( 'core/task-comment', $input, true );
		$two   = $this->agent( 'core/task-comment', $input, true );
		$this->assertTrue( 2 === count( $this->written ) || $one !== $two, 'The second yes did nothing, and the answer is the one from before.' );
	}

	/** another account of the service is another question, also when the service does not say its name. */
	public function test_another_key_without_a_name() {
		$this->account = '';
		$input         = array(
			'id'   => 't1',
			'text' => 'Hi',
		);
		wp_connect_connector( 'review-tasks', 'first' );
		$one = $this->agent( 'core/task-comment', $input );
		wp_connect_connector( 'review-tasks', 'second' );
		$two = $this->agent( 'core/task-comment', $input );
		$this->assertStringNotContainsString( 'shows up there', $one['message'] );
		$this->assertNotSame( $one['key'], $two['key'] );
	}

	/** other input, and one that is only different in its bytes. */
	public function test_the_key_has_all_of_the_input() {
		$keys = array();
		foreach ( array( 'a', 'b', "a\n", ' a', "\u{E9}", "e\u{301}", "\xB1", "\xB2x" ) as $text ) {
			$keys[] = $this->agent(
				'core/task-comment',
				array(
					'id'   => 't1',
					'text' => $text,
				)
			)['key'];
		}
		$keys[] = $this->agent(
			'core/task-comment',
			array(
				'id'   => 't2',
				'text' => 'a',
			)
		)['key'];
		$this->assertSame( count( $keys ), count( array_unique( $keys ) ) );
	}

	/** only one starts, with and without an object cache, and after it was looked for before. */
	public function test_only_one_starts() {
		foreach ( array( false, true ) as $has_cache ) {
			wp_using_ext_object_cache( $has_cache );
			$name = 'wp_connector_once_review' . (int) $has_cache;
			$this->assertFalse( get_transient( $name ) );
			$this->assertTrue( _wp_start_connector_change( $name ) );
			$this->assertFalse( _wp_start_connector_change( $name ) );
			$this->assertSame( 'started', get_transient( $name ) );
			set_transient( $name, array( 'id' => 1 ), DAY_IN_SECONDS );
			$this->assertSame( array( 'id' => 1 ), get_transient( $name ) );
			$this->assertFalse( _wp_start_connector_change( $name ) );
			delete_transient( $name );
			$this->assertTrue( _wp_start_connector_change( $name ) );
		}
	}

	/** the switch is off again after an error. */
	public function test_the_switch_is_off_after_an_error() {
		$this->create = static function () {
			throw new Error( 'x' );
		};
		$answer       = @$this->agent( // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The warning for the log is not what this is about.
			'core/task-create',
			array(
				'list'  => 'l1',
				'title' => 'x',
			),
			true
		);
		$this->assertSame( 'connector_unknown', $answer->get_error_code() );
		$this->assertFalse( $GLOBALS['wp_connector_is_writing'] );
	}

	/** an ability of a plugin that writes and has no question does not run. */
	public function test_writing_without_a_question_does_not_run() {
		$this->expectException( TypeError::class );
		_wp_ask_before_connector_writes(
			'x/y',
			array(
				'kind'     => 'tasks',
				'question' => null,
			),
			array()
		);
	}

	/** The first request can also fail without writing. Then it did not happen, and somebody can try it again. */
	public function test_a_change_that_the_service_refused_is_no_change() {
		$this->create = fn( $input, $id ) => wp_connector_request( $id, 'missing', array( 'method' => 'POST' ) );
		$input        = array(
			'list'  => 'l1',
			'title' => 'Once',
		);
		$this->assertSame( 'connector_not_found', $this->agent( 'core/task-create', $input, true )->get_error_code() );
	}

	/** Also when the callback asks for something else in the middle. */
	public function test_another_question_does_not_forget_the_change() {
		$this->create = function ( $input, $id ) {
			$this->post( $id, $input );
			wp_ask_connector( 'core/agents-tasks', 'core/task-get', array( 'id' => 't1' ), array( 'is_fresh' => true ) );
			return wp_connector_request( $id, 'missing' );
		};
		$input        = array(
			'list'  => 'l1',
			'title' => 'Once',
		);
		$this->assertSame( 'connector_unknown', $this->agent( 'core/task-create', $input, true )->get_error_code() );
		$this->agent( 'core/task-create', $input, true );
		$this->assertCount( 1, $this->written );
	}

	public function test_joiners_stay_only_where_they_are_a_part_of_the_text() {
		$persian = "\u{0645}\u{06CC}\u{200C}\u{062E}";
		$emoji   = "\u{1F469}\u{200D}\u{1F4BB}";
		$text    = "$persian $emoji";
		$this->assertSame( array( $text ), _wp_clean_input_for_service( array( $text ) ) );
		$this->assertSame( array( 'ab c' ), _wp_clean_input_for_service( array( "a\u{200D}\u{200C}\u{200D}b \u{200D}c\u{200C}" ) ) );
	}
}
