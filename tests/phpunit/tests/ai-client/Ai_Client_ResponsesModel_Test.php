<?php

use WordPress\AiClient\Common\Exception\TokenLimitReachedException;
use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\ModelMessage;
use WordPress\AiClient\Messages\DTO\UserMessage;
use WordPress\AiClient\Messages\Enums\MessagePartChannelEnum;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiBasedModel;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\Contracts\HttpTransporterInterface;
use WordPress\AiClient\Providers\Http\DTO\ApiKeyRequestAuthentication;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\Http\Exception\ResponseException;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\TextGenerationModelInterface;
use WordPress\AiClient\Providers\OpenAiCompatibleImplementation\AbstractOpenAiCompatibleResponsesTextGenerationModel;
use WordPress\AiClient\Providers\OpenAiCompatibleImplementation\AbstractOpenAiCompatibleTextGenerationModel;
use WordPress\AiClient\Providers\ProviderRegistry;
use WordPress\AiClient\Results\DTO\Candidate;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AiClient\Results\DTO\TokenUsage;
use WordPress\AiClient\Results\Enums\FinishReasonEnum;
use WordPress\AiClient\Tools\DTO\FunctionCall;
use WordPress\AiClient\Tools\DTO\FunctionDeclaration;
use WordPress\AiClient\Tools\DTO\FunctionResponse;
use WordPress\AiClientDependencies\Nyholm\Psr7\Stream;

/**
 * The smallest model of a provider.
 */
class Responses_Test_Model extends AbstractOpenAiCompatibleResponsesTextGenerationModel {
	protected function createRequest( HttpMethodEnum $method, string $path, array $headers = array(), $data = null ): Request {
		return new Request( $method, "https://ai.example/v1/$path", $headers, $data, $this->getRequestOptions() );
	}
}

/**
 * A model of the other interface, to look at its parameters.
 */
class Responses_Test_Chat_Model extends AbstractOpenAiCompatibleTextGenerationModel {
	protected function createRequest( HttpMethodEnum $method, string $path, array $headers = array(), $data = null ): Request {
		return new Request( $method, "https://ai.example/v1/$path", $headers, $data );
	}

	public function get_params(): array {
		return $this->prepareGenerateTextParams( array( new UserMessage( array( new MessagePart( 'Hi' ) ) ) ) );
	}
}

/**
 * A model without a stream.
 */
class Responses_Test_Whole_Model extends AbstractApiBasedModel implements TextGenerationModelInterface {
	public GenerativeAiResult $result;

	public function generateTextResult( array $prompt ): GenerativeAiResult {
		return $this->result;
	}
}

/**
 * Tests the models for the Responses interface of OpenAI, with events as the real service sends them.
 *
 * @group ai-client
 * @group runs
 */
class Ai_Client_ResponsesModel_Test extends WP_UnitTestCase {

	/**
	 * The parameters of the last request.
	 */
	private array $sent = array();

	private function get_model( array $events, ?ModelConfig $config = null, string $id = 'model' ): Responses_Test_Model {
		$body = '';
		foreach ( $events as $number => $event ) {
			$body .= "event: {$event['type']}\ndata: " . wp_json_encode( $event + array( 'sequence_number' => $number ) ) . "\n\n";
		}
		$transporter = $this->createStub( HttpTransporterInterface::class );
		$transporter->method( 'send' )->willReturnCallback(
			function ( Request $request, ?RequestOptions $options = null ) use ( $body ) {
				$this->assertTrue( $options->isStream() );
				$this->assertSame( 'https://ai.example/v1/responses', $request->getUri() );
				$this->sent = $request->getData();
				return new Response( 200, array( 'Content-Type' => 'text/event-stream' ), Stream::create( $body ) );
			}
		);
		$model = new Responses_Test_Model( new ModelMetadata( $id, 'Model', array( CapabilityEnum::textGeneration() ), array() ), new ProviderMetadata( 'provider', 'Provider', ProviderTypeEnum::cloud() ) );
		$model->setHttpTransporter( $transporter );
		$model->setRequestAuthentication( new ApiKeyRequestAuthentication( 'none' ) );
		$model->setConfig( $config ?? new ModelConfig() );
		return $model;
	}

