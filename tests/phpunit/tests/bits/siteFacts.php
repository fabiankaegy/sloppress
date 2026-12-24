<?php
/**
 * Tests for the site facts.
 *
 * @package WordPress
 * @subpackage Bits
 *
 * @group bits
 * @group block-bindings
 */
class Tests_Bits_SiteFacts extends WP_UnitTestCase {

	/**
	 * @covers ::_wp_sanitize_site_facts
	 */
	public function test_a_fact_keeps_its_key_when_the_label_changes() {
		update_option( 'site_facts', array( $this->fact( 'Phone', '123' ) ) );
		$facts             = get_option( 'site_facts' );
		$facts[0]['label'] = 'Telephone';
		update_option( 'site_facts', $facts );

		$this->assertSame(
			array(
				array(
					'key'   => 'phone',
					'label' => 'Telephone',
					'type'  => 'string',
					'value' => '123',
				),
			),
			get_option( 'site_facts' )
		);
	}

	/**
	 * @covers ::_wp_sanitize_site_facts
	 */
	public function test_keys_are_unique_and_readable() {
		update_option(
			'site_facts',
			array(
				$this->fact( 'Phone', '1' ),
				$this->fact( 'Phone', '2' ),
				array( 'key' => 'phone' ) + $this->fact( 'Old', '3' ),
				array( 'key' => 'phone' ) + $this->fact( 'Copy', '4' ),
				$this->fact( '電話', '5' ),
				$this->fact( '???', '6' ),
			)
		);

		$this->assertSame(
			array( 'phone-2', 'phone-3', 'phone', 'copy', '電話', 'fact' ),
			array_column( get_option( 'site_facts' ), 'key' )
		);
	}

	/**
	 * @dataProvider data_values
	 *
	 * @covers ::_wp_sanitize_site_facts
	 *
	 * @param string $type     The type of the fact.
	 * @param string $value    The value from the form.
	 * @param string $expected The saved value.
	 */
	public function test_values_fit_their_type( string $type, string $value, string $expected ) {
		update_option( 'site_facts', array( $this->fact( 'Fact', $value, $type ) ) );
		$this->assertSame( $expected, get_option( 'site_facts' )[0]['value'] );
	}

	public function data_values(): array {
		return array(
			'text with a single sign'  => array( 'string', '< 5 kg', '< 5 kg' ),
			'text without elements'    => array( 'string', 'A <b>bold</b> & new day', 'A bold & new day' ),
			'date'                     => array( 'date', '2027-03-20', '2027-03-20' ),
			'date from a text field'   => array( 'date', 'March 20, 2027', '2027-03-20' ),
			'text that is not a date'  => array( 'date', 'soon', '' ),
			'empty date'               => array( 'date', '', '' ),
			'address without a scheme' => array( 'url', 'example.com/a?b=1&c=2', 'http://example.com/a?b=1&c=2' ),
			'phone number to call'     => array( 'url', 'tel:+123', 'tel:+123' ),
			'script'                   => array( 'url', 'javascript:alert(1)', '' ),
		);
	}

	/**
	 * @covers ::_wp_sanitize_site_facts
	 */
	public function test_an_empty_fact_is_dropped_and_a_value_without_a_name_stays() {
		update_option( 'site_facts', array( $this->fact( '', '' ), $this->fact( '', '€14' ) ) );

		$this->assertCount( 1, get_option( 'site_facts' ) );
		$this->assertSame( '€14', get_option( 'site_facts' )[0]['label'] );
	}

