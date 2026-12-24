<?php

/**
 * Tests the lists of templates in the admin app, and the previews in them.
 *
 * @group admin
 * @group block-templates
 * @requires PHP 8.4
 */
class Tests_Admin_WpAdminAppTemplates extends WP_UnitTestCase {

	private $pagenow;

	public function set_up() {
		parent::set_up();
		$this->pagenow = $GLOBALS['pagenow'];
		switch_theme( 'block-theme' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'dashboard' );
	}

	public function tear_down() {
		unset( $_GET['type'], $_GET['wp-template-preview'], $GLOBALS['wp_admin_app_pages'], $GLOBALS['submenu'] );
		// A request of a test empties it.
		$GLOBALS['pagenow'] = $this->pagenow;
		parent::tear_down();
	}

	private function create( $template, $type = 'wp_template' ) {
		return wp_admin_app_create_template( $type, wp_create_nonce( "admin-app-posts-$type" ), $template );
	}

	private function run_action( $action, $id, $type = 'wp_template', $value = null ) {
		return wp_admin_app_run_template_action( $type, wp_create_nonce( "admin-app-posts-$type" ), $action, array( $id ), $value );
	}

	private function get_item( $id, $type = 'wp_template' ) {
		$_GET['type'] = $type;
		return array_column( wp_admin_app_get_templates_screen()['items'], null, 'id' )[ $id ] ?? null;
	}

	/**
	 * @covers ::wp_admin_app_add_templates_page
	 */
	public function test_a_classic_theme_only_has_what_it_supports() {
		switch_theme( 'default' );
		wp_admin_app_add_templates_page();
		$this->assertArrayNotHasKey( 'templates', wp_get_admin_app_pages() );

		add_theme_support( 'block-template-parts' );
		wp_admin_app_add_templates_page();
		remove_theme_support( 'block-template-parts' );
		$this->assertSame( 'Template Parts', wp_get_admin_app_pages()['templates']['title'] );
		$this->assertSame( 'wp_template_part', wp_admin_app_get_template_type() );
	}

	/**
	 * @covers ::wp_admin_app_get_templates_screen
	 */
	public function test_a_file_of_the_theme_can_not_be_changed_from_the_list() {
		$item = $this->get_item( 'block-theme//index' );

		$this->assertSame( array(), $item['actions'] );
		$this->assertFalse( $item['isCustomized'] );
		$this->assertSame( 'Block Theme', $item['author'] );
	}

	/**
	 * @covers ::wp_admin_app_run_template_action
	 */
	public function test_resets_a_template() {
		wp_admin_app_request_template( 'POST', 'wp_template', 'block-theme//index', array( 'content' => 'Changed' ) );
		$item = $this->get_item( 'block-theme//index' );
		$this->assertTrue( $item['isCustomized'] );
		$this->assertSame( array( 'reset-post' ), $item['actions'] );

		$this->assertSame(
			array(
				'done'   => 1,
				'errors' => array(),
			),
			$this->run_action( 'reset-post', 'block-theme//index' )
		);
		$this->assertSame( 'theme', get_block_template( 'block-theme//index' )->source );
	}

	/**
	 * @covers ::wp_admin_app_create_template
	 * @covers ::wp_admin_app_run_template_action
	 */
	public function test_adds_renames_and_deletes_a_custom_template() {
		$id = $this->create( array( 'title' => 'Größe & Form' ) )['id'];
		$this->assertSame( 'block-theme//grose-form', $id );
		$this->assertSame( 'Größe & Form', $this->get_item( $id )['title'] );
		$this->assertTrue( get_block_template( $id )->is_custom );

		$this->run_action( 'rename-post', $id, 'wp_template', 'Wide' );
		$this->assertSame( 'Wide', $this->get_item( $id )['title'] );

		$this->run_action( 'delete-post', $id );
		$this->assertNull( $this->get_item( $id ) );
	}

	/**
	 * @covers ::wp_admin_app_create_template
	 */
	public function test_copies_a_template_part_under_a_new_name() {
		$original = 'block-theme//small-header';
		$template = array(
			'title' => 'Copy',
			'area'  => 'header',
			'copy'  => $original,
		);
		$this->assertSame( 'Copy', $this->create( $template, 'wp_template_part' )['title'] );
		$copy = $this->create( $template, 'wp_template_part' );

		$this->assertSame( 'Copy 2', $copy['title'] );
		$copy = get_block_template( $copy['id'], 'wp_template_part' );
		$this->assertSame( 'header', $copy->area );
		$this->assertSame( get_block_template( $original, 'wp_template_part' )->content, $copy->content );
	}

