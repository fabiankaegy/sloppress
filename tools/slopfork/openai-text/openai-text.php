<?php
/**
 * Plugin Name: OpenAI text
 * Description: Text models of OpenAI that think, write live and use abilities in the same answer. It uses the key of the connector for OpenAI, and works next to the plugin "AI Provider for OpenAI".
 * Version: 0.1.0
 * License: GPL-2.0-or-later
 * Requires PHP: 8.4
 *
 * It only has what is special about OpenAI: the address, the key, and what its models can do. The rest is in the class of
 * WordPress for the Responses interface.
 */

namespace Slopfork\OpenAiText;

use WordPress\AiClient\AiClient;
use WordPress\AiClient\Messages\Enums\ModalityEnum;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiProvider;
use WordPress\AiClient\Providers\ApiBasedImplementation\ListModelsApiBasedProviderAvailability;
use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\DTO\ApiKeyRequestAuthentication;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\Http\Enums\RequestAuthenticationMethod;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\DTO\SupportedOption;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\Enums\OptionEnum;
use WordPress\AiClient\Providers\OpenAiCompatibleImplementation\AbstractOpenAiCompatibleModelMetadataDirectory;
use WordPress\AiClient\Providers\OpenAiCompatibleImplementation\AbstractOpenAiCompatibleResponsesTextGenerationModel;

if ( ! defined( 'ABSPATH' ) || ! class_exists( AbstractOpenAiCompatibleResponsesTextGenerationModel::class ) ) {
	return;
}

const ID = 'openai-text';

// The names that WordPress gives to the key of OpenAI.
const KEY_OPTION   = 'connectors_ai_openai_api_key';
const KEY_CONSTANT = 'OPENAI_API_KEY';

/**
 * A model.
 */
class Model extends AbstractOpenAiCompatibleResponsesTextGenerationModel {
	protected function createRequest( HttpMethodEnum $method, string $path, array $headers = array(), $data = null ): Request {
		return new Request( $method, Provider::url( $path ), $headers, $data, $this->getRequestOptions() );
	}
}

/**
 * The models that the key can use. OpenAI only says their names, so the names decide what they can do.
 */
class Models extends AbstractOpenAiCompatibleModelMetadataDirectory {

	/**
	 * The names of models for text, with their version, their size and maybe a date. Everything else is for something
	 * else, such as `gpt-live-1` or `gpt-image-2`, or only for some customers.
	 */
	private const NAMES = '/^gpt-(4\.1|[5-9](?:\.\d+)?)(?:-(luna|terra|sol|astra|mini|nano))?(-\d{4}-\d\d-\d\d)?$/';

	/**
	 * Who names no model gets the first one: the newest one of a middle size, which is not the most expensive one.
	 */
	private const SIZES = array( 'terra', '', 'sol', 'luna', 'mini', 'nano', 'astra' );

	protected function createRequest( HttpMethodEnum $method, string $path, array $headers = array(), $data = null ): Request {
		return new Request( $method, Provider::url( $path ), $headers, $data );
	}

	protected function parseResponseToModelMetadataList( Response $response ): array {
		$models = array();
		foreach ( $response->getData()['data'] ?? array() as $model ) {
			if ( preg_match( self::NAMES, $model['id'] ?? '', $parts ) ) {
				$models[ $model['id'] ] = array( isset( $parts[3] ), array_search( $parts[2] ?? '', self::SIZES, true ), -(float) $parts[1] );
			}
		}
		asort( $models );

		return array_map( array( $this, 'describe' ), array_keys( $models ) );
	}

