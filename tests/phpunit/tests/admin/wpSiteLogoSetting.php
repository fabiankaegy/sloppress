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
	 * @dataProvider data_backgrounds
	 *
	 * @covers ::wp_get_site_logo_background
	 *
	 * @param string $theme  The name of the theme.
	 * @param array  $config What the user changed.
	 * @param mixed  $color  The color.
	 */
	public function test_the_background_is_the_one_of_the_global_styles( $theme, $config, $color ) {
		switch_theme( $theme );
		WP_Theme_JSON_Resolver::clean_cached_data();
		if ( $config ) {
			$post = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme(), true );
			wp_update_post(
				array(
					'ID'           => $post['ID'],
					'post_content' => wp_slash( wp_json_encode( $config + array( 'version' => 3 ) ) ),
				)
			);
			WP_Theme_JSON_Resolver::clean_cached_data();
		}

		$this->assertSame( $color, wp_get_site_logo_background() );
		$this->assertSame( $color, wp_get_global_styles( array( 'color', 'background' ), array( 'transforms' => array( 'resolve-variables' ) ) ) );
	}

	public static function data_backgrounds() {
		$user  = array( 'isGlobalStylesUserThemeJSON' => true );
		$style = static fn( $color ) => array( 'styles' => array( 'color' => array( 'background' => $color ) ) );
		return array(
			'a preset of the theme'            => array( 'twentytwentyfive', array(), '#FFFFFF' ),
			'another preset'                   => array( 'twentytwentyfive', $user + $style( 'var:preset|color|contrast' ), '#111111' ),
			'a color'                          => array( 'twentytwentyfive', $user + $style( '#123456' ), '#123456' ),
			'a color with another notation'    => array( 'twentytwentyfive', $user + $style( 'rgb(1, 2, 3)' ), 'rgb(1, 2, 3)' ),
			'a preset of WordPress'            => array( 'twentytwentyfive', $user + $style( 'var:preset|color|black' ), '#000000' ),
			'a palette of the user'            => array(
				'twentytwentyfive',
				$user + $style( 'var:preset|color|goat' ) + array(
					'settings' => array(
						'color' => array(
							'palette' => array(
								'custom' => array(
									array(
										'slug'  => 'goat',
										'name'  => 'Goat',
										'color' => '#abcdef',
									),
								),
							),
						),
					),
				),
				'#abcdef',
			),
			'data that WordPress did not save' => array( 'twentytwentyfive', $style( '#123456' ), '#FFFFFF' ),
		);
	}

	/**
	 * @covers ::wp_get_site_logo_background
	 */
	public function test_plugins_can_change_the_background() {
		switch_theme( 'twentytwentyfive' );
		WP_Theme_JSON_Resolver::clean_cached_data();
		add_filter(
			'wp_theme_json_data_theme',
			static fn( $data ) => $data->update_with(
				array(
					'version' => 3,
					'styles'  => array( 'color' => array( 'background' => '#654321' ) ),
				)
			)
		);
		$this->assertSame( '#654321', wp_get_site_logo_background() );
	}
}
