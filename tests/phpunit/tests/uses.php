<?php
/**
 * Tests for wp_get_uses(), and for the index behind it.
 *
 * @package WordPress
 *
 * @covers ::wp_get_uses
 * @covers WP_Uses_Index
 * @covers WP_Uses_Finder
 *
 * @group uses
 */
class Tests_Uses extends WP_UnitTestCase {

	private static $image;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$image = $factory->attachment->create_object( '2025/01/harbour.jpg', 0, array( 'post_mime_type' => 'image/jpeg' ) );
	}

	public function set_up() {
		parent::set_up();
		switch_theme( 'twentytwentyfive' );
		$this->count_all();
		wp_set_current_user( 1 );
	}

	private function count_all() {
		while ( ! WP_Uses_Index::count_next() ) {
			continue;
		}
	}

	private function create( $content, $args = array() ) {
		return self::factory()->post->create( $args + array( 'post_content' => $content ) );
	}

	private function get_rows( $post_id ) {
		$keys = array_filter( array_keys( get_post_meta( $post_id ) ), static fn( $key ) => str_starts_with( $key, '_uses:' ) );
		sort( $keys );
		return $keys;
	}

	private function create_template( $type, $slug, $content, $theme = 'twentytwentyfive' ) {
		$id = $this->create(
			$content,
			array(
				'post_type'  => $type,
				'post_name'  => $slug,
				'post_title' => ucfirst( $slug ),
			)
		);
		wp_set_object_terms( $id, $theme, 'wp_theme' );
		return $id;
	}

	/**
	 * @dataProvider data_content
	 */
	public function test_finds_what_content_uses( $content, $expected ) {
		$file = WP_Uses_Finder::get_file_key( '2025/01/a.jpg' );
		$this->assertSame( str_replace( 'file:a', $file, $expected ), WP_Uses_Finder::in_post( 'post', $content ) );
	}

	public static function data_content() {
		$url = wp_get_upload_dir()['baseurl'] . '/2025/01/';
		$cdn = 'https://cdn.example.net' . wp_parse_url( $url, PHP_URL_PATH );
		return array(
			'nothing'                           => array( '<!-- wp:paragraph --><p>[1] 12</p><!-- /wp:paragraph -->', array() ),
			'an image with its address'         => array( '<!-- wp:image {"id":12} --><figure><img src="' . $url . 'a.jpg" class="wp-image-12"/></figure><!-- /wp:image -->', array( 'file:12' ) ),
			'an image twice'                    => array( str_repeat( '<!-- wp:image {"id":12} --><figure></figure><!-- /wp:image -->', 2 ), array( 'file:12' ) ),
			'an image without an ID'            => array( '<!-- wp:image --><figure><img src="' . $url . 'a-300x200.jpg"/></figure><!-- /wp:image -->', array( 'file:a' ) ),
			'an image from a CDN'               => array( '<img src="' . $cdn . 'a-scaled.jpg?w=100">', array( 'file:a' ) ),
			'an edited image in another format' => array( '<img src="' . $url . 'a-e1735689600123-300x200.webp">', array( 'file:a' ) ),
			'images in a gallery'               => array( '<!-- wp:gallery --><figure><!-- wp:image {"id":1} --><img/><!-- /wp:image --><!-- wp:image {"id":2} --><img/><!-- /wp:image --></figure><!-- /wp:gallery -->', array( 'file:1', 'file:2' ) ),
			'classic HTML'                      => array( '<p><img class="alignleft wp-image-12" src="https://example.net/a.jpg"></p>', array( 'file:12' ) ),
			'media and text'                    => array( '<!-- wp:media-text {"mediaId":12} --><div></div><!-- /wp:media-text -->', array( 'file:12' ) ),
			'a background'                      => array( '<!-- wp:group {"style":{"background":{"backgroundImage":{"id":12,"url":"x"}}}} --><div></div><!-- /wp:group -->', array( 'file:12' ) ),
			'a pattern, with an image instead'  => array( '<!-- wp:block {"ref":7,"content":{"Photo":{"id":12,"url":"x"},"Text":{"content":"9"}}} /-->', array( 'pattern:7', 'file:12' ) ),
			'a pattern from a file'             => array( '<!-- wp:block {"ref":"shop/hero"} /--><!-- wp:pattern {"slug":"shop/card"} /-->', array( 'pattern:shop/hero', 'pattern:shop/card' ) ),
			'something in a slot of a pattern'  => array( '<!-- wp:block {"ref":7} --><!-- wp:block {"ref":8} /--><!-- /wp:block -->', array( 'pattern:7', 'pattern:8' ) ),
			'template parts'                    => array( '<!-- wp:template-part {"slug":"header","theme":"shop"} /--><!-- wp:template-part {"slug":"footer"} /-->', array( 'part:shop//header', 'part:footer' ) ),
			'menus'                             => array( '<!-- wp:navigation {"ref":5} /--><!-- wp:navigation /-->', array( 'menu:5', 'menu:fallback' ) ),
			'a navigation with its own links'   => array( '<!-- wp:navigation --><!-- wp:navigation-link {"id":3,"url":"/"} /--><!-- /wp:navigation -->', array() ),
			'shortcodes for files'              => array( '[gallery ids="1,2"]', array( 'file:1', 'file:2' ) ),
			'galleries of all files of a post'  => array( '[gallery][playlist type="video"][gallery columns="2" id="9"][gallery-slider]', array( 'attached:self', 'attached:9' ) ),
			'another shortcode'                 => array( '[slider id="12" columns="3"] [form 4]', array( 'maybe:12', 'maybe:4' ) ),
			'a block of a plugin'               => array( '<!-- wp:shop/hero {"imageId":12,"columns":3,"imageWidth":600,"items":[{"photo":{"id":13}}]} /-->', array( 'maybe:12', 'maybe:13' ) ),
			'a block with custom fields'        => array( '<!-- wp:acf/hero {"name":"acf/hero","data":{"hero":12,"_hero":"field_1"}} /-->', array( 'maybe:12' ) ),
			'broken markup'                     => array( '<!-- /wp:image --><!-- wp:image {"id":"x"} --><!-- wp:block {"ref":[1]} /-->', array() ),
		);
	}

	/**
	 * When this fails, a core block has a new attribute with an ID. If it is the one of a file, a pattern, or a menu,
	 * WP_Uses_Finder has to read it. Then add it here.
	 */
	public function test_every_attribute_with_an_id_is_known() {
		$known = array(
			'core/audio'              => 'id',
			'core/avatar'             => 'userId',
			'core/block'              => 'ref',
			'core/cover'              => 'id',
			'core/file'               => 'id, fileId',
			'core/gallery'            => 'ids',
			'core/image'              => 'id',
			'core/legacy-widget'      => 'id',
			'core/media-text'         => 'mediaId',
			'core/navigation'         => 'ref',
			'core/navigation-link'    => 'id',
			'core/navigation-submenu' => 'id',
			'core/page-list'          => 'parentPageID',
			'core/page-list-item'     => 'id',
			'core/playlist-track'     => 'id',
			'core/query'              => 'queryId',
			'core/video'              => 'id',
		);

		$found = array();
		foreach ( glob( ABSPATH . WPINC . '/blocks/*/block.json' ) as $file ) {
			$block = wp_json_file_decode( $file, array( 'associative' => true ) );
			$names = preg_grep( '~^(?:id|ids|ref)$|[a-z](?:Id|ID)s?$~', array_keys( $block['attributes'] ?? array() ) );
			if ( $names ) {
				$found[ $block['name'] ] = implode( ', ', $names );
			}
		}
		$this->assertEqualSetsWithIndex( $known, $found );
	}

	public function test_global_styles() {
		$styles = wp_json_encode( array( 'styles' => array( 'background' => array( 'backgroundImage' => array( 'id' => 12 ) ) ) ) );
		$this->assertSame( array( 'file:12' ), WP_Uses_Finder::in_post( 'wp_global_styles', $styles ) );
	}

	public function test_a_save_updates_the_uses() {
		$id = $this->create( '<!-- wp:block {"ref":7} /--><!-- wp:block {"ref":8} /-->' );
		$this->assertSame( array( '_uses:pattern:7', '_uses:pattern:8' ), $this->get_rows( $id ) );

		wp_update_post(
			array(
				'ID'           => $id,
				'post_content' => '<!-- wp:block {"ref":8} /-->',
			)
		);
		$this->assertSame( array( '_uses:pattern:8' ), $this->get_rows( $id ) );
	}

	public function test_a_save_without_a_change_writes_nothing() {
		$id = $this->create( '<!-- wp:block {"ref":7} /-->' );

		$queries = array();
		$log     = static function ( $query ) use ( &$queries ) {
			$queries[] = $query;
			return $query;
		};
		add_filter( 'query', $log );
		WP_Uses_Index::update_post( $id );
		$this->assertCount( 1, $queries );
	}

	/**
	 * The database compares these names as if they were the same.
	 *
	 * @dataProvider data_names_that_look_the_same
	 */
	public function test_things_with_similar_names_are_not_mixed_up( $first, $second ) {
		$block = '<!-- wp:block {"ref":"%s"} /-->';
		$both  = $this->create( sprintf( $block, $first ) . sprintf( $block, $second ) );
		$this->assertCount( 2, $this->get_rows( $both ) );

		wp_update_post(
			array(
				'ID'           => $both,
				'post_content' => sprintf( $block, $second ),
			)
		);
		$this->assertSame( array( WP_Uses_Index::get_meta_key( "pattern:$second" ) ), $this->get_rows( $both ) );
		$this->assertSame( array(), WP_Uses_Index::find( array( "pattern:$first" ), array( 'post' ), false, 10 ) );
		$this->assertSame( array( $both ), WP_Uses_Index::find( array( "pattern:$second" ), array( 'post' ), false, 10 ) );
	}

	public static function data_names_that_look_the_same() {
		return array(
			'voiced sound mark' => array( 'theme/はは', 'theme/ばば' ),
			'accent'            => array( 'theme/cafe', 'theme/café' ),
			'case'              => array( 'theme/hero', 'theme/Hero' ),
			'space at the end'  => array( 'theme/hero', 'theme/hero ' ),
		);
	}

	public function test_featured_image_and_template() {
		$id = $this->create( '', array( 'post_type' => 'page' ) );
		set_post_thumbnail( $id, self::$image );
		update_post_meta( $id, '_wp_page_template', 'page-no-title' );
		$this->assertSame( array( '_uses:file:' . self::$image, '_uses:template:page-no-title' ), $this->get_rows( $id ) );

		$uses = wp_get_uses( 'wp_template', 'twentytwentyfive//page-no-title' );
		$this->assertSame( array( 'page' => 1 ), $uses['counts'] );
		$this->assertNull( $uses['rule'] );

		delete_post_thumbnail( $id );
		update_post_meta( $id, '_wp_page_template', 'default' );
		$this->assertSame( array(), $this->get_rows( $id ) );
	}

	public function test_deleting_a_post_leaves_nothing() {
		global $wpdb;

		$id = $this->create( '<!-- wp:block {"ref":7} /-->' );
		set_post_thumbnail( $id, self::$image );
		wp_delete_post( $id, true );
		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->postmeta WHERE post_id = %d", $id ) ) );
	}

	public function test_rows_from_elsewhere_are_refused() {
		$id = $this->create( '' );
		$this->assertFalse( add_post_meta( $id, '_uses:pattern:7', '' ) );
		$this->assertFalse( update_post_meta( $id, '_uses:pattern:7', '1' ) );
		$this->assertSame( array(), $this->get_rows( $id ) );
	}

	public function test_rows_do_not_travel() {
		$id = $this->create( '<!-- wp:block {"ref":7} /-->' );
		$this->assertTrue( is_protected_meta( '_uses:pattern:7', 'post' ) );
		$this->assertTrue( apply_filters( 'wxr_export_skip_postmeta', false, '_uses:pattern:7', null ) );
		$this->assertSame( array(), $this->get_rows( wp_save_post_revision( $id ) ) );
		$this->assertStringNotContainsString( '_uses:', wp_json_encode( rest_do_request( "/wp/v2/posts/$id" )->get_data() ) );
	}

	public function test_counts_content_in_steps() {
		global $wpdb;

		$id = $this->create( '<!-- wp:block {"ref":7} /-->' );
		$wpdb->query( "DELETE FROM $wpdb->postmeta WHERE meta_key LIKE '\\_uses:%'" );
		wp_cache_flush();
		WP_Uses_Index::start_again();
		$this->assertFalse( WP_Uses_Index::is_complete() );

		$pattern = $this->create( '', array( 'post_type' => 'wp_block' ) );
		$uses    = wp_get_uses( 'wp_block', $pattern );
		$this->assertSame( 'counting', $uses['state'] );

		WP_Uses_Index::schedule();
		$this->assertNotFalse( wp_next_scheduled( 'wp_count_uses' ) );
		wp_clear_scheduled_hook( 'wp_count_uses' );
		do_action( 'wp_count_uses' );
		$this->assertTrue( WP_Uses_Index::is_complete() );
		$this->assertFalse( wp_next_scheduled( 'wp_count_uses' ) );
		$this->assertSame( array( '_uses:pattern:7' ), $this->get_rows( $id ) );
	}

	public function test_stops_counting_when_the_database_has_an_error() {
		global $wpdb;

		WP_Uses_Index::start_again();
		$count = 0;
		add_filter(
			'query',
			static function ( $query ) use ( &$count, $wpdb ) {
				if ( str_contains( $query, 'IF( post_type =' ) ) {
					++$count;
					return str_replace( $wpdb->posts, 'missing_table', $query );
				}
				return $query;
			}
		);
		$suppress = $wpdb->suppress_errors();
		do_action( 'wp_count_uses' );
		$wpdb->suppress_errors( $suppress );

		$this->assertSame( 1, $count );
		$this->assertFalse( WP_Uses_Index::is_complete() );
		$this->assertFalse( wp_next_scheduled( 'wp_count_uses' ) );
	}

	public function test_pattern() {
		$pattern = $this->create( '', array( 'post_type' => 'wp_block' ) );
		$content = "<!-- wp:block {\"ref\":$pattern} /-->";
		$pages   = array( $this->create( $content, array( 'post_type' => 'page' ) ), $this->create( $content, array( 'post_type' => 'page' ) ) );
		$post    = $this->create( $content, array( 'post_title' => 'Tom & Ann' ) );

		$uses = wp_get_uses( 'wp_block', $pattern );
		$this->assertSame( 'used', $uses['state'] );
		$this->assertSame( 3, $uses['total'] );
		$this->assertEqualSetsWithIndex(
			array(
				'page' => 2,
				'post' => 1,
			),
			$uses['counts']
		);
		$this->assertSame( array( $post, $pages[1], $pages[0] ), wp_list_pluck( $uses['items'], 'id' ) );
		$this->assertSame( 'Tom & Ann', $uses['items'][0]['title'] );

		$second_page = wp_get_uses(
			'wp_block',
			$pattern,
			array(
				'page'     => 2,
				'per_page' => 2,
			)
		);
		$this->assertSame( array( $pages[0] ), wp_list_pluck( $second_page['items'], 'id' ) );

		$list = get_posts(
			array(
				'post_type' => 'page',
				'meta_key'  => WP_Uses_Index::get_meta_key( "pattern:$pattern" ),
				'fields'    => 'ids',
			)
		);
		$this->assertEqualSets( $pages, $list );
	}

	public function test_pattern_from_a_file_and_its_copy_are_the_same() {
		register_block_pattern(
			'shop/hero',
			array(
				'title'   => 'Hero',
				'content' => '<!-- wp:image {"id":' . self::$image . '} --><figure></figure><!-- /wp:image -->',
				'synced'  => true,
			)
		);
		$this->create( '<!-- wp:block {"ref":"shop/hero"} /-->' );
		$this->assertSame( 1, wp_get_uses( 'wp_block', 'shop/hero' )['total'] );
		$this->assertSame( array( 'wp_block' => 1 ), wp_get_uses( 'attachment', self::$image )['counts'] );

		$copy = wp_save_synced_pattern_copy( 'shop/hero' );
		$copy = $copy instanceof WP_Post ? $copy->ID : $copy;
		$this->assertSame( 1, wp_get_uses( 'wp_block', $copy )['total'] );
		$this->assertSame( array( 'wp_block' => 1 ), wp_get_uses( 'attachment', self::$image )['counts'], 'The file and its copy should not both count.' );
		unregister_block_pattern( 'shop/hero' );
	}

	public function test_template_part_in_files_and_edited_templates() {
		$uses = wp_get_uses( 'wp_template_part', 'twentytwentyfive//header' );
		$this->assertSame( 'used', $uses['state'] );
		$this->assertSame( array( 'wp_template' ), array_keys( $uses['counts'] ) );
		$before = $uses['total'];

		// Replaces the file, and does not have the header.
		$this->create_template( 'wp_template', 'page', '' );
		$this->assertSame( $before - 1, wp_get_uses( 'wp_template_part', 'twentytwentyfive//header' )['total'] );

		// The same theme with and without its name.
		$this->create_template( 'wp_template', 'extra', '<!-- wp:template-part {"slug":"header"} /-->' );
		$this->create_template( 'wp_template', 'other', '<!-- wp:template-part {"slug":"header","theme":"twentytwentyfive"} /-->' );
		$uses = wp_get_uses( 'wp_template_part', 'twentytwentyfive//header', array( 'per_page' => 100 ) );
		$this->assertSame( $before + 1, $uses['total'] );
		$this->assertContains( 'twentytwentyfive//extra', wp_list_pluck( $uses['items'], 'id' ) );
	}

	public function test_templates_of_other_themes_are_signs() {
		$this->create_template( 'wp_template', 'extra', '<!-- wp:image {"id":' . self::$image . '} --><figure></figure><!-- /wp:image -->', 'other-theme' );
		$uses = wp_get_uses( 'attachment', self::$image );
		$this->assertSame( 'maybe', $uses['state'] );
		$this->assertSame( 0, $uses['total'] );
		$this->assertSame( 'other-theme//extra', $uses['maybe'][0]['id'] );
	}

	public function test_menu_that_shows_without_being_chosen() {
		$old = $this->create(
			'',
			array(
				'post_type' => 'wp_navigation',
				'post_date' => '2020-01-01 00:00:00',
			)
		);
		$new = $this->create( '', array( 'post_type' => 'wp_navigation' ) );

		// The header of the theme is a pattern, and its navigation has no menu.
		$before = array_column( WP_Block_Patterns_Registry::get_instance()->get_all_registered(), 'name' );
		_register_theme_block_patterns();
		$uses = wp_get_uses( 'wp_navigation', $new, array( 'per_page' => 100 ) );
		foreach ( array_diff( array_column( WP_Block_Patterns_Registry::get_instance()->get_all_registered(), 'name' ), $before ) as $name ) {
			unregister_block_pattern( $name );
		}
		$this->assertContains( 'twentytwentyfive//header', wp_list_pluck( $uses['items'], 'id' ) );
		$this->assertSame( 'none', wp_get_uses( 'wp_navigation', $old )['state'] );
	}

	public function test_classic_menu() {
		$menu = wp_create_nav_menu( 'Main' );
		$this->assertSame( 'none', wp_get_uses( 'nav_menu', $menu )['state'] );

		register_nav_menu( 'primary', 'Primary menu' );
		set_theme_mod( 'nav_menu_locations', array( 'primary' => $menu ) );
		$uses = wp_get_uses( 'nav_menu', $menu );
		$this->assertSame( array( 'menu_location' => 1 ), $uses['counts'] );
		$this->assertSame( 'Primary menu', $uses['items'][0]['title'] );
	}

	public function test_settings_and_widgets() {
		update_option( 'site_icon', self::$image );
		set_theme_mod( 'custom_logo', self::$image );
		register_sidebar( array( 'id' => 'side' ) );
		update_option( 'widget_block', array( 2 => array( 'content' => '<!-- wp:image {"id":' . self::$image . '} --><figure></figure><!-- /wp:image -->' ) ) );
		update_option( 'sidebars_widgets', array( 'side' => array( 'block-2' ) ) );
		$GLOBALS['_wp_sidebars_widgets'] = array();

		$counts = wp_get_uses( 'attachment', self::$image )['counts'];
		unregister_sidebar( 'side' );
		$this->assertEqualSetsWithIndex(
			array(
				'setting' => 2,
				'widget'  => 1,
			),
			$counts
		);
	}

	/**
	 * @dataProvider data_inactive_sidebars
	 */
	public function test_inactive_widgets_are_signs( $sidebar ) {
		update_option( 'widget_block', array( 2 => array( 'content' => '<!-- wp:image {"id":' . self::$image . '} --><figure></figure><!-- /wp:image -->' ) ) );
		update_option( 'sidebars_widgets', array( $sidebar => array( 'block-2' ) ) );
		$GLOBALS['_wp_sidebars_widgets'] = array();

		$uses = wp_get_uses( 'attachment', self::$image );
		$this->assertSame( 'maybe', $uses['state'] );
		$this->assertSame( array( 'block-2' ), wp_list_pluck( $uses['maybe'], 'id' ) );
		$this->assertSame( 'It is in a widget that is not active.', $uses['maybe'][0]['reason'] );
	}

	public static function data_inactive_sidebars() {
		return array(
			'inactive widgets'      => array( 'wp_inactive_widgets' ),
			'area of another theme' => array( 'sidebar-of-another-theme' ),
		);
	}

	/**
	 * A language pack has words such as "and", also when it does not have the sentence.
	 *
	 * @covers ::_wp_fill_sentence
	 */
	public function test_a_sentence_is_in_one_language() {
		$this->create_template( 'wp_template', 'single', '' );
		$pattern = $this->create( '', array( 'post_type' => 'wp_block' ) );
		$block   = "<!-- wp:block {\"ref\":$pattern} /-->";
		$this->create( $block );
		$this->create( $block, array( 'post_type' => 'wp_navigation' ) );
		$pack      = array(
			'%1$s and %2$s'   => '%1$s und %2$s',
			'Navigation Menu' => 'Navigationsmenü',
			'All posts'       => 'Alle Beiträge',
		);
		$translate = static function ( $translation, $text ) use ( &$pack ) {
			return $pack[ $text ] ?? $translation;
		};
		add_filter( 'determine_locale', static fn() => 'de_DE' );
		add_filter( 'gettext', $translate, 10, 2 );
		add_filter( 'gettext_with_context', $translate, 10, 2 );

		$uses = wp_get_uses( 'wp_block', $pattern );
		// The database decides on the order.
		$this->assertContains( $uses['where'], array( '1 post and 1 Navigation Menu', '1 Navigation Menu and 1 post' ) );
		$this->assertStringContainsString( '1 Navigation Menu', $uses['message'] );
		$uses = wp_get_uses( 'wp_template', 'twentytwentyfive//single' );
		$this->assertSame( 'Used by: All posts.', $uses['message'] );
		$this->assertSame( 'Alle Beiträge', $uses['rule'], 'It is also shown without a sentence.' );

		$pack += array(
			'It disappears from %s.' => 'Es verschwindet aus %s.',
			'Used by: %s.'           => 'Verwendet von: %s.',
		);
		$this->assertContains( wp_get_uses( 'wp_block', $pattern )['where'], array( '1 post und 1 Navigationsmenü', '1 Navigationsmenü und 1 post' ) );
		$this->assertSame( 'Verwendet von: Alle Beiträge.', wp_get_uses( 'wp_template', 'twentytwentyfive//single' )['message'] );
	}

	/**
	 * @dataProvider data_rules
	 */
	public function test_templates_that_nobody_has_to_choose( $slug, $rule ) {
		$this->create_template( 'wp_template', $slug, '' );
		$uses = wp_get_uses( 'wp_template', "twentytwentyfive//$slug" );
		$this->assertSame( $rule, $uses['rule'] );
		$this->assertSame( $rule ? 'used' : 'none', $uses['state'] );
	}

	public static function data_rules() {
		return array(
			array( 'single', 'All posts' ),
			array( 'single-page', 'All of these: Pages' ),
			array( 'page-about', 'What has "about" in its address' ),
			array( 'search', 'Search Results' ),
			array( 'page-no-title', null ),
			array( 'wide', null ),
		);
	}

	public function test_signs() {
		$uses = wp_get_uses( 'attachment', self::$image );
		$this->assertSame( 'none', $uses['state'] );
		$this->assertSame( 'No uses found. The code and the options of plugins were not checked.', $uses['message'] );

		$plugin_block = $this->create( '<!-- wp:shop/hero {"imageId":' . self::$image . '} /-->' );
		$trash        = $this->create( '<!-- wp:image {"id":' . self::$image . '} --><figure></figure><!-- /wp:image -->' );
		wp_trash_post( $trash );
		$with_field = $this->create( '' );
		add_post_meta( $with_field, 'hero', self::$image );
		add_post_meta( $with_field, '_hero', 'field_123' );
		$with_list = $this->create( '' );
		add_post_meta( $with_list, 'gallery', array( '1', (string) self::$image ) );
		$neither = $this->create( '' );
		add_post_meta( $neither, 'price', self::$image );
		$term = self::factory()->category->create();
		add_term_meta( $term, 'thumbnail_id', self::$image );
		$with_banner = $this->create( '' );
		add_post_meta( $with_banner, 'shop_banner', self::$image );
		$user = self::factory()->user->create( array( 'display_name' => 'Ana' ) );
		update_user_meta( $user, 'profile_photo', self::$image );

		$uses = wp_get_uses( 'attachment', self::$image );
		$this->assertSame( 'maybe', $uses['state'] );
		$this->assertSame( 0, $uses['total'] );
		$this->assertSame( array( $trash, $plugin_block, $with_banner, $with_list, $with_field, $term, $user ), wp_list_pluck( $uses['maybe'], 'id' ) );
		$this->assertSame( 'Ana', end( $uses['maybe'] )['title'] );
	}

	/**
	 * Old posts have a gallery of everything that was uploaded to them.
	 */
	public function test_a_gallery_without_a_list_uses_the_files_of_its_post() {
		$post  = $this->create( 'Before [gallery columns="2"]' );
		$other = $this->create( 'Without a gallery' );
		$file  = self::factory()->attachment->create_object( '2025/01/in-gallery.jpg', $post );
		$this->assertSame( array( $post ), wp_list_pluck( wp_get_uses( 'attachment', $file )['items'], 'id' ) );

		wp_update_post(
			array(
				'ID'          => $file,
				'post_parent' => $other,
			)
		);
		$this->assertSame( 'none', wp_get_uses( 'attachment', $file )['state'] );
	}

	/**
	 * A list only has the numbers, but it must not call something unused that has signs of uses.
	 */
	public function test_a_list_has_the_same_states() {
		$text    = '<!-- wp:block {"ref":%d} /-->';
		$create  = fn() => $this->create( '', array( 'post_type' => 'wp_block' ) );
		$used    = $create();
		$block   = $create();
		$trashed = $create();
		$meta    = $create();
		$field   = $create();
		$list    = $create();
		$term    = $create();
		$price   = $create();
		$none    = $create();
		$this->create( sprintf( $text, $used ) );
		$this->create( '<!-- wp:shop/hero {"patternId":' . $block . '} /-->' );
		wp_trash_post( $this->create( sprintf( $text, $trashed ) ) );
		$post = $this->create( '' );
		add_post_meta( $post, 'pattern', $meta );
		add_post_meta( $post, 'hero', $field );
		add_post_meta( $post, '_hero', 'field_123' );
		add_post_meta( $post, 'pattern_list', array( '1', (string) $list ) );
		add_post_meta( $post, 'price', $price );
		add_term_meta( self::factory()->category->create(), 'pattern', $term );

		$request = new WP_REST_Request( 'GET', '/wp/v2/blocks' );
		$request->set_param( 'context', 'edit' );
		$request->set_param( 'per_page', 100 );
		$request->set_param( '_fields', 'id,used_by' );
		$states = array_map( static fn( $used_by ) => $used_by['state'], array_column( rest_do_request( $request )->get_data(), 'used_by', 'id' ) );
		foreach ( $states as $id => $state ) {
			$this->assertSame( wp_get_uses( 'wp_block', $id )['state'], $state );
		}

		$expected = array_fill_keys( array( $block, $trashed, $meta, $field, $list, $term ), 'maybe' ) + array(
			$used  => 'used',
			$price => 'none',
			$none  => 'none',
		);
		ksort( $states );
		ksort( $expected );
		$this->assertSame( $expected, array_intersect_key( $states, $expected ) );
	}

	public function test_a_list_has_links_to_what_uses_something() {
		$pattern = $this->create( '', array( 'post_type' => 'wp_block' ) );
		$content = "<!-- wp:block {\"ref\":$pattern} /-->";
		$this->create( $content );
		$this->create( $content );
		$this->create( $content, array( 'post_type' => 'page' ) );
		$this->create_template( 'wp_template', 'landing', $content );

		$this->assertEqualSets(
			array(
				array(
					'type'  => 'post',
					'label' => '2 posts',
					'url'   => admin_url( "edit.php?uses=wp_block%3A$pattern" ),
				),
				array(
					'type'  => 'page',
					'label' => '1 page',
					'url'   => admin_url( "edit.php?post_type=page&uses=wp_block%3A$pattern" ),
				),
				array(
					'type'  => 'wp_template',
					'label' => '1 template',
					'url'   => null,
				),
			),
			_wp_get_uses_summary( 'wp_block', $pattern )['places']
		);
	}

	public function test_a_list_has_patterns_from_files() {
		add_filter( 'should_load_remote_block_patterns', '__return_false' );
		register_block_pattern(
			'uses/hero',
			array(
				'title'   => 'Hero',
				'content' => '',
				'synced'  => true,
			)
		);
		$this->create( '<!-- wp:block {"ref":"uses/hero"} /-->' );

		$request = new WP_REST_Request( 'GET', '/wp/v2/block-patterns/patterns' );
		$request->set_param( 'context', 'edit' );
		$request->set_param( '_fields', 'name,used_by' );
		$used_by = array_column( rest_do_request( $request )->get_data(), 'used_by', 'name' );
		unregister_block_pattern( 'uses/hero' );

		$this->assertSame( 1, $used_by['uses/hero']['total'] );
	}

	/**
	 * @covers ::_wp_filter_list_by_use
	 */
	public function test_the_list_of_posts_shows_what_uses_something() {
		$pattern = $this->create(
			'',
			array(
				'post_type'  => 'wp_block',
				'post_title' => 'Hero',
			)
		);
		$post    = $this->create( "<!-- wp:block {\"ref\":$pattern} /-->" );
		$this->create( '' );
		$get_ids = static function ( $uses ) {
			$_GET['uses']       = $uses;
			$GLOBALS['pagenow'] = 'edit.php';
			set_current_screen( 'edit-post' );
			$query = new WP_Query( apply_filters( 'request', array( 'fields' => 'ids' ) ) );
			$label = _wp_get_requested_use()['label'];
			unset( $_GET['uses'] );
			$GLOBALS['pagenow'] = 'index.php';
			set_current_screen( 'front' );
			return array( $label, $query->posts );
		};

		$this->assertSame( array( 'Hero', array( $post ) ), $get_ids( "wp_block:$pattern" ) );
		$this->assertSame( array( '999999', array() ), $get_ids( 'wp_block:999999' ) );
		$this->assertSame( array( '', array() ), $get_ids( 'nonsense' ) );
	}

	public function test_php_of_the_theme_is_a_sign() {
		$folder = get_temp_dir() . 'uses-theme';
		wp_mkdir_p( "$folder/uses/parts" );
		file_put_contents( "$folder/uses/style.css", '/* Theme Name: Uses */' );
		file_put_contents( "$folder/uses/index.php", "<?php block_template_part( 'top' );" );
		file_put_contents( "$folder/uses/parts/top.html", '' );
		file_put_contents( "$folder/uses/parts/lost.html", '' );
		$folders = $GLOBALS['wp_theme_directories'];
		register_theme_directory( $folder );
		search_theme_directories( true );
		switch_theme( 'uses' );

		$top  = wp_get_uses( 'wp_template_part', 'uses//top' );
		$lost = wp_get_uses( 'wp_template_part', 'uses//lost' );

		$GLOBALS['wp_theme_directories'] = $folders;
		search_theme_directories( true );
		$this->rmdir( $folder );
		$this->delete_folders( $folder );

		$this->assertSame( 'uses/index.php', $top['maybe'][0]['id'] );
		$this->assertSame( 'none', $lost['state'] );
	}

	public function test_names_only_for_who_may_read_them() {
		$pattern = $this->create( '', array( 'post_type' => 'wp_block' ) );
		$content = "<!-- wp:block {\"ref\":$pattern} /-->";
		$public  = $this->create( $content );
		$this->create(
			$content,
			array(
				'post_status' => 'private',
				'post_author' => 1,
			)
		);
		$this->create_template( 'wp_template', 'extra', $content );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$uses = wp_get_uses( 'wp_block', $pattern );
		$this->assertSame( 3, $uses['total'] );
		$this->assertSame( array( $public ), wp_list_pluck( $uses['items'], 'id' ) );
	}

	public function test_signs_without_names_for_who_may_not_read_them() {
		$this->create(
			'[slider id="' . self::$image . '"]',
			array(
				'post_status' => 'private',
				'post_author' => 1,
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$uses = wp_get_uses( 'attachment', self::$image );
		$this->assertSame( 'maybe', $uses['state'] );
		$this->assertNull( $uses['maybe'][0]['title'] );
		$this->assertNull( $uses['maybe'][0]['id'] );
	}

	/**
	 * @dataProvider data_unknown
	 */
	public function test_unknown_things_are_errors( $type, $id ) {
		$this->assertWPError( wp_get_uses( $type, $id ) );
	}

	public static function data_unknown() {
		return array(
			array( 'post', 1 ),
			array( 'wp_block', 999999 ),
			array( 'wp_block', 'no/such' ),
			array( 'wp_template', 'twentytwentyfive//no-such' ),
			array( 'wp_template_part', 'header' ),
			array( 'attachment', 0 ),
			array( 'nav_menu', 999999 ),
		);
	}

	public function test_rest_field() {
		$pattern = $this->create( '', array( 'post_type' => 'wp_block' ) );
		$this->create( "<!-- wp:block {\"ref\":$pattern} /-->" );

		$request = new WP_REST_Request( 'GET', "/wp/v2/blocks/$pattern" );
		$request->set_param( 'context', 'edit' );
		$this->assertNull( rest_do_request( $request )->get_data()['used_by'] );

		$request->set_param( '_fields', 'id,used_by' );
		$used_by = rest_do_request( $request )->get_data()['used_by'];
		$this->assertSame( 1, $used_by['total'] );
		$this->assertSame( 1, $used_by['counts']->post );
		$this->assertTrue( $used_by['complete'] );

		$request = new WP_REST_Request( 'GET', '/wp/v2/template-parts' );
		$request->set_param( 'context', 'edit' );
		$request->set_param( '_fields', 'id,used_by' );
		$parts = array_column( rest_do_request( $request )->get_data(), 'used_by', 'id' );
		$this->assertGreaterThan( 1, $parts['twentytwentyfive//header']['total'] );
	}

	/**
	 * Someone deletes what this filter shows, so it must never have a file that wp_get_uses() has a sign for.
	 */
	public function test_the_library_finds_files_without_uses() {
		$create  = fn( $name, $post = 0 ) => self::factory()->attachment->create_object( "2025/01/$name.jpg", $post );
		$files   = array();
		$gallery = $this->create( '[gallery]' );
		foreach ( array( 'image', 'address', 'featured', 'trash', 'plugin', 'post-field', 'banner', 'term-field', 'user-field', 'logo', 'widget', 'template', 'user-setting', 'gallery-block', 'builder', 'none' ) as $name ) {
			$files[ $name ] = $create( $name );
		}
		$files['gallery'] = $create( 'gallery', $gallery );
		$files['parent']  = $create( 'parent', $this->create( '' ) );
		foreach ( array( 'file-block', 'link' ) as $name ) {
			$files[ $name ] = self::factory()->attachment->create_object( "2025/01/$name.pdf", 0 );
		}

		$image   = fn( $id ) => "<!-- wp:image {\"id\":$id} --><figure></figure><!-- /wp:image -->";
		$this->create( $image( $files['image'] ) );
		$uploads = wp_get_upload_dir()['baseurl'] . '/2025/01';
		$this->create( '<!-- wp:gallery --><figure class="wp-block-gallery">' . $image( $files['gallery-block'] ) . '</figure><!-- /wp:gallery -->' );
		$this->create( "<!-- wp:file {\"id\":{$files['file-block']},\"href\":\"$uploads/file-block.pdf\"} --><div class=\"wp-block-file\"></div><!-- /wp:file -->" );
		$this->create( "<!-- wp:paragraph --><p><a href=\"$uploads/link.pdf\">The menu</a></p><!-- /wp:paragraph -->" );
		$this->create( '<img src="' . wp_get_upload_dir()['baseurl'] . '/2025/01/address-300x200.jpg">' );
		add_post_meta( $this->create( '' ), '_thumbnail_id', $files['featured'] );
		wp_trash_post( $this->create( $image( $files['trash'] ) ) );
		$this->create( '<!-- wp:shop/hero {"imageId":' . $files['plugin'] . '} /-->' );
		add_post_meta( $this->create( '' ), 'hero_image', $files['post-field'] );
		add_post_meta( $this->create( '' ), 'shop_banner', $files['banner'] );
		// JSON with its slashes, and one of the smaller sizes.
		add_post_meta( $this->create( '' ), '_layout', wp_slash( wp_json_encode( array( 'hero' => array( 'url' => "$uploads/builder-300x200.jpg" ) ) ) ) );
		add_term_meta( self::factory()->category->create(), 'image', $files['term-field'] );
		update_user_meta( 1, 'avatar', array( 'media_id' => $files['user-field'] ) );
		update_user_meta( 1, 'wp_dashboard_quick_press_last_post_id', $files['user-setting'] );
		set_theme_mod( 'custom_logo', $files['logo'] );
		update_option( 'widget_media_image', array( 2 => array( 'attachment_id' => $files['widget'] ) ) );
		wp_set_sidebars_widgets( array( 'wp_inactive_widgets' => array( 'media_image-2' ) ) );
		$this->create_template( 'wp_template', 'landing', $image( $files['template'] ), 'other' );

		$found = _wp_find_files_without_uses();
		foreach ( $files as $name => $id ) {
			$this->assertSame( 'none' === wp_get_uses( 'attachment', $id )['state'], in_array( $id, $found, true ), $name );
		}
		$this->assertSameSets( array( 'none', 'parent', 'user-setting' ), array_keys( array_intersect( $files, $found ) ) );

		$get_library = static function () {
			$_GET['uses']       = 'none';
			$GLOBALS['pagenow'] = 'upload.php';
			set_current_screen( 'upload' );
			$vars   = apply_filters( 'request', array( 'post_type' => 'attachment' ) );
			$filter = get_echo( 'do_action', array( 'restrict_manage_posts', 'attachment', 'bar' ) );
			unset( $_GET['uses'] );
			$GLOBALS['pagenow'] = 'index.php';
			set_current_screen( 'front' );
			return array( $vars['post__in'], str_contains( $filter, "selected='selected'>No uses found" ) );
		};
		$this->assertSame( array( $found, true ), $get_library() );

		// While WordPress counts, it does not know any.
		WP_Uses_Index::start_again();
		$this->assertSame( array( array( 0 ), false ), $get_library() );
	}

	public function test_the_address_in_a_custom_field_is_a_sign() {
		$file  = self::factory()->attachment->create_object( '2025/01/pier-scaled.jpg', 0 );
		$other = self::factory()->attachment->create_object( '2025/01/pier-at-night.jpg', 0 );
		$page  = $this->create( '' );
		add_post_meta( $page, '_layout', wp_slash( wp_json_encode( array( 'url' => wp_get_upload_dir()['baseurl'] . '/2025/01/pier-1024x683.jpg' ) ) ) );

		$uses = wp_get_uses( 'attachment', $file );

		$this->assertSame( 'maybe', $uses['state'] );
		$this->assertSame( $page, $uses['maybe'][0]['id'] );
		$this->assertSame( 'The custom field "_layout" has the address of the file.', $uses['maybe'][0]['reason'] );
		$this->assertSame( 'none', wp_get_uses( 'attachment', $other )['state'] );
	}

	/**
	 * An import can delete a post and add it again in the same request.
	 */
	public function test_a_post_with_the_id_of_a_deleted_one_counts() {
		$pattern = self::factory()->post->create( array( 'post_type' => 'wp_block' ) );
		$content = "<!-- wp:block {\"ref\":$pattern} /-->";
		$id      = self::factory()->post->create( array( 'post_content' => $content ) );
		wp_delete_post( $id, true );
		$this->assertSame( 0, wp_get_uses( 'wp_block', $pattern )['total'] );

		$again = wp_insert_post(
			array(
				'import_id'    => $id,
				'post_title'   => 'Again',
				'post_status'  => 'publish',
				'post_content' => $content,
			)
		);
		$this->assertSame( $id, $again );
		$this->assertSame( 1, wp_get_uses( 'wp_block', $pattern )['total'] );
	}

	public function test_a_file_in_the_php_of_the_theme_has_a_sign() {
		$logo   = self::factory()->attachment->create_object( '2025/01/logo-in-code.png', 0 );
		$number = self::factory()->attachment->create_object( '2025/01/number-in-code.png', 0 );
		$other  = self::factory()->attachment->create_object( '2025/01/not-in-code.png', 0 );
		$folder = get_temp_dir() . 'uses-files-theme';
		wp_mkdir_p( "$folder/files" );
		file_put_contents( "$folder/files/style.css", '/* Theme Name: Files */' );
		file_put_contents( "$folder/files/index.php", "<?php\necho '<img src=\"/uploads/logo-in-code.png\">';\necho wp_get_attachment_image( $number, 'large' );" );
		$folders = $GLOBALS['wp_theme_directories'];
		register_theme_directory( $folder );
		search_theme_directories( true );
		switch_theme( 'files' );

		$found  = _wp_find_files_without_uses();
		$states = array();
		foreach ( array( $logo, $number, $other ) as $id ) {
			$states[] = wp_get_uses( 'attachment', $id )['state'];
		}

		$GLOBALS['wp_theme_directories'] = $folders;
		search_theme_directories( true );
		$this->rmdir( $folder );
		$this->delete_folders( $folder );

		$this->assertSame( array( 'maybe', 'maybe', 'none' ), $states );
		$this->assertSame( array( $other ), array_values( array_intersect( array( $logo, $number, $other ), $found ) ) );
	}
}
