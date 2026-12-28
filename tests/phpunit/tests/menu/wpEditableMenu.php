<?php

/**
 * Tests the menus that the screen "Navigation" edits, how they follow what they link to, and their preview.
 *
 * @group menu
 * @group navigation
 * @covers WP_Editable_Menu
 * @covers WP_Block_Menu
 * @covers WP_Classic_Menu
 */
class Tests_Menu_WpEditableMenu extends WP_UnitTestCase {

	private $post = array();

	public function set_up() {
		parent::set_up();
		$this->post = $_POST;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		$_POST = $this->post;
		unregister_nav_menu( 'main' );
		unregister_nav_menu( 'footer' );
		parent::tear_down();
	}

	/**
	 * Stores a menu exactly like this. In a network, WordPress filters the HTML of everybody but a super admin.
	 */
	private function create_block_menu( $content, $title = 'Main' ) {
		$is_filtered = has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		kses_remove_filters();
		wp_custom_css_remove_filters();
		$id = self::factory()->post->create(
			array(
				'post_type'    => 'wp_navigation',
				'post_title'   => $title,
				'post_content' => wp_slash( $content ),
			)
		);
		if ( $is_filtered ) {
			self::add_filters();
		}
		return $id;
	}

	/**
	 * Adds the filters for someone who may not save all HTML.
	 */
	private static function add_filters() {
		kses_init_filters();
		wp_custom_css_kses_init_filters();
	}

	private function create_classic_menu( ...$items ) {
		$id = wp_create_nav_menu( 'Main ' . wp_generate_password( 5, false ) );
		foreach ( $items as $index => $item ) {
			$item += array(
				'menu-item-status'   => 'publish',
				'menu-item-position' => $index + 1,
			);
			wp_update_nav_menu_item( $id, 0, $item );
		}
		return new WP_Classic_Menu( $id );
	}

	private function save( $menu, $items, $data = array() ) {
		return $menu->save(
			$data + array(
				'name'        => $menu->get_name() ? $menu->get_name() : 'New',
				'items'       => $items,
				'hasNewPages' => $menu->has_new_pages(),
				'locations'   => array(),
			)
		);
	}

	private function link( $label, $url = 'https://example.org/', $children = array() ) {
		return array(
			'name'     => 'core/navigation-link',
			'attrs'    => array(
				'label' => $label,
				'url'   => $url,
				'kind'  => 'custom',
			),
			'children' => $children,
		);
	}

	private static function get_labels( $items ) {
		$labels = array();
		foreach ( $items as $item ) {
			$label    = $item['attrs']['label'] ?? $item['name'];
			$labels[] = $item['children'] ? array( $label => self::get_labels( $item['children'] ) ) : $label;
		}
		return $labels;
	}

	public function test_a_menu_that_nobody_changed_keeps_its_markup() {
		$content = '<!-- wp:navigation-link {"label":"A \u0022quote\u0022","url":"https://example.org/?a=1\u0026b=2","my/attribute":{"deep":[1]}} /-->'
			. '<!-- wp:navigation-submenu {"label":"More","kind":"custom"} --><!-- wp:navigation-link {"label":"Below","url":"/below"} /--><!-- /wp:navigation-submenu -->'
			. '<!-- wp:social-links --><ul class="wp-block-social-links"><!-- wp:social-link {"url":"https://example.org","service":"mastodon"} /--></ul><!-- /wp:social-links -->'
			. '<!-- wp:my/unknown {"a":1} --><p>Kept</p><!-- /wp:my/unknown -->';
		$menu    = new WP_Block_Menu( $this->create_block_menu( $content ) );

		$this->save( $menu, $menu->get_items() );

		$this->assertSame( $content, get_post( $menu->id )->post_content );
	}

