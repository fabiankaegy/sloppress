<?php

/**
 * Tests the fonts in the admin app.
 *
 * @group admin
 * @group fonts
 */
class Tests_Admin_WpAdminAppFonts extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		switch_theme( 'block-theme' );
		set_current_screen( 'font-library' );
		add_filter( 'wp_theme_json_data_theme', array( $this, 'add_theme_font' ) );
		WP_Theme_JSON_Resolver::clean_cached_data();
	}

	public function tear_down() {
		WP_Font_Library::get_instance()->unregister_font_collection( 'test-collection' );
		$_GET = array();
		remove_filter( 'wp_theme_json_data_theme', array( $this, 'add_theme_font' ) );
		WP_Theme_JSON_Resolver::clean_cached_data();
		parent::tear_down();
	}

	public function add_theme_font( $theme_json ) {
		return $theme_json->update_with(
			array(
				'version'  => 3,
				'settings' => array(
					'typography' => array(
						'fontFamilies' => array(
							array(
								'name'       => 'Harbour',
								'slug'       => 'harbour',
								'fontFamily' => 'Harbour, serif',
								'fontFace'   => array(
									array(
										'fontFamily' => 'Harbour',
										'fontStyle'  => 'italic',
										'fontWeight' => '700',
										'src'        => array( 'file:./assets/harbour-bold-italic.woff2' ),
									),
									array(
										'fontFamily' => 'Harbour',
										'fontStyle'  => 'normal',
										'fontWeight' => '400',
										'src'        => array( 'file:./assets/harbour.woff2' ),
									),
								),
							),
						),
					),
				),
			)
		);
	}

	private function install_font() {
		$id = self::factory()->post->create(
			array(
				'post_type'    => 'wp_font_family',
				'post_title'   => 'Lantern',
				'post_name'    => 'lantern',
				'post_content' => wp_json_encode( array( 'fontFamily' => 'Lantern' ) ),
			)
		);
		foreach ( array( '400', '800' ) as $weight ) {
			self::factory()->post->create(
				array(
					'post_type'    => 'wp_font_face',
					'post_parent'  => $id,
					'post_title'   => $weight,
					'post_content' => wp_json_encode(
						array(
							'fontFamily' => 'Lantern',
							'fontStyle'  => 'normal',
							'fontWeight' => $weight,
							'src'        => "https://example.org/lantern-$weight.woff2",
						)
					),
				)
			);
		}
		return $id;
	}

	private function get_font( $id ) {
		return array_column( wp_admin_app_get_fonts_screen()['fonts'], null, 'id' )[ $id ] ?? null;
	}

	/**
	 * Returns the fonts in the global styles of the user, by their source.
	 */
	private function get_saved() {
		$post = get_post( WP_Theme_JSON_Resolver::get_user_global_styles_post_id() );
		return json_decode( $post->post_content, true )['settings']['typography']['fontFamilies'] ?? array();
	}

	/**
	 * @covers ::wp_admin_app_get_fonts
	 */
	public function test_the_library_has_the_fonts_of_the_theme_and_the_installed_ones() {
		$this->install_font();

		$theme = $this->get_font( 'theme/harbour' );
		$this->assertSame( array( 'normal 400', 'italic 700' ), array_column( $theme['faces'], 'key' ), 'The upright style is first.' );
		$this->assertEqualSets( array( 'normal 400', 'italic 700' ), $theme['active'] );
		$this->assertFalse( $theme['canDelete'] );

		$installed = $this->get_font( 'custom/lantern' );
		$this->assertSame( array( 'normal 400', 'normal 800' ), array_column( $installed['faces'], 'key' ) );
		$this->assertSame( array(), $installed['active'], 'Nobody turned it on.' );
		$this->assertTrue( $installed['canDelete'] );
	}

	/**
	 * @covers ::wp_admin_app_get_font_faces_css
	 */
	public function test_the_fonts_load_on_the_screen() {
		$this->install_font();
		$css = wp_admin_app_get_fonts_screen()['css'];

		$this->assertStringContainsString( 'font-family:Harbour', $css );
		$this->assertStringContainsString( get_theme_file_uri( 'assets/harbour.woff2' ), $css );
		$this->assertStringContainsString( 'https://example.org/lantern-800.woff2', $css );
		$this->assertStringNotContainsString( '<', $css );
	}

	/**
	 * @covers ::wp_admin_app_save_fonts
	 */
	public function test_saving_changes_only_the_fonts() {
		$this->install_font();
		// In a network, only its administrators can save all settings. The one of a site must not lose them.
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
			kses_init();
		}
		$request = new WP_REST_Request( 'POST', '/wp/v2/global-styles/' . WP_Theme_JSON_Resolver::get_user_global_styles_post_id() );
		$request->set_param( 'styles', array( 'color' => array( 'text' => '#123456' ) ) );
		$request->set_param( 'settings', array( 'color' => array( 'custom' => false ) ) );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		if ( is_multisite() ) {
			revoke_super_admin( get_current_user_id() );
			kses_init();
		}

		$this->assertNull(
			wp_admin_app_save_fonts(
				array(
					'theme/harbour'  => array( 'normal 400' ),
					'custom/lantern' => array( 'normal 800' ),
				)
			)
		);

		$this->assertSame( array( 'normal 400' ), $this->get_font( 'theme/harbour' )['active'] );
		$this->assertSame( array( 'normal 800' ), $this->get_font( 'custom/lantern' )['active'] );
		$config = json_decode( get_post( WP_Theme_JSON_Resolver::get_user_global_styles_post_id() )->post_content, true );
		$this->assertSame( '#123456', $config['styles']['color']['text'] );
		$this->assertFalse( $config['settings']['color']['custom'] );
	}

	/**
	 * @covers ::wp_admin_app_save_active_fonts
	 */
	public function test_a_font_that_wordpress_does_not_accept_is_an_error() {
		$id = $this->install_font();
		kses_remove_filters();
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'Lantern & Co',
			)
		);
		add_filter( 'map_meta_cap', static fn( $caps, $cap ) => 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps, 10, 2 );
		kses_init();
		$error = wp_admin_app_save_fonts( array( 'custom/lantern' => array( 'normal 400' ) ) );
		kses_remove_filters();

		$this->assertWPError( $error );
		$this->assertStringContainsString( 'lantern', $error->get_error_message() );
	}

	/**
	 * @covers ::wp_admin_app_save_active_fonts
	 */
	public function test_the_site_follows_the_theme_again_when_all_its_styles_are_on() {
		wp_admin_app_save_fonts( array( 'theme/harbour' => array() ) );
		$this->assertSame( array(), $this->get_font( 'theme/harbour' )['active'] );
		$this->assertArrayHasKey( 'theme', $this->get_saved() );

		wp_admin_app_save_fonts( array( 'theme/harbour' => array( 'normal 400', 'italic 700' ) ) );
		$this->assertCount( 2, $this->get_font( 'theme/harbour' )['active'] );
		$this->assertArrayNotHasKey( 'theme', $this->get_saved() );
	}

	/**
	 * @covers ::wp_admin_app_delete_font
	 */
	public function test_deleting_a_font_also_turns_it_off() {
		$id = $this->install_font();
		wp_admin_app_save_fonts( array( 'custom/lantern' => array( 'normal 400' ) ) );

		$this->assertNull( wp_admin_app_delete_font( 'custom/lantern' ) );

		$this->assertNull( get_post( $id ) );
		$this->assertNull( $this->get_font( 'custom/lantern' ) );
		$this->assertSame( array(), $this->get_saved()['custom'] ?? array() );
	}

	/**
	 * @dataProvider data_functions
	 */
	public function test_functions_check_the_user( $name, ...$args ) {
		wp_admin_app_register_font_functions();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 'not_allowed', wp_admin_app_call_function( $name, $args )->get_error_code() );
	}

	public function data_functions() {
		return array(
			array( 'fonts/save', array( 'theme/harbour' => array() ) ),
			array( 'fonts/delete', 'custom/lantern' ),
			array( 'fonts/allow-collection', 'google-fonts', true ),
		);
	}

	/**
	 * @covers ::wp_admin_app_get_font_collection
	 */
	public function test_a_collection_is_searched_on_the_server() {
		$families = array();
		for ( $index = 1; $index <= 25; $index++ ) {
			$families[] = array(
				'font_family_settings' => array(
					'name'       => "Font $index",
					'slug'       => "font-$index",
					'fontFamily' => "Font $index",
				),
				'categories'           => array( $index % 2 ? 'serif' : 'display' ),
			);
		}
		wp_register_font_collection(
			'test-collection',
			array(
				'name'          => 'Test collection',
				'font_families' => $families,
				'categories'    => array(
					array(
						'name' => 'Serif',
						'slug' => 'serif',
					),
				),
			)
		);

		$_GET       = array(
			'collection' => 'test-collection',
			'category'   => 'serif',
			'per_page'   => '10',
			'paged'      => '2',
		);
		$collection = wp_admin_app_get_fonts_screen()['collection'];
		$this->assertSame( 13, $collection['total'] );
		$this->assertSame( array( 'Font 21', 'Font 23', 'Font 25' ), array_column( $collection['fonts'], 'name' ) );

		$_GET       = array(
			'collection' => 'test-collection',
			's'          => 'font 2',
		);
		$collection = wp_admin_app_get_fonts_screen()['collection'];
		$this->assertSame( 7, $collection['total'] );
	}

	/**
	 * @covers ::wp_admin_app_allow_font_collection
	 */
	public function test_google_fonts_need_a_permission() {
		$_GET = array( 'collection' => 'google-fonts' );
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'test', 'No requests.' ) );

		$this->assertFalse( wp_admin_app_get_fonts_screen()['collection']['isAllowed'] );

		wp_admin_app_allow_font_collection( 'google-fonts', true );
		$collection = wp_admin_app_get_fonts_screen()['collection'];
		$this->assertTrue( $collection['isAllowed'] );
		$this->assertNotEmpty( $collection['error'], 'It says when the list can not be loaded.' );

		wp_admin_app_allow_font_collection( 'google-fonts', false );
		$this->assertFalse( wp_admin_app_get_fonts_screen()['collection']['isAllowed'] );
	}
}
