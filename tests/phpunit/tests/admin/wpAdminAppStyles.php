<?php

/**
 * Tests the screen for the styles in the admin app, and the site as its preview.
 *
 * @group admin
 * @group themes
 * @requires PHP 8.4
 */
class Tests_Admin_WpAdminAppStyles extends WP_UnitTestCase {

	private $pagenow;

	public function set_up() {
		parent::set_up();
		$this->pagenow = $GLOBALS['pagenow'] ?? null;
		switch_theme( 'block-theme' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		unset( $_GET['section'], $_GET['preview'], $_GET['return'], $_GET['wp_theme_preview'], $_GET['wp-styles-preview'], $GLOBALS['wp_admin_app_pages'], $GLOBALS['submenu'], $GLOBALS['current_screen'] );
		wp_clean_theme_json_cache();
		// A request of a test empties it.
		$GLOBALS['pagenow'] = $this->pagenow;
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
		$this->assertNull( $screen['preview'] );
		$this->assertNull( $screen['theme'] );

		$_GET['section'] = '/blocks/core%2Fheading';
		$_GET['preview'] = 'stylebook';
		$screen          = wp_admin_app_get_styles_screen();
		$this->assertSame( '/blocks/core%2Fheading', $screen['section'] );
		$this->assertSame( 'stylebook', $screen['preview'] );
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
		$this->assertSame( array(), $screen['pages'] );
	}

	/**
	 * @covers ::wp_admin_app_get_styles_choices
	 */
	public function test_has_the_variations_and_the_changes_of_the_user_for_the_choices() {
		$user = array(
			'version' => WP_Theme_JSON::LATEST_SCHEMA,
			'styles'  => array( 'color' => array( 'background' => '#123456' ) ),
		);
		wp_update_post(
			array(
				'ID'           => WP_Theme_JSON_Resolver::get_user_global_styles_post_id(),
				'post_content' => wp_slash( wp_json_encode( $user ) ),
			)
		);
		$choices = wp_admin_app_get_styles_screen()['choices'];
		$this->assertSame( '#123456', $choices['user']['styles']['color']['background'] );
		$this->assertSame( WP_Theme_JSON_Resolver::get_style_variations(), $choices['variations'] );
		$this->assertNotSame( '#123456', $choices['base']['styles']['color']['background'] ?? null, 'This is the theme alone.' );
	}

	/**
	 * @covers ::wp_get_styles_preview_pages
	 */
	public function test_offers_different_pages_for_the_preview() {
		$front = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$blog  = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Journal',
			)
		);
		self::factory()->post->create( array( 'post_title' => 'Salt &amp; wind' ) );
		$this->assertSame( array( 'Homepage', 'Salt & wind', 'Journal', 'Uncategorized' ), array_column( wp_get_styles_preview_pages(), 'title' ) );

		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front );
		update_option( 'page_for_posts', $blog );
		$pages = wp_get_styles_preview_pages();
		$this->assertSame( array( 'Homepage', 'Journal', 'Salt & wind', 'Uncategorized' ), array_column( $pages, 'title' ) );
		$this->assertStringContainsString( 'wp-styles-preview=1', $pages[1]['url'] );
	}

	/**
	 * @covers ::wp_print_styles_preview_page
	 */
	public function test_the_page_in_the_preview_says_what_it_is() {
		$page = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Tide & times',
			)
		);
		$this->go_to( get_permalink( $page ) );
		$html = get_echo( 'wp_print_styles_preview_page' );
		$this->assertStringContainsString( '"title":"Tide & times"', $html );
		$this->assertStringContainsString( "post=$page&action=edit", $html );

		$GLOBALS['_wp_current_template_id'] = 'block-theme//index';
		$this->go_to( home_url( '/' ) );
		$html = get_echo( 'wp_print_styles_preview_page' );
		unset( $GLOBALS['_wp_current_template_id'] );
		$this->assertStringContainsString( '"title":"Homepage"', $html );
		$this->assertStringContainsString( 'template=block-theme//index', $html );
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
