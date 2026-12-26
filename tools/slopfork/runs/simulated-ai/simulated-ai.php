<?php
/**
 * Plugin Name: Simulated AI
 * Description: A provider for the AI client that needs no key, and a screen (Tools → Long answers) that shows how an answer survives a closed tab. Needs provider.mjs next to this file. Only for a test site.
 */

use WordPress\AiClient\AiClient;
use WordPress\AiClient\Common\Exception\InvalidArgumentException;
use WordPress\AiClient\Messages\Enums\ModalityEnum;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiProvider;
use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\DTO\ApiKeyRequestAuthentication;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\Http\Enums\RequestAuthenticationMethod;
use WordPress\AiClient\Providers\Http\Exception\ResponseException;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\DTO\SupportedOption;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\Enums\OptionEnum;
use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\ResumableTextGenerationModelInterface;
use WordPress\AiClient\Providers\OpenAiCompatibleImplementation\AbstractOpenAiCompatibleTextGenerationModel;
use WordPress\AiClient\Results\StreamedGenerativeAiResult;
use WordPress\AiClient\Results\ValueObjects\GenerativeAiResultChunk;

defined( 'SIMULATED_AI_URL' ) || define( 'SIMULATED_AI_URL', 'http://127.0.0.1:9890/v1' );

/**
 * A model whose answer is lost when the connection breaks.
 */
class Simulated_AI_Plain_Model extends AbstractOpenAiCompatibleTextGenerationModel {
	protected function createRequest( HttpMethodEnum $method, string $path, array $headers = array(), $data = null ): Request {
		return new Request( $method, Simulated_AI_Provider::url( $path ), $headers, $data, $this->getRequestOptions() );
	}
}

/**
 * A model that goes on in the background, like those of the large providers.
 */
class Simulated_AI_Long_Model extends Simulated_AI_Plain_Model implements ResumableTextGenerationModelInterface {
	public function streamResumableTextResult( array $prompt, ?array $position = null ): StreamedGenerativeAiResult {
		return new StreamedGenerativeAiResult( $this->follow( $prompt, $position ), $this->providerMetadata(), $this->metadata() );
	}

	private function follow( array $prompt, ?array $position ): Generator {
		$request = $position
			? $this->createRequest( HttpMethodEnum::GET(), "jobs/{$position['job']}", array(), array( 'after' => $position['after'] ) )
			: $this->createRequest( HttpMethodEnum::POST(), 'jobs', array( 'Content-Type' => 'application/json' ), $this->prepareGenerateTextParams( $prompt ) );
		$options = new RequestOptions();
		$options->setStream( true );
		$response = $this->getHttpTransporter()->send( $request, $options );
		$this->throwIfNotSuccessful( $response );

		foreach ( $this->getEventStreamParser()->parse( $response->getStream() ) as $event ) {
			if ( '[DONE]' === $event->getData() ) {
				return;
			}
			$data = json_decode( $event->getData(), true );
			if ( isset( $data['job'] ) ) {
				$position = array(
					'job'   => $data['job'],
					'after' => (int) $event->getId(),
				);
				yield new GenerativeAiResultChunk( null, null, array(), array(), $position );
				continue;
			}
			$position['after'] = (int) $event->getId();
			$chunk             = $this->parseStreamEvent( $data );
			yield new GenerativeAiResultChunk( $chunk->getId(), $chunk->getTokenUsage(), $chunk->getAdditionalData(), $chunk->getCandidateDeltas(), $position );
		}
		throw ResponseException::fromStreamError( 'Simulated', 'The connection broke.' );
	}

	public function cancelResumableText( array $position ): void {
		$this->getHttpTransporter()->send( $this->createRequest( HttpMethodEnum::POST(), "jobs/{$position['job']}/cancel" ) );
	}
}

class Simulated_AI_Provider extends AbstractApiProvider implements ProviderAvailabilityInterface, ModelMetadataDirectoryInterface {
	protected static function baseUrl(): string {
		return SIMULATED_AI_URL;
	}

	protected static function createModel( ModelMetadata $model, ProviderMetadata $provider ): ModelInterface {
		return 'simulated-long' === $model->getId() ? new Simulated_AI_Long_Model( $model, $provider ) : new Simulated_AI_Plain_Model( $model, $provider );
	}

	protected static function createProviderMetadata(): ProviderMetadata {
		return new ProviderMetadata( 'simulated', 'Simulated AI', ProviderTypeEnum::server(), null, RequestAuthenticationMethod::apiKey() );
	}

	protected static function createProviderAvailability(): ProviderAvailabilityInterface {
		return new self();
	}

	protected static function createModelMetadataDirectory(): ModelMetadataDirectoryInterface {
		return new self();
	}

	public function isConfigured(): bool {
		return true;
	}

