<?php
/**
 * Tests how React components render blocks.
 *
 * @package WordPress
 * @subpackage React
 *
 * @group react
 * @group blocks
 *
 * @requires PHP 8.4
 */
class Tests_React_Blocks extends WP_UnitTestCase {

	private const FIXTURES = __DIR__ . '/../../../../gutenberg/test/integration/fixtures/blocks/';

	/** @var array<string, WP_Block_Type> */
	private array $types;

	public function set_up() {
		parent::set_up();
		$GLOBALS['wp_rest_server'] = null; // Makes a new one, with the routes of the app.
		$this->types               = array_map( static fn ( $type ) => clone $type, WP_Block_Type_Registry::get_instance()->get_all_registered() );
		wp_register_react_app( DIR_TESTDATA . '/react/blocks' );
		register_block_type( 'test/outer' );
		register_block_type(
			'test/text',
			array(
				'attributes' => array(
					'text'   => array( 'type' => 'string' ),
					'isSlow' => array( 'type' => 'boolean' ),
					'level'  => array(
						'type'  => 'integer',
						'label' => 'Level',
					),
				),
			)
		);
		register_block_type( 'test/client', array( 'supports' => array( 'color' => array( 'background' => true ) ) ) );
		register_block_type(
			'test/props',
			array(
				'attributes'   => array(
					'text'   => array(
						'type'     => 'rich-text',
						'source'   => 'rich-text',
						'selector' => 'p',
					),
					'level'  => array( 'type' => 'number' ),
					'object' => array( 'type' => 'object' ),
				),
				'supports'     => array(
					'anchor' => true,
					'layout' => true,
				),
				'uses_context' => array( 'postId' ),
			)
		);
		register_block_type( 'test/broken' );
		register_block_type(
			'test/query',
			array(
				'attributes' => array(
					'query'  => array(
						'type'    => 'object',
						'control' => 'query',
						'label'   => 'Posts',
					),
					'format' => array( 'type' => 'string' ),
					'icon'   => array( 'type' => 'string' ),
				),
			)
		);
	}

	public function tear_down() {
		foreach ( array( 'outer', 'client', 'props', 'text', 'query', 'broken' ) as $name ) {
			unregister_block_type( "test/$name" );
		}
		foreach ( $this->types as $name => $type ) {
			unregister_block_type( $name );
			register_block_type( $type );
		}
		parent::tear_down();
	}

	/** Returns what `test/props` got. */
	private function get_props( string $html ): array {
		$this->assertSame( 1, preg_match( '~<pre>(.*?)</pre>~s', $html, $matches ), $html );
		return json_decode( html_entity_decode( $matches[1], ENT_QUOTES | ENT_HTML5 ), true );
	}

	/** Makes HTML comparable: attributes have no order, and generated ids are different each time. */
	private static function normalize( string $html ): string {
		$document = Dom\HTMLDocument::createEmpty();
		$root     = $document->createElement( 'div' );
		$root->innerHTML = preg_replace( '/<!--.*?-->/s', '', $html );
		$write           = static function ( $parent_node, $write ): string {
			$result = '';
			foreach ( $parent_node->childNodes as $node ) {
				if ( ! $node instanceof Dom\Element ) {
					// Components get blocks without the space between them.
					$text    = preg_replace( '/\s+/', ' ', $node->data );
					$result .= 'main' === $parent_node->localName ? trim( $text ) : $text;
					continue;
				}
				$attributes = array();
				foreach ( $node->attributes as $attribute ) {
					$value = 'style' === $attribute->name ? rtrim( preg_replace( '/\s*([:;,])\s*/', '$1', $attribute->value ), ';' ) : $attribute->value;

					$attributes[] = strtolower( $attribute->name ) . '="' . preg_replace( '/[0-9a-f]{8,}|\d+/', '#', $value ) . '"';
				}
				sort( $attributes );
				$result .= "\n<$node->localName " . implode( ' ', $attributes ) . '>' . $write( $node, $write ) . "</$node->localName>";
			}
			return $result;
		};
		return trim( $write( $root, $write ) );
	}