	/**
	 * In a network, the administrator of a site may not save all HTML, but what somebody else has put into the menu
	 * is not theirs to remove.
	 */
	public function test_only_changed_items_are_filtered() {
		$html    = '<!-- wp:html --><script>one()</script><!-- /wp:html -->';
		$link    = '<!-- wp:navigation-link {"label":"Course","url":"https://example.org/?a=1\u0026b=2"} /-->';
		$submenu = '<!-- wp:navigation-submenu {"label":"More","url":"/?c=1\u0026d=2"} -->' . $link . '<!-- /wp:navigation-submenu -->';
		$menu    = new WP_Block_Menu( $this->create_block_menu( $html . $link . $submenu ) );
		self::add_filters();

		// Another order, another label for the submenu, and new items.
		list( $first, $second, $third ) = $menu->get_items();
		$third['attrs']['label']        = 'All <b onclick="two()">courses</b>';
		$changed                        = $first;
		$changed['content']             = str_replace( 'one', 'three', $first['content'] );
		$this->save( $menu, array( $second, $third, $first, $changed, $this->link( 'New', 'https://example.org/?e=1&f=2' ) ) );

		$content = get_post( $menu->id )->post_content;
		$this->assertStringStartsWith( $link . '<!-- wp:navigation-submenu ', $content );
		$this->assertStringContainsString( '-->' . $link . '<!-- /wp:navigation-submenu -->' . $html, $content );
		$this->assertStringNotContainsString( 'three', $content );
		$this->assertStringNotContainsString( 'onclick', $content );
		$this->assertSame( 1, substr_count( $content, '<script>' ) );
		$this->assertStringContainsString( '?e=1\u0026amp;f=2', $content, 'WordPress saves the attributes of all blocks like this.' );

		$this->save( $menu, $menu->get_items() );
		$this->assertSame( serialize_blocks( parse_blocks( $content ) ), get_post( $menu->id )->post_content );
		$this->assertNotFalse( has_filter( 'content_save_pre', 'wp_filter_post_kses' ) );
	}

	/**
	 * What is new is the same as if the menu had only that, also next to an item that stays.
	 *
	 * @dataProvider data_new_items
	 */
	public function test_new_items_are_filtered_like_in_every_other_post( $item, $not_there ) {
		$html = '<!-- wp:html --><script>one()</script><!-- /wp:html -->';
		$menu = new WP_Block_Menu( $this->create_block_menu( $html ) );
		$post = self::factory()->post->create();
		self::add_filters();
		wp_update_post(
			array(
				'ID'           => $post,
				'post_content' => wp_slash( serialize_blocks( wp_get_menu_item_blocks( array( $item ) ) ) ),
			)
		);
		$filtered = get_post( $post )->post_content;
		$this->assertStringNotContainsString( $not_there, $filtered );

		$this->save( $menu, array( $menu->get_items()[0], $item ) );
		$this->assertSame( $html . $filtered, get_post( $menu->id )->post_content );
	}

	public function data_new_items() {
		$css = array( 'css' => 'color:red;background:url(//example.org)' );
		return array(
			'the tag of a template part' => array(
				array(
					'name'    => 'core/template-part',
					'attrs'   => array(
						'slug'    => 'evil',
						'tagName' => 'script',
					),
					'content' => '<!-- wp:template-part {"slug":"evil"} /-->',
				),
				'script',
			),
			'content that is no block, with items below it' => array(
				array(
					'name'     => 'core/navigation-link',
					'attrs'    => array(),
					'content'  => '<script></script>',
					'children' => array( array( 'attrs' => array( 'style' => $css ) ) + $this->link( 'Below' ) ),
				),
				'style',
			),
			'custom CSS'                 => array( array( 'attrs' => array( 'style' => $css ) ) + $this->link( 'Red' ), 'color:red' ),
			'JSON that is not valid'     => array(
				array(
					'name'    => 'core/html',
					'content' => '<!-- wp:html {a} --><script></script><!-- /wp:html -->',
				),
				'script',
			),
			'wrong types'                => array(
				array(
					'name'     => 'core/navigation-link',
					'attrs'    => 5,
					'content'  => array( '<script></script>' ),
					'children' => 'none',
				),
				'script',
			),
		);
	}

