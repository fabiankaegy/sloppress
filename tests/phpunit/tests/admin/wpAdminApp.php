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
		unset( $GLOBALS['wp_admin_app_posts_list_table'] );
		$_GET     = array();
		$_REQUEST = array();
		array_map( 'unregister_post_type', get_post_types( array( '_builtin' => false ) ) );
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
	 * Returns the list table of the current screen, with the hooks that the test has by now.
	 *
	 * @return WP_Admin_App_Posts_List_Table The list table.
	 */
	private function get_table() {
		unset( $GLOBALS['wp_admin_app_posts_list_table'] );
		return wp_admin_app_get_posts_list_table();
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
	 * @covers ::wp_admin_app_supports_post_type
	 * @covers ::wp_is_admin_app_post_type
	 * @covers ::wp_admin_app_has_post_records
	 */
	public function test_app_lists_the_post_types_with_a_screen() {
		register_post_type(
			'app_book',
			array(
				'show_ui'      => true,
				'show_in_rest' => true,
			)
		);
		register_post_type( 'app_no_rest', array( 'show_ui' => true ) );
		register_post_type( 'app_no_ui', array( 'show_in_rest' => true ) );

		$this->assertTrue( wp_is_admin_app_post_type( 'post' ) );
		$this->assertTrue( wp_is_admin_app_post_type( 'page' ) );
		$this->assertTrue( wp_is_admin_app_post_type( 'app_book' ) );
		$this->assertTrue( wp_admin_app_has_post_records( 'app_book' ) );
		$this->assertTrue( wp_is_admin_app_post_type( 'app_no_rest' ) );
		$this->assertFalse( wp_admin_app_has_post_records( 'app_no_rest' ), 'The app shows the classic table.' );
		$this->assertFalse( wp_is_admin_app_post_type( 'app_no_ui' ) );
		$this->assertFalse( wp_is_admin_app_post_type( 'attachment' ), 'The media library is a screen of its own.' );
		foreach ( array( 'wp_block', 'wp_navigation' ) as $post_type ) {
			$this->assertTrue( wp_is_admin_app_post_type( $post_type ) );
			$this->assertFalse( wp_admin_app_has_post_records( $post_type ), 'The app shows the classic table.' );
		}
		$this->assertFalse( wp_is_admin_app_post_type( 'does_not_exist' ) );

		add_filter( 'use_admin_app_for_post_type', '__return_false' );
		$this->assertFalse( wp_is_admin_app_post_type( 'post' ), 'A plugin can turn it off.' );
		$this->assertFalse( wp_is_admin_app_post_type( 'app_book' ), 'A plugin can turn it off.' );
	}

	/**
	 * The REST API leaves out posts the user cannot edit, and the classic table does not.
	 *
	 * @covers ::wp_is_admin_app_post_type
	 * @covers ::wp_use_admin_app_post_list
	 */
	public function test_users_who_cannot_edit_all_posts_get_the_classic_table_in_the_app() {
		wp_set_current_user( self::$author_id );

		$this->assertTrue( wp_is_admin_app_post_type( 'post' ) );
		$this->assertFalse( $this->app_shows( array() ) );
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
	 * @covers ::wp_is_admin_app_off
	 * @covers ::wp_is_admin_app_post_type
	 * @covers ::wp_is_admin_app_screen
	 */
	public function test_a_browser_without_javascript_gets_classic_screens_for_one_request() {
		$_GET['admin_app'] = 'off';
		$this->assertFalse( wp_is_admin_app_post_type( 'post' ) );
		$this->assertFalse( wp_is_admin_app_screen( 'users.php' ) );

		unset( $_GET['admin_app'] );
		$this->assertTrue( wp_is_admin_app_post_type( 'post' ) );
		$this->assertTrue( wp_is_admin_app_screen( 'users.php' ) );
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
			'a view of a plugin'   => array( array( 'view' => 'acme/long' ), true ),
			'a filter of a plugin' => array(
				array(
					'length'        => 'long',
					'filter_action' => 'Filter',
				),
				false,
			),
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
	 * @covers ::wp_use_admin_app_post_list
	 */
	public function test_a_list_without_the_title_column_is_kept() {
		foreach ( array( 'app_poster', 'app_product' ) as $post_type ) {
			register_post_type(
				$post_type,
				array(
					'show_ui'      => true,
					'show_in_rest' => true,
				)
			);
		}
		add_filter(
			'manage_app_poster_posts_columns',
			static function ( $columns ) {
				return $columns + array( 'price' => 'Price' );
			}
		);
		add_filter(
			'manage_app_product_posts_columns',
			static function () {
				return array(
					'name'  => 'Name',
					'price' => 'Price',
				);
			}
		);

		set_current_screen( 'edit-app_poster' );
		$this->assertTrue( wp_use_admin_app_post_list( 'app_poster', _get_list_table( 'WP_Posts_List_Table', array( 'screen' => 'edit-app_poster' ) ) ) );
		set_current_screen( 'edit-app_product' );
		$this->assertFalse( wp_use_admin_app_post_list( 'app_product', _get_list_table( 'WP_Posts_List_Table', array( 'screen' => 'edit-app_product' ) ) ) );
	}

	/**
	 * @covers ::wp_admin_app_get_row_sorting
	 *
	 * @dataProvider data_scripts_of_lists
	 *
	 * @param string $code     The script of a plugin.
	 * @param string $expected How it sorts the rows.
	 */
	public function test_finds_scripts_that_sort_the_rows( $code, $expected ) {
		$file = WP_CONTENT_DIR . '/uploads/admin-app-list-script.js';
		wp_mkdir_p( dirname( $file ) );
		file_put_contents( $file, $code );
		wp_register_script( 'admin-app-list-script', content_url( 'uploads/admin-app-list-script.js?key=1' ), array( 'jquery' ) );
		wp_register_script( 'admin-app-list', false, array( 'admin-app-list-script' ) );
		wp_enqueue_script( 'admin-app-list' );
		$sorting = wp_admin_app_get_row_sorting();
		unlink( $file );
		wp_deregister_script( 'admin-app-list-script' );
		wp_deregister_script( 'admin-app-list' );

		$this->assertSame( $expected, $sorting );
		$this->assertSame( '', wp_admin_app_get_row_sorting() );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_scripts_of_lists() {
		return array(
			'the rows of the list'            => array( "$('table.posts #the-list, table.pages #the-list').sortable({ items: 'tr', update: function() { save(); } });", 'jquery' ),
			'a table in a variable'           => array( 'const t=jQuery(".wp-list-table tbody");t.sortable({axis:"y",update(e,o){save(o)}})', 'jquery' ),
			'a button that saves the order'   => array( "$('#the-list').sortable({ stop: function() { fill(); } });", 'other' ),
			'SortableJS'                      => array( "// Like jQuery's .sortable( { update: … } ).\nvar list = document.querySelector( '#the-list' ); Sortable.create( list );", 'other' ),
			'a table in the settings'         => array( "$( '.settings-table tbody' ).sortable( { update: save } ); $( '#the-list input[type=\"checkbox\"]' ).on( 'change', update );", '' ),
			'a script that only adds actions' => array( "$( '#the-list' ).on( 'click', '.approve', approve );", '' ),
			'columns that sort with a link'   => array( "$( '.wp-list-table th.sortable a' ).addClass( 'is-link' );", '' ),
		);
	}

	/**
	 * The link is on the classic lists that the user chose, and not on the ones that the
	 * app cannot show.
	 *
	 * @covers ::wp_admin_app_post_list_link
	 */
	public function test_classic_list_has_a_link_to_the_app() {
		register_post_type(
			'app_book',
			array(
				'show_ui'      => true,
				'show_in_rest' => true,
			)
		);
		$get_link = static function ( $post_type ) {
			return get_echo( 'wp_admin_app_post_list_link', array( $post_type ) );
		};

		$this->assertSame( '', $get_link( 'app_book' ) );
		$this->set_list_choice( 'classic' );
		$this->assertStringContainsString( 'post_type=app_book', $get_link( 'app_book' ) );
		$this->assertStringContainsString( 'posts_list=app', $get_link( 'app_book' ) );
		$this->assertSame( '', $get_link( 'attachment' ) );
	}

	/**
	 * @covers ::wp_admin_app_print_page_data
	 */
	public function test_page_data_lists_the_screens_of_the_app() {
		$script = get_echo( 'wp_admin_app_print_page_data' );

		$this->assertStringContainsString( '"basePath":"/wp-admin"', $script );
		$this->assertStringContainsString( '"/edit.php?post_type=page":[]', $script );
		$this->assertStringContainsString( '"/users.php":[]', $script );
		$this->assertStringContainsString( '"/comment.php":["editcomment"]', $script );
	}

	/**
	 * @covers WP_Admin_App_Posts_List_Table::get_extra_columns
	 */
	public function test_columns_of_plugins_are_found() {
		// The columns of a screen are cached, so each case needs its own screen.
		register_post_type( 'app_book', array( 'show_ui' => true ) );
		register_post_type( 'app_film', array( 'show_ui' => true ) );

		set_current_screen( 'edit-app_book' );
		$table = $this->get_table();
		$this->assertSame( array(), $table->get_extra_columns() );

		add_filter(
			'manage_app_film_posts_columns',
			static function ( $columns ) {
				return $columns + array( 'reading_time' => '<span>Reading &amp; writing</span>' );
			}
		);
		add_filter(
			'manage_edit-app_film_sortable_columns',
			static function ( $columns ) {
				return $columns + array( 'reading_time' => 'reading_minutes' );
			}
		);
		set_current_screen( 'edit-app_film' );
		$table = $this->get_table();
		$this->assertSame(
			array(
				array(
					'id'         => 'reading_time',
					'label'      => 'Reading & writing',
					'isHidden'   => false,
					'isSortable' => true,
				),
			),
			$table->get_extra_columns()
		);
		$this->assertSame( 'reading_minutes', $table->get_orderby( 'reading_time' ) );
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

		$rows = $this->get_table()->get_rows( array( $post_id, $page_id, 0 ), array( 'reading_time' ) );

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

		$this->assertSame( array(), $this->get_table()->get_rows( array( $post_id ), array( 'opens', 'closes', 'works' ) ) );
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
		$cells = $this->get_table()->get_rows( array( $post_id ), array( 'opens', 'closes', 'works' ) )[ $post_id ]['cells'];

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
			$this->get_table()->get_extra_bulk_actions()
		);
	}

	/**
	 * @covers WP_Admin_App_Posts_List_Table::get_removed_columns
	 * @covers WP_Admin_App_Posts_List_Table::get_removed_bulk_actions
	 * @covers WP_Admin_App_Posts_List_Table::get_removed_views
	 * @covers WP_Admin_App_Posts_List_Table::get_rows
	 */
	public function test_what_plugins_remove_is_found() {
		// The columns of a screen are cached, so this needs its own screen.
		register_post_type(
			'app_play',
			array(
				'show_ui'    => true,
				'supports'   => array( 'title', 'author' ),
				'taxonomies' => array( 'post_tag' ),
			)
		);
		set_current_screen( 'edit-app_play' );
		$post_id = self::factory()->post->create( array( 'post_type' => 'app_play' ) );

		$remove = static function ( $names ) {
			return static function ( $items ) use ( $names ) {
				return array_diff_key( $items, array_flip( $names ) );
			};
		};
		add_filter( 'manage_app_play_posts_columns', $remove( array( 'author', 'tags', 'cb' ) ) );

		$table = $this->get_table();
		$this->assertSame( array( 'author', 'tags' ), $table->get_removed_columns() );
		$this->assertSame( array(), $table->get_removed_bulk_actions() );
		$this->assertSame( array(), $table->get_removed_views() );
		$this->assertSame( array(), $table->get_rows( array( $post_id ), array( 'opens', 'closes', 'works' ) )[ $post_id ]['removedActions'] );

		add_filter( 'bulk_actions-edit-app_play', $remove( array( 'edit', 'delete' ) ) );
		add_filter( 'views_edit-app_play', $remove( array( 'publish' ) ) );
		add_filter( 'post_row_actions', $remove( array( 'edit', 'trash' ) ) );

		$table = $this->get_table();
		$this->assertSame( array( 'quick-edit', 'permanently-delete' ), $table->get_removed_bulk_actions() );
		$this->assertSame( array( 'published' ), $table->get_removed_views() );
		$this->assertSame( array( 'move-to-trash' ), $table->get_rows( array( $post_id ), array( 'opens', 'closes', 'works' ) )[ $post_id ]['removedActions'] );
	}

	/**
	 * @covers WP_Admin_App_Posts_List_Table::get_extra_views
	 */
	public function test_views_of_plugins_open_the_classic_list() {
		$this->assertSame( array(), $this->get_table()->get_extra_views() );

		add_filter(
			'views_edit-post',
			static function ( $views ) {
				return $views + array(
					'long'    => '<a href="edit.php?post_type=post&amp;length=long" class="current">Long &amp; good <span class="count">(2)</span></a>',
					'reports' => '<a href="admin.php?page=reports">Reports</a>',
					// Some plugins have the number in the text, also when there is nothing.
					'short'   => '<a href="admin.php?page=short">Short</a> (1,200)',
					'none'    => '<a href="admin.php?page=none">None</a> (0)',
					'text'    => 'No link',
				);
			}
		);
		$this->assertSame(
			array(
				array(
					'label' => 'Long & good',
					'count' => 2,
					'url'   => 'edit.php?post_type=post&length=long&filter_action=1',
				),
				array(
					'label' => 'Reports',
					'count' => null,
					'url'   => 'admin.php?page=reports',
				),
				array(
					'label' => 'Short',
					'count' => 1200,
					'url'   => 'admin.php?page=short',
				),
			),
			$this->get_table()->get_extra_views()
		);
	}

	/**
	 * Lists posts with the view that the app has at first.
	 *
	 * @param string $post_type    The post type.
	 * @param array  $view         Optional. Changes to the view. Default empty array.
	 * @param bool   $is_relevance Optional. Whether the best matches come first. Default false.
	 * @return array The posts and their number.
	 */
	private function get_posts( $post_type, $view = array(), $is_relevance = false ) {
		set_current_screen( "edit-$post_type" );
		$_GET['post_type'] = $post_type;
		unset( $GLOBALS['wp_admin_app_posts_list_table'] );
		return wp_admin_app_get_posts( $post_type, $view + wp_get_entity_view_config( 'postType', $post_type )['default_view'], $is_relevance );
	}

	/**
	 * @covers ::wp_admin_app_get_post_list_screen
	 */
	public function test_list_shows_what_uses_something() {
		$pattern = self::factory()->post->create(
			array(
				'post_type'  => 'wp_block',
				'post_title' => 'Hero',
			)
		);
		$page    = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => "<!-- wp:block {\"ref\":$pattern} /-->",
			)
		);
		self::factory()->post->create( array( 'post_type' => 'page' ) );

		$_GET['uses']       = "wp_block:$pattern";
		$GLOBALS['pagenow'] = 'edit.php';
		$posts              = $this->get_posts( 'page' );
		$screen             = wp_admin_app_get_post_list_screen( 'page' );
		$GLOBALS['pagenow'] = 'index.php';

		$this->assertSame( array( $page ), wp_list_pluck( $posts['items'], 'id' ) );
		$this->assertSame( "wp_block:$pattern", $screen['search']->uses );
		$this->assertSame( 'Only what uses “Hero”.', $screen['description']['text'] );
	}

	/**
	 * @covers ::wp_admin_app_get_posts
	 * @covers ::wp_admin_app_get_view_query
	 */
	public function test_posts_follow_the_filters_and_the_order_of_the_view() {
		$category = self::factory()->category->create();
		$tea      = self::factory()->post->create(
			array(
				'post_title'    => 'Tea',
				'post_author'   => self::$admin_id,
				'post_category' => array( $category ),
				'post_date'     => '2019-01-01 12:00:00',
			)
		);
		$coffee   = self::factory()->post->create(
			array(
				'post_title'  => 'Coffee',
				'post_author' => self::$author_id,
				'post_date'   => '2021-01-01 12:00:00',
			)
		);
		$draft    = self::factory()->post->create(
			array(
				'post_title'  => 'Juice',
				'post_author' => self::$author_id,
				'post_status' => 'draft',
				'post_date'   => '2020-01-01 12:00:00',
			)
		);
		$get_ids  = function ( $filters, $view = array() ) {
			return wp_list_pluck( $this->get_posts( 'post', $view + array( 'filters' => $filters ) )['items'], 'id' );
		};

		$this->assertSame( array( $coffee, $draft, $tea ), $get_ids( array() ) );
		$sort = array(
			'field'     => 'title',
			'direction' => 'asc',
		);
		$this->assertSame( array( $coffee, $draft, $tea ), $get_ids( array(), array( 'sort' => $sort ) ) );
		$this->assertSame( array( $tea, $draft, $coffee ), $get_ids( array(), array( 'sort' => array( 'direction' => 'desc' ) + $sort ) ) );

		foreach ( array(
			array( 'author', 'isAny', array( self::$admin_id ), array( $tea ) ),
			array( 'author', 'isNone', array( self::$admin_id ), array( $coffee, $draft ) ),
			array( 'status', 'isAny', 'draft', array( $draft ) ),
			array( 'date', 'before', '2020-06-01T00:00:00', array( $draft, $tea ) ),
			array( 'categories', 'isAny', array( $category ), array( $tea ) ),
			array( 'categories', 'isNone', array( $category ), array( $coffee, $draft ) ),
			// A filter without a value is one that the user is still adding.
			array( 'author', 'isAny', array(), array( $coffee, $draft, $tea ) ),
		) as list( $field, $operator, $value, $expected ) ) {
			$this->assertSame( $expected, $get_ids( array( compact( 'field', 'operator', 'value' ) ) ), "The filter $field $operator" );
		}
	}

	/**
	 * @covers ::wp_admin_app_get_posts
	 */
	public function test_posts_follow_the_url() {
		$_GET     = array(
			's'     => 'green tea',
			'paged' => '2',
		);
		$_REQUEST = $_GET;
		self::factory()->post->create_many( 3, array( 'post_title' => 'Green tea' ) );
		self::factory()->post->create( array( 'post_title' => 'Coffee' ) );

		$posts = $this->get_posts( 'post', array( 'perPage' => 2 ), true );
		$this->assertCount( 1, $posts['items'] );
		$this->assertSame( 3, $posts['totalItems'] );
		$this->assertSame( 2, $posts['totalPages'] );
	}

	/**
	 * The query is the one of the classic list, so its hooks still change it.
	 *
	 * @covers ::wp_admin_app_get_posts
	 */
	public function test_plugins_can_change_the_query() {
		$ids = self::factory()->post->create_many( 2 );
		add_action(
			'pre_get_posts',
			static function ( $query ) use ( $ids ) {
				if ( $query->is_main_query() ) {
					$query->set( 'post__not_in', array( $ids[0] ) );
				}
			}
		);
		$this->assertSame( array( $ids[1] ), wp_list_pluck( $this->get_posts( 'post' )['items'], 'id' ) );
	}

	/**
	 * @covers ::wp_admin_app_get_posts
	 */
	public function test_pages_are_below_their_parent() {
		$create    = static function ( $title, $parent_id = 0 ) {
			return self::factory()->post->create(
				array(
					'post_type'   => 'page',
					'post_title'  => $title,
					'post_parent' => $parent_id,
				)
			);
		};
		$parent_id = $create( 'B' );
		$first     = $create( 'C' );
		$child     = $create( 'A', $parent_id );
		$view      = array(
			'showLevels' => true,
			'perPage'    => 2,
			'sort'       => array(
				'field'     => 'title',
				'direction' => 'asc',
			),
		);

		$posts = $this->get_posts( 'page', $view );
		$this->assertSame(
			array(
				0          => 0, // The homepage, which shows the latest posts.
				$parent_id => 0,
				$child     => 1,
			),
			wp_list_pluck( $posts['items'], 'level', 'id' )
		);
		$this->assertSame( 3, $posts['totalItems'] );

		$_GET['paged']     = '2';
		$_REQUEST['paged'] = '2';
		$this->assertSame( array( $first => 0 ), wp_list_pluck( $this->get_posts( 'page', $view )['items'], 'level', 'id' ) );
	}

	/**
	 * @covers ::wp_admin_app_get_post_rows
	 */
	public function test_rows_only_have_the_actions_that_the_user_can_take() {
		$post_id = self::factory()->post->create( array( 'post_author' => self::$admin_id ) );
		$get     = function () {
			return $this->get_posts( 'post' )['items'][0]['actions'];
		};
		$this->assertSame( array( 'edit', 'quick-edit', 'rename-post', 'view-post', 'move-to-trash' ), $get() );

		wp_set_current_user( self::$author_id );
		$this->assertSame( array( 'view-post' ), $get() );

		wp_set_current_user( self::$admin_id );
		wp_trash_post( $post_id );
		$trash = array(
			array(
				'field'    => 'status',
				'operator' => 'isAny',
				'value'    => 'trash',
			),
		);
		$this->assertSame( array( 'restore', 'permanently-delete' ), $this->get_posts( 'post', array( 'filters' => $trash ) )['items'][0]['actions'] );
	}

	/**
	 * @covers ::wp_admin_app_get_post_list_screen
	 * @covers ::wp_admin_app_get_field_elements
	 */
	public function test_the_filter_of_a_large_taxonomy_searches_it() {
		// WordPress keeps the columns of a screen for the whole request.
		register_post_type(
			'app_essay',
			array(
				'show_ui'    => true,
				'taxonomies' => array( 'category', 'post_tag' ),
			)
		);
		set_current_screen( 'edit-app_essay' );
		$has_elements = static function () {
			$fields = array_column( wp_admin_app_get_post_list_screen( 'app_essay' )['fields'], null, 'id' );
			return array( $fields['categories']['hasElements'], $fields['tags']['hasElements'], $fields['tags']['searchPath'] ?? null );
		};
		$this->assertSame( array( true, true, null ), $has_elements() );

		add_filter(
			'terms_pre_query',
			static function ( $terms, $query ) {
				return in_array( 'post_tag', $query->query_vars['taxonomy'], true ) ? '251' : $terms;
			},
			10,
			2
		);
		$this->assertSame( array( true, false, '/wp/v2/tags' ), $has_elements() );
	}

	/**
	 * @covers ::wp_admin_app_get_filter_term_names
	 */
	public function test_the_posts_come_with_the_names_of_the_terms_in_the_filters() {
		$tag_id = self::factory()->tag->create( array( 'name' => 'Food & drinks' ) );
		$view   = array(
			'filters' => array(
				array(
					'field'    => 'tags',
					'operator' => 'isAny',
					'value'    => array( $tag_id ),
				),
				array(
					'field'    => 'author',
					'operator' => 'isAny',
					'value'    => array( self::$admin_id ),
				),
			),
		);
		$this->assertSame( array( $tag_id => 'Food & drinks' ), wp_admin_app_get_filter_term_names( 'post', $view ) );
		$this->assertSame( array(), wp_admin_app_get_filter_term_names( 'post', array() ) );
	}

	/**
	 * @covers ::wp_admin_app_get_post_list_screen
	 * @covers ::wp_admin_app_get_authors
	 */
	public function test_a_few_authors_come_with_the_page() {
		// WordPress keeps the columns of a screen for the whole request, and other tests change those of the posts.
		register_post_type(
			'app_letter',
			array(
				'show_ui'  => true,
				'supports' => array( 'title', 'author' ),
			)
		);
		set_current_screen( 'edit-app_letter' );
		$get_author = static function () {
			return array_column( wp_admin_app_get_post_list_screen( 'post' )['fields'], null, 'id' )['author'];
		};
		$author     = $get_author();
		$ids        = array_column( $author['elements'], 'value' );
		$this->assertContains( self::$author_id, $ids );
		$this->assertArrayNotHasKey( 'hasElements', $author );

		self::factory()->user->create_many( 51 - count( $ids ), array( 'role' => 'author' ) );
		$author = $get_author();
		$this->assertTrue( $author['hasElements'], 'With many authors, the filter asks for them.' );
		$this->assertArrayNotHasKey( 'elements', $author );
		$this->assertCount( 51, wp_admin_app_get_field_elements( 'post', 'author' ) );
	}

	/**
	 * @covers ::wp_admin_app_get_plugin_modules
	 * @covers ::wp_admin_app_get_plugin_actions
	 * @covers ::wp_admin_app_get_post_records
	 */
	public function test_what_plugins_register_comes_with_its_script_modules() {
		$screen = wp_admin_app_get_post_list_screen( 'page' );
		$this->assertSame( array(), $screen['pluginActions'] );
		$this->assertSame( array(), array_filter( array_column( $screen['fields'], 'registered' ) ) );
		self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => 'Tea',
			)
		);
		$this->assertNull( $this->get_posts( 'page' )['items'][1]['record'], 'Only plugins need the record.' );

		add_action(
			'wp_entity_actions_api_init',
			static function () {
				$action = array(
					'id'    => 'acme/approve',
					'label' => 'Approve',
				);
				wp_register_entity_actions( 'acme', 'postType', 'page', array( $action ), 'acme/lists' );
			}
		);
		$this->reset_registry( 'WP_Entity_Actions_Registry' );
		$actions = wp_admin_app_get_post_list_screen( 'page' )['pluginActions'];
		$record  = $this->get_posts( 'page' )['items'][1]['record'];
		remove_all_actions( 'wp_entity_actions_api_init' );
		$this->reset_registry( 'WP_Entity_Actions_Registry' );

		$this->assertSame( array( 'acme/approve' ), array_column( $actions, 'id' ) );
		$this->assertSame( array( 'acme/lists' ), $actions[0]['modules'] );
		$this->assertSame( 'Tea', $record['content']['raw'] );
	}

	/**
	 * Lets a registry start again, with the plugins of the test.
	 *
	 * @param string $name The name of its class.
	 */
	private function reset_registry( $name ) {
		( new ReflectionClass( $name ) )->setStaticPropertyValue( 'instance', null );
	}

	/**
	 * Anyone can call a function with any arguments.
	 *
	 * @covers ::wp_admin_app_call_function
	 * @covers ::wp_admin_app_register_post_functions
	 *
	 * @dataProvider data_functions
	 *
	 * @param string $name The function.
	 * @param array  $args Its arguments after the post type.
	 */
	public function test_functions_check_the_user( $name, $args ) {
		wp_admin_app_register_post_functions();
		$post_id  = self::factory()->post->create( array( 'post_title' => 'Tea' ) );
		$args     = array_map(
			static function ( $arg ) use ( $post_id ) {
				return array( 'the post' ) === $arg ? array( $post_id ) : $arg;
			},
			$args
		);
		$get_code = static function ( $post_type ) use ( $name, $args ) {
			$result = wp_admin_app_call_function( $name, array( $post_type, ...$args ) );
			return is_wp_error( $result ) ? $result->get_error_code() : null;
		};

		$this->assertSame( 'not_allowed', $get_code( 'gone' ), 'An unknown post type' );
		$this->assertSame( 'not_allowed', $get_code( array( 'post' ) ), 'A post type of another type' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 'not_allowed', $get_code( 'post' ), 'A user who can not edit posts' );
		$this->assertSame( 'Tea', get_post( $post_id )->post_title );
		$this->assertSame( 'publish', get_post_status( $post_id ) );

		wp_set_current_user( self::$admin_id );
		$this->assertNull( $get_code( 'post' ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_functions() {
		$ids = array( 'the post' );
		return array(
			'an action'      => array( 'posts/run-action', array( 'move-to-trash', $ids ) ),
			'the view'       => array( 'posts/save-view', array( array( 'perPage' => 50 ) ) ),
			'filter values'  => array( 'posts/get-field-elements', array( 'author' ) ),
			'all posts'      => array( 'posts/get-all', array() ),
			'quick edit'     => array( 'posts/get-quick-edit', array( $ids ) ),
			'saving changes' => array( 'posts/save-quick-edit', array( $ids, array( 'title' => 'Coffee' ) ) ),
		);
	}

	/**
	 * @covers ::wp_admin_app_run_post_action
	 * @covers ::wp_admin_app_get_quick_edit
	 * @covers ::wp_admin_app_save_quick_edit
	 */
	public function test_functions_check_each_post() {
		$own     = self::factory()->post->create( array( 'post_author' => self::$author_id ) );
		$other   = self::factory()->post->create( array( 'post_author' => self::$admin_id ) );
		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_author' => self::$author_id,
			)
		);
		$ids     = array( $own, $other, $page_id );
		wp_set_current_user( self::$author_id );

		$result = wp_admin_app_save_quick_edit( 'post', $ids, array( 'title' => 'New' ) );
		$this->assertSame( 1, $result['done'] );
		$this->assertCount( 2, $result['errors'] );
		$this->assertSame( 'New', get_post( $own )->post_title );
		$this->assertNotSame( 'New', get_post( $other )->post_title );
		$this->assertNotSame( 'New', get_post( $page_id )->post_title );

		$result = wp_admin_app_run_post_action( 'post', 'move-to-trash', $ids );
		$this->assertSame( 1, $result['done'] );
		$this->assertCount( 1, $result['errors'], 'The same message shows once.' );
		$this->assertSame( array( 'trash', 'publish', 'publish' ), array_map( 'get_post_status', $ids ) );
		$this->assertSame( 0, wp_admin_app_run_post_action( 'post', 'set-as-homepage', array( $own ) )['done'] );

		$this->assertWPError( wp_admin_app_get_quick_edit( 'post', array( $other ) ) );
	}

	/**
	 * @covers ::wp_admin_app_get_all_posts
	 * @covers ::wp_admin_app_query_post_ids
	 */
	public function test_all_posts_that_match_are_there_on_every_page() {
		$drafts  = self::factory()->post->create_many( 25, array( 'post_status' => 'draft' ) );
		$private = self::factory()->post->create( array( 'post_status' => 'private' ) );
		self::factory()->post->create_many( 2, array( 'post_status' => 'trash' ) );
		self::factory()->post->create( array( 'post_type' => 'page' ) );
		$_GET['paged']     = '9';
		$_REQUEST['paged'] = '9';
		$get_ids           = static function ( $status ) {
			$_GET['post_status'] = $status;
			$ids                 = array_merge( ...array_column( wp_admin_app_get_all_posts( 'post' ), 'ids' ) );
			sort( $ids );
			return $ids;
		};

		$this->assertSame( $drafts, $get_ids( 'draft' ) );
		$this->assertSame( array( ...$drafts, $private ), array_values( array_intersect( $get_ids( '' ), array( ...$drafts, $private ) ) ) );

		$_GET['post_status'] = 'trash';
		$groups              = wp_admin_app_get_all_posts( 'post' );
		$this->assertCount( 1, $groups, 'Posts that are the same are one group.' );
		$this->assertSame( array( 'restore', 'permanently-delete' ), $groups[0]['actions'] );
	}

	/**
	 * @covers ::wp_admin_app_get_all_posts
	 */
	public function test_all_posts_say_what_the_user_can_do_with_them() {
		$own   = self::factory()->post->create( array( 'post_author' => self::$author_id ) );
		$other = self::factory()->post->create( array( 'post_author' => self::$admin_id ) );
		// Someone who can edit all posts, but only delete their own.
		$user = get_user_by( 'id', self::$author_id );
		$user->add_cap( 'edit_others_posts' );
		wp_set_current_user( 0 );
		wp_set_current_user( self::$author_id );

		$actions = array();
		foreach ( wp_admin_app_get_all_posts( 'post' ) as $group ) {
			$actions += array_fill_keys( $group['ids'], $group['actions'] );
		}
		$this->assertSame( array( 'quick-edit', 'move-to-trash' ), $actions[ $own ] );
		$this->assertSame( array( 'quick-edit' ), $actions[ $other ] );

		$user->remove_cap( 'edit_others_posts' );
		wp_set_current_user( 0 );
		wp_set_current_user( self::$author_id );
		$this->assertWPError( wp_admin_app_get_all_posts( 'post' ), 'The list has a screen of its own for them.' );
	}

	/**
	 * @covers ::wp_admin_app_restore_post
	 */
	public function test_undo_gives_posts_the_status_from_before_the_trash() {
		$post_id = self::factory()->post->create( array( 'post_status' => 'private' ) );
		foreach ( array(
			'undo' => 'private',
			''     => 'draft',
		) as $value => $status ) {
			wp_trash_post( $post_id );
			wp_admin_app_run_post_action( 'post', 'restore', array( $post_id ), $value );
			$this->assertSame( $status, get_post_status( $post_id ) );
		}
	}

	/**
	 * @covers ::wp_admin_app_run_post_action
	 *
	 * @dataProvider data_actions
	 *
	 * @param string $action   The action.
	 * @param mixed  $value    Its value.
	 * @param string $status   The status of the page before.
	 * @param array  $expected The properties of the page that change.
	 */
	public function test_actions( $action, $value, $status, $expected ) {
		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => $status,
			)
		);
		$result  = wp_admin_app_run_post_action( 'page', $action, array( $page_id ), $value );

		$this->assertSame(
			array(
				'done'   => 1,
				'errors' => array(),
			),
			$result
		);
		$this->assertSame( $expected, array_intersect_key( get_post( $page_id, ARRAY_A ) ?? array(), $expected ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_actions() {
		return array(
			array( 'move-to-trash', null, 'publish', array( 'post_status' => 'trash' ) ),
			array( 'permanently-delete', null, 'trash', array() ),
			array( 'rename-post', 'Tea \\ "coffee"', 'publish', array( 'post_title' => 'Tea \\ "coffee"' ) ),
			array( 'order-pages', '-3', 'publish', array( 'menu_order' => -3 ) ),
		);
	}

	/**
	 * @covers ::wp_admin_app_run_post_action
	 * @covers ::wp_admin_app_save_quick_edit
	 */
	public function test_a_post_that_someone_else_edits_does_not_change() {
		$post_id = self::factory()->post->create( array( 'post_title' => 'Tea' ) );
		update_post_meta( $post_id, '_edit_lock', time() . ':' . self::$author_id );
		$name = get_userdata( self::$author_id )->display_name;

		foreach ( array(
			wp_admin_app_run_post_action( 'post', 'rename-post', array( $post_id ), 'Coffee' ),
			wp_admin_app_save_quick_edit( 'post', array( $post_id ), array( 'title' => 'Coffee' ) ),
		) as $result ) {
			$this->assertSame( 0, $result['done'] );
			$this->assertStringContainsString( $name, $result['errors'][0] );
		}
		$this->assertSame( 'Tea', get_post( $post_id )->post_title );
	}

	/**
	 * @covers ::wp_admin_app_save_post_list_view
	 * @covers ::wp_admin_app_get_post_list_screen
	 */
	public function test_the_view_is_saved_next_to_other_preferences() {
		$key = $GLOBALS['wpdb']->get_blog_prefix() . 'persisted_preferences';
		update_user_meta( self::$admin_id, $key, array( 'core' => array( 'fixedToolbar' => true ) ) );

		$changes = array(
			'perPage' => 50,
			'evil'    => 'x',
		);
		wp_admin_app_save_post_list_view( 'post', $changes );
		$this->assertSame( array( 'perPage' => 50 ), wp_admin_app_get_post_list_screen( 'post' )['layers']['persistedView'] );
		$this->assertTrue( get_user_meta( self::$admin_id, $key, true )['core']['fixedToolbar'] );

		wp_admin_app_save_post_list_view( 'post', null );
		$this->assertNull( wp_admin_app_get_post_list_screen( 'post' )['layers']['persistedView'] );
	}

	/**
	 * @covers ::wp_admin_app_get_post_list_screen
	 */
	public function test_the_most_common_filters_always_show() {
		// WordPress keeps the columns of a screen, also those from before an earlier test. So the list has a screen of its own.
		$list_screen     = clone get_current_screen();
		$list_screen->id = 'edit-post-filters';

		$GLOBALS['wp_admin_app_posts_list_table'] = new WP_Admin_App_Posts_List_Table( array( 'screen' => $list_screen ) );

		$screen  = wp_admin_app_get_post_list_screen( 'post' );
		$filters = array_column( $screen['fields'], 'filterBy', 'id' );

		$this->assertTrue( $filters['author']['isPrimary'] );
		$this->assertSame( array( 'isAny' ), $filters['status']['operators'] );
		$this->assertTrue( $filters['status']['isPrimary'] );
		$this->assertArrayNotHasKey( 'isPrimary', $filters['categories'] );
		$this->assertSame( 'Search posts', $screen['labels']['search'] );
	}

	/**
	 * @covers ::wp_admin_app_get_post_list_screen
	 */
	public function test_only_posts_with_a_page_on_the_site_have_a_preview() {
		$get_layouts = static fn() => array_keys( wp_admin_app_get_post_list_screen( 'post' )['layers']['defaultLayouts'] );
		$this->assertSame( array( 'table', 'grid', 'list' ), $get_layouts() );

		$_GET['post_status'] = 'trash';
		$this->assertSame( array( 'table', 'grid' ), $get_layouts() );
		unset( $_GET['post_status'] );

		add_filter( 'is_post_type_viewable', '__return_false' );
		$this->assertSame( array( 'table', 'grid' ), $get_layouts() );
	}

	/**
	 * @covers ::wp_admin_app_hide_preview_toolbar
	 */
	public function test_a_preview_has_no_toolbar() {
		$this->assertTrue( apply_filters( 'show_admin_bar', true ) );
		$_GET['wp_site_preview'] = '1';
		$this->assertFalse( apply_filters( 'show_admin_bar', true ) );
	}

	/**
	 * @covers ::wp_admin_app_stop_preview_transitions
	 */
	public function test_a_preview_has_no_view_transitions() {
		$this->assertSame( PHP_INT_MAX, has_action( 'wp_head', 'wp_admin_app_stop_preview_transitions' ), 'It comes after the styles of the theme.' );
		$this->assertSame( '', get_echo( 'wp_admin_app_stop_preview_transitions' ) );
		$_GET['wp_site_preview'] = '1';
		$this->assertStringContainsString( 'navigation: none', get_echo( 'wp_admin_app_stop_preview_transitions' ) );
	}

	/**
	 * @covers ::wp_admin_app_replace_transition
	 */
	public function test_the_app_has_no_view_transitions() {
		wp_enqueue_view_transitions_admin_css();
		wp_admin_app_enqueue();
		$this->assertSame( 0, has_action( 'admin_print_styles', 'wp_admin_app_replace_transition' ) );
		$this->assertStringContainsString( 'href="#wpbody"', get_echo( 'wp_admin_app_replace_transition' ), 'The page waits for its frame.' );
		$this->assertFalse( wp_style_is( 'wp-view-transitions-admin' ) );
	}

	/**
	 * @covers ::wp_admin_app_enqueue_style
	 */
	public function test_the_styles_of_the_app_are_after_the_others() {
		global $wp_actions, $wp_styles;
		$styles    = $wp_styles;
		$wp_styles = null;
		unset( $wp_actions['admin_enqueue_scripts'] );
		add_action( 'admin_enqueue_scripts', static fn() => wp_enqueue_style( 'of-a-plugin', '/plugin.css' ), 1000 );

		// Before `admin-header.php`.
		wp_admin_app_enqueue_form();
		wp_admin_app_enqueue();
		wp_enqueue_style( 'colors' );
		do_action( 'admin_enqueue_scripts', 'edit.php' );
		wp_styles()->all_deps( wp_styles()->queue );
		$order     = array_values( array_intersect( wp_styles()->to_do, array( 'common', 'of-a-plugin', 'wp-media-utils', 'wp-admin-app' ) ) );
		$wp_styles = $styles;

		$this->assertSame( array( 'common', 'of-a-plugin', 'wp-media-utils', 'wp-admin-app' ), $order );
	}

	/**
	 * @covers ::wp_admin_app_get_quick_edit
	 * @covers ::wp_admin_app_get_quick_edit_layout
	 */
	public function test_quick_edit_only_has_the_fields_that_the_user_can_change() {
		$get = static function ( $ids ) {
			$data = wp_admin_app_get_quick_edit( 'post', $ids );
			return array( $data['item'], array_column( $data['fields'], null, 'id' ), $data['form']['fields'] );
		};
		$ids = self::factory()->post->create_many(
			2,
			array(
				'post_title'  => 'Tea &amp; <b>milk</b>',
				'post_author' => self::$author_id,
				'post_status' => 'draft',
			)
		);

		list( $item, $fields, $layout ) = $get( array( $ids[0] ) );
		$this->assertSame( 'Tea &amp; <b>milk</b>', $item['title'] );
		$this->assertArrayHasKey( 'author', $fields );
		$this->assertSame( 'title', $layout[0] );

		list( $item, , $layout ) = $get( $ids );
		$this->assertSame( array( 'categories', 'tags' ), array_keys( $item ), 'All other values of several posts can be different.' );
		$this->assertContains( 'status', $layout );
		$this->assertNotContains( 'title', $layout );

		wp_set_current_user( self::$author_id );
		$this->assertArrayNotHasKey( 'author', $get( array( $ids[0] ) )[1] );
	}

	/**
	 * @covers ::wp_admin_app_get_quick_edit
	 */
	public function test_quick_edit_is_not_for_posts_in_the_trash() {
		$post_id = self::factory()->post->create();
		$this->assertIsArray( wp_admin_app_get_quick_edit( 'post', array( $post_id ) ) );

		wp_trash_post( $post_id );
		$this->assertWPError( wp_admin_app_get_quick_edit( 'post', array( $post_id ) ) );
	}

	/**
	 * @covers ::_wp_admin_app_stack_form_fields
	 */
	public function test_quick_edit_has_its_fields_below_each_other() {
		$fields = _wp_admin_app_stack_form_fields(
			array(
				array(
					'id'     => 'title',
					'layout' => array( 'type' => 'panel' ),
				),
				array(
					'id'       => 'details',
					'layout'   => array( 'type' => 'card' ),
					'children' => array(
						'slug',
						array(
							'id'       => 'discussion',
							'children' => array( 'comment_status', 'ping_status' ),
						),
						array(
							'id'       => 'size',
							'layout'   => array( 'type' => 'row' ),
							'children' => array( 'width', array( 'id' => 'height' ) ),
						),
					),
				),
			)
		);

		$row = array(
			'children' => array( 'width', 'height' ),
			'id'       => 'size',
			'layout'   => array( 'type' => 'row' ),
		);
		$this->assertSame( array( 'title', 'slug', 'comment_status', 'ping_status', $row ), $fields, 'A row of a plugin stays.' );
	}

	/**
	 * @covers ::wp_admin_app_get_quick_edit
	 * @covers ::wp_admin_app_save_quick_edit
	 * @covers ::_wp_admin_app_get_bulk_edit_field
	 */
	public function test_a_bulk_edit_only_changes_what_someone_chose() {
		add_filter( 'theme_post_templates', static fn() => array( 'wide.php' => 'Wide' ) );
		$ids = self::factory()->post->create_many(
			2,
			array(
				'post_status'    => 'draft',
				'comment_status' => 'open',
				'ping_status'    => 'open',
				'meta_input'     => array( '_wp_page_template' => 'wide.php' ),
			)
		);

		$fields = array_column( wp_admin_app_get_quick_edit( 'post', $ids )['fields'], null, 'id' );
		foreach ( array( 'status', 'comment_status', 'ping_status', 'template' ) as $id ) {
			$this->assertSame( '', $fields[ $id ]['elements'][0]['value'] );
			$this->assertSame( 'No change', $fields[ $id ]['elements'][0]['label'] );
		}
		$this->assertSame( array( '', 'open', 'closed' ), array_column( $fields['ping_status']['elements'], 'value' ) );
		$this->assertSame( array( '', 'default', 'wide.php' ), array_column( $fields['template']['elements'], 'value' ) );

		$changes = array(
			'status'         => '',
			'comment_status' => '',
			'ping_status'    => 'closed',
			'template'       => '',
		);
		$this->assertSame( 2, wp_admin_app_save_quick_edit( 'post', $ids, $changes )['done'] );
		$post = get_post( $ids[1] );
		$this->assertSame( array( 'draft', 'open', 'closed' ), array( $post->post_status, $post->comment_status, $post->ping_status ) );
		$this->assertSame( 'wide.php', get_page_template_slug( $post ) );

		$this->assertSame( 2, wp_admin_app_save_quick_edit( 'post', $ids, array( 'template' => 'default' ) )['done'] );
		$this->assertSame( '', get_page_template_slug( $post ) );
	}

	/**
	 * @covers ::wp_admin_app_get_quick_edit_fields
	 */
	public function test_quick_edit_has_an_author_who_can_not_write_anymore() {
		$author_id = self::factory()->user->create(
			array(
				'role'         => 'subscriber',
				'display_name' => 'Former author',
			)
		);
		$post_id   = self::factory()->post->create( array( 'post_author' => $author_id ) );
		$elements  = wp_admin_app_get_quick_edit_fields( 'post', array( $post_id ) )['author']['elements'];

		$this->assertSame( 'Former author', array_column( $elements, 'label', 'value' )[ $author_id ] );
	}

	/**
	 * @covers ::wp_admin_app_get_post_date
	 */
	public function test_dates_have_the_format_of_the_site() {
		update_option( 'date_format', 'd.m.Y' );
		update_option( 'time_format', 'H:i' );
		$post = self::factory()->post->create_and_get( array( 'post_date' => '2020-03-09 14:05:00' ) );

		$this->assertSame( '09.03.2020 14:05', wp_admin_app_get_post_date( $post )['time'] );
	}

	/**
	 * @covers ::wp_admin_app_get_quick_edit
	 * @covers ::wp_admin_app_save_quick_edit
	 * @covers ::wp_admin_app_get_or_create_terms
	 */
	public function test_a_bulk_edit_changes_the_terms_as_the_classic_list() {
		list( $all, $some, $new ) = self::factory()->category->create_many( 3 );
		wp_update_term( $some, 'category', array( 'name' => 'Food & drinks' ) );
		$ids   = self::factory()->post->create_many( 2 );
		$names = static function ( $id ) {
			return wp_get_post_tags( $id, array( 'fields' => 'names' ) );
		};
		wp_set_post_categories( $ids[0], array( $all, $some ) );
		wp_set_post_categories( $ids[1], array( $all ) );
		wp_set_post_tags( $ids[0], 'tea' );
		wp_set_post_tags( $ids[1], 'tea' );

		$data   = wp_admin_app_get_quick_edit( 'post', $ids );
		$fields = array_column( $data['fields'], null, 'id' );
		$this->assertSame( array( $all ), array_column( $data['item']['categories'], 'id' ) );
		$this->assertSame( 'Categories', $fields['categories']['label'] );
		$this->assertSame( 'On some of the items: Food & drinks.', $fields['categories']['description'] );
		$this->assertSame( array(), $data['item']['tags'] );
		$this->assertSame( 'Tags to add', $fields['tags']['label'] );
		$this->assertSame( 'The items keep the ones that they have. Press Enter to create a new one.', $fields['tags']['description'] );

		$changes = array(
			'categories' => array(
				'add'    => array( $new ),
				'remove' => array( $all ),
			),
			'tags'       => array( 'add' => array( 'Coffee', '2026' ) ),
		);
		$this->assertSame( 2, wp_admin_app_save_quick_edit( 'post', $ids, $changes )['done'] );
		$this->assertSameSets( array( $some, $new ), wp_get_post_categories( $ids[0] ) );
		$this->assertSame( array( $new ), wp_get_post_categories( $ids[1] ) );
		$this->assertSameSets( array( 'tea', 'Coffee', '2026' ), $names( $ids[0] ) );
		$this->assertSameSets( array( 'tea', 'Coffee', '2026' ), $names( $ids[1] ) );

		// A post always has a category.
		wp_admin_app_save_quick_edit( 'post', $ids, array( 'categories' => array( 'remove' => array( $new ) ) ) );
		$this->assertSame( array( $some ), wp_get_post_categories( $ids[0] ) );
		$this->assertSame( array( (int) get_option( 'default_category' ) ), wp_get_post_categories( $ids[1] ) );
	}

	/**
	 * @covers ::wp_admin_app_get_quick_edit
	 * @covers ::wp_admin_app_save_quick_edit
	 * @covers ::wp_admin_app_get_or_create_terms
	 */
	public function test_quick_edit_has_the_terms_of_the_post_in_a_taxonomy_of_any_size() {
		$post_id = self::factory()->post->create();
		wp_set_post_tags( $post_id, 'Coffee,Tea' );
		$data   = wp_admin_app_get_quick_edit( 'post', array( $post_id ) );
		$fields = array_column( $data['fields'], null, 'id' );
		$this->assertSame( array( 'Coffee', 'Tea' ), array_column( $data['item']['tags'], 'name' ) );
		$this->assertSame( '/wp/v2/tags', $fields['tags']['searchPath'] );
		$this->assertArrayNotHasKey( 'elements', $fields['tags'] );

		// Someone can have created a tag since the form opened. It is not created again.
		self::factory()->tag->create( array( 'name' => 'Milk' ) );
		$changes = array(
			'tags' => array(
				'add'    => array( 'milk' ),
				'remove' => array( $data['item']['tags'][0]['id'] ),
			),
		);
		wp_admin_app_save_quick_edit( 'post', array( $post_id ), $changes );
		$this->assertSameSets( array( 'Milk', 'Tea' ), wp_get_post_tags( $post_id, array( 'fields' => 'names' ) ) );
	}

	/**
	 * @covers ::wp_admin_app_get_quick_edit_fields
	 * @covers ::wp_admin_app_get_or_create_terms
	 */
	public function test_quick_edit_only_creates_terms_that_the_user_can_create() {
		$post_id = self::factory()->post->create( array( 'post_author' => self::$author_id ) );
		wp_set_current_user( self::$author_id );
		$fields = array_column( wp_admin_app_get_quick_edit( 'post', array( $post_id ) )['fields'], null, 'id' );
		$this->assertFalse( $fields['categories']['canCreate'] );
		$this->assertTrue( $fields['tags']['canCreate'] );

		$result = wp_admin_app_save_quick_edit(
			'post',
			array( $post_id ),
			array(
				'title'      => 'New',
				'categories' => array( 'add' => array( 'Drinks' ) ),
			)
		);
		$this->assertSame( 0, $result['done'] );
		$this->assertSame( array( 'categories' ), array_keys( $result['fieldErrors'] ) );
		$this->assertNull( term_exists( 'Drinks', 'category' ) );
		$this->assertNotSame( 'New', get_post( $post_id )->post_title );
	}

	/**
	 * @covers ::wp_admin_app_save_quick_edit
	 */
	public function test_quick_edit_returns_the_problems_of_the_fields() {
		$post_id = self::factory()->post->create();
		$result  = wp_admin_app_save_quick_edit( 'post', array( $post_id ), array( 'comment_status' => 'maybe' ) );

		$this->assertSame( 0, $result['done'] );
		$this->assertSame( array( 'comment_status' ), array_keys( $result['fieldErrors'] ) );
	}

	/**
	 * @covers ::wp_admin_app_post_list_init
	 * @covers ::wp_admin_app_open
	 * @covers ::wp_admin_app_get_data
	 */
	public function test_the_page_has_the_posts_and_the_notices() {
		self::factory()->post->create( array( 'post_title' => 'Tea & <b>milk</b></script>' ) );
		$_GET['post_type'] = 'post';

		$filter = new MockAction();
		add_filter( 'post_row_actions', array( $filter, 'filter' ) );
		$open = wp_admin_app_post_list_init( 'post' );
		$this->assertSame( 0, $filter->get_call_count(), 'The rows come after the hooks of the header.' );
		add_action(
			'admin_notices',
			static function () {
				wp_admin_notice( 'A notice of a plugin' );
			}
		);
		$html = get_echo(
			static function () use ( $open ) {
				$rest = $open();
				do_action( 'admin_notices' );
				echo $rest;
			}
		);
		$this->assertGreaterThan( 0, $filter->get_call_count() );

		$body = Dom\HTMLDocument::createFromString( "<!DOCTYPE html><body>$html", LIBXML_NOERROR )->body;
		$this->assertStringContainsString( 'A notice of a plugin', $body->querySelector( '#wp-admin-app-printed > #wp-admin-app-notices' )->textContent );
		$data = json_decode( $body->querySelector( '#wp-admin-app-data' )->textContent, true );
		$this->assertSame( array( 'Tea & milk' ), array_column( $data['posts']['items'], 'title' ) );
		$this->assertSame( 1, $data['posts']['totalItems'] );
		$this->assertSame( 1, wp_verify_nonce( $data['nonce'], 'admin-app' ) );
		$this->assertSame( '', $body->querySelector( '#wp-admin-app-root' )->innerHTML, 'React draws the list.' );
		$this->assertStringContainsString( 'admin_app=off', $body->querySelector( 'noscript' )->innerHTML );
	}

	/**
	 * @covers ::wp_admin_app_init
	 * @covers ::wp_admin_app_balance_html
	 *
	 * @dataProvider data_broken_notices
	 *
	 * @param string $notice   What a plugin prints.
	 * @param string $expected The text that shows.
	 */
	public function test_a_broken_notice_does_not_contain_the_rest_of_the_page( $notice, $expected ) {
		$_GET['post_type'] = 'post';
		$open              = wp_admin_app_post_list_init( 'post' );
		add_action(
			'admin_notices',
			static function () use ( $notice ) {
				echo $notice;
			}
		);
		$html = get_echo(
			static function () use ( $open ) {
				do_action( 'admin_notices' );
				echo $open();
			}
		);

		$body = Dom\HTMLDocument::createFromString( "<!DOCTYPE html><body>$html", LIBXML_NOERROR )->body;
		$this->assertSame( $expected, trim( $body->querySelector( '#wp-admin-app-printed > #wp-admin-app-notices' )->textContent ) );
		$this->assertNotNull( $body->querySelector( '#wp-admin-app-root' ) );
		$this->assertNull( $body->querySelector( '#wp-admin-app-notices #wp-admin-app-data' ) );
		$this->assertIsArray( json_decode( $body->querySelector( '#wp-admin-app-data' )->textContent, true ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_broken_notices() {
		return array(
			'an end too many' => array( '<div class="notice">Größe</div></div></div>', 'Größe' ),
			'no end'          => array( '<div class="notice"><p><b>Größe', 'Größe' ),
			'an open comment' => array( '<div class="notice">Größe</div><!-- The end -', 'Größe' ),
			'an open style'   => array( '<div class="notice">Größe</div><style>', 'Größe' ),
			'an open script'  => array( '<div class="notice">Größe</div><script>', 'Größe' ),
		);
	}

	/**
	 * @covers ::wp_admin_app_get_post_list_screen
	 */
	public function test_the_list_checks_the_user_each_time_it_renders() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->expectException( RuntimeException::class );
		wp_admin_app_get_post_list_screen( 'post' );
	}

	/**
	 * The classic list shows when the app returns nothing.
	 *
	 * @covers ::wp_admin_app_post_list_init
	 */
	public function test_the_app_leaves_the_list_to_the_classic_screen_when_it_fails() {
		add_filter(
			'views_edit-post',
			static function () {
				throw new Error( 'A plugin fails.' );
			}
		);
		$log  = ini_set( 'error_log', '/dev/null' );
		$open = wp_admin_app_post_list_init( 'post' );
		// Nothing of the app, and the page is one of a classic screen again.
		$this->expectOutputString( get_echo( 'wp_admin_app_print_classic_script' ) );
		$this->assertSame( '', $open() );
		ini_set( 'error_log', $log );
	}

	/**
	 * @covers ::wp_admin_app_enqueue
	 * @covers ::wp_admin_app_print_prefetch_script
	 */
	public function test_the_files_of_the_editor_load_ahead_when_the_page_is_there() {
		// Other tests printed some of the files already.
		$GLOBALS['wp_styles']  = null;
		$GLOBALS['wp_scripts'] = null;
		wp_admin_app_enqueue();
		$is_in_head = has_action( 'admin_head', 'wp_prefetch_admin_assets' );
		$html       = get_echo( 'wp_admin_app_print_prefetch_script' );

		$this->assertFalse( $is_in_head );
		$this->assertStringContainsString( "addEventListener( 'load'", $html );
		$this->assertStringContainsString( '/css/dist/edit-post/style', $html );
		$this->assertStringNotContainsString( '<link', $html, 'The browser would load it with the page.' );
	}

	/**
	 * @covers ::wp_prefetch_admin_assets
	 */
	public function test_the_login_page_loads_the_app_ahead() {
		$GLOBALS['wp_styles']  = null;
		$GLOBALS['wp_scripts'] = null;
		// One of its callbacks sends headers.
		remove_all_actions( 'login_init' );
		do_action( 'login_init' );
		// Default login lands on the Dashboard (`wp-admin-app-more`).
		$html = get_echo( 'wp_prefetch_admin_assets' );
		$this->assertMatchesRegularExpression( '#<link[^>]*/js/dist/admin-app(?:\.min)?\.js#', $html );
		$this->assertMatchesRegularExpression( '#<link[^>]*/js/dist/admin-app-more#', $html );
		$this->assertMatchesRegularExpression( '#<link[^>]*/js/dist/admin-app-dataviews#', $html );
		$this->assertMatchesRegularExpression( '#<link[^>]*/js/dist/vendor/react-dom#', $html );
		$this->assertMatchesRegularExpression( '#<link[^>]*/css/dist/admin-app/style#', $html );

		// Redirect to Posts prefetches `wp-admin-app-posts`.
		$_REQUEST['redirect_to'] = admin_url( 'edit.php' );
		$html                    = get_echo( 'wp_prefetch_admin_assets' );
		$this->assertMatchesRegularExpression( '#<link[^>]*/js/dist/admin-app-posts#', $html );
		$this->assertMatchesRegularExpression( '#<link[^>]*/js/dist/admin-app-dataviews#', $html );
		$this->assertDoesNotMatchRegularExpression( '#<link[^>]*/js/dist/admin-app-more#', $html );

		// Redirect to Users prefetches `wp-admin-app-list`.
		$_REQUEST['redirect_to'] = admin_url( 'users.php' );
		$html                    = get_echo( 'wp_prefetch_admin_assets' );
		$this->assertMatchesRegularExpression( '#<link[^>]*/js/dist/admin-app-list#', $html );
		$this->assertDoesNotMatchRegularExpression( '#<link[^>]*/js/dist/admin-app-posts#', $html );

		// Redirect to General Settings prefetches only the small shell.
		$_REQUEST['redirect_to'] = admin_url( 'options-general.php' );
		$html                    = get_echo( 'wp_prefetch_admin_assets' );
		$this->assertMatchesRegularExpression( '#<link[^>]*/js/dist/admin-app(?:\.min)?\.js#', $html );
		$this->assertDoesNotMatchRegularExpression( '#<link[^>]*/js/dist/admin-app-dataviews#', $html );
		$this->assertDoesNotMatchRegularExpression( '#<link[^>]*/js/dist/admin-app-posts#', $html );

		$_REQUEST['redirect_to'] = home_url( '/shop/' );
		$html                    = get_echo( 'wp_prefetch_admin_assets' );
		unset( $_REQUEST['redirect_to'] );
		$this->assertSame( '', $html );
	}

	/**
	 * The app that asks for another screen has the scripts and their translations, which are large.
	 *
	 * @covers ::wp_admin_app_get_scripts
	 */
	public function test_a_request_of_the_app_gets_no_scripts() {
		$GLOBALS['wp_scripts']          = null;
		$_SERVER['HTTP_X_WP_ADMIN_APP'] = '1';
		$html                           = wp_admin_app_get_scripts( '', array( 'screen' => array( 'file' => 'options-general.php' ) ) );
		unset( $_SERVER['HTTP_X_WP_ADMIN_APP'] );
		$this->assertSame( '', $html );
		$this->assertTrue( wp_script_is( 'wp-admin-app', 'done' ), 'Scripts of plugins are the same as on a page.' );
	}

	/**
	 * @covers ::wp_admin_app_get_screen_handle
	 * @covers ::wp_admin_app_get_scripts
	 * @covers ::wp_admin_app_resolve_bundle_entries
	 */
	public function test_each_screen_prints_only_its_own_split_scripts() {
		$cases = array(
			'settings' => array(
				'data'     => array( 'screen' => array( 'file' => 'options-general.php' ) ),
				'expected' => '',
				'present'  => array( 'wp-admin-app-js' ),
				'absent'   => array(
					'wp-components-js',
					'wp-theme-js',
					'wp-admin-app-ui-js',
					'wp-admin-app-forms-js',
					'wp-admin-app-overlays-js',
					'wp-admin-app-dataviews-js',
					'wp-admin-app-posts-js',
					'wp-admin-app-list-js',
					'wp-admin-app-quick-edit-js',
					'wp-admin-app-plugin-details-js',
					'wp-admin-app-more-js',
				),
			),
			'posts'    => array(
				'data'     => array(
					'screen' => array( 'postType' => 'post' ),
					'posts'  => array( 'items' => array() ),
				),
				'expected' => 'wp-admin-app-posts',
				'present'  => array( 'wp-admin-app-js', 'wp-admin-app-ui-js', 'wp-admin-app-dataviews-js', 'wp-admin-app-posts-js' ),
				'absent'   => array(
					'wp-theme-js',
					'wp-admin-app-overlays-js',
					'wp-admin-app-list-js',
					'wp-admin-app-quick-edit-js',
					'wp-admin-app-plugin-details-js',
					'wp-admin-app-more-js',
				),
			),
			'list'     => array(
				'data'     => array(
					'screen' => array(
						'file' => 'users.php',
						'list' => array( 'args' => array() ),
					),
				),
				'expected' => 'wp-admin-app-list',
				'present'  => array( 'wp-admin-app-js', 'wp-admin-app-ui-js', 'wp-admin-app-dataviews-js', 'wp-admin-app-list-js' ),
				'absent'   => array(
					'wp-theme-js',
					'wp-admin-app-overlays-js',
					'wp-admin-app-posts-js',
					'wp-admin-app-quick-edit-js',
					'wp-admin-app-plugin-details-js',
					'wp-admin-app-more-js',
				),
			),
			'more'     => array(
				'data'     => array(
					'screen' => array(
						'file'      => 'index.php',
						'dashboard' => array( 'page' => 'index.php' ),
					),
				),
				'expected' => 'wp-admin-app-more',
				'present'  => array( 'wp-admin-app-js', 'wp-admin-app-ui-js', 'wp-admin-app-dataviews-js', 'wp-admin-app-more-js' ),
				'absent'   => array(
					'wp-theme-js',
					'wp-admin-app-overlays-js',
					'wp-admin-app-posts-js',
					'wp-admin-app-list-js',
					'wp-admin-app-quick-edit-js',
					'wp-admin-app-plugin-details-js',
				),
			),
		);

		foreach ( $cases as $name => $case ) {
			$GLOBALS['wp_scripts'] = null;
			$this->assertSame( $case['expected'], wp_admin_app_get_screen_handle( $case['data'] ), $name );

			$html = wp_admin_app_get_scripts( '', $case['data'] );
			foreach ( $case['present'] as $script_id ) {
				$this->assertStringContainsString( "id=\"$script_id\"", $html, "$name should print $script_id" );
			}
			foreach ( $case['absent'] as $script_id ) {
				$this->assertStringNotContainsString( "id=\"$script_id\"", $html, "$name should not print $script_id" );
			}
			$this->assertStringContainsString( 'window.wpAdminAppBundles =', $html, "$name should publish remaining bundle map" );
			$this->assertStringContainsString( 'window.wp?.adminApp?.start?.();', $html, "$name should boot the app" );
		}

		// Site screens and the post form also share the wp-admin-app-ui runtime.
		$GLOBALS['wp_scripts'] = null;
		$scripts               = wp_scripts();
		foreach ( array(
			'wp-admin-app-changes',
			'wp-admin-app-connect',
			'wp-admin-app-permissions',
			'wp-admin-app-connectors',
			'wp-admin-app-fonts',
			'wp-admin-app-navigation',
			'wp-admin-app-patterns',
			'wp-admin-app-post-form',
			'wp-admin-app-styles',
			'wp-admin-app-templates',
		) as $handle ) {
			$this->assertContains(
				'wp-admin-app-ui',
				$scripts->registered[ $handle ]->deps,
				"$handle should depend on wp-admin-app-ui"
			);
		}
	}

	/**
	 * @covers ::wp_admin_app_get_screen
	 */
	public function test_the_width_of_a_list_is_a_setting_of_the_user() {
		$this->assertSame(
			array(
				'name'  => 'list_width_edit-post',
				'value' => 0,
			),
			wp_admin_app_get_screen()['listWidth']
		);

		// Anything can be in a cookie.
		foreach ( array(
			'500'  => 500,
			'9999' => 800,
			'-5'   => 0,
			'wide' => 0,
		) as $saved => $expected ) {
			$GLOBALS['_updated_user_settings'] = array( 'list_width_edit-post' => (string) $saved );
			$this->assertSame( $expected, wp_admin_app_get_screen()['listWidth']['value'] );
		}

		// Another screen has its own.
		$GLOBALS['_updated_user_settings'] = array( 'list_width_edit-post' => '500' );
		set_current_screen( 'edit-page' );
		$this->assertSame( 0, wp_admin_app_get_screen()['listWidth']['value'] );
	}
}
