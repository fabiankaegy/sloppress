<?php

use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\Enums\MessagePartChannelEnum;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\ResumableTextGenerationModelInterface;
use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\StreamingTextGenerationModelInterface;
use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\TextGenerationModelInterface;
use WordPress\AiClient\Providers\ProviderRegistry;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AiClient\Results\DTO\TokenUsage;
use WordPress\AiClient\Results\Enums\FinishReasonEnum;
use WordPress\AiClient\Results\StreamedGenerativeAiResult;
use WordPress\AiClient\Results\ValueObjects\CandidateDelta;
use WordPress\AiClient\Results\ValueObjects\GenerativeAiResultChunk;
use WordPress\AiClient\Results\ValueObjects\ToolCallDelta;

/**
 * A model that sends an answer with a thought, text and a function call in small pieces.
 */
class Run_Test_Plain_Model implements ModelInterface, TextGenerationModelInterface, StreamingTextGenerationModelInterface {
	/**
	 * What was asked of the model: 'start', or the position.
	 *
	 * @var array
	 */
	public array $requests = array();

	/**
	 * Number of the chunk before which the connection breaks, once.
	 */
	public ?int $breaks_at = null;

	/**
	 * What happens before a chunk, by its number.
	 *
	 * @var array<int, callable>
	 */
	public array $before = array();

	public array $canceled = array();

	private ModelConfig $config;

	public function metadata(): ModelMetadata {
		return new ModelMetadata( 'model', 'Model', array( CapabilityEnum::textGeneration() ), array() );
	}

	public function providerMetadata(): ProviderMetadata {
		return new ProviderMetadata( 'provider', 'Provider', ProviderTypeEnum::cloud() );
	}

	public function setConfig( ModelConfig $config ): void {
		$this->config = $config;
	}

	public function getConfig(): ModelConfig {
		return $this->config ?? new ModelConfig();
	}

	public function setRequestOptions( RequestOptions $options ): void {}

	private function get_deltas(): array {
		return array(
			new CandidateDelta( 0, array( new MessagePart( 'Let me ', MessagePartChannelEnum::thought() ) ) ),
			new CandidateDelta( 0, array( new MessagePart( 'think.', MessagePartChannelEnum::thought(), 'signature' ) ) ),
			new CandidateDelta( 0, array( new MessagePart( 'Hello ' ) ) ),
			new CandidateDelta( 0, array( new MessagePart( 'world' ) ) ),
			new CandidateDelta( 0, array(), null, array( new ToolCallDelta( 0, 'call-1', 'delete', '{"id"' ) ) ),
			new CandidateDelta( 0, array(), FinishReasonEnum::toolCalls(), array( new ToolCallDelta( 0, null, null, ':5}' ) ) ),
		);
	}

	protected function stream( int $after, bool $has_position ): StreamedGenerativeAiResult {
		$chunks = function () use ( $after, $has_position ) {
			foreach ( array_slice( $this->get_deltas(), $after, null, true ) as $index => $delta ) {
				if ( isset( $this->before[ $index ] ) ) {
					$this->before[ $index ]();
				}
				if ( $this->breaks_at === $index ) {
					$this->breaks_at = null;
					throw new RuntimeException( 'broken' );
				}
				yield new GenerativeAiResultChunk( 'answer', 5 === $index ? new TokenUsage( 1, 2, 3 ) : null, array( 'model' => 'x' ), array( $delta ), $has_position ? array( 'after' => $index + 1 ) : null );
			}
		};
		return new StreamedGenerativeAiResult( $chunks(), $this->providerMetadata(), $this->metadata() );
	}

	public function streamGenerateTextResult( array $prompt ): StreamedGenerativeAiResult {
		$this->requests[] = 'start';
		return $this->stream( 0, false );
	}

	public function generateTextResult( array $prompt ): GenerativeAiResult {
		return $this->stream( 0, false )->getFinalResult();
	}
}

/**
 * The same with a position.
 */
class Run_Test_Resumable_Model extends Run_Test_Plain_Model implements ResumableTextGenerationModelInterface {
	public function streamResumableTextResult( array $prompt, ?array $position = null ): StreamedGenerativeAiResult {
		$this->requests[] = $position['after'] ?? 'start';
		return $this->stream( $position['after'] ?? 0, true );
	}

	public function cancelResumableText( array $position ): void {
		$this->canceled[] = $position;
	}
}

/**
 * Tests answers of a model in a run.
 *
 * @group ai-client
 * @group runs
 *
 * @covers ::wp_ai_client_generate_in_run
 * @covers ::wp_ai_client_cancel_in_run
 * @covers WP_AI_Client_Run_Answer
 */
class Ai_Client_GenerateInRun_Test extends WP_UnitTestCase {

