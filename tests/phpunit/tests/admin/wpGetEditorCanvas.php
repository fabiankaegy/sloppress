<?php

/**
 * Tests the canvas of the editor that is made on the server. `editor-canvas.test.js` compares it with the editor.
 *
 * @group admin
 * @group block-editor
 *
 * @covers ::wp_get_editor_canvas
 */
class Tests_Admin_WpGetEditorCanvas extends WP_UnitTestCase {

	private static int $editor_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$editor_id = $factory->user->create( array( 'role' => 'editor' ) );
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::$editor_id );
		switch_theme( 'twentytwentyfive' );
		remove_theme_support( 'block-templates' );
		wp_enable_block_templates();
		set_current_screen( 'post' );
		get_current_screen()->is_block_editor( true );
		wp_styles();
		wp_scripts();
	}

	public function tear_down() {
		unset( $GLOBALS['post_ID'], $GLOBALS['post'] );
		remove_theme_support( 'align-wide' );
		$GLOBALS['wp_styles']  = null;
		$GLOBALS['wp_scripts'] = null;
		parent::tear_down();
	}

	private function get_canvas( string $content = '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->', array $post = array() ): ?string {
		$GLOBALS['post_ID'] = self::factory()->post->create( array( 'post_content' => $content ) + $post );
		$GLOBALS['post']    = get_post( $GLOBALS['post_ID'] );
		return wp_get_editor_canvas( $GLOBALS['post'] );
	}

	public function test_returns_the_title_and_the_blocks_without_scripts() {
		$canvas    = $this->get_canvas( '<!-- wp:heading --><h2 class="wp-block-heading">Hello</h2><!-- /wp:heading -->', array( 'post_title' => 'A &amp; <em>B</em>' ) );
		$processor = new WP_HTML_Tag_Processor( $canvas );

		$this->assertTrue( $processor->next_tag( 'html' ) );
		$this->assertTrue( $processor->get_attribute( 'data-wp-canvas' ) );
		$this->assertTrue( $processor->next_tag( 'body' ) );
		$this->assertTrue( $processor->get_attribute( 'inert' ) );
		$this->assertStringContainsString( '>A &amp; <em>B</em></h1>', $canvas );
		$this->assertStringContainsString(
			'<h2 data-block="" data-type="core/heading" style="white-space:pre-wrap;" class="block-editor-block-list__block wp-block wp-block-heading">Hello</h2>',
			$canvas
		);
		$this->assertStringNotContainsString( '<script', $canvas );
	}

	public function test_shows_the_placeholder_for_an_empty_title() {
		$this->assertStringContainsString( 'data-rich-text-placeholder="Add title"', $this->get_canvas( post: array( 'post_title' => '' ) ) );
	}

	public function test_shows_the_placeholders_of_empty_blocks() {
		$canvas = $this->get_canvas( '<!-- wp:paragraph --><p></p><!-- /wp:paragraph --><!-- wp:heading {"placeholder":"Name"} --><h2 class="wp-block-heading"></h2><!-- /wp:heading -->' );

		$this->assertStringContainsString( '<span data-rich-text-placeholder="Type / to choose a block"></span></p>', $canvas );
		$this->assertStringContainsString( '<span data-rich-text-placeholder="Name"></span></h2>', $canvas );
	}

	public function test_shows_the_paragraph_that_the_editor_has_in_an_empty_post() {
		add_filter( 'write_your_story', static fn() => 'Your story &hellip;' );
		$canvas = $this->get_canvas( '' );

		$this->assertMatchesRegularExpression( '/<p [^>]*data-type="core\/paragraph"[^>]*>\x{FEFF}<span data-rich-text-placeholder="Your story …"/u', $canvas );
	}

	public function test_updates_old_markup_like_the_editor() {
		$canvas = $this->get_canvas( '<!-- wp:heading {"align":"center"} --><h2 class="has-text-align-center">Old</h2><!-- /wp:heading -->' );

		$this->assertMatchesRegularExpression( '/<h2 [^>]*class="[^"]*wp-block-heading[^"]*has-text-align-center[^"]*">Old</', $canvas );
	}

	/**
	 * @dataProvider data_content_that_could_look_different
	 */
	public function test_ends_in_front_of_content_that_could_look_different( string $content ) {
		$paragraph = '<!-- wp:paragraph --><p>%s</p><!-- /wp:paragraph -->';
		$canvas    = $this->get_canvas( sprintf( $paragraph, 'In front' ) . $content . sprintf( $paragraph, 'After it' ), array( 'post_title' => 'The title' ) );
		$processor = new WP_HTML_Tag_Processor( $canvas );
		$processor->next_tag( 'html' );

		$this->assertSame( 'start', $processor->get_attribute( 'data-wp-canvas' ) );
		$this->assertMatchesRegularExpression( '#>The title</h1></div><div class="is-root-container[^>]*><p [^>]*>In front</p><div class="wp-block" data-wp-canvas-rest></div></div>#', $canvas );
		$this->assertStringNotContainsString( 'After it', $canvas );
	}

	public static function data_content_that_could_look_different(): array {
		return array(
			'a block that loads its content' => array( '<!-- wp:latest-posts /-->' ),
			'a block of a missing plugin'    => array( '<!-- wp:acme/unknown --><p>Text</p><!-- /wp:acme/unknown -->' ),
			'an unknown block inside of one' => array( '<!-- wp:group --><div class="wp-block-group"><!-- wp:acme/unknown /--></div><!-- /wp:group -->' ),
			'HTML without blocks'            => array( '<p>Classic</p>' ),
			'invalid markup'                 => array( '<!-- wp:heading --><h3 class="wp-block-heading">Level 2</h3><!-- /wp:heading -->' ),
			'an image without a file'        => array( '<!-- wp:image --><figure class="wp-block-image"><img alt=""/></figure><!-- /wp:image -->' ),
			'an empty group'                 => array( '<!-- wp:group --><div class="wp-block-group"></div><!-- /wp:group -->' ),
			'a button without text'          => array( '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button"></a></div><!-- /wp:button --></div><!-- /wp:buttons -->' ),
			'a value from somewhere else'    => array( '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"core/post-meta","args":{"key":"x"}}}}} --><p>Text</p><!-- /wp:paragraph -->' ),
			'a live value of a plugin'       => array( '<!-- wp:paragraph --><p>It is <data class="wp-bit" value="acme/weather">warm</data></p><!-- /wp:paragraph -->' ),
			'an address of a plugin'         => array( '<!-- wp:paragraph --><p><a href="https://example.org/#wp-bit=acme/shop">Shop</a></p><!-- /wp:paragraph -->' ),
			'a title without a query'        => array( '<!-- wp:post-title /-->' ),
			'a query without a design'       => array( '<!-- wp:query --><div class="wp-block-query"></div><!-- /wp:query -->' ),
			'a query that a plugin changes'  => array( '<!-- wp:query {"namespace":"acme/events"} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /--><!-- /wp:post-template --></div><!-- /wp:query -->' ),
			'a date of a plugin'             => array( '<!-- wp:query --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-date {"metadata":{"bindings":{"datetime":{"source":"acme/event"}}}} /--><!-- /wp:post-template --></div><!-- /wp:query -->' ),
			'an unknown block in a query'    => array( '<!-- wp:query --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:acme/price /--><!-- /wp:post-template --></div><!-- /wp:query -->' ),
			'a hidden block'                 => array( '<!-- wp:paragraph {"metadata":{"blockVisibility":false}} --><p>Text</p><!-- /wp:paragraph -->' ),
			'a text that fills its line'     => array( '<!-- wp:heading {"fitText":true} --><h2 class="wp-block-heading has-fit-text">Large</h2><!-- /wp:heading -->' ),
			'a new line in old markup'       => array( "<!-- wp:heading --><h2>\n\tOld\n</h2><!-- /wp:heading -->" ),
		);
	}

	/**
	 * @dataProvider data_posts_that_look_different
	 */
	public function test_makes_no_canvas_when_the_editor_shows_something_else( array $post ) {
		$this->assertNull( $this->get_canvas( post: $post ) );
	}

	public static function data_posts_that_look_different(): array {
		return array(
			'a new post'                 => array( array( 'post_status' => 'auto-draft' ) ),
			'a post in the trash'        => array( array( 'post_status' => 'trash' ) ),
			'a pattern'                  => array( array( 'post_type' => 'wp_block' ) ),
			'a post type without editor' => array( array( 'post_type' => 'attachment' ) ),
		);
	}

	public function test_makes_no_canvas_when_the_template_is_around_the_post() {
		update_user_option( self::$editor_id, 'persisted_preferences', array( 'core' => array( 'renderingModes' => array( 'twentytwentyfive' => array( 'post' => 'template-locked' ) ) ) ) );
		$this->assertNull( $this->get_canvas() );

		update_user_option( self::$editor_id, 'persisted_preferences', array( 'core' => array( 'renderingModes' => array( 'another-theme' => array( 'post' => 'template-locked' ) ) ) ) );
		$this->assertNotNull( $this->get_canvas() );
	}

	public function test_makes_no_canvas_when_a_plugin_replaces_the_editor() {
		add_filter(
			'replace_editor',
			static function () {
				echo 'The editor of the plugin';
				return true;
			}
		);
		$this->expectOutputString( '' );

		$this->assertNull( $this->get_canvas() );
	}

	public function test_leaves_out_what_plugins_print() {
		foreach ( array( 'block_editor_settings_all', 'render_block', 'enqueue_block_editor_assets', 'enqueue_block_assets' ) as $hook ) {
			add_filter(
				$hook,
				static function ( $value = null ) {
					echo 'Printed by a plugin';
					return $value;
				}
			);
		}
		$this->expectOutputString( '' );

		$canvas = $this->get_canvas();

		$this->assertStringStartsWith( '<!DOCTYPE html>', $canvas );
		$this->assertStringNotContainsString( 'Printed by a plugin', $canvas );
	}

	public function test_makes_no_canvas_for_the_code_editor() {
		update_user_option( self::$editor_id, 'persisted_preferences', array( 'core' => array( 'editorMode' => 'text' ) ) );
		$this->assertNull( $this->get_canvas() );
	}

	public function test_makes_no_canvas_when_the_editor_opens_with_the_fields() {
		register_post_type(
			'recipe',
			array(
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => array(
					'title',
					'editor' => array( 'default-view' => 'fields' ),
				),
			)
		);
		$card = array(
			'id'       => 'basics',
			'layout'   => array( 'type' => 'card' ),
			'children' => array( 'title' ),
		);
		add_filter( 'get_entity_view_config_posttype_recipe', static fn( $config ) => $config->merge( array( 'form' => array( 'fields' => array( $card ) ) ), 1 ) );

		$this->assertNull( $this->get_canvas( post: array( 'post_type' => 'recipe' ) ) );

		update_user_option( self::$editor_id, 'persisted_preferences', array( 'core' => array( 'fieldsViews' => array( 'recipe' => false ) ) ) );
		$this->assertNotNull( $this->get_canvas( post: array( 'post_type' => 'recipe' ) ) );
	}

	public function test_makes_no_canvas_next_to_open_notes() {
		$post = self::factory()->post->create_and_get( array( 'post_content' => '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' ) );
		$this->assertNotNull( wp_get_editor_canvas( $post ) );

		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post->ID,
				'comment_type'     => 'note',
				'comment_approved' => '0',
			)
		);
		$this->assertNull( wp_get_editor_canvas( $post ) );
	}

	public function test_does_not_render_the_blocks_of_plugins() {
		$renders = new MockAction();
		register_block_type( 'acme/cart', array( 'render_callback' => array( $renders, 'filter' ) ) );
		$canvas = $this->get_canvas( '<!-- wp:acme/cart {"align":"wide"} /-->', array( 'post_title' => 'Cart' ) );
		unregister_block_type( 'acme/cart' );

		$this->assertSame( 0, $renders->get_call_count() );
		$this->assertStringContainsString( '<div class="wp-block alignwide" data-wp-canvas-rest></div>', $canvas );
	}

	public function test_makes_no_canvas_when_there_is_nothing_to_show() {
		remove_post_type_support( 'post', 'title' );
		$canvas = $this->get_canvas( '<!-- wp:acme/unknown /-->' );
		add_post_type_support( 'post', 'title' );

		$this->assertNull( $canvas );
	}

	public function test_shows_the_posts_of_a_query_like_the_editor() {
		$posts = array();
		foreach ( array( 'Old', 'Sticky', 'New' ) as $index => $title ) {
			$posts[ $title ] = self::factory()->post->create(
				array(
					'post_title'   => $title,
					'post_excerpt' => "About $title",
					'post_date'    => "2020-01-1$index 10:00:00",
				)
			);
		}
		update_option( 'sticky_posts', array( $posts['Sticky'] ) );

		$canvas = $this->get_canvas(
			'<!-- wp:query {"query":{"perPage":3,"postType":"post","order":"asc","orderBy":"date","sticky":""}} --><div class="wp-block-query">' .
			'<!-- wp:post-template {"layout":{"type":"grid","columnCount":3}} --><!-- wp:post-title {"level":3,"isLink":true} /--><!-- wp:post-excerpt {"excerptLength":1} /--><!-- wp:post-terms {"term":"post_tag"} /--><!-- /wp:post-template -->' .
			'<!-- wp:query-no-results --><!-- wp:paragraph --><p>Nothing here</p><!-- /wp:paragraph --><!-- /wp:query-no-results -->' .
			'<!-- wp:query-pagination --><!-- wp:query-pagination-previous /--><!-- wp:query-pagination-numbers {"midSize":0} /--><!-- /wp:query-pagination --></div><!-- /wp:query -->',
			array( 'post_date' => '2021-01-01 10:00:00' )
		);

		$this->assertStringContainsString( ' data-wp-canvas><head>', $canvas );
		preg_match_all( '#<h3 [^>]*data-type="core/post-title"[^>]*><a href="[^"]+">(\w+)</a></h3>#', $canvas, $matches );
		$this->assertSame( array( 'Sticky', 'Old', 'New' ), $matches[1] );
		$this->assertStringContainsString( '<ul data-block="" data-type="core/post-template"', $canvas );
		$this->assertStringContainsString( ' columns-3 ', $canvas );
		$this->assertSame( 3, substr_count( $canvas, 'About…</p>' ) );
		// The editor shows an example of everything, and the placeholders only in the first post.
		$this->assertSame( 3, substr_count( $canvas, '>No tags</div>' ) );
		$this->assertStringContainsString( '>Nothing here</p>', $canvas );
		$this->assertStringContainsString( 'data-rich-text-placeholder="Previous Page"', $canvas );
		$this->assertStringContainsString( '<span class="page-numbers current">1</span><span class="page-numbers dots">...</span><a class="page-numbers">3</a>', $canvas );
		$this->assertSame( 1, substr_count( $canvas, 'data-rich-text-placeholder="Add &quot;read more&quot; link text"' ) );
	}

	public function test_shows_the_dates_of_posts_with_a_password() {
		$post = array(
			'post_date'     => '2020-02-03 10:00:00',
			'post_password' => 'secret',
		);
		self::factory()->post->create( $post );
		$date   = '{"metadata":{"bindings":{"datetime":{"source":"core/post-data","args":{"field":"date"}}}}}';
		$canvas = $this->get_canvas(
			'<!-- wp:query {"query":{"perPage":1,"postType":"post","order":"asc","orderBy":"date"}} --><div class="wp-block-query"><!-- wp:post-template -->' .
			"<!-- wp:post-date $date /-->" .
			'<!-- /wp:post-template --></div><!-- /wp:query -->' .
			'<!-- wp:paragraph --><p>On <data class="wp-bit" value="core/post-data" data-field="date">a day</data></p><!-- /wp:paragraph -->',
			$post
		);

		$this->assertStringContainsString( '>February 3, 2020</time>', $canvas );
		$this->assertStringContainsString( '>On <data class="wp-bit" data-rich-text-inner-html="a day">February 3, 2020</data></p>', $canvas );
		$this->assertTrue( post_password_required( $GLOBALS['post'] ) );
	}

	public function test_shows_the_excerpts_of_posts_with_a_password() {
		self::factory()->post->create(
			array(
				'post_date'     => '2020-02-03 10:00:00',
				'post_password' => 'secret',
				'post_content'  => '<!-- wp:paragraph --><p></p><!-- /wp:paragraph --> <!-- wp:paragraph --><p>One two three</p><!-- /wp:paragraph -->',
				'post_excerpt'  => '',
			)
		);
		$canvas = $this->get_canvas(
			'<!-- wp:query {"query":{"perPage":1,"postType":"post","order":"asc","orderBy":"date"}} --><div class="wp-block-query"><!-- wp:post-template -->' .
			'<!-- wp:post-excerpt {"excerptLength":2} /-->' .
			'<!-- /wp:post-template --></div><!-- /wp:query -->'
		);

		$this->assertStringContainsString( '<p class="wp-block-post-excerpt__excerpt">One two…</p>', $canvas );
	}

	public function test_shows_the_message_for_a_query_without_posts() {
		$canvas = $this->get_canvas( '<!-- wp:query {"query":{"postType":"page"}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /--><!-- /wp:post-template --></div><!-- /wp:query -->' );

		$this->assertMatchesRegularExpression( '#<p data-block="" data-type="core/post-template"[^>]*> No results found\.</p>#', $canvas );
	}

	public function test_ends_in_front_of_a_query_that_the_user_cannot_ask_for() {
		$query = '<!-- wp:query {"query":{"postType":"page"}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /--><!-- /wp:post-template --></div><!-- /wp:query -->';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );

		$this->assertStringContainsString( ' data-wp-canvas="start"', $this->get_canvas( $query ) );
	}

	public function test_shows_live_values_of_core() {
		$canvas = $this->get_canvas( '<!-- wp:paragraph --><p>Written on <data class="wp-bit" value="core/post-data" data-field="date">a day</data></p><!-- /wp:paragraph -->', array( 'post_date' => '2020-02-03 10:00:00' ) );

		$this->assertStringContainsString( 'Written on <data class="wp-bit" data-rich-text-inner-html="a day">February 3, 2020</data></p>', $canvas );
	}

	public function test_shows_live_values_in_other_blocks_once() {
		$canvas = $this->get_canvas( '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p>On <data class="wp-bit" value="core/post-data" data-field="date">a day</data></p><!-- /wp:paragraph --></div><!-- /wp:group -->', array( 'post_date' => '2020-02-03 10:00:00' ) );

		$this->assertStringContainsString( '>On <data class="wp-bit" data-rich-text-inner-html="a day">February 3, 2020</data></p>', $canvas );
	}

	public function test_shows_the_saved_text_of_a_live_value_without_a_source() {
		$canvas = $this->get_canvas( '<!-- wp:paragraph --><p>Call <data class="wp-bit" value="core/missing">Ana</data></p><!-- /wp:paragraph -->' );

		$this->assertStringContainsString( '>Call <data class="wp-bit">Ana</data></p>', $canvas );
	}

	public function test_shows_a_shortcode_without_running_it() {
		$runs = new MockAction();
		add_shortcode( 'cart', array( $runs, 'filter' ) );
		$canvas = $this->get_canvas( '<!-- wp:shortcode -->[cart]<!-- /wp:shortcode -->' );
		remove_shortcode( 'cart' );

		$this->assertSame( 0, $runs->get_call_count() );
		$this->assertStringContainsString( '>[cart]</textarea>', $canvas );
	}

	public function test_shows_social_links_as_buttons() {
		$canvas = $this->get_canvas( '<!-- wp:social-links --><ul class="wp-block-social-links"><!-- wp:social-link {"url":"https://example.org","service":"mastodon"} /--><!-- wp:social-link {"service":"bluesky"} /--></ul><!-- /wp:social-links -->' );

		$this->assertMatchesRegularExpression( '#<li class="wp-social-link [^"]*wp-social-link-mastodon[^"]*"[^>]*><button [^>]*data-type="core/social-link"#', $canvas );
		$this->assertMatchesRegularExpression( '#wp-social-link-bluesky[^"]* wp-social-link__is-incomplete#', $canvas );
	}

	public function test_blocks_look_like_on_the_site_after_it() {
		$callback = WP_Block_Type_Registry::get_instance()->get_registered( 'core/post-title' )->render_callback;
		$screen   = get_current_screen();
		$this->get_canvas( '<!-- wp:query --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /--><!-- /wp:post-template --></div><!-- /wp:query -->' );

		$this->assertSame( $callback, WP_Block_Type_Registry::get_instance()->get_registered( 'core/post-title' )->render_callback );
		$this->assertSame( $screen, get_current_screen() );
	}

	public function test_plugins_can_add_their_blocks() {
		register_block_type( 'acme/box', array( 'render_callback' => static fn() => '<div>Box</div>' ) );
		add_filter( 'editor_canvas_block_types', static fn( $block_types ) => array( ...$block_types, 'acme/box' ) );
		$canvas = $this->get_canvas( '<!-- wp:acme/box /-->' );
		unregister_block_type( 'acme/box' );

		$this->assertStringContainsString( '<div class="block-editor-block-list__block wp-block wp-block-acme-box" data-block="" data-type="acme/box">Box</div>', $canvas );
	}

	public function test_has_the_styles_of_plugins_that_the_editor_copies() {
		add_action(
			'enqueue_block_editor_assets',
			static function () {
				foreach ( array(
					'acme-canvas'  => '.wp-block { color: red; }',
					'acme-sidebar' => '.acme-sidebar { color: red; }',
				) as $handle => $css ) {
					wp_enqueue_style( $handle, 'https://cdn.example.org/style.css' );
					wp_add_inline_style( $handle, $css );
				}
			}
		);
		$canvas = $this->get_canvas();

		$this->assertStringContainsString( 'acme-canvas-inline-css', $canvas );
		$this->assertStringNotContainsString( 'acme-sidebar', $canvas );
	}

	public function test_has_the_styles_and_filters_of_the_blocks() {
		$canvas = $this->get_canvas(
			'<!-- wp:paragraph {"style":{"elements":{"link":{"color":{"text":"#123456"}}}}} --><p class="has-link-color">Text</p><!-- /wp:paragraph -->' .
			'<!-- wp:image {"style":{"color":{"duotone":["#112233","#ddeeff"]}}} --><figure class="wp-block-image"><img src="https://example.org/a.jpg" alt=""/></figure><!-- /wp:image -->'
		);

		$this->assertMatchesRegularExpression( '/a[^{]*\{\s*color:\s?#123456/', $canvas );
		$this->assertMatchesRegularExpression( '/filter:\s?url\(#(wp-duotone-112233-ddeeff[^)]*)\).*<filter id="\1"/s', $canvas );
	}

	public function test_only_aligns_blocks_where_the_editor_does() {
		$group = '<!-- wp:group {"align":"full","layout":{"type":"%s"}} --><div class="wp-block-group alignfull">%s</div><!-- /wp:group -->';
		$inner = '<!-- wp:heading {"align":"wide"} --><h2 class="wp-block-heading alignwide">Hello</h2><!-- /wp:heading -->';

		$canvas = $this->get_canvas( sprintf( $group, 'constrained', $inner ) );
		$this->assertStringContainsString( 'wp-block-group alignfull', $canvas );
		$this->assertStringContainsString( 'wp-block-heading alignwide', $canvas );

		$canvas = $this->get_canvas( sprintf( $group, 'default', $inner ) );
		$this->assertStringContainsString( 'wp-block-group alignfull', $canvas );
		$this->assertStringNotContainsString( 'wp-block-heading alignwide', $canvas );
	}

	public function test_has_the_width_and_classes_from_the_template_of_the_post() {
		// Themes keep their templates in patterns, so that their text can be translated.
		register_block_pattern(
			'acme/template',
			array(
				'title'   => 'Template',
				'content' => '<!-- wp:post-content {"align":"wide","className":"is-style-acme acme-content","layout":{"type":"constrained","contentSize":"321px"}} /-->',
			)
		);
		$template_id = self::factory()->post->create(
			array(
				'post_type'    => 'wp_template',
				'post_name'    => 'single-post',
				'post_content' => '<!-- wp:pattern {"slug":"acme/template"} /-->',
			)
		);
		wp_set_object_terms( $template_id, get_stylesheet(), 'wp_theme' );
		$canvas = $this->get_canvas();
		unregister_block_pattern( 'acme/template' );

		$this->assertStringContainsString( 'is-layout-constrained wp-block-post-content-is-layout-constrained alignwide', $canvas );
		$this->assertStringContainsString( 'max-width:321px', str_replace( ': ', ':', $canvas ) );
		$this->assertStringContainsString( ' acme-content ', $canvas );
		$this->assertStringNotContainsString( 'is-style-acme', $canvas );
	}

	public function test_aligns_blocks_in_classic_themes_with_an_element_around_them() {
		switch_theme( 'twentytwentyone' );
		add_theme_support( 'align-wide' );
		$canvas = $this->get_canvas( '<!-- wp:group {"align":"wide"} --><div class="wp-block-group alignwide"><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --></div><!-- /wp:group -->' );

		$this->assertMatchesRegularExpression( '/<div class="wp-block" data-align="wide"><div [^>]*class="block-editor-block-list__block wp-block-group"><div class="wp-block-group__inner-container/', $canvas );
	}

	/**
	 * @covers ::_wp_send_editor_canvas
	 */
	public function test_is_only_for_people_who_can_edit_the_post() {
		$post_id = self::factory()->post->create( array( 'post_author' => self::$editor_id ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );

		$this->expectException( 'WPDieException' );
		do_action( 'post_action_canvas', $post_id );
	}

	public function test_changes_nothing() {
		$post = self::factory()->post->create_and_get( array( 'post_content' => '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' ) );
		update_post_meta( $post->ID, '_edit_lock', '1:1' );
		$meta = get_post_meta( $post->ID );

		global $wpdb;
		$queries = array();
		add_filter(
			'query',
			static function ( $query ) use ( &$queries, $wpdb ) {
				if ( preg_match( "/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b.*($wpdb->posts|$wpdb->postmeta)\b/is", $query ) ) {
					$queries[] = $query;
				}
				return $query;
			}
		);
		$this->assertNotNull( wp_get_editor_canvas( $post ) );

		$this->assertSame( array(), $queries );
		$this->assertSame( $meta, get_post_meta( $post->ID ) );
	}
}