	/**
	 * The filter for custom CSS runs before the one for HTML.
	 */
	public function test_an_item_with_css_stays_with_its_revision() {
		$content = '<!-- wp:html --><script>one()</script><!-- /wp:html --><!-- wp:navigation-link {"label":"Red","url":"/red","style":{"css":"color:red"}} /-->';
		$menu    = new WP_Block_Menu( $this->create_block_menu( $content ) );
		$other   = self::factory()->post->create();
		self::add_filters();
		$save = static function () use ( $other, &$save ) {
			remove_action( 'save_post_wp_navigation', $save );
			wp_update_post(
				array(
					'ID'           => $other,
					'post_content' => 'Text<script>two()</script>',
				)
			);
		};
		add_action( 'save_post_wp_navigation', $save );

		$this->save( $menu, array_merge( $menu->get_items(), array( $this->link( 'New' ) ) ) );
		$saved = get_post( $menu->id )->post_content;
		$this->assertStringStartsWith( $content, $saved );
		$this->assertStringNotContainsString( 'unchanged', $saved );
		$this->assertSame( $saved, array_first( wp_get_post_revisions( $menu->id ) )->post_content );
		$this->assertSame( 'Text', get_post( $other )->post_content );
	}

	public function test_a_plugin_can_save_another_post_while_the_menu_is_filtered() {
		$content = '<!-- wp:html --><script>one()</script><!-- /wp:html --><!-- wp:navigation-link {"label":"Old","url":"/?a=1\u0026b=2"} /-->';
		$menu    = new WP_Block_Menu( $this->create_block_menu( $content ) );
		$log     = self::factory()->post->create();
		self::add_filters();
		$is_logging = false;
		add_filter(
			'content_save_pre',
			static function ( $content ) use ( $log, &$is_logging ) {
				if ( ! $is_logging ) {
					$is_logging = true;
					wp_update_post(
						array(
							'ID'           => $log,
							'post_content' => 'Saved<script>two()</script>',
						)
					);
					$is_logging = false;
				}
				return $content;
			},
			20
		);

		$this->save( $menu, $menu->get_items() );
		$this->assertSame( $content, get_post( $menu->id )->post_content );
		$this->assertSame( 'Saved', get_post( $log )->post_content );
	}

	public function test_a_plugin_that_changes_all_blocks_does_not_lose_an_item() {
		$menu = new WP_Block_Menu( $this->create_block_menu( '<!-- wp:navigation-link {"label":"Old","url":"/?a=1\u0026b=2"} /-->' ) );
		self::add_filters();
		add_filter( 'content_save_pre', static fn( $content ) => preg_replace( '/unchanged.*?-->/', '-->', $content ) );

		$this->save( $menu, array_merge( $menu->get_items(), array( $this->link( 'New' ) ) ) );
		$this->assertSame( array( 'Old', 'New' ), self::get_labels( $menu->get_items() ) );
	}

	/**
	 * A post that a plugin saves in the middle can end with an error, which the plugin hides.
	 */
	public function test_a_menu_that_would_lose_an_item_keeps_its_old_content() {
		$pattern = self::factory()->post->create( array( 'post_type' => 'wp_block' ) );
		$content = '<!-- wp:html --><script>one()</script><!-- /wp:html --><!-- wp:block {"ref":' . $pattern . '} /-->';
		$menu    = new WP_Block_Menu( $this->create_block_menu( $content ) );
		$log     = self::factory()->post->create();
		$before  = get_post( $menu->id )->to_array();
		$version = $menu->get_version();
		$used    = WP_Uses_Index::get_meta_key( "pattern:$pattern" );
		$this->assertTrue( metadata_exists( 'post', $menu->id, $used ) );
		self::add_filters();
		$is_logging = false;
		$filter     = static function ( $content ) use ( $log, &$is_logging ) {
			if ( $is_logging ) {
				throw new Exception( 'No log.' );
			}
			$is_logging = true;
			try {
				wp_update_post( array( 'ID' => $log ) );
			} catch ( Exception $error ) {
				$is_logging = false;
			}
			return $content;
		};
		add_filter( 'content_save_pre', $filter );

		$items = array_merge( $menu->get_items(), array( $this->link( 'New' ) ) );
		$data  = array(
			'name'        => 'Other name',
			'hasNewPages' => true,
		);
		$saved = $this->save( $menu, $items, $data );
		$this->assertWPError( $saved );
		$this->assertSame( 'menu_items_lost', $saved->get_error_code() );
		$this->assertSame( $before, get_post( $menu->id )->to_array() );
		$this->assertSame( $version, $menu->get_version() );
		$this->assertFalse( $menu->has_new_pages() );
		$this->assertTrue( metadata_exists( 'post', $menu->id, $used ) );
		foreach ( wp_get_post_revisions( $menu->id ) as $revision ) {
			$this->assertStringNotContainsString( 'unchanged', $revision->post_content );
		}

		remove_filter( 'content_save_pre', $filter );
		$this->assertNotWPError( $this->save( $menu, $items, $data ) );
		$this->assertStringStartsWith( $content, get_post( $menu->id )->post_content );
		$this->assertSame( 'Other name', get_post( $menu->id )->post_title );
	}

