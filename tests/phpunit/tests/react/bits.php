<?php
/**
 * Tests live values in the text of components.
 *
 * The texts are attributes, so they are not in the HTML that the filter for bits gets.
 *
 * @package WordPress
 * @subpackage React
 *
 * @group react
 * @group blocks
 * @requires function _wp_render_block_bits
 *
 * @covers WordPress\React\Blocks::bits
 */
class Tests_React_Bits extends WP_UnitTestCase {

	/** What the source returns. */
	private mixed $value = 'Now';

	public function set_up() {
		parent::set_up();
		wp_register_react_app( DIR_TESTDATA . '/react/blocks' );
		$text = array( 'attributes' => array( 'text' => array( 'type' => 'string' ) ) );
		register_block_type( 'test/text', $text );
		register_block_type( 'test/query', array( 'attributes' => array( 'query' => array( 'type' => 'object' ) ) ) );
		register_block_type(
			'test/props',
			array(
				'attributes' => array(
					'text'  => array( 'type' => 'string' ),
					'items' => array( 'type' => 'array' ),
					'link'  => array( 'type' => 'object' ),
				),
			)
		);
		register_block_bindings_source(
			'test/source',
			array(
				'label'              => 'Test',
				'get_value_callback' => fn () => $this->value,
			)
		);
	}

	public function tear_down() {
		array_map( 'unregister_block_type', array( 'test/text', 'test/query', 'test/props' ) );
		unregister_block_bindings_source( 'test/source' );
		parent::tear_down();
	}

	private static function bit( string $name = 'test/source', string $attributes = '' ): string {
		return "<data class=\"wp-bit\" value=\"$name\"$attributes>Before</data>";
	}

	/** Returns the attributes that a component gets. */
	private function get_attributes( array $attributes ): array {
		$html = do_blocks( serialize_block( self::block( 'test/props', $attributes ) ) );
		$this->assertSame( 1, preg_match( '~<pre>(.*?)</pre>~s', $html, $matches ), $html );
		return json_decode( html_entity_decode( $matches[1], ENT_QUOTES | ENT_HTML5 ), true )['attributes'];
	}

	private static function block( string $name, array $attributes, array ...$inner ): array {
		return array(
			'blockName'    => $name,
			'attrs'        => $attributes,
			'innerBlocks'  => $inner,
			'innerContent' => array_fill( 0, count( $inner ), null ),
		);
	}

	public function test_texts_have_the_current_value() {
		$attributes = $this->get_attributes(
			array(
				'text'  => 'It is <em>' . self::bit() . '</em>',
				'items' => array( array( 'title' => self::bit() ), array( 'title' => 'Same' ) ),
			)
		);
		$this->assertSame( 'It is <em>Now</em>', $attributes['text'] );
		$this->assertSame( array( array( 'title' => 'Now' ), array( 'title' => 'Same' ) ), $attributes['items'] );
	}

	public function test_text_from_the_html_of_a_block_has_the_current_value() {
		$html = do_blocks( '<!-- wp:details --><details class="wp-block-details"><summary>It is ' . self::bit() . '</summary></details><!-- /wp:details -->' );
		$this->assertStringContainsString( '<summary>It is Now</summary>', $html );
	}

	/**
	 * A component puts its texts into the page as HTML, so they must be as safe as those of a paragraph.
	 *
	 * @dataProvider data_values
	 */
	public function test_values_are_as_safe_as_in_a_paragraph( mixed $value, string $expected ) {
		$this->value = $value;
		$this->assertSame( "[$expected]", $this->get_attributes( array( 'text' => '[' . self::bit() . ']' ) )['text'] );
		$this->assertStringContainsString( ">[$expected]</p>", do_blocks( '<!-- wp:paragraph --><p>[' . self::bit() . ']</p><!-- /wp:paragraph -->' ) );
	}

