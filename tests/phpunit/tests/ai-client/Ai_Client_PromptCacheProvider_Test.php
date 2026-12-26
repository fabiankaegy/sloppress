<?php

use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\ModelMessage;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\DTO\ProviderModelsMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\DTO\ModelRequirements;
use WordPress\AiClient\Providers\Models\DTO\SupportedOption;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\Enums\OptionEnum;
use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\TextGenerationModelInterface;
use WordPress\AiClient\Providers\ProviderRegistry;
use WordPress\AiClient\Results\DTO\Candidate;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AiClient\Results\DTO\TokenUsage;
use WordPress\AiClient\Results\Enums\FinishReasonEnum;

/**
 * A model that says whether it supports custom options.
 */
class Prompt_Cache_Provider_Test_Model implements ModelInterface, TextGenerationModelInterface {
	public ModelConfig $config;
	public array $got = array();

	public function __construct( public string $provider, private bool $has_custom ) {
		$this->config = new ModelConfig();
	}

	public function metadata(): ModelMetadata {
		$names = array_merge( array( 'inputModalities', 'outputModalities' ), $this->has_custom ? array( 'customOptions' ) : array() );
		return new ModelMetadata( "model-{$this->provider}", 'Model', array( CapabilityEnum::textGeneration() ), array_map( static fn( $name ) => new SupportedOption( OptionEnum::from( $name ) ), $names ) );
	}

	public function providerMetadata(): ProviderMetadata {
		return new ProviderMetadata( $this->provider, $this->provider, ProviderTypeEnum::cloud() );
	}

	public function setConfig( ModelConfig $config ): void {
		$this->config = $config;
	}

	public function getConfig(): ModelConfig {
		return $this->config;
	}

	public function generateTextResult( array $prompt ): GenerativeAiResult {
		$this->got[] = $this->config->getCustomOptions();
		return new GenerativeAiResult( 'id', array( new Candidate( new ModelMessage( array( new MessagePart( 'Hi' ) ) ), FinishReasonEnum::stop() ) ), new TokenUsage( 1, 1, 2 ), $this->providerMetadata(), $this->metadata() );
	}
}

/**
 * Tests that a prompt goes to the same provider with and without the options to keep it.
 *
 * @group ai-client
 *
 * @covers WP_AI_Client_Prompt_Builder::will_be_continued
 */
class Ai_Client_PromptCacheProvider_Test extends WP_UnitTestCase {

	private function get_prompt( Prompt_Cache_Provider_Test_Model ...$models ): WP_AI_Client_Prompt_Builder {
		$registry = $this->createStub( ProviderRegistry::class );
		$registry->method( 'findModelsMetadataForSupport' )->willReturnCallback(
			static function ( ModelRequirements $requirements ) use ( $models ) {
				$found = array();
				foreach ( $models as $model ) {
					if ( $requirements->areMetBy( $model->metadata() ) ) {
						$found[] = new ProviderModelsMetadata( $model->providerMetadata(), array( $model->metadata() ) );
					}
				}
				return $found;
			}
		);
		$registry->method( 'getProviderModel' )->willReturnCallback(
			static function ( $provider, $id, $config ) use ( $models ) {
				foreach ( $models as $model ) {
					if ( $model->metadata()->getId() === $id ) {
						$model->setConfig( $config );
						return $model;
					}
				}
			}
		);
		return new WP_AI_Client_Prompt_Builder( $registry, 'Something private' );
	}

	/** The options are for one provider. The text must not go to another one because of them. */
	public function test_the_options_do_not_change_the_provider() {
		add_filter( 'wp_ai_client_cache_options', static fn( $options, $model, $provider ) => 'first' === $provider->getId() ? array( 'keep' => true ) : $options, 10, 3 );
		foreach ( array( false, true ) as $has_custom ) {
			$first  = new Prompt_Cache_Provider_Test_Model( 'first', $has_custom );
			$second = new Prompt_Cache_Provider_Test_Model( 'second', true );
			$this->assertSame( 'first', $this->get_prompt( $first, $second )->get_text_generation_model()->provider, 'The test itself' );
			$this->get_prompt( $first, $second )->will_be_continued()->generate_text_result();
			$this->assertSame( array( 1, 0 ), array( count( $first->got ), count( $second->got ) ), $has_custom ? 'It supports them.' : 'It does not say that it supports them.' );
		}
	}

	/** With only one provider, a prompt must not fail because of them. */
	public function test_the_options_do_not_make_a_prompt_fail() {
		add_filter( 'wp_ai_client_cache_options', static fn() => array( 'keep' => true ) );
		$only = new Prompt_Cache_Provider_Test_Model( 'first', false );
		$this->assertNotWPError( $this->get_prompt( $only )->will_be_continued()->generate_text_result() );
	}
}