	/**
	 * @covers ::wp_admin_app_run_template_action
	 */
	public function test_refuses_what_the_list_does_not_offer() {
		$this->assertSame( 0, $this->run_action( 'delete-post', 'block-theme//index' )['done'] );
	}

	/**
	 * @dataProvider data_functions
	 *
	 * @param callable $run Calls a server function with a nonce.
	 */
	public function test_needs_the_capability_and_the_nonce( $run ) {
		try {
			$run( 'wrong' );
			$this->fail( 'It should check the nonce.' );
		} catch ( RuntimeException $error ) {
			$this->assertStringContainsString( 'out of date', $error->getMessage() );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->expectException( RuntimeException::class );
		$run( wp_create_nonce( 'admin-app-posts-wp_template' ) );
	}

	public function data_functions() {
		return array(
			'create' => array( fn( $nonce ) => wp_admin_app_create_template( 'wp_template', $nonce, array( 'title' => 'New' ) ) ),
			'action' => array( fn( $nonce ) => wp_admin_app_run_template_action( 'wp_template', $nonce, 'reset-post', array( 'block-theme//index' ) ) ),
			'search' => array( fn( $nonce ) => wp_admin_app_search_template_items( $nonce, 'user', 'user', '' ) ),
		);
	}

	/**
	 * @covers ::wp_admin_app_get_template_choices
	 * @covers ::wp_admin_app_search_template_items
	 */
	public function test_offers_what_has_no_template_yet() {
		register_post_type(
			'book',
			array(
				'public'       => true,
				'show_in_rest' => true,
				'has_archive'  => true,
				'label'        => 'Books',
			)
		);
		self::factory()->post->create(
			array(
				'post_type'  => 'book',
				'post_title' => 'Emma',
			)
		);
		$choices = array_column( wp_admin_app_get_template_choices( get_block_templates() ), null, 'slug' );

		$this->assertArrayNotHasKey( 'index', $choices, 'The theme has it.' );
		$this->assertNull( $choices['404']['items'] );
		$this->assertNull( $choices['archive-book']['items'] );
		$this->assertSame( 'book', $choices['single-book']['items']['name'] );

		$nonce = wp_create_nonce( 'admin-app-posts-wp_template' );
		$found = wp_admin_app_search_template_items( $nonce, 'post', 'book', 'emm' );
		$this->assertSame( array( 'Emma' ), wp_list_pluck( $found, 'title' ) );
		$this->assertSame( 'single-book-emma', $found[0]['template']['slug'] );

		$this->create( $found[0]['template'] );
		$this->assertSame( array(), wp_admin_app_search_template_items( $nonce, 'post', 'book', 'emm' ) );
	}

	/**
	 * @dataProvider data_previews
	 * @covers ::_wp_get_block_template_preview_query
	 *
	 * @param string $slug     The slug of the template.
	 * @param string $expected The conditional tag that is true for the preview.
	 */
	public function test_a_preview_has_content_for_its_template( $slug, $expected ) {
		self::factory()->post->create();
		self::factory()->post->create( array( 'post_type' => 'page' ) );
		$template            = new WP_Block_Template();
		$template->slug      = $slug;
		$template->is_custom = false;

		$this->go_to( add_query_arg( _wp_get_block_template_preview_query( $template ), home_url( '/' ) ) );

		$this->assertTrue( $expected() );
	}

	public function data_previews() {
		return array(
			'home'       => array( 'home', 'is_home' ),
			'index'      => array( 'index', 'is_home' ),
			'single'     => array( 'single', 'is_single' ),
			'page'       => array( 'page', 'is_page' ),
			'archive'    => array( 'archive', 'is_archive' ),
			'category'   => array( 'category-uncategorized', 'is_category' ),
			'author'     => array( 'author', 'is_author' ),
			'date'       => array( 'date', 'is_date' ),
			'search'     => array( 'search', 'is_search' ),
			'404'        => array( '404', 'is_404' ),
			'media type' => array( 'single-attachment-none', 'is_home' ),
		);
	}

	/**
	 * @covers ::wp_prepare_block_template_preview
	 */
	public function test_a_preview_needs_the_capability() {
		set_current_screen( 'front' );
		$_GET['wp-template-preview'] = 'block-theme//index';
		$_GET['type']                = 'wp_template';
		wp_set_current_user( 0 );

		$this->expectException( 'WPDieException' );
		wp_prepare_block_template_preview( array() );
	}
}