	private function describe( string $id ): ModelMetadata {
		$text    = ModalityEnum::text();
		$image   = ModalityEnum::image();
		$file    = ModalityEnum::document();
		$options = array(
			new SupportedOption( OptionEnum::systemInstruction() ),
			new SupportedOption( OptionEnum::maxTokens() ),
			new SupportedOption( OptionEnum::outputMimeType(), array( 'text/plain', 'application/json' ) ),
			new SupportedOption( OptionEnum::outputSchema() ),
			new SupportedOption( OptionEnum::functionDeclarations() ),
			new SupportedOption( OptionEnum::webSearch() ),
			new SupportedOption( OptionEnum::customOptions() ),
			new SupportedOption( OptionEnum::inputModalities(), array( array( $text ), array( $text, $image ), array( $text, $file ), array( $text, $image, $file ) ) ),
			new SupportedOption( OptionEnum::outputModalities(), array( array( $text ) ) ),
		);
		// Models that think refuse these.
		if ( str_starts_with( $id, 'gpt-4' ) ) {
			$options[] = new SupportedOption( OptionEnum::temperature() );
			$options[] = new SupportedOption( OptionEnum::topP() );
		}
		return new ModelMetadata( $id, $id, array( CapabilityEnum::textGeneration(), CapabilityEnum::chatHistory() ), $options );
	}
}

/**
 * The provider.
 */
class Provider extends AbstractApiProvider {
	protected static function baseUrl(): string {
		return 'https://api.openai.com/v1';
	}

	protected static function createModel( ModelMetadata $model, ProviderMetadata $provider ): ModelInterface {
		return new Model( $model, $provider );
	}

	protected static function createProviderMetadata(): ProviderMetadata {
		return new ProviderMetadata( ID, 'OpenAI text', ProviderTypeEnum::cloud(), 'https://platform.openai.com/api-keys', RequestAuthenticationMethod::apiKey(), 'Text that arrives live, from models that think and use abilities.' );
	}

	protected static function createProviderAvailability(): ProviderAvailabilityInterface {
		return new ListModelsApiBasedProviderAvailability( static::modelMetadataDirectory() );
	}

	protected static function createModelMetadataDirectory(): ModelMetadataDirectoryInterface {
		return new Models();
	}
}

/**
 * Registers the provider before the one of the other plugin, so that a prompt without a provider gets this one for text.
 * Images and speech still go to the other one.
 */
function register_provider(): void {
	AiClient::defaultRegistry()->registerProvider( Provider::class );
}
add_action( 'init', __NAMESPACE__ . '\\register_provider', 4 );

/**
 * Leaves one card for OpenAI on the screen for connectors, with the field for the key that is there already.
 *
 * WordPress checks a new key once for each connector that has its field, and deletes it when one of them does not know it.
 * So the field can only belong to one of them.
 */
function share_key_field( \WP_Connector_Registry $registry ): void {
	if ( ! $registry->is_registered( ID ) ) {
		return;
	}
	$mine = $registry->unregister( ID );
	if ( $registry->is_registered( 'openai' ) ) {
		if ( AiClient::defaultRegistry()->hasProvider( 'openai' ) ) {
			// The card of the other plugin has the key for both.
			return;
		}
		$registry->unregister( 'openai' );
	}
	$mine['authentication'] = array(
		'setting_name'  => KEY_OPTION,
		'constant_name' => KEY_CONSTANT,
		'env_var_name'  => KEY_CONSTANT,
	) + $mine['authentication'];
	$mine['plugin']['file'] = plugin_basename( __FILE__ );
	$registry->register( ID, $mine );
}
add_action( 'wp_connectors_init', __NAMESPACE__ . '\\share_key_field' );

/**
 * Gives the provider the key, from the same places and in the same order as WordPress does it for others.
 */
function set_key(): void {
	$key = getenv( KEY_CONSTANT );
	if ( ! $key && defined( KEY_CONSTANT ) ) {
		$key = constant( KEY_CONSTANT );
	}
	$key = $key ? $key : get_option( KEY_OPTION, '' );
	if ( $key && is_string( $key ) ) {
		AiClient::defaultRegistry()->setProviderRequestAuthentication( ID, new ApiKeyRequestAuthentication( $key ) );
	}
}
add_action( 'init', __NAMESPACE__ . '\\set_key', 21 );
