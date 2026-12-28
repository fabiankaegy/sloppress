<?php
/**
 * Tests the colors and the stylesheets of the admin design.
 *
 * @package WordPress
 * @subpackage UnitTests
 *
 * @group admin
 */
class Tests_Admin_wpAdminDesign extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$this->reset_styles();
	}

	public function tear_down() {
		$this->reset_styles();
		set_current_screen( 'front' );
		parent::tear_down();
	}

	private function reset_styles() {
		$GLOBALS['wp_styles']            = null;
		$GLOBALS['_wp_admin_css_colors'] = array();
	}

	/**
	 * @dataProvider data_backgrounds
	 *
	 * @covers ::wp_admin_design_get_scheme_styles
	 *
	 * @param string $background The first color of a scheme.
	 * @param string $expected   The background of the frame.
	 * @param bool   $is_light   Whether the text has to be dark.
	 */
	public function test_text_is_readable_on_the_background( $background, $expected, $is_light ) {
		$css = wp_admin_design_get_scheme_styles( (object) array( 'colors' => array( $background ) ) );

		$this->assertStringContainsString( "--wp-admin-chrome-bg:$expected;", $css );
		$this->assertSame( $is_light, str_contains( $css, '--wp-admin-chrome-fg:#1e1e1e;' ) );
	}

	public function data_backgrounds() {
		return array(
			'dark'        => array( '#183751', '#183751', false ),
			'light'       => array( '#e5e5e5', '#e5e5e5', true ),
			'not a color' => array( 'red;}', '#1e1e1e', false ),
			'a short one' => array( '#fff', '#1e1e1e', false ),
			'missing'     => array( null, '#1e1e1e', false ),
		);
	}

	/**
	 * @covers ::wp_admin_design_get_styles
	 */
	public function test_profile_has_colors_for_every_scheme() {
		set_current_screen( 'profile' );
		register_admin_color_schemes();
		wp_admin_design_register_color_schemes();
		wp_admin_css_color( 'my-scheme', 'Mine', false, array( '#123456', '#abcdef' ) );

		$css = wp_admin_design_get_styles();

		$this->assertStringContainsString( 'body.admin-color-modern{--wp-admin-chrome-bg:#1e1e1e;', $css );
		$this->assertStringContainsString( 'body.admin-color-stone{--wp-admin-chrome-bg:#d4d4d2;', $css );
		$this->assertStringContainsString( 'body.admin-color-sunrise{', $css );
		$this->assertStringContainsString( '--wpds-color-background-interactive-brand-strong:#ad631e;', $css );
		$this->assertStringContainsString( '--wpds-color-foreground-interactive-brand:#a1580c;', $css );
		$this->assertStringContainsString( '--wpds-color-background-surface-brand:#fdebde;', $css );

		// Custom plugin schemes do not guess --wp-admin-theme-color from colors[1].
		$this->assertMatchesRegularExpression( '/body\.admin-color-my-scheme\{([^}]*)\}/', $css );
		preg_match( '/body\.admin-color-my-scheme\{([^}]*)\}/', $css, $matches );
		$this->assertStringContainsString( '--wp-admin-chrome-bg:#123456;', $matches[1] );
		$this->assertStringNotContainsString( '--wp-admin-theme-color:', $matches[1] );
		$this->assertStringContainsString( '--wpds-color-background-interactive-brand-strong:var(--wp-admin-theme-color,#3858e9);', $matches[1] );
	}

	/**
	 * @covers ::wp_admin_design_get_styles
	 */
	public function test_other_admin_screens_only_print_the_users_scheme() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		update_user_option( $user_id, 'admin_color', 'sunrise', true );
		wp_set_current_user( $user_id );
		set_current_screen( 'dashboard' );
		register_admin_color_schemes();
		wp_admin_design_register_color_schemes();

		$css = wp_admin_design_get_styles();

		$this->assertStringStartsWith( 'body.admin-color-sunrise{', $css );
		$this->assertStringContainsString( '--wpds-color-background-interactive-brand-strong:#ad631e;', $css );
		$this->assertStringNotContainsString( 'body.admin-color-modern{', $css );
		$this->assertStringNotContainsString( 'body.admin-color-fresh{', $css );
	}

	/**
	 * @covers ::wp_admin_design_enqueue_styles
	 */
	public function test_site_only_has_the_toolbar_of_the_user() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		update_user_option( $user_id, 'admin_color', 'paper', true );
		wp_set_current_user( $user_id );
		wp_enqueue_style( 'admin-bar' );

		wp_admin_design_enqueue_styles();

		$this->assertTrue( wp_style_is( 'admin-bar-design' ) );
		$this->assertFalse( wp_style_is( 'admin-design' ) );
		$this->assertFalse( wp_styles()->get_data( 'admin-bar-design', 'rtl' ), 'There is no stylesheet for right-to-left languages.' );
		$this->assertStringStartsWith( 'body{--wp-admin-chrome-bg:#ebebeb;', implode( '', wp_styles()->get_data( 'admin-bar-design', 'after' ) ) );
		$this->assertSame( array(), $GLOBALS['_wp_admin_css_colors'] );
	}

	/**
	 * What a plugin changes has to win over the design, like it wins over core.
	 *
	 * @covers ::wp_admin_design_enqueue_core_classes
	 */
	public function test_the_classes_of_core_are_after_core_and_before_plugins() {
		set_current_screen( 'dashboard' );
		wp_enqueue_style( 'colors' );
		add_action(
			'admin_enqueue_scripts',
			static function () {
				wp_enqueue_style( 'acme', 'https://example.org/acme.css', array(), null );
			},
			0
		);
		do_action( 'admin_enqueue_scripts', 'index.php' );

		$styles = clone wp_styles();
		$styles->all_deps( $styles->queue );
		$order = array_flip( array_values( array_intersect( $styles->to_do, array( 'forms', 'buttons', 'common', 'admin-classes', 'acme' ) ) ) );
		$this->assertCount( 5, $order );
		$this->assertSame( 3, $order['admin-classes'] );
		$this->assertSame( 4, $order['acme'] );
	}

	/**
	 * The file only has values that a plugin can change with the selectors of core.
	 *
	 * @coversNothing
	 */
	public function test_the_classes_of_core_have_no_layout() {
		$css = preg_replace( '#/\*.*?\*/#s', '', file_get_contents( ABSPATH . 'wp-admin/css/admin-classes.css' ) );
		$this->assertStringNotContainsString( '!important', $css );
		$this->assertDoesNotMatchRegularExpression( '/#[\w-]+\s*[{,.:]/', $css, 'IDs are stronger than what plugins use.' );
		$this->assertDoesNotMatchRegularExpression( '/^\s*(display|position|float|width|height|margin|inset|flex|grid)[\w-]*:/m', $css );
	}

	/**
	 * @covers ::wp_admin_design_enqueue_styles
	 */
	public function test_visitors_get_no_stylesheet() {
		wp_admin_design_enqueue_styles();

		$this->assertFalse( wp_style_is( 'admin-bar-design' ) );
	}

	/**
	 * @covers ::wp_admin_design_enqueue_styles
	 */
	public function test_only_the_block_editor_has_its_stylesheet() {
		set_current_screen( 'post' );
		get_current_screen()->is_block_editor( false );
		wp_admin_design_enqueue_styles();
		$this->assertFalse( wp_style_is( 'editor-design' ) );

		get_current_screen()->is_block_editor( true );
		wp_admin_design_enqueue_styles();
		$this->assertTrue( wp_style_is( 'editor-design' ) );
	}

	/**
	 * @covers ::wp_admin_design_enqueue_styles
	 */
	public function test_only_the_old_media_window_has_its_stylesheet() {
		set_current_screen( 'media' );
		wp_admin_design_enqueue_styles();
		$this->assertFalse( wp_style_is( 'deprecated-media-design' ) );

		wp_enqueue_style( 'deprecated-media' );
		wp_admin_design_enqueue_styles();
		$this->assertTrue( wp_style_is( 'deprecated-media-design' ) );
	}
}
