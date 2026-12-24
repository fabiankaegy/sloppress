<?php
/**
 * Tests for the navigation of the admin.
 *
 * @package WordPress
 * @group admin
 *
 * @covers ::wp_group_admin_menu
 * @covers ::wp_get_favorite_admin_menu_items
 */
class Tests_Admin_WpAdminNavigation extends WP_UnitTestCase {

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	private function item( $slug, $id = '', $classes = 'menu-top' ) {
		return array( ucfirst( $slug ), 'read', $slug, '', $classes, $id, 'dashicons-admin-generic' );
	}

	private function separator() {
		return array( '', 'read', 'separator' . wp_unique_id(), '', 'wp-menu-separator' );
	}

	/** Returns the slugs of each group. */
	private function group( array $menu ) {
		$groups = array( array() );
		foreach ( wp_group_admin_menu( $menu ) as $item ) {
			if ( 'wp-menu-separator' === $item[4] ) {
				$groups[] = array();
			} else {
				$groups[ count( $groups ) - 1 ][] = $item[2];
			}
		}
		return $groups;
	}

	public function test_groups_keep_every_item_in_its_order() {
		$menu = array(
			2  => $this->item( 'index.php', 'menu-dashboard' ),
			3  => $this->item( 'early', 'toplevel_page_early' ),
			4  => $this->separator(),
			5  => $this->item( 'edit.php', 'menu-posts' ),
			6  => $this->item( 'between', 'toplevel_page_between' ),
			20 => $this->item( 'edit.php?post_type=page', 'menu-pages' ),
			59 => $this->separator(),
			60 => $this->item( 'themes.php', 'menu-appearance' ),
			61 => $this->item( 'late', 'toplevel_page_late' ),
			80 => $this->item( 'options-general.php', 'menu-settings' ),
		);

		$this->assertSame(
			array(
				array( 'index.php' ),
				array( 'edit.php', 'edit.php?post_type=page' ),
				array( 'themes.php', 'options-general.php' ),
				array( 'early', 'between', 'late' ),
			),
			$this->group( $menu )
		);
	}

	public function test_only_public_post_types_are_content() {
		register_post_type( 'nav_book', array( 'public' => true ) );
		register_post_type( 'nav_log', array( 'show_ui' => true ) );

		$this->assertSame(
			array( array( 'edit.php', 'book' ), array( 'log' ) ),
			$this->group(
				array(
					$this->item( 'edit.php', 'menu-posts' ),
					$this->item( 'log', 'menu-posts-nav_log' ),
					$this->item( 'book', 'menu-posts-nav_book' ),
				)
			)
		);
	}

	public function test_a_post_type_stays_in_the_section_of_its_plugin() {
		register_post_type( 'nav_product', array( 'public' => true ) );

		$this->assertSame(
			array( array( 'edit.php' ), array( 'shop', 'products', 'payments' ) ),
			$this->group(
				array(
					$this->item( 'edit.php', 'menu-posts' ),
					$this->separator(),
					$this->item( 'shop', 'toplevel_page_shop' ),
					$this->item( 'products', 'menu-posts-nav_product' ),
					$this->item( 'payments', 'toplevel_page_payments' ),
				)
			)
		);
	}

	public function test_a_plugin_can_change_the_group() {
		add_filter( 'admin_menu_item_group', static fn( $group, $item ) => 'shop' === $item[2] ? 'content' : ( 'log' === $item[2] ? 'unknown' : $group ), 10, 2 );

		$this->assertSame(
			array( array( 'edit.php', 'shop' ), array( 'log' ) ),
			$this->group( array( $this->item( 'log' ), $this->item( 'edit.php', 'menu-posts' ), $this->item( 'shop' ) ) )
		);
	}

	public function test_a_user_with_few_rights_gets_no_empty_groups() {
		$this->assertSame(
			array( array( 'index.php' ), array( 'profile.php' ) ),
			$this->group( array( $this->item( 'index.php', 'menu-dashboard' ), $this->separator(), $this->item( 'profile.php', 'menu-users' ) ) )
		);
	}

	public function test_favorites_are_only_pages_that_the_user_can_open() {
		$menu    = array( $this->item( 'edit.php', 'menu-posts' ), $this->item( 'shop', 'toplevel_page_shop' ) );
		$submenu = array(
			'edit.php' => array(
				array( 'Categories', 'manage_categories', 'edit-tags.php?taxonomy=category' ),
				array( 'Genres', 'manage_categories', 'edit-tags.php?taxonomy=genre&amp;post_type=book' ),
			),
			'shop'     => array( array( 'Secret', 'do_not_allow', 'secret.php' ) ),
		);
		$this->assertSame( array(), wp_get_favorite_admin_menu_items( $menu, $submenu ) );

		update_user_option( get_current_user_id(), 'admin_menu_favorites', array( 'edit-tags.php?taxonomy=genre&post_type=book', 'secret.php', 'gone.php', 'edit-tags.php?taxonomy=category' ) );
		$favorites = wp_get_favorite_admin_menu_items( $menu, $submenu );

		$this->assertSame( array( 'Genres', 'Categories' ), array_column( $favorites, 0 ), 'In the order of the user, without the others.' );
		$this->assertSame( 'edit-tags.php?taxonomy=genre&#038;post_type=book', $favorites[0][2] );
		$this->assertSame( 'dashicons-admin-generic', $favorites[0][6], 'The icon of the section.' );
	}

	public function test_the_address_is_the_one_in_the_menu() {
		add_menu_page( 'Shop', 'Shop', 'read', 'nav-shop', '__return_null' );
		add_submenu_page( 'nav-shop', 'Orders', 'Orders', 'read', 'nav-orders', '__return_null' );
		add_submenu_page( 'options-general.php', 'Extra', 'Extra', 'read', 'nav-extra', '__return_null' );

		$this->assertSame( 'admin.php?page=nav-orders', wp_get_admin_submenu_url( 'nav-orders', 'nav-shop' ) );
		$this->assertSame( 'options-general.php?page=nav-extra', wp_get_admin_submenu_url( 'nav-extra', 'options-general.php' ) );
		$this->assertSame( 'options-writing.php', wp_get_admin_submenu_url( 'options-writing.php', 'options-general.php' ) );
	}

	public function test_the_classic_menu_is_a_choice() {
		$this->assertTrue( wp_has_admin_navigation() );

		update_user_option( get_current_user_id(), 'admin_navigation', 'classic' );
		$this->assertFalse( wp_has_admin_navigation(), 'Of the user.' );

		add_filter( 'admin_navigation', '__return_true' );
		$this->assertTrue( wp_has_admin_navigation(), 'And the site decides.' );
		remove_filter( 'admin_navigation', '__return_true' );

		delete_user_option( get_current_user_id(), 'admin_navigation' );
		add_filter( 'admin_app_screens', '__return_empty_array' );
		$this->assertFalse( wp_has_admin_navigation(), 'Without the app.' );
	}
}
