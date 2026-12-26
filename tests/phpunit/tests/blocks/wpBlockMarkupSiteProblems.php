<?php
/**
 * Tests for the problems of WP_Block_Markup::validate() that the editor does not show.
 *
 * @package WordPress
 * @subpackage Blocks
 *
 * @covers WP_Block_Markup::validate
 * @covers WP_Block_Markup_Site_Checker
 * @covers WP_Block_Design_Tokens
 *
 * @group blocks
 */
class Tests_Blocks_wpBlockMarkupSiteProblems extends WP_UnitTestCase {

	/**
	 * Finds only the problems that this file is about. The content here is not always valid otherwise.
	 *
	 * @param string $content   Block markup.
	 * @param string $post_type Optional. Post type. Default empty string.
	 * @return array[] Problems.
	 */
	private static function find_problems( string $content, string $post_type = '' ): array {
		$codes = array( 'wrong_nesting', 'unknown_value', 'unsupported_style', 'unsafe_html', 'raw_html', 'hidden_with_css' );
		return array_values( array_filter( WP_Block_Markup::validate( $content, $post_type ), static fn( $problem ) => in_array( $problem['code'], $codes, true ) ) );
	}

	/**
	 * Creates the markup of nested blocks without content.
	 *
	 * @param string $names Block names, from the outer to the inner one, such as `list > list-item`.
	 * @return string Block markup.
	 */
	private static function nest( string $names ): string {
		$markup = '';
		foreach ( array_reverse( explode( ' > ', $names ) ) as $name ) {
			$markup = "<!-- wp:{$name} -->{$markup}<!-- /wp:{$name} -->";
		}
		return $markup;
	}