	public function listModelMetadata(): array {
		$options = array(
			new SupportedOption( OptionEnum::systemInstruction() ),
			new SupportedOption( OptionEnum::customOptions() ),
			new SupportedOption( OptionEnum::functionDeclarations() ),
			new SupportedOption( OptionEnum::inputModalities(), array( array( ModalityEnum::text() ) ) ),
			new SupportedOption( OptionEnum::outputModalities(), array( array( ModalityEnum::text() ) ) ),
		);
		return array(
			new ModelMetadata( 'simulated-long', 'Goes on in the background', array( CapabilityEnum::textGeneration(), CapabilityEnum::chatHistory() ), $options ),
			new ModelMetadata( 'simulated-plain', 'Needs an open connection', array( CapabilityEnum::textGeneration(), CapabilityEnum::chatHistory() ), $options ),
		);
	}

	public function hasModelMetadata( string $id ): bool {
		return in_array( $id, array( 'simulated-long', 'simulated-plain' ), true );
	}

	public function getModelMetadata( string $id ): ModelMetadata {
		foreach ( $this->listModelMetadata() as $model ) {
			if ( $model->getId() === $id ) {
				return $model;
			}
		}
		throw new InvalidArgumentException( 'Unknown model.' );
	}
}

// The provider is on this computer, which the HTTP API does not allow by default.
add_filter( 'http_request_host_is_external', static fn( $is_external, $host ) => $is_external || wp_parse_url( SIMULATED_AI_URL, PHP_URL_HOST ) === $host, 10, 2 );
add_filter( 'http_allowed_safe_ports', static fn( $ports ) => array_merge( $ports, array( wp_parse_url( SIMULATED_AI_URL, PHP_URL_PORT ) ) ) );

function simulated_ai_get_prompt( array $input, ?array $messages = null ): WP_AI_Client_Prompt_Builder {
	$config = new ModelConfig();
	$config->setCustomOptions( array( 'simulated' => array_intersect_key( $input, array_flip( array( 'seconds', 'thinking', 'cut' ) ) ) ) );

	return wp_ai_client_prompt( $messages ?? $input['question'] )
		->using_model( AiClient::defaultRegistry()->getProviderModel( 'simulated', $input['model'], $config ) );
}

add_action(
	'init',
	static function () {
		$registry = AiClient::defaultRegistry();
		$registry->registerProvider( Simulated_AI_Provider::class );
		$registry->setProviderRequestAuthentication( 'simulated', new ApiKeyRequestAuthentication( 'none' ) );

		wp_register_run_type(
			'simulated-ai/answer',
			array(
				'label'               => 'Long answer',
				'show_in_rest'        => true,
				'is_request'          => true,
				'permission_callback' => static fn() => current_user_can( 'edit_posts' ),
				'callback'            => static function ( WP_Run $run ) {
					$result = wp_ai_client_generate_in_run( $run, 'answer', simulated_ai_get_prompt( $run->input ) );
					return is_wp_error( $result ) ? $result : array(
						'text'  => $result->toText(),
						'usage' => $result->getTokenUsage()->toArray(),
					);
				},
				'cancel_callback'     => static fn( WP_Run $run ) => wp_ai_client_cancel_in_run( $run, 'answer', simulated_ai_get_prompt( $run->input ) ),
			)
		);

		wp_register_run_type(
			'simulated-ai/agent',
			array(
				'label'               => 'Work on the site',
				'show_in_rest'        => true,
				'is_request'          => true,
				'permission_callback' => static fn() => current_user_can( 'edit_posts' ),
				'callback'            => static function ( WP_Run $run ) {
					$result = wp_ai_client_run_agent(
						$run,
						'agent',
						$run->input['question'],
						array( 'core/content-query', 'core/content-update', 'core/content-delete', 'core/person-ask' ),
						static fn( array $messages ) => simulated_ai_get_prompt( $run->input, $messages )
					);
					return is_wp_error( $result ) ? $result : array( 'text' => $result->toText() );
				},
				'cancel_callback'     => static fn( WP_Run $run ) => wp_ai_client_cancel_in_run( $run, 'agent', simulated_ai_get_prompt( $run->input ) ),
			)
		);
	},
	30
);

add_action(
	'admin_menu',
	static function () {
		$url = defined( 'SIMULATED_AI_ASSETS' ) ? SIMULATED_AI_ASSETS : plugins_url( '', __FILE__ );
		wp_register_script( 'simulated-ai', "$url/screen.js", array( 'wp-admin-app', 'wp-components', 'wp-element', 'wp-runs' ), filemtime( __DIR__ . '/screen.js' ), true );
		wp_register_style( 'simulated-ai', "$url/screen.css", array( 'wp-components' ), filemtime( __DIR__ . '/screen.css' ) );

		wp_register_admin_app_page(
			'long-answers',
			array(
				'parent'     => 'tools.php',
				'title'      => 'Long answers',
				'capability' => 'edit_posts',
				'script'     => 'simulated-ai',
				'data'       => static function () {
					$request = new WP_REST_Request( 'GET', '/wp/v2/runs' );
					$runs    = rest_do_request( $request )->get_data();
					return array( 'runs' => array_values( array_filter( $runs, static fn( $run ) => str_starts_with( $run['type'], 'simulated-ai/' ) ) ) );
				},
			)
		);
	}
);
