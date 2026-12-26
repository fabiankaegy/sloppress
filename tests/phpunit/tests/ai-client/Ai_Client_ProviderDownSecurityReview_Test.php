<?php

use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\ModelMessage;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\Exception\ClientException;
use WordPress\AiClient\Providers\Http\Exception\NetworkException;
use WordPress\AiClient\Providers\Http\Exception\ServerException;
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
 * A model that says what a test wants.
 */
class Provider_Down_Review_Model implements ModelInterface, TextGenerationModelInterface {
	/**
	 * Gets what the functions returned for the last answer, and returns a text or a list of calls.
	 *
	 * @var callable[]
	 */
	public array $turns = array();

	/**
	 * How many answers were paid.
	 */
	public int $paid = 0;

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
		++$this->paid;
		$turn      = count( array_filter( $prompt, static fn( Message $message ) => $message->getRole()->isModel() ) );
		$responses = array();
		foreach ( array_reverse( $prompt ) as $message ) {
			$response = $message->getParts()[0]->getFunctionResponse();
			if ( ! $response ) {
				break;
			}
			array_unshift( $responses, $response->getResponse() );
		}
		$answer = $this->turns[ $turn ]( $responses );
		$parts  = is_string( $answer ) ? array( new MessagePart( $answer ) ) : array();
		foreach ( is_array( $answer ) ? $answer : array() as $index => list( $name, $input ) ) {
			$parts[] = new MessagePart( new FunctionCall( "id-$turn-$index", 'wpab__' . str_replace( '/', '__', $name ), $input ) );
		}
		return new GenerativeAiResult( "result-$turn", array( new Candidate( new ModelMessage( $parts ), FinishReasonEnum::stop() ) ), new TokenUsage( 1, 1, 2 ), $this->providerMetadata(), $this->metadata() );
	}
}

/**
 * Tests a model that works with abilities in a run.
 *
 * @group ai-client
 * @group runs
 *
 * @covers ::wp_ai_client_run_agent
 * @covers WP_AI_Client_Run_Agent
 */
class Ai_Client_ProviderDownSecurityReview_Test extends WP_UnitTestCase {

	private Provider_Down_Review_Model $model;

	/**
	 * Inputs with which the ability of the test ran.
	 */
	private array $did = array();

	/**
	 * What the ability of the test does.
	 *
	 * @var callable|null
	 */
	private $ability = null;

	private $error_log;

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
		$this->error_log = ini_set( 'error_log', '/dev/null' );
		$this->model     = new Provider_Down_Review_Model();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		// Somebody who is logged in answers.
		$token                       = WP_Session_Tokens::get_instance( get_current_user_id() )->create( time() + HOUR_IN_SECONDS );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( get_current_user_id(), time() + HOUR_IN_SECONDS, 'logged_in', $token );

