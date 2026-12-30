<?php
/**
 * Tests for the places of a value in a post.
 *
 * @package WordPress
 * @subpackage Blocks
 *
 * @since 7.3.0
 *
 * @group blocks
 *
 * @covers WP_Value_Places
 */
class Tests_Blocks_wpValuePlaces extends WP_UnitTestCase {

	/**
	 * Loads the code, which most requests do not need.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();
		WP_Block_Markup::load();
	}

	/**
	 * Finds a value in some content.
	 *
	 * @param string $value   Value.
	 * @param string $content Block markup.
	 * @param array  $post    Optional. More fields of the post.
	 * @return array[] The places, without their IDs as keys.
	 */
	private function find( string $value, string $content, array $post = array() ): array {
		return array_values( ( new WP_Value_Places( WP_Written_Value::parse( $value ) ) )->find( $this->get_post( $content, $post ) ) );
	}

	/**
	 * Writes a new value in all places that are chosen from the start.
	 *
	 * @param string $value   Value.
	 * @param string $next     New value.
	 * @param string $content Block markup.
	 * @param bool   $is_all  Optional. Whether to choose the other places too. Default false.
	 * @return string|WP_Error The new content.
	 */
	private function change( string $value, string $next, string $content, bool $is_all = false ) {
		$places = new WP_Value_Places( WP_Written_Value::parse( $value ) );
		$post   = $this->get_post( $content );
		$chosen = array_filter( $places->find( $post ), static fn( array $place ): bool => '' === $place['blocked'] && ( $is_all || '' === $place['reason'] ) );
		$this->assertNotEmpty( $chosen, 'There should be a place.' );
		$changed = $places->change( $post, WP_Written_Value::parse( $next ), array_keys( $chosen ) );
		return is_wp_error( $changed ) ? $changed : $changed['content'];
	}

	/**
	 * Returns a post that is not stored.
	 *
	 * @param string $content Content.
	 * @param array  $post    Optional. More fields.
	 * @return WP_Post Post.
	 */
	private function get_post( string $content, array $post = array() ): WP_Post {
		return new WP_Post(
			(object) (
				$post + array(
					'ID'           => 1,
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => '',
					'post_excerpt' => '',
					'post_name'    => '',
					'post_content' => $content,
					'filter'       => 'raw',
				)
			)
		);
	}

