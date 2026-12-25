<?php

/**
 * Tests the screen for patterns in the admin app.
 *
 * @group admin
 * @group patterns
 */
class Tests_Admin_WpAdminAppPatterns extends WP_UnitTestCase {

	private $pagenow;

	public function set_up() {
		parent::set_up();
		$this->pagenow = $GLOBALS['pagenow'] ?? null;
		add_filter( 'should_load_remote_block_patterns', '__return_false' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		foreach ( WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern ) {
			$this->registered[] = $pattern;
			unregister_block_pattern( $pattern['name'] );
		}
		register_block_pattern_category( 'acme-stories', array( 'label' => 'Stories' ) );
		register_block_pattern(
			'acme/hero',
			array(
				'title'   => 'Hero',
				'synced'  => true,
				'content' => '<!-- wp:group {"metadata":{"name":"Cards","options":{"color":{"label":"Background","choices":[{"value":"plain","label":"Plain","attributes":{"style":{"color":{"background":"#ffffff"}}}},{"value":"dark","label":"Dark","attributes":{"style":{"color":{"background":"#101010"}}}}]}},"slot":{"type":"free","allowedBlocks":["core/image"]}}} --><div class="wp-block-group"><!-- wp:paragraph --><p>Harbour lights</p><!-- /wp:paragraph --></div><!-- /wp:group -->',
			)
		);
		register_block_pattern(
			'acme/about',
			array(
				'title'      => 'About us',
				'categories' => array( 'acme-stories' ),
				'content'    => '<!-- wp:heading --><h2 class="wp-block-heading">Who we are</h2><!-- /wp:heading -->',
			)
		);
		register_block_pattern(
			'acme/page',
			array(
				'title'      => 'Whole page',
				'blockTypes' => array( 'core/post-content' ),
				'content'    => '<!-- wp:paragraph --><p>Everything</p><!-- /wp:paragraph -->',
			)
		);
		register_block_pattern(
			'acme/hidden',
			array(
				'title'    => 'Hidden',
				'inserter' => false,
				'content'  => '',
			)
		);
	}

	/**
	 * The patterns that were there before.
	 *
	 * @var array[]
	 */
	private $registered = array();

	public function tear_down() {
		foreach ( array( 'hero', 'about', 'page', 'hidden' ) as $name ) {
			unregister_block_pattern( "acme/$name" );
		}
		unregister_block_pattern_category( 'acme-stories' );
		foreach ( $this->registered as $pattern ) {
			register_block_pattern( $pattern['name'], $pattern );
		}
		unset( $_GET['group'], $_GET['source'], $GLOBALS['wp_admin_app_pages'] );
		// A request of a test empties it.
		$GLOBALS['pagenow'] = $this->pagenow;
		parent::tear_down();
	}

	private function create_pattern( $args = array() ) {
		$id = self::factory()->post->create(
			$args + array(
				'post_type'    => 'wp_block',
				'post_title'   => 'Mine',
				'post_content' => '<!-- wp:paragraph --><p>My words</p><!-- /wp:paragraph -->',
			)
		);
		return "core/block/$id";
	}

	private function get_items() {
		return array_column( wp_admin_app_get_patterns_screen()['items'], null, 'id' );
	}

	private function run_action( $action, $id, $value = null ) {
		return wp_admin_app_run_pattern_action( $action, array( $id ), $value );
	}

	/**
	 * @covers ::wp_admin_app_get_pattern_items
	 */
	public function test_lists_the_patterns_of_users_and_of_code_like_the_inserter() {
		$mine = $this->create_pattern();
		$this->assertSame( array( $mine, 'acme/hero', 'acme/about', 'acme/page' ), array_keys( $this->get_items() ) );
	}

	/**
	 * @covers ::wp_admin_app_describe_pattern
	 * @covers ::wp_admin_app_get_pattern_options
	 * @covers ::wp_admin_app_describe_pattern_slot
	 */
	public function test_says_what_can_change_in_a_synced_pattern() {
		$hero = $this->get_items()['acme/hero'];
		$this->assertSame( array( 'Group', 'Paragraph' ), $hero['blocks'] );
		$this->assertSame( 'Harbour lights', $hero['text'] );
		$this->assertSame(
			array(
				array(
					'name'    => 'color',
					'label'   => 'Background',
					'default' => 'plain',
					'choices' => array(
						array(
							'value' => 'plain',
							'label' => 'Plain',
							'color' => '#ffffff',
						),
						array(
							'value' => 'dark',
							'label' => 'Dark',
							'color' => '#101010',
						),
					),
				),
			),
			$hero['options']
		);
		$this->assertSame(
			array(
				array(
					'name'    => 'Cards',
					'accepts' => array( 'Image' ),
				),
			),
			$hero['slots']
		);
	}

	/**
	 * @covers ::wp_admin_app_get_pattern_outline
	 */
	public function test_the_height_does_not_count_images_without_a_file() {
		$id = $this->create_pattern( array( 'post_content' => '<!-- wp:image --><figure class="wp-block-image"><img alt=""/></figure><!-- /wp:image --><!-- wp:paragraph --><p>One <em>line</em></p><!-- /wp:paragraph -->' ) );
		$this->assertSame(
			array(
				array(
					'name'        => 'core/paragraph',
					'attributes'  => array( 'content' => 'One line' ),
					'innerBlocks' => array(),
				),
			),
			$this->get_items()[ $id ]['outline']
		);
	}

	/**
	 * @covers ::wp_admin_app_get_pattern_width
	 */
	public function test_knows_which_patterns_are_as_wide_as_the_page() {
		add_filter(
			'wp_theme_json_data_theme',
			static fn( $data ) => $data->update_with(
				array(
					'version'  => WP_Theme_JSON::LATEST_SCHEMA,
					'settings' => array( 'layout' => array( 'contentSize' => '40rem' ) ),
				)
			)
		);
		switch_theme( 'block-theme' );
		wp_clean_theme_json_cache();
		$small = $this->create_pattern();
		$large = $this->create_pattern( array( 'post_content' => '<!-- wp:group {"align":"full"} --><div class="wp-block-group alignfull"></div><!-- /wp:group -->' ) );
		$items = $this->get_items();
		$this->assertSame( 640, $items[ $small ]['contentWidth'] );
		$this->assertNull( $items[ $large ]['contentWidth'] );
		$this->assertNull( $items['acme/page']['contentWidth'], 'It is a page.' );
	}

	/**
	 * @covers ::wp_admin_app_get_registered_pattern_item
	 */
	public function test_only_synced_patterns_from_code_open_in_the_editor() {
		$items = $this->get_items();
		$this->assertSame( 'post.php?post_type=wp_block&template=acme%2Fhero&action=edit', $items['acme/hero']['editUrl'] );
		$this->assertNull( $items['acme/about']['editUrl'] );
		$this->assertSame( array( 'duplicate-pattern' ), $items['acme/about']['actions'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertNull( $this->get_items()['acme/hero']['editUrl'], 'It would change the posts of others.' );
	}

	/**
	 * @covers ::wp_admin_app_run_pattern_action
	 */
	public function test_a_reset_can_be_taken_back() {
		wp_save_synced_pattern_copy( 'acme/hero' );
		$items = $this->get_items();
		$this->assertCount( 3, $items, 'The copy is not a pattern of its own.' );
		$this->assertTrue( $items['acme/hero']['isCustomized'] );

		$this->assertSame( 1, $this->run_action( 'reset-post', 'acme/hero' )['done'] );
		$this->assertFalse( $this->get_items()['acme/hero']['isCustomized'] );
		$this->assertSame( 1, $this->run_action( 'restore-changes', 'acme/hero' )['done'] );
		$this->assertTrue( $this->get_items()['acme/hero']['isCustomized'] );
	}

	/**
	 * @covers ::wp_admin_app_run_pattern_action
	 */
	public function test_an_author_can_only_change_their_own_patterns() {
		$theirs = $this->create_pattern();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$own = $this->create_pattern();

		$this->assertNotEmpty( $this->run_action( 'rename-post', $theirs, 'New' )['errors'] );
		$this->assertNotEmpty( $this->run_action( 'delete-post', $theirs )['errors'] );
		$this->assertNotEmpty( $this->run_action( 'reset-post', 'acme/hero' )['errors'] );
		$this->assertSame( 1, $this->run_action( 'rename-post', $own, 'New' )['done'] );
		$this->assertSame( 'New', $this->get_items()[ $own ]['title'] );
		$this->assertSame( 1, $this->run_action( 'delete-post', $own )['done'] );
		$this->assertArrayNotHasKey( $own, $this->get_items() );
	}

	/**
	 * @dataProvider data_functions
	 */
	public function test_functions_check_the_user( $name, ...$args ) {
		wp_admin_app_register_pattern_functions();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 'not_allowed', wp_admin_app_call_function( $name, $args )->get_error_code() );
	}

	public function data_functions() {
		return array(
			array( 'patterns/run-action', 'delete-post', array( 'acme/hero' ) ),
			array( 'patterns/create', array( 'title' => 'New' ) ),
			array( 'patterns/export', array( 'acme/hero' ) ),
			array( 'patterns/change-category', 1, null ),
			array( 'patterns/set-favorite', 'acme/hero', true ),
			array( 'patterns/get-all' ),
		);
	}

	/**
	 * @covers ::wp_admin_app_create_pattern
	 * @covers ::wp_admin_app_get_pattern_category_ids
	 */
	public function test_a_copy_can_be_in_categories_of_code_and_in_new_ones() {
		$result = wp_admin_app_create_pattern(
			array(
				'title'      => 'Copy',
				'copy'       => 'acme/about',
				'categories' => array( 'Stories', 'Brand new' ),
				'isSynced'   => false,
			)
		);
		$this->assertSame( 'Copy', $result['title'] );

		$copy = current( $this->get_items() );
		$copy = array_values( array_filter( $this->get_items(), static fn( $item ) => 'Copy' === $item['title'] ) )[0];
		$this->assertFalse( $copy['isSynced'] );
		$this->assertSameSets( array( 'acme-stories', 'brand-new' ), $copy['categories'] );
		$this->assertSame( array( 'Heading' ), $copy['blocks'] );

		$categories = array_column( wp_admin_app_get_pattern_categories(), null, 'name' );
		$this->assertNull( $categories['acme-stories']['id'], 'Only the code can change its category.' );
		$this->assertIsInt( $categories['brand-new']['id'] );
	}

	/**
	 * @covers ::wp_admin_app_export_patterns
	 */
	public function test_exports_one_pattern_as_json_and_several_as_zip() {
		$first = $this->create_pattern( array( 'post_title' => 'Früh am Hafen' ) );
		$files = wp_admin_app_export_patterns( array( $first, 'acme/hero' ) );
		$this->assertCount( 1, $files );
		$this->assertSame( 'fruh-am-hafen.json', $files[0]['name'] );
		$this->assertSame( 'Früh am Hafen', json_decode( base64_decode( $files[0]['data'] ), true )['title'] );

		$second = $this->create_pattern( array( 'post_title' => 'Früh am Hafen' ) );
		$files  = wp_admin_app_export_patterns( array( $first, $second ) );
		$this->assertSame( class_exists( 'ZipArchive' ) ? array( 'patterns-export.zip' ) : array( 'fruh-am-hafen.json', 'fruh-am-hafen-1.json' ), array_column( $files, 'name' ) );
	}

	/**
	 * @covers ::wp_admin_app_set_favorite_pattern
	 */
	public function test_favorites_are_those_of_the_inserter() {
		wp_admin_app_set_favorite_pattern( 'acme/hero', true );
		wp_admin_app_set_favorite_pattern( 'acme/gone', true );
		wp_admin_app_set_favorite_pattern( 'acme/hero', true );
		$this->assertSame( array( 'acme/gone', 'acme/hero' ), wp_admin_app_get_patterns_screen()['favorites'] );
		wp_admin_app_set_favorite_pattern( 'acme/gone', false );
		$this->assertSame( array( 'acme/hero' ), wp_admin_app_get_patterns_screen()['favorites'] );
	}

	/**
	 * @covers ::wp_prepare_pattern_preview
	 */
	public function test_a_preview_has_the_chosen_options() {
		$_GET['wp-pattern-preview'] = 'acme/hero';
		$_GET['options']            = array( 'color' => 'dark' );
		$this->go_to( home_url( '/' ) );
		$_GET['wp-pattern-preview'] = 'acme/hero';
		$_GET['options']            = array( 'color' => 'dark' );
		wp_prepare_pattern_preview( array() );
		apply_filters( 'template_include', '' );
		ob_end_clean();
		$content = do_blocks( $GLOBALS['_wp_current_template_content'] );
		unset( $_GET['wp-pattern-preview'], $_GET['options'], $GLOBALS['_wp_current_template_content'], $GLOBALS['_wp_current_template_id'] );
		$this->assertStringContainsString( 'background-color:#101010', $content );
		$this->assertStringContainsString( 'Harbour lights', $content );
	}

	/**
	 * Only the classic list can import a pattern then.
	 *
	 * @covers ::wp_admin_app_supports_post_type
	 */
	public function test_a_site_without_the_screens_has_the_classic_list() {
		$this->assertTrue( wp_admin_app_supports_post_type( 'wp_block' ) );
		add_filter( 'admin_app_screens', '__return_empty_array' );
		$this->assertFalse( wp_admin_app_supports_post_type( 'wp_block' ) );
		$this->assertTrue( wp_admin_app_supports_post_type( 'post' ) );
	}
}