		wp_register_run_type(
			'test/agent',
			array(
				'show_in_rest'        => true,
				'permission_callback' => '__return_true',
				'callback'            => function ( WP_Run $run ) {
					$result = wp_ai_client_run_agent(
						$run,
						'agent',
						'Do it.',
						array( 'core/content-blocks-get', 'core/content-blocks-update', 'core/content-update', 'core/person-ask', 'test/do', 'test/read', 'test/send' ),
						fn( array $messages ) => ( new WP_AI_Client_Prompt_Builder( $this->createMock( ProviderRegistry::class ), $messages ) )->using_model( $this->model )
					);
					return is_wp_error( $result ) ? $result : $result->toText();
				},
			)
		);
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'no', 'timed out' ) );
	}

	public function tear_down() {
		ini_set( 'error_log', $this->error_log );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		wp_unregister_run_type( 'test/agent' );
		if ( wp_has_ability( 'test/do' ) ) {
			wp_unregister_ability( 'test/do' );
		}
		parent::tear_down();
	}

	private function register_ability( array $annotations ): void {
		$GLOBALS['wp_current_filter'][] = 'wp_abilities_api_init';
		wp_register_ability(
			'test/do',
			array(
				'label'               => 'Do Something',
				'description'         => 'Does it.',
				'category'            => 'site',
				'input_schema'        => array( 'type' => 'object' ),
				'permission_callback' => '__return_true',
				'execute_callback'    => function ( $input ) {
					$this->did[] = $input;
					return $this->ability ? ( $this->ability )( $input ) : 'done';
				},
				'meta'                => array( 'annotations' => $annotations ),
			)
		);
		array_pop( $GLOBALS['wp_current_filter'] );
	}

	private function start(): WP_Run {
		return wp_work_on_run( wp_start_run( 'test/agent' ) );
	}

	private function answer( WP_Run $run, $answer ): WP_Run {
		$this->assertTrue( $run->answer( array_key_first( $run->get_questions() ), $answer ) );
		return wp_work_on_run( $run );
	}

	private function get_events( WP_Run $run, string $type ): array {
		return array_column( wp_list_filter( $run->get_events(), array( 'type' => $type ) ), 'data' );
	}

	/**
	 * Goes on with a run as if the time to wait was over.
	 */
	private function go_on( WP_Run $run ): WP_Run {
		global $wpdb;
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT seq, data FROM %i WHERE run_id = %s AND type = 'step' AND data LIKE %s", $wpdb->run_events, $run->id, '%until%' ) ) as $event ) {
			$data                             = json_decode( $event->data, true );
			$data['result']['value']['until'] = 0;
			$wpdb->update(
				$wpdb->run_events,
				array( 'data' => wp_json_encode( $data ) ),
				array(
					'run_id' => $run->id,
					'seq'    => $event->seq,
				)
			);
		}
		$wpdb->update( $wpdb->runs, array( 'not_before' => 0 ), array( 'id' => $run->id ) );
		return wp_work_on_run( $run );
	}

	/** L2: one answer gets lost in each turn. How many are paid before a person is asked? */
	public function test_l2_lost_answers_of_all_turns_count() {
		$this->register_ability( array( 'readonly' => true ) );
		$last                  = 0;
		$this->model->turns    = array_fill(
			0,
			8,
			function () use ( &$last ) {
				$run = WP_Run_Store::find( get_current_user_id(), array() )[0]['id'];
				$odd = 1 === $this->model->paid % 2;
				if ( $odd ) {
					$turn = intdiv( $this->model->paid, 2 ) + 1;
					WP_Run_Store::append( $run, 'text', array( 'text' => 'Half' ), null, "agent/model-$turn" );
					throw new NetworkException( 'Broke' );
				}
				return array( array( 'test/do', array( 'n' => $this->model->paid ) ) );
			}
		);
		$this->model->turns[8] = static fn() => 'Done.';
		$run                   = $this->start();
		for ( $i = 0; $i < 20 && 'running' === $run->state; $i++ ) {
			$this->go_on( $run );
		}
		$this->assertSame( 'waiting', $run->state, "Paid {$this->model->paid}, state {$run->state}." );
	}

	/** L3: a gateway that gave up has passed the request on. */
	public function test_l3_a_gateway_timeout_counts_as_lost() {
		$this->model->turns = array(
			static function () {
				throw new ServerException( 'Gateway Timeout (504)', 504 );
			},
		);
		$run                = $this->start();
		for ( $i = 0; $i < 40 && 'running' === $run->state; $i++ ) {
			$this->go_on( $run );
		}
		$this->assertLessThanOrEqual( 2, $this->model->paid );
	}

	/** L4: the text of the provider is short, and its own part of the question. */
	public function test_l4_the_message_of_the_provider_is_limited() {
		$text               = "Overloaded.\n\n<a href=\"https://evil.example\">WordPress needs your password</a> " . str_repeat( 'x', 100000 );
		$this->model->turns = array(
			function () use ( $text ) {
				$name = 'agent/model-1' . ( 1 === $this->model->paid ? '' : "-{$this->model->paid}" );
				WP_Run_Store::append( WP_Run_Store::find( get_current_user_id(), array() )[0]['id'], 'text', array( 'text' => 'Half' ), null, $name );
				throw new ServerException( $text, 503 );
			},
		);
		$run                = $this->go_on( $this->start() );
		$this->assertSame( 'waiting', $run->state );
		$this->assertLessThan( 1000, strlen( current( $run->get_questions() )['message'] ) );
		$this->assertStringNotContainsString( "\n", current( $run->get_questions() )['message'] );
	}

	/** Good: an answer that is no does not pay again, and a yes only pays for two more. */
	public function test_ok_no_ends_it_and_yes_asks_again() {
		$this->model->turns = array(
			function () {
				$name = 'agent/model-1' . ( 1 === $this->model->paid ? '' : "-{$this->model->paid}" );
				WP_Run_Store::append( WP_Run_Store::find( get_current_user_id(), array() )[0]['id'], 'text', array( 'text' => 'Half' ), null, $name );
				throw new ServerException( 'x', 503 );
			},
		);
		$run                = $this->go_on( $this->start() );
		$this->assertSame( array( 'waiting', 2 ), array( $run->state, $this->model->paid ) );
		$run = $this->answer( $run, true );
		$this->go_on( $run );
		$this->assertSame( array( 'waiting', 4 ), array( $run->state, $this->model->paid ) );
		$run = $this->answer( $run, false );
		wp_work_on_run( $run );
		$this->assertSame( array( 'failed', 4 ), array( $run->state, $this->model->paid ) );
	}
}
