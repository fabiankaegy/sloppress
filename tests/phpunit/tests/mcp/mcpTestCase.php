<?php

/**
 * What the tests of the MCP server share: the abilities of WordPress, and requests as an app sends them.
 */
abstract class WP_MCP_TestCase extends WP_UnitTestCase {

	const TASKS  = 'io.modelcontextprotocol/tasks';
	const SKILLS = 'io.modelcontextprotocol/skills';
	const VIEWS  = 'io.modelcontextprotocol/ui';

	/**
	 * The capabilities that the app has.
	 *
	 * @var array
	 */
	protected $capabilities = array();

	public static function set_up_before_class() {
		parent::set_up_before_class();
		remove_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
		remove_action( 'wp_abilities_api_init', '_unhook_core_abilities_registration', 1 );
		add_action( 'wp_abilities_api_categories_init', 'wp_register_core_ability_categories' );
		add_action( 'wp_abilities_api_init', 'wp_register_core_abilities' );
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
	}

	public static function tear_down_after_class() {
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
		update_option( 'connected_apps_enabled', 1 );
		$this->start_server();
	}

	public function tear_down() {
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	protected function start_server() {
		$GLOBALS['wp_rest_server'] = null;
		rest_get_server();
	}

	protected function log_in( $role ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	/**
	 * Registers an ability for one test.
	 *
	 * @param string   $name     The name.
	 * @param callable $callback What it does.
	 * @param array    $args     Optional. Other arguments.
	 */
	protected function register( $name, $callback, $args = array() ) {
		global $wp_current_filter;
		$wp_current_filter[] = 'wp_abilities_api_init';
		wp_register_ability(
			$name,
			$args + array(
				'label'               => $name,
				'description'         => 'For a test.',
				'category'            => 'site',
				'execute_callback'    => $callback,
				'permission_callback' => '__return_true',
				'meta'                => array(
					'public'      => true,
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
					),
				),
			)
		);
		array_pop( $wp_current_filter );
	}

	/**
	 * Sends a request in the current version of the protocol.
	 *
	 * @param string $method  The method.
	 * @param array  $params  Optional. The parameters.
	 * @param array  $headers Optional. Headers that are different.
	 * @return WP_REST_Response The response.
	 */
	protected function send( $method, $params = array(), $headers = array() ) {
		$params['_meta'] = array(
			'io.modelcontextprotocol/protocolVersion'    => '2026-07-28',
			'io.modelcontextprotocol/clientCapabilities' => $this->capabilities,
		);
		return $this->post(
			array(
				'jsonrpc' => '2.0',
				'id'      => 1,
				'method'  => $method,
				'params'  => $params,
			),
			$headers + array(
				'MCP-Protocol-Version' => '2026-07-28',
				'Mcp-Method'           => $method,
				'Mcp-Name'             => $params['name'] ?? $params['uri'] ?? $params['taskId'] ?? null,
			)
		);
	}

	protected function post( $message, $headers = array(), $query = array() ) {
		$request = new WP_REST_Request( 'POST', '/wp/v2/mcp' );
		$request->set_header( 'Content-Type', 'application/json' );
		foreach ( array_filter( $headers ) as $name => $value ) {
			$request->set_header( $name, $value );
		}
		$request->set_query_params( $query );
		$request->set_body( is_string( $message ) ? $message : wp_json_encode( $message ) );
		return rest_do_request( $request );
	}

	protected function get_result( $method, $params = array() ) {
		$data = $this->send( $method, $params )->get_data();
		$this->assertArrayNotHasKey( 'error', $data, wp_json_encode( $data['error'] ?? '' ) );
		return json_decode( wp_json_encode( $data['result'] ), true );
	}

	protected function call( $name, $arguments = array(), $params = array() ) {
		return $this->get_result(
			'tools/call',
			array(
				'name'      => $name,
				'arguments' => $arguments,
			) + $params
		);
	}

	protected function get_tool_names() {
		return array_column( $this->get_result( 'tools/list' )['tools'], 'name' );
	}
}