	/**
	 * @covers ::_block_bindings_site_facts_get_value
	 * @covers ::_block_bindings_site_facts_get_fields
	 */
	public function test_facts_are_bits() {
		update_option(
			'site_facts',
			array(
				$this->fact( 'Name', 'Salt & Sons' ),
				$this->fact( '電話', '123' ),
				$this->fact( 'Opening', '2027-03-20', 'date' ),
				$this->fact( 'Tickets', 'https://example.com/?a=1&b=2', 'url' ),
			)
		);

		$this->assertEqualHTML(
			'<p>Salt &amp; Sons, 123, <time datetime="2027-03-20">20.3.</time>, <a href="https://example.com/?a=1&amp;b=2">Tickets</a>, gone</p>',
			$this->render(
				'<p><data class="wp-bit" value="core/site-facts" data-key="name">x</data>, ' .
				'<data class="wp-bit" value="core/site-facts" data-key="電話">x</data>, ' .
				'<data class="wp-bit" value="core/site-facts" data-key="opening" data-format="j.n.">x</data>, ' .
				'<a href="https://example.com/#wp-bit=core/site-facts&amp;key=tickets">Tickets</a>, ' .
				'<data class="wp-bit" value="core/site-facts" data-key="removed">gone</data></p>'
			)
		);
	}

