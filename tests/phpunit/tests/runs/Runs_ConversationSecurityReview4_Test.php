<?php
// From a security review. The helpers are the ones of Runs_Conversation_Test.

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
class Conversation_Review4_Model implements ModelInterface, TextGenerationModelInterface {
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
class Runs_ConversationSecurityReview4_Test extends WP_UnitTestCase {

	private Conversation_Review4_Model $model;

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
		$this->model     = new Conversation_Review4_Model();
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

	private function register_core(): void {
		$GLOBALS['wp_current_filter'][] = 'wp_abilities_api_categories_init';
		wp_register_core_ability_categories();
		array_pop( $GLOBALS['wp_current_filter'] );
		$GLOBALS['wp_current_filter'][] = 'wp_abilities_api_init';
		wp_register_core_abilities();
		array_pop( $GLOBALS['wp_current_filter'] );
		wp_unregister_run_type( 'test/talk' );
		wp_register_run_type(
			'test/talk',
			array(
				'show_in_rest'        => true,
				'is_conversation'     => true,
				'permission_callback' => '__return_true',
				'callback'            => function ( WP_Run $run ) {
					$result = wp_ai_client_answer_in_conversation( $run, array( 'core/content-update', 'core/content-delete', 'core/content-query' ), fn( array $messages ) => ( new WP_AI_Client_Prompt_Builder( $this->createMock( ProviderRegistry::class ), $messages ) )->using_model( $this->model ) );
					return is_wp_error( $result ) ? $result : array( 'text' => $result->toText() );
				},
			)
		);
	}

	private function unregister_core(): void {
		foreach ( wp_get_abilities() as $ability ) {
			str_starts_with( $ability->get_name(), 'core/' ) && wp_unregister_ability( $ability->get_name() );
		}
		foreach ( wp_get_ability_categories() as $category ) {
			'test' !== $category->get_slug() && wp_unregister_ability_category( $category->get_slug() );
		}
	}

	private function notes(): string {
		return implode( "\n", preg_grep( '/^person: \[WordPress\]/', array_merge( ...$this->model->requests ) ) );
	}

	private function edit_as_colleague( int $id, string $content ): void {
		$GLOBALS['wpdb']->update(
			$GLOBALS['wpdb']->posts,
			array(
				'post_content'      => $content,
				'post_modified_gmt' => '2030-01-01 00:00:00',
			),
			array( 'ID' => $id )
		);
		clean_post_cache( $id );
	}

	private static function update( int $id, string $content ): array {
		return array(
			'core/content-update',
			array(
				'where' => array(
					'type' => 'post',
					'id'   => $id,
				),
				'data'  => array( 'content' => $content ),
			),
		);
	}

	/** GG4: the yes was for a page that is another one now, so there is a new question. While it is open, the next call uses the old yes. */
	public function test_gg4_the_old_yes_and_the_next_call() {
		$this->register_core();
		$id                   = self::factory()->post->create(
			array(
				'post_title'   => 'Prices',
				'post_content' => 'Old',
				'post_status'  => 'publish',
			)
		);
		$this->model->answers = array( array( self::update( $id, 'From the model' ) ), 'It waits.', array( self::update( $id, 'Again from the model' ) ), 'I wait.', 'a', 'b' );
		$run                  = $this->say( 'Go' );
		$this->edit_as_colleague( $id, 'Of a colleague' );
		$run->answer( array_key_first( $run->get_questions() ), array( 'action' => 'accept' ) );
		$run = $this->work( $run );
		$this->assertSame( 'waiting', $run->state, 'The test itself: it asks again' );
		$this->assertSame( 'Of a colleague', get_post( $id )->post_content );
		$run = $this->say( 'And make it shorter', $run->conversation );
		$this->unregister_core();
		$this->assertSame( 'Of a colleague', get_post( $id )->post_content, 'Nobody has agreed to this' );
	}

	/** Holds: the second yes is for what is there now, and after it, the page counts as before. A change in between asks once more. */
	public function test_ok_second_yes() {
		$this->register_core();
		$id                   = self::factory()->post->create(
			array(
				'post_title'   => 'Prices',
				'post_content' => 'Old',
				'post_status'  => 'publish',
			)
		);
		$this->model->answers = array( array( self::update( $id, 'From the model' ) ), 'It waits.', array( self::update( $id, 'Shorter' ) ), 'Done.', 'a', 'b' );
		$run                  = $this->say( 'Go' );
		foreach ( array( 'One', 'Two' ) as $content ) {
			$this->edit_as_colleague( $id, $content );
			$run->answer( array_key_first( $run->get_questions() ), array( 'action' => 'accept' ) );
			$run = $this->work( $run );
			$this->assertSame( $content, get_post( $id )->post_content );
			$this->assertSame( 'waiting', $run->state );
		}
		$run->answer( array_key_first( $run->get_questions() ), array( 'action' => 'accept' ) );
		$run = $this->work( $run );
		$this->unregister_core();
		$this->assertSame( 'completed', $run->state );
		$this->assertSame( 'Shorter', get_post( $id )->post_content );
	}

	/** What one yes for two changes of the same page in one step does. */
	public function test_ok_two_changes_of_one_page() {
		$this->register_core();
		$id                   = self::factory()->post->create(
			array(
				'post_title'   => 'Prices',
				'post_content' => 'Old',
				'post_status'  => 'publish',
			)
		);
		$title                = array(
			'core/content-update',
			array(
				'where' => array(
					'type' => 'post',
					'id'   => $id,
				),
				'data'  => array( 'title' => 'New title' ),
			),
		);
		$this->model->answers = array( array( self::update( $id, 'New' ), $title ), 'It waits.', 'Done.', 'a', 'b' );
		$run                  = $this->say( 'Go' );
		$rounds               = 0;
		while ( 'waiting' === $run->state && $rounds < 5 ) {
			++$rounds;
			foreach ( $run->get_questions() as $name => $question ) {
				$run->answer( $name, array( 'action' => 'accept' ) + ( empty( $question['items'] ) ? array() : array( 'content' => array( 'items' => array_column( $question['items'], 'id' ) ) ) ) );
			}
			$run = $this->work( $run );
		}
		$this->unregister_core();
		$this->assertSame( array( 'New', 'New title', 1 ), array( get_post( $id )->post_content, get_post( $id )->post_title, $rounds ), 'The content, the title, and how often the person was asked' );
	}
}
