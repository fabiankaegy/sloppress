<?php

/**
 * Tests the connectors in the admin app.
 *
 * @group admin
 * @group connectors
 */
class Tests_Admin_WpAdminAppConnectors extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'options-connectors' );

		$registry = WP_Connector_Registry::get_instance();
		$registry->register(
			'test-mail',
			array(
				'name'           => 'Test mail',
				'description'    => 'Sends letters.',
				'type'           => 'mail',
				'authentication' => array(
					'method'       => 'api_key',
					'setting_name' => 'test_mail_key',
				),
			)
		);
		$registry->register(
			'test-site',
			array(
				'name'           => 'Test site',
				'description'    => 'Another site.',
				'type'           => 'content_source',
				'authentication' => array(
					'method'       => 'application_password',
					'setting_name' => 'test_site_credentials',
				),
			)
		);
		_wp_register_default_connector_settings();
	}

	public function tear_down() {
		foreach ( array( 'test-mail', 'test-site' ) as $id ) {
			WP_Connector_Registry::get_instance()->unregister( $id );
		}
		unregister_setting( 'connectors', 'test_mail_key' );
		unregister_setting( 'connectors', 'test_site_credentials' );
		parent::tear_down();
	}

	private function get_connector( $id ) {
		return array_column( wp_admin_app_get_connectors_screen()['connectors'], null, 'id' )[ $id ] ?? null;
	}

	/**
	 * @covers ::wp_admin_app_get_connectors_screen
	 */
	public function test_the_screen_has_the_connectors_of_php() {
		$connector = $this->get_connector( 'test-mail' );

		$this->assertSame( 'Test mail', $connector['name'] );
		$this->assertFalse( $connector['isConnected'] );
		$this->assertNull( $connector['plugin'] );
		$this->assertSame( 'install', $this->get_connector( 'anthropic' )['plugin']['state'] );
		$this->assertSame( 'ai-provider-for-anthropic', $this->get_connector( 'anthropic' )['plugin']['slug'] );
	}

	/**
	 * @covers ::wp_admin_app_save_connector
	 */
	public function test_a_key_is_saved_and_never_shown_again() {
		$this->assertNull( wp_admin_app_save_connector( 'test-mail', 'a-secret-key-1234' ) );

		$this->assertSame( 'a-secret-key-1234', get_option( 'test_mail_key' ) );
		$connector = $this->get_connector( 'test-mail' );
		$this->assertTrue( $connector['isConnected'] );
		$this->assertStringEndsWith( '1234', $connector['value'] );
		$this->assertStringNotContainsString( 'secret', wp_json_encode( wp_admin_app_get_connectors_screen() ) );

		$this->assertNull( wp_admin_app_save_connector( 'test-mail', '' ) );
		$this->assertFalse( $this->get_connector( 'test-mail' )['isConnected'] );
	}

	/**
	 * @covers ::wp_admin_app_save_connector
	 */
	public function test_an_application_password_is_saved_with_its_username() {
		$this->assertNull(
			wp_admin_app_save_connector(
				'test-site',
				array(
					'username' => 'ada',
					'password' => 'abcd efgh',
				)
			)
		);

		$this->assertSame( 'ada', $this->get_connector( 'test-site' )['value'] );
		$this->assertStringNotContainsString( 'abcd', wp_json_encode( wp_admin_app_get_connectors_screen() ) );

		$this->assertNull( wp_admin_app_save_connector( 'test-site', '' ) );
		$this->assertSame( '', get_option( 'test_site_credentials' )['password'] );
	}

	/**
	 * @covers ::wp_admin_app_save_connector
	 */
	public function test_a_key_that_the_service_refuses_is_an_error() {
		add_filter(
			'rest_post_dispatch',
			static function ( $response ) {
				$response->set_data( array( 'test_mail_key' => '' ) + $response->get_data() );
				return $response;
			}
		);
		$this->assertWPError( wp_admin_app_save_connector( 'test-mail', 'wrong' ) );
	}

	/**
	 * @dataProvider data_functions
	 */
	public function test_functions_check_the_user( $name, ...$args ) {
		wp_admin_app_register_connector_functions();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 'not_allowed', wp_admin_app_call_function( $name, $args )->get_error_code() );
	}

	public function data_functions() {
		return array(
			array( 'connectors/save', 'test-mail', 'key' ),
		);
	}

	/**
	 * @covers ::wp_admin_app_get_mcp_settings
	 * @covers ::wp_admin_app_turn_on_connected_apps
	 */
	public function test_one_option_decides_whether_apps_may_connect() {
		$this->assertFalse( wp_admin_app_get_mcp_settings()['isOn'] );
		wp_admin_app_turn_on_connected_apps( true );
		$this->assertTrue( wp_admin_app_get_mcp_settings()['isOn'] );
		$this->assertTrue( wp_is_mcp_enabled() );
		wp_admin_app_turn_on_connected_apps( false );
		$this->assertFalse( wp_is_mcp_enabled() );
	}
}
