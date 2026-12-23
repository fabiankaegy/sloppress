<?php
/**
 * Tests for the posts list of the admin app.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 */
class Tests_Admin_WpAdminApp extends WP_UnitTestCase {

	/**
	 * The ID of an administrator.
	 *
	 * @var int
	 */
	private static $admin_id;

	/**
	 * The ID of an author.
	 *
	 * @var int
	 */
	private static $author_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin_id  = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$author_id = $factory->user->create( array( 'role' => 'author' ) );

		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	public function set_up() {
		parent::set_up();

		wp_set_current_user( self::$admin_id );
		set_current_screen( 'edit-post' );
		$this->set_list_choice( '' );
	}

	public function tear_down() {
		unset( $GLOBALS['_updated_user_settings'] );
		$_GET = array();
		parent::tear_down();
	}

	/**
	 * Sets which list the user chose. set_user_setting() needs unsent headers.
	 *
	 * @param string $choice 'classic', 'app' or an empty string.
	 */
	private function set_list_choice( $choice ) {
		$GLOBALS['_updated_user_settings'] = array_filter( array( 'posts_list' => $choice ) );
	}

	/**
	 * Checks whether the app shows a request of the posts list.
	 *
	 * @param array $query The query arguments of the request.
	 * @return bool Whether the app shows it.
	 */
	private function app_shows( $query ) {
		$_GET = $query;
		return wp_use_admin_app_post_list( $query['post_type'] ?? 'post', _get_list_table( 'WP_Posts_List_Table', array( 'screen' => 'edit-post' ) ) );
	}

	/**
	 * @covers ::wp_is_admin_app_post_type
	 */
	public function test_app_lists_posts_and_pages_only() {
		register_post_type(
			'app_book',
			array(
				'show_ui'      => true,
				'show_in_rest' => true,
			)
		);

		$this->assertTrue( wp_is_admin_app_post_type( 'post' ) );
		$this->assertTrue( wp_is_admin_app_post_type( 'page' ) );
		$this->assertFalse( wp_is_admin_app_post_type( 'app_book' ) );
		$this->assertFalse( wp_is_admin_app_post_type( 'does_not_exist' ) );

		add_filter( 'use_admin_app_for_post_type', '__return_true' );
		$this->assertTrue( wp_is_admin_app_post_type( 'app_book' ), 'A plugin can turn it on.' );

		add_filter( 'use_admin_app_for_post_type', '__return_false', 11 );
		$this->assertFalse( wp_is_admin_app_post_type( 'post' ), 'A plugin can turn it off.' );
	}

	/**
	 * The REST API leaves out posts the user cannot edit, and the classic list does not.
	 *
	 * @covers ::wp_is_admin_app_post_type
	 */
	public function test_users_who_cannot_edit_all_posts_keep_the_classic_list() {
		wp_set_current_user( self::$author_id );
		add_filter( 'use_admin_app_for_post_type', '__return_true' );

		$this->assertFalse( wp_is_admin_app_post_type( 'post' ) );
	}

	/**
	 * @covers ::wp_is_admin_app_post_type
	 */
	public function test_user_can_choose_the_classic_list() {
		$this->set_list_choice( 'classic' );
		$this->assertFalse( wp_is_admin_app_post_type( 'post' ) );

		$this->set_list_choice( 'app' );
		$this->assertTrue( wp_is_admin_app_post_type( 'post' ) );
	}

