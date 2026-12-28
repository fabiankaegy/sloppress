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
	 * @covers ::_wp_connectors_note_changed_key
	 * @covers ::_wp_connectors_note_key
	 */
	public function test_the_screen_knows_who_entered_a_key() {
		wp_update_user(
			array(
				'ID'           => get_current_user_id(),
				'display_name' => 'Ada',
			)
		);
		wp_admin_app_save_connector( 'test-mail', 'a-secret-key-1234' );
		$connector = $this->get_connector( 'test-mail' );
		$this->assertSame( 'Ada', $connector['person']['name'] );
		$this->assertSame( wp_date( get_option( 'date_format' ) ), $connector['connected'] );
		$this->assertStringNotContainsString( 'secret', wp_json_encode( get_option( 'connector_notes' ) ) );

		// In any way that WordPress saves it.
		wp_set_current_user( 0 );
		update_option( 'test_mail_key', 'another-key' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$connector = $this->get_connector( 'test-mail' );
		$this->assertNull( $connector['person'] );
		$this->assertNotSame( '', $connector['connected'] );

		wp_admin_app_save_connector( 'test-mail', '' );
		$this->assertSame( array(), get_option( 'connector_notes' ) );
	}

	/**
	 * @covers ::_wp_connectors_get_note
	 */
	public function test_nobody_is_named_for_a_key_that_was_not_noted() {
		global $wpdb;

		wp_admin_app_save_connector( 'test-mail', 'a-secret-key-1234' );
		// Such as with an import of the database.
		$wpdb->update( $wpdb->options, array( 'option_value' => 'another-key' ), array( 'option_name' => 'test_mail_key' ) );
		wp_cache_flush();
		$connector = $this->get_connector( 'test-mail' );
		$this->assertTrue( $connector['isConnected'] );
		$this->assertSame( array( null, '', '' ), array( $connector['person'], $connector['connected'], $connector['failed'] ) );
	}

	/**
	 * @covers ::_wp_connectors_get_note
	 */
	public function test_a_key_that_does_not_work_has_the_time_when_that_was_noticed() {
		wp_admin_app_save_connector( 'test-mail', 'a-secret-key-1234' );
		$this->assertArrayNotHasKey( 'failed', _wp_connectors_get_note( 'test_mail_key', true ) );
		$failed                           = _wp_connectors_get_note( 'test_mail_key', false )['failed'];
		$notes                            = get_option( 'connector_notes' );
		$notes['test_mail_key']['failed'] = $failed - DAY_IN_SECONDS;
		update_option( 'connector_notes', $notes );
		$note = _wp_connectors_get_note( 'test_mail_key', false );
		$this->assertSame( $failed - DAY_IN_SECONDS, $note['failed'], 'The first time counts.' );
		$this->assertSame( get_current_user_id(), $note['user'] );
		$this->assertArrayNotHasKey( 'failed', _wp_connectors_get_note( 'test_mail_key', true ) );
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
			array( 'connectors/save-app', 'test-mail', 'app', 'secret' ),
			array( 'connectors/check', array( 'test-mail' ) ),
			array( 'connectors/choose', 'test/briefs', 'test-mail' ),
			array( 'connectors/turn-on-apps', true ),
		);
	}

	/**
	 * @covers ::wp_admin_app_get_service_connectors
	 * @covers ::wp_admin_app_get_connector_uses
	 * @covers ::wp_admin_app_save_connector
	 */
	public function test_services_say_if_they_answered_and_what_they_are_for() {
		$is_down = true;
		WP_Connector_Registry::get_instance()->register(
			'test-pages',
			array(
				'name'           => 'Test pages',
				'type'           => 'service',
				'api'            => 'https://api.pages.example/',
				'authentication' => array(
					'method' => 'api_key',
					'label'  => 'Secret',
				),
				'test'           => static function () use ( &$is_down ) {
					return $is_down ? new WP_Error( 'connector_failed', 'Down.' ) : 'Ana';
				},
				'provides'       => array( 'core/document-query' => '__return_empty_array' ),
			)
		);
		wp_register_connector_use(
			'test/briefs',
			array(
				'label' => 'Briefs',
				'needs' => array( 'core/document-query' ),
			)
		);
		$get_use = static fn() => array_column( wp_admin_app_get_connector_uses(), null, 'name' )['test/briefs'];

		$this->assertSame( 'none', $get_use()['problem'] );
		$this->assertFalse( $get_use()['asksPerson'] );
		$this->assertSame( 'unchecked', wp_admin_app_save_connector( 'test-pages', 'a-secret-key' ) );
		$connector = $this->get_connector( 'test-pages' );
		$this->assertFalse( $connector['isConnected'] );
		$this->assertSame( 'unchecked', $connector['service']['state'] );

		$is_down = false;
		wp_admin_app_check_connectors( array( 'test-pages', 'nothing', 1 ) );
		$connector = $this->get_connector( 'test-pages' );
		$this->assertTrue( $connector['isConnected'] );
		$this->assertSame( 'Ana', $connector['service']['account'] );
		$this->assertCount( 2, $connector['service']['warnings'] );
		$this->assertSame( 'test-pages', $get_use()['connector'] );
		$this->assertStringNotContainsString( 'a-secret-key', wp_json_encode( wp_admin_app_get_connectors_screen() ) );
		$this->assertWPError( wp_admin_app_choose_connector( 'test/briefs', 'test-mail' ) );
		$this->assertNull( wp_admin_app_choose_connector( 'test/briefs', 'test-pages' ) );

		WP_Connector_Registry::get_instance()->unregister( 'test-pages' );
		wp_unregister_connector_use( 'test/briefs' );
	}

	/**
	 * @covers ::wp_admin_app_turn_on_connected_apps
	 */
	public function test_one_option_decides_whether_apps_may_connect() {
		$this->assertFalse( wp_is_mcp_enabled() );
		wp_admin_app_turn_on_connected_apps( true );
		$this->assertTrue( wp_is_mcp_enabled() );
		wp_admin_app_turn_on_connected_apps( false );
		$this->assertFalse( wp_is_mcp_enabled() );
	}
}
