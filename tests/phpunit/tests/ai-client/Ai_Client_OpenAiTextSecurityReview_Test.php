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
class Ai_Client_OpenAiTextSecurityReview_Test extends WP_UnitTestCase {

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

	private function fields(): array {
		return array_keys( array_filter( wp_get_connectors(), static fn( $connector ) => 'connectors_ai_openai_api_key' === ( $connector['authentication']['setting_name'] ?? '' ) ) );
	}

	/** A1: a site hides the card for OpenAI, and the other plugin is there. Then nobody could enter or remove the key. */
	public function test_a1_the_card_of_the_other_plugin_is_gone() {
		add_action( 'wp_connectors_init', static fn( $registry ) => $registry->unregister( 'openai' ), 5 );
		$this->start( true );
		$this->assertCount( 1, $this->fields() );
	}

	/** The site hides it after this plugin. That is its choice, and the key still only goes to OpenAI. */
	public function test_ok_hidden_later() {
		add_action( 'wp_connectors_init', static fn( $registry ) => $registry->unregister( 'openai' ), 50 );
		$this->start( true );
		$this->assertCount( 0, $this->fields() );
	}

	/** Good: the key stays when the other plugin comes and goes, and there is always one field. */
	public function test_ok_the_other_plugin_comes_and_goes() {
		foreach ( array( false, true, false ) as $has_other ) {
			$this->default->setValue( null, null );
			remove_all_actions( 'wp_connectors_init' );
			$this->start( $has_other );
			$this->assertSame( array( $has_other ? 'openai' : 'openai-text' ), $this->fields() );
			$this->assertSame( 'right', get_option( 'connectors_ai_openai_api_key' ) );
			$this->assertTrue( AiClient::defaultRegistry()->isProviderConfigured( 'openai-text' ) );
		}
	}

	/** Good: no key, or something that is no text, is no key and no error. */
	public function test_ok_no_key() {
		foreach ( array( '', '0', array( 'x' ) ) as $key ) {
			$this->keys = array();
			$this->default->setValue( null, null );
			remove_all_actions( 'wp_connectors_init' );
			update_option( 'connectors_ai_openai_api_key', '' );
			add_filter( 'pre_option_connectors_ai_openai_api_key', $filter = static fn() => $key );
			Provider::modelMetadataDirectory()->invalidateCaches();
			$this->start( false, '' );
			$this->assertFalse( AiClient::defaultRegistry()->isProviderConfigured( 'openai-text' ), wp_json_encode( array( $key, $this->keys ) ) );
			remove_filter( 'pre_option_connectors_ai_openai_api_key', $filter );
		}
	}

	/** Good: only names for text get through, also with something strange in them. */
	public function test_ok_strange_names() {
		foreach ( array( "gpt-5\n", 'gpt-5/../x', 'GPT-5', 'gpt-5-terra-2026-01-01-x', ' gpt-5' ) as $name ) {
			$pattern = ( new ReflectionClassConstant( 'Slopfork\\OpenAiText\\Models', 'NAMES' ) )->getValue();
			$this->assertSame( "gpt-5\n" === $name ? 1 : 0, preg_match( $pattern, $name ), wp_json_encode( $name ) );
		}
	}

	/** A2: the list of models is in the cache for a day, also when the key changes. Then a wrong key counts as right. */
	public function test_a2_a_wrong_key_after_a_right_one() {
		Provider::modelMetadataDirectory()->invalidateCaches();
		$this->start( false, 'right' );
		$this->assertTrue( _wp_connectors_is_ai_api_key_valid( 'right', 'openai-text' ) );
		$this->assertFalse( _wp_connectors_is_ai_api_key_valid( 'wrong', 'openai-text' ) );
	}
}