	public function test_the_old_menu_comes_back_also_after_an_exception() {
		$menu   = new WP_Block_Menu( $this->create_block_menu( '<!-- wp:html --><script>one()</script><!-- /wp:html -->' ) );
		$before = get_post( $menu->id )->to_array();
		self::add_filters();
		add_filter( 'wp_insert_post_data', static fn( $data ) => array( 'post_content' => 'Gone' ) + $data );
		add_action(
			'save_post_wp_navigation',
			static function () {
				throw new Exception( 'Not now.' );
			}
		);
		try {
			$this->save( $menu, $menu->get_items() );
			$this->fail( 'The exception is hidden.' );
		} catch ( Exception $error ) {
			$this->assertSame( 'Not now.', $error->getMessage() );
		}
		$this->assertSame( $before, get_post( $menu->id )->to_array() );
	}

	public function test_a_save_that_wrote_nothing_does_not_bring_an_old_menu_back() {
		global $wpdb;

		$menu = new WP_Block_Menu( $this->create_block_menu( '<!-- wp:html --><script>one()</script><!-- /wp:html -->' ) );
		self::add_filters();
		add_filter(
			'wp_insert_post_empty_content',
			static function () use ( $wpdb, $menu ) {
				// Somebody else saves at the same time.
				$wpdb->update( $wpdb->posts, array( 'post_content' => 'Theirs' ), array( 'ID' => $menu->id ) );
				clean_post_cache( $menu->id );
				return true;
			}
		);
		$this->assertWPError( $this->save( $menu, $menu->get_items() ) );
		$this->assertSame( 'Theirs', get_post( $menu->id )->post_content );
	}

	public function test_a_draft_of_a_menu_does_not_bring_html_to_the_site() {
		$content = '<!-- wp:html --><script>one()</script><!-- /wp:html -->';
		$menu    = new WP_Block_Menu( $this->create_block_menu( $content ) );
		kses_remove_filters();
		wp_update_post(
			array(
				'ID'          => $menu->id,
				'post_status' => 'draft',
			)
		);
		self::add_filters();

		$this->save( $menu, $menu->get_items() );
		$this->assertStringNotContainsString( 'script', get_post( $menu->id )->post_content );
	}

	public function test_an_item_is_a_submenu_only_while_it_has_items_or_no_address() {
		$menu = $this->save(
			new WP_Block_Menu(),
			array(
				$this->link( 'Parent', '/a', array( $this->link( 'Child' ) ) ),
				$this->link( 'Folder', '' ),
				$this->link( 'Link' ),
			)
		);

		$this->assertSame(
			array( 'core/navigation-submenu', 'core/navigation-submenu', 'core/navigation-link' ),
			wp_list_pluck( parse_blocks( get_post( $menu->id )->post_content ), 'blockName' )
		);
	}

	public function test_a_new_menu_does_not_change_what_visitors_see() {
		switch_theme( 'block-theme' );
		$old = $this->create_block_menu( '<!-- wp:navigation-link {"label":"Old","url":"/old"} /-->' );

		$new = $this->save( new WP_Block_Menu(), array( $this->link( 'New' ) ) );
		$this->assertSame( $old, wp_get_default_navigation_id() );
		$this->assertSame( $old, WP_Navigation_Fallback::get_fallback()->ID, 'The editor uses the same menu.' );
		$this->assertStringContainsString( 'Old', do_blocks( '<!-- wp:navigation /-->' ) );

		$this->save( $new, $new->get_items(), array( 'locations' => array( WP_Block_Menu::DEFAULT_LOCATION ) ) );
		$this->assertSame( $new->id, wp_get_default_navigation_id() );
		$this->assertStringContainsString( 'New', do_blocks( '<!-- wp:navigation /-->' ) );
	}