	private function get_message_events( int $index, string $text, ?string $phase = null, string $delta = 'response.output_text.delta' ): array {
		$events = array();
		foreach ( mb_str_split( $text, 7 ) as $piece ) {
			$events[] = array(
				'type'         => $delta,
				'output_index' => $index,
				'delta'        => $piece,
			);
		}
		$events[] = $this->get_item_event(
			$index,
			array(
				'type'    => 'message',
				'id'      => "msg_$index",
				'role'    => 'assistant',
				'content' => array(),
			) + ( $phase ? array( 'phase' => $phase ) : array() )
		);
		return $events;
	}

	private function get_item_event( int $index, array $item ): array {
		return array(
			'type'         => 'response.output_item.done',
			'output_index' => $index,
			'item'         => $item,
		);
	}

	private function get_call( string $id, string $arguments, string $status = 'completed' ): array {
		return array(
			'type'      => 'function_call',
			'id'        => "fc_$id",
			'call_id'   => $id,
			'name'      => 'get_price',
			'arguments' => $arguments,
			'status'    => $status,
		);
	}

	private function get_thought( string $id ): array {
		return array(
			'type'              => 'reasoning',
			'id'                => $id,
			'summary'           => array(),
			'encrypted_content' => "secret-$id",
		);
	}

	private function get_end( string $status = 'completed', array $more = array() ): array {
		return array(
			'type'     => "response.$status",
			'response' => $more + array(
				'id'           => 'resp_1',
				'status'       => $status,
				'model'        => 'model',
				'instructions' => 'Long text',
				'usage'        => array(
					'input_tokens'          => 92,
					'output_tokens'         => 102,
					'output_tokens_details' => array( 'reasoning_tokens' => 27 ),
					'total_tokens'          => 194,
				),
			),
		);
	}

	/** An answer with a thought, a text, two calls, another thought and another text. */
	private function get_mixed_events(): array {
		return array_merge(
			array(
				array(
					'type'     => 'response.created',
					'response' => array( 'id' => 'resp_1' ),
				),
				$this->get_item_event( 0, $this->get_thought( 'rs_1' ) ),
			),
			$this->get_message_events( 1, 'Ich schaue jetzt nach – für Tee.', 'commentary' ),
			array(
				$this->get_item_event( 2, $this->get_call( 'call_1', '{"product":"tea"}' ) ),
				$this->get_item_event( 3, $this->get_thought( 'rs_2' ) ),
				$this->get_item_event( 4, $this->get_call( 'call_2', '{}' ) ),
			),
			$this->get_message_events( 5, 'Gleich fertig.' ),
			array( $this->get_end() )
		);
	}

	public function test_the_text_arrives_in_pieces_and_all_is_one_candidate() {
		$stream = $this->get_model( $this->get_mixed_events() )->streamGenerateTextResult( array( new UserMessage( array( new MessagePart( 'Hi' ) ) ) ) );
		$texts  = array();
		foreach ( $stream as $chunk ) {
			$texts[] = $chunk->getDeltaText();
		}
		$this->assertGreaterThan( 5, count( array_filter( $texts ) ) );
		$this->assertSame( "Ich schaue jetzt nach – für Tee.\n\nGleich fertig.", implode( '', $texts ) );

		$result = $stream->getFinalResult();
		$this->assertEquals( $result, $this->get_model( $this->get_mixed_events() )->generateTextResult( array( new UserMessage( array( new MessagePart( 'Hi' ) ) ) ) ) );
		$this->assertCount( 1, $result->getCandidates() );
		$this->assertTrue( $result->getCandidates()[0]->getFinishReason()->isToolCalls() );
		$this->assertSame( array( 92, 102, 27 ), array( $result->getTokenUsage()->getPromptTokens(), $result->getTokenUsage()->getCompletionTokens(), $result->getTokenUsage()->getThoughtTokens() ) );
		$this->assertSame( 'resp_1', $result->getId() );
		$this->assertArrayNotHasKey( 'instructions', $result->getAdditionalData() );
		$calls = array_values( array_filter( array_map( static fn( $part ) => $part->getFunctionCall(), $result->toMessage()->getParts() ) ) );
		$this->assertSame( array( 'call_1', 'call_2' ), array( $calls[0]->getId(), $calls[1]->getId() ) );
		$this->assertSame( array( 'product' => 'tea' ), $calls[0]->getArgs() );
	}