	/**
	 * All blocks of WordPress can be in a component, and stay the same.
	 *
	 * @dataProvider data_core_blocks
	 */
	public function test_core_blocks_stay_the_same_in_a_component( string $content ) {
		$GLOBALS['post'] = self::factory()->post->create_and_get();
		if ( preg_match( '/wp:(avatar|post-navigation-link|site-logo)/', $content ) && ! function_exists( 'wp_get_block_supports_classes_and_styles' ) ) {
			$this->markTestSkipped( 'This block does not work yet.' );
		}
		do_blocks( $content ); // The second navigation on a page has another label.
		$expected        = convert_smilies( wptexturize( do_blocks( $content ) ) );
		$actual          = do_blocks( "<!-- wp:test/outer -->$content<!-- /wp:test/outer -->" );
		$this->assertStringNotContainsString( 'wp-react-block', $actual );
		$this->assertSame( self::normalize( "<main>$expected</main>" ), self::normalize( $actual ) );
	}

	public function data_core_blocks(): array {
		$data = array();
		foreach ( glob( self::FIXTURES . '*.serialized.html' ) as $file ) {
			$name = basename( $file, '.serialized.html' );
			$html = file_get_contents( $file );
			// Some are not blocks, some ask other servers, and an accordion item needs an accordion.
			if ( str_starts_with( $html, '<!-- wp:' ) && ! preg_match( '/^core__(rss|embed|accordion-item)/', $name ) ) {
				$data[ $name ] = array( $html );
			}
		}
		return $data;
	}

	/**
	 * Components get the attributes that PHP otherwise does not know, because they are only in the HTML.
	 *
	 * @dataProvider data_attributes
	 */
	public function test_reads_attributes_like_the_editor( string $content, array $expected ) {
		$block  = parse_blocks( $content )[0];
		$schema = array_filter( WP_Block_Type_Registry::get_instance()->get_registered( $block['blockName'] )->attributes, static fn ( $attribute ) => isset( $attribute['source'] ) );
		$actual = WordPress\React\Html::attributes( WordPress\React\Blocks::saved_html( $block ), $schema, static fn ( $html ) => $html );

		// The editor removes spaces that have no effect.
		$clean = static function ( $value ) use ( &$clean ) {
			return is_array( $value ) ? array_map( $clean, $value ) : ( is_string( $value ) ? trim( preg_replace( '/\s+/', ' ', $value ) ) : $value );
		};
		$expected = array_intersect_key( $expected, $schema );
		$this->assertSame( array(), array_diff_key( $actual, $expected ) );
		foreach ( $expected as $name => $value ) {
			$this->assertEquals( $clean( $value ), $clean( $actual[ $name ] ?? $schema[ $name ]['default'] ?? null ), $name );
		}
	}

	public function data_attributes(): array {
		$data = array();
		foreach ( glob( self::FIXTURES . '*.serialized.html' ) as $file ) {
			$name   = basename( $file, '.serialized.html' );
			$blocks = json_decode( file_get_contents( self::FIXTURES . "$name.json" ), true );
			$html   = file_get_contents( $file );
			$type   = WP_Block_Type_Registry::get_instance()->get_registered( $blocks[0]['name'] ?? null );
			if ( str_starts_with( $html, '<!-- wp:' ) && ! preg_match( '/deprecated|missing|freeform/', $name ) && array_column( $type->attributes ?? array(), 'source' ) ) {
				$data[ $name ] = array( $html, $blocks[0]['attributes'] );
			}
		}
		return $data;
	}

	public function test_reads_raw_attributes_without_changes() {
		$read = static fn ( $content ) => WordPress\React\Html::attributes( WordPress\React\Blocks::saved_html( parse_blocks( $content )[0] ), array( 'raw' => array( 'source' => 'raw' ) ), static fn ( $html ) => $html )['raw'];
		$this->assertSame( '<br/><P>A & b', $read( '<!-- wp:html --><br/><P>A & b<!-- /wp:html -->' ) );

		$slot = '<!-- wp:slot {"name":"Cards"} --><!-- wp:paragraph --><p>Two</p><!-- /wp:paragraph --><!-- /wp:slot -->';
		$this->assertSame( $slot, $read( "<!-- wp:block {\"ref\":1} -->$slot<!-- /wp:block -->" ), 'The blocks in a synced pattern are the source of an attribute.' );
	}

