<?php
/**
 * Tests that every item of a list in the admin app is on one page.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 *
 * @covers ::wp_admin_app_give_lists_a_fixed_order
 */
class Tests_Admin_WpAdminAppListOrder extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-admin-app-screen.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		new WP_Admin_App_Screen( 'users.php' );
	}

	/**
	 * @covers ::wp_admin_app_order_posts
	 *
	 * @dataProvider data_directions
	 *
	 * @param string $order The direction.
	 */
	public function test_files_with_the_same_date_are_on_one_page_each( $order ) {
		$ids = self::factory()->attachment->create_many( 2, array( 'post_date' => '2026-12-24 10:00:00' ) );
		update_user_option( get_current_user_id(), 'upload_per_page', 1 );

		$found = array();
		foreach ( array( 1, 2 ) as $page ) {
			wp_edit_attachments_query(
				array(
					'orderby' => 'date',
					'order'   => $order,
					'paged'   => $page,
				)
			);
			$this->assertCount( 1, $GLOBALS['wp_query']->posts );
			$found[] = $GLOBALS['wp_query']->posts[0]->ID;
		}
		$this->assertSame( 'ASC' === $order ? $ids : array_reverse( $ids ), $found );
		// A database can also return them in this order by chance.
		$posts = $GLOBALS['wpdb']->posts;
		$this->assertStringContainsString( "ORDER BY $posts.post_date $order, $posts.ID $order", $GLOBALS['wp_query']->request );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_directions() {
		return array( array( 'ASC' ), array( 'DESC' ) );
	}

	/**
	 * @covers ::wp_admin_app_order_posts
	 */
	public function test_the_order_of_a_plugin_stays() {
		add_filter(
			'posts_orderby',
			static function () {
				return 'post_parent DESC, menu_order ASC';
			}
		);
		wp_edit_attachments_query( array() );
		$this->assertStringContainsString( "ORDER BY post_parent DESC, menu_order ASC, {$GLOBALS['wpdb']->posts}.ID ASC", $GLOBALS['wp_query']->request );

		$query = new WP_Query( array( 'post_type' => 'post' ) );
		$this->assertStringNotContainsString( '.ID ASC', $query->request, 'It is not the query of the screen.' );
	}

	/**
	 * @covers ::wp_admin_app_add_id_to_order
	 *
	 * @dataProvider data_orders
	 *
	 * @param string $orderby  The order that the user or a plugin has set.
	 * @param string $expected The order of the list.
	 */
	public function test_the_id_comes_after_every_other_order( $orderby, $expected ) {
		$this->assertSame( $expected, wp_admin_app_add_id_to_order( $orderby, 'wp_posts.ID' ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_orders() {
		return array(
			'a column'       => array( 'post_title ASC', 'post_title ASC, wp_posts.ID ASC' ),
			'more columns'   => array( 'price ASC, stock desc', 'price ASC, stock desc, wp_posts.ID DESC' ),
			'no direction'   => array( 'price', 'price, wp_posts.ID ASC' ),
			'the ID already' => array( 'post_title ASC, wp_posts.ID DESC', 'post_title ASC, wp_posts.ID DESC' ),
			'a random order' => array( 'RAND()', 'RAND()' ),
			'none'           => array( '', '' ),
		);
	}

	/**
	 * @covers ::wp_admin_app_order_terms
	 */
	public function test_terms_with_the_same_number_of_posts_are_on_one_page_each() {
		$ids   = self::factory()->tag->create_many( 3 );
		$args  = array(
			'taxonomy'   => 'post_tag',
			'hide_empty' => false,
			'orderby'    => 'count',
			'order'      => 'DESC',
			'number'     => 1,
		);
		$found = array();
		foreach ( array( 0, 1, 2 ) as $offset ) {
			$query   = new WP_Term_Query( $args + array( 'offset' => $offset ) );
			$found[] = $query->terms[0]->term_id;
		}
		$this->assertSame( array_reverse( $ids ), $found );
		$this->assertStringContainsString( 'ORDER BY tt.count DESC, t.term_id DESC', $query->request );
	}

	/**
	 * @covers ::wp_admin_app_order_users
	 */
	public function test_users_with_the_same_name_have_a_fixed_order() {
		$query = new WP_User_Query(
			array(
				'orderby' => 'display_name',
				'number'  => 1,
			)
		);
		$this->assertStringContainsString( "ORDER BY display_name ASC, {$GLOBALS['wpdb']->users}.ID ASC", $query->request );
	}

	/**
	 * @group ms-required
	 *
	 * @covers ::wp_admin_app_order_sites
	 */
	public function test_sites_with_the_same_last_update_have_a_fixed_order() {
		$query = new WP_Site_Query(
			array(
				'orderby' => 'last_updated',
				'order'   => 'DESC',
				'number'  => 1,
			)
		);
		$this->assertStringContainsString( "last_updated DESC, {$GLOBALS['wpdb']->blogs}.blog_id DESC", $query->request );
	}
}
