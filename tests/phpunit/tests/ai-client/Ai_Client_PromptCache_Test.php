<?php

use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\ModelMessage;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiBasedModel;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\Http\Exception\ClientException;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\TextGenerationModelInterface;
use WordPress\AiClient\Providers\OpenAiCompatibleImplementation\AbstractOpenAiCompatibleTextGenerationModel;
use WordPress\AiClient\Providers\ProviderRegistry;
use WordPress\AiClient\Results\DTO\Candidate;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AiClient\Results\DTO\TokenUsage;
use WordPress\AiClient\Results\Enums\FinishReasonEnum;
use WordPress\AiClient\Tools\DTO\FunctionCall;

/**
 * Gives the parameters that would go to a provider.
 */
class Prompt_Cache_Test_Params extends AbstractOpenAiCompatibleTextGenerationModel {
	protected function createRequest( HttpMethodEnum $method, string $path, array $headers = array(), $data = null ): Request {
		return new Request( $method, $path, $headers, $data );
	}

	public function get( array $prompt ): array {
		return $this->prepareGenerateTextParams( $prompt );
	}
}

/**
 * A model that remembers what it would send.
 */
class Prompt_Cache_Test_Model extends AbstractApiBasedModel implements TextGenerationModelInterface {

	/**
	 * What was sent.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $sent = array();

	/**
	 * The answers: a text, a list of calls, or an exception.
	 *
	 * @var array<int, mixed>
	 */
	public array $answers = array();

	public function __construct() {
		parent::__construct( new ModelMetadata( 'model', 'Model', array( CapabilityEnum::textGeneration() ), array() ), new ProviderMetadata( 'acme', 'Acme', ProviderTypeEnum::cloud() ) );
	}

	public function generateTextResult( array $prompt ): GenerativeAiResult {
		$params = new Prompt_Cache_Test_Params( $this->metadata(), $this->providerMetadata() );
		$params->setConfig( $this->getConfig() );
		$this->sent[] = json_decode( wp_json_encode( $params->get( $prompt ) ), true );
		$turn         = count( array_filter( $prompt, static fn( Message $message ) => $message->getRole()->isModel() ) );
		$answer       = $this->answers[ $turn ];
		if ( $answer instanceof Throwable ) {
			throw $answer;
		}
		$parts = array( new MessagePart( is_string( $answer ) ? $answer : "Step $turn." ) );
		foreach ( is_array( $answer ) ? $answer : array() as $index => list( $name, $input ) ) {
			// Some providers have no ID for a call.
			$parts[] = new MessagePart( new FunctionCall( $turn % 2 ? null : "id-$turn-$index", 'wpab__' . str_replace( '/', '__', $name ), $input ) );
		}
		return new GenerativeAiResult( "result-$turn", array( new Candidate( new ModelMessage( $parts ), FinishReasonEnum::stop() ) ), new TokenUsage( 1, 1, 2 ), $this->providerMetadata(), $this->metadata() );
	}
}

/**
 * Tests that a provider can keep the start of a conversation.
 *
 * @group ai-client
 * @group runs
 *
 * @covers WP_AI_Client_Prompt_Builder::will_be_continued
 * @covers WP_AI_Client_Run_Agent
 */
class Ai_Client_PromptCache_Test extends WP_UnitTestCase {

	private Prompt_Cache_Test_Model $model;

	/**
	 * Abilities of the agent, in the order of this request.
	 *
	 * @var string[]
	 */
	private array $abilities = array( 'core/content-create', 'core/content-update', 'core/content-query', 'core/person-ask' );

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		wp_get_abilities(); // Creates the registry, without those of core.

