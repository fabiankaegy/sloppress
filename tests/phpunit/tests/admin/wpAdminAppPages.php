<?php

/**
 * Tests the screens that only exist in the admin app.
 *
 * @group admin
 * @requires PHP 8.4
 */
class Tests_Admin_WpAdminAppPages extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'dashboard' );
		wp_register_admin_app_page(
			'test-page',
			array(
				'parent'     => 'tools.php',
				'title'      => 'Test page',
				'capability' => 'manage_options',
				'data'       => static function () {
					return array( 'answer' => 42 );
				},
			)
		);
	}

	public function tear_down() {
		unset( $GLOBALS['wp_admin_app_pages'], $GLOBALS['submenu'] );
		parent::tear_down();
	}

	/**
	 * @covers ::wp_register_admin_app_page
	 */
	public function test_the_page_is_in_the_menu_and_in_the_app() {
		$this->assertContains( 'test-page', wp_list_pluck( $GLOBALS['submenu']['tools.php'], 2 ) );
		$this->assertStringContainsString( '"/tools.php?page=test-page":[]', get_echo( 'wp_admin_app_print_page_data' ) );
	}

	/**
	 * @covers ::wp_register_admin_app_page
	 */
	public function test_the_browser_has_a_title_when_the_parent_is_not_in_the_menu() {
		$GLOBALS['title'] = null;
		$hook             = wp_register_admin_app_page(
			'test-people',
			array(
				'parent'     => 'users.php',
				'title'      => 'Test people',
				'capability' => 'read',
			)
		);
		do_action( "load-$hook" ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- A hook of WordPress.
		$title = $GLOBALS['title'];
		unset( $GLOBALS['title'] );

		$this->assertSame( 'Test people', $title );
	}

	/**
	 * @covers ::wp_admin_app_get_page_data
	 */
	public function test_the_data_has_what_every_screen_needs() {
		$data = wp_admin_app_get_page_data( 'test-page' );

		$this->assertSame( 42, $data['answer'] );
		$this->assertSame( 'Test page', $data['title'] );
		$this->assertFalse( $data['hasHelp'] );
	}

	/**
	 * @covers ::wp_admin_app_get_page_data
	 */
	public function test_a_user_without_the_capability_gets_no_data() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertStringNotContainsString( 'test-page', get_echo( 'wp_admin_app_print_page_data' ) );
		$this->expectException( RuntimeException::class );
		wp_admin_app_get_page_data( 'test-page' );
	}

	/**
	 * @covers ::wp_register_admin_app_page
	 */
	public function test_a_page_that_fails_says_so() {
		$this->assertStringContainsString(
			'notice-error',
			get_echo( 'do_action', array( get_plugin_page_hook( 'test-page', 'tools.php' ) ) )
		);
	}

	/**
	 * @covers ::wp_register_admin_app_page
	 */
	public function test_a_page_can_take_the_place_of_a_file() {
		$hook = wp_register_admin_app_page(
			'test-file',
			array(
				'parent'     => 'themes.php',
				'file'       => 'test-file.php',
				'title'      => 'Test file',
				'capability' => 'manage_options',
			)
		);

		$this->assertSame( 'test-file.php', $hook );
		$this->assertStringContainsString( '"/test-file.php":[]', get_echo( 'wp_admin_app_print_page_data' ) );
		$this->assertArrayNotHasKey( 'themes.php', $GLOBALS['submenu'], 'The menu has the file already.' );
		$this->assertSame( 'test-file.php', wp_admin_app_get_page_data( 'test-file' )['file'] );
	}

	/**
	 * @covers ::wp_admin_app_get_screen_handle
	 * @covers ::wp_admin_app_get_scripts
	 */
	public function test_a_page_can_have_a_script_that_only_it_loads() {
		wp_register_script( 'test-screen', '/test-screen.js', array( 'wp-admin-app' ), '1' );
		wp_register_admin_app_page(
			'test-script',
			array(
				'parent'     => 'tools.php',
				'title'      => 'Test script',
				'capability' => 'manage_options',
				'script'     => 'test-screen',
			)
		);

		$this->assertSame( 'test-screen', wp_admin_app_get_screen_handle( array( 'page' => 'test-script' ) ) );
		$this->assertSame( 'wp-admin-app-more', wp_admin_app_get_screen_handle( array( 'page' => 'test-page' ) ) );

		$settings              = wp_admin_app_get_scripts( '', array( 'screen' => array( 'file' => 'options-general.php' ) ) );
		$GLOBALS['wp_scripts'] = null;
		$this->assertStringNotContainsString( 'id="test-screen-js"', $settings );
		$this->assertMatchesRegularExpression( '/"page-test-script":\[[^\]]*\{"id":"test-screen"/', $settings );
		$this->assertSame( 1, substr_count( $settings, '{"id":"wp-components"' ), 'A script that several screens need should be described once.' );
	}
}
