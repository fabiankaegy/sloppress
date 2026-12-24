<?php

/**
 * Tests the screen for the styles in the admin app, and the site as its preview.
 *
 * @group admin
 * @group themes
 * @requires PHP 8.4
 */
class Tests_Admin_WpAdminAppStyles extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		switch_theme( 'block-theme' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		unset( $_GET['section'], $_GET['preview'], $_GET['return'], $_GET['wp_theme_preview'], $_GET['wp-styles-preview'], $GLOBALS['wp_admin_app_pages'], $GLOBALS['submenu'], $GLOBALS['current_screen'] );
		wp_clean_theme_json_cache();
		parent::tear_down();
	}

	/**
	 * @covers ::wp_admin_app_add_styles_page
	 */
	public function test_a_classic_theme_only_has_a_style_book_when_it_has_styles() {
		switch_theme( 'default' );
		remove_theme_support( 'editor-styles' );
		wp_admin_app_add_styles_page();
		$this->assertArrayNotHasKey( 'styles', wp_get_admin_app_pages() );

		add_theme_support( 'editor-styles' );
		wp_admin_app_add_styles_page();
		$screen = wp_admin_app_get_styles_screen();
		remove_theme_support( 'editor-styles' );

		$this->assertSame( 'Style Book', wp_get_admin_app_pages()['styles']['title'] );
		$this->assertTrue( $screen['isStyleBook'] );
		$this->assertSame( array(), $screen['sections'] );
	}

	/**
	 * @covers ::wp_admin_app_get_styles_sections
	 */
	public function test_only_has_the_sections_that_the_theme_has_settings_for() {
		$this->assertContains( '/colors', wp_admin_app_get_styles_sections() );
		$this->assertContains( '/typography', wp_admin_app_get_styles_sections() );

		$change = static function ( $theme_json ) {
			return $theme_json->update_with(
				array(
					'version'  => 3,
					'settings' => array(
						'color' => array(
							'custom'         => false,
							'defaultPalette' => false,
							'palette'        => array(),
							'link'           => false,
							'heading'        => false,
							'button'         => false,
							'caption'        => false,
						),
					),
				)
			);
		};
		add_filter( 'wp_theme_json_data_user', $change );
		wp_clean_theme_json_cache();
		$sections = wp_admin_app_get_styles_sections();
		remove_filter( 'wp_theme_json_data_user', $change );

		$this->assertNotContains( '/colors', $sections );
		$this->assertContains( '/blocks', $sections );
	}

	/**
	 * @covers ::wp_admin_app_get_styles_screen
	 */
	public function test_opens_the_section_and_the_preview_of_the_url() {
		$screen = wp_admin_app_get_styles_screen();
		$this->assertSame( '/', $screen['section'] );
		$this->assertFalse( $screen['isStyleBook'] );
		$this->assertNull( $screen['theme'] );

		$_GET['section'] = '/blocks/core%2Fheading';
		$_GET['preview'] = 'stylebook';
		$screen          = wp_admin_app_get_styles_screen();
		$this->assertSame( '/blocks/core%2Fheading', $screen['section'] );
		$this->assertTrue( $screen['isStyleBook'] );
	}

	/**
	 * @covers ::wp_admin_app_get_styles_screen
	 */
	public function test_only_has_the_style_book_when_the_site_has_another_origin() {
		add_filter(
			'home_url',
			static function ( $url ) {
				return str_replace( WP_TESTS_DOMAIN, 'www.example.net', $url );
			}
		);
		$screen = wp_admin_app_get_styles_screen();

		$this->assertNull( $screen['previewUrl'] );
		$this->assertTrue( $screen['isStyleBook'] );
	}

	/**
	 * @covers ::wp_admin_app_get_previewed_theme
	 * @covers ::wp_admin_app_get_styles_screen
	 */
	public function test_shows_a_theme_that_is_not_active() {
		$_GET['wp_theme_preview'] = 'block-theme-child';
		$_GET['return']           = 'https://example.net/';
		add_filter( 'stylesheet', 'wp_get_theme_preview_path' );
		add_filter( 'template', 'wp_get_theme_preview_path' );
		$screen = wp_admin_app_get_styles_screen();

		$this->assertSame( 'themes.php?page=styles&wp_theme_preview=block-theme-child', $screen['url'] );
		$this->assertStringContainsString( 'wp_theme_preview=block-theme-child', $screen['previewUrl'] );
		$this->assertSame( 'Previewing Block Theme Child Theme', $screen['theme']['title'] );
		$this->assertStringContainsString( 'stylesheet=block-theme-child&_wpnonce=', $screen['theme']['activateUrl'] );
		$this->assertSame( 'themes.php', $screen['theme']['closeUrl'], 'It only goes back to this site.' );

		// Someone who can not switch themes sees the active one.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertNull( wp_admin_app_get_previewed_theme() );
	}

	/**
	 * @covers ::wp_prepare_styles_preview
	 */
	public function test_only_someone_who_can_change_the_styles_gets_the_preview() {
		$_GET['wp-styles-preview'] = '1';

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		wp_prepare_styles_preview();
		$this->assertFalse( has_filter( 'show_admin_bar', '__return_false' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		wp_prepare_styles_preview();
		$this->assertNotFalse( has_filter( 'show_admin_bar', '__return_false' ) );
		$this->assertFalse( wp_should_load_block_assets_on_demand() );
	}
}
