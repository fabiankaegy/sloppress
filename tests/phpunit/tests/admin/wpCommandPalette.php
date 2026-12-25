<?php
/**
 * Tests for the index of the command palette.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 */
class Tests_Admin_WpCommandPalette extends WP_UnitTestCase {

	private static $admin;
	private static $author;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		self::$admin  = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$author = $factory->user->create( array( 'role' => 'author' ) );
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::$admin );
	}

	public function tear_down() {
		unset( $GLOBALS['wp_admin_commands'], $GLOBALS['wp_settings_sections'], $GLOBALS['wp_settings_fields'], $GLOBALS['plugin_page'], $GLOBALS['wp_actions']['admin_head'], $_REQUEST['tag_ID'], $_REQUEST['user_id'] );
		$GLOBALS['pagenow'] = 'index.php';
		remove_theme_support( 'custom-logo' );
		parent::tear_down();
	}

	/**
	 * Returns the index for one screen of the Settings menu, keyed by name.
	 *
	 * @param string $file  The file, or the address of a screen of a plugin.
	 * @param string $label The label of the screen.
	 */
	private function get_index( $file, $label = 'Screen' ) {
		$index = wp_get_command_index(
			array(
				array(
					'name'  => 'options-general.php',
					'label' => 'Settings',
					'url'   => 'options-general.php',
					'menu'  => 'options-general.php',
				),
				array(
					'name'   => "options-general.php-$file",
					'label'  => "Settings > $label",
					'title'  => $label,
					'parent' => 'Settings',
					'menu'   => 'options-general.php',
					'url'    => $file,
				),
			)
		);
		return array_column( $index, null, 'name' );
	}

	/**
	 * @covers ::wp_get_command_index
	 * @covers ::wp_get_layout_commands
	 */
	public function test_has_the_settings_of_a_screen() {
		$index = $this->get_index( 'options-general.php', 'General' );

		$this->assertArrayNotHasKey( 'options-general.php', $index, 'The menu and its first screen have the same address.' );
		$setting = $index['options-general.php#timezone_string'];
		$this->assertSame( 'setting', $setting['type'] );
		$this->assertSame( 'options-general.php#setting=timezone_string', $setting['url'] );
		$this->assertSame( 'Settings › General', $setting['path'] );
	}

	/**
	 * @covers ::wp_get_command_index
	 */
	public function test_the_first_screen_of_a_menu_has_its_name() {
		$index = wp_get_command_index(
			array(
				array(
					'name'  => 'upload.php',
					'label' => 'Media',
					'url'   => 'upload.php',
					'menu'  => 'upload.php',
				),
				array(
					'name'   => 'upload.php-upload.php',
					'label'  => 'Media > Library',
					'title'  => 'Library',
					'parent' => 'Media',
					'url'    => 'upload.php',
					'menu'   => 'upload.php',
				),
			)
		);

		$this->assertCount( 1, $index );
		$this->assertSame( 'Media', $index[0]['label'] );
		$this->assertArrayNotHasKey( 'path', $index[0] );
		$this->assertSame( 'upload.php', $index[0]['menu'] );
		$this->assertStringStartsWith( 'Library, images', $index[0]['keywords'], 'People still find it with its own name.' );
		$this->assertArrayNotHasKey( 'other', $index[0] );
	}

	/**
	 * @covers ::wp_get_menu_icons
	 */
	public function test_has_the_icons_of_the_menu() {
		$before          = $GLOBALS['menu'] ?? null;
		$svg             = 'data:image/svg+xml;base64,PHN2Zy8+';
		$GLOBALS['menu'] = array(
			array( 'Posts', 'read', 'edit.php', '', 'menu-top', 'menu-posts', 'dashicons-admin-post' ),
			array( 'Shop', 'read', 'shop', '', 'menu-top', 'menu-shop', $svg ),
			array( 'Old', 'read', 'old', '', 'menu-top', 'menu-old', 'dashicons-not-a-real-one' ),
			array( 'None', 'read', 'none', '', 'menu-top', 'menu-none', 'none' ),
			array( '', 'read', 'separator1', '', 'wp-menu-separator' ),
		);
		$icons           = wp_get_menu_icons();
		$GLOBALS['menu'] = $before;

		$this->assertSame( array( 'edit.php', 'shop', 'old' ), array_keys( $icons ) );
		$this->assertStringStartsWith( '<svg', $icons['edit.php'] );
		$this->assertSame( $svg, $icons['shop'] );
		$this->assertSame( 'dashicons-not-a-real-one', $icons['old'] );
	}

	/**
	 * The index has the settings of all plugins, so the other results have to work without one of them.
	 *
	 * @covers ::wp_get_command_index
	 */
	public function test_a_plugin_that_fails_only_takes_its_settings_away() {
		add_filter(
			'admin_app_form_layout',
			static function () {
				throw new Error( 'A plugin fails.' );
			}
		);
		$log   = ini_set( 'error_log', '/dev/null' );
		$index = $this->get_index( 'options-general.php', 'General' );
		ini_set( 'error_log', $log );

		$this->assertArrayHasKey( 'options-general.php-options-general.php', $index );
		$this->assertArrayNotHasKey( 'options-general.php#timezone_string', $index );
	}

	/**
	 * @covers ::wp_get_command_index
	 */
	public function test_leaves_out_a_screen_without_a_label() {
		$this->assertArrayNotHasKey( 'options-general.php-options-reading.php', $this->get_index( 'options-reading.php', '' ) );
	}

	/**
	 * A setting without a label would be missing in the palette, for example a new one of upstream.
	 *
	 * @dataProvider data_settings_screens
	 *
	 * @covers ::wp_get_layout_commands
	 * @covers ::wp_get_setting_words
	 *
	 * @param string $file The file.
	 */
	public function test_every_setting_has_a_label( $file ) {
		add_theme_support( 'custom-logo' );
		update_option( 'link_manager_enabled', 1 );
		update_option( 'upload_path', 'files' );
		$index  = $this->get_index( $file );
		$words  = wp_get_setting_words();
		$layout = wp_get_admin_app_form_layout( wp_admin_app_get_file_path( $file ) );
		$this->assertNotEmpty( $layout['sections'] );
		foreach ( $layout['sections'] as $section ) {
			foreach ( wp_flatten_layout_fields( $section['fields'] ) as $name ) {
				if ( ! ( $words[ $name ]['is_available'] ?? true ) ) {
					// It is not on every site, such as the ones of a network.
					continue;
				}
				$this->assertArrayHasKey( "$file#$name", $index, "$name needs words in wp_get_setting_words()." );
			}
		}
	}

	public static function data_settings_screens() {
		return array_map(
			static fn ( $name ) => array( "options-$name.php" ),
			array( 'general', 'writing', 'reading', 'discussion', 'media' )
		);
	}

	/**
	 * @covers ::wp_get_registered_setting_commands
	 */
	public function test_has_the_settings_of_plugins() {
		add_settings_section( 'acme', 'Shipping &amp; returns', '__return_empty_string', 'reading' );
		add_settings_field( 'acme_days', 'Days to <em>return</em>', '__return_empty_string', 'reading', 'acme', array( 'label_for' => 'acme-days' ) );
		add_settings_field( 'acme_empty', '', '__return_empty_string', 'reading', 'acme' );

		$index = $this->get_index( 'options-reading.php', 'Reading' );
		$this->assertSame(
			array(
				'name'  => 'options-reading.php#acme-days',
				'label' => 'Days to return',
				'url'   => 'options-reading.php#setting=acme-days',
				'type'  => 'setting',
				'path'  => 'Settings › Reading',
				'about' => 'Shipping & returns',
			),
			$index['options-reading.php#acme-days']
		);
		$this->assertArrayNotHasKey( 'options-reading.php#acme_empty', $index );
	}

	/**
	 * @covers ::wp_remember_settings_screen
	 */
	public function test_learns_on_which_screen_the_settings_of_a_plugin_are() {
		add_settings_section( 'acme', 'Acme', '__return_empty_string', 'acme-page' );
		add_settings_field( 'acme_days', 'Days', '__return_empty_string', 'acme-page', 'acme' );
		$url = 'options-general.php?page=acme-screen';
		$this->assertArrayNotHasKey( 'acme-screen#acme_days', $this->get_index( $url ) );

		$GLOBALS['plugin_page']              = 'acme-screen';
		$GLOBALS['wp_actions']['admin_head'] = 1;
		get_echo( 'do_settings_sections', array( 'acme-page' ) );
		$this->assertSame( "$url#setting=acme_days", $this->get_index( $url )['acme-screen#acme_days']['url'] );
	}

	/**
	 * @covers ::wp_register_command
	 */
	public function test_plugins_can_add_a_command() {
		wp_register_command(
			'acme/export',
			array(
				'label'      => 'Export orders',
				'url'        => 'admin.php?page=acme',
				'keywords'   => array( 'csv', 'download' ),
				'capability' => 'edit_posts',
			)
		);
		wp_register_command(
			'acme/keys',
			array(
				'label' => 'Keys',
				'url'   => 'admin.php?page=acme-keys',
			)
		);
		$this->assertSame( 'csv, download', $this->get_index( 'options-reading.php' )['acme/export']['keywords'] );
		$this->assertArrayHasKey( 'acme/keys', $this->get_index( 'options-reading.php' ) );

		wp_set_current_user( self::$author );
		$this->assertArrayHasKey( 'acme/export', $this->get_index( 'options-reading.php' ) );
		$this->assertArrayNotHasKey( 'acme/keys', $this->get_index( 'options-reading.php' ) );
	}

	/**
	 * @covers ::wp_register_command
	 *
	 * @expectedIncorrectUsage wp_register_command
	 */
	public function test_a_command_needs_an_address() {
		wp_register_command( 'acme/export', array( 'label' => 'Export' ) );
		$this->assertArrayNotHasKey( 'acme/export', $this->get_index( 'options-reading.php' ) );
	}

	/**
	 * @covers ::wp_get_create_commands
	 */
	public function test_offers_to_add_what_the_user_can_add() {
		$this->assertSame( array( 'Add Page', 'Add Post' ), array_column( wp_get_create_commands(), 'label' ) );
		wp_set_current_user( self::$author );
		$this->assertSame( array( 'Add Post' ), array_column( wp_get_create_commands(), 'label' ) );
	}

	/**
	 * @covers ::wp_get_current_command_item
	 */
	public function test_knows_what_is_open() {
		$post = self::factory()->post->create_and_get( array( 'post_title' => 'Harbour &amp; pier' ) );

		$GLOBALS['pagenow'] = 'post.php';
		$GLOBALS['post']    = $post;
		$item               = wp_get_current_command_item();
		$this->assertSame( "post-$post->ID", $item['name'] );
		$this->assertSame( 'Harbour & pier', $item['label'] );

		$GLOBALS['pagenow'] = 'term.php';
		$_REQUEST['tag_ID'] = self::factory()->category->create( array( 'name' => 'Boats' ) );
		$this->assertSame( 'Boats', wp_get_current_command_item()['label'] );

		if ( is_multisite() ) {
			grant_super_admin( self::$admin );
		}
		$GLOBALS['pagenow']  = 'user-edit.php';
		$_REQUEST['user_id'] = self::$author;
		$this->assertSame( 'user-' . self::$author, wp_get_current_command_item()['name'] );

		$GLOBALS['pagenow'] = 'index.php';
		$this->assertNull( wp_get_current_command_item() );
	}

	/**
	 * Makes the admin menu of a screen.
	 *
	 * @param string $posts  The label of the posts.
	 * @param string $screen The address of the screen.
	 */
	private function set_menu( $posts = 'Posts', $screen = '/wp-admin/index.php' ) {
		$GLOBALS['menu']    = array(
			array( $posts, 'edit_posts', 'edit.php', '', '', '', 'dashicons-admin-post' ),
			array( 'Appearance', 'switch_themes', 'themes.php', '', '', '', 'dashicons-admin-appearance' ),
		);
		$GLOBALS['submenu'] = array(
			'themes.php' => array(
				array( 'Themes', 'switch_themes', 'themes.php' ),
				array( 'Customize', 'customize', 'customize.php?return=' . urlencode( $screen ) ),
			),
		);
	}

	/**
	 * The browser keeps the index until the version changes, so it has to be the same on all screens.
	 *
	 * @covers ::wp_get_command_index_version
	 * @covers ::wp_get_menu_screens
	 */
	public function test_the_index_is_the_same_on_all_screens() {
		$this->set_menu( 'Posts <span class="count-2">2</span>' );
		$version = wp_get_command_index_version();
		$index   = wp_get_menu_screens();
		$this->assertContains( 'customize.php', array_column( $index, 'url' ) );

		$this->set_menu( 'Posts <span class="count-3">3</span>', '/wp-admin/users.php' );
		$this->assertSame( $version, wp_get_command_index_version() );
		$this->assertSame( $index, wp_get_menu_screens() );
	}

	/**
	 * @covers ::wp_get_command_index_version
	 *
	 * @dataProvider data_changes
	 *
	 * @param callable $change Changes something that the index depends on.
	 */
	public function test_the_version_changes_with_the_index( $change ) {
		$this->set_menu();
		$version = wp_get_command_index_version();
		$change( $this, self::$author );
		$this->assertNotSame( $version, wp_get_command_index_version() );
	}

	public function data_changes() {
		return array(
			'a label in the menu'      => array(
				static function () {
					$GLOBALS['menu'][0][0] = 'Articles';
				},
			),
			'a label in an element'    => array(
				static function () {
					$GLOBALS['menu'][0][0] = '<b>Posts</b>';
				},
			),
			'a new screen'             => array(
				static function () {
					$GLOBALS['submenu']['themes.php'][] = array( 'Fonts', 'edit_theme_options', 'fonts' );
				},
			),
			'an icon'                  => array(
				static function () {
					$GLOBALS['menu'][0][6] = 'dashicons-star-filled';
				},
			),
			'another user'             => array( fn( $test, $author ) => wp_set_current_user( $author ) ),
			'a right of the user'      => array( fn() => wp_get_current_user()->add_cap( 'my_plugin_edit' ) ),
			'the active plugins'       => array( fn() => update_option( 'active_plugins', array( 'my-plugin/my-plugin.php' ) ) ),
			'a command of a plugin'    => array(
				fn() => wp_register_command(
					'my-plugin/export',
					array(
						'label' => 'Export',
						'url'   => 'tools.php',
					)
				),
			),
			'the settings of a screen' => array( fn() => update_option( WP_SETTINGS_SCREENS_OPTION, array( 'my-page' => 'my-plugin' ) ) ),
		);
	}

	/**
	 * @covers ::wp_get_menu_screens
	 */
	public function test_only_has_the_screens_of_the_user() {
		$this->set_menu();
		wp_set_current_user( self::$author );
		$this->assertSame( array( 'edit.php' ), array_column( wp_get_menu_screens(), 'url' ) );
	}

	/**
	 * @covers ::wp_enqueue_command_palette_assets
	 */
	public function test_the_index_is_not_in_the_page() {
		$this->set_menu();
		wp_enqueue_command_palette_assets();
		$script = wp_scripts()->get_data( 'wp-core-commands', 'data' );
		$this->assertStringContainsString( wp_get_command_index_version(), $script );
		$this->assertStringContainsString( 'admin.php?action=wp-command-index', $script );
		$this->assertStringNotContainsString( 'themes.php', $script );
	}

	/**
	 * @covers ::wp_get_site_commands
	 * @covers ::wp_enqueue_command_palette_with_index
	 * @group ms-required
	 */
	public function test_leads_to_the_other_sites_of_a_network() {
		$this->set_menu();
		$site  = self::factory()->blog->create(
			array(
				'path'    => '/studio/',
				'title'   => 'Studio & Shop',
				'user_id' => self::$author,
			)
		);
		$other = self::factory()->blog->create( array( 'path' => '/other/' ) );
		wp_set_current_user( self::$author );
		$version = wp_get_command_index_version();

		$items = array_column( wp_get_site_commands(), 'url', 'label' );
		$this->assertSame( array( 'Studio & Shop' => get_admin_url( $site ) ), $items, 'Only the sites of the user, without the one that is open.' );
		add_user_to_blog( $other, self::$author, 'editor' );
		$this->assertNotSame( $version, wp_get_command_index_version() );

		$get_recents = static function () {
			wp_enqueue_command_palette_with_index();
			preg_match( '/"recents":"([^"]+)"/', wp_scripts()->get_data( 'wp-core-commands', 'data' ), $match );
			return $match[1];
		};
		$here        = $get_recents();
		switch_to_blog( $site );
		$there = $get_recents();
		restore_current_blog();
		$this->assertNotSame( $here, $there, 'Sites in folders share the storage of the browser.' );

		grant_super_admin( self::$admin );
		wp_set_current_user( self::$admin );
		$this->assertContains( network_admin_url(), array_column( wp_get_site_commands(), 'url' ) );
		revoke_super_admin( self::$admin );
	}

	/**
	 * @covers ::wp_get_command_index
	 * @covers ::wp_get_create_commands
	 */
	public function test_the_personal_dashboard_has_no_content() {
		switch_theme( 'block-theme' );
		$this->assertContains( 'core/edit-site/open-template-parts', array_column( wp_get_command_index( array() ), 'name' ) );
		set_current_screen( 'dashboard-user' );
		$this->assertNotContains( 'core/edit-site/open-template-parts', array_column( wp_get_command_index( array() ), 'name' ) );
		$this->assertSame( array(), wp_get_create_commands() );
	}

	/**
	 * Returns what the end of a screen has: the scripts of the page, and those that wait with the palette.
	 *
	 * @param callable $enqueue Adds the scripts of a plugin.
	 * @return string[] The HTML of both.
	 */
	private function get_footer( $enqueue ) {
		$wp_scripts            = $GLOBALS['wp_scripts'] ?? null;
		$GLOBALS['wp_scripts'] = null;
		remove_all_actions( 'admin_print_footer_scripts' );
		add_action( 'admin_print_footer_scripts', '_wp_footer_scripts' );
		wp_enqueue_command_palette_assets();
		$enqueue();
		get_echo( 'wp_print_command_palette_loader' );
		$html                  = get_echo( 'do_action', array( 'admin_print_footer_scripts' ) );
		$GLOBALS['wp_scripts'] = $wp_scripts;
		return explode( '<template class="wp-command-palette-scripts">', $html ) + array( '', '' );
	}

	/**
	 * @covers ::wp_print_command_palette_loader
	 * @covers ::wp_print_command_palette_scripts
	 */
	public function test_its_scripts_do_not_run_with_the_page() {
		list( $page, $palette ) = $this->get_footer(
			static function () {
				wp_enqueue_script( 'wp-data' );
				wp_add_inline_script( 'wp-commands', 'inlineOfAPlugin();' );
			}
		);

		$this->assertStringContainsString( 'id="wp-data-js"', $page );
		$this->assertStringNotContainsString( 'id="wp-core-data-js"', $page );
		$this->assertStringNotContainsString( 'id="wp-data-js"', $palette, 'The page has it already.' );
		$this->assertStringContainsString( 'id="wp-core-data-js"', $palette );
		$this->assertStringContainsString( 'inlineOfAPlugin();', $palette );
		$this->assertStringContainsString( 'wp.coreCommands.initializeCommandPalette(', $palette );
	}

	/**
	 * @covers ::wp_print_command_palette_scripts
	 * @covers ::_wp_script_adds_commands
	 */
	public function test_scripts_that_add_commands_wait_too() {
		list( $page, $palette ) = $this->get_footer(
			static function () {
				wp_register_script( 'acme-library', '/library.js', array( 'wp-commands' ), '1', true );
				wp_enqueue_script( 'acme-commands', '/commands.js', array( 'acme-library' ), '1', true );
				wp_localize_script( 'acme-commands', 'acme', array( 'a' => 'b' ) );
				// It does something on the screen.
				wp_enqueue_script( 'acme-screen', '/screen.js', array( 'wp-core-data' ), '1', true );
			}
		);

		$this->assertMatchesRegularExpression( '/id="wp-core-data-js".*id="acme-screen-js"/s', $page );
		$this->assertStringNotContainsString( 'id="wp-commands-js"', $page );
		$this->assertStringNotContainsString( 'acme-commands', $page );
		$this->assertStringNotContainsString( 'id="wp-core-data-js"', $palette );
		$this->assertMatchesRegularExpression( '/id="wp-commands-js".*id="acme-library-js".*id="acme-commands-js-extra".*id="acme-commands-js"/s', $palette );
	}

	/**
	 * @covers ::wp_print_command_palette_scripts
	 */
	public function test_a_script_gets_what_it_depends_on() {
		list( $page, $palette ) = $this->get_footer(
			static function () {
				// The editor of core depends on the palette.
				wp_enqueue_script( 'acme-editor', '/editor.js', array( 'wp-editor' ), '1', true );
			}
		);
		$this->assertMatchesRegularExpression( '/id="wp-commands-js".*id="acme-editor-js"/s', $page );
		$this->assertStringContainsString( 'id="wp-core-commands-js"', $palette );

		list( , $palette ) = $this->get_footer(
			static function () {
				wp_register_script( 'acme-last', '/last.js', array( 'wp-core-data' ), '1', true );
				add_action( 'admin_print_footer_scripts', static fn() => wp_print_scripts( 'acme-last' ), 99 );
			}
		);
		$this->assertMatchesRegularExpression( '/<\/template>.*id="wp-core-data-js".*id="acme-last-js"/s', $palette );
	}

	/**
	 * @covers ::wp_print_command_palette_loader
	 */
	public function test_a_plugin_can_remove_the_palette() {
		list( $page, $palette ) = $this->get_footer( static fn() => wp_dequeue_script( 'wp-core-commands' ) );
		$this->assertStringNotContainsString( 'wp-core-commands-js', $page . $palette );
	}
}
