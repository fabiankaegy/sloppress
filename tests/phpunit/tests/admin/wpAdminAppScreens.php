<?php
/**
 * Tests for the screens of the admin app that the server renders.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 */
class Tests_Admin_WpAdminAppScreens extends WP_UnitTestCase {

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	public function set_up() {
		parent::set_up();
		if ( ! function_exists( 'wp_admin_app_wp_admin_render_page' ) ) {
			$this->markTestSkipped( 'The Gutenberg build is not there.' );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'users' );
		$GLOBALS['_updated_user_settings'] = array();
	}

	public function tear_down() {
		unset( $GLOBALS['_updated_user_settings'], $GLOBALS['taxonomy'] );
		parent::tear_down();
	}

	/**
	 * @covers ::wp_get_admin_app_screens
	 *
	 * @dataProvider data_admins
	 *
	 * @param string   $screen_id The ID of a screen of the admin.
	 * @param string   $folder    The folder with the files of the admin.
	 * @param string[] $files     Some of its files.
	 */
	public function test_only_screens_that_exist_are_in_the_app( $screen_id, $folder, $files ) {
		set_current_screen( $screen_id );
		$screens = wp_get_admin_app_screens();

		foreach ( $files as $file ) {
			$this->assertArrayHasKey( $file, $screens );
		}
		foreach ( array_keys( $screens ) as $file ) {
			$this->assertFileExists( ABSPATH . "wp-admin/$folder$file" );
		}
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_admins() {
		return array(
			'a site'      => array( 'dashboard', '', array( 'users.php', 'options-general.php' ) ),
			'the network' => array( 'dashboard-network', 'network/', array( 'users.php', 'sites.php', 'settings.php' ) ),
			'a user'      => array( 'dashboard-user', 'user/', array( 'index.php', 'profile.php' ) ),
		);
	}

	/**
	 * @covers ::wp_get_admin_app_screens
	 */
	public function test_the_screens_about_networks_need_one() {
		$screens = wp_get_admin_app_screens();

		$this->assertSame( is_multisite(), isset( $screens['my-sites.php'] ) );
		// It only exists when the site can become a network.
		$this->assertArrayNotHasKey( 'network.php', $screens );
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

	/**
	 * @covers ::wp_admin_app_get_files
	 * @covers ::wp_get_admin_app_screens
	 */
	public function test_a_plugin_can_keep_a_classic_screen() {
		add_filter(
			'admin_app_screens',
			static function ( $screens ) {
				unset( $screens['users.php'] );
				return $screens;
			}
		);

		$files = wp_admin_app_get_files();
		$this->assertArrayNotHasKey( '/users.php', $files );
		$this->assertArrayHasKey( '/profile.php', $files );
	}

	/**
	 * @covers ::wp_admin_app_get_files
	 * @covers ::wp_get_admin_app_screen_setting
	 */
	public function test_a_user_can_choose_the_classic_screen() {
		$this->assertArrayHasKey( '/user-new.php', wp_admin_app_get_files() );

		$GLOBALS['_updated_user_settings'] = array( wp_get_admin_app_screen_setting( 'user-new.php' ) => 'classic' );

		$files = wp_admin_app_get_files();
		$this->assertArrayNotHasKey( '/user-new.php', $files );
		$this->assertArrayHasKey( '/users.php', $files );
	}

	/**
	 * Only links that show something can open in the app.
	 *
	 * @covers ::wp_admin_app_get_files
	 */
	public function test_the_app_knows_the_actions_that_only_show_something() {
		$files = wp_admin_app_get_files();

		$this->assertSame( array( 'editcomment' ), $files['/comment.php'] );
		$this->assertSame( array(), $files['/users.php'] );
	}

	/**
	 * @covers ::wp_admin_app_print_screen_data
	 */
	public function test_the_data_of_a_screen_is_safe_to_print() {
		$GLOBALS['pagenow'] = 'user-new.php';
		$GLOBALS['title']   = 'Users &#8220;</script>&#8221;';

		$html = get_echo( 'wp_admin_app_print_screen_data' );
		$this->assertSame( 1, substr_count( $html, '</script>' ) );

		$processor = new WP_HTML_Tag_Processor( $html );
		$processor->next_tag( 'script' );
		$data = json_decode( $processor->get_modifiable_text(), true );
		$this->assertSame( 'user-new.php', $data['file'] );
		$this->assertSame( 'Users “”', $data['title'] );
		$this->assertStringContainsString( 'admin_screen=classic', $data['classicUrl'] );
		$this->assertSame( array( 'account', 'access' ), wp_list_pluck( $data['form']['sections'], 'id' ) );
	}

	/**
	 * @dataProvider data_forms
	 *
	 * @covers ::wp_get_admin_app_form_layout
	 *
	 * @param string $file The name of the file.
	 */
	public function test_layouts_have_what_the_app_needs( $file ) {
		$GLOBALS['taxonomy'] = 'category';
		$layout              = wp_get_admin_app_form_layout( $file );
		$fields              = array();

		$this->assertNotEmpty( $layout['sections'] );
		foreach ( $layout['sections'] as $section ) {
			$this->assertNotEmpty( $section['id'] );
			$this->assertNotEmpty( $section['title'] );
			array_walk_recursive(
				$section['fields'],
				static function ( $field ) use ( &$fields ) {
					$fields[] = $field;
				}
			);
		}
		$this->assertSame( array_unique( $fields ), $fields, 'A field is in the layout twice.' );
		$this->assertSame( array(), array_diff( array_keys( $layout['fields'] ?? array() ), $fields ), 'A field is not in a section.' );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_forms() {
		return array(
			array( 'user-new.php' ),
			array( 'profile.php' ),
			array( 'user-edit.php' ),
			array( 'term.php' ),
			array( 'options-general.php' ),
			array( 'options-writing.php' ),
			array( 'options-reading.php' ),
			array( 'options-discussion.php' ),
			array( 'options-media.php' ),
			array( 'options-permalink.php' ),
			array( 'options-privacy.php' ),
		);
	}

	/**
	 * @dataProvider data_forms
	 *
	 * @covers ::wp_admin_app_get_settings_form_layout
	 *
	 * @param string $file The name of the file.
	 */
	public function test_settings_layouts_only_have_settings_of_the_screen( $file ) {
		$source = file_get_contents( ABSPATH . "wp-admin/$file" );
		foreach ( wp_admin_app_get_settings_form_layout( $file )['sections'] ?? array() as $section ) {
			array_walk_recursive(
				$section['fields'],
				function ( $field ) use ( $source ) {
					$this->assertMatchesRegularExpression( '/\b' . preg_quote( ltrim( $field, '.' ), '/' ) . '\b/', $source );
				}
			);
		}
		$this->assertTrue( true );
	}

	/**
	 * @covers ::wp_admin_app_get_general_settings_layout
	 */
	public function test_formats_of_a_plugin_are_options() {
		add_filter(
			'date_formats',
			static function ( $formats ) {
				$formats[] = 'Y';
				return $formats;
			}
		);

		$field = wp_get_admin_app_form_layout( 'options-general.php' )['fields']['date_format'];
		$this->assertSame( date_i18n( 'Y' ), $field['options']['Y'] );
	}

	/**
	 * @covers ::wp_get_admin_app_form_layout
	 */
	public function test_a_plugin_can_put_its_field_in_a_section() {
		add_filter(
			'admin_app_form_layout',
			static function ( $layout, $file ) {
				if ( 'profile.php' === $file ) {
					$layout['sections'][0]['fields'][] = 'my_plugin_pronouns';
				}
				return $layout;
			},
			10,
			2
		);

		$this->assertContains( 'my_plugin_pronouns', wp_get_admin_app_form_layout( 'profile.php' )['sections'][0]['fields'] );
		$this->assertNotContains( 'my_plugin_pronouns', wp_get_admin_app_form_layout( 'user-edit.php' )['sections'][0]['fields'] );
	}

	/**
	 * @covers ::wp_admin_app_get_items
	 * @covers ::wp_admin_app_get_plugin_items
	 */
	public function test_plugins_have_their_version_and_author() {
		$GLOBALS['wp_list_table'] = (object) array(
			'items' => array(
				'a/a.php' => array(
					'Version'   => '1.2',
					'Author'    => '<a href="https://example.org">A &amp; B</a>',
					'AuthorURI' => 'javascript:alert(1)',
					'icons'     => array(
						'1x'  => 'https://example.org/1x.png',
						'svg' => 'https://example.org/icon.svg',
					),
				),
				'b.php'   => array(),
			),
		);

		$items = wp_admin_app_get_items( 'plugins.php' );
		unset( $GLOBALS['wp_list_table'] );

		$this->assertSame(
			array(
				'version'   => '1.2',
				'author'    => 'A & B',
				'authorUrl' => '',
				'icon'      => 'https://example.org/icon.svg',
			),
			$items['a/a.php']
		);
		$this->assertSame( '', $items['b.php']['icon'] );
	}

	/**
	 * @covers ::wp_admin_app_get_theme_items
	 */
	public function test_themes_have_the_actions_that_the_user_can_do() {
		// A site of a network can only use some themes.
		add_filter( 'network_allowed_themes', static fn() => array( 'twentyten' => true ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$GLOBALS['themes'] = wp_prepare_themes_for_js();
		$items             = wp_admin_app_get_items( 'themes.php' );
		$active            = $items[ get_stylesheet() ];
		$other             = current( array_filter( $items, static fn( $item ) => ! $item['isActive'] ) );

		$this->assertTrue( $active['isActive'] );
		$this->assertObjectNotHasProperty( 'activate', $active['actions'] );
		$this->assertStringContainsString( 'action=activate&', $other['actions']->activate );
		$this->assertStringNotContainsString( '&amp;', $other['actions']->activate );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$GLOBALS['themes'] = wp_prepare_themes_for_js();
		$items             = wp_admin_app_get_items( 'themes.php' );
		unset( $GLOBALS['themes'] );
		$this->assertEmpty( (array) $items[ $other['id'] ]['actions'] );
	}

	/**
	 * @covers ::wp_admin_app_get_tool_items
	 */
	public function test_tools_are_the_ones_of_the_user() {
		$GLOBALS['submenu']['tools.php'] = array(
			array( 'Available Tools', 'edit_posts', 'tools.php' ),
			array( 'Import', 'import', 'import.php' ),
			array( 'Site Health <span class="menu-counter">2</span>', 'edit_posts', 'site-health.php' ),
			array( 'Redirects', 'edit_posts', 'my-redirects' ),
		);
		$GLOBALS['_parent_pages']        = array( 'my-redirects' => 'tools.php' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$items = wp_admin_app_get_items( 'tools.php' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$editor_items = wp_admin_app_get_items( 'tools.php' );
		unset( $GLOBALS['submenu'], $GLOBALS['_parent_pages'] );

		$this->assertSame( array( 'import.php', 'site-health.php', 'my-redirects' ), array_keys( $items ) );
		$this->assertSame( 'Site Health', $items['site-health.php']['title'] );
		$this->assertSame( admin_url( 'tools.php?page=my-redirects' ), $items['my-redirects']['url'] );
		$this->assertArrayNotHasKey( 'import.php', $editor_items );
	}

	/**
	 * @covers ::wp_admin_app_get_network_theme_items
	 */
	public function test_themes_of_the_network_have_their_screenshot() {
		set_current_screen( 'themes-network' );
		$theme                    = wp_get_theme( 'twentyten' );
		$GLOBALS['wp_list_table'] = (object) array( 'items' => array( $theme ) );
		$items                    = wp_admin_app_get_items( 'themes.php' );
		unset( $GLOBALS['wp_list_table'] );

		$this->assertSame( $theme->get( 'Version' ), $items['twentyten']['version'] );
		$this->assertSame( $theme->get_screenshot(), $items['twentyten']['icon'] );
	}

	/**
	 * @group ms-required
	 *
	 * @covers ::wp_admin_app_get_site_items
	 * @covers ::wp_admin_app_get_site_date
	 */
	public function test_sites_have_their_title_and_dates() {
		$site_id = self::factory()->blog->create(
			array(
				'title'   => 'Letters &amp; Co',
				'options' => array( 'date_format' => 'j. n.' ),
			)
		);
		update_option( 'date_format', 'Y' );
		$site                     = get_site( $site_id );
		$site->last_updated       = '0000-00-00 00:00:00';
		$GLOBALS['wp_list_table'] = (object) array( 'items' => array( $site ) );
		$items                    = wp_admin_app_get_items( 'sites.php' );
		unset( $GLOBALS['wp_list_table'] );

		$this->assertSame(
			array(
				'name'       => 'Letters & Co',
				// The format of the current site.
				'registered' => mysql2date( 'Y', $site->registered ),
				'updated'    => '',
			),
			$items[ $site_id ]
		);
	}

	/**
	 * @covers ::wp_admin_app_get_network_user_items
	 */
	public function test_users_of_the_network_have_their_date() {
		$user = self::factory()->user->create_and_get(
			array(
				'user_login'      => 'ada',
				'user_registered' => '2024-02-03 04:05:06',
			)
		);
		update_option( 'date_format', 'j. n. Y' );
		set_current_screen( 'users-network' );
		$GLOBALS['wp_list_table'] = (object) array( 'items' => array( $user ) );
		$items                    = wp_admin_app_get_items( 'users.php' );
		unset( $GLOBALS['wp_list_table'] );

		$this->assertSame( array( 'ada' => array( 'registered' => '3. 2. 2024' ) ), $items );
	}

	/**
	 * @covers ::wp_admin_app_get_media_items
	 */
	public function test_files_have_their_name_type_and_image() {
		$file  = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/uploads/small-audio.mp3' );
		$image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$query = $GLOBALS['wp_query'];
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The list table uses it.
		$GLOBALS['wp_query'] = new WP_Query(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				'post__in'    => array( $file, $image ),
			)
		);
		$items               = wp_admin_app_get_items( 'upload.php' );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['wp_query'] = $query;

		$this->assertSame( 'audio', $items[ $file ]['type'] );
		$this->assertSame( 'mp3', $items[ $file ]['format'] );
		$this->assertSame( '', $items[ $file ]['image'] );
		$this->assertSame( wp_get_attachment_url( $file ), $items[ $file ]['url'] );
		$this->assertSame( 'image', $items[ $image ]['type'] );
		$this->assertSame( wp_get_attachment_image_url( $image, 'medium' ), $items[ $image ]['image'] );
		$this->assertNotSame( '', $items[ $image ]['size'] );

		wp_delete_attachment( $file, true );
		wp_delete_attachment( $image, true );
	}

	/**
	 * @covers ::wp_admin_app_filter_attachment_link
	 */
	public function test_links_to_files_have_the_post_type() {
		$file = self::factory()->attachment->create_object( 'a.jpg' );
		$post = self::factory()->post->create();

		$this->assertStringEndsWith( '&amp;post_type=attachment', get_edit_post_link( $file ) );
		$this->assertStringEndsWith( '&post_type=attachment', get_edit_post_link( $file, 'raw' ) );
		$this->assertStringNotContainsString( 'post_type', get_edit_post_link( $post ) );

		set_current_screen( 'front' );
		$this->assertStringNotContainsString( 'post_type', get_edit_post_link( $file ) );
	}

	/**
	 * @covers ::wp_admin_app_show_screen
	 *
	 * @dataProvider data_post_types
	 *
	 * @param string $post_type   The type of the post.
	 * @param bool   $is_expected Whether the app has a screen for it.
	 */
	public function test_only_files_have_a_screen_for_one_post( $post_type, $is_expected ) {
		// Showing the screen adds these.
		remove_all_actions( 'all_admin_notices' );
		$GLOBALS['pagenow'] = 'post.php';
		$_GET['action']     = 'edit';
		set_current_screen( $post_type );
		unset( $_GET['action'], $GLOBALS['pagenow'] );

		$this->assertSame( $is_expected, (bool) has_action( 'all_admin_notices', 'wp_admin_app_print_screen' ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_post_types() {
		return array(
			'a file' => array( 'attachment', true ),
			'a post' => array( 'post', false ),
		);
	}

	/**
	 * @covers ::wp_admin_app_prepare_media_library
	 */
	public function test_the_media_library_prints_a_list_for_users_of_the_grid() {
		update_user_option( get_current_user_id(), 'media_library_mode', 'grid' );
		$_GET['mode'] = 'grid';
		wp_admin_app_prepare_media_library();

		$this->assertArrayNotHasKey( 'mode', $_GET );
		$this->assertSame( 'list', get_user_option( 'media_library_mode' ) );
		$this->assertSame( 48, get_user_option( 'upload_per_page' ) );
		update_user_option( get_current_user_id(), 'upload_per_page', 7 );
		$this->assertEquals( 7, get_user_option( 'upload_per_page' ) );
	}

	/**
	 * @covers ::wp_admin_app_get_items
	 */
	public function test_other_screens_have_no_items() {
		$this->assertSame( array(), wp_admin_app_get_items( 'users.php' ) );
	}

	/**
	 * @covers ::wp_admin_app_show_screen
	 */
	public function test_the_progress_of_an_update_is_not_in_the_app() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		remove_all_actions( 'all_admin_notices' );
		$GLOBALS['pagenow'] = 'update-core.php';
		$_GET['action']     = 'do-plugin-upgrade';
		wp_admin_app_show_screen();
		unset( $_GET['action'], $GLOBALS['pagenow'] );

		$this->assertFalse( has_action( 'all_admin_notices', 'wp_admin_app_print_screen' ) );
	}
}
