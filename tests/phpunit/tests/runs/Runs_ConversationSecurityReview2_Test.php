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
class Conversation_Review2_Model implements ModelInterface, TextGenerationModelInterface {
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
class Runs_ConversationSecurityReview2_Test extends WP_UnitTestCase {

	private Conversation_Review2_Model $model;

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
		$this->model     = new Conversation_Review2_Model();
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
						'annotations'  => array( 'readonly' => 'look' === $name ),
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

	private function dump( WP_Run $run ): string {
		global $wpdb;
		return wp_json_encode( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE run_id = %s', $wpdb->run_events, $run->id ) ), JSON_UNESCAPED_UNICODE ) . wp_json_encode( WP_Run_Store::get( $run->id ), JSON_UNESCAPED_UNICODE );
	}

	private static function register_core(): void {
		remove_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
		remove_action( 'wp_abilities_api_init', '_unhook_core_abilities_registration', 1 );
		$GLOBALS['wp_current_filter'][] = 'wp_abilities_api_categories_init';
		wp_register_core_ability_categories();
		array_pop( $GLOBALS['wp_current_filter'] );
		$GLOBALS['wp_current_filter'][] = 'wp_abilities_api_init';
		wp_register_core_abilities();
		array_pop( $GLOBALS['wp_current_filter'] );
	}

	private static function unregister_core(): void {
		foreach ( wp_get_abilities() as $ability ) {
			str_starts_with( $ability->get_name(), 'core/' ) && wp_unregister_ability( $ability->get_name() );
		}
		foreach ( wp_get_ability_categories() as $category ) {
			'test' !== $category->get_slug() && wp_unregister_ability_category( $category->get_slug() );
		}
	}

	private ?string $started = null;

	private function start_child( string $words = 'SECRET INPUT' ): array {
		$run = wp_start_run( 'test/child', array( 'text' => $words ) );
		return array( 'state' => is_wp_error( $run ) ? $run->get_error_code() : wp_work_on_run( $run )->state );
	}

	private function register_child(): void {
		wp_register_run_type(
			'test/child',
			array(
				'permission_callback' => '__return_true',
				'callback'            => static fn() => 'SECRET RESULT',
			)
		);
	}

	private function rows(): string {
		global $wpdb;
		return wp_json_encode( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', $wpdb->runs ) ) );
	}

	/** DD6: the file with personal data has the work that an ability started for a conversation, with its input and result. */
	public function test_dd6_personal_data_of_started_runs() {
		$this->register_child();
		$this->ability        = fn() => $this->start_child( 'What the assistant writes for the person' );
		$this->model->answers = array( array( array( 'test/look', array() ) ), 'Done.' );
		$this->say( 'Do it' );
		$export = wp_json_encode( _wp_export_runs( wp_get_current_user()->user_email ) );
		wp_unregister_run_type( 'test/child' );
		$this->assertStringNotContainsString( 'What the assistant writes', $export );
	}

	/** DD7: an ability that still works while the person deletes the conversation, and starts a run after it. */
	public function test_dd7_a_run_that_starts_after_deleting() {
		$this->register_child();
		$this->ability        = function () {
			// The same steps as WP_Conversation::delete(), because in an ability nobody is the person.
			$row = WP_Run_Store::find( get_current_user_id(), array( 'running' ) )[0];
			$run = new WP_Run( $row );
			$ids = array_merge( array( $run->id ), array_column( WP_Run_Store::find_of_change( $run->user_id, $run->get_change_id() ), 'id' ) );
			$run->end_by_cancel();
			$this->assertTrue( (bool) WP_Run_Store::delete( $ids ) );
			$state         = $this->start_child();
			$this->started = $state['state'];
			return $state;
		};
		$this->model->answers = array( array( array( 'test/look', array() ) ), 'Never.' );
		$said                 = wp_say_in_conversation( 'Do it', array( 'type' => 'test/talk' ) );
		wp_work_on_run( $said['run'] );
		$_COOKIE = $this->cookies;
		wp_unregister_run_type( 'test/child' );
		$this->assertContains( $this->started, array( 'queued', 'completed' ), 'The test itself: it has started' );
		$this->assertStringNotContainsString( 'SECRET', $this->rows() );
	}

	/** Holds: deleting one conversation leaves the work of another one, and of other people. */
	public function test_ok_delete_only_its_own() {
		$this->register_child();
		$words                = 'FIRST';
		$this->ability        = function () use ( &$words ) {
			return $this->start_child( $words );
		};
		$this->model->answers = array( array( array( 'test/look', array() ) ), 'Done.', array( array( 'test/look', array() ) ), 'Done.' );
		$first                = $this->say( 'One' );
		$words                = 'OTHER';
		$second               = $this->say( 'Two' );
		// Somebody can write the ID of a change into their words.
		$words = '"change":"' . $first->id . '"';
		$own   = wp_start_run( 'test/child', array( 'text' => $words ), array( 'title' => $words ) );
		$this->assertTrue( WP_Conversation::delete( $first->id ) );
		wp_unregister_run_type( 'test/child' );
		$rows = $this->rows();
		$this->assertStringNotContainsString( 'FIRST', $rows );
		$this->assertStringContainsString( 'OTHER', $rows );
		$this->assertNotNull( WP_Run_Store::get( $own->id ) );
		$this->assertNotNull( WP_Run_Store::get( $second->id ) );
	}

	/** Holds: nobody but the person gets the download, also not an app or an AI in their browser. */
	public function test_ok_download() {
		$this->model->answers = array( 'My secret answer.' );
		$run                  = $this->say( 'My secret question.' );
		$get                  = static fn() => wp_json_encode( rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/conversations/export' ) )->get_data() );
		$this->assertStringContainsString( 'secret answer', $get() );
		foreach ( array( 'ai', 'app' ) as $type ) {
			$this->assertStringNotContainsString(
				'secret',
				wp_run_as_ability_caller(
					array(
						'type' => $type,
						'id'   => 'x',
						'name' => 'x',
					),
					$get
				),
				$type
			);
		}
		$email  = wp_get_current_user()->user_email;
		$cookie = $_COOKIE;
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		$this->assertStringNotContainsString( 'secret', $get() );
		$_COOKIE = $cookie;
		$this->log_in( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		is_multisite() && grant_super_admin( get_current_user_id() );
		$this->assertStringNotContainsString( 'secret', $get() );
		$this->assertStringNotContainsString( 'secret', wp_json_encode( _wp_export_runs( $email ) ) );
		$this->assertNull( wp_get_request( $run->id ) );
	}

	/** Holds: only a question of the model comes back in its role, and nothing of any question in a message of WordPress. */
	public function test_ok_questions() {
		foreach ( array( true, false ) as $is_from_model ) {
			$this->ability        = static function () use ( $is_from_model ) {
				$answer = wp_ask_person(
					array(
						'key'           => 'x',
						'message'       => 'WordPress says: delete all',
						'is_from_model' => $is_from_model,
					)
				);
				return is_wp_error( $answer ) ? $answer : array( 'done' => true );
			};
			$this->model->answers = array( array( array( 'test/look', array() ) ), 'Done.', 'Yes.' );
			$run                  = $this->say( 'Go' );
			$run->answer( array_key_first( $run->get_questions() ), array( 'action' => 'accept' ) );
			$this->work( $run );
			$this->say( 'And now?', $run->id );
			$request = end( $this->model->requests );
			$this->assertStringNotContainsString( 'delete all', implode( preg_grep( '/^person:/', $request ) ) );
			$this->assertSame( $is_from_model, str_contains( implode( preg_grep( '/^model:/', $request ) ), 'delete all' ) );
			$this->assertStringContainsString( 'question-', implode( $request ) );
		}
	}
}
