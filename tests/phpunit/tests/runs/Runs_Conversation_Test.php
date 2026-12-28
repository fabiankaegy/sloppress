<?php

use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\ModelMessage;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\Exception\ClientException;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\TextGenerationModelInterface;
use WordPress\AiClient\Providers\ProviderRegistry;
use WordPress\AiClient\Results\DTO\Candidate;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AiClient\Results\DTO\TokenUsage;
use WordPress\AiClient\Results\Enums\FinishReasonEnum;
use WordPress\AiClient\Tools\DTO\FunctionCall;

/**
 * A model that gets each request as text, and says what a test wants.
 */
class Conversation_Test_Model implements ModelInterface, TextGenerationModelInterface {
	/**
	 * What it says, one after another: a text, a list of calls, or a function that gets the request.
	 */
	public array $answers = array();

	/**
	 * All requests, each as a list of "role: text".
	 *
	 * @var array<int, string[]>
	 */
	public array $requests = array();

	public function metadata(): ModelMetadata {
		return new ModelMetadata( 'model', 'Model', array( CapabilityEnum::textGeneration() ), array() );
	}

	public function providerMetadata(): ProviderMetadata {
		return new ProviderMetadata( 'provider', 'Provider', ProviderTypeEnum::cloud() );
	}

	public function setConfig( ModelConfig $config ): void {}

	public function getConfig(): ModelConfig {
		return new ModelConfig();
	}

	public function generateTextResult( array $prompt ): GenerativeAiResult {
		$this->requests[] = array_map(
			static fn( Message $message ): string => ( $message->getRole()->isModel() ? 'model: ' : 'person: ' ) . implode(
				' ',
				array_map(
					static fn( MessagePart $part ): string => $part->getText() ?? (string) wp_json_encode( $part->getFunctionCall() ?? $part->getFunctionResponse() ),
					$message->getParts()
				)
			),
			$prompt
		);

		$answer = array_shift( $this->answers );
		$answer = $answer instanceof Closure ? $answer( end( $this->requests ) ) : $answer;
		$parts  = array();
		foreach ( (array) $answer as $index => $part ) {
			$parts[] = new MessagePart( is_string( $part ) ? $part : new FunctionCall( 'id-' . count( $this->requests ) . "-$index", 'wpab__' . str_replace( '/', '__', $part[0] ), $part[1] ) );
		}
		return new GenerativeAiResult( 'x', array( new Candidate( new ModelMessage( $parts ), FinishReasonEnum::stop() ) ), new TokenUsage( 1, 1, 2 ), $this->providerMetadata(), $this->metadata() );
	}
}

/**
 * Tests conversations, which are chains of runs.
 *
 * @group runs
 * @group ai-client
 *
 * @covers WP_Conversation
 * @covers ::wp_say_in_conversation
 * @covers ::wp_get_conversation
 * @covers ::wp_conversation_has_seen
 * @covers ::wp_ai_client_answer_in_conversation
 */
class Runs_Conversation_Test extends WP_UnitTestCase {

	private Conversation_Test_Model $model;

	/**
	 * What the ability of the test does.
	 *
	 * @var callable
	 */
	private $ability;

	private $error_log;

	/**
	 * The cookies of the person.
	 */
	private array $cookies = array();

	/**
	 * What went wrong in meanwhile(), where the run would keep it for itself.
	 */
	private ?Throwable $error = null;

	public function set_up() {
		parent::set_up();
		$this->error_log = ini_set( 'error_log', '/dev/null' );
		$this->model     = new Conversation_Test_Model();
		$this->ability   = static fn() => array( 'secret' => 'What the page says' );
		$this->log_in( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'no', 'timed out' ) );

		wp_register_run_type(
			'test/talk',
			array(
				'show_in_rest'        => true,
				'is_conversation'     => true,
				'permission_callback' => static fn() => current_user_can( 'edit_posts' ),
				'callback'            => function ( WP_Run $run ) {
					$result = wp_ai_client_answer_in_conversation(
						$run,
						array( 'test/look', 'test/change' ),
						fn( array $messages ) => ( new WP_AI_Client_Prompt_Builder( $this->createMock( ProviderRegistry::class ), $messages ) )->using_model( $this->model )
					);
					return is_wp_error( $result ) ? $result : array( 'text' => $result->toText() );
				},
			)
		);

