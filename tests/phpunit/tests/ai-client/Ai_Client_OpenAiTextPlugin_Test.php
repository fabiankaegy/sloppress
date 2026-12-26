<?php

use Slopfork\OpenAiText\Provider;
use WordPress\AiClient\AiClient;
use WordPress\AiClient\Providers\AbstractProvider;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiProvider;
use WordPress\AiClient\Providers\ApiBasedImplementation\ListModelsApiBasedProviderAvailability;
use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\Enums\RequestAuthenticationMethod;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;

/**
 * Tests the plugin in tools/slopfork/openai-text, alone and next to another one for OpenAI.
 *
 * @group ai-client
 * @group connectors
 */
class Ai_Client_OpenAiTextPlugin_Test extends WP_UnitTestCase {

	const NAMES = array( 'gpt-live-1.2', 'gpt-6.3-astra', 'gpt-6.1-terra-healthcare', 'gpt-6.2-sol', 'gpt-image-2.6-flare', 'gpt-6-luna', 'gpt-6.1-terra', 'gpt-5.6-terra', 'gpt-realtime-2.1-mini', 'chat-latest', 'gpt-5.4-mini-2026-03-17', 'gpt-5.4-mini', 'gpt-5.4', 'gpt-5.4-pro', 'gpt-audio-1.5', 'gpt-5-search-api', 'gpt-4.1', 'gpt-4o', 'tts-1' );

	private ReflectionProperty $default;

	private $before;

	/** The keys of the requests. */
	private array $keys = array();

	private WP_Connector_Registry $connectors;

	public function set_up() {
		parent::set_up();
		require_once dirname( ABSPATH ) . '/tools/slopfork/openai-text/openai-text.php';

		// The providers are for the whole process, and other tests must not find this one.
		$this->default = new ReflectionProperty( AiClient::class, 'defaultRegistry' );
		$this->before  = $this->default->getValue();
		$this->default->setValue( null, null );
		// A provider keeps its key and its models in there.
		foreach ( array( 'availabilityCache', 'modelMetadataDirectoryCache' ) as $name ) {
			$cache = new ReflectionProperty( AbstractProvider::class, $name );
			$cache->setValue( null, array_diff_key( $cache->getValue(), array( Provider::class => true ) ) );
		}
		$this->connectors = WP_Connector_Registry::get_instance();

		add_filter(
			'pre_http_request',
			function ( $response, $args, $url ) {
				$this->assertSame( 'https://api.openai.com/v1/models', $url );
				$this->keys[] = $args['headers']['Authorization'] ?? $args['headers']['authorization'] ?? '';
				$is_right     = str_ends_with( end( $this->keys ), 'right' );
				return array(
					'headers'  => array(),
					'cookies'  => array(),
					'filename' => null,
					'response' => array(
						'code'    => $is_right ? 200 : 401,
						'message' => '',
					),
					'body'     => wp_json_encode( $is_right ? array( 'data' => array_map( static fn( $id ) => array( 'id' => $id ), self::NAMES ) ) : array( 'error' => array( 'message' => 'Wrong key' ) ) ),
				);
			},
			10,
			3
		);
	}

	public function tear_down() {
		$this->default->setValue( null, $this->before );
		( new ReflectionProperty( WP_Connector_Registry::class, 'instance' ) )->setValue( null, $this->connectors );
		parent::tear_down();
	}

