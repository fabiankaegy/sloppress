<?php
/**
 * Tests how React components render blocks.
 *
 * @package WordPress
 * @subpackage React
 *
 * @group react
 * @group blocks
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
		register_block_type( 'test/head' );
		register_block_type( 'test/broken' );
		register_block_type( 'test/window' );
		register_block_type( 'test/card', array( 'supports' => array( 'layout' => true ) ) );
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
		foreach ( array( 'components', 'filters' ) as $name ) {
			( new ReflectionProperty( 'WordPress\React\Blocks', $name ) )->setValue( null, array() );
		}
		foreach ( array( 'outer', 'card', 'client', 'head', 'broken', 'window', 'props', 'query', 'text' ) as $name ) {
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
		$this->assertSame( 1, preg_match( '~<pre[^>]*>(.*?)</pre>~s', $html, $matches ), $html );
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
		$expected        = self::normalize( "<main>$expected</main>" );
		$this->assertSame( $expected, self::normalize( do_blocks( "<!-- wp:test/outer -->$content<!-- /wp:test/outer -->" ) ) );

		// With a client component, React renders everything.
		$actual = do_blocks( "<!-- wp:test/outer -->$content<!-- wp:test/client /--><!-- /wp:test/outer -->" );
		$this->assertStringContainsString( '<!--wp-react:', $actual );
		$this->assertStringNotContainsString( 'wp-react-', str_replace( 'wp-react-server', '', $actual ) );
		$this->assertSame( $expected, str_replace( "\n<button class=\"wp-block-test-client\"></button>", '', self::normalize( $actual ) ) );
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
		$html  = do_blocks(
			'<!-- wp:query {"query":{"postType":"post","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template -->' .
			'<!-- wp:test/props {"level":2,"object":{},"className":"extra"} --><div id="there"><p>A <em>word</em>...</p><!-- wp:test/client {"backgroundColor":"red"} /--><!-- wp:paragraph {"secret":1} --><p>x</p><!-- /wp:paragraph --></div><!-- /wp:test/props -->' .
			'<!-- /wp:post-template --></div><!-- /wp:query -->'
		);
		$props = $this->get_props( $html );
		$this->assertStringContainsString( '<pre class="is-layout-flow wp-block-test-props-is-layout-flow">', $html, 'Filters change the HTML of the component.' );
		$this->assertSame( 'A <em>word</em>&#8230;', $props['attributes']['text'] );
		$this->assertSame( 2, $props['attributes']['level'] );
		$this->assertSame( 'there', $props['blockProps']['id'] );
		$this->assertStringContainsString( 'wp-block-test-props', $props['blockProps']['className'] );
		$this->assertStringContainsString( 'extra', $props['blockProps']['className'] );
		$this->assertSame( $post, $props['context']['postId'] );
		$this->assertSame( 'Current', $props['title'], 'The component is about the post in the loop.' );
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
		$this->assertMatchesRegularExpression( '~^<!--wp-react:(test-client-\d+-)--><button class="wp-block-test-client"><div class="wp-block-group">.*<!--(react-block:\1\d+)--><!--\$--><button class="wp-block-test-client"><p class="wp-block-paragraph">Text</p></button><!--/\$--><!--/\2--></div></div></button><!--/&--><!--/wp-react:\1-->$~', $html );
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

	public function test_changes_keep_attributes_that_the_block_does_not_know() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$content = '<!-- wp:test/text {"text":"Now","headline":"Before","level":"big"} /-->';
		$post_id = wp_insert_post( wp_slash( array( 'post_content' => $content ) ) );
		$this->assertSame( $content, get_post( $post_id )->post_content );

		$request = new WP_REST_Request( 'POST', "/wp/v2/posts/{$post_id}" );
		$request->set_body_params( array( 'content' => $content . "\n\n" . $content ) );
		$this->assertSame( $content . "\n\n" . $content, rest_do_request( $request )->get_data()['content']['raw'] );

		// Agents can only change other blocks of the post.
		$paragraph = "<!-- wp:paragraph -->\n<p>One</p>\n<!-- /wp:paragraph -->\n\n";
		$edit      = array(
			'action'     => 'update',
			'ref'        => WP_Block_Markup::read( $paragraph . $content )[0]['ref'],
			'attributes' => array( 'content' => 'Two' ),
		);
		$this->assertSame( str_replace( 'One', 'Two', $paragraph ) . $content, WP_Block_Markup::edit( $paragraph . $content, array( $edit ) ) );
	}

	/** Has what the build writes: which primitive edits an attribute. */
	private function register_story(): void {
		unregister_block_type( 'test/text' );
		register_block_type(
			'test/text',
			array(
				'title'      => 'Story',
				'attributes' => array(
					'text'  => array(
						'type'      => 'string',
						'primitive' => 'RichText',
						'role'      => 'content',
					),
					'size'  => array(
						'type'    => 'string',
						'enum'    => array( 'line', 'small' ),
						'default' => 'line',
						'label'   => 'Size',
					),
					'more'  => array(
						'type'           => 'string',
						'primitive'      => 'RichText',
						'allowedFormats' => array( 'core/bold' ),
					),
					'photo' => array(
						'type'      => 'object',
						'primitive' => 'Image',
					),
					'link'  => array(
						'type'      => 'object',
						'primitive' => 'Link',
					),
					'items' => array(
						'type'      => 'array',
						'primitive' => 'Repeat',
						'items'     => array(
							'type'       => 'object',
							'properties' => array(
								'size'  => array(
									'type' => 'integer',
									'enum' => array( 16, 24 ),
								),
								'title' => array(
									'type'      => 'string',
									'primitive' => 'RichText',
									'isInLink'  => true,
								),
							),
						),
					),
				),
			)
		);
	}

	/** Changes the first block, like an agent. */
	private function edit_first( string $content, array $attributes ) {
		$edit = array(
			'action'     => 'update',
			'ref'        => WP_Block_Markup::read( $content )[0]['ref'],
			'attributes' => $attributes,
		);
		return WP_Block_Markup::edit( $content, array( $edit ) );
	}

	public function test_agents_change_components() {
		$this->register_story();
		$inner   = "\n<!-- wp:paragraph -->\n<p>Inside</p>\n<!-- /wp:paragraph -->\n";
		$content = '<!-- wp:test/text {"text":"Now","size":"huge","items":[{"size":48,"title":"One"}],"headline":"Before"} -->' . $inner . '<!-- /wp:test/text -->';

		// What the code does not know stays, also a choice or an item that was allowed before.
		$expected = '<!-- wp:test/text {"text":"\u003cstrong\u003eLater\u003c/strong\u003e","items":[{"size":48,"title":"One"}],"size":"huge","headline":"Before"} -->' . $inner . '<!-- /wp:test/text -->';
		$this->assertSame( $expected, $this->edit_first( $content, array( 'text' => '<strong>Later' ) ) );
		$this->assertSame( str_replace( 'huge', 'small', $content ), $this->edit_first( $content, array( 'size' => 'small' ) ) );
		$this->assertSame( str_replace( ',"size":"huge"', '', $content ), $this->edit_first( $content, array( 'size' => 'line' ) ) );

		// Live values, in a text and as an address.
		$bit = '<data class="wp-bit" value="core/post-data" data-field="title">Title</data>';
		$this->assertStringContainsString( '"link":{"url":"#wp-bit=core/post-data\u0026field=link"}', $this->edit_first( $content, array( 'link' => array( 'url' => '#wp-bit=core/post-data&field=link' ) ) ) );
		$this->assertStringContainsString( 'data-field', $this->edit_first( $content, array( 'text' => "About $bit" ) ) );
		$this->assertStringContainsString( '"photo":{"url":"#wp-bit=core/post-data\u0026field=image"}', $this->edit_first( $content, array( 'photo' => array( 'url' => '#wp-bit=core/post-data&field=image' ) ) ) );
	}

	/**
	 * @dataProvider data_mistakes_in_components
	 */
	public function test_agents_learn_what_is_wrong( array $attributes, string $message ) {
		$this->register_story();
		$block = array(
			'name'       => 'test/text',
			'attributes' => $attributes,
		);
		foreach ( array( $this->edit_first( '<!-- wp:test/text /-->', $attributes ), WP_Block_Markup::create( array( $block ) ) ) as $result ) {
			$this->assertWPError( $result );
			$this->assertStringContainsString( $message, implode( "\n", $result->get_error_messages() ) );
		}
	}

	public static function data_mistakes_in_components(): array {
		return array(
			'choice'         => array( array( 'size' => 'huge' ), '(test/text).attributes.size: "size" of Story cannot be "huge". It can be: line, small.' ),
			'choice in list' => array( array( 'items' => array( array( 'size' => 48 ) ) ), '.attributes.items[0][size] is not one of 16 and 24.' ),
			'type'           => array( array( 'text' => array( 'a' ) ), '.attributes.text is not of type string.' ),
			'name'           => array( array( 'titel' => 'A' ), 'This block has no such attribute. It has: text, size, ' ),
			'media'          => array( array( 'photo' => array( 'id' => 'a' ) ), '.attributes.photo[id] is not of type integer.' ),
			'format'         => array( array( 'more' => '<b>A</b> <em>b</em>' ), '.attributes.more: This text cannot have `<em>`. Allowed tags: `<strong>`, `<b>`.' ),
			'heading'        => array( array( 'text' => '<h2>A</h2>' ), '.attributes.text: This can only have text and inline HTML' ),
			'link in link'   => array( array( 'items' => array( array( 'title' => '<a href="/">A</a>' ) ) ), '.attributes.items[0].title: This text is in a link' ),
		);
	}

	public function test_agents_cannot_add_scripts_or_live_values_that_do_not_exist() {
		$this->register_story();
		foreach ( array(
			'The HTML has a script.'                   => array( 'text' => 'A<script>b()</script>' ),
			'The HTML attribute `onclick` runs a script.' => array( 'text' => '<strong onclick="b()">A</strong>' ),
			'A link runs a script.'                    => array( 'link' => array( 'url' => 'javascript:b()' ) ),
			'The site has no such value of "core/nope"' => array( 'text' => '<data class="wp-bit" value="core/nope" data-field="title">Title</data>' ),
			'The site has no such address of "core/nope"' => array( 'link' => array( 'url' => '#wp-bit=core/nope' ) ),
			'The site has no such address of "core/post-data"' => array( 'photo' => array( 'url' => '#wp-bit=core/post-data&field=picture' ) ),
		) as $message => $attributes ) {
			$result = $this->edit_first( '<!-- wp:test/text /-->', $attributes );
			$this->assertWPError( $result, $message );
			$this->assertStringContainsString( $message, implode( "\n", $result->get_error_messages() ) );
		}
	}

	public function test_agents_find_components() {
		$this->register_story();
		$content = WP_Block_Markup::create(
			array(
				array(
					'name'        => 'test/text',
					'attributes'  => array(
						'text'  => 'Goats &amp; <em>walls</em>',
						'items' => array( array( 'title' => 'Up' ) ),
					),
					'innerBlocks' => array( array( 'name' => 'test/text' ) ),
				),
			)
		);
		$this->assertSame( "<!-- wp:test/text {\"text\":\"Goats \\u0026amp; \\u003cem\\u003ewalls\\u003c/em\\u003e\",\"items\":[{\"title\":\"Up\"}]} -->\n<!-- wp:test/text /-->\n<!-- /wp:test/text -->", $content );
		$this->assertSame( array(), WP_Block_Markup::validate( $content ) );
		$this->assertSame( 'Goats & walls Up', WP_Block_Markup::read( $content )[0]['text'] );
		$this->assertCount( 1, WP_Block_Markup::search( $content, 'walls up' ) );

		// The catalogue says what each attribute takes.
		$details = WP_Block_Type_Details::describe( WP_Block_Type_Registry::get_instance()->get_registered( 'test/text' ) );
		$this->assertTrue( $details['accepts_inner_blocks'] );
		$this->assertSame( array( 'type' => 'rich-text' ), $details['attributes']['text'] );
		$this->assertSame(
			array(
				'type'        => 'string',
				'enum'        => array( 'line', 'small' ),
				'default'     => 'line',
				'description' => 'Size',
			),
			$details['attributes']['size']
		);
		$this->assertSame( array( 'strong', 'b' ), $details['attributes']['more']['allowed_tags'] );
		$this->assertSame( array( 'id', 'url', 'alt', 'width', 'height', 'focalPoint' ), array_keys( $details['attributes']['photo']['properties'] ) );
		$this->assertStringContainsString( '`#wp-bit=core/post-data&field=image`', $details['attributes']['photo']['properties']['url']['description'] );
		$this->assertSame( array( 16, 24 ), $details['attributes']['items']['items']['properties']['size']['enum'] );
	}

	public function test_blocks_that_only_the_editor_can_write() {
		// Its component is not in the editor, so nobody knows here what it saves.
		$this->assertFalse( WP_Block_Type_Details::can_create( 'test/client' ) );
		register_block_type(
			'test/auto',
			array(
				'supports'        => array( 'autoRegister' => true ),
				'attributes'      => array( 'count' => array( 'type' => 'integer' ) ),
				'render_callback' => '__return_empty_string',
			)
		);
		$block = array(
			'name'       => 'test/auto',
			'attributes' => array( 'count' => 2 ),
		);
		$this->assertSame( '<!-- wp:test/auto {"count":2} /-->', WP_Block_Markup::create( array( $block ) ) );
		$this->assertWPError( WP_Block_Markup::create( array( $block + array( 'innerBlocks' => array( $block ) ) ) ) );
		unregister_block_type( 'test/auto' );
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
		$this->assertMatchesRegularExpression( '~^(\w+):I\["wp-react/slot",\[\],"Slot"\]$~m', $rows );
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

	/**
	 * Renders a block with a filter, and checks that React has the same HTML in the end.
	 *
	 * @return array{0: string, 1: string, 2: string} What the filter got, the HTML, and the rows for the browser.
	 */
	private function filter_block( string $name, Closure $filter, string $content ): array {
		$before   = '';
		$callback = static function ( $html ) use ( $filter, &$before ) {
			$before = $html;
			return $filter( $html );
		};
		get_echo( array( 'WordPress\React\Page', 'print_footer' ) );
		add_filter( "render_block_$name", $callback );
		$html = do_blocks( $content );
		remove_filter( "render_block_$name", $callback );
		$this->assertStringNotContainsString( 'wp-react-', $html );
		$this->assertStringNotContainsString( '<template', $html );
		return array( $before, $html, str_contains( $html, '<!--wp-react:' ) ? $this->get_island()['rows'] : '' );
	}

	private const CARD = '<!-- wp:test/card --><!-- wp:paragraph --><p>Inner</p><!-- /wp:paragraph --><!-- /wp:test/card -->';

	public function test_filters_see_the_html_of_components() {
		[ $before ] = $this->filter_block( 'test/card', static fn ( $html ) => $html, self::CARD );
		$this->assertStringContainsString( '<h2>Hello World</h2>', $before );
		$this->assertMatchesRegularExpression( '~^<section class="wp-block-test-card is-layout-flow[^>]*><h2~', $before );
		$this->assertMatchesRegularExpression( '~<wp-react-block data-wp-react="\w+" class="main" style="margin-top:5px"><!--[^>]+--><p class="wp-block-paragraph">Inner</p><!--[^>]+--></wp-react-block></section>$~', $before );
	}

	public function test_nothing_changes_without_a_change() {
		remove_all_filters( 'render_block' );
		[ , $html, $rows ] = $this->filter_block( 'test/card', static fn ( $html ) => $html, '<!-- wp:test/card /-->' );
		$this->assertStringContainsString( 'Hello <!-- -->World', $html, 'React separates text nodes.' );
		$this->assertStringContainsString( '["$","li","a",', $rows );
	}

	public function test_filters_change_what_react_renders() {
		$filter            = static function ( $html ) {
			$tags = new WP_HTML_Tag_Processor( $html );
			$tags->next_tag( 'H2' );
			$tags->add_class( 'big' );
			$tags->next_tag( 'LI' );
			$tags->set_attribute( 'data-first', 'yes' );
			while ( $tags->next_tag( 'WP-REACT-BLOCK' ) ) {
				if ( $tags->has_class( 'main' ) ) {
					$tags->add_class( 'changed' );
					$tags->remove_attribute( 'style' );
				}
			}
			return '<div class="wrapper">' . str_replace( array( 'World', 'Cell' ), array( 'WordPress', 'Table cell' ), $tags->get_updated_html() ) . '<p>After...</p></div>';
		};
		[ , $html, $rows ] = $this->filter_block( 'test/card', $filter, self::CARD );
		$this->assertStringContainsString( '<h2 class="big">Hello WordPress</h2>', $html );
		$this->assertMatchesRegularExpression( '~<li data-first="yes">a<button>a</button></li><li>b<button>b</button></li>~', $html );
		$this->assertStringContainsString( '<tbody><button id="row"><tr><td>Table cell</td></tr></button></tbody>', $html, 'Slots can be anywhere, even where HTML only allows some elements.' );
		$this->assertStringContainsString( '<button class="main changed"><p class="wp-block-paragraph">Inner</p></button>', $html );
		$this->assertStringContainsString( '<p>After&#46;', $html );
		$this->assertMatchesRegularExpression( '~<form action="" encType="multipart/form-data" method="POST"><input type="hidden" name="\$ACTION_REF_[^>]*>~', $html, 'The form still calls the function.' );

		$this->assertStringContainsString( '"onlyReact":true', $rows );
		$this->assertStringContainsString( '"data":[1]', $rows );
		$this->assertStringContainsString( '["$","li","a",', $rows, 'Elements keep their keys.' );
		$this->assertStringContainsString( 'WordPress', $rows, 'The browser renders the same as PHP.' );
		$this->assertStringNotContainsString( '"World"', $rows );
	}

	public function test_filters_change_the_attributes_of_client_components() {
		$change = static function ( $attribute, $value ) {
			return static function ( $html ) use ( $attribute, $value ) {
				$tags = new WP_HTML_Tag_Processor( $html );
				$tags->next_tag();
				$tags->set_attribute( $attribute, $value );
				return $tags->get_updated_html();
			};
		};
		$content = '<!-- wp:test/client --><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --><!-- /wp:test/client -->';
		foreach (
			array(
				'<button><p'                                  => $change( 'class', false ),
				'<button class="other"><p'                    => $change( 'class', 'other' ),
				'<button aria-label="A &quot;b&quot;" class="wp-block-test-client"><p' => $change( 'aria-label', 'A "b"' ),
				'<button style="margin-top:1px" class="wp-block-test-client"><p' => $change( 'style', 'margin-top: 1px' ),
			) as $expected => $filter
		) {
			$this->assertStringContainsString( $expected, $this->filter_block( 'test/client', $filter, $content )[1] );
		}
	}

	public function test_filters_of_blocks_around_see_components() {
		$inner   = null;
		$content = '<!-- wp:group --><div class="wp-block-group">' . self::CARD . '</div><!-- /wp:group -->';
		$filter  = static function ( $html ) {
			return str_replace( array( '<h2>', '>Inner<' ), array( '<h2 id="title">', '>Other<' ), $html );
		};
		[ $inner, $html, $rows ] = $this->filter_block( 'core/group', $filter, "<!-- wp:test/client -->$content<!-- /wp:test/client -->" );
		$this->assertStringContainsString( '<h2>Hello World</h2>', $inner );
		$this->assertStringContainsString( '<h2 id="title">Hello World</h2>', $html );
		$this->assertStringContainsString( '<p class="wp-block-paragraph">Other</p>', $html );
		$this->assertStringContainsString( '"onlyReact":true', $rows );
		$this->assertStringNotContainsString( '"Inner"', $rows );
	}

	public function test_components_without_javascript_stay_html() {
		[ , $html ] = $this->filter_block( 'test/outer', static fn ( $html ) => str_replace( '<main>', '<main id="x">', $html ), '<!-- wp:test/outer --><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --><!-- /wp:test/outer -->' );
		$this->assertSame( '<main id="x"><p class="wp-block-paragraph">Text</p></main>', $html );
	}

	public function test_what_belongs_into_the_head() {
		$this->assertSame( '<p><svg><title>Picture</title></svg></p>', do_blocks( '<!-- wp:test/head /-->' ) );
		$this->assertStringContainsString( '<style data-precedence="low" data-href="test">p{color:red}</style>', get_echo( array( 'WordPress\React\Page', 'print_head' ) ) );
	}

	/** An error must not change how the rest of the page renders. */
	public function test_errors_end_the_tree() {
		$fail = static fn () => throw new Exception( 'Failed' );
		add_filter( 'render_block_core/group', $fail );
		try {
			do_blocks( '<!-- wp:test/client --><!-- wp:group --><div class="wp-block-group"></div><!-- /wp:group --><!-- /wp:test/client -->' );
			$this->fail( 'There is no exception.' );
		} catch ( Exception $error ) {
			$this->assertSame( 'Failed', $error->getMessage() );
		}
		remove_filter( 'render_block_core/group', $fail );
		$this->assertStringStartsWith( '<!--wp-react:', do_blocks( '<!-- wp:test/client /-->' ) );
	}

	/** Renders blocks with components that fail, and returns the HTML and the messages. */
	private function render_with_errors( string $content ): array {
		$messages = array();
		$log      = static function ( $trigger, $function_name, $message ) use ( &$messages ): bool {
			$messages[] = $message;
			return false;
		};
		$path     = ini_set( 'error_log', '/dev/null' ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		add_filter( 'wp_trigger_error_trigger_error', $log, 10, 3 );
		get_echo( array( 'WordPress\React\Page', 'print_footer' ) );
		$html = do_blocks( $content );
		ini_set( 'error_log', $path ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		return array( $html, $messages );
	}

	public function test_errors_of_a_block_leave_the_rest_of_the_page() {
		[ $html ] = $this->render_with_errors( '<!-- wp:paragraph --><p>Before</p><!-- /wp:paragraph --><!-- wp:test/broken /--><!-- wp:paragraph --><p>After</p><!-- /wp:paragraph -->' );
		$this->assertMatchesRegularExpression( '~Before.*After~s', $html );
		$this->assertStringNotContainsString( 'Broken', $html, 'Visitors do not see the message.' );
	}

	public function test_a_component_that_fails_only_removes_its_block() {
		[ $html, $messages ] = $this->render_with_errors( '<!-- wp:test/outer --><!-- wp:test/broken /--><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --><!-- /wp:test/outer -->' );
		$this->assertSame( '<main><p class="wp-block-paragraph">Text</p></main>', $html );
		$this->assertSame( array( 'A React component of the block "test/broken" failed: Broken' ), $messages );
	}

	/**
	 * @dataProvider data_readers
	 */
	public function test_only_people_who_can_edit_see_a_note( ?string $role, bool $has_note, bool $has_message ) {
		WP_Block_Type_Registry::get_instance()->get_registered( 'test/broken' )->title = 'Broken';
		$GLOBALS['post'] = self::factory()->post->create_and_get();
		wp_set_current_user( $role ? self::factory()->user->create( array( 'role' => $role ) ) : 0 );
		[ $html ] = $this->render_with_errors( '<!-- wp:test/outer --><!-- wp:test/broken /--><!-- /wp:test/outer --><!-- wp:test/window /-->' );
		$data     = get_echo( array( 'WordPress\React\Page', 'print_footer' ) );
		$this->assertSame( $has_note, str_contains( $html, 'Broken does not work.' ) );
		$this->assertSame( $has_note, str_contains( $html, '>Edit</a>' ) );
		$this->assertSame( $has_message, str_contains( $html, 'test/broken: Broken' ) );
		// The browser gets one for each block that can still fail there.
		$this->assertSame( $has_note, str_contains( $data, 'test/window does not work.' ) );
	}

	public function test_the_note_has_the_message_of_a_component_in_the_block() {
		$this->add_component( 'test/client', 'nested' );
		[ $html ] = $this->render_with_errors( '<!-- wp:test/client /-->' );
		$this->assertStringNotContainsString( 'Inside', $html . get_echo( array( 'WordPress\React\Page', 'print_footer' ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		[ $html ] = $this->render_with_errors( '<!-- wp:test/client /-->' );
		$this->assertStringContainsString( 'failed: Error: Inside', $html );
	}

	public static function data_readers(): array {
		return array(
			'visitor'       => array( null, false, false ),
			'author'        => array( 'author', false, false ),
			'editor'        => array( 'editor', true, false ),
			'administrator' => array( 'administrator', true, true ),
		);
	}

	public function test_a_component_around_a_block_that_fails_does_not_remove_the_block() {
		$this->add_component( 'core/paragraph', 'broken' );
		$this->add_component( 'core/paragraph', 'shadow' );
		[ $html, $messages ] = $this->render_with_errors( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' );
		$this->assertSame( '<aside><p class="wp-block-paragraph">Text</p></aside>', $html );
		$this->assertCount( 1, $messages );

		// People who can edit see why it is not there.
		$this->add_component( 'test/client', 'broken' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		[ $html ] = $this->render_with_errors( '<!-- wp:test/client --><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --><!-- /wp:test/client -->' );
		$this->assertStringContainsString( 'test/blocks does not work.', $html );
		$this->assertStringContainsString( 'The component around "test/client" failed: Broken', $html );
		$this->assertStringContainsString( '<p class="wp-block-paragraph">Text</p>', $html );
		$this->assertStringContainsString( 'test/blocks does not work.', $this->get_island()['rows'], 'React has the note too, or it would remove it.' );
	}

	public function test_a_component_that_needs_the_browser_renders_there() {
		[ $html, $messages ] = $this->render_with_errors( '<!-- wp:test/window /-->' );
		$this->assertStringStartsWith( '<!--wp-react:', $html );
		$this->assertSame( '', trim( preg_replace( '/<!--.*?-->/', '', $html ) ) );
		$this->assertStringContainsString( '"Window"', $this->get_island()['rows'] );
		$this->assertSame( array( 'A React component of the block "test/window" failed: There is no window.' ), $messages );
	}

	private function add_component( string $name, string $export ): void {
		WordPress\React\Blocks::register( 'test/blocks', array(), array( array( $name, $export ) ) );
	}

	public function test_components_around_blocks() {
		$this->add_component( 'core/paragraph', 'frame' );
		$this->assertSame( '<figure title="core/paragraph {&quot;content&quot;:&quot;Text&quot;,&quot;dropCap&quot;:false}"><p class="wp-block-paragraph">Text</p></figure>', do_blocks( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' ), 'It gets the attributes that are only in the HTML.' );
		$this->assertSame( '', do_blocks( '<!-- wp:paragraph --><!-- /wp:paragraph -->' ), 'Nothing comes around a block that shows nothing.' );
	}

	public function test_several_components_around_a_block() {
		$this->add_component( 'test/card', 'frame' );
		$this->add_component( 'test/card', 'shadow' );
		$this->add_component( 'test/card', 'client' );
		[ $before, $html, $rows ] = $this->filter_block( 'test/card', static fn ( $html ) => $html, self::CARD );
		$this->assertStringStartsWith( '<section', $before, 'They come after all filters in PHP.' );
		$this->assertMatchesRegularExpression( '~^<!--wp-react:[\w-]+--><button><aside><figure title="test/card [^>]*><section .*</section></figure></aside></button><!--/&--><!--/wp-react:[\w-]+-->$~s', $html );
		$this->assertSame( 1, preg_match_all( '/<!--wp-react:/', $html ) );
		$this->assertStringContainsString( '["$","li","a",', $rows );
	}

	public function test_client_component_around_a_block() {
		$this->add_component( 'core/group', 'client' );
		$content       = '<!-- wp:group {"secret":1} --><div class="wp-block-group"><!-- wp:test/client /-->...</div><!-- /wp:group -->';
		[ , $html, $rows ] = $this->filter_block( 'core/group', static fn ( $html ) => $html, $content );
		$this->assertStringContainsString( '<button><div class="wp-block-group"><div class="wp-block-group__inner-container is-layout-flow wp-block-group-is-layout-flow"><!--react-block:', $html );
		$this->assertStringContainsString( '<button class="wp-block-test-client"></button>', $html );
		$this->assertSame( 1, preg_match_all( '/<!--wp-react:/', $html ), 'The components in the block are in the same tree.' );
		$this->assertStringNotContainsString( 'secret', $rows, 'The attributes of blocks without a component are not public.' );

		// Blocks that render others themselves.
		$this->add_component( 'core/query', 'client' );
		self::factory()->post->create();
		$html = do_blocks( '<!-- wp:query {"query":{"postType":"post","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:test/client /--><!-- /wp:post-template --></div><!-- /wp:query -->' );
		$this->assertSame( 1, preg_match_all( '/<!--wp-react:/', $html ) );
		$this->add_component( 'core/post-template', 'client' );
		$html = do_blocks( '<!-- wp:query {"query":{"postType":"post","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:test/client /--><!-- /wp:post-template --></div><!-- /wp:query -->' );
		$this->assertSame( 1, preg_match_all( '/<!--wp-react:/', $html ) );
	}
}