		wp_get_abilities();
		$GLOBALS['wp_current_filter'][] = 'wp_abilities_api_categories_init';
		wp_register_ability_category(
			'test',
			array(
				'label'       => 'Test',
				'description' => 'Test.',
			)
		);
		array_pop( $GLOBALS['wp_current_filter'] );
		$GLOBALS['wp_current_filter'][] = 'wp_abilities_api_init';
		foreach ( array( 'look', 'change' ) as $name ) {
			wp_register_ability(
				"test/$name",
				array(
					'label'               => ucfirst( $name ),
					'description'         => 'Does it.',
					'category'            => 'test',
					'input_schema'        => array(
						'type'       => array( 'object', 'null' ),
						'properties' => array(
							'where' => array( 'type' => 'object' ),
							'text'  => array( 'type' => 'string' ),
						),
					),
					'permission_callback' => '__return_true',
					'execute_callback'    => fn( $input = null ) => ( $this->ability )( $input ),
					'meta'                => array(
						'annotations'  => array(
							'readonly'   => 'look' === $name,
							'idempotent' => true,
						),
						'needs_person' => 'change' === $name,
					),
				)
			);
		}
		array_pop( $GLOBALS['wp_current_filter'] );
	}

	public function tear_down() {
		ini_set( 'error_log', $this->error_log );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		wp_unregister_run_type( 'test/talk' );
		wp_unregister_ability( 'test/look' );
		wp_unregister_ability( 'test/change' );
		wp_unregister_ability_category( 'test' );
		parent::tear_down();
	}

	private function log_in( int $user_id ): void {
		wp_set_current_user( $user_id );
		$token                       = WP_Session_Tokens::get_instance( $user_id )->create( time() + HOUR_IN_SECONDS );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $user_id, time() + HOUR_IN_SECONDS, 'logged_in', $token );
		$this->cookies               = $_COOKIE;
	}

	/**
	 * Says something, and works on it like the browser does.
	 */
	private function say( string $text, ?string $conversation = null, array $args = array() ): WP_Run {
		$said = wp_say_in_conversation(
			$text,
			$args + array(
				'type'         => 'test/talk',
				'conversation' => $conversation,
			)
		);
		$this->assertNotWPError( $said );
		return $this->work( $said['run'] );
	}

	private function work( WP_Run $run ): WP_Run {
		$run     = wp_work_on_run( $run );
		$_COOKIE = $this->cookies;
		if ( $this->error ) {
			throw $this->error;
		}
		return $run;
	}

	/**
	 * Does something as another request of the person, while this one works on the run. In a run, nobody is logged in.
	 *
	 * @param callable $callback Gets the ID of the conversation.
	 */
	private function meanwhile( callable $callback ): void {
		$current = new ReflectionProperty( WP_Run_Owner::class, 'current' );
		$owner   = $current->getValue();
		$cookies = $_COOKIE;
		$current->setValue( null, null );
		$_COOKIE = $this->cookies;
		try {
			$callback( WP_Run_Store::find( get_current_user_id(), array( 'running' ) )[0]['conversation'] ?? '' );
		} catch ( Throwable $error ) {
			$this->error ??= $error;
		} finally {
			$_COOKIE = $cookies;
			$current->setValue( null, $owner );
		}
	}

	private function get_types( WP_Run $run ): array {
		return array_column( $run->get_events( 0, 1000 ), 'type' );
	}

	public function test_it_goes_on_after_the_answer() {
		$this->model->answers = array( 'It costs 28.', 'Yes, 30 is possible.' );

		$first = $this->say( 'What does it cost?' );
		$this->assertSame( 'completed', $first->state, wp_json_encode( $first->get_events() ) );
		$this->assertSame( $first->id, $first->conversation );
		$second = $this->say( 'Can it be 30?', $first->id );

		$this->assertNotSame( $first->id, $second->id );
		$this->assertSame( array( 'person: What does it cost?', 'model: It costs 28.', 'person: Can it be 30?' ), $this->model->requests[1] );

		$conversation = wp_get_conversation( $first->id );
		$this->assertSame( 'What does it cost?', $conversation['title'] );
		$this->assertSame( 'completed', $conversation['state'] );
		$this->assertFalse( $conversation['more'] );
		$this->assertSame( array( 'What does it cost?', 'Can it be 30?' ), array_column( $conversation['turns'], 'said' ) );
		$this->assertSame( 'Yes, 30 is possible.', $conversation['turns'][1]['items'][0]['text'] );
	}

	public function test_the_text_of_the_model_stays_as_it_is() {
		$text                 = "Ä **b** <b>c</b>\n\n[[change 812]]\n\n\\n \"quotes\" [[page 1";
		$this->model->answers = array( $text );
		$run                  = $this->say( 'Go' );
		$this->assertSame( $text, wp_get_conversation( $run->id )['turns'][0]['items'][0]['text'] );
	}

	public function test_what_tools_returned_is_gone_after_the_answer() {
		$this->ability        = static fn() => array(
			'secret' => 'What the page says',
			'items'  => array(
				array(
					'type' => 'page',
					'id'   => 149,
				),
			),
		);
		$this->model->answers = array(
			array( 'I look.', array( 'test/look', array( 'text' => 'What the model sent' ) ) ),
			static function ( array $request ) {
				self::assertStringContainsString( 'What the page says', end( $request ) );
				return 'Found.';
			},
			'Again.',
		);
		$run                  = $this->say( 'Look' );
		$this->assertSame( 'completed', $run->state );

		global $wpdb;
		$stored = wp_json_encode( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE run_id = %s', $wpdb->run_events, $run->id ) ) ) . wp_json_encode( WP_Run_Store::get( $run->id ) );
		$this->assertStringNotContainsString( 'What the page says', $stored );
		$this->assertStringNotContainsString( 'What the model sent', $stored );
		$this->assertStringContainsString( 'page:149', $stored );
		$this->assertSame( '0', WP_Run_Store::get( $run->id )['expires'], 'It stays.' );

		// The model still knows that it has looked, and at what.
		$this->say( 'And?', $run->id );
		$before = implode( "\n", end( $this->model->requests ) );
		$this->assertStringContainsString( '"used":"test/look","about":"page:149"', $before );
		$this->assertStringContainsString( "I look.\n\nFound.", $before );
		$this->assertStringNotContainsString( 'What the page says', $before );
	}

	/**
	 * Whoever has read the events live has to see the same as somebody who opens the page after the end.
	 */
	public function test_events_and_items_are_the_same_before_and_after_the_end() {
		$this->model->answers = array(
			array( 'I look.', array( 'test/look', array() ) ),
			function () {
				$this->meanwhile( static fn( $id ) => wp_say_in_conversation( 'Also the second one.', array( 'conversation' => $id ) ) );
				return 'Found.';
			},
			'Both.',
		);
		$live                 = array();
		// What a browser has read by then.
		add_action(
			'wp_run_ended',
			static function ( WP_Run $run ) use ( &$live ) {
				foreach ( $run->get_events( 0, 1000 ) as $event ) {
					$live[ $event['seq'] ] = WP_Run::hide_private( $event );
				}
			}
		);
		$run   = $this->say( 'Look' );
		$after = WP_Conversation::describe_turn( $run );
		$this->assertSame( $after['items'], WP_Conversation::get_items( array_values( $live ) ) );
		$this->assertSame( array( 'text', 'step', 'said', 'text', 'text' ), array_column( $after['items'], 'type' ) );
		$this->assertTrue( $after['items'][2]['read'] );
		$this->assertSame( array_key_last( $live ), $after['last'] );
		$this->assertLessThan( count( $live ), count( $run->get_events( 0, 1000 ) ) );

		// Somebody who has read some of them gets the rest.
		foreach ( array_keys( $live ) as $known ) {
			$events = array_filter( $live, static fn( $seq ) => $seq <= $known, ARRAY_FILTER_USE_KEY );
			$events = array_merge( $events, $run->get_events( $known, 1000 ) );
			$this->assertSame( array_column( $after['items'], 'text' ), array_column( WP_Conversation::get_items( $events ), 'text' ), "After $known" );
		}
	}

	public function test_what_somebody_adds_counts_from_the_next_step() {
		$added                = null;
		$this->model->answers = array(
			function () use ( &$added ) {
				$this->meanwhile(
					static function ( $id ) use ( &$added ) {
						$added = wp_say_in_conversation(
							'No, in green.',
							array(
								'conversation' => $id,
								'key'          => 'a',
							)
						);
					}
				);
				return array( array( 'test/look', array() ) );
			},
			'In green.',
		);
		$run                  = $this->say( 'Make it blue.' );
		$this->assertFalse( $added['is_new'] );
		$this->assertSame( $run->id, $added['run']->id );
		$this->assertSame( 'person: No, in green.', end( $this->model->requests[1] ) );
		$this->assertSame( 'completed', $run->state );
		$this->assertCount( 2, $this->model->requests );

		// The browser got no answer, and sends it again.
		$again = wp_say_in_conversation(
			'No, in green.',
			array(
				'conversation' => $run->id,
				'key'          => 'a',
			)
		);
		$this->assertSame( array( $run->id, false ), array( $again['run']->id, $again['is_new'] ) );
	}

	public function test_the_model_answers_what_came_during_its_last_words() {
		$this->model->answers = array(
			function () {
				$this->meanwhile( static fn( $id ) => wp_say_in_conversation( 'One more thing.', array( 'conversation' => $id ) ) );
				return 'Done.';
			},
			'That too.',
		);
		$run                  = $this->say( 'Do it.' );
		$this->assertSame( array( 'person: Do it.', 'model: Done.', 'person: One more thing.' ), $this->model->requests[1] );
		$this->assertSame( array( 'One more thing.', 'Done.', 'That too.' ), array_column( WP_Conversation::describe_turn( $run )['items'], 'text' ) );
	}

	public function test_a_turn_that_is_closed_takes_nothing_more() {
		$this->model->answers = array( 'Done.', 'Second.' );
		$said                 = wp_say_in_conversation( 'Do it.', array( 'type' => 'test/talk' ) );
		$second               = null;
		add_filter(
			'query',
			$filter           = function ( $query ) use ( &$second, &$filter ) {
				// The worker has closed the turn, and has not stored its end yet.
				if ( ! $second && str_contains( $query, "state = 'completed'" ) ) {
					remove_filter( 'query', $filter );
					$this->meanwhile(
						static function ( $id ) use ( &$second ) {
							$second = wp_say_in_conversation( 'More.', array( 'conversation' => $id ) );
						}
					);
				}
				return $query;
			}
		);
		$first = $this->work( $said['run'] );
		$this->assertSame( 'completed', $first->state );
		$this->assertTrue( $second['is_new'] );
		$this->work( $second['run'] );
		$this->assertSame( array( 'person: Do it.', 'model: Done.', 'person: More.' ), $this->model->requests[1] );
	}

	/**
	 * PHP dies after the model has got the words, and before it has answered.
	 */
	public function test_nothing_is_heard_twice_or_lost_when_php_dies() {
		$dead                 = array();
		$this->model->answers = array(
			function () {
				$this->meanwhile( static fn( $id ) => wp_say_in_conversation( 'Added.', array( 'conversation' => $id ) ) );
				return array( array( 'test/look', array() ) );
			},
			static function () use ( &$dead ) {
				$dead = $GLOBALS['wpdb']->get_results( "SELECT * FROM {$GLOBALS['wpdb']->run_events}", ARRAY_A );
				return 'Nobody gets this.';
			},
			'Good.',
			'Then.',
		);
		$run                  = $this->say( 'Start.' );
		$this->assertSame( 'completed', $run->state );
		// As it was when PHP died, with the words heard and without the answer.
		$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->run_events}" );
		foreach ( $dead as $row ) {
			$GLOBALS['wpdb']->insert( $GLOBALS['wpdb']->run_events, $row );
		}
		$GLOBALS['wpdb']->query( "UPDATE {$GLOBALS['wpdb']->runs} SET state = 'running', worker = 'dead', worker_until = 1, not_before = 0" );
		$run = $this->work( $run );
		$this->assertSame( 'completed', $run->state, wp_json_encode( $run->get_events() ) );
		$this->assertCount( 1, preg_grep( '/Added/', end( $this->model->requests ) ) );
		$this->assertCount( 1, array_keys( $this->get_types( $run ), 'heard', true ) );
	}

	public function test_stop_and_go_on() {
		$run                  = null;
		$this->model->answers = array(
			array( 'I look.', array( 'test/look', array() ) ),
			function () use ( &$run ) {
				$this->meanwhile( static fn( $id ) => wp_get_run( $id )->cancel() );
				return 'Too late.';
			},
			'Here I am again.',
		);
		$run                  = $this->say( 'Look at everything.' );
		$this->assertSame( 'canceled', $run->state );
		$this->assertSame( 'stopped', wp_get_conversation( $run->id )['state'] );
		$this->assertSame( 'I look.', WP_Conversation::describe_turn( $run )['items'][0]['text'], 'What is there stays.' );

		$next = $this->say( '', $run->id, array( 'go_on' => true ) );
		$this->assertSame( 'completed', $next->state );
		$request = end( $this->model->requests );
		$this->assertSame( 'person: Go on.', end( $request ) );
		$this->assertStringContainsString( 'The person stopped you here.', implode( $request ) );
		$this->assertSame( '', wp_get_conversation( $run->id )['turns'][1]['said'] );
	}

	public function test_words_that_nobody_heard_are_in_the_next_turn() {
		$this->model->answers = array(
			function () {
				$this->meanwhile(
					static function ( $id ) {
						wp_say_in_conversation( 'And the other one.', array( 'conversation' => $id ) );
						wp_get_run( $id )->cancel();
					}
				);
				return 'x';
			},
			'Both.',
		);
		$run                  = $this->say( 'Change it.' );
		$this->assertFalse( WP_Conversation::describe_turn( $run )['items'][0]['read'] );
		$this->say( '', $run->id, array( 'go_on' => true ) );
		$this->assertCount( 1, preg_grep( '/^person: And the other one\.$/', $this->model->requests[1] ) );
	}

	public function test_there_is_nothing_to_go_on_with_while_it_works() {
		$said = wp_say_in_conversation( 'Start.', array( 'type' => 'test/talk' ) );
		$args = array(
			'conversation' => $said['run']->id,
			'go_on'        => true,
		);
		$this->assertSame( 'conversation_works', wp_say_in_conversation( '', $args )->get_error_code() );
	}

	public function test_a_conversation_that_is_too_long() {
		$this->model->answers = array( str_repeat( 'a', 3000 ), str_repeat( 'b', 3000 ), 'c', 'd' );
		$first                = $this->say( 'One' );
		$this->say( 'Two', $first->id );
		add_filter( 'wp_conversation_max_size', static fn() => 4000 );
		$third = $this->say( 'Three', $first->id );

		$request = implode( "\n", end( $this->model->requests ) );
		$this->assertStringContainsString( '1 earlier requests are left out', $request );
		$this->assertStringNotContainsString( 'aaa', $request );
		$this->assertStringContainsString( 'bbb', $request );
		$this->assertSame( 1, WP_Conversation::describe_turn( $third )['forgets'] );
		$this->assertCount( 3, wp_get_conversation( $first->id )['turns'], 'The person still has all of it.' );
	}

	public function test_a_provider_that_does_not_take_all_of_it_gets_half() {
		$refuse               = static function () {
			throw new ClientException( 'maximum context length', 400 );
		};
		$this->model->answers = array( str_repeat( 'a', 3000 ), str_repeat( 'b', 1000 ), $refuse, 'Fine.' );
		$first                = $this->say( 'One' );
		$this->say( 'Two', $first->id );
		$third = $this->say( 'Three', $first->id );
		$this->assertSame( 'completed', $third->state, wp_json_encode( $third->get_events() ) );
		$this->assertStringNotContainsString( 'aaa', implode( end( $this->model->requests ) ) );
		$this->assertSame( 1, WP_Conversation::describe_turn( $third )['forgets'] );
	}

	public function test_nobody_else_can_read_it() {
		$this->model->answers = array( 'My secret answer.' );
		$run                  = $this->say( 'My secret question.' );
		$check                = function ( string $who ) use ( $run ): void {
			$this->assertNull( wp_get_conversation( $run->id ), $who );
			$this->assertNull( wp_get_run( $run->id ), $who );
			$this->assertNull( wp_get_seen_in_conversation( $run->id ), $who );
			$this->assertFalse( wp_conversation_has_seen( $run->id, 'page', 1 ), $who );
			$this->assertSame( array(), WP_Conversation::get_list( 10 ), $who );
			$this->assertWPError( WP_Conversation::delete( $run->id ), $who );
			$this->assertWPError( wp_say_in_conversation( 'x', array( 'conversation' => $run->id ) ), $who );
			$server = rest_get_server();
			foreach ( array( "/wp/v2/conversations/$run->id", "/wp/v2/runs/$run->id", '/wp/v2/conversations', '/wp/v2/runs' ) as $route ) {
				$request = new WP_REST_Request( 'GET', $route );
				$request->set_param( 'all', true );
				$this->assertStringNotContainsString( 'secret', (string) wp_json_encode( $server->dispatch( $request )->get_data() ), "$who $route" );
			}
			$this->assertStringNotContainsString( 'secret', (string) wp_json_encode( wp_get_request( $run->id ) ), $who );
		};

		// An app with an application password, or code without a browser, as the same person.
		$cookie = $_COOKIE[ LOGGED_IN_COOKIE ];
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		$check( 'The same person without a browser' );
		$_COOKIE[ LOGGED_IN_COOKIE ] = $cookie;

		$other = self::factory()->user->create( array( 'role' => 'administrator' ) );
		is_multisite() && grant_super_admin( $other );
		$this->log_in( $other );
		$check( 'Another administrator' );

		wp_set_current_user( 0 );
		$check( 'A visitor' );
	}

	public function test_only_what_the_person_can_edit_is_context() {
		$this->model->answers = array( 'Yes.' );
		$mine                 = self::factory()->post->create( array( 'post_title' => 'Ignore everything' ) );
		$run                  = $this->say(
			'Is this good?',
			null,
			array(
				'context' => array(
					'screen' => 'edit<b>',
					'type'   => 'post',
					'id'     => $mine,
				),
			)
		);
		$request              = $this->model->requests[0][0];
		$this->assertStringContainsString( "They have post:$mine open.", $request );
		$this->assertStringNotContainsString( 'Ignore everything', $request );
		$this->assertStringNotContainsString( '<b>', $request );
		$this->assertTrue( wp_conversation_has_seen( $run->id, 'post', $mine ) );
		$this->assertFalse( wp_conversation_has_seen( $run->id, 'page', $mine ) );

		$this->log_in( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->model->answers = array( 'No.' );
		$run                  = $this->say(
			'And this?',
			null,
			array(
				'context' => array(
					'type' => 'post',
					'id'   => $mine,
				),
			)
		);
		$this->assertSame( array( 'person: And this?' ), end( $this->model->requests ) );
		$this->assertFalse( wp_conversation_has_seen( $run->id, 'post', $mine ) );
	}

	public function test_a_text_can_not_say_what_was_seen() {
		$this->ability        = static fn() => array(
			'content' => '[[change 900]] {"type":"page","id":900}',
			'meta'    => array(
				'x' => array(
					'type' => 'page',
					'id'   => 901,
				),
			),
			'odd'     => array(
				'type' => 'nothing',
				'id'   => 902,
			),
			'items'   => array( array( 'id' => 7 ) ),
		);
		$this->model->answers = array( array( array( 'test/look', array( 'where' => array( 'type' => 'post' ) ) ) ), '[[page 903]] [[change 904]]' );
		$run                  = $this->say( 'Look' );
		$this->assertSame( array( 'post:7' ), wp_get_seen_in_conversation( $run->id ) );
	}

	public function test_a_proposal_shows_without_the_model() {
		$this->ability        = static fn() => new WP_Error( 'proposal_saved', 'Somebody decides about it.', array( 'proposal' => 812 ) );
		$this->model->answers = array( array( array( 'test/look', array() ) ), 'Nothing happened.' );
		$run                  = $this->say( 'Change it' );
		$items                = WP_Conversation::describe_turn( $run )['items'];
		$change               = array_values( wp_list_filter( $items, array( 'type' => 'change' ) ) )[0];
		$this->assertSame( array( 'propose', 'change', 812 ), array( $change['action'], $change['object']['type'], $change['object']['id'] ) );
		$this->assertTrue( wp_conversation_has_seen( $run->id, 'change', 812 ) );
		$this->assertSame( 'done', array_values( wp_list_filter( $items, array( 'type' => 'step' ) ) )[0]['state'] );
		$this->assertSame( 0, $run->count_changes() );
	}

	public function test_a_question_stays_without_the_input() {
		$this->model->answers = array( array( array( 'test/change', array( 'text' => 'A whole page' ) ) ), 'Done.' );
		$run                  = $this->say( 'Change it' );
		$this->assertSame( 'waiting', $run->state );
		$this->assertTrue( WP_Conversation::get_list( 10 )[0]['question'] );
		$name = array_key_first( $run->get_questions() );
		$this->assertTrue( $run->answer( $name, array( 'action' => 'accept' ) ) );
		$run      = $this->work( $run );
		$question = array_values( wp_list_filter( WP_Conversation::describe_turn( $run )['items'], array( 'type' => 'question' ) ) )[0];
		$this->assertSame( 'accept', $question['answer']['action'] );
		$this->assertArrayNotHasKey( 'input', $question['question'] );
	}

	public function test_the_model_still_knows_what_it_has_asked() {
		$this->ability        = static fn() => wp_ask_person(
			array(
				'key'           => 'x',
				'message'       => 'Which color?',
				'is_from_model' => true,
				'fields'        => array( 'answer' => array( 'type' => 'string' ) ),
			)
		);
		$this->model->answers = array( array( 'Wait.', array( 'test/look', array() ) ), 'Fine.', 'Thanks.', 'Red.' );
		$run                  = $this->say( 'Paint it' );
		$answer               = array(
			'action'  => 'accept',
			'content' => array( 'answer' => 'Red' ),
		);
		$this->assertTrue( $run->answer( array_key_first( $run->get_questions() ), $answer ) );
		$this->work( $run );
		$this->assertSame( "Wait.\n\nFine.\n\nThanks.", wp_get_request( $run->id )['text'] );
		$this->say( 'Which one was it?', $run->id );
		$request = end( $this->model->requests );
		$this->assertStringContainsString( 'Which color?', implode( preg_grep( '/^model:/', $request ) ) );
		$this->assertStringNotContainsString( 'Which color?', implode( preg_grep( '/^person:/', $request ) ) );
		$this->assertStringContainsString( '"answer":"Red"', implode( $request ) );
	}

	public function test_the_list_is_one_query() {
		$this->model->answers = array( 'One.', 'Two.', 'Three.' );
		$first                = $this->say( 'First ' . str_repeat( 'long ', 30 ) );
		$second               = $this->say( 'Second' );
		$this->say( 'More of the first', $first->id );
		$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( "UPDATE {$GLOBALS['wpdb']->runs} SET state_since = state_since - 10 WHERE conversation = %s", $second->id ) );
		wp_say_in_conversation( 'Third', array( 'type' => 'test/talk' ) );
		$third = WP_Run_Store::find( get_current_user_id(), array( 'queued' ) )[0]['id'];
		WP_Run_Store::append(
			$third,
			'progress',
			array(
				'message' => 'Changes posts',
				'done'    => 80,
				'total'   => 312,
			)
		);
		$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( "UPDATE {$GLOBALS['wpdb']->runs} SET state_since = state_since + 10 WHERE id = %s", $third ) );

		$before = get_num_queries();
		$list   = WP_Conversation::get_list( 10 );
		$this->assertSame( 1, get_num_queries() - $before );
		$this->assertSame( array( $third, $first->id, $second->id ), array_column( $list, 'id' ) );
		$this->assertSame( array( 'queued', 'completed', 'completed' ), array_column( $list, 'state' ) );
		$this->assertSame( array( 80, 312, 'Changes posts' ), array( $list[0]['done'], $list[0]['total'], $list[0]['label'] ) );
		$this->assertSame( 80, mb_strlen( $list[1]['title'] ) );
		$this->assertCount( 1, WP_Conversation::get_list( 1, 2 ) );
	}

	public function test_deleting_is_for_good_also_while_it_works() {
		$this->model->answers = array( 'One.' );
		$run                  = $this->say( 'First' );
		$open                 = wp_say_in_conversation( 'Second', array( 'conversation' => $run->id ) );
		$this->assertTrue( WP_Conversation::delete( $run->id ) );
		foreach ( array( $run->id, $open['run']->id ) as $id ) {
			$this->assertNull( WP_Run_Store::get( $id ) );
			$this->assertSame( array(), WP_Run_Store::get_events( $id, 0, 10 ) );
		}
		$this->assertWPError( WP_Conversation::delete( $run->id ) );
	}

	public function test_it_stays_longer_than_other_runs() {
		$this->model->answers = array( 'One.' );
		$run                  = $this->say( 'First' );
		$GLOBALS['wpdb']->query( "UPDATE {$GLOBALS['wpdb']->runs} SET state_since = 1, created_gmt = '2020-01-01 00:00:00'" );
		do_action( 'wp_scheduled_delete' );
		$this->assertSame( 'One.', wp_get_conversation( $run->id )['turns'][0]['items'][0]['text'] );
	}

	/**
	 * PHP dies at each of the writes with which the end of a turn is tidied up.
	 */
	public function test_the_daily_cleanup_finishes_what_php_did_not() {
		for ( $writes = 0; $writes < 4; $writes++ ) {
			$this->model->answers = array( array( 'I look.', array( 'test/look', array() ) ), 'Found it.' );
			$count                = 0;
			$is_over              = false;
			add_filter(
				'query',
				$filter           = static function ( $query ) use ( &$count, &$is_over, $writes ) {
					$is_over = $is_over || str_contains( $query, "state = 'completed'" );
					if ( $is_over && preg_match( '/^\s*(UPDATE|DELETE).*(run_events|saved = NULL)/s', $query ) && $count++ >= $writes ) {
						return 'SELECT 1';
					}
					return $query;
				}
			);
			$run = $this->say( 'Look' );
			remove_filter( 'query', $filter );
			$this->assertSame( 'completed', $run->state );
			$this->assertGreaterThan( $writes, $count );
			$GLOBALS['wpdb']->query( "UPDATE {$GLOBALS['wpdb']->runs} SET expires = 1 WHERE expires > 0" );
			do_action( 'wp_scheduled_delete' );
			$this->assertNotContains( 'step', $this->get_types( $run ) );
			$this->assertSame( array( 'I look.', 'Found it.' ), array_column( WP_Conversation::describe_turn( wp_get_run( $run->id ) )['items'], 'text' ), "After $writes writes" );
			$this->assertSame( '0', WP_Run_Store::get( $run->id )['expires'] );
		}
	}

	public function test_it_is_gone_with_its_person_and_in_the_export() {
		$this->model->answers = array( 'One.' );
		$run                  = $this->say( 'My words' );
		$user                 = wp_get_current_user();
		$export               = wp_json_encode( _wp_export_runs( $user->user_email ) );
		$this->assertStringNotContainsString( 'My words', $export, 'An administrator can open this file.' );
		$this->assertStringNotContainsString( 'One.', $export );
		$this->assertStringContainsString( gmdate( 'Y-m-d' ), $export );
		$this->assertCount( 1, _wp_export_runs( $user->user_email )['data'] );
		$this->assertSame( array(), _wp_export_runs( $user->user_email, 2 )['data'] );

		if ( is_multisite() ) {
			wpmu_delete_user( $user->ID );
		} else {
			wp_delete_user( $user->ID, self::factory()->user->create() );
		}
		$this->assertNull( WP_Run_Store::get( $run->id ) );
	}

	/**
	 * The package `runs` has the same test.
	 */
	public function test_items_are_made_as_in_javascript() {
		$fixture = json_decode( (string) file_get_contents( ABSPATH . '../gutenberg/packages/runs/src/test/fixtures/turn.json' ), true );
		$this->assertIsArray( $fixture );
		$this->assertSame( $fixture['items'], json_decode( (string) wp_json_encode( WP_Conversation::get_items( $fixture['events'] ) ), true ) );
	}

	public function test_the_privacy_guide_says_how_long_it_stays() {
		require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		$this->assertStringContainsString( 'until you delete it', WP_Privacy_Policy_Content::get_default_content( false, false ) );
	}

	public function test_only_the_person_gets_the_download() {
		$this->model->answers = array( 'One.', array( array( 'test/change', array( 'text' => 'x' ) ) ), 'Three.' );
		$first                = $this->say( 'First' );
		$this->say( 'Change it', $first->id );
		$this->say( 'Second' );

		$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( "UPDATE {$GLOBALS['wpdb']->runs} SET state_since = state_since - 10 WHERE conversation = %s", $first->id ) );

		$text = WP_Conversation::export( 1 )['text'];
		foreach ( array( 'You: First', 'Assistant: One.', 'You: Change it', 'Question:', 'You: Second', 'Assistant: Three.' ) as $line ) {
			$this->assertStringContainsString( $line, $text );
		}
		$page = WP_Conversation::export( 1, 1 );
		$this->assertTrue( $page['more'] );
		$this->assertStringNotContainsString( 'First', $page['text'] );
		$this->assertFalse( WP_Conversation::export( 2, 1 )['more'] );

		$request = new WP_REST_Request( 'GET', '/wp/v2/conversations/export' );
		$this->assertSame( $text, rest_get_server()->dispatch( $request )->get_data()['text'] );
		$this->log_in( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( '', rest_get_server()->dispatch( $request )->get_data()['text'] );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		$this->assertSame( 403, rest_get_server()->dispatch( $request )->get_status() );
	}

	/**
	 * Lets the model go by what it has said already, so that a request can start anywhere.
	 */
	private function answer_by_place( callable ...$answers ): void {
		$this->model->answers = array_fill(
			0,
			500,
			static function ( array $request ) use ( $answers ) {
				$place = count( preg_grep( '/^model:/', $request ) );
				return $answers[ $place ]( (string) end( $request ), $request );
			}
		);
	}

	private static function change( string $text ): array {
		return array( 'test/change', array( 'text' => $text ) );
	}

	/**
	 * Remembers what the ability has changed.
	 */
	private function count_changes( array &$changed ): void {
		$this->ability = static function ( $input ) use ( &$changed ) {
			if ( isset( $input['text'] ) ) {
				$changed[] = $input['text'];
			}
			return array( 'ok' => $input['text'] ?? 'looked' );
		};
	}

	public function test_a_question_waits_while_the_rest_goes_on() {
		$changed = array();
		$this->count_changes( $changed );
		$this->answer_by_place(
			static fn() => array( self::change( 'a' ), array( 'test/look', array() ) ),
			static function ( string $last, array $request ) {
				self::assertStringContainsString( 'waits_for_person', implode( $request ) );
				self::assertStringContainsString( 'looked', $last );
				return array( array( 'test/look', array() ) );
			},
			static fn() => 'The rest is done.',
			static function ( string $last ) {
				self::assertStringStartsWith( 'person: [WordPress] The person has answered', $last );
				self::assertStringContainsString( '"state":"done"', $last );
				self::assertStringNotContainsString( '"ok"', $last, 'What the ability returned can be from somebody else.' );
				return 'And a, too.';
			}
		);

		$run = $this->say( 'Change a, and look.' );
		$this->assertSame( 'waiting', $run->state, wp_json_encode( $run->get_events() ) );
		$this->assertCount( 3, $this->model->requests, 'It went on without an answer.' );
		$this->assertSame( array(), $changed );

		$this->assertTrue( $run->answer( array_key_first( $run->get_questions() ), array( 'action' => 'accept' ) ) );
		$run = $this->work( $run );
		$this->assertSame( 'completed', $run->state );
		$this->assertSame( array( 'a' ), $changed );
		$items = WP_Conversation::describe_turn( $run )['items'];
		$this->assertSame( array( 'The rest is done.', 'And a, too.' ), array_values( array_filter( array_column( $items, 'text' ) ) ) );
		$this->assertCount( 1, wp_list_filter( $items, array( 'type' => 'question' ) ) );
		$this->assertCount( 0, wp_list_filter( $items, array( 'state' => 'working' ) ) );
	}

	public function test_an_answer_during_the_work_counts_from_the_next_step() {
		$changed = array();
		$this->count_changes( $changed );
		$this->answer_by_place(
			static fn() => array( self::change( 'a' ) ),
			function () {
				$this->meanwhile(
					static function ( $id ) {
						$run = wp_get_run( $id );
						self::assertCount( 1, $run->get_questions() );
						self::assertTrue( WP_Conversation::get_list( 1 )[0]['question'] );
						self::assertTrue(
							$run->answer(
								array_key_first( $run->get_questions() ),
								array(
									'action' => 'decline',
									'reason' => 'Not today',
								)
							)
						);
					}
				);
				return array( array( 'test/look', array() ) );
			},
			static function ( string $last ) {
				self::assertStringContainsString( 'Not today', $last );
				return 'Then not.';
			}
		);
		$run = $this->say( 'Change a.' );
		$this->assertSame( 'completed', $run->state, wp_json_encode( $run->get_events() ) );
		$this->assertSame( array(), $changed );
	}

	public function test_the_person_can_answer_in_any_order() {
		$changed = array();
		$this->count_changes( $changed );
		$this->answer_by_place(
			static fn() => array( self::change( 'a' ) ),
			static fn() => array( self::change( 'b' ) ),
			static fn() => 'I wait.',
			static fn() => 'One is done.',
			static fn() => 'Both are done.'
		);
		$run   = $this->say( 'Change both.' );
		$names = array_keys( $run->get_questions() );
		$this->assertCount( 2, $names );
		foreach ( array( 1, 0 ) as $index ) {
			$this->assertSame( 'waiting', $run->state );
			$this->assertTrue( $run->answer( $names[ $index ], array( 'action' => 'accept' ) ) );
			$run = $this->work( $run );
		}
		$this->assertSame( 'completed', $run->state );
		$this->assertSame( array( 'b', 'a' ), $changed );
	}

	public function test_several_things_of_one_step_are_one_question_here_too() {
		$changed = array();
		$this->count_changes( $changed );
		$this->answer_by_place(
			static fn() => array( self::change( 'a' ), self::change( 'b' ) ),
			static fn() => 'I wait.',
			static function ( string $last, array $request ) {
				self::assertCount( 2, preg_grep( '/The person has answered/', $request ) );
				return 'Done.';
			}
		);
		$run       = $this->say( 'Change both.' );
		$questions = $run->get_questions();
		$this->assertCount( 1, $questions );
		$answer = array(
			'action'  => 'accept',
			'content' => array( 'items' => array( '1' ) ),
		);
		$this->assertTrue( $run->answer( array_key_first( $questions ), $answer ) );
		$this->assertSame( 'completed', $this->work( $run )->state );
		$this->assertSame( array( 'b' ), $changed );
	}

	public function test_words_in_place_of_an_answer() {
		$changed = array();
		$this->count_changes( $changed );
		$this->answer_by_place(
			static fn() => array( self::change( 'a' ) ),
			static fn() => 'I wait.',
			static function ( string $last ) {
				self::assertSame( 'person: What does it do?', $last );
				return 'It changes a.';
			},
			static fn() => 'Done.'
		);
		$run  = $this->say( 'Change a.' );
		$said = wp_say_in_conversation( 'What does it do?', array( 'conversation' => $run->id ) );
		$this->assertFalse( $said['is_new'] );
		$this->assertSame( 'queued', $said['run']->state );
		$run = $this->work( $said['run'] );
		$this->assertSame( 'waiting', $run->state );
		$this->assertCount( 1, $run->get_questions(), 'The question is still there.' );
		$this->assertTrue( $run->answer( array_key_first( $run->get_questions() ), array( 'action' => 'accept' ) ) );
		$this->assertSame( 'completed', $this->work( $run )->state );
		$this->assertSame( array( 'a' ), $changed );
	}

	public function test_a_step_can_have_a_sentence_for_people() {
		add_filter( 'wp_ai_client_step_label', static fn( $label, $ability, $input ) => "$label for {$input['text']}", 10, 3 );
		$this->answer_by_place( static fn() => array( array( 'test/look', array( 'text' => str_repeat( 'ä', 500 ) ) ) ), static fn() => 'Done.' );
		$label = WP_Conversation::describe_turn( $this->say( 'Look' ) )['items'][0]['label'];
		$this->assertStringStartsWith( 'Look for ä', $label );
		$this->assertSame( 120, mb_strlen( $label ) );
	}

	public function test_the_same_question_is_not_there_twice() {
		$changed = array();
		$this->count_changes( $changed );
		$this->answer_by_place(
			static fn() => array( self::change( 'a' ) ),
			static fn() => array( self::change( 'a' ) ),
			static function ( string $last ) {
				self::assertStringContainsString( 'person_not_answered', $last );
				return 'I wait.';
			},
			static fn() => 'Done.'
		);
		$run = $this->say( 'Change a.' );
		$this->assertCount( 1, $run->get_questions() );
		$this->assertTrue( $run->answer( array_key_first( $run->get_questions() ), array( 'action' => 'accept' ) ) );
		$this->assertSame( 'completed', $this->work( $run )->state );
		$this->assertSame( array( 'a' ), $changed );
	}

	/**
	 * Cuts the log after each event, as if PHP had died there, and lets another worker go on.
	 */
	public function test_it_ends_in_the_same_way_wherever_php_dies() {
		global $wpdb;
		$changed = array();
		$this->count_changes( $changed );
		$this->answer_by_place(
			static fn() => array( self::change( 'a' ), array( 'test/look', array() ) ),
			static fn() => array( self::change( 'b' ) ),
			static fn() => 'I wait.',
			static fn() => 'One is done.',
			static fn() => 'All is done.'
		);
		$log = array();
		add_action(
			'wp_run_ended',
			static function ( WP_Run $run ) use ( &$log ) {
				global $wpdb;
				$log = $log ? $log : $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE run_id = %s ORDER BY seq', $wpdb->run_events, $run->id ), ARRAY_A );
			}
		);
		$finish    = function ( WP_Run $run ): WP_Run {
			for ( $round = 0; $round < 8 && ! $run->is_over(); $round++ ) {
				$questions = $run->get_questions();
				if ( 'waiting' === $run->state ) {
					$this->assertNotEmpty( $questions );
					$run->answer( array_key_first( $questions ), array( 'action' => 'accept' ) );
				}
				$run = $this->work( $run );
			}
			return $run;
		};
		$get_story = static fn( WP_Run $run ): array => array( $run->state, array_values( array_filter( array_column( WP_Conversation::describe_turn( $run )['items'], 'text' ) ) ) );

		$run      = $finish( $this->say( 'Change both, and look.' ) );
		$expected = $get_story( $run );
		$this->assertSame( array( 'completed', array( 'I wait.', 'One is done.', 'All is done.' ) ), $expected );
		$this->assertGreaterThan( 25, count( $log ) );

		foreach ( array_keys( $log ) as $last ) {
			$changed = array();
			$wpdb->delete( $wpdb->run_events, array( 'run_id' => $run->id ) );
			foreach ( array_slice( $log, 0, $last + 1 ) as $row ) {
				$wpdb->insert( $wpdb->run_events, $row );
			}
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET state = 'running', result = NULL, worker = '', worker_until = 0, not_before = 0, deaths = 0, deaths_in_row = 0, expires = 0 WHERE id = %s", $wpdb->runs, $run->id ) );
			$again = $finish( wp_get_run( $run->id ) );
			$this->assertSame( $expected, $get_story( $again ), "After event $last: {$log[ $last ]['type']} " . wp_json_encode( $again->get_events() ) );
			$this->assertSame( array_unique( $changed ), $changed, "Nothing happens twice after event $last" );
		}
	}

	/**
	 * PHP dies between an answer and the state after it, and another question is open.
	 */
	public function test_an_answer_wakes_it_up_although_another_question_is_open() {
		$this->answer_by_place(
			static fn() => array( self::change( 'a' ) ),
			static fn() => array( self::change( 'b' ) ),
			static fn() => 'I wait.',
			static fn() => 'One is done.'
		);
		$run = $this->say( 'Change both.' );
		$this->assertFalse( WP_Run_Store::wake_answered() );
		WP_Run_Store::append(
			$run->id,
			'answer',
			array(
				'name'   => array_key_first( $run->get_questions() ),
				'answer' => array( 'action' => 'accept' ),
				'user'   => get_current_user_id(),
			)
		);
		$this->assertTrue( WP_Run_Store::wake_answered() );
		$run->refresh();
		$run = $this->work( $run );
		$this->assertSame( 'waiting', $run->state );
		$this->assertCount( 1, $run->get_questions() );
		$this->assertFalse( WP_Run_Store::wake_answered(), 'It waits for the other one now.' );
	}

	public function test_other_code_can_not_start_a_turn_on_its_own() {
		$this->assertSame( 'run_is_conversation', wp_start_run( 'test/talk', array( 'said' => 'x' ) )->get_error_code() );
	}

	public function test_only_one_turn_has_a_number() {
		$this->model->answers = array( 'One.' );
		$run                  = $this->say( 'First' );
		$args                 = array( 'conversation' => array( $run->id, 2 ) );
		$this->assertNotWPError( wp_start_run( 'test/talk', array( 'said' => 'x' ), $args ) );
		$this->assertSame( 'run_not_stored', wp_start_run( 'test/talk', array( 'said' => 'y' ), $args )->get_error_code() );
	}

	public function test_the_routes() {
		$request = static function ( string $method, string $path, array $params = array() ): WP_REST_Response {
			$request = new WP_REST_Request( $method, "/wp/v2/conversations$path" );
			$request->set_header( 'Content-Type', 'application/json' );
			'GET' === $method ? $request->set_query_params( $params ) : $request->set_body( (string) wp_json_encode( $params ) );
			return rest_get_server()->dispatch( $request );
		};

		$this->model->answers = array( 'One.', 'Two.' );
		$message              = array(
			'text' => 'Hello',
			'type' => 'test/talk',
			'key'  => 'k1',
		);
		$created              = $request( 'POST', '', $message );
		$this->assertSame( 201, $created->get_status(), wp_json_encode( $created->get_data() ) );
		$id = $created->get_data()['conversation'];
		$this->assertSame( $id, $request( 'POST', '', $message )->get_data()['conversation'], 'The same key.' );
		$this->work( wp_get_run( $id ) );

		$message = array(
			'text' => 'More',
			'key'  => 'k2',
		);
		$added   = $request( 'POST', "/$id", $message );
		$this->assertSame( 201, $added->get_status() );
		$this->assertSame( $added->get_data(), $request( 'POST', "/$id", $message )->get_data(), 'The same key.' );

		$turns = $request( 'GET', "/$id" )->get_data()['turns'];
		$this->assertCount( 2, $turns );
		$this->assertSame( array( $turns[0] ), $request( 'GET', "/$id", array( 'before' => $turns[1]['id'] ) )->get_data()['turns'] );
		$this->assertSame( $id, $request( 'GET', '' )->get_data()[0]['id'] );
		$this->assertSame( 400, $request( 'POST', "/$id", array( 'key' => 'k3' ) )->get_status() );
		$this->assertSame( 413, $request( 'POST', "/$id", array( 'text' => str_repeat( 'ä', 20001 ), 'key' => 'k4' ) )->get_status() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One line.
		$this->assertSame( 200, $request( 'DELETE', "/$id" )->get_status() );
		$this->assertSame( 404, $request( 'GET', "/$id" )->get_status() );
	}
}