	/** What `init` does, with or without another plugin for OpenAI. */
	private function start( bool $has_other, string $key = 'right' ): void {
		update_option( 'connectors_ai_openai_api_key', $key );
		Slopfork\OpenAiText\register_provider();
		if ( $has_other ) {
			$other = new class() extends AbstractApiProvider {
				protected static function baseUrl(): string {
					return 'https://api.openai.com/v1';
				}
				protected static function createModel( ModelMetadata $model, ProviderMetadata $provider ): ModelInterface {
					throw new RuntimeException( 'Not in this test.' );
				}
				protected static function createProviderMetadata(): ProviderMetadata {
					return new ProviderMetadata( 'openai', 'OpenAI', ProviderTypeEnum::cloud(), null, RequestAuthenticationMethod::apiKey() );
				}
				protected static function createProviderAvailability(): ProviderAvailabilityInterface {
					return new ListModelsApiBasedProviderAvailability( static::modelMetadataDirectory() );
				}
				protected static function createModelMetadataDirectory(): ModelMetadataDirectoryInterface {
					return new Slopfork\OpenAiText\Models();
				}
			};
			AiClient::defaultRegistry()->registerProvider( get_class( $other ) );
		}
		add_action( 'wp_connectors_init', 'Slopfork\OpenAiText\share_key_field' );
		$GLOBALS['wp_current_filter'][] = 'init';
		_wp_connectors_init();
		array_pop( $GLOBALS['wp_current_filter'] );
		_wp_connectors_pass_default_keys_to_ai_client();
		Slopfork\OpenAiText\set_key();
	}

	public function test_it_only_has_models_for_text_and_the_first_one_is_of_a_middle_size() {
		$this->start( false );
		$ids = array_map( static fn( $model ) => $model->getId(), Provider::modelMetadataDirectory()->listModelMetadata() );
		$this->assertSame( array( 'gpt-6.1-terra', 'gpt-5.6-terra', 'gpt-5.4', 'gpt-4.1', 'gpt-6.2-sol', 'gpt-6-luna', 'gpt-5.4-mini', 'gpt-6.3-astra', 'gpt-5.4-mini-2026-03-17' ), $ids );

		$this->assertSame( 'gpt-6.1-terra', wp_ai_client_prompt( 'Hi' )->get_text_generation_model()->metadata()->getId() );
		$this->assertSame( 'gpt-4.1', wp_ai_client_prompt( 'Hi' )->using_temperature( 0.5 )->get_text_generation_model()->metadata()->getId(), 'Models that think have no temperature.' );
	}

	/**
	 * WordPress deletes a new key when one of the connectors with its field does not know it.
	 *
	 * @dataProvider data_plugins
	 */
	public function test_the_field_for_the_key_belongs_to_one_card( bool $has_other, string $id ) {
		$this->start( $has_other );
		$cards = array_filter( wp_get_connectors(), static fn( $connector ) => 'connectors_ai_openai_api_key' === ( $connector['authentication']['setting_name'] ?? '' ) );
		$this->assertSame( array( $id ), array_keys( $cards ) );
		$this->assertSame( array( 'OPENAI_API_KEY', true ), array( $cards[ $id ]['authentication']['env_var_name'], $cards[ $id ]['plugin']['is_active']() ) );
		$this->assertArrayNotHasKey( 'connectors_ai_openai_text_api_key', array_column( array_column( wp_get_connectors(), 'authentication' ), null, 'setting_name' ) );

		$this->assertTrue( AiClient::defaultRegistry()->isProviderConfigured( 'openai-text' ) );
		$this->assertSame( 'openai-text', wp_ai_client_prompt( 'Hi' )->get_text_generation_model()->providerMetadata()->getId() );
		$this->assertTrue( _wp_connectors_is_ai_api_key_valid( 'right', $id ) );
	}

	public function data_plugins(): array {
		return array(
			'alone'               => array( false, 'openai-text' ),
			'next to another one' => array( true, 'openai' ),
		);
	}

	public function test_a_wrong_key_is_not_a_connection() {
		$this->start( false, 'wrong' );
		$this->assertSame( array( false, 'Bearer wrong' ), array( AiClient::defaultRegistry()->isProviderConfigured( 'openai-text' ), $this->keys[0] ) );
	}

	/** As for other connectors, the environment counts before the field. */
	public function test_the_key_can_come_from_the_environment() {
		$before = getenv( 'OPENAI_API_KEY' );
		putenv( 'OPENAI_API_KEY=right' );
		try {
			$this->start( false, 'wrong' );
			$this->assertTrue( AiClient::defaultRegistry()->isProviderConfigured( 'openai-text' ) );
			$this->assertSame( 'Bearer right', $this->keys[0] );
		} finally {
			putenv( false === $before ? 'OPENAI_API_KEY' : "OPENAI_API_KEY=$before" );
		}
	}
}