	/**
	 * @dataProvider data_change
	 *
	 * @param string $value    Value.
	 * @param string $next      New value.
	 * @param string $content  Block markup.
	 * @param string $expected Block markup after the change.
	 */
	public function test_only_the_value_changes( string $value, string $next, string $content, string $expected ) {
		$this->assertSame( $expected, $this->change( $value, $next, $content ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, string[]> Tests.
	 */
	public static function data_change(): array {
		$p = static fn( string $html ): string => "<!-- wp:paragraph -->\n<p>$html</p>\n<!-- /wp:paragraph -->";
		return array(
			'a sentence'                           => array( '240 €', '260 €', $p( 'The course is 240 € per month.' ), $p( 'The course is 260 € per month.' ) ),
			'with a tag in the middle'             => array( '240 €', '260 €', $p( 'Only <strong>240</strong> €!' ), $p( 'Only <strong>260</strong> €!' ) ),
			'with a longer number'                 => array( '240 €', '1.260 €', $p( 'Only <strong>240</strong> €!' ), $p( 'Only <strong>1.260</strong> €!' ) ),
			'over two tags'                        => array( '030 555 0100', '030 777 0199', $p( '<em>030</em> <b>555</b> <i>0100</i>' ), $p( '<em>030</em> <b>777 0199</b><i></i>' ) ),
			// The editor also saves "&euro;" as "€".
			'with character references'            => array( '240 €', '260 €', $p( 'Fish &amp; chips&nbsp;240&nbsp;&euro; &lt;' ), $p( 'Fish &amp; chips&nbsp;260&nbsp;€ &lt;' ) ),
			'twice'                                => array( '240 €', '260 €', $p( '240 € or €240' ), $p( '260 € or €260' ) ),
			'a phone number and its link'          => array(
				'030 555 0100',
				'030 555 0199',
				$p( 'Call <a href="tel:+49305550100">030 555 01 00</a> or <a href="tel:0301234">030 1234</a>.' ),
				$p( 'Call <a href="tel:+49305550199">030 555 01 99</a> or <a href="tel:0301234">030 1234</a>.' ),
			),
			'a link with other text'               => array(
				'030 555 0100',
				'030 555 0199',
				$p( '<a href="tel:+49305550100">Call us</a>' ),
				$p( '<a href="tel:+49305550199">Call us</a>' ),
			),
			'an email address'                     => array(
				'info@example.com',
				'hello@example.com',
				$p( '<a href="mailto:info@example.com?subject=Hi">info@example.com</a>' ),
				$p( '<a href="mailto:hello@example.com?subject=Hi">hello@example.com</a>' ),
			),
			'a button'                             => array(
				'030 555 0100',
				'030 555 0199',
				"<!-- wp:buttons -->\n<div class=\"wp-block-buttons\"><!-- wp:button -->\n<div class=\"wp-block-button\"><a class=\"wp-block-button__link wp-element-button\" href=\"tel:+49305550100\">Call 030 555 0100</a></div>\n<!-- /wp:button --></div>\n<!-- /wp:buttons -->",
				"<!-- wp:buttons -->\n<div class=\"wp-block-buttons\"><!-- wp:button -->\n<div class=\"wp-block-button\"><a class=\"wp-block-button__link wp-element-button\" href=\"tel:+49305550199\">Call 030 555 0199</a></div>\n<!-- /wp:button --></div>\n<!-- /wp:buttons -->",
			),
			'a table'                              => array(
				'240 €',
				'260 €',
				"<!-- wp:table -->\n<figure class=\"wp-block-table\"><table class=\"has-fixed-layout\"><tbody><tr><td>Beginners</td><td>240 €</td></tr><tr><td>Others</td><td>300 €</td></tr></tbody></table></figure>\n<!-- /wp:table -->",
				"<!-- wp:table -->\n<figure class=\"wp-block-table\"><table class=\"has-fixed-layout\"><tbody><tr><td>Beginners</td><td>260 €</td></tr><tr><td>Others</td><td>300 €</td></tr></tbody></table></figure>\n<!-- /wp:table -->",
			),
			'the alternative text of an image'     => array(
				'240 €',
				'260 €',
				"<!-- wp:image -->\n<figure class=\"wp-block-image\"><img src=\"https://example.com/a.jpg\" alt=\"Poster: 240 €\"/></figure>\n<!-- /wp:image -->",
				"<!-- wp:image -->\n<figure class=\"wp-block-image\"><img src=\"https://example.com/a.jpg\" alt=\"Poster: 260 €\"/></figure>\n<!-- /wp:image -->",
			),
			'content without blocks'               => array( '240 €', '260 €', "Our course is 240 €.\n\n<b>Now</b>", "Our course is 260 €.\n\n<b>Now</b>" ),
			'what an instance of a pattern has'    => array(
				'240 €',
				'260 €',
				'<!-- wp:block {"ref":5,"content":{"Price":{"content":"240 €"}}} /-->',
				'<!-- wp:block {"ref":5,"content":{"Price":{"content":"260 €"}}} /-->',
			),
			'not a crossed out price, nor a quote' => array(
				'240 €',
				'220 €',
				$p( '<s>240 €</s> 240 €. “It was 240 €”, says Ana.' ) . "\n\n<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\">" . $p( 'I paid 240 €.' ) . "</blockquote>\n<!-- /wp:quote -->",
				$p( '<s>240 €</s> 220 €. “It was 240 €”, says Ana.' ) . "\n\n<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\">" . $p( 'I paid 240 €.' ) . "</blockquote>\n<!-- /wp:quote -->",
			),
			'a name that is a part of the new one' => array( 'Studio Nord', 'Studio Nord Berlin', $p( 'Welcome to Studio Nord.' ), $p( 'Welcome to Studio Nord Berlin.' ) ),
		);
	}

	public function test_the_sentence_says_what_the_place_is_about() {
		$long    = str_repeat( 'Many words about the school. ', 10 );
		$content = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Beginners</h2>\n<!-- /wp:heading -->\n\n"
			. "<!-- wp:paragraph -->\n<p>240 €</p>\n<!-- /wp:paragraph -->\n\n"
			. "<!-- wp:paragraph -->\n<p>{$long}The course is approx. 240 € per month. {$long}</p>\n<!-- /wp:paragraph -->\n\n"
			. "<!-- wp:table -->\n<figure class=\"wp-block-table\"><table class=\"has-fixed-layout\"><tbody><tr><td>Others</td><td><strong>240 €</strong></td></tr></tbody></table></figure>\n<!-- /wp:table -->";

		list( $alone, $sentence, $cell ) = $this->find( '240 €', $content );

		$this->assertSame( array( '240 €', 'Beginners', 'core/paragraph' ), array( $alone['sentence'], $alone['before'], $alone['where'] ) );
		$this->assertSame( array( 'The course is approx. 240 € per month.', '' ), array( $sentence['sentence'], $sentence['before'] ) );
		$this->assertSame( 'Others | 240 €', $cell['sentence'] );
	}

	/**
	 * A screen marks the value in the sentence. Only a search for the text would find it in a longer number first.
	 *
	 * @dataProvider data_positions
	 *
	 * @param string $value    Value.
	 * @param string $html     HTML of a paragraph, or the rows of a table.
	 * @param array  $expected The sentences, with the value in brackets.
	 */
	public function test_the_position_says_where_the_value_is( string $value, string $html, array $expected ) {
		$content = str_starts_with( $html, '<tr>' )
			? "<!-- wp:table -->\n<figure class=\"wp-block-table\"><table class=\"has-fixed-layout\"><tbody>$html</tbody></table></figure>\n<!-- /wp:table -->"
			: "<!-- wp:paragraph -->\n<p>$html</p>\n<!-- /wp:paragraph -->";
		$marked  = array();
		foreach ( $this->find( $value, $content ) as $place ) {
			if ( null === $place['position'] ) {
				$marked[] = $place['sentence'];
				continue;
			}
			// Two bytes are what JavaScript counts as one.
			$text     = mb_convert_encoding( $place['sentence'], 'UTF-16LE', 'UTF-8' );
			$start    = 2 * $place['position'];
			$end      = $start + strlen( mb_convert_encoding( preg_replace( '/\s+/u', ' ', $place['written'] ), 'UTF-16LE', 'UTF-8' ) );
			$marked[] = implode( array_map( static fn( string $part ): string => mb_convert_encoding( $part, 'UTF-8', 'UTF-16LE' ), array( substr( $text, 0, $start ), "[\0", substr( $text, $start, $end - $start ), "]\0", substr( $text, $end ) ) ) );
		}
		$this->assertSame( $expected, $marked );
	}

	/**
	 * @return array[]
	 */
	public static function data_positions(): array {
		$many = str_repeat( 'many words in front of it, ', 20 );
		return array(
			'at the start'              => array( '240 €', '240 € per month.', array( '[240 €] per month.' ) ),
			'after a longer number'     => array( '240 €', 'Not 1.240 €, but <strong>240 €</strong>.', array( 'Not 1.240 €, but [240 €].' ) ),
			'a space that never breaks' => array( '240 €', "  It is\n 240&nbsp;€ now.", array( 'It is [240 €] now.' ) ),
			'after an emoji'            => array( '240 €', '👩‍🎨 Ä 240 €', array( '👩‍🎨 Ä [240 €]' ) ),
			'two in one sentence'       => array( '240 €', 'Now 240 €, then 240 € again.', array( 'Now [240 €], then 240 € again.', 'Now 240 €, then [240 €] again.' ) ),
			'after a live value'        => array( '240 €', '<data class="wp-bit" value="core/site-facts">240 €</data> or 240 €', array( '240 € or [240 €]' ) ),
			'a cut sentence'            => array( '240 €', "{$many}240 € now", array( '…words in front of it, many words in front of it, many words in front of it, [240 €] now' ) ),
			'an address'                => array( '030 5550100', '<a href="tel:+49305550100">Call us</a>', array( 'Call us' ) ),
			'a row'                     => array( '240 €', '<tr><td>1.240 €</td><td>Not 1.240 €, 240&nbsp;€</td><td>240 €</td></tr>', array( '1.240 € | Not 1.240 €, [240 €] | 240 €', '1.240 € | Not 1.240 €, 240 € | [240 €]' ) ),
			'a cell with two lines'     => array( '240 €', '<tr><td>A &amp; B</td><td>240 €<br>later 240 €</td></tr>', array( 'A & B | [240 €]later 240 €', 'A & B | 240 €later [240 €]' ) ),
		);
	}

	public function test_title_and_excerpt_have_places() {
		$places = $this->find(
			'240 €',
			'',
			array(
				'post_title'   => 'Course for 240 €',
				'post_excerpt' => 'Now 240 €.',
			)
		);
		$this->assertSame( array( 'title', 'excerpt' ), array_column( $places, 'where' ) );
	}

	/**
	 * @dataProvider data_reasons
	 *
	 * @param string $value   Value.
	 * @param string $content Block markup.
	 * @param string $reason  Why it is not chosen.
	 */
	public function test_doubtful_places_are_not_chosen( string $value, string $content, string $reason ) {
		$places = $this->find( $value, $content );
		$this->assertSame( array( $reason ), array_column( $places, 'reason' ) );
		$this->assertArrayHasKey( $reason, WP_Value_Places::get_reasons() );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, string[]> Tests.
	 */
	public static function data_reasons(): array {
		$p = static fn( string $html ): string => "<!-- wp:paragraph -->\n<p>$html</p>\n<!-- /wp:paragraph -->";
		return array(
			'a quote in a text'       => array( '240 €', $p( 'He says „Für 240 € ist das gut“.' ), 'quote' ),
			'the block for quotes'    => array( '240 €', "<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\">" . $p( '240 €' ) . "</blockquote>\n<!-- /wp:quote -->", 'quote' ),
			'a quote without a block' => array( '240 €', '<blockquote><p>240 €</p></blockquote>', 'quote' ),
			'a pull quote'            => array( '240 €', "<!-- wp:pullquote -->\n<figure class=\"wp-block-pullquote\"><blockquote><p>240 €</p></blockquote></figure>\n<!-- /wp:pullquote -->", 'quote' ),
			'crossed out'             => array( '240 €', $p( '<del>240 €</del>' ), 'crossed_out' ),
			'code'                    => array( '240 €', $p( '<code>240 €</code>' ), 'code' ),
			'a range'                 => array( '240 €', $p( '200–240 €' ), 'range' ),
			'no currency'             => array( '240 €', $p( '240' ), 'no_unit' ),
			'no area code'            => array( '030 555 0100', $p( 'Call 555 0100' ), 'no_area_code' ),
			'a longer number'         => array( '030 555 0100', $p( '030 555 0100-12' ), 'longer_number' ),
			'other capital letters'   => array( 'Studio Nord', $p( 'STUDIO NORD' ), 'case' ),
		);
	}

	/**
	 * @dataProvider data_no_places
	 *
	 * @param string $content Block markup.
	 */
	public function test_other_things_are_no_places( string $content ) {
		$this->assertSame( array(), $this->find( '240 €', $content ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, string[]> Tests.
	 */
	public static function data_no_places(): array {
		$p = static fn( string $html ): string => "<!-- wp:paragraph -->\n<p>$html</p>\n<!-- /wp:paragraph -->";
		return array(
			'other amounts'         => array( $p( '1.240 €, 2400 €, 240,50 €, 240 $, 240 people' ) ),
			'text of two cells'     => array( "<!-- wp:table -->\n<figure class=\"wp-block-table\"><table><tbody><tr><td>1</td><td>240 people</td><td>€</td></tr></tbody></table></figure>\n<!-- /wp:table -->" ),
			'a live value'          => array( $p( 'Only <data class="wp-bit" value="core/site-facts" data-key="price">240 €</data>.' ) ),
			'a connected attribute' => array( "<!-- wp:paragraph {\"metadata\":{\"bindings\":{\"content\":{\"source\":\"core/site-facts\",\"args\":{\"key\":\"price\"}}}}} -->\n<p>240 €</p>\n<!-- /wp:paragraph -->" ),
			'the address of a link' => array( $p( '<a href="https://example.com/?q=240 €">Prices</a>' ) ),
		);
	}

	public function test_locked_blocks_and_code_can_not_change() {
		$content = "<!-- wp:paragraph {\"lock\":{\"edit\":true}} -->\n<p>240 €</p>\n<!-- /wp:paragraph -->\n\n"
			. "<!-- wp:html -->\n<script type=\"application/ld+json\">{\"price\":\"240 €\"}</script>\n<!-- /wp:html -->\n\n"
			. "<!-- wp:acme/price {\"price\":\"240 €\"} /-->\n\n"
			. "<!-- wp:paragraph -->\n<p>240 €</p>\n<!-- /wp:paragraph -->";
		$places  = $this->find( '240 €', $content );

		$this->assertSame( array( 'core/paragraph', 'core/html', 'acme/price', 'core/paragraph' ), array_column( $places, 'where' ) );
		$this->assertSame( array( true, true, true, false ), array_map( 'boolval', array_column( $places, 'blocked' ) ) );

		$object  = new WP_Value_Places( WP_Written_Value::parse( '240 €' ) );
		$changed = $object->change( $this->get_post( $content ), WP_Written_Value::parse( '260 €' ), array( $places[0]['id'] ) );
		$this->assertWPError( $changed );
		$this->assertSame( 'place_blocked', $changed->get_error_code() );
	}

	/**
	 * A quote in the new value would end the attribute.
	 */
	public function test_an_attribute_of_a_shortcode_can_not_change() {
		$places = $this->find( '240 €', "<!-- wp:paragraph -->\n<p>[form price='240 €'] [note] 240 € [box title=\"a\"]240 €[/box]</p>\n<!-- /wp:paragraph -->" );
		$this->assertSame( array( true, false, false ), array_map( 'boolval', array_column( $places, 'blocked' ) ) );

		add_shortcode( 'form', '__return_empty_string' );
		$places = $this->find( '240 €', "<!-- wp:paragraph -->\n<p>[form 240 €] [form=240 €] [form]240 €[/form] [about 240 €] [form list='[' price='240 €']</p>\n<!-- /wp:paragraph -->" );
		remove_shortcode( 'form' );
		$this->assertSame( array( true, true, false, false, true ), array_map( 'boolval', array_column( $places, 'blocked' ) ) );
	}

	/**
	 * Whoever writes a post like this must not make the search slow for everybody.
	 *
	 * @dataProvider data_many_places
	 *
	 * @param string $content Content.
	 */
	public function test_many_places_in_one_text_are_quick( string $content ) {
		$start  = microtime( true );
		$places = $this->find( '240 €', $content );
		$this->assertCount( 6000, $places );
		$this->assertLessThan( 3, microtime( true ) - $start );
		$this->assertLessThan( 2000000, array_sum( array_map( 'strlen', array_column( $places, 'sentence' ) ) ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array<string, string[]> Tests.
	 */
	public static function data_many_places(): array {
		return array(
			'a text'      => array( "<!-- wp:paragraph -->\n<p>" . str_repeat( 'only 240 € now ', 6000 ) . "</p>\n<!-- /wp:paragraph -->" ),
			'brackets'    => array( "<!-- wp:paragraph -->\n<p>" . str_repeat( '[a b=240 € ', 6000 ) . "</p>\n<!-- /wp:paragraph -->" ),
			'a table row' => array( "<!-- wp:table -->\n<figure class=\"wp-block-table\"><table><tbody><tr>" . str_repeat( '<td>' . str_repeat( 'only 240 € now ', 1500 ) . '</td>', 4 ) . "</tr></tbody></table></figure>\n<!-- /wp:table -->" ),
			'many rows'   => array( "<!-- wp:table -->\n<figure class=\"wp-block-table\"><table><tbody>" . str_repeat( '<tr><td>240 € or 240 €</td></tr>', 3000 ) . "</tbody></table></figure>\n<!-- /wp:table -->" ),
			'many cells'  => array( "<!-- wp:table -->\n<figure class=\"wp-block-table\"><table><tbody><tr>" . str_repeat( '<td>240 € or 240 €</td>', 3000 ) . "</tr></tbody></table></figure>\n<!-- /wp:table -->" ),
		);
	}

	public function test_a_place_stays_the_same_when_other_blocks_change() {
		$paragraph = "<!-- wp:paragraph -->\n<p>Our course is 240 €.</p>\n<!-- /wp:paragraph -->";
		$object    = new WP_Value_Places( WP_Written_Value::parse( '240 €' ) );
		$ids       = array_keys( $object->find( $this->get_post( $paragraph ) ) );
		$other     = "<!-- wp:paragraph -->\n<p>New: 240 € for all.</p>\n<!-- /wp:paragraph -->\n\n";

		$changed = $object->change( $this->get_post( $other . $paragraph ), WP_Written_Value::parse( '260 €' ), $ids );
		$this->assertSame( $other . str_replace( '240', '260', $paragraph ), $changed['content'] );

		$changed = $object->change( $this->get_post( str_replace( 'Our', 'The', $paragraph ) ), WP_Written_Value::parse( '260 €' ), $ids );
		$this->assertWPError( $changed );
		$this->assertSame( 'content_changed', $changed->get_error_code() );
	}
}