	public function test_a_deleted_menu_does_not_stay_the_default() {
		$old = $this->save( new WP_Block_Menu(), array( $this->link( 'Old' ) ) );
		$new = $this->save( new WP_Block_Menu(), array( $this->link( 'New' ) ), array( 'locations' => array( WP_Block_Menu::DEFAULT_LOCATION ) ) );

		$this->assertTrue( $new->delete() );
		$this->assertSame( $old->id, wp_get_default_navigation_id() );
		$this->assertNull( WP_Editable_Menu::find( $new->get_key() ) );
	}

	public function test_the_key_finds_a_menu() {
		$classic = $this->create_classic_menu();
		$block   = $this->create_block_menu( '' );

		$this->assertInstanceOf( 'WP_Classic_Menu', WP_Editable_Menu::find( $classic->get_key() ) );
		$this->assertInstanceOf( 'WP_Block_Menu', WP_Editable_Menu::find( (string) $block ) );
		$this->assertNull( WP_Editable_Menu::find( (string) self::factory()->post->create() ), 'Other posts are no menus.' );
		$this->assertNull( WP_Editable_Menu::find( 'classic-0' ) );
		$this->assertNull( WP_Editable_Menu::find( '' ) );
	}

	public function test_the_version_changes_with_the_menu() {
		$menu    = $this->create_classic_menu( array( 'menu-item-title' => 'One' ) );
		$version = $menu->get_version();
		$this->assertSame( $version, $menu->get_version() );

		$items                      = $menu->get_items();
		$items[0]['attrs']['label'] = 'Two';
		$this->save( $menu, $items );
		$this->assertNotSame( $version, $menu->get_version() );
	}