	private Run_Test_Plain_Model $model;

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		wp_register_run_type(
			'test/ai',
			array(
				'permission_callback' => '__return_true',
				'callback'            => function ( WP_Run $run ) {
					$result = wp_ai_client_generate_in_run( $run, 'answer', $this->get_prompt() );
					return is_wp_error( $result ) ? $result : $result->toArray();
				},
				'cancel_callback'     => fn( WP_Run $run ) => wp_ai_client_cancel_in_run( $run, 'answer', $this->get_prompt() ),
			)
		);
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'no', 'timed out' ) );
	}

	public function tear_down() {
		wp_unregister_run_type( 'test/ai' );
		parent::tear_down();
	}

	private function get_prompt(): WP_AI_Client_Prompt_Builder {
		$prompt = new WP_AI_Client_Prompt_Builder( $this->createMock( ProviderRegistry::class ), 'Hi' );
		return $prompt->using_model( $this->model );
	}

	private function work_until_over( WP_Run $run ): WP_Run {
		global $wpdb;
		for ( $i = 0; $i < 10 && ! $run->is_over(); $i++ ) {
			$wpdb->query( "UPDATE $wpdb->runs SET not_before = 0" );
			wp_work_on_run( $run );
		}
		return $run;
	}

	private function get_text( WP_Run $run, string $key = 'text' ): string {
		$text = '';
		foreach ( $run->get_events() as $event ) {
			if ( 'restart' === $event['type'] ) {
				$text = '';
			} elseif ( 'text' === $event['type'] ) {
				$text .= $event['data'][ $key ] ?? '';
			}
		}
		return $text;
	}

	/**
	 * @dataProvider data_models
	 */
	public function test_the_result_is_the_same_as_without_a_run( string $model ) {
		$this->model = new $model();
		$run         = wp_work_on_run( wp_start_run( 'test/ai' ) );
		$this->assertSame( 'completed', $run->state );
		$this->assertEquals( $this->model->generateTextResult( array() )->toArray(), $run->result );
		$this->assertSame( 'Hello world', $this->get_text( $run ) );
		$this->assertSame( 'Let me think.', $this->get_text( $run, 'thought' ) );
	}

	public function data_models(): array {
		return array( array( Run_Test_Plain_Model::class ), array( Run_Test_Resumable_Model::class ) );
	}

	public function test_it_goes_on_where_the_last_request_ended() {
		$this->model = new Run_Test_Resumable_Model();
		$run         = wp_start_run( 'test/ai' );

		$this->model->before[3] = function () {
			unset( $this->model->before[3] );
			usleep( 400000 );
		};
		wp_work_on_run( $run, 0.2 );
		$this->assertSame( 'running', $run->state );
		$this->work_until_over( $run );
		$this->assertSame( array( 'start', 4 ), $this->model->requests );
		$this->assertSame( 'Hello world', $this->get_text( $run ) );
		$this->assertEquals( $this->model->generateTextResult( array() )->toArray(), $run->result );
	}

	public function test_a_broken_connection_goes_on_at_the_same_place() {
		$this->model            = new Run_Test_Resumable_Model();
		$this->model->breaks_at = 3;
		$run                    = wp_work_on_run( wp_start_run( 'test/ai' ) );
		$this->assertSame( array( 'start', 3 ), $this->model->requests );
		$this->assertSame( 'completed', $run->state );
		$this->assertSame( 'Hello world', $this->get_text( $run ) );
		$this->assertEquals( $this->model->generateTextResult( array() )->toArray(), $run->result );
	}

	public function test_a_model_that_can_not_continue_is_not_paid_twice() {
		$this->model            = new Run_Test_Plain_Model();
		$this->model->breaks_at = 3;
		$run                    = wp_work_on_run( wp_start_run( 'test/ai' ) );
		$this->assertSame( array( 'start' ), $this->model->requests );
		$this->assertSame( 'failed', $run->state );
		$this->assertSame( 'Hello ', $this->get_text( $run ), 'What arrived is still there.' );
	}

	public function test_it_starts_again_when_php_died_and_says_so() {
		$this->model = new Run_Test_Plain_Model();
		$run         = wp_start_run( 'test/ai' );
		WP_Run_Store::claim( $run->id, 'dead' );
		WP_Run_Store::let_go( $run->id );
		WP_Run_Store::append(
			$run->id,
			'step',
			array(
				'name'   => 'answer',
				'deaths' => 0,
			),
			'dead'
		);
		WP_Run_Store::append( $run->id, 'text', array( 'text' => 'Half an ans' ), 'dead', 'answer' );
		$GLOBALS['wpdb']->query( "UPDATE {$GLOBALS['wpdb']->runs} SET worker_until = 1" );

		wp_work_on_run( $run );
		$this->assertContains( 'restart', array_column( $run->get_events(), 'type' ) );
		$this->assertSame( 'Hello world', $this->get_text( $run ) );
		$this->assertEquals( $this->model->generateTextResult( array() )->toArray(), $run->result );
	}

	public function test_canceling_stops_the_provider() {
		$this->model            = new Run_Test_Resumable_Model();
		$run                    = wp_start_run( 'test/ai' );
		$this->model->before[2] = static fn() => wp_get_run( $run->id )->cancel();
		wp_work_on_run( $run );
		$this->assertSame( 'canceled', $run->state );
		$this->assertNotEmpty( $this->model->canceled );
	}

	public function test_the_browser_does_not_get_what_only_the_provider_understands() {
		$this->model = new Run_Test_Resumable_Model();
		$run         = wp_work_on_run( wp_start_run( 'test/ai' ) );
		$data        = rest_do_request( new WP_REST_Request( 'GET', "/wp/v2/runs/$run->id" ) )->get_data();
		$events      = wp_json_encode( $data['events'] );
		$this->assertStringContainsString( 'world', $events );
		$this->assertStringNotContainsString( 'position', $events );
		$this->assertStringNotContainsString( 'signature', $events );
	}
}