	public function test_component_gets_what_it_needs() {
		$post  = self::factory()->post->create( array( 'post_title' => 'Current' ) );
		$props = $this->get_props(
			do_blocks(
				'<!-- wp:query {"query":{"postType":"post","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template -->' .
				'<!-- wp:test/props {"level":2,"object":{},"className":"extra"} --><div id="there"><p>A <em>word</em>...</p><!-- wp:test/client {"backgroundColor":"red"} /--><!-- wp:paragraph {"secret":1} --><p>x</p><!-- /wp:paragraph --></div><!-- /wp:test/props -->' .
				'<!-- /wp:post-template --></div><!-- /wp:query -->'
			)
		);
		$this->assertSame( 'A <em>word</em>&#8230;', $props['attributes']['text'] );
		$this->assertSame( 2, $props['attributes']['level'] );
		$this->assertSame( 'there', $props['blockProps']['id'] );
		$this->assertStringContainsString( 'wp-block-test-props', $props['blockProps']['className'] );
		$this->assertStringContainsString( 'extra', $props['blockProps']['className'] );
		$this->assertStringContainsString( 'is-layout-flow', $props['blockProps']['className'], 'Filters change what the component gets.' );
		$this->assertSame( $post, $props['context']['postId'] );
		$this->assertSame( 'Current', $props['title'], 'The component runs after the loop, but for the post in it.' );
		$this->assertSame(
			array(
				array(
					'name'       => 'test/client',
					'attributes' => array( 'backgroundColor' => 'red' ),
				),
				array( 'name' => 'core/paragraph' ),
			),
			$props['innerBlocks'],
			'The attributes of blocks without a component are not public.'
		);
	}

	public function test_components_in_a_loop_are_about_their_post() {
		self::factory()->post->create( array( 'post_title' => 'Alpha' ) );
		self::factory()->post->create( array( 'post_title' => 'Beta' ) );
		$loop = '<!-- wp:query {"query":{"postType":"post","inherit":false,"orderBy":"title","order":"asc"}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:test/props /--><!-- /wp:post-template --></div><!-- /wp:query -->';
		foreach ( array( $loop, "<!-- wp:test/outer -->$loop<!-- /wp:test/outer -->" ) as $content ) {
			$this->assertSame( 2, preg_match_all( '/"title":"(\w+)"/', html_entity_decode( do_blocks( $content ) ), $titles ) );
			$this->assertSame( array( 'Alpha', 'Beta' ), $titles[1] );
		}
	}

	public function test_bound_attributes_replace_the_html() {
		register_block_bindings_source(
			'test/source',
			array(
				'label'              => 'Test',
				'get_value_callback' => static fn () => 'Bound',
			)
		);
		$supported = static fn ( $attributes ) => array( ...$attributes, 'text' );
		add_filter( 'block_bindings_supported_attributes_test/props', $supported );
		$props = $this->get_props( do_blocks( '<!-- wp:test/props {"metadata":{"bindings":{"text":{"source":"test/source"}}}} --><p>Saved</p><!-- /wp:test/props -->' ) );
		unregister_block_bindings_source( 'test/source' );
		$this->assertSame( 'Bound', $props['attributes']['text'] );
	}

	public function test_nested_components_are_one_tree() {
		$button = '<!-- wp:test/client --><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --><!-- /wp:test/client -->';
		$html   = do_blocks( "<!-- wp:test/client --><!-- wp:group --><div class=\"wp-block-group\">$button</div><!-- /wp:group --><!-- /wp:test/client -->" );
		$this->assertSame( 1, preg_match_all( '/<!--wp-react:/', $html ) );
		$this->assertMatchesRegularExpression( '~^<!--wp-react:(r\d+-)--><button class="wp-block-test-client"><div class="wp-block-group">.*<button class="wp-block-test-client"><p class="wp-block-paragraph">Text</p></button></div></div></button><!--/&--><!--/wp-react:\1-->$~', $html );
		$this->assertTrue( wp_script_is( 'wp-react-server' ) );
	}

	/**
	 * WordPress adds `srcset` and `loading` to images later, so React must not load another file before.
	 */
	public function test_images_do_not_load_too_early() {
		$image = WordPress\React\h( 'img', array( 'src' => 'https://example.org/wall.jpg' ) );
		WordPress\React\Page::island( WordPress\React\h( WordPress\React\client( 'test/blocks/client', 'Button' ), array( 'blockProps' => array() ), $image ), array() );
		$output = get_echo( array( WordPress\React\Page::class, 'print_footer' ) );
		$this->assertStringContainsString( 'https://example.org/wall.jpg', $output );
		$this->assertStringNotContainsString( 'rel="preload"', $output );
		$this->assertStringNotContainsString( ':HL[', $output );
	}

