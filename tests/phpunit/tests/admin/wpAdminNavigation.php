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
}
