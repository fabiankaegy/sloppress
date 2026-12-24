<?php
/**
 * Tests for bits, live values inside a sentence.
 *
 * @package WordPress
 * @subpackage Bits
 *
 * @since 7.3.0
 *
 * @group blocks
 * @group bits
 *
 * @covers ::_wp_render_block_bits
 * @covers WP_Bits_Processor
 */
class Tests_Bits_RenderBlockBits extends WP_UnitTestCase {

	private static int $author_id;
	private static int $post_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$author_id = $factory->user->create(
			array(
				'role'         => 'author',
				'display_name' => 'Ana & Bo',
			)
		);
		self::$post_id   = $factory->post->create(
			array(
				'post_title'    => 'First post',
				'post_author'   => self::$author_id,
				'post_excerpt'  => 'Goats & <em>walls</em>',
				'post_date'     => '2026-03-03 10:00:00',
				'post_category' => array(
					$factory->category->create( array( 'name' => 'News' ) ),
					$factory->category->create( array( 'name' => 'Tips' ) ),
				),
			)
		);
	}

	public function tear_down() {
		foreach ( array_keys( get_all_registered_block_bindings_sources() ) as $name ) {
			if ( str_starts_with( $name, 'test/' ) ) {
				unregister_block_bindings_source( $name );
			}
		}
		unregister_meta_key( 'post', 'price' );
		unregister_meta_key( 'post', 'event_date' );
		unregister_meta_key( 'post', 'hidden' );
		unregister_meta_key( 'post', '_protected' );
		parent::tear_down();
	}

	private function render( string $sentence, ?int $post_id = null ): string {
		$this->go_to( get_permalink( $post_id ?? self::$post_id ) );
		$GLOBALS['post'] = get_post( $post_id ?? self::$post_id );
		return $this->do_blocks( "<!-- wp:paragraph -->\n<p>$sentence</p>\n<!-- /wp:paragraph -->" );
	}

	private function do_blocks( string $content ): string {
		return str_replace( '<p class="wp-block-paragraph">', '<p>', do_blocks( $content ) );
	}

	private function register_source( $value, array $properties = array() ): void {
		register_block_bindings_source(
			'test/value',
			array(
				'label'              => 'Value',
				'get_value_callback' => is_callable( $value ) ? $value : static fn() => $value,
			) + $properties
		);
	}

	/**
	 * @dataProvider data_core_fields
	 */
	public function test_core_fields( string $bit, string $expected ) {
		update_option( 'date_format', 'F j, Y' );
		update_option( 'blogname', 'Tom & Co' );
		update_option( 'blogdescription', 'Just another site' );

		$expected = str_replace(
			array( '%author%', '%post%', '%year%' ),
			array( get_author_posts_url( self::$author_id ), get_permalink( self::$post_id ), wp_date( 'Y' ) ),
			$expected
		);

		$this->assertStringContainsString( "<p>A {$expected} B</p>", $this->render( "A $bit B" ) );
	}

	public static function data_core_fields(): array {
		return array(
			'title'              => array( '<data class="wp-bit" value="core/post-data" data-field="title">x</data>', 'First post' ),
			'linked title'       => array( '<data class="wp-bit" value="core/post-data" data-field="title" data-link="true">x</data>', '<a href="%post%">First post</a>' ),
			'author'             => array( '<data class="wp-bit" value="core/post-data" data-field="author">x</data>', 'Ana &amp; Bo' ),
			'linked author'      => array( '<data class="wp-bit" value="core/post-data" data-field="author" data-link="true">x</data>', '<a href="%author%" rel="author">Ana &amp; Bo</a>' ),
			'excerpt'            => array( '<data class="wp-bit" value="core/post-data" data-field="excerpt">x</data>', 'Goats &amp; <em>walls</em>' ),
			'image'              => array( '<data class="wp-bit" value="core/post-data" data-field="image">x</data>', 'x' ),
			'date'               => array( '<data class="wp-bit" value="core/post-data" data-field="date">x</data>', '<time datetime="2026-03-03T10:00:00+00:00">March 3, 2026</time>' ),
			'date with a format' => array( '<data class="wp-bit" value="core/post-data" data-field="date" data-format="F j">x</data>', '<time datetime="2026-03-03T10:00:00+00:00">March 3</time>' ),
			'modified date'      => array( '<data class="wp-bit" value="core/post-data" data-field="modified" data-format="Y">x</data>', '<time datetime="2026-03-03T10:00:00+00:00">2026</time>' ),
			'reading time'       => array( '<data class="wp-bit" value="core/post-data" data-field="reading-time">x</data>', '1 minute' ),
			'categories'         => array( '<data class="wp-bit" value="core/post-data" data-field="terms" data-taxonomy="category">x</data>', 'News and Tips' ),
			'no tags'            => array( '<data class="wp-bit" value="core/post-data" data-field="terms" data-taxonomy="post_tag">x</data>', '' ),
			'unknown taxonomy'   => array( '<data class="wp-bit" value="core/post-data" data-field="terms" data-taxonomy="nope">x</data>', 'x' ),
			'unknown field'      => array( '<data class="wp-bit" value="core/post-data" data-field="password">x</data>', 'x' ),
			'site title'         => array( '<data class="wp-bit" value="core/site-data" data-field="title">x</data>', 'Tom &amp; Co' ),
			'tagline'            => array( '<data class="wp-bit" value="core/site-data" data-field="tagline">x</data>', 'Just another site' ),
			'year'               => array( '<data class="wp-bit" value="core/site-data" data-field="year">x</data>', '%year%' ),
			'years'              => array( '<data class="wp-bit" value="core/site-data" data-field="year" data-start-year="2019">x</data>', '2019–%year%' ),
			'invalid start year' => array( '<data class="wp-bit" value="core/site-data" data-field="year" data-start-year="soon">x</data>', '%year%' ),
			'future start year'  => array( '<data class="wp-bit" value="core/site-data" data-field="year" data-start-year="9999">x</data>', '%year%' ),
		);
	}

	/**
	 * @dataProvider data_values
	 */
	public function test_value_is_safe_inside_a_sentence( $value, string $expected, string $sentence = '%s' ) {
		$this->register_source( $value );
		$bit = '<data class="wp-bit" value="test/value">fallback</data>';

		$this->assertStringContainsString( '<p>' . sprintf( $sentence, $expected ) . ' end</p>', $this->render( sprintf( $sentence, $bit ) . ' end' ) );
	}

	public static function data_values(): array {
		return array(
			'text'                      => array( 'Fish & chips', 'Fish &amp; chips' ),
			'integer'                   => array( 0, '0' ),
			'float'                     => array( 1.5, '1.5' ),
			'empty'                     => array( '', '' ),
			'nothing'                   => array( null, 'fallback' ),
			'boolean'                   => array( true, 'fallback' ),
			'list'                      => array( array( 'a', 'b', 'c' ), 'a, b, and c' ),
			'nested list'               => array( array( array( 'a' ) ), 'fallback' ),
			'script'                    => array( 'a<script>alert(1)</script>', 'a' ),
			'event handler'             => array( '<em onclick="alert(1)">a</em>', '<em>a</em>' ),
			'javascript link'           => array( '<a href="javascript:alert(1)">a</a>', '<a href="alert(1)">a</a>' ),
			'block element'             => array( '<div>a</div></p><h1>b</h1>', 'ab' ),
			'unclosed element'          => array( '<strong>a', '<strong>a</strong>' ),
			'stray closing tag'         => array( 'a</strong></em>', 'a', '<strong>%s</strong>' ),
			'another bit'               => array( '<data class="wp-bit" value="test/value">b</data>', 'b' ),
			'link inside a link'        => array( '<a href="https://example.org">a</a>', 'a', '<a href="/">%s</a>' ),
			'link after a link'         => array( '<a href="https://example.org">a</a>', '<a href="https://example.org">a</a>', '<a href="/">x</a> %s' ),
			'replacement special chars' => array( '$1 \\0 \\1', '$1 \\0 \\1' ),
		);
	}

	/**
	 * @dataProvider data_markup
	 */
	public function test_markup( string $sentence, string $expected ) {
		$this->register_source( static fn( $args ) => 'v' . implode( ',', $args ) );

		$html = $this->render( $sentence );
		$this->assertStringContainsString( ">{$expected}</p>", $html );
		$this->assertStringNotContainsString( 'wp-bit', $html );
	}

	public static function data_markup(): array {
		return array(
			'special characters in attributes'  => array( '<data class="wp-bit" value="test/value" data-a="</data> > \'">x</data>.', 'v &gt; \'.' ),
			'other classes and attribute order' => array( '<DATA value=test/value id="a" class="b wp-bit c">x</DATA>.', 'v.' ),
			'fallback with elements'            => array( '<data class="wp-bit" value="test/none">a <b>b</b> &amp; c<img src=x></data>.', 'a b &amp; c.' ),
			'without a source'                  => array( '<data class="wp-bit">x</data>.', 'x.' ),
			'without a closing tag'             => array( '<data class="wp-bit" value="test/value">a <data class="wp-bit" value="test/value">b', 'a b' ),
			'inside a bit'                      => array( '<data class="wp-bit" value="test/none">a <data class="wp-bit" value="test/value">b</data>.', 'a b.' ),
			'two'                               => array( '<data class="wp-bit" value="test/value" data-a="1">x</data><data class="wp-bit" value="test/value" data-a="2">y</data>', 'v1v2' ),
			'inside a comment'                  => array( '<!-- <data class=""> --><data class="wp-bit" value="test/value">x</data>', '<!-- <data class=""> -->v' ),
		);
	}

	public function test_other_data_elements_and_classes_stay() {
		$sentence = '<data value="1">one</data> <span class="wp-bit">a</span> <data class="wp-bits">b</data>';
		$this->assertStringContainsString( $sentence, $this->render( $sentence ) );
	}

	public function test_settings_are_declared_and_typed() {
		$seen = null;
		$this->register_source(
			static function ( $args ) use ( &$seen ) {
				$seen = $args;
				return 'v';
			},
			array(
				'fields' => array(
					array(
						'args'     => array( 'field' => 'price' ),
						'settings' => array(
							'currency'  => array(
								'default'  => 'EUR',
								'elements' => array(
									array(
										'value' => 'EUR',
										'label' => 'Euro',
									),
									array(
										'value' => 'USD',
										'label' => 'US dollar',
									),
								),
							),
							'maxDigits' => array( 'type' => 'integer' ),
							'isShort'   => array( 'type' => 'boolean' ),
						),
					),
				),
			)
		);

		$this->render( '<data class="wp-bit" value="test/value" data-field="price" data-currency="USD" data-max-digits="2" data-is-short data-secret="1">x</data>' );
		$this->assertSame(
			array(
				'field'     => 'price',
				'currency'  => 'USD',
				'maxDigits' => 2,
				'isShort'   => true,
			),
			$seen
		);

		$this->render( '<data class="wp-bit" value="test/value" data-field="price" data-currency="GBP" data-max-digits="many" data-is-short="false">x</data>' );
		$this->assertSame(
			array(
				'field'     => 'price',
				'currency'  => 'EUR',
				'maxDigits' => null,
				'isShort'   => false,
			),
			$seen
		);

		$seen = null;
		$this->assertStringContainsString( '<p>x</p>', $this->render( '<data class="wp-bit" value="test/value" data-field="cost">x</data>' ) );
		$this->assertNull( $seen, 'A field that the source does not declare should not reach it.' );
	}

	public function test_post_meta() {
		register_post_meta(
			'post',
			'price',
			array(
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
			)
		);
		register_post_meta(
			'post',
			'event_date',
			array(
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => array( 'schema' => array( 'format' => 'date' ) ),
			)
		);
		register_post_meta( 'post', 'hidden', array( 'single' => true ) );
		register_post_meta(
			'post',
			'_protected',
			array(
				'single'       => true,
				'show_in_rest' => true,
			)
		);
		foreach ( array( 'price', 'hidden', '_protected', 'unregistered' ) as $key ) {
			update_post_meta( self::$post_id, $key, "$key value" );
		}
		update_post_meta( self::$post_id, 'event_date', '2027-01-15' );

		$html = $this->render( '<data class="wp-bit" value="core/post-meta" data-key="price">1</data>|<data class="wp-bit" value="core/post-meta" data-key="hidden">2</data>|<data class="wp-bit" value="core/post-meta" data-key="_protected">3</data>|<data class="wp-bit" value="core/post-meta" data-key="unregistered">4</data>|<data class="wp-bit" value="core/post-meta" data-key="event_date" data-format="F j">5</data>' );
		$this->assertStringContainsString( '<p>price value|2|3|4|<time datetime="2027-01-15">January 15</time></p>', $html );
	}

	/**
	 * @dataProvider data_relative_dates
	 */
	public function test_relative_dates( string $modifier, string $format, string $expected ) {
		update_option( 'timezone_string', 'Pacific/Auckland' );
		$this->register_source(
			current_datetime()->modify( $modifier )->format( $format ),
			array( 'fields' => array( array( 'type' => 'date' ) ) )
		);
		$this->assertStringContainsString( ">$expected</time></p>", $this->render( '<data class="wp-bit" value="test/value" data-format="human-diff">x</data>' ) );
	}

	public static function data_relative_dates(): array {
		return array(
			'past'      => array( '-2 days', 'c', '2 days ago' ),
			'future'    => array( '+3 hours', 'c', '3 hours from now' ),
			'today'     => array( 'now', 'Y-m-d', 'today' ),
			'past day'  => array( '-3 days', 'Y-m-d', '3 days ago' ),
			'next days' => array( '+2 days', 'Y-m-d', '2 days from now' ),
		);
	}

	public function test_relative_dates_keep_counting() {
		$module = '@wordpress/block-library/bits/view';
		$source = 'value="core/post-data" data-field="date"';
		wp_dequeue_script_module( $module );

		$this->render( "<data class=\"wp-bit\" $source>x</data>" );
		$this->assertNotContains( $module, wp_script_modules()->get_queue() );

		$tag = new WP_HTML_Tag_Processor( $this->render( "<data class=\"wp-bit\" $source data-format=\"human-diff\">x</data>" ) );
		$tag->next_tag( 'TIME' );
		$context = json_decode( $tag->get_attribute( 'data-wp-context' ), true );

		$this->assertContains( $module, wp_script_modules()->get_queue() );
		$this->assertSame( 'core/bits', $tag->get_attribute( 'data-wp-interactive' ) );
		$this->assertSame( $tag->get_attribute( 'datetime' ), $context['date'] );
		$this->assertEqualsWithDelta( time(), $context['now'], 5 );

		wp_dequeue_script_module( $module );
	}

	public function test_interactive_value() {
		$value = '<span data-wp-interactive="shop" data-wp-context=\'{"id":1}\' data-wp-text="state.price" data-wp-on--click="actions.x">$5</span>';
		$this->register_source( $value );

		$this->assertEqualHTML( "<p>For $value.</p>", trim( $this->render( 'For <data class="wp-bit" value="test/value">x</data>.' ) ) );
	}

	public function test_invalid_date_keeps_the_fallback() {
		$this->register_source( 'soon', array( 'fields' => array( array( 'type' => 'date' ) ) ) );
		$this->assertStringContainsString( '<p>x</p>', $this->render( '<data class="wp-bit" value="test/value">x</data>' ) );
	}

	/**
	 * A post that the visitor may not read must not show through a bit.
	 */
	public function test_unreadable_posts_keep_the_fallback() {
		$private = self::factory()->post->create( array( 'post_status' => 'private' ) );
		$locked  = self::factory()->post->create( array( 'post_password' => 'secret' ) );
		$bit     = '<data class="wp-bit" value="core/post-data" data-field="title">x</data>';

		$this->assertStringContainsString( '<p>x</p>', $this->render( $bit, $private ) );
		$this->assertStringContainsString( '<p>x</p>', $this->render( $bit, $locked ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertStringNotContainsString( '<p>x</p>', $this->render( $bit, $private ) );
	}

	/**
	 * Every post of a loop shows its own values, and the page around the loop does not
	 * get a second try with its own post.
	 */
	public function test_query_loop_uses_the_context_of_each_post() {
		register_post_meta(
			'post',
			'price',
			array(
				'single'       => true,
				'show_in_rest' => true,
			)
		);
		$page   = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Page',
			)
		);
		$second = self::factory()->post->create(
			array(
				'post_title' => 'Second post',
				'post_date'  => '2026-03-04 10:00:00',
			)
		);
		update_post_meta( $second, 'price', '$2' );
		update_post_meta( $page, 'price', '$3' );

		$GLOBALS['post'] = get_post( $page );
		$html            = $this->do_blocks(
			'<!-- wp:query {"query":{"perPage":2,"postType":"post","order":"desc","orderBy":"date","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template -->' .
			'<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p>[<data class="wp-bit" value="core/post-data" data-field="title">x</data>|<data class="wp-bit" value="core/post-meta" data-key="price">x</data>|<data class="wp-bit" value="test/none">none</data>]</p><!-- /wp:paragraph --></div><!-- /wp:group -->' .
			'<!-- /wp:post-template --></div><!-- /wp:query --><!-- wp:paragraph --><p>[<data class="wp-bit" value="core/post-data" data-field="title">x</data>]</p><!-- /wp:paragraph -->'
		);

		preg_match_all( '/\[.*?\]/', $html, $sentences );
		$this->assertSame( array( '[Second post|$2|none]', '[First post||none]', '[Page]' ), $sentences[0] );
	}

	public function test_synced_pattern_uses_the_post_around_it() {
		$pattern         = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_content' => '<!-- wp:paragraph --><p>By <data class="wp-bit" value="core/post-data" data-field="author">x</data></p><!-- /wp:paragraph -->',
			)
		);
		$GLOBALS['post'] = get_post( self::$post_id );
		$this->assertStringContainsString( '<p>By Ana &amp; Bo</p>', $this->do_blocks( "<!-- wp:block {\"ref\":$pattern} /-->" ) );
	}

	public function test_bits_in_the_attributes_of_a_dynamic_block() {
		update_option( 'blogname', 'Tom & Co' );
		$attributes = wp_json_encode( array( 'content' => 'More on <data class="wp-bit" value="core/site-data" data-field="title">x</data>' ), JSON_HEX_TAG | JSON_HEX_QUOT | JSON_HEX_AMP );
		$this->assertStringContainsString( 'More on Tom &amp; Co', $this->render( '<!-- /wp:paragraph --><!-- wp:read-more ' . $attributes . ' /--><!-- wp:paragraph -->' ) );
	}

	public function test_excerpt_feed_and_rest() {
		$post_id = self::factory()->post->create(
			array(
				'post_author'  => self::$author_id,
				'post_excerpt' => '',
				'post_content' => '<!-- wp:paragraph --><p>By <data class="wp-bit" value="core/post-data" data-field="author">x</data>.</p><!-- /wp:paragraph -->',
			)
		);
		$this->go_to( get_permalink( $post_id ) );
		the_post();

		$this->assertSame( 'By Ana &amp; Bo.', get_the_excerpt() );
		$this->assertStringContainsString( '>By Ana &amp; Bo.</p>', get_the_content_feed( 'rss2' ) );

		$response = rest_do_request( new WP_REST_Request( 'GET', "/wp/v2/posts/$post_id" ) );
		$this->assertStringContainsString( '>By Ana &amp; Bo.</p>', $response->get_data()['content']['rendered'] );
	}

	public function test_a_contributor_can_save_bits() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$content = '<!-- wp:paragraph --><p>© <data class="wp-bit" data-field="year" data-start-year="2019" value="core/site-data">2019–2026</data></p><!-- /wp:paragraph -->';
		$post_id = wp_insert_post( wp_slash( array( 'post_content' => $content ) ) );

		$this->assertSame( $content, get_post( $post_id )->post_content );
	}

	/**
	 * @dataProvider data_links
	 */
	public function test_links( $value, string $href, ?string $expected ) {
		$this->register_source( $value, array( 'fields' => array( array( 'type' => 'url' ) ) ) );

		$this->assertSame(
			'<p>' . ( null === $expected ? '<a >x</a>' : '<a href="' . $expected . '">x</a>' ) . '</p>',
			trim( $this->render( '<a href="' . $href . '">x</a>' ) )
		);
	}

	public function data_links() {
		return array(
			'value'                      => array( 'https://example.com/?a=1&#038;b=2', 'https://old.example/#wp-bit=test%2Fvalue', 'https://example.com/?a=1&#038;b=2' ),
			'without a fallback'         => array( 'https://example.com/', '#wp-bit=test/value', 'https://example.com/' ),
			'no value'                   => array( null, 'https://old.example/?a=1&amp;b=2#wp-bit=test%2Fvalue', 'https://old.example/?a=1&#038;b=2' ),
			'no value and no fallback'   => array( null, '#wp-bit=test%2Fvalue', null ),
			'empty value'                => array( '', 'https://old.example/#wp-bit=test%2Fvalue', null ),
			'unsafe protocol'            => array( 'javascript:alert(1)', 'https://old.example/#wp-bit=test%2Fvalue', 'https://old.example/' ),
			'breaking out of attributes' => array( 'https://example.com/"><script>', 'https://old.example/#wp-bit=test%2Fvalue', 'https://example.com/script' ),
			'unknown source'             => array( 'x', 'https://old.example/#wp-bit=gone%2Fvalue&amp;a[]=1', 'https://old.example/' ),
			'other fragment'             => array( 'x', 'https://old.example/#wp-bits', 'https://old.example/#wp-bits' ),
		);
	}

	/**
	 * @covers ::_wp_render_url_bit
	 */
	public function test_an_address_outside_of_html() {
		$this->register_source( 'https://example.com/?a=1&#038;b=2', array( 'fields' => array( array( 'type' => 'url' ) ) ) );
		$block = new WP_Block( array( 'blockName' => 'core/paragraph' ) );

		$this->assertSame( 'https://example.com/?a=1&b=2', _wp_render_url_bit( 'https://old.example/#wp-bit=test/value', $block ) );
		$this->assertSame( 'https://old.example/?a=1&b=2', _wp_render_url_bit( 'https://old.example/?a=1&b=2#wp-bit=gone/value', $block ) );
		$this->assertSame( 'https://old.example/#top', _wp_render_url_bit( 'https://old.example/#top', $block ) );
	}

	public function test_only_url_fields_are_addresses() {
		update_option( 'blogname', 'https://example.com/' );

		$this->assertSame(
			'<p><a >x</a></p>',
			trim( $this->render( '<a href="#wp-bit=core/site-data&amp;field=title">x</a>' ) )
		);
	}

	public function test_links_to_values_of_the_post() {
		register_post_meta(
			'post',
			'price',
			array(
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => array( 'schema' => array( 'format' => 'uri' ) ),
			)
		);
		update_post_meta( self::$post_id, 'price', 'https://example.com/tickets' );

		$this->assertSame(
			'<p><a href="' . get_permalink( self::$post_id ) . '">a</a> <a href="https://example.com/tickets">b</a></p>',
			trim( $this->render( '<a href="#wp-bit=core/post-data&amp;field=link">a</a> <a href="#wp-bit=core/post-meta&amp;key=price">b</a>' ) )
		);
	}

	public function test_button_link() {
		$html = $this->do_blocks( '<!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link" href="#wp-bit=core/site-data&amp;field=url">Home</a></div><!-- /wp:button -->' );

		$this->assertStringContainsString( ' href="' . esc_url( home_url( '/' ) ) . '"', $html );
	}

	public function test_alternative_text_is_plain_text() {
		update_option( 'blogname', 'Tom & "Co"' );

		$html = $this->do_blocks( '<!-- wp:image {"metadata":{"bindings":{"alt":{"source":"core/site-data","args":{"field":"title"}}}}} --><figure class="wp-block-image"><img src="https://example.com/a.jpg" alt="Old"/></figure><!-- /wp:image -->' );
		$tag  = new WP_HTML_Tag_Processor( $html );
		$tag->next_tag( 'IMG' );

		$this->assertSame( get_option( 'blogname' ), str_replace( array( '&', '"' ), array( '&amp;', '&quot;' ), $tag->get_attribute( 'alt' ) ) );
	}

	public function test_a_contributor_can_save_links() {
		$link = '<a href="https://example.com/#wp-bit=core/post-meta&amp;key=price">x</a>';

		$this->assertSame( $link, wp_kses( $link, 'post' ) );
	}

	public function test_render_bit_filter() {
		$this->register_source( 'v' );
		$filter = static fn( $html, $bit ) => "<mark>{$bit['name']} $html {$bit['attributes']['a']}</mark>";
		add_filter( 'render_bit', $filter, 10, 2 );
		$html   = $this->render( '<data class="wp-bit" value="test/value" data-a="1">x</data>' );
		remove_filter( 'render_bit', $filter );

		$this->assertStringContainsString( '<p><mark>test/value v 1</mark></p>', $html );
	}
}
