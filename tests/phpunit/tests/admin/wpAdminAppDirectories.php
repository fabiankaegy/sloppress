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
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-admin-app-screen.php';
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
}