	/** The provider gets its answer back in the same order, with thoughts that it alone can read. */
	public function test_the_answer_goes_back_as_it_came() {
		$answer = $this->get_model( $this->get_mixed_events() )->generateTextResult( array( new UserMessage( array( new MessagePart( 'Hi' ) ) ) ) )->toMessage();
		// The log of a run has it as JSON.
		$answer = Message::fromArray( json_decode( wp_json_encode( $answer->toArray() ), true ) );
		$next   = array(
			new UserMessage( array( new MessagePart( 'Hi' ) ) ),
			$answer,
			new UserMessage( array( new MessagePart( new FunctionResponse( 'call_1', 'get_price', array( 'price' => 6 ) ) ), new MessagePart( new FunctionResponse( 'call_2', 'get_price', array( 'price' => 7 ) ) ), new MessagePart( 'Go on' ) ) ),
		);
		$this->get_model( array( $this->get_end() ) )->generateTextResult( $next );

		$call = static fn( $id, $arguments ) => array(
			'type'      => 'function_call',
			'call_id'   => $id,
			'name'      => 'get_price',
			'arguments' => $arguments,
		);
		$text = static fn( $role, $type, $text ) => array(
			'role'    => $role,
			'content' => array(
				array(
					'type' => $type,
					'text' => $text,
				),
			),
		);
		$this->assertSame(
			array(
				$text( 'user', 'input_text', 'Hi' ),
				$this->get_thought( 'rs_1' ),
				$text( 'assistant', 'output_text', 'Ich schaue jetzt nach – für Tee.' ) + array( 'phase' => 'commentary' ),
				$call( 'call_1', '{"product":"tea"}' ),
				$this->get_thought( 'rs_2' ),
				$call( 'call_2', '{}' ),
				$text( 'assistant', 'output_text', 'Gleich fertig.' ),
				array(
					'type'    => 'function_call_output',
					'call_id' => 'call_1',
					'output'  => '{"price":6}',
				),
				array(
					'type'    => 'function_call_output',
					'call_id' => 'call_2',
					'output'  => '{"price":7}',
				),
				$text( 'user', 'input_text', 'Go on' ),
			),
			$this->sent['input']
		);
		$this->assertFalse( $this->sent['store'], 'The provider must not keep the content of the site.' );

		// Another model can not read the thoughts.
		$this->get_model( array( $this->get_end() ), null, 'other' )->generateTextResult( $next );
		$this->assertStringNotContainsString( 'secret-', wp_json_encode( $this->sent ) );
		$this->assertCount( 7, $this->sent['input'] );

		// Somebody has changed the text. It counts as it is now.
		$parts   = array_map( static fn( $part ) => null !== $part->getText() && ! $part->getChannel()->isThought() ? new MessagePart( 'Other' ) : $part, $answer->getParts() );
		$next[1] = new ModelMessage( $parts );
		$this->get_model( array( $this->get_end() ) )->generateTextResult( $next );
		$this->assertSame( 'Other', $this->sent['input'][1]['content'][0]['text'] );
	}

	public function test_summaries_of_thoughts_are_thoughts() {
		$events = array();
		foreach ( array( 'First I add.', 'Then I check.' ) as $index => $summary ) {
			$events[] = array(
				'type'          => 'response.reasoning_summary_part.added',
				'output_index'  => 0,
				'summary_index' => $index,
			);
			$events[] = array(
				'type'         => 'response.reasoning_summary_text.delta',
				'output_index' => 0,
				'delta'        => $summary,
			);
		}
		$events[] = $this->get_item_event( 0, $this->get_thought( 'rs_1' ) );
		$result   = $this->get_model( array_merge( $events, $this->get_message_events( 1, 'It is 5.' ), array( $this->get_end() ) ) )->generateTextResult( array( new UserMessage( array( new MessagePart( 'Hi' ) ) ) ) );
		$this->assertSame( 'It is 5.', $result->toText() );
		$this->assertSame( "First I add.\n\nThen I check.", $result->toMessage()->getParts()[0]->getText() );
	}

