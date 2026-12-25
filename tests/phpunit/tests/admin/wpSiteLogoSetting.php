<?php
/**
 * Tests for the logo in the general settings.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group option
 */
class Tests_Admin_WpSiteLogoSetting extends WP_UnitTestCase {

	/**
	 * Two images.
	 *
	 * @var int[]
	 */
	private static $logos;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$logos = array(
			$factory->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' ),
			$factory->attachment->create_upload_object( DIR_TESTDATA . '/images/test-image.png' ),
		);
	}

	public static function wpTearDownAfterClass() {
		foreach ( self::$logos as $id ) {
			wp_delete_attachment( $id, true );
		}
	}

	public function set_up() {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		switch_theme( 'twentytwentyone' );
		remove_theme_support( 'custom-logo' );
		add_theme_support( 'custom-logo' );
	}

	public function tear_down() {
		unset( $_POST['site_logo'], $GLOBALS['wp_settings_errors'] );
		remove_theme_support( 'custom-logo' );
		parent::tear_down();
	}

	private function save( $value ) {
		$_POST['site_logo'] = (string) $value;
		wp_save_site_logo_setting();
	}

	/**
	 * @covers ::wp_site_logo_setting_row
	 */
	public function test_only_themes_with_a_place_for_a_logo_have_the_setting() {
		$this->assertStringContainsString( 'name="site_logo"', get_echo( 'wp_site_logo_setting_row' ), 'A classic theme with a logo' );

		remove_theme_support( 'custom-logo' );
		$this->assertSame( '', get_echo( 'wp_site_logo_setting_row' ), 'A classic theme without one' );

		switch_theme( 'block-theme' );
		$this->assertStringContainsString( 'name="site_logo"', get_echo( 'wp_site_logo_setting_row' ), 'A block theme' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$this->assertSame( '', get_echo( 'wp_site_logo_setting_row' ), 'Someone who can not upload files' );
	}

	/**
	 * @covers ::wp_save_site_logo_setting
	 */
	public function test_the_block_and_the_theme_have_the_logo() {
		foreach ( self::$logos as $id ) {
			$this->save( $id );
			$this->assertSame( $id, (int) get_option( 'site_logo' ) );
			$this->assertSame( $id, (int) get_theme_mod( 'custom_logo' ) );
			$this->assertStringContainsString( wp_get_attachment_image_url( $id, 'full' ), do_blocks( '<!-- wp:site-logo /-->' ) );
			$this->assertStringContainsString( "value=\"$id\"", get_echo( 'wp_site_logo_setting_row' ) );
		}

		$this->save( '' );
		$this->assertFalse( get_option( 'site_logo' ) );
		$this->assertFalse( has_custom_logo() );
		$this->assertSame( '', do_blocks( '<!-- wp:site-logo /-->' ) );
	}

	/**
	 * A classic theme can have a logo from before the block, only in its own settings.
	 *
	 * @covers ::wp_site_logo_setting_row
	 * @covers ::wp_save_site_logo_setting
	 */
	public function test_a_logo_that_only_the_theme_has_stays_until_someone_removes_it() {
		$id = self::$logos[0];
		update_option( 'theme_mods_' . get_stylesheet(), array( 'custom_logo' => $id ) );
		$this->assertFalse( get_option( 'site_logo' ) );
		$this->assertStringContainsString( "value=\"$id\"", get_echo( 'wp_site_logo_setting_row' ) );

		$this->save( $id );
		$this->assertTrue( has_custom_logo() );

		$this->save( '' );
		$this->assertFalse( has_custom_logo() );
	}

	/**
	 * The form has no logo when the theme has none.
	 *
	 * @covers ::wp_save_site_logo_setting
	 */
	public function test_a_form_without_a_logo_changes_nothing() {
		$this->save( self::$logos[0] );
		unset( $_POST['site_logo'] );
		wp_save_site_logo_setting();
		$this->assertSame( self::$logos[0], (int) get_option( 'site_logo' ) );
	}

	/**
	 * @covers ::wp_save_site_logo_setting
	 */
	public function test_the_logo_has_to_be_an_image() {
		$this->save( self::$logos[0] );
		$this->save( self::factory()->post->create() );
		$this->assertSame( self::$logos[0], (int) get_option( 'site_logo' ) );
		$this->assertSame( 'invalid_site_logo', get_settings_errors( 'general' )[0]['code'] );
	}

	/**
	 * Returns the row, and the handles of the scripts that the page prints.
	 *
	 * @param bool $is_app Whether the screen is one of the admin app.
	 */
	private function get_row_and_queue( $is_app ) {
		$GLOBALS['wp_scripts'] = null;
		$GLOBALS['wp_styles']  = null;
		if ( $is_app ) {
			wp_enqueue_style( 'wp-admin-app' );
		}
		return array( get_echo( 'wp_site_logo_setting_row' ), wp_scripts()->queue );
	}

	/**
	 * @covers ::wp_admin_app_enqueue_media
	 */
	public function test_the_media_library_waits_in_the_admin_app() {
		list( $row, $queue ) = $this->get_row_and_queue( true );
		$this->assertMatchesRegularExpression( '#<template class="wp-media-scripts">.*id="media-views-js-extra".*id="media-views-js".*</template>#s', $row );
		$this->assertSame( array( 'site-logo' ), array_values( $queue ) );
	}

	/**
	 * @covers ::wp_admin_app_enqueue_media
	 */
	public function test_the_media_library_is_in_the_page_of_the_classic_screen() {
		list( $row, $queue ) = $this->get_row_and_queue( false );
		$this->assertStringNotContainsString( '<template', $row );
		$this->assertContains( 'media-editor', $queue );
	}

	/**
	 * @covers ::wp_admin_app_enqueue_media
	 */
	public function test_the_media_library_is_in_the_page_when_a_plugin_asks_for_it() {
		$GLOBALS['wp_scripts'] = null;
		wp_enqueue_media();
		wp_enqueue_style( 'wp-admin-app' );
		$row = get_echo( 'wp_site_logo_setting_row' );
		$this->assertStringNotContainsString( '<template', $row );
		$this->assertContains( 'media-editor', wp_scripts()->queue );
	}
}