	/**
	 * @dataProvider data_correct_blocks
	 *
	 * @param string $content Block markup.
	 */
	public function test_accepts_correct_blocks( string $content ) {
		$this->assertSame( array(), self::find_problems( $content ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function data_correct_blocks(): array {
		return array(
			'inside of the parent'            => array( self::nest( 'columns > column > list > list-item > list > list-item' ) ),
			'somewhere inside of an ancestor' => array( self::nest( 'comments > comment-template > group > comment-date' ) ),
			'parent allows it'                => array( self::nest( 'navigation > navigation-link > navigation-link' ) ),
			'one single block'                => array( self::nest( 'more' ) . self::nest( 'nextpage' ) . self::nest( 'nextpage' ) ),
			'inside of an unknown block'      => array( self::nest( 'test/unknown > column' ) ),
			'HTML'                            => array( '<p>Hi</p>' ),
			'tokens'                          => array( '<!-- wp:group {"backgroundColor":"vivid-red","fontSize":"small","gradient":"vivid-cyan-blue-to-vivid-purple","style":{"spacing":{"padding":{"top":"var:preset|spacing|40"}},"elements":{"link":{"color":{"text":"var:preset|color|black"}}}}} /-->' ),
			'own values'                      => array( '<!-- wp:group {"style":{"color":{"background":"#123456"},"spacing":{"padding":{"top":"3px"}}}} /-->' ),
			'color with its value'            => array( '<!-- wp:social-links {"iconColor":"mine","iconColorValue":"#123456"} /-->' ),
			'styles'                          => array( '<!-- wp:separator {"className":"mine is-style-dots"} /--><!-- wp:group {"className":"is-style-default this-is-style-x"} /-->' ),
			'layouts'                         => array( '<!-- wp:group {"layout":{"type":"flex"}} /--><!-- wp:group {"layout":{"inherit":true}} /-->' ),
		);
	}

	/**
	 * @dataProvider data_wrong_nesting
	 *
	 * @param string $content Block markup.
	 * @param string $path    Expected path.
	 * @param string $message Expected message.
	 */
	public function test_finds_blocks_that_are_not_allowed( string $content, string $path, string $message ) {
		$this->assertSame(
			array(
				array(
					'path'    => $path,
					'code'    => 'wrong_nesting',
					'message' => $message,
				),
			),
			self::find_problems( $content )
		);
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function data_wrong_nesting(): array {
		return array(
			'without the parent'       => array(
				'<p>Hi</p>' . self::nest( 'column' ),
				'blocks[1] (core/column)',
				'This block must be directly inside one of these blocks: core/columns.',
			),
			'not directly in parent'   => array(
				self::nest( 'columns > column > group > column' ),
				'blocks[0] (core/columns).innerBlocks[0] (core/column).innerBlocks[0] (core/group).innerBlocks[0] (core/column)',
				'This block must be directly inside one of these blocks: core/columns.',
			),
			'without the ancestor'     => array(
				self::nest( 'group > comment-date' ),
				'blocks[0] (core/group).innerBlocks[0] (core/comment-date)',
				'This block must be somewhere inside one of these blocks: core/comment-template.',
			),
			'parent does not allow it' => array(
				self::nest( 'list > heading' ),
				'blocks[0] (core/list).innerBlocks[0] (core/heading)',
				'This block is not allowed directly inside core/list. Allowed are: core/list-item.',
			),
			'limited by the user'      => array(
				'<!-- wp:group {"allowedBlocks":["core/image"]} --><!-- wp:heading /--><!-- wp:image /--><!-- /wp:group -->',
				'blocks[0] (core/group).innerBlocks[0] (core/heading)',
				'This block is not allowed directly inside core/group. Allowed are: core/image.',
			),
			'used twice'               => array(
				self::nest( 'more' ) . self::nest( 'group > more' ),
				'blocks[1] (core/group).innerBlocks[0] (core/more)',
				'This block can only be used once.',
			),
		);
	}

	public function test_accepts_patterns_everywhere() {
		register_block_pattern(
			'test/button',
			array(
				'title'   => 'Button',
				'content' => '<!-- wp:button /-->',
			)
		);
		$problems = self::find_problems( '<!-- wp:buttons --><!-- wp:pattern {"slug":"test/button"} /--><!-- /wp:buttons -->' );
		unregister_block_pattern( 'test/button' );

		$this->assertSame( array(), $problems );
	}

	public function test_an_allowed_block_still_needs_its_own_parent() {
		// Links allow links inside of them, but both only work in a navigation.
		$this->assertCount( 2, self::find_problems( self::nest( 'navigation-link > navigation-link' ) ) );
	}

	/**
	 * @dataProvider data_unknown_bits
	 *
	 * @param string $html    HTML in a paragraph.
	 * @param string $message Part of the message.
	 */
	public function test_finds_live_values_that_do_not_exist( string $html, string $message ) {
		$problems = WP_Block_Markup::validate( "<!-- wp:paragraph -->\n<p>{$html}</p>\n<!-- /wp:paragraph -->" );

		$this->assertSame( array( 'unknown_value' ), wp_list_pluck( $problems, 'code' ) );
		$this->assertStringContainsString( $message, $problems[0]['message'] );
	}

	public static function data_unknown_bits(): array {
		return array(
			'unknown source'      => array( 'Call <data class="wp-bit" value="my/shop" data-key="phone">123</data>', '"my/shop", so visitors see "123"' ),
			'unknown field'       => array( '<data class="wp-bit" value="core/post-data" data-field="mood">Happy</data>', '"core/post-data", so visitors see "Happy"' ),
			'unknown address'     => array( '<a href="https://example.com/a#wp-bit=core/post-data&amp;field=mood">Link</a>', 'goes to "https://example.com/a"' ),
			'not an address'      => array( '<a href="#wp-bit=core/post-data&amp;field=title">Link</a>', 'goes to ""' ),
			'address of a source' => array( '<a href="#wp-bit=my/shop">Link</a>', '"my/shop"' ),
		);
	}

	public function test_accepts_live_values_from_plugins_without_a_list_of_fields() {
		register_block_bindings_source(
			'my/shop',
			array(
				'label'              => 'Shop',
				'get_value_callback' => '__return_empty_string',
			)
		);
		$problems = WP_Block_Markup::validate( "<!-- wp:paragraph -->\n<p><data class=\"wp-bit\" value=\"my/shop\" data-id=\"1\">3 left</data> <a href=\"/shop#wp-bit=my/shop&amp;id=1\">Shop</a></p>\n<!-- /wp:paragraph -->" );
		unregister_block_bindings_source( 'my/shop' );

		$this->assertSame( array(), $problems );
	}

	/**
	 * @dataProvider data_unknown_values
	 *
	 * @param string $block   Block comment.
	 * @param string $path    Expected path, without the block.
	 * @param string $message Start of the expected message.
	 */
	public function test_finds_values_that_do_not_exist( string $block, string $path, string $message ) {
		$problems = self::find_problems( "<!-- wp:{$block} /-->" );

		$this->assertCount( 1, $problems );
		$this->assertSame( 'unknown_value', $problems[0]['code'] );
		$this->assertStringEndsWith( ").attributes.{$path}", $problems[0]['path'] );
		$this->assertStringStartsWith( $message, $problems[0]['message'] );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function data_unknown_values(): array {
		return array(
			'color'             => array( 'paragraph {"backgroundColor":"100%s"}', 'backgroundColor', 'This site has no color with the slug "100%s". It has: ' ),
			'hex color'         => array( 'cover {"overlayColor":"#ff0000"}', 'overlayColor', 'This site has no color with the slug "#ff0000".' ),
			'font size'         => array( 'paragraph {"fontSize":"nope"}', 'fontSize', 'This site has no font-size with the slug "nope". It has: ' ),
			'text shadow'       => array( 'heading {"textShadow":"nope"}', 'textShadow', 'This site has no text-shadow with the slug "nope".' ),
			'style'             => array( 'group {"style":{"spacing":{"padding":{"top":"var:preset|spacing|999"}}}}', 'style.spacing.padding.top', 'This site has no spacing with the slug "999". It has: 20, ' ),
			'token type'        => array( 'group {"style":{"spacing":{"padding":{"top":"var:preset|space|40"}}}}', 'style.spacing.padding.top', 'There are no design tokens with the type "space". There are: ' ),
			'block style'       => array( 'separator {"className":"is-style-nope"}', 'className', 'This block has no style with the name "nope". It has: default, wide, dots' ),
			'layout'            => array( 'group {"layout":{"type":"nope"}}', 'layout.type', 'There is no layout with the type "nope". There are: default, constrained, flex, grid.' ),
			'pattern'           => array( 'pattern {"slug":"test/nope"}', 'slug', 'There is no pattern with this name.' ),
			'broken pattern'    => array( 'pattern {"slug":["test"]}', 'slug', 'There is no pattern with this name.' ),
			'synced pattern'    => array( 'block {"ref":999999}', 'ref', 'There is no published synced pattern with this ID.' ),
			'pattern file'      => array( 'block {"ref":"test/nope"}', 'ref', 'There is no synced pattern with this name.' ),
			'no reference'      => array( 'block', 'ref', 'There is no published synced pattern with this ID.' ),
			'state that hides'  => array( 'paragraph {"metadata":{"blockVisibility":{"states":{"post":{"-no-imgae":false}}}}}', 'metadata.blockVisibility.states.post.-no-imgae', 'Posts have no state with the name "-no-imgae". It has: ' ),
			'state that shows'  => array( 'paragraph {"metadata":{"blockVisibility":{"states":{"post":{"-no-imgae":true}}}}}', 'metadata.blockVisibility.states.post.-no-imgae', 'Posts have no state with the name "-no-imgae". It has: ' ),
			'state of a term'   => array( 'paragraph {"metadata":{"blockVisibility":{"states":{"post":{"-category-nope":false}}}}}', 'metadata.blockVisibility.states.post.-category-nope', 'Posts have no state with the name "-category-nope".' ),
			'state of a block'  => array( 'paragraph {"metadata":{"blockVisibility":{"states":{"core/query":{"-no-result":false}}}}}', 'metadata.blockVisibility.states.core/query.-no-result', 'core/query has no state with the name "-no-result" that can hide a block in it. It has: -no-results.' ),
			'state of a tab'    => array( 'paragraph {"metadata":{"blockVisibility":{"states":{"core/tab-list":{"-current":false}}}}}', 'metadata.blockVisibility.states.core/tab-list.-current', 'core/tab-list has no state' ),
			'states of nothing' => array( 'paragraph {"metadata":{"blockVisibility":{"states":{"core/querry":{"-no-results":false}}}}}', 'metadata.blockVisibility.states.core/querry', 'There is no block with the name "core/querry". The states of the post are in `post`.' ),
			'state as text'     => array( 'paragraph {"metadata":{"blockVisibility":{"states":{"post":{"-no-image":"false"}}}}}', 'metadata.blockVisibility.states.post.-no-image', 'This has to be `false`' ),
		);
	}

	public function test_accepts_states_that_decide_whether_a_block_shows() {
		$category = self::factory()->category->create_and_get();
		$states   = array(
			'post'       => array(
				'-no-image'                   => false,
				'-first'                      => true,
				"-category-{$category->slug}" => true,
			),
			'core/query' => array( '-no-results' => true ),
			'core/group' => array( '-empty' => false ),
		);
		$metadata = array( 'metadata' => array( 'blockVisibility' => array( 'states' => $states ) ) );
		$this->assertSame( array(), self::find_problems( '<!-- wp:paragraph ' . wp_json_encode( $metadata ) . ' /-->' ) );
	}

	/**
	 * These names have CSS, so they work although nobody registered them.
	 */
	public function test_accepts_names_that_only_exist_in_css() {
		wp_register_style( 'test-block', false );
		wp_add_inline_style( 'test-block', '.wp-block-group.is-style-mine-only { color: red }' );
		$accepted = self::find_problems( '<!-- wp:paragraph {"fontSize":"huge"} /--><!-- wp:group {"className":"is-style-mine-only"} /-->' );
		$refused  = self::find_problems( '<!-- wp:paragraph {"textColor":"huge"} /--><!-- wp:group {"className":"is-style-mine"} /-->' );
		wp_deregister_style( 'test-block' );

		$this->assertSame( array(), $accepted );
		$this->assertCount( 2, $refused );
	}

	/**
	 * @dataProvider data_styles
	 *
	 * @param string      $block   Block comment.
	 * @param string|null $path    Expected path, without the block, or null if it is supported.
	 * @param string      $message Optional. Expected message. Default empty string.
	 */
	public function test_finds_styles_that_the_block_does_not_support( string $block, ?string $path, string $message = '' ) {
		$problems = array_values( wp_list_filter( self::find_problems( "<!-- wp:{$block} /-->" ), array( 'code' => 'unsupported_style' ) ) );

		$this->assertCount( null === $path ? 0 : 1, $problems );
		if ( null !== $path ) {
			$this->assertStringEndsWith( ").attributes.style.{$path}", $problems[0]['path'] );
			$this->assertSame( $message, $problems[0]['message'] );
		}
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array>
	 */
	public static function data_styles(): array {
		return array(
			'part'                => array( 'column {"style":{"spacing":{"padding":{"top":"1px"},"margin":{"top":"1px"}}}}', 'spacing.margin', 'This block does not support this style. It supports: spacing.blockGap, spacing.padding.' ),
			'typo'                => array( 'paragraph {"style":{"color":{"backgroundColor":"red"}}}', 'color.backgroundColor', 'This block does not support this style. It supports: color.gradient, color.background, color.text.' ),
			'for a screen size'   => array( 'column {"style":{"@mobile":{"spacing":{"margin":"1px"}}}}', '@mobile.spacing.margin', 'This block does not support this style. It supports: spacing.blockGap, spacing.padding.' ),
			'empty'               => array( 'column {"style":{"spacing":{"margin":{}},"typo":null}}', null ),
			'place in the parent' => array( 'paragraph {"style":{"layout":{"selfStretch":"fill"}}}', null ),
			'elements'            => array( 'site-tagline {"style":{"elements":{"link":{"color":{"text":"red"}}}}}', null ),
			'sticky, custom CSS'  => array( 'group {"style":{"position":{"type":"sticky","top":"0px"},"css":"color: red","border":{"top":{"width":"1px"},"radius":{"topLeft":"1px"}}}}', null ),
		);
	}

	/**
	 * The editor writes most styles into the HTML of a block, also when the block does not support them.
	 */
	public function test_accepts_styles_that_are_in_the_html() {
		$style  = array(
			'spacing'  => array(
				'margin'  => array( 'top' => '1px' ),
				'padding' => array( 'top' => '1px' ),
			),
			'position' => array( 'type' => 'sticky' ),
		);
		$markup = WP_Block_Markup::create(
			array(
				array(
					'name'        => 'core/columns',
					'innerBlocks' => array(
						array(
							'name'       => 'core/column',
							'attributes' => array( 'style' => $style ),
						),
					),
				),
			)
		);

		$this->assertStringContainsString( 'style="margin-top:1px;padding-top:1px"', $markup );
		$problems = self::find_problems( $markup );
		$this->assertCount( 1, $problems );
		$this->assertStringEndsWith( '(core/column).attributes.style.position', $problems[0]['path'] );
	}

	/**
	 * Agents write HTML when they do not find a block. It works, and nobody can change it.
	 *
	 * @dataProvider data_raw_html
	 *
	 * @param string $content  Block markup.
	 * @param string $expected A part of the message, or an empty string if it is fine.
	 */
	public function test_finds_html_in_place_of_blocks( string $content, string $expected ) {
		$problems = self::find_problems( $content );

		$this->assertSame( '' === $expected ? array() : array( 'raw_html' ), array_column( $problems, 'code' ) );
		$this->assertStringContainsString( $expected, $problems[0]['message'] ?? '' );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function data_raw_html(): array {
		$get_html = static fn( string $html ): string => "<!-- wp:html -->{$html}<!-- /wp:html -->";
		$get_text = static fn( string $html ): string => "<!-- wp:paragraph --><p>{$html}</p><!-- /wp:paragraph -->";
		return array(
			'text'                   => array( $get_html( '<h2>Title</h2><p>Text</p><ul><li>One</li></ul>' ), 'core/heading, core/paragraph, core/list' ),
			'layout'                 => array( $get_html( '<div style="display:grid"><div></div></div>' ), 'core/group' ),
			'form'                   => array( $get_html( '<form action="/send"><input name="email"></form>' ), '<form>, <input>' ),
			'frame'                  => array( $get_html( '<div class="video"><iframe src="https://example.com/"></iframe></div>' ), '' ),
			'script'                 => array( $get_html( '<script src="https://example.com/a.js"></script>' ), '' ),
			'control in a text'      => array( $get_text( 'What is <button popovertarget="a">Raku</button>?' ), '<button>' ),
			'style in a text'        => array( $get_text( 'A <span style="color:red">red</span> word' ), 'inline styles' ),
			'other style in a text'  => array( $get_text( 'A <span style="text-decoration: underline;color:red">red</span> word' ), 'inline styles' ),
			'size in a color'        => array( $get_text( 'A <mark style="color:red;font-size:60px" class="has-inline-color">red</mark> word' ), 'inline styles' ),
			'style of the paragraph' => array( '<!-- wp:paragraph {"style":{"color":{"text":"#ff0000"}}} --><p class="has-text-color" style="color:#ff0000">Text</p><!-- /wp:paragraph -->', '' ),
			'block with a control'   => array( '<!-- wp:search {"label":"Search"} /-->', '' ),
		);
	}

	/**
	 * What the toolbar of a text writes is not raw HTML. When upstream adds a format, this fails until it is here.
	 */
	public function test_formats_of_the_editor_are_fine() {
		$formats = array(
			'bold'               => '<strong>Text</strong>',
			'code'               => '<code>Text</code>',
			'image'              => '<img class="wp-image-7" style="width: 150px;" src="https://example.org/a.jpg" alt="">',
			'italic'             => '<em>Text</em>',
			'keyboard'           => '<kbd>Text</kbd>',
			'language'           => '<bdo lang="fr" dir="ltr">Texte</bdo>',
			'link'               => '<a href="https://example.org/" target="_blank" rel="noreferrer noopener">Text</a>',
			'math'               => '<math data-latex="x^2"><msup><mi>x</mi><mn>2</mn></msup></math>',
			'non-breaking-space' => "A\u{a0}B",
			'strikethrough'      => '<s>Text</s>',
			'subscript'          => '<sub>Text</sub>',
			'superscript'        => '<sup>Text</sup>',
			'text-color'         => '<mark style="background-color:rgba(0, 0, 0, 0);color:#ff0000" class="has-inline-color">Text</mark>',
			'underline'          => '<span style="text-decoration: underline;">Text</span>',
			'unknown'            => 'Text',
		);
		$folders = glob( ABSPATH . '../gutenberg/packages/format-library/src/*', GLOB_ONLYDIR );
		if ( $folders ) {
			$this->assertSame( array_keys( $formats ), array_map( 'basename', $folders ) );
		}
		foreach ( $formats as $name => $html ) {
			// WordPress writes it in another way for people who can not save all HTML.
			foreach ( array( $html, wp_kses_post( $html ) ) as $text ) {
				$this->assertSame( array(), self::find_problems( "<!-- wp:paragraph --><p>A {$text} word</p><!-- /wp:paragraph -->" ), $name );
			}
		}
	}

	/**
	 * Hiding is not the same as not showing it to somebody.
	 */
	public function test_finds_what_only_css_hides() {
		$get_block = static fn( array $style ): string => get_comment_delimited_block_content( 'core/paragraph', array( 'style' => $style ), '<p>130 €</p>' );
		foreach ( array(
			array( 'css' => 'display: none; &:is(body.logged-in *) { display: block; }' ),
			array( '@mobile' => array( 'css' => 'visibility:hidden' ) ),
		) as $style ) {
			$this->assertSame( array( 'hidden_with_css' ), array_column( self::find_problems( $get_block( $style ) ), 'code' ) );
		}
		$this->assertSame( array(), self::find_problems( $get_block( array( 'css' => 'letter-spacing: 1px' ) ) ) );
		$this->assertSame( array(), self::find_problems( '<!-- wp:paragraph {"metadata":{"blockVisibility":{"viewport":{"mobile":false}}}} --><p>130 €</p><!-- /wp:paragraph -->' ) );
	}

	/**
	 * @dataProvider data_scripts
	 *
	 * @param string $content  Block markup.
	 * @param int    $expected Number of problems.
	 */
	public function test_finds_scripts( string $content, int $expected ) {
		$codes = array_column( self::find_problems( $content ), 'code' );

		$this->assertSame( array_fill( 0, $expected, 'unsafe_html' ), $codes );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function data_scripts(): array {
		return array(
			'link in text'          => array( '<!-- wp:paragraph --><p><a href=" java&#10;script:alert(1)">Hi</a></p><!-- /wp:paragraph -->', 1 ),
			'button'                => array( '<!-- wp:buttons --><!-- wp:button --><div class="wp-block-button"><a href="JavaScript:alert(1)">Hi</a></div><!-- /wp:button --><!-- /wp:buttons -->', 1 ),
			'in the block comment'  => array( '<!-- wp:navigation --><!-- wp:navigation-link {"label":"x","url":"javascript:alert(1)"} /--><!-- /wp:navigation -->', 1 ),
			'data URL'              => array( '<!-- wp:paragraph --><p><a href="data:text/html,<b>">Hi</a></p><!-- /wp:paragraph -->', 1 ),
			'event handler'         => array( '<!-- wp:paragraph --><p><b onclick="alert(1)">Hi</b><script>1</script></p><!-- /wp:paragraph -->', 2 ),
			'elements for the page' => array( '<!-- wp:paragraph --><p><iframe srcdoc="x"></iframe><base href="/x"><style>x</style></p><!-- /wp:paragraph -->', 4 ),
			'safe'                  => array( '<!-- wp:paragraph --><p>javascript: <a href="/javascript:1">Hi</a><img src="data:image/png;base64,AA"></p><!-- /wp:paragraph -->', 0 ),
			'own HTML'              => array( '<!-- wp:html --><script>1</script><!-- /wp:html -->', 0 ),
		);
	}

	public function test_finds_blocks_that_the_post_type_does_not_allow() {
		$filter = static function ( $allowed, $context ) {
			return 'page' === $context->post->post_type ? array( 'core/paragraph', 'core/group' ) : $allowed;
		};
		add_filter( 'allowed_block_types_all', $filter, 10, 2 );
		$content  = self::nest( 'group > heading' );
		$problems = self::find_problems( $content, 'page' );
		$others   = array_merge( self::find_problems( $content, 'post' ), self::find_problems( $content ) );
		remove_filter( 'allowed_block_types_all', $filter );

		$this->assertSame( array(), $others );
		$this->assertCount( 1, $problems );
		$this->assertSame( 'This post type does not allow this block. It allows: core/paragraph, core/group.', $problems[0]['message'] );
	}

	public function test_finds_blocks_that_are_only_for_templates() {
		$content = '<!-- wp:template-part {"slug":"header"} /--><!-- wp:post-content /--><!-- wp:query --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-content /--><!-- /wp:post-template --></div><!-- /wp:query -->';

		$this->assertSame( array( 'blocks[0] (core/template-part)', 'blocks[1] (core/post-content)' ), array_column( self::find_problems( $content, 'post' ), 'path' ) );
		$this->assertSame( array(), self::find_problems( $content, 'wp_template' ) );
		$this->assertSame( array(), self::find_problems( $content ) );
	}

	public function test_only_accepts_synced_patterns_that_visitors_see() {
		$args      = array(
			'post_type'    => 'wp_block',
			'post_content' => '<!-- wp:separator /-->',
		);
		$published = self::factory()->post->create( $args );
		$draft     = self::factory()->post->create( array( 'post_status' => 'draft' ) + $args );
		$post      = self::factory()->post->create();

		$this->assertSame( array(), self::find_problems( "<!-- wp:block {\"ref\":{$published}} /-->" ) );
		$this->assertCount( 1, self::find_problems( "<!-- wp:block {\"ref\":{$draft}} /-->" ) );
		$this->assertCount( 1, self::find_problems( "<!-- wp:block {\"ref\":{$post}} /-->" ) );
	}

	public function test_does_not_check_attributes_that_plugins_use_differently() {
		register_block_type( 'test/own', array( 'attributes' => array( 'textColor' => array( 'type' => 'string' ) ) ) );
		register_block_type( 'test/support', array( 'supports' => array( 'color' => true ) ) );
		$own     = self::find_problems( '<!-- wp:test/own {"textColor":"#123456"} /-->' );
		$support = self::find_problems( '<!-- wp:test/support {"textColor":"#123456"} /-->' );
		unregister_block_type( 'test/own' );
		unregister_block_type( 'test/support' );

		$this->assertSame( array(), $own );
		$this->assertCount( 1, $support );
	}

	/**
	 * Blocks can use every token that has a custom property, also if the theme hides it in the editor.
	 */
	public function test_knows_all_tokens_in_the_stylesheet() {
		WP_Block_Markup::load();

		$types = implode( '|', array_keys( WP_Block_Design_Tokens::get_types() ) );
		$count = preg_match_all( "/--wp--preset--({$types})--([a-z0-9-]+):/", wp_get_global_stylesheet( array( 'variables' ) ), $matches, PREG_SET_ORDER );

		$this->assertGreaterThan( 30, $count );
		foreach ( $matches as list( $property, $type, $slug ) ) {
			$this->assertTrue( WP_Block_Design_Tokens::exists( $type, $slug ), $property );
		}
	}

	/**
	 * When this fails, add the attribute to `TOKEN_ATTRIBUTES`, or to the list here if it does not have
	 * the slug of a design token.
	 */
	public function test_knows_the_attributes_of_core_blocks_that_have_tokens() {
		WP_Block_Markup::load();

		// Nothing uses the `shadow` attribute that the block support adds, only `style.shadow`.
		$other = '/^(custom|rgb)|Value$|^waveform|^(smallest|largest)FontSize$|^shadow$/';
		foreach ( WP_Block_Type_Registry::get_instance()->get_all_registered() as $block_type ) {
			if ( ! str_starts_with( $block_type->name, 'core/' ) ) {
				continue;
			}
			foreach ( $block_type->get_attributes() as $name => $schema ) {
				if ( 'string' === ( $schema['type'] ?? null ) && preg_match( '/(color|gradient|fontSize|fontFamily|shadow)$/i', $name ) && ! preg_match( $other, $name ) ) {
					$this->assertArrayHasKey( $name, WP_Block_Markup_Site_Checker::TOKEN_ATTRIBUTES, $block_type->name );
				}
			}
		}
	}

	/**
	 * Registers a synced pattern with content, options and slots.
	 */
	private function register_component(): void {
		register_block_pattern(
			'test/card',
			array(
				'title'      => 'Card',
				'synced'     => true,
				'categories' => array( 'test-cards' ),
				'content'    => '<!-- wp:group {"metadata":{"options":{"color":{"choices":[{"value":"grey"},{"value":"pink","attributes":{"backgroundColor":"pale-pink"}}]}}}} --><div class="wp-block-group"></div><!-- /wp:group -->',
			)
		);
		register_block_pattern(
			'test/component',
			array(
				'title'   => 'Component',
				'synced'  => true,
				'content' => '<!-- wp:group {"metadata":{"options":{"side":{"choices":[{"value":"left"},{"value":"right","attributes":{"align":"right"}}]}}}} --><div class="wp-block-group">'
					. '<!-- wp:paragraph {"metadata":{"name":"Text","bindings":{"__default":{"source":"core/pattern-overrides"}}}} --><p>Text</p><!-- /wp:paragraph -->'
					. '<!-- wp:image {"metadata":{"name":"Picture","bindings":{"url":{"source":"core/pattern-overrides"},"alt":{"source":"core/pattern-overrides"}}}} --><figure class="wp-block-image"><img alt=""/></figure><!-- /wp:image -->'
					. '<!-- wp:buttons {"metadata":{"name":"Actions","slot":{"type":"repeat","max":2,"optional":true}}} --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button">Go</a></div><!-- /wp:button --></div><!-- /wp:buttons -->'
					. '<!-- wp:group {"metadata":{"slot":{"type":"repeat","name":"Cards","min":2,"allowedPatternCategories":["test-cards"],"sharedOptions":["color"]}}} --><div class="wp-block-group"><!-- wp:block {"ref":"test/card"} /--><!-- wp:block {"ref":"test/card"} /--></div><!-- /wp:group -->'
					. '</div><!-- /wp:group -->',
			)
		);
	}

	public function tear_down() {
		foreach ( array( 'test/card', 'test/component' ) as $name ) {
			if ( WP_Block_Patterns_Registry::get_instance()->is_registered( $name ) ) {
				unregister_block_pattern( $name );
			}
		}
		parent::tear_down();
	}

	/**
	 * @dataProvider data_correct_instances
	 *
	 * @param string $attributes Attributes of the instance, without the braces.
	 * @param string $slots      Optional. Blocks in the instance. Default empty string.
	 */
	public function test_accepts_what_a_synced_pattern_can_change( string $attributes, string $slots = '' ) {
		$this->register_component();

		$this->assertSame( array(), self::find_problems( "<!-- wp:block {\"ref\":\"test/component\"{$attributes}} -->{$slots}<!-- /wp:block -->" ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, string[]>
	 */
	public static function data_correct_instances(): array {
		$button = '<!-- wp:button {"text":"Book"} /-->';
		$card   = '<!-- wp:block {"ref":"test/card"} /-->';
		return array(
			'nothing'                     => array( '' ),
			'content'                     => array( ',"content":{"Text":{"content":"Hi"},"Picture":{"url":"a.jpg","alt":"A"}}' ),
			'older markup of content'     => array( ',"content":{"Text":{"values":{"content":"Hi"}}}' ),
			'nothing for a missing block' => array( ',"content":{"Gone":{}}' ),
			'options'                     => array( ',"options":{"side":"right"}' ),
			'option of a slot'            => array( ',"options":{"color":"pink"}' ),
			// A button must be in core/buttons, which is what the slot is.
			'slot'                        => array( '', "<!-- wp:slot {\"name\":\"Actions\"} -->{$button}{$button}<!-- /wp:slot -->" ),
			'empty optional slot'         => array( '', '<!-- wp:slot {"name":"Actions"} /-->' ),
			'slot for a category'         => array( '', "<!-- wp:slot {\"name\":\"Cards\"} -->{$card}{$card}{$card}<!-- /wp:slot -->" ),
		);
	}

	/**
	 * Without this, the content is saved but nobody sees it.
	 *
	 * @dataProvider data_lost_content
	 *
	 * @param string $attributes Attributes of the instance, without the braces.
	 * @param string $slots      Blocks in the instance.
	 * @param string $path       End of the path of the problem.
	 * @param string $message    Message of the problem.
	 */
	public function test_finds_what_a_synced_pattern_has_no_place_for( string $attributes, string $slots, string $path, string $message ) {
		$this->register_component();
		$problems = self::find_problems( "<!-- wp:block {\"ref\":\"test/component\"{$attributes}} -->{$slots}<!-- /wp:block -->" );

		$this->assertSame( array( $message ), wp_list_pluck( $problems, 'message' ) );
		$this->assertSame( "blocks[0] (core/block).{$path}", $problems[0]['path'] );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, string[]>
	 */
	public static function data_lost_content(): array {
		$button = '<!-- wp:button {"text":"Book"} /-->';
		return array(
			'name of the content'   => array( ',"content":{"Titel":{"content":"Hi"}}', '', 'attributes.content.Titel', 'This pattern has no content with the name "Titel", so nobody would see it. It has: Text, Picture.' ),
			'attribute'             => array( ',"content":{"Text":{"text":"Hi"}}', '', 'attributes.content.Text.text', 'The pattern does not take "text" for this core/paragraph. It takes: content.' ),
			'closed attribute'      => array( ',"content":{"Picture":{"caption":"Hi"}}', '', 'attributes.content.Picture.caption', 'The pattern does not take "caption" for this core/image. It takes: url, alt.' ),
			'option'                => array( ',"options":{"size":"big"}', '', 'attributes.options.size', 'This pattern has no option with the name "size". It has: side, color.' ),
			'choice'                => array( ',"options":{"side":"top"}', '', 'attributes.options.side', 'This option has no choice with the value "top". It has: left, right.' ),
			'choice in a slot'      => array( ',"options":{"color":["pink"]}', '', 'attributes.options.color', 'This option has no choice with the value "array". It has: grey, pink.' ),
			'block outside of slot' => array( '', $button, 'innerBlocks[0] (core/button)', 'Blocks in a pattern must be inside of a `core/slot` block that has the `name` of a slot, so nobody would see this one. The pattern has these slots: Actions, Cards.' ),
			'name of the slot'      => array( '', "<!-- wp:slot {\"name\":\"Buttons\"} -->{$button}<!-- /wp:slot -->", 'innerBlocks[0] (core/slot).attributes.name', 'This pattern has no slot with the name "Buttons", so nobody would see the blocks in it. It has: Actions, Cards.' ),
			'too many'              => array( '', "<!-- wp:slot {\"name\":\"Actions\"} -->{$button}{$button}{$button}<!-- /wp:slot -->", 'innerBlocks[0] (core/slot)', 'This slot accepts no more than 2, but has 3 blocks.' ),
			'too few'               => array( '', '<!-- wp:slot {"name":"Cards"} --><!-- wp:block {"ref":"test/card"} /--><!-- /wp:slot -->', 'innerBlocks[0] (core/slot)', 'This slot needs 2 or more blocks, but has 1.' ),
			'other block'           => array( '', '<!-- wp:slot {"name":"Cards"} --><!-- wp:separator /--><!-- wp:block {"ref":"test/card"} /--><!-- /wp:slot -->', 'innerBlocks[0] (core/slot).innerBlocks[0] (core/separator)', 'This slot does not accept this block. Allowed are: test/card.' ),
		);
	}

	/**
	 * Nothing is saved then.
	 */
	public function test_refuses_to_create_content_that_nobody_sees() {
		$this->register_component();
		$block = static fn( string $name ): array => array(
			array(
				'name'       => 'core/block',
				'attributes' => array(
					'ref'     => 'test/component',
					'content' => array( $name => array( 'content' => 'Hi' ) ),
				),
			),
		);

		$this->assertIsString( WP_Block_Markup::create_content( $block( 'Text' ) ) );
		$this->assertWPError( WP_Block_Markup::create_content( $block( 'Texts' ) ) );
	}
}