	/**
	 * @dataProvider data_broken
	 */
	public function test_an_answer_that_is_not_complete_is_an_error( string $exception, string $message, callable $get_events ) {
		$this->expectException( $exception );
		$this->expectExceptionMessage( $message );
		$this->get_model( Closure::bind( $get_events, $this, self::class )() )->generateTextResult( array( new UserMessage( array( new MessagePart( 'Hi' ) ) ) ) );
	}

	public function data_broken(): array {
		$limit = array( 'incomplete_details' => array( 'reason' => 'max_output_tokens' ) );
		return array(
			'the connection drops'           => array( ResponseException::class, 'ended before', fn() => $this->get_message_events( 0, 'Half of' ) ),
			'the provider fails'             => array( ResponseException::class, 'Something broke', fn() => array( $this->get_end( 'failed', array( 'error' => array( 'message' => 'Something broke' ) ) ) ) ),
			'an error event'                 => array(
				ResponseException::class,
				'Too many',
				fn() => array(
					array(
						'type'    => 'error',
						'message' => 'Too many',
					),
				),
			),
			'only thoughts until the end'    => array( TokenLimitReachedException::class, 'token limit', fn() => array( $this->get_item_event( 0, $this->get_thought( 'rs_1' ) ), $this->get_end( 'incomplete', $limit ) ) ),
			'a call without its second half' => array( TokenLimitReachedException::class, 'token limit', fn() => array( $this->get_item_event( 0, $this->get_call( 'call_1', '{"product":"t', 'incomplete' ) ), $this->get_end( 'incomplete', $limit ) ) ),
		);
	}

	public function test_a_text_at_the_limit_and_a_refusal_say_so() {
		$ask    = array( new UserMessage( array( new MessagePart( 'Hi' ) ) ) );
		$result = $this->get_model( array_merge( $this->get_message_events( 0, 'Half of' ), array( $this->get_end( 'incomplete' ) ) ) )->generateTextResult( $ask );
		$this->assertSame( 'Half of', $result->toText() );
		$this->assertTrue( $result->getCandidates()[0]->getFinishReason()->isLength() );

		$result = $this->get_model( array_merge( $this->get_message_events( 0, 'I can not do that.', null, 'response.refusal.delta' ), array( $this->get_end() ) ) )->generateTextResult( $ask );
		$this->assertTrue( $result->getCandidates()[0]->getFinishReason()->isContentFilter() );
	}

	public function test_the_settings_have_the_names_of_the_interface() {
		$schema = array(
			'type'                 => 'object',
			'additionalProperties' => false,
		);
		$config = new ModelConfig();
		$config->setSystemInstruction( 'Be nice' );
		$config->setMaxTokens( 50 );
		$config->setOutputMimeType( 'application/json' );
		$config->setOutputSchema( $schema );
		$config->setFunctionDeclarations( array( new FunctionDeclaration( 'get_price', 'Price', $schema ) ) );
		$config->setCustomOptions(
			array(
				'reasoning' => array( 'effort' => 'low' ),
				'store'     => true,
			)
		);
		$this->get_model( array( $this->get_end() ), $config )->generateTextResult( array( new UserMessage( array( new MessagePart( 'Hi' ) ) ) ) );
		unset( $this->sent['input'] );
		$this->assertSame(
			array(
				'model'             => 'model',
				'instructions'      => 'Be nice',
				'max_output_tokens' => 50,
				'text'              => array(
					'format' => array(
						'type'   => 'json_schema',
						'name'   => 'response_schema',
						'schema' => $schema,
						'strict' => true,
					),
				),
				'tools'             => array(
					array(
						'type'        => 'function',
						'name'        => 'get_price',
						'description' => 'Price',
						'parameters'  => $schema,
						'strict'      => false,
					),
				),
				'reasoning'         => array( 'effort' => 'low' ),
				'store'             => true,
				'stream'            => true,
			),
			$this->sent
		);
	}

