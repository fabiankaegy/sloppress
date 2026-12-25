<?php

/**
 * Tests the homepage and the posts page in the list of pages.
 *
 * @group admin
 * @group admin-app
 */
class Tests_Admin_WpAdminAppHomepage extends WP_UnitTestCase {

	/**
	 * The IDs of the pages, by their title.
	 *
	 * @var int[]
	 */
	private static $pages = array();

	/**
	 * @var int
	 */
	private static $admin_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';

		self::$admin_id = $factory->user->create( array( 'role' => 'administrator' ) );
		foreach ( array( 'About', 'Blog', 'Team', 'Welcome' ) as $title ) {
			self::$pages[ $title ] = $factory->post->create(
				array(
					'post_type'   => 'page',
					'post_title'  => $title,
					'post_parent' => 'Welcome' === $title ? self::$pages['About'] : 0,
				)
			);
		}
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::$admin_id );
		set_current_screen( 'edit-page' );
	}

	public function tear_down() {
		unset( $GLOBALS['wp_admin_app_posts_list_table'] );
		$_GET     = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	/**
	 * Makes Welcome the homepage, and Blog the posts page.
	 */
	private function set_pages() {
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', self::$pages['Welcome'] );
		update_option( 'page_for_posts', self::$pages['Blog'] );
	}

	/**
	 * Returns the list of pages.
	 *
	 * @param array $view  What is different from the usual view.
	 * @param int   $paged The number of the page.
	 * @return array The list.
	 */
	private function get_list( $view = array(), $paged = 1 ) {
		unset( $GLOBALS['wp_admin_app_posts_list_table'] );
		$_REQUEST['paged'] = $paged;
		$_GET['post_type'] = 'page';
		$_GET['paged']     = $paged;
		return wp_admin_app_get_posts(
			'page',
			$view + array(
				'type'       => 'table',
				'perPage'    => 20,
				'fields'     => array( 'status', 'date' ),
				'showLevels' => true,
				'sort'       => array(
					'field'     => 'title',
					'direction' => 'asc',
				),
			),
			false
		);
	}

	/**
	 * @covers ::wp_admin_app_order_site_pages
	 */
	public function test_the_homepage_and_the_posts_page_come_first() {
		$this->set_pages();

		$items = $this->get_list()['items'];
		$this->assertSame( array( 'Welcome', 'Blog', 'About', 'Team' ), array_column( $items, 'title' ) );
		$this->assertSame( array( 0, 0, 0, 0 ), array_column( $items, 'level' ) );
		$this->assertSame( array( array( 'Homepage' ), array( 'Posts page' ), array(), array() ), array_column( $items, 'states' ) );
		$this->assertSame( array( 'homepage', 'posts', null, null ), array_column( $items, 'sitePage' ) );

		// Without a tree, and with another order.
		$view = array(
			'showLevels' => false,
			'sort'       => array(
				'field'     => 'title',
				'direction' => 'desc',
			),
			'perPage'    => 3,
		);
		$list = $this->get_list( $view );
		$this->assertSame( array( 'Welcome', 'Blog', 'Team' ), array_column( $list['items'], 'title' ) );
		$this->assertSame( 4, $list['totalItems'] );
		$this->assertSame( array( 'About' ), array_column( $this->get_list( $view, 2 )['items'], 'title' ), 'No page is there twice.' );
	}

	/**
	 * @covers ::wp_admin_app_get_latest_posts_row
	 */
	public function test_a_homepage_with_the_latest_posts_is_in_the_list_too() {
		update_option( 'show_on_front', 'posts' );

		$list = $this->get_list();
		$this->assertSame( array( 'Homepage', 'About', 'Welcome', 'Blog', 'Team' ), array_column( $list['items'], 'title' ) );
		$this->assertSame( 0, $list['items'][0]['id'] );
		$this->assertSame( home_url( '/' ), $list['items'][0]['link'] );
		$this->assertContains( 'homepage-settings', $list['items'][0]['actions'] );
		$this->assertSame( 4, $list['totalItems'], 'It is not a page.' );

		$this->assertNotContains(
			0,
			array_column(
				$this->get_list(
					array(
						'perPage'    => 2,
						'showLevels' => false,
					),
					2
				)['items'],
				'id'
			)
		);
	}

	/**
	 * @covers ::wp_admin_app_has_site_pages
	 *
	 * @dataProvider data_views
	 *
	 * @param array $view     The view.
	 * @param bool  $expected Whether the list starts with the homepage.
	 */
	public function test_only_lists_of_all_pages_start_with_them( $view, $expected ) {
		$this->assertSame( $expected, wp_admin_app_has_site_pages( 'page', $view ) );
		$this->assertFalse( wp_admin_app_has_site_pages( 'post', $view ) );
	}

	/**
	 * @covers ::wp_admin_app_has_site_pages
	 */
	public function test_the_list_of_what_uses_something_has_only_that() {
		$_GET['uses'] = 'wp_block:1';
		$has_pages    = wp_admin_app_has_site_pages( 'page', array() );
		unset( $_GET['uses'] );
		$this->assertFalse( $has_pages );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public function data_views() {
		$filter = static function ( $field, $value ) {
			return array(
				'filters' => array(
					array(
						'field'    => $field,
						'operator' => 'isAny',
						'value'    => $value,
					),
				),
			);
		};
		return array(
			'all'       => array( array(), true ),
			'published' => array( $filter( 'status', array( 'publish' ) ), true ),
			'drafts'    => array( $filter( 'status', 'draft' ), false ),
			'an author' => array( $filter( 'author', array( 1 ) ), false ),
			'no author' => array( $filter( 'author', array() ), true ),
			'a search'  => array( array( 'search' => 'tea' ), false ),
		);
	}

	/**
	 * @covers ::wp_admin_app_save_homepage_settings
	 */
	public function test_the_settings_can_create_a_page() {
		$result = wp_admin_app_save_homepage_settings( array( 'id' => self::$pages['Welcome'] ), array( 'title' => 'News & "tea"' ) );
		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( 'page', get_option( 'show_on_front' ) );
		$this->assertSame( self::$pages['Welcome'], (int) get_option( 'page_on_front' ) );
		$this->assertSame( 'publish', get_post_status( get_option( 'page_for_posts' ) ) );
		$this->assertSame(
			array(
				'homepage'  => array(
					'value' => (string) self::$pages['Welcome'],
					'label' => 'Welcome',
				),
				'posts'     => array(
					'value' => (string) get_option( 'page_for_posts' ),
					'label' => 'News & “tea”',
				),
				'canCreate' => true,
			),
			array_diff_key( wp_admin_app_get_homepage_settings(), array( 'pages' => true ) )
		);
		$this->assertSame( array( 'Blog' ), array_column( wp_admin_app_find_pages( 'blo' ), 'label' ) );

		wp_admin_app_save_homepage_settings( null, null );
		$this->assertSame(
			array(
				'homepage' => 0,
				'posts'    => 0,
			),
			wp_admin_app_get_site_pages()
		);
	}

	/**
	 * @covers ::wp_admin_app_save_homepage_settings
	 */
	public function test_the_settings_refuse_what_does_not_work() {
		$this->set_pages();
		$count = wp_count_posts( 'page' )->publish;
		$page  = array( 'id' => self::$pages['Team'] );

		$this->assertNotEmpty( wp_admin_app_save_homepage_settings( $page, $page )['errors'] );
		$this->assertNotEmpty( wp_admin_app_save_homepage_settings( array( 'title' => 'New' ), array( 'id' => self::factory()->post->create() ) )['errors'] );
		$this->assertNotEmpty( wp_admin_app_save_homepage_settings( array( 'title' => ' ' ), null )['errors'] );
		$this->assertSame( $count, wp_count_posts( 'page' )->publish, 'It creates no page then.' );
		$this->assertSame( self::$pages['Welcome'], (int) get_option( 'page_on_front' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertNotContains( 'homepage-settings', wp_admin_app_get_latest_posts_row()['actions'] );
		wp_admin_app_register_homepage_functions();
		$result = wp_admin_app_call_function( 'homepage/save-settings', array( null, null ) );
		$this->assertWPError( $result );
		$this->assertSame( 'not_allowed', $result->get_error_code() );
		$this->assertSame( self::$pages['Welcome'], (int) get_option( 'page_on_front' ) );
	}

	/**
	 * @covers ::wp_admin_app_remember_site_page
	 * @covers ::wp_admin_app_restore_site_page
	 */
	public function test_a_homepage_that_comes_back_from_the_trash_is_the_homepage_again() {
		add_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10, 3 );
		$this->set_pages();
		$pages = wp_admin_app_get_site_pages();

		foreach ( $pages as $id ) {
			wp_trash_post( $id );
		}
		$this->assertSame( 'posts', get_option( 'show_on_front' ) );
		foreach ( $pages as $id ) {
			wp_untrash_post( $id );
		}
		$this->assertSame( $pages, wp_admin_app_get_site_pages() );
		$this->assertSame( array(), get_post_meta( $pages['homepage'], '_wp_trash_meta_site_page' ) );

		// Someone chose another one in the meantime.
		wp_trash_post( $pages['homepage'] );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', self::$pages['Team'] );
		wp_untrash_post( $pages['homepage'] );
		$this->assertSame( self::$pages['Team'], wp_admin_app_get_site_pages()['homepage'] );
	}
}