	public function test_errors_of_client_components_show_the_fallback() {
		// The button needs `blockProps`.
		$button = WordPress\React\h( WordPress\React\client( 'test/blocks/client', 'Button' ) );
		$log    = ini_set( 'error_log', '/dev/null' );
		$html   = WordPress\React\Page::island( WordPress\React\suspense( 'Fallback', $button ), array() );
		ini_set( 'error_log', $log );
		$this->assertStringContainsString( 'Fallback', $html );
	}

	public function test_primitives_know_their_block() {
		$inner = static fn ( $text ) => "<!-- wp:group --><div class=\"wp-block-group\"><!-- wp:test/text {\"text\":\"$text\"} /--></div><!-- /wp:group -->";
		$html  = do_blocks( '<!-- wp:test/text {"text":"Outer"} -->' . $inner( 'First' ) . $inner( 'Second' ) . '<!-- /wp:test/text -->' );
		preg_match_all( '~<b>(\w+)</b>~', $html, $texts );
		$this->assertSame( array( 'Outer', 'First', 'First', 'Second', 'Second', 'Outer' ), $texts[1] );

		// One component waits, and then returns another block that waits.
		$html = do_blocks( '<!-- wp:test/text {"text":"Outer","isSlow":true} --><!-- wp:test/text {"text":"Inner","isSlow":true} /--><!-- /wp:test/text -->' );
		$this->assertStringContainsString( '<b>Inner</b>', $html );
	}

	/**
	 * The editor gets the component of a block, unless the build leaves it to someone else.
	 */
	public function test_components_for_the_editor() {
		$registry = WP_Block_Type_Registry::get_instance();
		$type     = $registry->get_registered( 'test/text' );
		$this->assertSame( array( 'react-test-blocks-editor' ), $type->editor_script_handles );
		$this->assertSame( array( 'react', 'wp-block-editor' ), wp_scripts()->registered['react-test-blocks-editor']->deps );
		$this->assertSame( array(), $registry->get_registered( 'test/client' )->editor_script_handles );
		$this->assertNotContains( 'react-test-blocks-editor', $registry->get_registered( 'core/details' )->editor_script_handles );

		// Attributes with a label have a control in the sidebar.
		$this->assertTrue( $type->attributes['level']['autoGenerateControl'] );
		$this->assertArrayNotHasKey( 'autoGenerateControl', $type->attributes['text'] );
		// `controls.jsx` has the ones with a name.
		$this->assertArrayNotHasKey( 'autoGenerateControl', $registry->get_registered( 'test/query' )->attributes['query'] );

		do_blocks( '<!-- wp:test/text {"text":"Text"} /-->' );
		$this->assertFalse( wp_script_is( 'react-test-blocks-editor' ), 'The site does not load it.' );
	}

	/** Asks for a component like `php.jsx` does. */
	private function render_for_editor( array $body, int $post = 0 ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/wp-react/v1/render' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_query_params( array( 'post' => $post ) );
		$request->set_body(
			wp_json_encode(
				$body + array(
					'component' => 'test/blocks/list#List',
					'props'     => new stdClass(),
					'nodes'     => new stdClass(),
				)
			)
		);
		return rest_do_request( $request );
	}

	public function test_php_renders_components_for_the_editor() {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$post   = self::factory()->post->create(
			array(
				'post_author' => $author,
				'post_title'  => 'Goats',
			)
		);
		wp_set_current_user( $author );

		// Elements stay in the browser, and PHP returns their slots.
		$nodes = array(
			'children' => array(
				array(
					'slot' => 'children/a',
					'key'  => 'a',
				),
				'Text',
			),
		);
		$rows  = $this->render_for_editor( array( 'nodes' => $nodes ), $post )->get_data()['rows'];
		$this->assertMatchesRegularExpression( '~^(\w+):I\["wp-react/slot",\["wp-react/slot","wp-react/slot"\],"Slot"\]$~m', $rows );
		$this->assertStringContainsString( '["$","ul",null,{"title":"Goats","children":[[["$","$L1","a",{"id":"children/a"}],"Text"],null]}]', $rows );
	}

