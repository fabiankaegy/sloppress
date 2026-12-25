<?php
/**
 * Tests for the directories of plugins and themes in the admin app.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 *
 * @requires PHP >= 8.4
 */
class Tests_Admin_WpAdminAppDirectories extends WP_UnitTestCase {

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		global $themes_allowedtags, $theme_field_defaults;
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-admin-app-screen.php';
		require_once ABSPATH . 'wp-admin/includes/theme-install.php';
	}

	public function set_up() {
		parent::set_up();
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $user_id );
		}
		wp_set_current_user( $user_id );
		add_filter( 'plugins_api', array( $this, 'answer' ), 10, 3 );
	}

	public function tear_down() {
		$_GET = array();
		unset( $GLOBALS['wp_list_table'], $GLOBALS['tabs'], $GLOBALS['tab'], $GLOBALS['paged'] );
		parent::tear_down();
	}

	/**
	 * Answers in place of the plugin directory.
	 */
	public function answer( $result, $action, $args ) {
		if ( 'broken' === ( $args->tag ?? '' ) ) {
			return new WP_Error( 'closed', 'The directory is closed.' );
		}
		$plugin = array(
			'name'              => 'Green & tea',
			'slug'              => 'green-tea',
			'version'           => '1.0',
			'author'            => '<a href="https://example.com">Ada</a>',
			'requires'          => '',
			'requires_php'      => '',
			'requires_plugins'  => array(),
			'tested'            => '99.0',
			'rating'            => 90,
			'num_ratings'       => 12,
			'active_installs'   => 300,
			'last_updated'      => gmdate( 'Y-m-d g:ia', time() - 2 * DAY_IN_SECONDS ) . ' GMT',
			'homepage'          => '',
			'download_link'     => 'https://example.com/tea.zip',
			'short_description' => 'Makes tea.',
			'icons'             => array( 'default' => 'https://example.com/tea.svg' ),
		);
		return (object) array(
			'info'    => array(
				'page'    => 1,
				'pages'   => 3,
				'results' => 80,
			),
			'plugins' => array(
				$plugin,
				array(
					'name'         => 'New tea',
					'slug'         => 'new-tea',
					'requires_php' => '99.0',
					'tested'       => '1.0',
					'num_ratings'  => 0,
					'rating'       => 0,
				) + $plugin,
			),
		);
	}

	/**
	 * Runs the file of the screen, and reads what it prints.
	 *
	 * @param array $args The arguments in the URL.
	 * @return array|null The directory.
	 */
	private function read_directory( $args ) {
		$_GET     = $args;
		$_REQUEST = $args;
		set_current_screen( 'plugin-install' );
		$list = _get_list_table( 'WP_Plugin_Install_List_Table', array( 'screen' => 'plugin-install' ) );
		$list->prepare_items();
		$GLOBALS['wp_list_table'] = $list;
		$tab                      = $GLOBALS['tab'];
		$paged                    = $GLOBALS['paged'];
		$html                     = '<div class="wrap"><h1>Add Plugins</h1>' . get_echo(
			static function () use ( $list, $tab, $paged ) {
				$list->views();
				do_action( "install_plugins_{$tab}", $paged );
			}
		) . '</div>';
		return wp_admin_app_read_plugin_directory(
			Dom\HTMLDocument::createFromString( "<!DOCTYPE html><meta charset=\"utf-8\"><body>$html", LIBXML_NOERROR )->body
		);
	}

	/**
	 * @covers ::wp_admin_app_read_plugin_directory
	 * @covers ::wp_admin_app_read_plugin_card
	 */
	public function test_the_cards_have_what_plugins_changed() {
		add_filter(
			'plugin_install_action_links',
			static function ( $links, $plugin ) {
				if ( 'green-tea' === ( (array) $plugin )['slug'] ) {
					$links[] = '<a href="https://example.com/tea">Try it first</a>';
				}
				return $links;
			},
			10,
			2
		);
		$directory = $this->read_directory( array( 'tab' => 'popular' ) );

		$this->assertSame( 80, $directory['totalItems'] );
		$this->assertSame( 3, $directory['totalPages'] );
		$this->assertSame( 'popular', $directory['tab'] );
		$this->assertSame( '', $directory['search'] );
		$this->assertNull( $directory['problem'] );
		$this->assertStringNotContainsString( 'plugin-card', $directory['intro'] );

		list( $green, $new ) = $directory['items'];
		$this->assertSame( 'green-tea', $green['slug'] );
		$this->assertSame( 'Green & tea', $green['name'] );
		$this->assertSame( 'Makes tea.', $green['description'] );
		$this->assertSame( 'https://example.com/tea.svg', $green['icon'] );
		$this->assertSame( 'install', $green['action']['type'] );
		$this->assertStringContainsString( 'action=install-plugin&plugin=green-tea&_wpnonce=', $green['action']['url'] );
		$this->assertSame( array( '<a href="https://example.com/tea">Try it first</a>' ), $green['links'] );
		$this->assertSame( array(), $green['notes'] );
		$this->assertSame( '', $green['untested'] );
		$this->assertSame( 'Updated 2 days ago', $green['updated'] );
		$this->assertSame( 90.0, $green['rating'] );

		// It needs a newer PHP, so nobody can install it.
		$this->assertNull( $new['action']['url'] );
		$this->assertFalse( $new['action']['isActive'] );
		$this->assertTrue( $new['notes'][0]['isError'] );
		$this->assertNotSame( '', $new['untested'] );
		$this->assertSame( array(), $new['links'] );
	}

	/**
	 * @covers ::wp_admin_app_read_plugin_directory
	 */
	public function test_an_error_of_the_directory_is_a_problem() {
		$directory = $this->read_directory(
			array(
				'tab'  => 'search',
				's'    => 'broken',
				'type' => 'tag',
			)
		);
		$this->assertSame( array(), $directory['items'] );
		$this->assertStringContainsString( 'The directory is closed.', $directory['problem'] );
		$this->assertSame( 'broken', $directory['search'] );
		$this->assertSame( 'tag', $directory['searchType'] );
	}

	/**
	 * @covers ::wp_admin_app_read_plugin_directory
	 */
	public function test_favorites_have_a_nonce() {
		$directory = $this->read_directory(
			array(
				'tab'  => 'favorites',
				'user' => 'ada',
			)
		);
		$this->assertArrayHasKey( 'user', $directory['favorites'] );
		$this->assertNotEmpty( $directory['favorites']['nonce'] );
		$this->assertStringNotContainsString( '<form', $directory['intro'] );
	}

	/**
	 * @covers ::wp_admin_app_read_plugin_directory
	 */
	public function test_a_tab_that_a_plugin_prints_stays_as_it_is() {
		add_filter( 'install_plugins_tabs', static fn( $tabs ) => $tabs + array( 'tea' => 'Tea' ) );
		add_filter( 'install_plugins_nonmenu_tabs', static fn( $tabs ) => array( ...$tabs, 'tea' ) );
		add_action(
			'install_plugins_tea',
			static function () {
				echo '<p>Tea</p>';
			}
		);
		$this->assertNull( $this->read_directory( array( 'tab' => 'tea' ) ) );
	}

	/**
	 * @covers ::wp_admin_app_read_plugin_upload
	 */
	public function test_the_form_for_a_file_is_the_one_of_wordpress() {
		$html   = get_echo( 'install_plugins_upload' );
		$upload = wp_admin_app_read_plugin_upload( Dom\HTMLDocument::createFromString( "<!DOCTYPE html><body>$html", LIBXML_NOERROR )->body );
		$this->assertStringContainsString( 'update.php?action=upload-plugin', $upload['url'] );
		$this->assertSame( 1, wp_verify_nonce( $upload['nonce'], 'plugin-upload' ) );
		$this->assertSame( 'pluginzip', $upload['field'] );
		$this->assertSame( 'Plugin zip file', $upload['label'] );
	}

	/**
	 * Reads the screen of the theme directory, as `theme-install.php` prints it.
	 *
	 * @param array $args The arguments in the URL.
	 * @return array|null The directory.
	 */
	private function read_theme_directory( $args = array() ) {
		$_GET = $args;
		$html = '<div class="wrap">
			<button type="button" class="upload-view-toggle">Upload Theme</button>
			<div class="upload-theme">' . get_echo( 'install_themes_upload' ) . '</div>
			<div class="wp-filter">
				<ul class="filter-links">
					<li><a href="#" data-sort="popular">Popular</a></li>
					<li><a href="#" data-sort="favorites">Favorites</a></li>
				</ul>
				<input type="hidden" id="wporg-username-nonce" value="abc" />
				<input type="search" id="wporg-username-input" value="ada" />
				<fieldset class="filter-group">
					<legend>Layout</legend>
					<input type="checkbox" id="filter-id-one-column" value="one-column" />
					<label for="filter-id-one-column">One Column</label>
					<input type="checkbox" id="filter-id-wide-blocks" value="wide-blocks" />
					<label for="filter-id-wide-blocks">Wide Blocks</label>
				</fieldset>
			</div>
			<div class="theme-browser content-filterable"></div>
			<p>From a plugin</p>
		</div>';
		return wp_admin_app_read_theme_directory(
			Dom\HTMLDocument::createFromString( "<!DOCTYPE html><meta charset=\"utf-8\"><body>$html", LIBXML_NOERROR )->body
		);
	}

	/**
	 * Answers in place of the theme directory.
	 *
	 * @param array $requests Gets the arguments of each request.
	 */
	private function add_themes( &$requests = array() ) {
		add_filter(
			'themes_api',
			static function ( $result, $action, $args ) use ( &$requests ) {
				$requests[] = array( $action, $args );
				if ( 'broken' === ( $args->search ?? '' ) ) {
					return new WP_Error( 'closed', 'The directory&#8217;s closed.' );
				}
				$theme = array(
					'name'            => 'Green &amp; tea',
					'slug'            => 'green-tea',
					'version'         => '1.0',
					'author'          => array( 'display_name' => 'Ada' ),
					'screenshot_url'  => '//example.com/tea.png',
					'preview_url'     => 'https://example.com/tea',
					'homepage'        => 'https://example.com/',
					'description'     => 'Makes <b>tea</b>.',
					'rating'          => 90,
					'num_ratings'     => 12,
					'active_installs' => 300,
					'last_updated'    => gmdate( 'Y-m-d g:ia', time() - 2 * DAY_IN_SECONDS ) . ' GMT',
					'requires'        => false,
					'requires_php'    => '7.4',
					'tags'            => array( 'one-column' => 'One Column' ),
				);
				if ( 'theme_information' === $action ) {
					return (object) ( array(
						'slug' => $args->slug,
						'name' => 'Another',
					) + $theme );
				}
				return (object) array(
					'info'   => array(
						'page'    => 1,
						'pages'   => 3,
						'results' => 60,
					),
					'themes' => array(
						(object) $theme,
						(object) ( array(
							'name'         => 'New tea',
							'slug'         => 'new-tea',
							'requires_php' => '99.0',
						) + $theme ),
						(object) ( array(
							'name' => 'Here',
							'slug' => 'block-theme',
						) + $theme ),
					),
				);
			},
			10,
			3
		);
	}

	/**
	 * @covers ::wp_admin_app_read_theme_directory
	 * @covers ::wp_admin_app_get_directory_theme
	 * @covers ::wp_admin_app_get_directory_theme_action
	 */
	public function test_themes_have_what_the_user_can_do() {
		$this->add_themes();
		$directory = $this->read_theme_directory();

		$this->assertSame( 60, $directory['totalItems'] );
		$this->assertSame( 'popular', $directory['tab'] );
		$this->assertSame( array( true, false ), array_column( $directory['tabs'], 'isCurrent' ) );
		$this->assertSame( 'themezip', $directory['upload']['field'] );
		$this->assertSame( '<p>From a plugin</p>', $directory['intro'] );
		$this->assertNull( $directory['favorites'] );

		list( $green, $new, $here ) = $directory['items'];
		$this->assertSame( 'Green & tea', $green['name'] );
		$this->assertSame( 'Ada', $green['author'] );
		$this->assertSame( 'Makes tea.', $green['description'] );
		$this->assertSame( '//example.com/tea.png', $green['screenshot'] );
		$this->assertSame( '300+', $green['installs'] );
		$this->assertSame( '2 days ago', $green['updated'] );
		$this->assertSame( '', $green['requires'] );
		$this->assertNull( $green['problem'] );
		$this->assertFalse( $green['isInstalled'] );
		$this->assertSame( 'install', $green['action']['type'] );
		$this->assertStringContainsString( 'update.php?action=install-theme&theme=green-tea&_wpnonce=', $green['action']['url'] );

		// It needs a newer PHP, so nobody can install it.
		$this->assertNull( $new['action'] );
		$this->assertStringContainsString( 'PHP', $new['problem'] );

		$this->assertTrue( $here['isInstalled'] );
		$this->assertSame( 'activate', $here['action']['type'] );
		$this->assertStringContainsString( '&_wpnonce=', $here['action']['url'] );
	}

	/**
	 * @covers ::wp_admin_app_read_theme_directory
	 */
	public function test_the_theme_directory_searches_and_filters() {
		$requests = array();
		$this->add_themes( $requests );
		$directory = $this->read_theme_directory(
			array(
				'search'   => 'author:ada',
				'features' => 'wide-blocks,unknown',
				'paged'    => '2',
			)
		);
		$this->assertSame( 'ada', $directory['search'] );
		$this->assertSame( 'author', $directory['searchType'] );
		$this->assertSame( 'search', $directory['tab'] );
		$this->assertSame( array( 'wide-blocks' ), $directory['features'] );
		$this->assertStringContainsString( 'features=wide-blocks', $directory['tabs'][0]['href'] );
		$this->assertSame(
			array(
				array(
					'label'    => 'Layout',
					'features' => array(
						array(
							'id'    => 'one-column',
							'label' => 'One Column',
						),
						array(
							'id'    => 'wide-blocks',
							'label' => 'Wide Blocks',
						),
					),
				),
			),
			$directory['groups']
		);

		$args = $requests[0][1];
		$this->assertSame( 'ada', $args->author );
		$this->assertSame( array( 'wide-blocks' ), $args->tag );
		$this->assertSame( 2, $args->page );
		$this->assertObjectNotHasProperty( 'browse', $args );

		$directory = $this->read_theme_directory( array( 'search' => 'broken' ) );
		$this->assertSame( array(), $directory['items'] );
		$this->assertSame( 'The directory’s closed.', $directory['problem'] );
	}

	/**
	 * @covers ::wp_admin_app_read_theme_directory
	 */
	public function test_the_address_can_open_a_theme_that_is_not_in_the_list() {
		$this->add_themes();
		$this->assertNull( $this->read_theme_directory( array( 'theme' => 'green-tea' ) )['theme'] );
		$this->assertSame( 'other-tea', $this->read_theme_directory( array( 'theme' => 'other-tea' ) )['theme']['slug'] );
	}

	/**
	 * @covers ::wp_admin_app_read_theme_directory
	 */
	public function test_favorite_themes_need_a_username() {
		$requests = array();
		$this->add_themes( $requests );
		$directory = $this->read_theme_directory( array( 'browse' => 'favorites' ) );
		$this->assertSame(
			array(
				'user'  => 'ada',
				'nonce' => 'abc',
			),
			$directory['favorites']
		);
		$this->assertSame( 'ada', $requests[0][1]->user );
	}
}
