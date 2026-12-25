<?php
/**
 * Tests for the classic widgets in the admin app.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 * @group widgets
 *
 * @requires PHP >= 8.4
 */
class Tests_Admin_WpAdminAppWidgets extends WP_UnitTestCase {

	/** What other tests registered. */
	private $registered = array();

	const REGISTRIES = array( 'wp_registered_sidebars', 'wp_registered_widgets', 'wp_registered_widget_controls', 'wp_registered_widget_updates', '_wp_sidebars_widgets' );

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/widgets.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-admin-app-screen.php';
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		foreach ( self::REGISTRIES as $name ) {
			$this->registered[ $name ] = $GLOBALS[ $name ] ?? array();
			$GLOBALS[ $name ]          = array();
		}
	}

	public function tear_down() {
		foreach ( $this->registered as $name => $value ) {
			$GLOBALS[ $name ] = $value;
		}
		unset( $GLOBALS['sidebars_widgets'] );
		parent::tear_down();
	}

	/**
	 * Prints the screen like `widgets-form.php`, and reads it.
	 *
	 * @param array $places The widgets of each area.
	 * @return array|null The data.
	 */
	private function read( $places ) {
		register_sidebar(
			array(
				'id'          => 'top',
				'name'        => 'Top',
				'description' => 'Above <b>all</b>.',
			)
		);
		register_sidebar(
			array(
				'id'   => 'wp_inactive_widgets',
				'name' => 'Inactive Widgets',
			)
		);
		$places                     += array( 'wp_inactive_widgets' => array() );
		$GLOBALS['sidebars_widgets'] = $places;
		update_option( 'sidebars_widgets', $places + array( 'array_version' => 3 ) );
		$GLOBALS['_wp_sidebars_widgets'] = array();

		$html = '<div class="wrap"><div class="widget-access-link"><a href="#">Access</a></div><p>From a plugin</p>
			<div class="widget-liquid-left"><div id="widgets-left"><div id="available-widgets"><div id="widget-list">' . get_echo( 'wp_list_widgets' ) . '</div></div>
			<div class="widgets-holder-wrap inactive-sidebar">' . get_echo( 'wp_list_widget_controls', array( 'wp_inactive_widgets', 'Inactive Widgets' ) )
			. '<form method="post"><input name="_wpnonce_remove_inactive_widgets" id="_wpnonce_remove_inactive_widgets" value="def"></form></div></div></div>
			<div class="widget-liquid-right"><div id="widgets-right"><div class="widgets-holder-wrap">' . get_echo( 'wp_list_widget_controls', array( 'top', 'Top' ) ) . '</div></div></div>
			<form method="post"><input type="hidden" id="_wpnonce_widgets" name="_wpnonce_widgets" value="abc"></form></div>
			<div class="widgets-chooser"><ul></ul></div>';
		return wp_admin_app_read_tool(
			'widgets.php',
			Dom\HTMLDocument::createFromString( "<!DOCTYPE html><meta charset=\"utf-8\"><body>$html", LIBXML_NOERROR )->body
		);
	}

	/**
	 * @covers ::wp_admin_app_read_widgets
	 * @covers ::wp_admin_app_read_widget
	 */
	public function test_has_the_widgets_of_each_area() {
		update_option(
			'widget_search',
			array(
				2              => array( 'title' => 'Find <it> & go' ),
				3              => array( 'title' => '' ),
				'_multiwidget' => 1,
			)
		);
		wp_widgets_init();
		$tool = $this->read(
			array(
				'top'                 => array( 'search-2' ),
				'wp_inactive_widgets' => array( 'search-3' ),
			)
		);

		$this->assertSame( array( 'top', 'wp_inactive_widgets' ), array_column( $tool['areas'], 'id' ) );
		$this->assertSame( array( 'theme', 'inactive' ), array_column( $tool['areas'], 'kind' ) );
		$this->assertSame( array( array( 'search-2' ), array( 'search-3' ) ), array_column( $tool['areas'], 'widgets' ) );
		$this->assertSame( 'Top', $tool['areas'][0]['name'] );
		$this->assertStringContainsString( 'Above', $tool['areas'][0]['description'] );

		$widgets = (array) $tool['widgets'];
		$this->assertSame( 'Search', $widgets['search-2']['name'] );
		$this->assertStringContainsString( '& go', $widgets['search-2']['title'] );
		$this->assertTrue( $widgets['search-2']['hasOptions'] );
		// The scripts of widgets need the form as it is.
		$this->assertStringContainsString( 'class="widget-inside"', $tool['parts']['widget-search-2'] );
		$this->assertStringContainsString( 'name="widget-search[2][title]"', $tool['parts']['widget-search-2'] );

		$this->assertSame( 'abc', $tool['nonce'] );
		$this->assertSame( 'def', $tool['inactiveNonce'] );
		$plugin = implode( '', array_diff_key( $tool['parts'], $widgets ) );
		$this->assertStringContainsString( 'From a plugin', $plugin );
		$this->assertStringNotContainsString( 'widgets-chooser', $plugin );
		$this->assertStringNotContainsString( 'Access', $plugin );
	}

	/**
	 * @covers ::wp_admin_app_read_available_widget
	 */
	public function test_has_the_widgets_to_add() {
		update_option(
			'widget_search',
			array(
				7              => array( 'title' => '' ),
				'_multiwidget' => 1,
			)
		);
		wp_widgets_init();
		wp_register_sidebar_widget( 'one-tea', 'One tea', '__return_empty_string', array( 'description' => 'Only once.' ) );
		$tool      = $this->read( array( 'top' => array( 'search-7' ) ) );
		$available = array_column( $tool['available'], null, 'id' );
		wp_unregister_sidebar_widget( 'one-tea' );

		$this->assertSame( 8, $available['search']['number'] );
		$this->assertStringContainsString( 'widget-search[__i__][title]', $available['search']['html'] );
		$this->assertNotSame( '', $available['search']['description'] );

		$this->assertNull( $available['one-tea']['number'] );
		$this->assertSame( 'Only once.', $available['one-tea']['description'] );
		$this->assertFalse( $available['one-tea']['hasOptions'] );
	}

	/**
	 * @covers ::wp_admin_app_read_widgets
	 */
	public function test_the_form_of_the_accessibility_mode_stays_as_it_is() {
		$body = Dom\HTMLDocument::createFromString( '<!DOCTYPE html><body><div class="wrap"><div class="editwidget"></div></div>', LIBXML_NOERROR )->body;
		$this->assertNull( wp_admin_app_read_tool( 'widgets.php', $body ) );
	}

	/**
	 * @covers ::wp_get_admin_app_screens
	 */
	public function test_only_the_classic_widgets_are_in_the_app() {
		add_filter( 'use_widgets_block_editor', '__return_true' );
		$this->assertArrayNotHasKey( 'widgets.php', wp_get_admin_app_screens() );
		add_filter( 'use_widgets_block_editor', '__return_false', 11 );
		$this->assertArrayHasKey( 'widgets.php', wp_get_admin_app_screens() );
	}
}