	public function test_only_editors_can_ask_for_components() {
		$post = self::factory()->post->create();
		$this->assertSame( 401, $this->render_for_editor( array() )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->render_for_editor( array() )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertSame( 200, $this->render_for_editor( array() )->get_status() );
		$this->assertSame( 403, $this->render_for_editor( array(), $post )->get_status(), 'The post is of someone else.' );
		$this->assertSame( 400, $this->render_for_editor( array( 'component' => 'text' ) )->get_status(), 'The editor does not use this component.' );
	}

	public function test_errors_of_components_for_the_editor() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$log = ini_set( 'error_log', '/dev/null' );
		foreach ( array( 'fails', 'text' ) as $prop ) {
			$response = $this->render_for_editor( array( 'props' => array( $prop => true ) ) );
			$this->assertSame( 500, $response->get_status() );
			$this->assertSame( 'react_render_failed', $response->get_data()['code'] );
		}
		ini_set( 'error_log', $log );
	}

	/** Renders `test/query`, with the titles of posts in it. */
	private function render_query( array $attributes, string $content = '' ): string {
		return do_blocks( '<!-- wp:test/query ' . wp_json_encode( $attributes ) . " -->$content<!-- /wp:test/query -->" );
	}

	public function test_queries_render_the_inner_blocks_for_each_post() {
		$current = self::factory()->post->create( array( 'post_title' => 'Current' ) );
		$posts   = array();
		foreach ( array( 'Goats &amp; walls', 'Ravens' ) as $index => $title ) {
			$posts[] = self::factory()->post->create(
				array(
					'post_title' => $title,
					'post_type'  => 'page',
					'post_date'  => "2026-03-1$index 10:00:00",
				)
			);
		}
		$query = array(
			'postType' => 'page',
			'order'    => 'asc',
			'orderBy'  => 'title',
		);
		$this->go_to( get_permalink( $current ) );
		the_post();
		$html = $this->render_query( array( 'query' => $query ), '<!-- wp:post-title /--><!-- wp:test/text {"text":"Text"} /-->' );
		$this->assertStringContainsString( '<li title="Goats &amp; walls">', $html );
		$this->assertMatchesRegularExpression( '~<h2[^>]*>Goats &amp; walls</h2>.*<b>Text</b>.*<h2[^>]*>Ravens</h2>.*<b>Text</b>~s', $html );
		$this->assertSame( $current, get_the_ID(), 'The page is still about its own post.' );

		$this->assertSame( 1, substr_count( $this->render_query( array( 'query' => array( 'perPage' => 1 ) + $query ) ), '<li' ) );
		$this->assertSame( 1, substr_count( $this->render_query( array( 'query' => array( 'exclude' => array( $posts[0] ) ) + $query ) ), '<li' ) );
	}