	/**
	 * @covers ::wp_use_admin_app_post_list
	 *
	 * @dataProvider data_requests
	 *
	 * @param array $query    The query arguments.
	 * @param bool  $expected Whether the app shows the request.
	 */
	public function test_app_shows_the_requests_it_supports( $query, $expected ) {
		$this->assertSame( $expected, $this->app_shows( $query ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_requests() {
		return array(
			'the list'             => array( array(), true ),
			'pages'                => array( array( 'post_type' => 'page' ), true ),
			'a status'             => array( array( 'post_status' => 'draft' ), true ),
			'a search on page 2'   => array(
				array(
					's'     => 'tea',
					'paged' => '2',
				),
				true,
			),
			'an empty filter'      => array(
				array(
					'm'   => '0',
					'cat' => '0',
				),
				true,
			),
			'a month'              => array( array( 'm' => '202501' ), false ),
			'a category'           => array( array( 'cat' => '3' ), false ),
			'a tag'                => array( array( 'tag' => 'tea' ), false ),
			'an order'             => array( array( 'orderby' => 'title' ), false ),
			'sticky posts'         => array( array( 'show_sticky' => '1' ), false ),
			'the posts of a user'  => array( array( 'author' => '999999' ), false ),
			'more than one author' => array( array( 'author' => array( '1' ) ), false ),
		);
	}

	/**
	 * @covers ::wp_use_admin_app_post_list
	 */
	public function test_app_shows_the_posts_of_the_current_user() {
		$this->assertTrue( $this->app_shows( array( 'author' => (string) self::$admin_id ) ) );
	}

	/**
	 * @covers ::wp_use_admin_app_post_list
	 */
	public function test_a_list_table_of_a_plugin_is_kept() {
		$list_table = new class( array( 'screen' => 'edit-post' ) ) extends WP_Posts_List_Table {};

		$this->assertFalse( wp_use_admin_app_post_list( 'post', $list_table ) );
	}

	/**
	 * @covers ::wp_admin_app_boot_data
	 */
	public function test_boot_data_lists_the_screens_of_the_app() {
		$data = wp_admin_app_boot_data( array( 'other' => 1 ) );

		$this->assertSame( 1, $data['other'] );
		$this->assertSame( '/wp-admin', $data['adminApp']['basePath'] );
		$this->assertSame( array( '/edit.php', '/edit.php?post_type=page' ), $data['adminApp']['screens'] );
	}

	/**
	 * @covers WP_Admin_App_Posts_List_Table::get_extra_columns
	 * @covers WP_Admin_App_Posts_List_Table::has_rows
	 */
	public function test_columns_of_plugins_are_found() {
		// The columns of a screen are cached, so each case needs its own screen.
		register_post_type( 'app_book', array( 'show_ui' => true ) );
		register_post_type( 'app_film', array( 'show_ui' => true ) );

		set_current_screen( 'edit-app_book' );
		$table = wp_admin_app_get_posts_list_table();
		$this->assertSame( array(), $table->get_extra_columns() );
		$this->assertFalse( $table->has_rows() );

		add_filter(
			'manage_app_film_posts_columns',
			static function ( $columns ) {
				return $columns + array( 'reading_time' => '<span>Reading &amp; writing</span>' );
			}
		);
		set_current_screen( 'edit-app_film' );
		$table = wp_admin_app_get_posts_list_table();
		$this->assertSame(
			array(
				array(
					'id'       => 'reading_time',
					'label'    => 'Reading & writing',
					'isHidden' => false,
				),
			),
			$table->get_extra_columns()
		);
		$this->assertTrue( $table->has_rows() );
	}

	/**
	 * @covers WP_Admin_App_Posts_List_Table::get_rows
	 */
	public function test_rows_have_what_plugins_add() {
		register_post_type( 'app_song', array( 'show_ui' => true ) );
		set_current_screen( 'edit-app_song' );
		$post_id = self::factory()->post->create(
			array(
				'post_type'  => 'app_song',
				'post_title' => 'Tea',
			)
		);
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );

		add_filter(
			'manage_app_song_posts_columns',
			static function ( $columns ) {
				return $columns + array( 'reading_time' => 'Reading time' );
			}
		);
		add_action(
			'manage_posts_custom_column',
			static function ( $column, $id ) {
				echo esc_html( $column . ' of ' . get_the_title() . ' ' . $id );
			},
			10,
			2
		);
		add_filter(
			'post_row_actions',
			static function ( $actions, $post ) {
				return $actions + array( 'duplicate' => '<a href="#' . $post->ID . '">Duplicate</a>' );
			},
			10,
			2
		);

		$rows = wp_admin_app_get_posts_list_table()->get_rows( array( $post_id, $page_id, 0 ) );

		$this->assertSame( array( $post_id ), array_keys( $rows ), 'Only posts of the post type are included.' );
		$this->assertSame( "reading_time of Tea $post_id", $rows[ $post_id ]['cells']->reading_time );
		$this->assertSame(
			array( 'duplicate' => "<a href=\"#$post_id\">Duplicate</a>" ),
			(array) $rows[ $post_id ]['actions'],
			'The actions of core are left out.'
		);
	}

	/**
	 * @covers WP_Admin_App_Posts_List_Table::get_rows
	 */
	public function test_rows_leave_out_posts_the_user_cannot_edit() {
		$post_id = self::factory()->post->create( array( 'post_author' => self::$admin_id ) );
		wp_set_current_user( self::$author_id );

		$this->assertSame( array(), wp_admin_app_get_posts_list_table()->get_rows( array( $post_id ) ) );
	}

	/**
	 * @covers WP_Admin_App_Posts_List_Table::get_rows
	 */
	public function test_cells_survive_the_output_buffers_of_plugins() {
		register_post_type( 'app_poem', array( 'show_ui' => true ) );
		set_current_screen( 'edit-app_poem' );
		$post_id = self::factory()->post->create( array( 'post_type' => 'app_poem' ) );

		add_filter(
			'manage_app_poem_posts_columns',
			static function ( $columns ) {
				return $columns + array_fill_keys( array( 'opens', 'closes', 'works' ), 'Column' );
			}
		);
		add_action(
			'manage_posts_custom_column',
			static function ( $column ) {
				echo esc_html( $column );
				if ( 'opens' === $column ) {
					ob_start();
					echo ' more';
				} elseif ( 'closes' === $column ) {
					ob_end_clean();
				}
			}
		);

		$level = ob_get_level();
		$cells = wp_admin_app_get_posts_list_table()->get_rows( array( $post_id ) )[ $post_id ]['cells'];

		$this->assertSame( 'opens more', $cells->opens );
		$this->assertSame( '', $cells->closes );
		$this->assertSame( 'works', $cells->works );
		$this->assertSame( $level, ob_get_level() );
	}

	/**
	 * @covers WP_Admin_App_Posts_List_Table::get_extra_bulk_actions
	 */
	public function test_bulk_actions_of_plugins_are_found() {
		add_filter(
			'bulk_actions-edit-post',
			static function ( $actions ) {
				return $actions + array(
					'feature' => 'Feature',
					'Move to' => array( 'archive' => 'Archive' ),
				);
			}
		);

		$this->assertSame(
			array(
				array(
					'id'    => 'feature',
					'label' => 'Feature',
				),
				array(
					'id'    => 'archive',
					'label' => 'Archive',
				),
			),
			wp_admin_app_get_posts_list_table()->get_extra_bulk_actions()
		);
	}

	/**
	 * Every preloaded request has to work, or the app makes it again.
	 *
	 * @covers ::wp_admin_app_post_list_preload_paths
	 * @covers ::wp_admin_app_post_list_posts_path
	 *
	 * @dataProvider data_post_types
	 *
	 * @param string $post_type The post type.
	 */
	public function test_preloaded_requests_work( $post_type ) {
		// The hooks that answer OPTIONS requests are added with the server.
		$GLOBALS['wp_rest_server'] = null;

		$post_id = self::factory()->post->create( array( 'post_type' => $post_type ) );
		$paths   = wp_admin_app_post_list_preload_paths( $post_type );
		$preload = array_reduce( $paths, 'rest_preload_api_request', array() );

		foreach ( $paths as $path ) {
			$this->assertArrayHasKey(
				is_array( $path ) ? $path[0] : $path,
				is_array( $path ) ? $preload[ $path[1] ] : $preload
			);
		}

		$posts = $preload[ wp_admin_app_post_list_posts_path( $post_type ) ]['body'];
		$this->assertContains( $post_id, wp_list_pluck( $posts, 'id' ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_post_types() {
		return array(
			array( 'post' ),
			array( 'page' ),
		);
	}

	/**
	 * @covers ::wp_admin_app_post_list_posts_path
	 */
	public function test_first_posts_follow_the_url_and_the_saved_view() {
		$_GET = array(
			'post_status' => 'draft',
			's'           => 'green tea',
			'paged'       => '3',
		);
		$path = wp_admin_app_post_list_posts_path( 'post' );
		$this->assertStringContainsString( 'status=draft', $path );
		$this->assertStringContainsString( 'search=green+tea', $path );
		$this->assertStringContainsString( 'orderby=relevance', $path );
		$this->assertStringContainsString( 'page=3', $path );
		$this->assertStringContainsString( 'per_page=20', $path );

		$key         = $GLOBALS['wpdb']->get_blog_prefix() . 'persisted_preferences';
		$preferences = array( 'core/views' => array( 'dataviews-postType-post-admin' => array( 'perPage' => 50 ) ) );
		update_user_meta( self::$admin_id, $key, $preferences );
		$this->assertStringContainsString( 'per_page=50', wp_admin_app_post_list_posts_path( 'post' ) );

		$preferences['core/views']['dataviews-postType-post-admin']['filters'] = array( array( 'field' => 'author' ) );
		update_user_meta( self::$admin_id, $key, $preferences );
		$this->assertNull( wp_admin_app_post_list_posts_path( 'post' ), 'Filters of the user are not preloaded.' );
	}

	/**
	 * @covers ::wp_admin_app_get_term_names
	 */
	public function test_first_posts_come_with_the_names_of_their_terms() {
		$category = self::factory()->category->create( array( 'name' => 'Green tea' ) );
		$tag      = self::factory()->tag->create( array( 'name' => 'hot' ) );
		self::factory()->tag->create( array( 'name' => 'unused' ) );
		$posts = self::factory()->post->create_many( 2, array( 'post_category' => array( $category ) ) );
		wp_set_post_terms( $posts[0], array( $tag ) );

		$this->assertEquals(
			array(
				'categories' => (object) array( $category => 'Green tea' ),
				'tags'       => (object) array( $tag => 'hot' ),
			),
			wp_admin_app_get_term_names( 'post', $posts )
		);
		$this->assertSame( array(), wp_admin_app_get_term_names( 'page', $posts ) );
	}

	/**
	 * @covers ::wp_admin_app_get_taxonomy_filters
	 */
	public function test_large_taxonomies_are_no_filters() {
		$this->assertSame( array( 'categories', 'tags' ), wp_admin_app_get_taxonomy_filters( 'post' ) );

		add_filter(
			'terms_pre_query',
			static function ( $terms, $query ) {
				return in_array( 'post_tag', $query->query_vars['taxonomy'], true ) ? '251' : $terms;
			},
			10,
			2
		);
		$this->assertSame( array( 'categories' ), wp_admin_app_get_taxonomy_filters( 'post' ) );
	}

	/**
	 * @covers ::wp_admin_app_print_snapshot
	 */
	public function test_snapshots_belong_to_one_user() {
		$get_scope = static function () {
			$html = get_echo( 'wp_admin_app_print_snapshot', array( '/edit.php' ) );
			return preg_match( '/data-scope="([0-9a-f]{12})" data-screen="\/edit.php" inert/', $html, $matches ) ? $matches[1] : null;
		};

		$scope = $get_scope();
		$this->assertIsString( $scope );
		$this->assertSame( $scope, $get_scope() );

		wp_set_current_user( self::$author_id );
		$this->assertNotSame( $scope, $get_scope() );
	}
}
