<?php
/**
 * Test case for _wp_limit_admin_font_faces().
 *
 * @package    WordPress
 * @subpackage Fonts
 *
 * @group fonts
 * @group fontface
 *
 * @covers ::_wp_limit_admin_font_faces
 */
class Tests_Fonts_WpLimitAdminFontFaces extends WP_Font_Face_UnitTestCase {
	private const FONT_FACES = 'wp-fonts-local';

	/** @var WP_Styles|null */
	private $wp_styles;

	public function set_up() {
		parent::set_up();

		$this->wp_styles      = $GLOBALS['wp_styles'] ?? null;
		$GLOBALS['wp_styles'] = null;

		// Only the hooks for fonts, without the other output of an admin screen.
		remove_all_actions( 'admin_print_styles' );
		remove_all_actions( 'admin_print_footer_scripts' );
		add_action( 'admin_print_styles', '_wp_limit_admin_font_faces', 49 );
		add_action( 'admin_print_styles', 'wp_print_font_faces', 50 );
		add_action( 'admin_print_styles', 'wp_print_font_faces_from_style_variations', 50 );

		switch_theme( 'fonts-block-theme' );
	}

	public function tear_down() {
		$GLOBALS['wp_styles'] = $this->wp_styles;
		parent::tear_down();
	}

	public function test_should_not_print_on_a_screen_without_the_editor() {
		// The command palette is on every screen.
		wp_enqueue_style( 'wp-commands' );

		$this->assertStringNotContainsString( self::FONT_FACES, get_echo( 'do_action', array( 'admin_print_styles' ) ) );
		$this->assertStringNotContainsString( self::FONT_FACES, get_echo( 'do_action', array( 'admin_print_footer_scripts' ) ) );
	}

	/**
	 * @dataProvider data_styles_of_editors
	 */
	public function test_should_print_on_a_screen_with_an_editor( string $handle ) {
		wp_enqueue_style( $handle );

		$this->assertStringContainsString( self::FONT_FACES, get_echo( 'do_action', array( 'admin_print_styles' ) ) );
		$this->assertStringNotContainsString( self::FONT_FACES, get_echo( 'do_action', array( 'admin_print_footer_scripts' ) ) );
	}

	public static function data_styles_of_editors(): array {
		return array(
			'posts'    => array( 'wp-edit-post' ),
			'the site' => array( 'wp-edit-site' ),
			'widgets'  => array( 'wp-edit-widgets' ),
			'a plugin' => array( 'wp-block-editor' ),
		);
	}

	public function test_should_print_in_the_footer_when_the_editor_is_enqueued_late() {
		$this->assertStringNotContainsString( self::FONT_FACES, get_echo( 'do_action', array( 'admin_print_styles' ) ) );

		wp_enqueue_style( 'wp-block-editor' );

		$this->assertStringContainsString( self::FONT_FACES, get_echo( 'do_action', array( 'admin_print_footer_scripts' ) ) );
	}

	public function test_should_respect_plugins_that_remove_the_font_faces() {
		remove_action( 'admin_print_styles', 'wp_print_font_faces', 50 );
		remove_action( 'admin_print_styles', 'wp_print_font_faces_from_style_variations', 50 );

		do_action( 'admin_print_styles' );
		wp_enqueue_style( 'wp-block-editor' );

		$this->assertStringNotContainsString( self::FONT_FACES, get_echo( 'do_action', array( 'admin_print_footer_scripts' ) ) );
	}
}