	/**
	 * @covers ::_wp_register_site_facts_setting
	 */
	public function test_an_administrator_adds_a_fact_with_the_rest_api() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
		$request->set_param(
			'site_facts',
			array(
				array(
					'label' => 'Phone',
					'value' => '123',
				),
			)
		);
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				array(
					'key'   => 'phone',
					'label' => 'Phone',
					'type'  => 'string',
					'value' => '123',
				),
			),
			$response->get_data()['site_facts']
		);
	}

	/**
	 * @covers ::_wp_register_site_facts_setting
	 */
	public function test_an_editor_cannot_change_the_facts() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
		$request->set_param( 'site_facts', array() );

		$this->assertSame( 403, rest_get_server()->dispatch( $request )->get_status() );
	}

	/**
	 * @dataProvider data_content
	 *
	 * @covers ::_wp_find_site_facts
	 *
	 * @param string   $content  The content of a post.
	 * @param string[] $expected The keys of the facts in it.
	 */
	public function test_finds_the_facts_in_a_post( string $content, array $expected ) {
		$this->assertSameSets( $expected, _wp_find_site_facts( $content ) );
	}

	public function data_content(): array {
		$bit = static fn( $key ) => sprintf( '<data class="wp-bit" value="core/site-facts" data-key="%s">x</data>', $key );
		return array(
			'texts in nested blocks'         => array(
				"<!-- wp:group --><div><!-- wp:paragraph --><p>{$bit( 'phone' )} {$bit( 'phone' )}</p><!-- /wp:paragraph --></div><!-- /wp:group -->{$bit( '電話' )}",
				array( 'phone', '電話' ),
			),
			'a link'                         => array(
				'<p><a href="https://example.com/#wp-bit=core/site-facts&amp;key=shop">Shop</a></p>',
				array( 'shop' ),
			),
			'an address in an attribute'     => array(
				'<!-- wp:navigation-link {"label":"Shop","url":"https://example.com/#wp-bit=core/site-facts\u0026key=my-plugin%2Fshop"} /-->',
				array( 'my-plugin/shop' ),
			),
			'a text in an attribute'         => array(
				'<!-- wp:navigation-link ' . serialize_block_attributes( array( 'label' => "Call {$bit( 'phone' )}" ) ) . ' /-->',
				array( 'phone' ),
			),
			'a whole block'                  => array(
				'<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"core/site-facts","args":{"key":"price"}}}}} --><p></p><!-- /wp:paragraph -->',
				array( 'price' ),
			),
			'other sources and broken marks' => array(
				'<p><data class="wp-bit" value="core/post-meta" data-key="a">x</data> core/site-facts <data class="wp-bit" value="core/site-facts">x</data></p>',
				array(),
			),
		);
	}

	/**
	 * @covers ::_wp_update_site_facts_of_post
	 * @covers ::_wp_count_site_facts_usage
	 */
	public function test_counts_the_places_that_use_a_fact() {
		$bit     = '<p><data class="wp-bit" value="core/site-facts" data-key="phone">x</data></p>';
		$post_id = self::factory()->post->create( array( 'post_content' => $bit . $bit ) );
		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_content' => $bit,
			)
		);
		self::factory()->post->create();
		wp_save_post_revision( $post_id );
		$this->assertSame( array( 'phone' => 2 ), _wp_count_site_facts_usage() );

		wp_trash_post( $page_id );
		$this->assertSame( array( 'phone' => 1 ), _wp_count_site_facts_usage() );
		$this->assertSame( array( 'phone' => 2 ), _wp_count_site_facts_usage( true ) );

		update_option(
			'widget_block',
			array(
				2              => array( 'content' => $bit . $bit ),
				'_multiwidget' => 1,
			)
		);
		$this->assertSame( array( 'phone' => 2 ), _wp_count_site_facts_usage() );
		update_option( 'widget_block', array( '_multiwidget' => 1 ) );

		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => '<p>Without</p>',
			)
		);
		$this->assertSame( array(), _wp_count_site_facts_usage() );
		$this->assertSame( array(), get_post_meta( $post_id, '_wp_site_fact' ) );
	}

	/**
	 * @covers ::wp_get_site_facts
	 * @covers ::_wp_sanitize_site_facts
	 */
	public function test_texts_keep_the_last_value_of_a_removed_fact() {
		update_option(
			'site_facts',
			array(
				array( 'removed' => true ) + $this->fact( 'Phone', '456' ),
				array( 'removed' => 'false' ) + $this->fact( 'Price', '€14' ),
			)
		);

		$this->assertSame( '<p>456</p>', $this->render( '<p><data class="wp-bit" value="core/site-facts" data-key="phone">123</data></p>' ) );
		$this->assertSame( array( 'price' ), array_keys( wp_get_site_facts() ) );
		$this->assertSame( array( 'phone', 'price' ), array_keys( wp_get_site_facts( true ) ) );
		$this->assertSame(
			array(
				'Phone' => true,
				'Price' => false,
			),
			array_column( get_block_bindings_source( 'core/site-facts' )->get_fields(), 'removed', 'label' ),
			'The content can still use the field, but it is not offered.'
		);
	}

	/**
	 * The list of values for agents has every source that fits this.
	 *
	 * @covers ::_register_block_bindings_site_facts_source
	 */
	public function test_the_source_has_fields_and_needs_no_context() {
		$source = get_block_bindings_source( 'core/site-facts' );

		$this->assertIsArray( $source->get_fields() );
		$this->assertEmpty( $source->uses_context );
	}

	/**
	 * @covers ::wp_register_site_fact
	 * @covers ::wp_unregister_site_fact
	 */
	public function test_a_plugin_adds_a_fact() {
		$this->assertTrue(
			wp_register_site_fact(
				'my-plugin/members',
				array(
					'label'              => 'Members',
					'get_value_callback' => static fn() => 1200,
				)
			)
		);
		$html = '<p><data class="wp-bit" value="core/site-facts" data-key="my-plugin/members">many</data></p>';
		$this->assertSame( '<p>1200</p>', $this->render( $html ) );

		// It is not a setting of the site.
		$this->assertSame( array(), get_option( 'site_facts' ) );

		$this->assertTrue( wp_unregister_site_fact( 'my-plugin/members' ) );
		$this->assertFalse( wp_unregister_site_fact( 'my-plugin/members' ) );
		$this->assertSame( '<p>many</p>', $this->render( $html ) );
	}

	/**
	 * @covers ::wp_register_site_fact
	 *
	 * @expectedIncorrectUsage wp_register_site_fact
	 */
	public function test_the_key_of_a_plugin_needs_a_prefix() {
		$this->assertFalse(
			wp_register_site_fact(
				'members',
				array(
					'label'              => 'Members',
					'get_value_callback' => '__return_empty_string',
				)
			)
		);
	}

	private function fact( string $label, string $value, string $type = 'string' ): array {
		return compact( 'label', 'type', 'value' );
	}

	private function render( string $html ): string {
		return ( new WP_Block(
			array(
				'blockName'    => 'core/html',
				'attrs'        => array(),
				'innerBlocks'  => array(),
				'innerHTML'    => $html,
				'innerContent' => array( $html ),
			)
		) )->render();
	}
}
