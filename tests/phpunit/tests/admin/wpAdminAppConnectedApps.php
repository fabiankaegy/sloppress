<?php
/**
 * Tests the screen with the connected apps, and its row in the profile.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group oauth
 */
class Tests_Admin_wpAdminAppConnectedApps extends WP_UnitTestCase {

	/**
	 * @var int[]
	 */
	private $users;

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	public function set_up() {
		parent::set_up();
		update_option( 'home', 'https://example.org' );
		update_option( 'connected_apps_enabled', 1 );
		$this->set_permalink_structure( '/%postname%/' );
		unset( $GLOBALS['wp_protected_resources'] );
		$this->users = array(
			'admin'      => self::factory()->user->create( array( 'role' => 'administrator' ) ),
			'editor'     => self::factory()->user->create( array( 'role' => 'editor' ) ),
			'subscriber' => self::factory()->user->create( array( 'role' => 'subscriber' ) ),
		);
		foreach ( $this->users as $name => $user_id ) {
			$this->connect( $user_id, "App of $name" );
		}
		wp_admin_app_register_connected_apps_functions();
	}

	public function tear_down() {
		unset( $_GET['view'], $GLOBALS['wp_protected_resources'] );
		parent::tear_down();
	}

	private function connect( $user_id, $name ) {
		$verifier = str_repeat( 'a', 43 );
		$code     = WP_Connected_Apps::create_code(
			$user_id,
			array(
				'client'       => array(
					'id'   => $name,
					'name' => $name,
					'host' => '',
				),
				'redirect_uri' => 'https://app.example.com/',
				'challenge'    => rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ),
				'resource'     => 'https://example.org/wp-json/',
				'scopes'       => array( 'read' ),
			)
		);
		$this->assertIsArray( WP_Connected_Apps::exchange_code( $code, $name, 'https://app.example.com/', $verifier, '' ) );
	}

	private function get_names() {
		return wp_list_pluck( wp_admin_app_get_connected_apps_screen()['connections'], 'name' );
	}

	/**
	 * @covers ::wp_admin_app_get_connected_apps_screen
	 */
	public function test_people_see_their_own_apps_and_administrators_all() {
		$_GET['view'] = 'everyone';
		wp_set_current_user( $this->users['editor'] );
		$this->assertSame( array( 'App of editor' ), $this->get_names() );

		wp_set_current_user( $this->users['admin'] );
		$this->assertCount( 3, $this->get_names() );
		unset( $_GET['view'] );
		$this->assertSame( array( 'App of admin' ), $this->get_names() );
	}

	/**
	 * @covers ::wp_admin_app_get_connected_apps_screen
	 */
	public function test_screen_says_that_a_name_is_not_checked() {
		wp_set_current_user( $this->users['editor'] );
		$connection = wp_admin_app_get_connected_apps_screen()['connections'][0];
		$this->assertSame( 'app.example.com, name not checked', $connection['origin'] );
		// The abilities of WordPress are not there in the tests.
		$this->assertSame( array( array(), array(), array() ), array( $connection['allowed'], $connection['asks'], $connection['limits'] ) );
	}

	/**
	 * @covers ::wp_admin_app_end_connections
	 */
	public function test_people_can_only_end_their_own_connections() {
		$ids = wp_list_pluck( WP_Connected_Apps::get_connections(), 'id' );

		wp_set_current_user( $this->users['subscriber'] );
		$this->assertWPError( wp_admin_app_call_function( 'connected-apps/end', array( $ids ) ), 'The apps still work, so nothing may say that they are gone.' );
		$this->assertSame( array( $this->users['editor'], $this->users['admin'] ), wp_list_pluck( WP_Connected_Apps::get_connections(), 'user_id' ) );

		wp_set_current_user( $this->users['admin'] );
		$this->assertTrue( wp_admin_app_call_function( 'connected-apps/end', array( $ids ) ) );
		$this->assertSame( array(), WP_Connected_Apps::get_connections() );
		$this->assertTrue( wp_admin_app_call_function( 'connected-apps/end', array( $ids ) ), 'Someone else was faster.' );
	}

	/**
	 * @covers ::wp_admin_app_call_function
	 * @covers ::_wp_admin_app_has_refused_write
	 */
	public function test_an_app_does_not_look_stopped_when_the_database_refuses_it() {
		global $wpdb;

		wp_admin_app_register_connector_functions();
		wp_set_current_user( $this->users['admin'] );
		$ids      = wp_list_pluck( WP_Connected_Apps::get_connections(), 'id' );
		$refuse   = static fn( $query ) => preg_match( '/^\s*(DELETE|UPDATE)/', $query ) ? "$query SOMETHING WRONG" : $query;
		add_filter( 'query', $refuse );
		$suppress = $wpdb->suppress_errors();
		$ended    = wp_admin_app_call_function( 'connected-apps/end', array( $ids ) );
		$stopped  = wp_admin_app_call_function( 'connectors/turn-on-apps', array( false ) );
		$wpdb->suppress_errors( $suppress );
		remove_filter( 'query', $refuse );

		$this->assertWPError( $ended );
		$this->assertWPError( $stopped );
		$this->assertSame( 'not_saved', $stopped->get_error_code() );
		$this->assertCount( count( $ids ), WP_Connected_Apps::get_connections() );
	}

	/**
	 * @covers ::_wp_admin_app_has_refused_write
	 */
	public function test_the_table_of_a_plugin_does_not_count() {
		global $wpdb;

		$suppress = $wpdb->suppress_errors();
		$errors   = count( $GLOBALS['EZSQL_ERROR'] ?? array() );
		$wpdb->query( "INSERT INTO {$wpdb->prefix}plugin_log ( text ) VALUES ( '{$wpdb->options}' )" );
		$this->assertCount( $errors + 1, $GLOBALS['EZSQL_ERROR'] );
		$this->assertFalse( _wp_admin_app_has_refused_write( $errors ) );
		$wpdb->query( "UPDATE {$wpdb->options} SET missing = 1" );
		$this->assertTrue( _wp_admin_app_has_refused_write( $errors ) );
		$wpdb->suppress_errors( $suppress );
	}

	/**
	 * @covers ::wp_admin_app_register_connected_apps_functions
	 */
	public function test_only_administrators_can_turn_it_off() {
		wp_set_current_user( $this->users['editor'] );
		$this->assertWPError( wp_admin_app_call_function( 'connected-apps/stop', array() ) );
		$this->assertTrue( wp_is_oauth_server_enabled() );

		wp_set_current_user( $this->users['admin'] );
		wp_admin_app_call_function( 'connected-apps/stop', array() );
		$this->assertFalse( wp_is_oauth_server_enabled() );
	}

	/**
	 * Turning it on brings the connections from before back, so an administrator sees them first.
	 *
	 * @covers ::wp_admin_app_get_connected_apps_screen
	 */
	public function test_stopped_connections_are_in_the_screen() {
		wp_set_current_user( $this->users['admin'] );
		$screen = wp_admin_app_get_connected_apps_screen();
		$this->assertTrue( $screen['isOn'] );
		$this->assertSame( 0, $screen['stopped'] );
		$this->assertStringContainsString( 'Apps that use this site', $screen['description']['text'] );

		update_option( 'connected_apps_enabled', 0 );
		$screen = wp_admin_app_get_connected_apps_screen();
		$this->assertFalse( $screen['isOn'] );
		$this->assertSame( 3, $screen['stopped'] );
		$this->assertSame( array( 'App of admin' ), wp_list_pluck( $screen['connections'], 'name' ) );
		$this->assertStringContainsString( 'Connected apps are off.', $screen['description']['text'] );

		$this->assertSame( 'options-connectors.php', $screen['description']['link']['url'] );
		wp_set_current_user( $this->users['editor'] );
		$this->assertNull( wp_admin_app_get_connected_apps_screen()['description']['link'], 'Only administrators can turn it on.' );
		wp_set_current_user( $this->users['admin'] );

		// Ending works too, before it is on again.
		wp_admin_app_call_function( 'connected-apps/end', array( wp_list_pluck( WP_Connected_Apps::get_connections(), 'id' ) ) );
		$this->assertSame( 0, wp_admin_app_get_connected_apps_screen()['stopped'] );
	}

	/**
	 * @covers ::wp_admin_app_print_connected_apps_row
	 */
	public function test_profile_has_a_row_for_the_own_apps() {
		$editor = get_userdata( $this->users['editor'] );
		wp_set_current_user( $editor->ID );
		$this->assertStringContainsString( 'App of editor', get_echo( 'wp_admin_app_print_connected_apps_row', array( $editor ) ) );
		$this->assertSame( '', get_echo( 'wp_admin_app_print_connected_apps_row', array( get_userdata( $this->users['admin'] ) ) ) );

		update_option( 'connected_apps_enabled', 0 );
		$this->assertSame( '', get_echo( 'wp_admin_app_print_connected_apps_row', array( $editor ) ) );
	}
}