	public function test_chat_completions_wrap_the_schema() {
		$get     = static function ( array $schema ) {
			$model  = new Responses_Test_Chat_Model( new ModelMetadata( 'model', 'Model', array( CapabilityEnum::textGeneration() ), array() ), new ProviderMetadata( 'provider', 'Provider', ProviderTypeEnum::cloud() ) );
			$config = new ModelConfig();
			$config->setOutputMimeType( 'application/json' );
			$config->setOutputSchema( $schema );
			$model->setConfig( $config );
			return $model->get_params()['response_format']['json_schema'];
		};
		$schema  = array(
			'type'                 => 'object',
			'properties'           => array( 'a' => array( 'type' => 'string' ) ),
			'required'             => array( 'a' ),
			'additionalProperties' => false,
		);
		$wrapped = array(
			'name'   => 'mine',
			'schema' => $schema,
		);
		$this->assertSame(
			array(
				'name'   => 'response_schema',
				'schema' => $schema,
				'strict' => true,
			),
			$get( $schema )
		);
		$this->assertSame( $wrapped, $get( $wrapped ) );

		// OpenAI refuses a schema like these when it is strict, also when the object is deeper in it.
		$optional = array( 'required' => array() ) + $schema;
		$this->assertFalse( $get( $optional )['strict'] );
		$this->assertFalse(
			$get(
				array(
					'type'  => 'array',
					'items' => $optional,
				)
			)['strict']
		);
		$this->assertFalse( $get( array( 'type' => 'object' ) )['strict'] );
	}

	/** Runs an answer of a model, and returns the result and the text that readers got. */
	private function run_model( $model, int $candidates = 1 ): array {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'no', 'timed out' ) );
		wp_register_run_type(
			'test/responses',
			array(
				'permission_callback' => '__return_true',
				'callback'            => function ( WP_Run $run ) use ( $model, $candidates ) {
					$prompt = ( new WP_AI_Client_Prompt_Builder( $this->createStub( ProviderRegistry::class ), 'Hi' ) )->using_model( $model );
					$result = wp_ai_client_generate_in_run( $run, 'answer', 1 === $candidates ? $prompt : $prompt->using_candidate_count( $candidates ) );
					return is_wp_error( $result ) ? $result : $result->toArray();
				},
			)
		);
		$run = wp_start_run( 'test/responses' );
		wp_work_on_run( $run );
		wp_unregister_run_type( 'test/responses' );
		$this->assertSame( 'completed', $run->state );
		$text = '';
		foreach ( $run->get_events() as $event ) {
			$text .= 'text' === $event['type'] ? $event['data']['text'] : '';
		}
		return array( GenerativeAiResult::fromArray( $run->result ), $text );
	}

	/** In a run, the thoughts and their order stay. */
	public function test_a_run_keeps_the_answer() {
		list( $result, $text ) = $this->run_model( $this->get_model( $this->get_mixed_events() ) );
		$expected              = $this->get_model( $this->get_mixed_events() )->generateTextResult( array( new UserMessage( array( new MessagePart( 'Hi' ) ) ) ) );
		$this->assertSame( $expected->toMessage()->toArray(), $result->toMessage()->toArray() );
		$this->assertSame( "Ich schaue jetzt nach – für Tee.\n\nGleich fertig.", $text );
	}

	/** A provider without a stream can make a candidate of each text of one answer. Readers get all of them. */
	public function test_readers_get_the_texts_of_all_candidates() {
		$provider   = new ProviderMetadata( 'provider', 'Provider', ProviderTypeEnum::cloud() );
		$metadata   = new ModelMetadata( 'model', 'Model', array( CapabilityEnum::textGeneration() ), array() );
		$candidates = array_map( static fn( $part ) => new Candidate( new ModelMessage( array( new MessagePart( $part ) ) ), FinishReasonEnum::stop() ), array( 'I look now.', new FunctionCall( 'call_1', 'get_price' ), 'Done.' ) );
		$result     = new GenerativeAiResult( 'id', $candidates, new TokenUsage( 1, 1, 2 ), $provider, $metadata );
		$get_model  = function () use ( $provider, $metadata, $result ) {
			$model         = new Responses_Test_Whole_Model( $metadata, $provider );
			$model->result = $result;
			return $model;
		};
		$this->assertSame( "I look now.\n\nDone.", $this->run_model( $get_model() )[1] );
		$this->assertSame( 'I look now.', $this->run_model( $get_model(), 3 )[1], 'These are alternatives.' );
	}
}