		remove_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
		remove_action( 'wp_abilities_api_init', '_unhook_core_abilities_registration', 1 );
		add_action( 'wp_abilities_api_categories_init', 'wp_register_core_ability_categories' );
		add_action( 'wp_abilities_api_init', 'wp_register_core_abilities' );
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
	}

	public static function tear_down_after_class(): void {
		add_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
		add_action( 'wp_abilities_api_init', '_unhook_core_abilities_registration', 1 );
		foreach ( wp_get_abilities() as $ability ) {
			wp_unregister_ability( $ability->get_name() );
		}
		foreach ( wp_get_ability_categories() as $category ) {
			wp_unregister_ability_category( $category->get_slug() );
		}
		parent::tear_down_after_class();
	}

	public function set_up() {
		parent::set_up();
		$this->model = new Prompt_Cache_Test_Model();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$token                       = WP_Session_Tokens::get_instance( get_current_user_id() )->create( time() + HOUR_IN_SECONDS );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( get_current_user_id(), time() + HOUR_IN_SECONDS, 'logged_in', $token );
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'no', 'timed out' ) );
		wp_register_run_type(
			'test/cache',
			array(
				'permission_callback' => '__return_true',
				'callback'            => function ( WP_Run $run ) {
					$result = wp_ai_client_run_agent( $run, 'agent', 'Do it.', $this->abilities, fn( array $messages ) => $this->get_prompt( $messages )->using_system_instruction( 'You help.' ) );
					return is_wp_error( $result ) ? $result : $result->toText();
				},
			)
		);
	}

	public function tear_down() {
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		wp_unregister_run_type( 'test/cache' );
		parent::tear_down();
	}

	private function get_prompt( $messages = 'Hello' ): WP_AI_Client_Prompt_Builder {
		return ( new WP_AI_Client_Prompt_Builder( $this->createStub( ProviderRegistry::class ), $messages ) )->using_model( $this->model );
	}

	/**
	 * One other letter near the start makes the provider read all of it again, for ten times the money.
	 */
	public function test_each_request_of_an_agent_starts_with_all_of_the_last_one() {
		$id                   = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$update               = static fn( string $title ) => array(
			'core/content-update',
			array(
				'where' => array(
					'type' => 'post',
					'id'   => $id,
				),
				'data'  => array( 'title' => $title ),
			),
		);
		$this->model->answers = array(
			array( array( 'core/content-query', array( 'where' => array( 'type' => 'post' ) ) ) ),
			array( $update( 'One' ), $update( 'Two' ) ),
			array( array( 'core/person-ask', array( 'question' => 'Which one?' ) ) ),
			// No input, something that does not exist, and something that does not work.
			array( array( 'core/content-query', array() ), array( 'core/nothing', array( 'a' => 1 ) ), array( 'core/content-update', array( 'where' => 'x' ) ) ),
			array(
				array(
					'core/content-create',
					array(
						'data' => array(
							'type'  => 'post',
							'title' => 'Ünïcode “quotes” </script>',
						),
					),
				),
			),
			'Done.',
		);

		$run = wp_work_on_run( wp_start_run( 'test/cache' ) );
		$this->assertSame( 'waiting', $run->state );

		// The next request comes later, and everything around it is different.
		$this->abilities = array_reverse( $this->abilities );
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'Somebody else changed it',
			)
		);
		wp_update_user(
			array(
				'ID'           => get_current_user_id(),
				'display_name' => 'Another name',
			)
		);
		$this->assertTrue(
			$run->answer(
				array_key_first( $run->get_questions() ),
				array(
					'action'  => 'accept',
					'content' => array( 'answer' => 'The second one' ),
				)
			)
		);
		wp_work_on_run( $run );
		$this->assertSame( array( 'completed', 'Done.' ), array( $run->state, $run->result ) );

		$this->assertCount( 6, $this->model->sent );
		foreach ( array_slice( $this->model->sent, 1 ) as $index => $request ) {
			$last  = $this->model->sent[ $index ];
			$start = array( 'messages' => array_slice( $request['messages'], 0, count( $last['messages'] ) ) ) + $request;
			$this->assertGreaterThan( count( $last['messages'] ), count( $request['messages'] ) );
			$this->assertSame( wp_json_encode( $last ), wp_json_encode( array_merge( $last, $start ) ), "Request $index" );
		}
	}

	public function test_a_provider_says_how_it_keeps_a_prompt() {
		$this->model->answers = array( 'Hi.' );
		$filter               = static fn( $options, $model, $provider ) => 'acme' === $provider->getId() && 'model' === $model->getId() ? array(
			'cache_control' => array( 'type' => 'ephemeral' ),
			'mine'          => 'other',
		) : $options;

		$this->get_prompt()->will_be_continued()->generate_text_result();
		$this->assertArrayNotHasKey( 'cache_control', $this->model->sent[0], 'Most providers do it on their own, and could refuse an option that they do not know.' );

		add_filter( 'wp_ai_client_cache_options', $filter, 10, 3 );
		$this->get_prompt()->generate_text_result();
		$this->assertArrayNotHasKey( 'cache_control', $this->model->sent[1], 'It costs more when nothing comes after it.' );

		$config = new ModelConfig();
		$config->setCustomOptions( array( 'mine' => 'kept' ) );
		$prompt = $this->get_prompt()->using_model_config( $config )->will_be_continued();
		( clone $prompt )->generate_text_result();
		$this->assertSame( array( array( 'type' => 'ephemeral' ), 'kept' ), array( $this->model->sent[2]['cache_control'], $this->model->sent[2]['mine'] ) );
		remove_filter( 'wp_ai_client_cache_options', $filter );
		$prompt->generate_text_result();
		$this->assertArrayNotHasKey( 'cache_control', $this->model->sent[3], 'A copy of the prompt has its own options.' );
	}

	public function test_an_agent_says_that_its_prompts_are_continued() {
		add_filter( 'wp_ai_client_cache_options', static fn() => array( 'keep' => true ) );
		$this->model->answers = array( array( array( 'core/content-query', array() ) ), 'Done.' );
		wp_work_on_run( wp_start_run( 'test/cache' ) );
		$this->assertSame( array( true, true ), array_column( $this->model->sent, 'keep' ) );
	}

	/**
	 * Nobody can do anything with "Bad Request" after an hour of work.
	 */
	public function test_a_conversation_that_is_too_long_ends_with_a_clear_message() {
		$error                = new ClientException( 'Bad Request (400) - <b>maximum context length</b>', 400 );
		$this->model->answers = array( array( array( 'core/content-query', array() ) ), $error );
		$run                  = wp_work_on_run( wp_start_run( 'test/cache' ) );
		$this->assertSame( array( 'failed', 'prompt_client_error' ), array( $run->state, $run->result->get_error_code() ) );
		$this->assertStringContainsString( 'too long for this model', $run->result->get_error_message() );
		$this->assertStringContainsString( '“Bad Request (400) - maximum context length”', $run->result->get_error_message() );

		$this->model->answers = array( $error );
		$run                  = wp_work_on_run( wp_start_run( 'test/cache' ) );
		$this->assertStringNotContainsString( 'too long for this model', $run->result->get_error_message(), 'The first request is not a long conversation.' );
	}
}