	/** Everyone who can edit posts can ask for any query. */
	public function test_queries_only_find_what_everyone_may_see() {
		register_post_type( 'secret', array( 'public' => false ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		foreach ( array( 'draft', 'private', 'trash' ) as $status ) {
			self::factory()->post->create( array( 'post_status' => $status ) );
		}
		self::factory()->post->create( array( 'post_type' => 'secret' ) );
		foreach ( array( array(), array( 'postType' => 'secret' ), array( 'postType' => 'any' ), array( 'post_status' => 'any' ), array( 'status' => 'private' ) ) as $query ) {
			$this->assertStringNotContainsString( '<li', $this->render_query( array( 'query' => (object) $query ) ), wp_json_encode( $query ) );
		}
		_unregister_post_type( 'secret' );
	}

	public function test_dates_are_in_the_format_and_time_zone_of_the_site() {
		update_option( 'timezone_string', 'Europe/Berlin' );
		update_option( 'date_format', 'j. F Y' );
		self::factory()->post->create( array( 'post_date' => '2026-03-01 00:30:00' ) );
		$this->assertStringContainsString( '<time>1. March 2026</time>', $this->render_query( array( 'query' => new stdClass() ) ) );
		$this->assertStringContainsString( '<time>2026-03-01T00:30:00+01:00</time>', $this->render_query( array( 'query' => new stdClass(), 'format' => 'c' ) ) );
		$this->assertSame( '', WordPress\React\Api\ReactServer::formatDate( null, 'no date' ) );
		$this->assertSame( '', WordPress\React\Api\ReactServer::formatDate( null, null ) );
	}

	public function test_icons_are_from_the_icon_library() {
		self::factory()->post->create();
		$this->assertStringContainsString( '<svg', $this->render_query( array( 'query' => new stdClass(), 'icon' => 'core/bell' ) ) );
		$this->assertStringContainsString( '<i></i>', $this->render_query( array( 'query' => new stdClass(), 'icon' => 'core/no-such-icon' ) ) );
		$this->assertStringContainsString( '<i></i>', $this->render_query( array( 'query' => new stdClass(), 'icon' => '<svg onload=alert(1)>' ) ) );
	}

	/** The browser cannot ask the library, so it gets the icons that are in the attributes. */
	public function test_components_in_the_browser_get_their_icons() {
		$icons = static fn ( string $attributes ) => do_blocks( "<!-- wp:test/outer --><!-- wp:test/client $attributes /--><!-- /wp:test/outer -->" ) . get_echo( array( WordPress\React\Page::class, 'print_footer' ) );
		$this->assertStringContainsString( 'core/bell', $icons( '{"items":[{"icon":"core/bell"}]}' ) );
		$this->assertStringContainsString( '\\u003Csvg', $icons( '{"items":[{"icon":"core/bell"}]}' ) );
		$this->assertStringNotContainsString( 'svg', $icons( '{"items":[{"icon":"core/no-such-icon"}]}' ) );
	}

	/** Blocks such as the button have their color and more on an element inside of them. */
	public function test_supports_can_be_for_an_element_inside() {
		$type           = WP_Block_Type_Registry::get_instance()->get_registered( 'test/props' );
		$original       = $type->supports;
		$type->supports = array(
			'color'     => array( 'background' => true, '__experimentalSkipSerialization' => true ),
			'spacing'   => array( 'padding' => true, 'margin' => true, '__experimentalSkipSerialization' => array( 'padding' ) ),
			'layout'    => array( '__experimentalSkipSerialization' => true ),
			'className' => true,
		);

		$html           = do_blocks( '<!-- wp:test/props {"className":"mine","backgroundColor":"black","style":{"spacing":{"padding":{"top":"1px"},"margin":{"top":"2px"}}}} /-->' );
		$type->supports = $original;
		$props          = $this->get_props( $html );
		$this->assertSame( array( 'marginTop' => '2px' ), $props['blockProps']['style'] );
		$this->assertStringContainsString( 'mine', $props['blockProps']['className'] );
		$this->assertStringNotContainsString( 'is-layout-flow', $props['blockProps']['className'] );
		$this->assertStringNotContainsString( 'has-background', $props['blockProps']['className'] );
		$this->assertSame( array( 'paddingTop' => '1px' ), $props['innerProps']['style'] );
		$this->assertStringContainsString( 'has-black-background-color', $props['innerProps']['className'] );
		$this->assertStringContainsString( 'is-layout-flow', $props['innerProps']['className'] );
		$this->assertStringNotContainsString( 'mine', $props['innerProps']['className'] );
	}

	/** One broken component must not take the page with it. */
	public function test_errors_of_a_block_leave_the_rest_of_the_page() {
		$log  = ini_set( 'error_log', '/dev/null' );
		$html = do_blocks( '<!-- wp:paragraph --><p>Before</p><!-- /wp:paragraph --><!-- wp:test/broken /--><!-- wp:paragraph --><p>After</p><!-- /wp:paragraph -->' );
		ini_set( 'error_log', $log );
		$this->assertMatchesRegularExpression( '~Before.*After~s', $html );
		$this->assertSame( WP_DEBUG && WP_DEBUG_DISPLAY, str_contains( $html, 'test/broken: Secret' ) );
	}

	public function test_filters_see_the_block() {
		$wrap = static fn ( $html, $block ) => 'test/client' === $block['blockName'] ? "<section onclick=\"a()\">$html</section>" : $html;
		add_filter( 'render_block', $wrap, 10, 2 );
		$html = do_blocks( '<!-- wp:test/client /-->' );
		remove_filter( 'render_block', $wrap );
		$this->assertStringContainsString( '<section><button class="wp-block-test-client"></button></section>', $html );

		add_filter( 'render_block_test/client', '__return_empty_string' );
		$html = do_blocks( '<!-- wp:test/client /-->' );
		remove_filter( 'render_block_test/client', '__return_empty_string' );
		$this->assertSame( '', $html );

		$slots = implode( '', array_map( static fn ( $id ) => "<wp-react-block data-wp-react=\"$id\"></wp-react-block>", range( 1, 2000 ) ) );
		$html  = do_blocks( "<!-- wp:test/outer --><!-- wp:html -->$slots<!-- /wp:html --><!-- /wp:test/outer -->" );
		$this->assertSame( '<main></main>', $html, 'Content cannot refer to slots.' );
	}

	public function test_shortcodes_and_apps_in_blocks() {
		add_shortcode( 'react_test', static fn () => '<b>Shortcode</b>' );
		wp_register_react_app( DIR_TESTDATA . '/react/app' );
		add_shortcode( 'react_app', static fn () => wp_render_react_app( 'test/app', array( 'text' => 'App' ) ) );
		$content = '<!-- wp:test/client --><!-- wp:paragraph --><p>[react_test]</p><!-- /wp:paragraph --><!-- wp:shortcode -->[react_app]<!-- /wp:shortcode --><!-- /wp:test/client -->';
		$html    = apply_filters( 'the_content', $content );
		$this->assertStringContainsString( '<b>Shortcode</b>', $html );
		$this->assertStringContainsString( '<section><p>App</p></section>', $html );
		$this->assertSame( 1, preg_match_all( '/<!--wp-react:/', $html ), 'The app is in the tree of the block.' );
		$this->assertStringContainsString( '[react_test]', html_entity_decode( do_blocks( $content ) ), 'Only the content of posts has shortcodes.' );
		remove_shortcode( 'react_test' );
		remove_shortcode( 'react_app' );
	}

	public function test_excerpts_have_the_text_of_components() {
		$post = self::factory()->post->create(
			array(
				'post_excerpt' => '',
				'post_content' => '<!-- wp:details --><details class="wp-block-details"><summary>Question</summary><!-- wp:paragraph --><p>Answer</p><!-- /wp:paragraph --></details><!-- /wp:details --><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->',
			)
		);
		add_filter( 'excerpt_allowed_blocks', $allow = static fn ( $blocks ) => array( ...$blocks, 'core/details' ) );
		$html = do_blocks( sprintf( '<!-- wp:query {"query":{"postType":"post","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:test/client --><!-- wp:post-excerpt /--><!-- /wp:test/client --><!-- /wp:post-template --></div><!-- /wp:query -->' ) );
		remove_filter( 'excerpt_allowed_blocks', $allow );
		$this->assertStringContainsString( 'Question', $html );
		$this->assertStringContainsString( 'Text', $html );
	}

	public function test_static_html_where_no_script_runs() {
		$post = self::factory()->post->create( array( 'post_content' => '<!-- wp:test/client /-->' ) );
		$data = rest_do_request( "/wp/v2/posts/$post" )->get_data();
		$this->assertStringContainsString( '<button class="wp-block-test-client"></button>', $data['content']['rendered'] );
	}

	/**
	 * A component can take over any block, before or after it is registered.
	 */
	public function test_every_block_can_have_a_component() {
		$path = get_temp_dir() . 'react-all-blocks';
		wp_mkdir_p( $path );
		$names = array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() );
		copy( DIR_TESTDATA . '/react/blocks/server.php', "$path/server.php" );
		$app   = array(
			'name'    => 'test/all',
			'blocks'  => array_fill_keys( $names, 'props' ),
			'clients' => array(),
			'actions' => array(),
		) + require DIR_TESTDATA . '/react/blocks/index.php';
		file_put_contents( "$path/index.php", '<?php return ' . var_export( $app, true ) . ';' );
		wp_register_react_app( $path );
		$this->assertGreaterThan( 100, count( $names ) );
		foreach ( $names as $name ) {
			$props = $this->get_props( render_block( array( 'blockName' => $name, 'attrs' => array( 'className' => 'mine' ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$this->assertArrayHasKey( 'attributes', $props, $name );
		}
		unlink( "$path/index.php" );
		unlink( "$path/server.php" );
		rmdir( $path );
	}
}
