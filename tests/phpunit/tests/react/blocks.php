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
		$this->types = array_map( static fn ( $type ) => clone $type, WP_Block_Type_Registry::get_instance()->get_all_registered() );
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
	}

	public function tear_down() {
		foreach ( array( 'outer', 'client', 'props', 'text' ) as $name ) {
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
		$actual = WordPress\React\Html::attributes( $block['innerHTML'], $schema, static fn ( $html ) => $html );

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
		$this->assertMatchesRegularExpression( '~^<!--wp-react:(test-client-\d+-)--><button class="wp-block-test-client"><div class="wp-block-group">.*<button class="wp-block-test-client"><p class="wp-block-paragraph">Text</p></button></div></div></button><!--/&--><!--/wp-react:\1-->$~', $html );
		$this->assertTrue( wp_script_is( 'wp-react-server' ) );
	}

	/**
	 * WordPress adds `srcset` and `loading` to images later, so React must not load another file before.
	 */
	public function test_images_do_not_load_too_early() {
		$image = WordPress\React\h( 'img', array( 'src' => 'https://example.org/wall.jpg' ) );
		WordPress\React\Page::island( WordPress\React\h( WordPress\React\client( 'test/blocks/client', 'Button' ), array( 'blockProps' => array() ), $image ), 'test/blocks', array() );
		$output = get_echo( array( WordPress\React\Page::class, 'print_footer' ) );
		$this->assertStringContainsString( 'https://example.org/wall.jpg', $output );
		$this->assertStringNotContainsString( 'rel="preload"', $output );
		$this->assertStringNotContainsString( ':HL[', $output );
	}

	public function test_errors_of_client_components_show_the_fallback() {
		// The button needs `blockProps`.
		$button = WordPress\React\h( WordPress\React\client( 'test/blocks/client', 'Button' ) );
		$log    = ini_set( 'error_log', '/dev/null' );
		$html   = WordPress\React\Page::island( WordPress\React\suspense( 'Fallback', $button ), 'test/blocks', array() );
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

	/** Returns what the browser gets for the only component on the page. */
	private function get_island(): array {
		$footer = get_echo( array( 'WordPress\React\Page', 'print_footer' ) );
		$this->assertSame( 1, preg_match( '~id="wp-react-data" type="application/json">(.*?)</script>~s', $footer, $data ) );
		return array_values( json_decode( $data[1], true )['islands'] )[0];
	}

	public function test_react_knows_the_elements_of_the_interactivity_api() {
		$wrap = static fn ( $content ) => "<div data-wp-interactive=\"test\"><ul><li data-wp-key=\"a\">$content</li><li data-wp-key=\"b\">b</li></ul></div><div><i>plain</i><b data-wp-interactive=\"test\">d</b></div>";
		add_filter( 'render_block_core/group', $wrap );
		get_echo( array( 'WordPress\React\Page', 'print_footer' ) );
		$content = '<!-- wp:test/client --><!-- wp:group --><div class="wp-block-group"><!-- wp:test/client /--></div><!-- /wp:group --><!-- /wp:test/client -->';
		$html    = do_blocks( $content );
		$rows    = $this->get_island()['rows'];
		$this->assertStringContainsString( '<div data-wp-interactive="test"><ul><li data-wp-key="a">', $html );
		$this->assertStringContainsString( '<div><i>plain</i><b data-wp-interactive="test">d</b></div>', $html );
		$this->assertStringContainsString( ',[],"Interactive"]', $rows );
		$this->assertStringContainsString( ',[],"Slot"]', $rows );
		$this->assertStringContainsString( '"li",".b"', $rows, 'React uses the keys.' );
		$this->assertSame( 2, preg_match_all( '/"version":"(\w+)"/', $rows, $versions ) );

		do_blocks( $content );
		preg_match_all( '/"version":"(\w+)"/', $this->get_island()['rows'], $again );
		remove_filter( 'render_block_core/group', $wrap );
		$this->assertSame( $versions, $again, 'The same HTML does not start again.' );
	}

	public function test_interactive_blocks_do_not_need_react() {
		$accordion = '<!-- wp:accordion --><div role="group" class="wp-block-accordion"><!-- wp:accordion-item --><div class="wp-block-accordion-item"><!-- wp:accordion-heading --><h3 class="wp-block-accordion-heading"><button type="button" class="wp-block-accordion-heading__toggle"><span class="wp-block-accordion-heading__toggle-title">A</span></button></h3><!-- /wp:accordion-heading --><!-- wp:accordion-panel --><div role="region" class="wp-block-accordion-panel"></div><!-- /wp:accordion-panel --></div><!-- /wp:accordion-item --></div><!-- /wp:accordion -->';
		$html      = do_blocks( "<!-- wp:test/outer -->$accordion<!-- /wp:test/outer -->" );
		$this->assertStringContainsString( 'data-wp-interactive', $html );
		$this->assertStringNotContainsString( '<!--wp-react:', $html );
	}

	public function test_components_keep_the_client_navigation() {
		$get = static fn ( $name ) => WP_Block_Type_Registry::get_instance()->get_registered( $name )->supports['interactivity'];
		$this->assertSame( array( 'clientNavigation' => true ), $get( 'test/client' ) );
		unregister_block_type( 'test/client' );
		register_block_type( 'test/client', array( 'supports' => array( 'interactivity' => array( 'clientNavigation' => false ) ) ) );
		$this->assertSame( array( 'clientNavigation' => false ), $get( 'test/client' ) );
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