	public static function data_values(): array {
		return array(
			'characters of HTML' => array( 'a < b & "c"', 'a &lt; b &amp; "c"' ),
			'script'             => array( 'a<script>alert(1)</script>', 'a' ),
			'event handler'      => array( '<b onclick="alert(1)">a</b>', '<b>a</b>' ),
			'image'              => array( '<img src=x onerror=alert(1)>a', 'a' ),
			'end of the element' => array( '</p></div>a', 'a' ),
			'open element'       => array( '<strong>a', '<strong>a</strong>' ),
			'another bit'        => array( self::bit(), 'Before' ),
			'nothing'            => array( '', '' ),
			'not a text'         => array( null, 'Before' ),
		);
	}

	public function test_fallback_is_only_a_text() {
		$bit = '<data class="wp-bit" value="test/missing">&lt;img src=x onerror=alert(1)&gt;</data>';
		$this->assertSame( '&lt;img src=x onerror=alert(1)&gt;', $this->get_attributes( array( 'text' => $bit ) )['text'] );
	}

	public function test_component_that_shows_an_attribute_as_text_escapes_it() {
		$this->value = '<b>a</b> & <script>b</script>';
		$this->assertStringContainsString( '<b>&lt;b&gt;a&lt;/b&gt; &amp;amp; </b>', do_blocks( serialize_block( self::block( 'test/text', array( 'text' => self::bit() ) ) ) ) );
	}

	/**
	 * @requires function _wp_render_url_bit
	 *
	 * @dataProvider data_urls
	 */
	public function test_links_have_the_current_address( string $value, string $expected ) {
		$this->value = $value;
		$link        = array(
			'url'           => 'https://example.org/before#wp-bit=test/source&key=a',
			'opensInNewTab' => true,
		);
		$this->assertSame( array( 'url' => $expected ) + $link, $this->get_attributes( array( 'link' => $link ) )['link'] );
	}

	public static function data_urls(): array {
		return array(
			'URL'              => array( 'https://example.org/now?a=1&b=2', 'https://example.org/now?a=1&b=2' ),
			'script'           => array( 'javascript:alert(1)', 'https://example.org/before' ),
			'end of attribute' => array( 'https://example.org/"onclick="alert(1)', 'https://example.org/onclick=alert(1)' ),
			'nothing'          => array( '', '' ),
		);
	}

	/** Returns what an `Image` gets that shows the featured image of the current post. */
	private function get_featured_image( int $post ): ?array {
		$image = array( 'photo' => array( 'url' => '#wp-bit=core/post-data&field=image' ) );
		$this->go_to( get_permalink( $post ) );
		the_post();
		return $this->get_attributes( array( 'link' => $image ) )['link']['photo'];
	}

	public function test_image_is_the_featured_image_of_the_post() {
		$post  = self::factory()->post->create();
		$image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $post );
		$this->assertNull( $this->get_featured_image( $post ) );

		set_post_thumbnail( $post, $image );
		update_post_meta( $image, '_wp_attachment_image_alt', 'A field & a hill' );
		list( $url, $width, $height ) = wp_get_attachment_image_src( $image, 'large' );
		$this->assertSame(
			array(
				'id'     => $image,
				'url'    => $url,
				'alt'    => 'A field & a hill',
				'width'  => $width,
				'height' => $height,
			),
			$this->get_featured_image( $post )
		);

		wp_update_post(
			array(
				'ID'            => $post,
				'post_password' => 'goat',
			)
		);
		$this->assertNull( $this->get_featured_image( $post ), 'Only who knows the password can see it.' );
	}

	public function test_values_are_those_of_the_post_in_a_query() {
		foreach ( array( 'Alpha', 'Beta' ) as $title ) {
			self::factory()->post->create( array( 'post_title' => $title ) );
		}
		$query = self::block(
			'test/query',
			array(
				'query' => array(
					'orderBy' => 'title',
					'order'   => 'asc',
				),
			),
			self::block( 'test/text', array( 'text' => self::bit( 'core/post-data', ' data-field="title"' ) ) )
		);
		preg_match_all( '~<div><b>(\w+)</b>~', do_blocks( serialize_block( $query ) ), $texts );
		$this->assertSame( array( 'Alpha', 'Beta' ), $texts[1] );
	}
}