	public function test_a_classic_menu_keeps_the_ids_and_settings_of_its_items() {
		$page  = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'About',
			)
		);
		$menu  = $this->create_classic_menu(
			array(
				'menu-item-title'   => 'Home',
				'menu-item-url'     => home_url( '/' ),
				'menu-item-classes' => 'one two',
				'menu-item-xfn'     => 'me',
				'menu-item-target'  => '_blank',
			),
			array(
				'menu-item-type'      => 'post_type',
				'menu-item-object'    => 'page',
				'menu-item-object-id' => $page,
			)
		);
		$items = $menu->get_items();
		$this->assertArrayNotHasKey( 'label', $items[1]['attrs'], 'It has the title of its page.' );

		$items[1]['children'] = array( $items[0], $this->link( 'New & "nice"' ) );
		unset( $items[0] );
		$this->save( $menu, $items );

		$saved = $menu->get_items();
		$this->assertCount( 1, $saved );
		$this->assertSame( $items[1]['attrs'], $saved[0]['attrs'] );
		$this->assertSame( $items[1]['children'][0]['attrs'], $saved[0]['children'][0]['attrs'] );
		$this->assertSame( 'New & "nice"', html_entity_decode( $saved[0]['children'][1]['attrs']['label'], ENT_QUOTES ) );

		wp_update_post(
			array(
				'ID'         => $page,
				'post_title' => 'About us',
			)
		);
		$menu_html = wp_nav_menu(
			array(
				'menu' => $menu->id,
				'echo' => false,
			)
		);
		$this->assertStringContainsString( 'About us', $menu_html );
	}

	public function test_a_classic_menu_only_saves_items_that_changed() {
		$menu  = $this->create_classic_menu( array( 'menu-item-title' => 'One' ), array( 'menu-item-title' => 'Two' ), array( 'menu-item-title' => 'Three' ) );
		$items = $menu->get_items();
		$saved = new MockAction();
		add_action( 'wp_update_nav_menu_item', array( $saved, 'action' ) );

		$items[1]['attrs']['label'] = 'Second';
		$this->save( $menu, $items );
		$this->assertSame( 1, $saved->get_call_count() );

		$third = $items[2]['attrs']['itemId'];
		unset( $items[2] );
		$this->save( $menu, $items );
		$this->assertSame( 1, $saved->get_call_count() );
		$this->assertSame( array( 'One', 'Second' ), self::get_labels( $menu->get_items() ) );
		$this->assertNull( get_post( $third ) );
	}

	public function test_locations_and_new_pages_of_a_classic_menu() {
		register_nav_menus(
			array(
				'main'   => 'Main',
				'footer' => 'Footer',
			)
		);
		$one = $this->create_classic_menu();
		$two = $this->create_classic_menu();
		$this->save( $one, array(), array( 'locations' => array( 'main', 'footer', 'unknown' ) ) );
		$this->save(
			$two,
			array(),
			array(
				'locations'   => array( 'footer' ),
				'hasNewPages' => true,
			)
		);

		$menus = array_column( $one->get_locations(), 'menu', 'name' );
		$this->assertSame( $one->get_key(), $menus['main'] );
		$this->assertSame( $two->get_key(), $menus['footer'] );
		$this->assertArrayNotHasKey( 'unknown', get_nav_menu_locations() );
		$this->assertFalse( $one->has_new_pages() );
		$this->assertTrue( $two->has_new_pages() );
		$this->assertSame( $one->id, WP_Editable_Menu::get_main()->id );

		self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Fresh',
			)
		);
		$this->assertCount( 0, $one->get_items() );
		$this->assertCount( 1, $two->get_items() );
	}

	/**
	 * Plugins can also read the fields of WordPress.
	 *
	 * @covers WP_Classic_Menu::save
	 */
	public function test_plugins_get_what_the_classic_form_sends() {
		$menu  = $this->create_classic_menu( array( 'menu-item-title' => 'One' ), array( 'menu-item-title' => 'Two' ) );
		$items = $menu->get_items();
		$ids   = array_column( array_column( $items, 'attrs' ), 'itemId' );
		$sent  = null;
		add_action(
			'wp_update_nav_menu',
			static function ( $menu_id, $data = null ) use ( &$sent ) {
				// The first time, only the name is saved.
				$sent = null === $data ? wp_unslash( $_POST ) : $sent;
			},
			10,
			2
		);

		$items[0]['children'] = array( $items[1] );
		$this->save( $menu, array( $items[0] ) );

		$this->assertSame( 'update', $sent['action'] );
		$this->assertSame( array_combine( $ids, array( 'One', 'Two' ) ), $sent['menu-item-title'] );
		$this->assertSame( array_combine( $ids, array( '0', (string) $ids[0] ) ), $sent['menu-item-parent-id'] );
		$this->assertSame( array_combine( $ids, array( '1', '2' ) ), $sent['menu-item-position'] );
		$this->assertSame( 1, wp_verify_nonce( $sent['update-nav-menu-nonce'], 'update-nav_menu' ) );
	}

	/**
	 * Many plugins delete their data when the form does not have it.
	 */
	public function test_moving_an_item_keeps_what_plugins_store_for_it() {
		add_action(
			'wp_nav_menu_item_custom_fields',
			static function ( $id ) {
				printf(
					'<input name="badge[%1$d]" value="%2$s"><input type="checkbox" name="loud[%1$d]" value="yes" %3$s><select name="tone[%1$d]"><option value="a">A</option><option value="b" %4$s>B</option></select><textarea name="note[%1$d]">%5$s</textarea>',
					(int) $id,
					esc_attr( get_post_meta( $id, 'badge', true ) ),
					checked( get_post_meta( $id, 'loud', true ), 'yes', false ),
					selected( get_post_meta( $id, 'tone', true ), 'b', false ),
					esc_textarea( get_post_meta( $id, 'note', true ) )
				);
			}
		);
		add_action(
			'wp_update_nav_menu_item',
			static function ( $menu_id, $id ) {
				foreach ( array( 'badge', 'loud', 'tone', 'note' ) as $name ) {
					if ( isset( $_POST[ $name ][ $id ] ) ) {
						update_post_meta( $id, $name, $_POST[ $name ][ $id ] );
					} else {
						delete_post_meta( $id, $name );
					}
				}
			},
			10,
			2
		);
		$menu = $this->create_classic_menu( array( 'menu-item-title' => 'One' ), array( 'menu-item-title' => 'Two' ) );
		$id   = $menu->get_items()[0]['attrs']['itemId'];
		$data = array(
			'badge' => 'It\'s "new" \\ & <b>',
			'loud'  => 'yes',
			'tone'  => 'b',
			'note'  => "Two\nlines",
		);
		foreach ( $data as $name => $value ) {
			update_post_meta( $id, $name, wp_slash( $value ) );
		}
		$get = static fn() => array_map( static fn( $name ) => get_post_meta( $id, $name, true ), array_combine( array_keys( $data ), array_keys( $data ) ) );

		$this->save( $menu, array_reverse( $menu->get_items() ) );
		$this->assertSame( array( 'Two', 'One' ), self::get_labels( $menu->get_items() ) );
		$this->assertSame( $data, $get() );

		$items              = $menu->get_items();
		$items[1]['fields'] = http_build_query( array( 'badge' => array( $id => 'Changed' ) ) );
		$this->save( $menu, $items );
		$this->assertSame(
			array(
				'badge' => 'Changed',
				'loud'  => '',
				'tone'  => '',
				'note'  => '',
			),
			$get()
		);
		$this->assertArrayNotHasKey( 'badge', $_POST );
	}

	public function test_menus_of_blocks_follow_the_title_of_a_page() {
		$page = self::factory()->post->create_and_get(
			array(
				'post_type'  => 'page',
				'post_title' => 'Old',
			)
		);
		$item = wp_get_post_menu_item( $page );
		$own  = $item;

		$own['attrs']['label'] = 'My name';
		$menu                  = $this->save( new WP_Block_Menu(), array( $item, $this->link( 'Folder', '', array( $own ) ) ) );

		wp_update_post(
			array(
				'ID'         => $page->ID,
				'post_title' => 'New & better',
			)
		);
		$this->assertSame( array( 'New &amp; better', array( 'Folder' => array( 'My name' ) ) ), self::get_labels( $menu->get_items() ) );
	}

	public function test_menus_of_blocks_follow_the_address_of_a_term() {
		$this->set_permalink_structure( '/%postname%/' );
		$term = self::factory()->category->create_and_get( array( 'name' => 'Travel' ) );
		$menu = $this->save( new WP_Block_Menu(), array( wp_get_term_menu_item( $term ) ) );

		wp_update_term(
			$term->term_id,
			'category',
			array(
				'name' => 'Trips',
				'slug' => 'trips',
			)
		);

		$attrs = $menu->get_items()[0]['attrs'];
		$this->assertSame( 'Trips', $attrs['label'] );
		$this->assertSame( get_term_link( $term->term_id ), $attrs['url'] );
	}

	/**
	 * An author can publish a page, but not edit menus with scripts in them.
	 */
	public function test_a_new_page_is_added_without_filtering_the_rest_of_the_menu() {
		$content = '<!-- wp:html --><script>one()</script><!-- /wp:html -->';
		$menu    = new WP_Block_Menu( $this->create_block_menu( $content ) );
		$this->save( $menu, $menu->get_items(), array( 'hasNewPages' => true ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		kses_init_filters();

		$parent = self::factory()->post->create( array( 'post_type' => 'page' ) );
		self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $parent,
			)
		);
		wp_update_post(
			array(
				'ID'          => $parent,
				'post_status' => 'draft',
			)
		);
		wp_publish_post( $parent );
		$is_filtered = has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		kses_remove_filters();

		$this->assertNotFalse( $is_filtered );
		$items = $menu->get_items();
		$this->assertCount( 2, $items, 'It is there once, and without the page below it.' );
		$this->assertSame( $parent, $items[1]['attrs']['id'] );
		$this->assertStringStartsWith( $content, get_post( $menu->id )->post_content );
	}

	/**
	 * @covers ::wp_preview_block_menu
	 */
	public function test_the_preview_of_a_menu_of_blocks_marks_its_items() {
		$menu = $this->create_block_menu( '<!-- wp:navigation-link {"label":"Old","url":"/old"} /-->' );

		wp_preview_block_menu( $menu, array( array( 'uid' => 'a"b' ) + $this->link( 'Draft', '/draft', array( array( 'uid' => 'child' ) + $this->link( 'Child' ) ) ) ), false );

		$html = do_blocks( '<!-- wp:navigation {"ref":' . $menu . '} /-->' );
		$this->assertStringNotContainsString( 'Old', $html );
		$processor = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $processor->next_tag( 'nav' ) );
		$this->assertStringStartsWith( 'site-menu-', $processor->get_attribute( 'data-wp-router-region' ) );
		$uids = array();
		while ( $processor->next_tag() ) {
			$uids[] = $processor->get_attribute( 'data-menu-item' );
		}
		$this->assertSame( array( 'a"b', 'child' ), array_values( array_filter( $uids ) ) );
	}

	/**
	 * @covers ::wp_preview_classic_menu
	 */
	public function test_the_preview_shows_a_classic_menu_that_nobody_saved() {
		register_nav_menus( array( 'main' => 'Main' ) );
		$args = array(
			'theme_location' => 'main',
			'fallback_cb'    => false,
			'echo'           => false,
		);
		$this->assertFalse( wp_nav_menu( $args ) );

		wp_preview_classic_menu( 0, array( array( 'uid' => 'one' ) + $this->link( 'Draft', '/draft', array( array( 'uid' => 'two' ) + $this->link( 'Child' ) ) ) ), array( 'main' ) );

		$html = wp_nav_menu( $args );
		$this->assertStringContainsString( 'Draft', $html );
		$this->assertStringContainsString( 'menu-item-has-children', $html );
		$this->assertStringContainsString( 'data-menu-item="two"', $html );
		$this->assertStringNotContainsString( 'data-wp-interactive', $html );
		$this->assertSame( array(), wp_get_nav_menus( array( 'fields' => 'ids' ) ) );
	}

	/**
	 * @covers ::wp_prepare_menu_preview
	 */
	public function test_only_people_who_can_edit_menus_have_a_preview() {
		$_GET['wp-menu-preview'] = 'draft';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		wp_prepare_menu_preview();
		$for_editor = has_action( 'wp_enqueue_scripts', 'wp_enqueue_menu_preview_script' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		wp_prepare_menu_preview();
		$for_admin = has_action( 'wp_enqueue_scripts', 'wp_enqueue_menu_preview_script' );
		unset( $_GET['wp-menu-preview'] );

		$this->assertFalse( $for_editor );
		$this->assertSame( 10, $for_admin );
	}

	/**
	 * @covers ::wp_get_navigation_block_locations
	 */
	public function test_a_menu_knows_the_template_parts_that_show_it() {
		switch_theme( 'block-theme' );
		$menu   = $this->create_block_menu( '' );
		$create = static function ( $type, $name, $title, $content ) {
			$id = self::factory()->post->create(
				array(
					'post_type'    => $type,
					'post_name'    => $name,
					'post_title'   => $title,
					'post_content' => $content,
				)
			);
			wp_set_object_terms( $id, 'block-theme', 'wp_theme' );
		};
		$create( 'wp_template_part', 'small-header', 'Small header', '<!-- wp:navigation {"ref":' . $menu . '} /--><!-- wp:navigation /-->' );
		$create( 'wp_template', 'single', 'Posts', '<!-- wp:group --><div class="wp-block-group"><!-- wp:template-part {"slug":"small-header"} /--></div><!-- /wp:group -->' );

		$locations = wp_get_navigation_block_locations();

		foreach ( array( $menu, 0 ) as $ref ) {
			$this->assertSame( array( 'Small header' ), array_column( $locations[ $ref ], 'label' ) );
			$this->assertSame( array( 'Posts' ), $locations[ $ref ][0]['templates'] );
			$this->assertFalse( $locations[ $ref ][0]['isEverywhere'] );
		}
	}
}
