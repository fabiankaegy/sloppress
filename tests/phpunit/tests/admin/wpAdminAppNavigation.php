<?php

/**
 * Tests the screen for navigation menus in the admin app.
 *
 * @group admin
 * @group navigation
 */
class Tests_Admin_WpAdminAppNavigation extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		switch_theme( 'block-theme' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'dashboard' );
	}

	public function tear_down() {
		unset( $_GET['menu'], $_GET['from'], $GLOBALS['wp_admin_app_pages'], $GLOBALS['submenu'] );
		parent::tear_down();
	}

	private function create_menu( $content = '', $title = 'Main' ) {
		return (string) self::factory()->post->create(
			array(
				'post_type'    => 'wp_navigation',
				'post_title'   => $title,
				'post_content' => wp_slash( $content ),
			)
		);
	}

	private function create_page( $title, $data = array() ) {
		return self::factory()->post->create(
			$data + array(
				'post_type'  => 'page',
				'post_title' => $title,
			)
		);
	}

	private function get_screen( $menu = '', $from = '' ) {
		$_GET['menu'] = $menu;
		$_GET['from'] = $from;
		return wp_admin_app_get_navigation_screen();
	}

	private function save( $screen, $changes = array() ) {
		return wp_admin_app_save_menu(
			$screen['key'],
			$screen['version'],
			$changes + array(
				'name'        => $screen['title'],
				'items'       => $screen['menu'],
				'hasNewPages' => $screen['hasNewPages'],
				'locations'   => $screen['locations'],
			)
		);
	}

	private function find( $search, $source = '', $in_menu = array(), $has_blocks = true, $page = 1 ) {
		return wp_admin_app_find_menu_items( $search, $source, $page, $in_menu, $has_blocks );
	}

	private static function get_labels( $items ) {
		return array_map( static fn( $item ) => $item['info']['label'], $items );
	}

	/**
	 * @covers ::wp_admin_app_get_navigation_screen
	 */
	public function test_the_preview_opens_the_homepage_of_a_site_in_a_folder() {
		update_option( 'home', 'https://example.org/workshop' );
		$this->assertSame( 'https://example.org/workshop/', $this->get_screen()['homeUrl'] );
	}

	/**
	 * @covers ::wp_admin_app_add_navigation_page
	 */
	public function test_one_entry_in_the_menu_for_all_themes() {
		foreach ( array( 'block-theme', 'default' ) as $theme ) {
			switch_theme( $theme );
			$GLOBALS['submenu'] = array( 'themes.php' => array( 10 => array( 'Menus', 'edit_theme_options', 'nav-menus.php' ) ) );
			wp_admin_app_add_navigation_page();
			$this->assertSame( array( 'navigation' ), array_values( array_column( $GLOBALS['submenu']['themes.php'], 2 ) ) );
		}
	}

	/**
	 * @covers ::wp_admin_app_has_menu_boxes
	 */
	public function test_the_classic_screen_is_only_offered_for_boxes_of_plugins() {
		switch_theme( 'default' );
		add_theme_support( 'menus' );
		$menu = wp_create_nav_menu( 'Main' );
		$this->assertNull( $this->get_screen( "classic-$menu" )['classicUrl'] );

		add_action( 'admin_head-nav-menus.php', '__return_null' );
		$this->assertSame( "nav-menus.php?action=edit&menu=$menu&admin_screen=classic", $this->get_screen( "classic-$menu" )['classicUrl'] );
	}

	public function test_the_screen_is_for_people_who_can_edit_the_theme() {
		wp_admin_app_add_navigation_page();
		$this->assertSame( 'edit_theme_options', wp_get_admin_app_pages()['navigation']['capability'] );
	}

	/**
	 * @dataProvider data_functions
	 */
	public function test_functions_check_the_user( $name, ...$args ) {
		wp_admin_app_register_navigation_functions();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 'not_allowed', wp_admin_app_call_function( $name, $args )->get_error_code() );
	}

	public function data_functions() {
		return array(
			array( 'navigation/save', 'new', '', array() ),
			array( 'navigation/create', array() ),
			array( 'navigation/delete', '1' ),
			array( 'navigation/find-items', '', '', 1, array(), false ),
			array( 'navigation/get-page-items', 0 ),
			array( 'navigation/create-page', 'Page' ),
			array( 'navigation/get-item-fields', 1 ),
		);
	}

	/**
	 * @covers ::wp_admin_app_get_navigation_screen
	 */
	public function test_opening_the_screen_creates_nothing() {
		$get_count = static fn() => (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->posts}" );
		$count     = $get_count();

		$screen = $this->get_screen();
		$this->get_screen( 'new' );

		$this->assertSame( '', $screen['key'] );
		$this->assertSame( $count, $get_count() );
	}

	/**
	 * @covers ::wp_admin_app_save_menu
	 */
	public function test_a_new_menu_has_a_key_after_saving() {
		$this->create_menu();
		$screen = $this->get_screen( 'new' );
		$this->assertTrue( $screen['isNew'] );
		$this->assertSame( array(), $screen['shownIn'] );

		$key = $this->save( $screen, array( 'name' => 'Tom & "Jerry"' ) );

		$this->assertSame( 'Tom & "Jerry"', $this->get_screen( $key )['title'] );
		$this->assertContains( 'Tom & "Jerry"', array_column( $this->get_screen()['menus'], 'name' ) );
	}

	/**
	 * @covers ::wp_admin_app_save_menu
	 */
	public function test_nobody_overwrites_a_newer_menu() {
		$key    = $this->create_menu( '<!-- wp:navigation-link {"label":"One","url":"/one"} /-->' );
		$first  = $this->get_screen( $key );
		$second = $this->get_screen( $key );

		$this->assertSame( $key, $this->save( $first, array( 'items' => array() ) ) );
		$this->assertWPError( $this->save( $second ) );
		$this->assertSame( array(), $this->get_screen( $key )['menu'] );
	}

	/**
	 * @covers ::wp_admin_app_save_menu
	 * @dataProvider data_themes
	 *
	 * @param string $theme The theme.
	 * @param string $hook  A hook that runs while the menu is saved.
	 */
	public function test_a_new_menu_is_created_once_when_a_hook_fails( $theme, $hook ) {
		switch_theme( $theme );
		$throw = static fn() => throw new Error( 'Broken.' );
		$log   = ini_set( 'error_log', '/dev/null' );
		$count = count( WP_Editable_Menu::get_all() );
		$save  = static function ( $name ) {
			remove_all_actions( 'shutdown' );
			$result = wp_admin_app_save_menu(
				'new',
				'',
				array(
					'name'      => $name,
					'items'     => array(),
					'locations' => array(),
				),
				'draft'
			);
			do_action( 'shutdown' );
			return $result;
		};

		add_action( $hook, $throw );
		$this->assertWPError( $save( 'First try' ) );
		remove_action( $hook, $throw );
		$key = $save( 'Second try' );
		ini_set( 'error_log', $log );

		$this->assertCount( $count + 1, WP_Editable_Menu::get_all() );
		$this->assertSame( 'Second try', WP_Editable_Menu::find( $key )->get_name() );

		WP_Editable_Menu::find( $key )->delete();
		$this->assertNotSame( $key, $save( 'After someone deleted it' ) );
	}

	public function data_themes() {
		return array(
			'blocks'  => array( 'block-theme', 'save_post_wp_navigation' ),
			'classic' => array( 'default', 'wp_create_nav_menu' ),
		);
	}

	/**
	 * @covers ::wp_admin_app_save_menu
	 */
	public function test_an_error_in_a_hook_says_whether_the_menu_is_saved() {
		$key   = $this->create_menu( '<!-- wp:navigation-link {"label":"One","url":"/one"} /-->' );
		$throw = static fn() => throw new Error( 'Broken.' );
		$log   = ini_set( 'error_log', '/dev/null' );

		add_filter( 'wp_insert_post_data', $throw );
		$before = $this->save( $this->get_screen( $key ), array( 'items' => array() ) );
		remove_filter( 'wp_insert_post_data', $throw );
		$this->assertCount( 1, $this->get_screen( $key )['menu'] );

		add_action( 'save_post', $throw );
		$after = $this->save( $this->get_screen( $key ), array( 'items' => array() ) );
		remove_action( 'save_post', $throw );
		$this->assertSame( array(), $this->get_screen( $key )['menu'] );

		ini_set( 'error_log', $log );
		$this->assertStringContainsString( 'could not be saved', $before->get_error_message() );
		$this->assertStringContainsString( 'may be missing', $after->get_error_message() );
	}

	/**
	 * @covers ::wp_admin_app_delete_menu
	 */
	public function test_deletes_only_menus() {
		$page = $this->create_page( 'Page' );
		$menu = $this->create_menu();

		$this->assertWPError( wp_admin_app_delete_menu( (string) $page ) );
		$this->assertNull( wp_admin_app_delete_menu( $menu ) );
		$this->assertNotNull( get_post( $page ) );
		$this->assertWPError( wp_admin_app_save_menu( $menu, '', array() ) );
	}

	/**
	 * @covers ::wp_admin_app_copy_menu_items
	 */
	public function test_a_classic_menu_becomes_a_menu_of_blocks() {
		$classic = wp_create_nav_menu( 'Old menu' );
		$parent  = wp_update_nav_menu_item(
			$classic,
			0,
			array(
				'menu-item-type'      => 'post_type',
				'menu-item-object'    => 'page',
				'menu-item-object-id' => $this->create_page( 'R&D' ),
				'menu-item-status'    => 'publish',
			)
		);
		wp_update_nav_menu_item(
			$classic,
			0,
			array(
				'menu-item-title'     => 'Below',
				'menu-item-url'       => 'https://example.org/below',
				'menu-item-parent-id' => $parent,
				'menu-item-status'    => 'publish',
			)
		);
		$screen = $this->get_screen( "classic-$classic" );
		$this->assertTrue( $screen['isClassic'] );
		$this->assertSame( "themes.php?page=navigation&menu=new&from=classic-$classic", $screen['convertUrl'] );

		$copy = $this->get_screen( 'new', "classic-$classic" );
		$this->assertSame( 'Old menu', $copy['title'] );
		$this->assertFalse( $copy['isClassic'] );
		$key = $this->save( $copy );

		$items = $this->get_screen( $key )['menu'];
		$this->assertSame( array( 'R&D' ), self::get_labels( $items ) );
		$this->assertSame( 'R&amp;D', $items[0]['attrs']['label'] );
		$this->assertArrayNotHasKey( 'itemId', $items[0]['attrs'] );
		$this->assertSame( array( 'Below' ), self::get_labels( $items[0]['children'] ) );
		$this->assertTrue( is_nav_menu( $classic ), 'The classic menu stays.' );
	}

	/**
	 * @covers ::wp_admin_app_describe_menu_item
	 */
	public function test_items_say_what_visitors_can_not_see() {
		$draft   = $this->create_page( 'Draft', array( 'post_status' => 'draft' ) );
		$trashed = $this->create_page( 'Trashed' );
		$deleted = $this->create_page( 'Deleted' );
		$link    = static fn( $id ) => sprintf( '<!-- wp:navigation-link {"label":"Label","type":"page","id":%d,"url":"/a","kind":"post-type"} /-->', $id );
		$key     = $this->create_menu( $link( $draft ) . $link( $trashed ) . $link( $deleted ) . $link( $this->create_page( 'Public' ) ) );
		wp_trash_post( $trashed );
		wp_delete_post( $deleted, true );

		$infos = array_column( $this->get_screen( $key )['menu'], 'info' );

		$this->assertSame( array( 'Draft', 'Trash', 'Deleted', null ), array_column( $infos, 'status' ) );
		$this->assertSame( array( false, true, true, false ), array_column( $infos, 'isGone' ) );
	}

	/**
	 * @covers ::wp_admin_app_describe_menu_item
	 */
	public function test_an_item_without_an_address_is_a_folder() {
		$key = $this->create_menu( '<!-- wp:navigation-submenu {"label":"More"} --><!-- wp:navigation-link {"label":"Home","url":"' . home_url( '/' ) . '"} /--><!-- /wp:navigation-submenu --><!-- wp:navigation-link {"label":"Old","url":"#"} /-->' );

		$items = $this->get_screen( $key )['menu'];

		$this->assertSame( array( 'folder', 'folder' ), array_column( array_column( $items, 'info' ), 'kind' ) );
		$this->assertSame( 'homepage', $items[0]['children'][0]['info']['kind'] );
	}

	/**
	 * @covers ::wp_admin_app_find_menu_items
	 */
	public function test_finds_pages_terms_archives_and_blocks() {
		register_post_type(
			'book',
			array(
				'public'      => true,
				'has_archive' => true,
				'labels'      => array( 'name' => 'Search books' ),
			)
		);
		$this->create_page( 'How we search' );
		$this->create_page( 'Search' );
		self::factory()->category->create( array( 'name' => 'Search engines' ) );

		$labels = self::get_labels( $this->find( 'search' )['items'] );

		// The page and the block have the same name.
		$this->assertSame( array( 'Search', 'Search' ), array_slice( $labels, 0, 2 ) );
		$this->assertEqualSets( array( 'Search', 'Search', 'Search books', 'Search engines', 'How we search' ), $labels );
		$this->assertNotContains( 'core/search', array_column( $this->find( 'search', '', array(), false )['items'], 'name' ), 'Classic menus have no blocks.' );
		$this->assertSame( array( 'Search engines' ), self::get_labels( $this->find( 'search', 'term:category' )['items'] ) );
	}

	/**
	 * @covers ::wp_admin_app_find_menu_items
	 */
	public function test_an_address_finds_its_page() {
		$page = $this->create_page( 'Contact' );

		$found = $this->find( get_permalink( $page ) )['items'];

		$this->assertSame( array( 'Contact' ), self::get_labels( $found ) );
		$this->assertSame( $page, $found[0]['attrs']['id'] );
	}

	/**
	 * @covers ::wp_admin_app_get_post_menu_items
	 */
	public function test_drafts_of_others_do_not_show() {
		get_role( 'author' )->add_cap( 'edit_theme_options' );
		$this->create_page( 'Secret plan', array( 'post_status' => 'draft' ) );
		$this->create_page( 'Public plan' );
		$this->assertCount( 2, $this->find( 'plan' )['items'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$labels = self::get_labels( $this->find( 'plan' )['items'] );
		get_role( 'author' )->remove_cap( 'edit_theme_options' );

		$this->assertSame( array( 'Public plan' ), $labels );
	}

	/**
	 * @covers ::wp_admin_app_get_menu_item_suggestions
	 */
	public function test_suggests_what_is_not_in_the_menu() {
		$page = $this->create_page( 'In the menu' );
		$this->create_page( 'New page' );

		$labels = self::get_labels( $this->find( '', '', array( "post:$page", 'front' ) )['items'] );

		$this->assertContains( 'New page', $labels );
		$this->assertNotContains( 'In the menu', $labels );
		$this->assertNotContains( 'Home', $labels );
	}

	/**
	 * @covers ::wp_admin_app_get_plugin_menu_items
	 */
	public function test_plugins_add_items_as_in_the_customizer() {
		add_filter(
			'customize_nav_menu_available_item_types',
			static fn( $types ) => array_merge(
				$types,
				array(
					array(
						'title'  => 'Account pages',
						'type'   => 'my_plugin',
						'object' => 'account',
					),
				)
			)
		);
		add_filter(
			'customize_nav_menu_available_items',
			static fn( $items, $type ) => 'my_plugin' === $type ? array(
				array(
					'title' => 'Orders & <b>more</b>',
					'url'   => 'https://example.org/orders',
				),
				array( 'title' => 'Without an address' ),
			) : $items,
			10,
			2
		);
		$sources = array_column( $this->get_screen()['sources'], 'id', 'label' );

		$items = $this->find( '', $sources['Account pages'] )['items'];

		$this->assertCount( 1, $items );
		$this->assertSame( 'Orders &amp; &lt;b&gt;more&lt;/b&gt;', $items[0]['attrs']['label'] );
		$this->assertCount( 1, $this->find( 'orders' )['items'] );
	}

	/**
	 * @covers ::wp_admin_app_create_menu_page
	 */
	public function test_a_page_for_the_menu_is_a_draft() {
		$item = wp_admin_app_create_menu_page( 'It\'s "new" \\ here' );

		$this->assertSame( 'draft', get_post_status( $item['attrs']['id'] ) );
		$this->assertSame( 'It\'s "new" \\ here', get_post( $item['attrs']['id'] )->post_title );
		$this->assertSame( 'Draft', $item['info']['status'] );
	}

	/**
	 * @covers ::wp_admin_app_get_menu_item_fields
	 */
	public function test_the_fields_of_plugins_are_only_for_items_of_menus() {
		add_action( 'wp_nav_menu_item_custom_fields', static fn( $id ) => printf( '<input name="badge[%d]">', (int) $id ) );
		$item = wp_update_nav_menu_item(
			wp_create_nav_menu( 'Menu' ),
			0,
			array(
				'menu-item-title'  => 'Item',
				'menu-item-status' => 'publish',
			)
		);

		$this->assertSame( "<input name=\"badge[$item]\">", wp_admin_app_get_menu_item_fields( $item ) );
		$this->assertSame( '', wp_admin_app_get_menu_item_fields( $this->create_page( 'Page' ) ) );
	}

	public function test_a_menu_opens_in_the_editor_of_posts() {
		$menu = $this->create_menu();

		$this->assertTrue( use_block_editor_for_post( (int) $menu ) );
		$this->assertSame( admin_url( "post.php?post=$menu&action=edit" ), get_edit_post_link( (int) $menu, 'raw' ) );
		$this->assertSame( 'themes.php', apply_filters( 'parent_file', 'edit.php?post_type=wp_navigation' ) );
		$this->assertSame( 'edit.php?post_type=page', apply_filters( 'parent_file', 'edit.php?post_type=page' ) );
	}
}
