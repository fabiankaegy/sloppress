<?php
/**
 * Tests for synced patterns that a theme or a plugin ships as a file.
 *
 * @package WordPress
 * @subpackage Blocks
 *
 * @group blocks
 * @group restapi
 */
class Tests_Blocks_SyncedPatterns extends WP_UnitTestCase {
	const HERO  = 'synced-patterns-theme/hero';
	const BADGE = 'synced-patterns-theme/badge';

	private static $editor_id;
	private static $author_id;

	private $theme_directories;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$editor_id = $factory->user->create( array( 'role' => 'editor' ) );
		self::$author_id = $factory->user->create( array( 'role' => 'author' ) );
	}

	public function set_up() {
		parent::set_up();

		$this->theme_directories         = $GLOBALS['wp_theme_directories'];
		$GLOBALS['wp_theme_directories'] = array( WP_CONTENT_DIR . '/themes', DIR_TESTDATA . '/synced-patterns' );
		wp_clean_themes_cache();
		switch_theme( 'synced-patterns-theme' );
		_register_theme_block_patterns();
	}

	public function tear_down() {
		$this->unregister_patterns();
		$GLOBALS['wp_theme_directories'] = $this->theme_directories;
		wp_clean_themes_cache();

		parent::tear_down();
	}

	private function unregister_patterns() {
		foreach ( WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern ) {
			if ( str_starts_with( $pattern['name'], 'synced-patterns-theme/' ) ) {
				unregister_block_pattern( $pattern['name'] );
			}
		}
	}

	private function request( $method, $slug = self::HERO, $params = array() ) {
		$request = new WP_REST_Request( $method, '/wp/v2/blocks/' . $slug );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_do_request( $request );
	}

	private function count_wp_blocks() {
		return count(
			get_posts(
				array(
					'post_type'   => 'wp_block',
					'post_status' => 'any',
					'numberposts' => -1,
				)
			)
		);
	}

	public function test_file_header_registers_a_synced_pattern() {
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( self::HERO );

		$this->assertTrue( $pattern['synced'] );
	}

	public function test_instance_renders_the_file_with_its_overrides() {
		$output = do_blocks( '<!-- wp:block {"ref":"' . self::HERO . '","content":{"Title":{"content":"My title"}}} /-->' );

		$this->assertStringContainsString( 'My title', $output );
		$this->assertStringNotContainsString( 'Default title', $output );
		$this->assertStringContainsString( 'Badge', $output, 'A synced pattern inside another one should render.' );
		$this->assertSame( 0, $this->count_wp_blocks(), 'Using a pattern should not copy it to the database.' );
	}

	public function test_instance_renders_after_the_synced_property_is_removed() {
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( self::BADGE );
		unregister_block_pattern( self::BADGE );
		unset( $pattern['synced'] );
		register_block_pattern( self::BADGE, $pattern );

		$this->assertStringContainsString( 'Badge', do_blocks( '<!-- wp:block {"ref":"' . self::BADGE . '"} /-->' ) );
	}

	public function test_pattern_inside_itself_does_not_recurse() {
		register_block_pattern(
			'synced-patterns-theme/recursive',
			array(
				'title'   => 'Recursive',
				'content' => '<!-- wp:paragraph --><p>Once</p><!-- /wp:paragraph --><!-- wp:pattern {"slug":"synced-patterns-theme/recursive"} /-->',
				'synced'  => true,
			)
		);

		$output = do_blocks( '<!-- wp:block {"ref":"synced-patterns-theme/recursive"} /-->' );

		$this->assertSame( 1, substr_count( $output, 'Once' ) );
	}

	public function test_missing_pattern_is_only_reported_to_people_who_can_edit() {
		$instance = '<!-- wp:block {"ref":"synced-patterns-theme/gone"} /-->';

		wp_set_current_user( 0 );
		$this->assertSame( '', do_blocks( $instance ) );

		wp_set_current_user( self::$editor_id );
		$this->assertStringContainsString( 'synced-patterns-theme/gone', do_blocks( $instance ) );
	}

	public function test_patterns_endpoint_returns_an_instance() {
		wp_set_current_user( self::$editor_id );
		add_filter( 'should_load_remote_block_patterns', '__return_false' );

		$patterns = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/block-patterns/patterns' ) )->get_data();
		$hero     = array_values( wp_list_filter( $patterns, array( 'name' => self::HERO ) ) )[0];

		$this->assertTrue( $hero['synced'] );
		$this->assertSame( '<!-- wp:block {"ref":"' . self::HERO . '"} /-->', $hero['content'] );
		$this->assertContains( 'components', $hero['categories'] );
		$this->assertStringContainsString( 'Default title', $hero['synced_content'] );

		$others = wp_list_filter( $patterns, array( 'synced' => true ), 'NOT' );
		foreach ( $others as $pattern ) {
			$this->assertArrayNotHasKey( 'synced_content', $pattern );
		}
	}

	public function test_pattern_block_resolves_to_an_instance() {
		$blocks = resolve_pattern_blocks( parse_blocks( '<!-- wp:pattern {"slug":"' . self::HERO . '"} /-->' ) );

		$this->assertSame( 'core/block', $blocks[0]['blockName'] );
		$this->assertSame( array( 'ref' => self::HERO ), $blocks[0]['attrs'] );
	}

	public function test_rest_reads_the_file_without_copying_it() {
		wp_set_current_user( self::$editor_id );
		$data = $this->request( 'GET', self::HERO, array( 'context' => 'edit' ) )->get_data();

		$this->assertSame( self::HERO, $data['id'] );
		$this->assertSame( 'Hero', $data['title']['raw'] );
		$this->assertStringContainsString( 'Default title', $data['content']['raw'] );
		$this->assertSame( 'theme', $data['source'] );
		$this->assertTrue( $data['has_theme_file'] );
		$this->assertSame( 0, $this->count_wp_blocks() );
	}

	public function test_rest_saves_changes_and_resets_them() {
		wp_set_current_user( self::$editor_id );
		$content  = '<!-- wp:paragraph --><p>Changed</p><!-- /wp:paragraph -->';
		$instance = '<!-- wp:block {"ref":"' . self::HERO . '"} /-->';

		$response = $this->request( 'PUT', self::HERO, array( 'content' => $content ) );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( self::HERO, $data['id'] );
		$this->assertSame( 'custom', $data['source'] );
		$this->assertStringContainsString( 'Changed', do_blocks( $instance ) );

		$this->request( 'PUT', self::HERO, array( 'content' => $content . $content ) );
		$this->assertSame( 1, $this->count_wp_blocks(), 'Saving again should update the same copy.' );

		$list = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/blocks' ) )->get_data();
		$this->assertCount( 0, $list, 'The registered pattern represents its copy.' );

		$data = $this->request( 'PUT', self::HERO, array( 'source' => 'theme' ) )->get_data();
		$this->assertSame( 'theme', $data['source'] );
		$this->assertStringContainsString( 'Default title', $data['content']['raw'] );
		$this->assertStringContainsString( 'Default title', do_blocks( $instance ) );
		$this->assertSame( 0, $this->count_wp_blocks() );
	}

	public function test_rest_keeps_the_copy_published() {
		wp_set_current_user( self::$editor_id );
		$this->request(
			'PUT',
			self::HERO,
			array(
				'title'  => 'New title',
				'status' => 'draft',
			)
		);

		$this->assertSame( 'New title', wp_get_synced_pattern( self::HERO )->post_title );
	}

	public function test_rest_passes_revisions_of_the_copy_on() {
		wp_set_current_user( self::$editor_id );
		$revisions = self::HERO . '/revisions';

		$this->assertSame( array(), $this->request( 'GET', $revisions )->get_data() );

		$this->request( 'PUT', self::HERO, array( 'content' => 'One' ) );
		$this->request( 'PUT', self::HERO, array( 'content' => 'Two' ) );

		$this->assertGreaterThanOrEqual( 2, count( $this->request( 'GET', $revisions )->get_data() ) );
	}

	public function test_authors_can_use_but_not_edit_a_pattern() {
		wp_set_current_user( self::$author_id );

		$this->assertSame( 200, $this->request( 'GET' )->get_status() );
		$this->assertSame( 403, $this->request( 'GET', self::HERO, array( 'context' => 'edit' ) )->get_status() );
		$this->assertSame( 403, $this->request( 'PUT', self::HERO, array( 'content' => 'Mine' ) )->get_status() );
		$this->assertSame( 403, $this->request( 'GET', self::HERO . '/revisions' )->get_status() );
		$this->assertSame( 0, $this->count_wp_blocks() );
	}

	public function test_editor_preloads_patterns_inside_of_patterns() {
		register_block_pattern(
			'synced-patterns-theme/outer',
			array(
				'title'   => 'Outer',
				'synced'  => true,
				'content' => '<!-- wp:group --><div class="wp-block-group"><!-- wp:block {"ref":"' . self::HERO . '"} /--><!-- wp:block {"ref":"synced-patterns-theme/outer"} /--></div><!-- /wp:group -->',
			)
		);
		$block = self::factory()->post->create( array( 'post_type' => 'wp_block' ) );
		$page  = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$post  = self::factory()->post->create_and_get(
			array( 'post_content' => '<!-- wp:block {"ref":"synced-patterns-theme/outer"} /--><!-- wp:block {"ref":' . $block . '} /--><!-- wp:block {"ref":' . $page . '} /--><!-- wp:block {"ref":"missing/pattern"} /--><!-- wp:block {"ref":["invalid"]} /-->' )
		);

		$paths = apply_filters( 'block_editor_rest_api_preload_paths', array(), new WP_Block_Editor_Context( array( 'post' => $post ) ) );

		$this->assertSameSets(
			array(
				'/wp/v2/blocks/synced-patterns-theme/outer?context=view',
				'/wp/v2/blocks/' . self::HERO . '?context=view',
				'/wp/v2/blocks/synced-patterns-theme/badge?context=view',
				"/wp/v2/blocks/$block?context=view",
			),
			preg_grep( '#^/wp/v2/blocks/#', $paths )
		);
	}

	public function test_visitors_cannot_read_a_pattern() {
		wp_set_current_user( 0 );

		$this->assertSame( 401, $this->request( 'GET' )->get_status() );
	}

	public function test_unknown_pattern_is_not_found() {
		wp_set_current_user( self::$editor_id );

		$this->assertSame( 404, $this->request( 'GET', 'synced-patterns-theme/gone' )->get_status() );
		$this->assertSame( 404, $this->request( 'PUT', 'synced-patterns-theme/gone', array( 'content' => 'x' ) )->get_status() );
	}

	public function test_switching_themes_keeps_the_patterns_in_use() {
		$instance = '<!-- wp:block {"ref":"' . self::HERO . '"} /-->';
		self::factory()->post->create( array( 'post_content' => $instance ) );

		switch_theme( 'default' );
		$this->unregister_patterns();

		$this->assertNotNull( wp_get_synced_pattern_copy( self::HERO ) );
		$this->assertNotNull( wp_get_synced_pattern_copy( self::BADGE ), 'A pattern that a kept pattern uses should be kept.' );
		$this->assertNull( wp_get_synced_pattern_copy( 'synced-patterns-theme/unused' ) );

		$output = do_blocks( $instance );
		$this->assertStringContainsString( 'Default title', $output );
		$this->assertStringContainsString( 'Badge', $output );

		wp_set_current_user( self::$editor_id );
		$list = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/blocks' ) )->get_data();
		$this->assertCount( 2, $list, 'Kept patterns should be listed while their files are gone.' );
	}

	public function test_file_is_the_source_again_after_switching_back() {
		self::factory()->post->create( array( 'post_content' => '<!-- wp:block {"ref":"' . self::HERO . '"} /-->' ) );
		switch_theme( 'default' );

		$this->assertSame( 0, wp_get_synced_pattern( self::HERO )->ID, 'The file should win over a copy that nobody edited.' );

		wp_update_post(
			array(
				'ID'           => wp_get_synced_pattern_copy( self::HERO )->ID,
				'post_content' => 'Edited while the file was gone',
			)
		);
		$this->assertSame( 'Edited while the file was gone', wp_get_synced_pattern( self::HERO )->post_content );
	}

	public function test_new_name_is_kept_after_switching_back() {
		self::factory()->post->create( array( 'post_content' => '<!-- wp:block {"ref":"' . self::HERO . '"} /-->' ) );
		switch_theme( 'default' );

		wp_update_post(
			array(
				'ID'         => wp_get_synced_pattern_copy( self::HERO )->ID,
				'post_title' => 'Renamed while the file was gone',
			)
		);
		$this->assertSame( 'Renamed while the file was gone', wp_get_synced_pattern( self::HERO )->post_title );
	}

	public function test_switching_themes_does_not_touch_changes() {
		wp_set_current_user( self::$editor_id );
		self::factory()->post->create( array( 'post_content' => '<!-- wp:block {"ref":"' . self::HERO . '"} /-->' ) );
		$this->request( 'PUT', self::HERO, array( 'content' => 'Changed' ) );

		switch_theme( 'default' );

		$this->assertSame( 'Changed', wp_get_synced_pattern( self::HERO )->post_content );
	}

	private function change_file( $content ) {
		$pattern            = WP_Block_Patterns_Registry::get_instance()->get_registered( self::HERO );
		$pattern['content'] = $content;
		unset( $pattern['filePath'] );
		unregister_block_pattern( self::HERO );
		register_block_pattern( self::HERO, $pattern );
	}

	private function get_update() {
		return $this->request( 'GET', self::HERO, array( 'context' => 'edit' ) )->get_data()['update'];
	}

	public function test_change_of_the_file_is_an_update_of_the_copy() {
		wp_set_current_user( self::$editor_id );

		$this->change_file( 'Version one' );
		$this->assertNull( $this->get_update(), 'Without changes on the site, the file is the source.' );

		$this->request( 'PUT', self::HERO, array( 'content' => 'Changed here' ) );
		$this->assertNull( $this->get_update(), 'The file is the same as before.' );

		$this->change_file( 'Version two' );
		$update = $this->get_update();
		$this->assertSame( 'Version one', $update['previous'] );
		$this->assertSame( 'Version two', $update['content'] );
		$this->assertSame( 'Changed here', wp_get_synced_pattern( self::HERO )->post_content, 'An update should not change anything on its own.' );
		$this->assertArrayNotHasKey( 'update', $this->request( 'GET' )->get_data() );

		add_filter( 'should_load_remote_block_patterns', '__return_false' );
		$patterns = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/block-patterns/patterns' ) )->get_data();
		$this->assertSame( array( self::HERO ), array_values( wp_list_pluck( wp_list_filter( $patterns, array( 'has_update' => true ) ), 'name' ) ) );

		// Other changes do not decide about the update.
		$this->request( 'PUT', self::HERO, array( 'title' => 'New title' ) );
		$this->assertSame( $update, $this->get_update() );

		$response = $this->request( 'PUT', self::HERO, array( 'update_version' => $update['version'] ) );
		$this->assertNull( $response->get_data()['update'] );
		$this->assertNull( $this->get_update() );
		$this->assertSame( 'Changed here', wp_get_synced_pattern( self::HERO )->post_content );
	}

	public function test_update_that_changed_again_is_not_taken() {
		wp_set_current_user( self::$editor_id );
		$this->request( 'PUT', self::HERO, array( 'content' => 'Changed here' ) );
		$this->change_file( 'Version two' );
		$version = $this->get_update()['version'];
		$this->change_file( 'Version three' );

		$response = $this->request(
			'PUT',
			self::HERO,
			array(
				'content'        => 'With version two',
				'update_version' => $version,
			)
		);

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'Changed here', wp_get_synced_pattern( self::HERO )->post_content );
		$this->assertNotNull( $this->get_update() );
	}

	public function test_file_in_another_language_is_not_an_update() {
		wp_set_current_user( self::$editor_id );
		$this->change_file( 'Hello' );
		$this->request( 'PUT', self::HERO, array( 'content' => 'Changed here' ) );

		$get_german = static function () {
			return 'de_DE';
		};
		add_filter( 'determine_locale', $get_german );
		$this->change_file( 'Hallo' );
		$this->assertNull( $this->get_update() );
	}

	public function test_restoring_a_revision_offers_the_update_again() {
		wp_set_current_user( self::$editor_id );
		$this->change_file( 'Version one' );
		$this->request( 'PUT', self::HERO, array( 'content' => 'Changed here' ) );
		$this->change_file( 'Version two' );
		$this->request(
			'PUT',
			self::HERO,
			array(
				'content'        => 'Changed here with version two',
				'update_version' => $this->get_update()['version'],
			)
		);
		$this->assertNull( $this->get_update() );

		$copy      = wp_get_synced_pattern_copy( self::HERO );
		$revisions = wp_get_post_revisions( $copy->ID, array( 'order' => 'ASC' ) );
		$before    = array_values( wp_list_filter( $revisions, array( 'post_content' => 'Changed here' ) ) )[0];
		wp_restore_post_revision( $before );

		$this->assertSame( 'Version one', $this->get_update()['previous'] );
	}

	public function test_reset_can_be_undone() {
		wp_set_current_user( self::$editor_id );
		$this->change_file( 'Version one' );
		$this->request( 'PUT', self::HERO, array( 'content' => 'Changed here' ) );
		$copy_id = wp_get_synced_pattern_copy( self::HERO )->ID;
		$this->request( 'PUT', self::HERO, array( 'source' => 'theme' ) );
		$this->assertSame( 0, wp_get_synced_pattern( self::HERO )->ID );

		$data = $this->request( 'PUT', self::HERO, array( 'source' => 'custom' ) )->get_data();
		$this->assertSame( 'custom', $data['source'] );
		$this->assertSame( $copy_id, $data['wp_id'] );
		$this->assertSame( 'Changed here', wp_get_synced_pattern( self::HERO )->post_content );

		$this->change_file( 'Version two' );
		$this->assertNotNull( $this->get_update(), 'The copy should still know what its changes are based on.' );
	}

	public function test_reset_without_a_trash_cannot_be_undone() {
		wp_set_current_user( self::$editor_id );

		$this->assertSame( 404, $this->request( 'PUT', self::HERO, array( 'source' => 'custom' ) )->get_status() );
		$this->assertSame( 0, $this->count_wp_blocks() );
	}

	public function test_restoring_old_changes_keeps_the_new_ones() {
		wp_set_current_user( self::$editor_id );
		$this->request( 'PUT', self::HERO, array( 'content' => 'Old changes' ) );
		$old_id = wp_get_synced_pattern_copy( self::HERO )->ID;
		$this->request( 'PUT', self::HERO, array( 'source' => 'theme' ) );
		$this->request( 'PUT', self::HERO, array( 'content' => 'New changes' ) );

		wp_untrash_post( $old_id );

		$this->assertSame( 'New changes', wp_get_synced_pattern( self::HERO )->post_content );
		$list = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/blocks' ) )->get_data();
		$this->assertSame( array( $old_id ), wp_list_pluck( $list, 'id' ), 'The old changes should be listed as a pattern.' );
	}

	public function test_editing_a_file_does_not_talk_about_the_privacy_policy() {
		require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		grant_super_admin( get_current_user_id() );
		set_current_screen( 'post' );
		$get_notice = static function ( $id ) {
			unset( $GLOBALS['wp_scripts'] );
			$GLOBALS['post'] = new WP_Post(
				(object) array(
					'ID'        => $id,
					'post_type' => 'wp_block',
				)
			);
			WP_Privacy_Policy_Content::notice();
			unset( $GLOBALS['post'] );
			return implode( '', array_filter( (array) wp_scripts()->get_data( 'wp-notices', 'after' ) ) );
		};

		// The site has no page for it, and the pattern no copy, so both IDs are 0.
		update_option( 'wp_page_for_privacy_policy', 0 );
		$this->assertSame( '', $get_notice( 0 ) );

		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'wp_page_for_privacy_policy', $page_id );
		$this->assertStringContainsString( 'Privacy Policy', $get_notice( $page_id ) );
	}
}
