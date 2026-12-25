<?php
/**
 * Tests for the site facts: the screen that changes them, their live values, and where they are used.
 *
 * @package WordPress
 *
 * @group admin
 * @group block-bindings
 */
class Admin_wpAdminAppSiteFacts_Test extends WP_UnitTestCase {

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	public function set_up() {
		parent::set_up();
		switch_theme( 'twentytwentyfive' );
		while ( ! WP_Uses_Index::count_next() ) {
			continue;
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
	}

	private function save( $label, $value, $key = '' ) {
		return wp_admin_app_save_site_fact( compact( 'key', 'label', 'value' ) )['key'];
	}

	private function get_text( $key ) {
		return sprintf( '<!-- wp:paragraph --><p>Call <data class="wp-bit" value="core/site-facts" data-key="%s">old</data></p><!-- /wp:paragraph -->', $key );
	}

	/**
	 * @covers ::wp_admin_app_save_site_fact
	 * @covers ::wp_admin_app_get_site_facts_screen
	 */
	public function test_a_fact_keeps_its_key() {
		$this->assertSame( 'phone', $this->save( 'Phone', '123' ) );
		$this->assertSame( 'phone', $this->save( 'Telephone', '456', 'phone' ) );
		$this->assertSame( 'address', $this->save( 'Address', 'Quay 1' ) );

		$this->assertSame(
			array(
				array(
					'key'   => 'address',
					'label' => 'Address',
					'value' => 'Quay 1',
				),
				array(
					'key'   => 'phone',
					'label' => 'Telephone',
					'value' => '456',
				),
			),
			wp_admin_app_get_site_facts_screen()['facts'],
			'The facts are in the order of their names.'
		);
	}

	/**
	 * @covers ::wp_admin_app_save_site_fact
	 */
	public function test_keys_are_unique_and_never_numbers() {
		$keys = array();
		foreach ( array( 'Phone', 'Phone', '電話', '2027', '2027', '???' ) as $label ) {
			$keys[] = $this->save( $label, 'x' );
		}
		$this->assertSame( array( 'phone', 'phone-2', '電話', 'fact-2027', 'fact-2027-2', 'fact' ), $keys );
	}

	/**
	 * @covers ::wp_admin_app_save_site_fact
	 */
	public function test_values_are_plain_text_and_required() {
		$this->save( 'Weight', " < 5 kg &\n <b>light</b> " );
		$this->assertSame( '< 5 kg & <b>light</b>', wp_get_site_facts()['weight']['value'] );
		$this->assertStringContainsString( 'Call &lt; 5 kg &amp; &lt;b&gt;light&lt;/b&gt;</p>', do_blocks( $this->get_text( 'weight' ) ) );

		$this->assertSame( array( 'label', 'value' ), array_keys( wp_admin_app_save_site_fact( array( 'value' => array( 'x' ) ) )['errors'] ) );
		$this->assertSame( array( 'value' ), array_keys( wp_admin_app_save_site_fact( array( 'label' => 'A' ) )['errors'] ) );
		$this->assertCount( 1, wp_get_site_facts() );
	}

	/**
	 * @covers ::wp_admin_app_register_site_facts_functions
	 */
	public function test_functions_check_the_user() {
		wp_admin_app_register_site_facts_functions();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$fact = array(
			'label' => 'Phone',
			'value' => '1',
		);
		$this->assertSame( 'not_allowed', wp_admin_app_call_function( 'site-facts/save', array( $fact ) )->get_error_code() );
		$this->assertSame( 'not_allowed', wp_admin_app_call_function( 'site-facts/delete', array( 'phone' ) )->get_error_code() );
		$this->assertFalse( _wp_current_user_can_get_uses( 'site_fact', 'phone' ) );
	}

	/**
	 * @covers ::_block_bindings_site_facts_get_value
	 */
	public function test_texts_and_blocks_show_the_current_value() {
		$this->save( 'Phone', '1 & 2' );
		$bound = '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"core/site-facts","args":{"key":"phone"}}}}} --><p>old</p><!-- /wp:paragraph -->';

		$this->assertStringContainsString( 'Call 1 &amp; 2</p>', do_blocks( $this->get_text( 'phone' ) ) );
		$this->assertStringContainsString( '>1 &amp; 2</p>', do_blocks( $bound ) );
		$this->assertStringContainsString( 'Call old</p>', do_blocks( $this->get_text( 'unknown' ) ) );

		$this->save( 'Phone', '3', 'phone' );
		$this->assertStringContainsString( 'Call 3</p>', do_blocks( $this->get_text( 'phone' ) ) );
	}

	/**
	 * @covers WP_Uses_Finder
	 *
	 * @dataProvider data_uses
	 *
	 * @param string $content  The content.
	 * @param array  $expected The keys.
	 */
	public function test_finds_facts( $content, $expected ) {
		$this->assertSame( $expected, WP_Uses_Finder::in_post( 'post', $content ) );
	}

	public static function data_uses() {
		$bit = '<data class="wp-bit" value="core/site-facts" data-key="phone">1</data>';
		return array(
			'a text'              => array( "<!-- wp:paragraph --><p>$bit $bit</p><!-- /wp:paragraph -->", array( 'fact:phone' ) ),
			'a binding'           => array( '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"core/site-facts","args":{"key":"phone"}}}}} --><p></p><!-- /wp:paragraph -->', array( 'fact:phone' ) ),
			'a text in a pattern' => array( '<!-- wp:block {"ref":7,"content":{"Text":{"content":' . wp_json_encode( $bit, JSON_HEX_TAG | JSON_HEX_QUOT ) . '}}} /-->', array( 'fact:phone', 'pattern:7' ) ),
			'another source'      => array( '<!-- wp:paragraph --><p>site-facts <data class="wp-bit" value="core/site-data" data-key="phone">1</data></p><!-- /wp:paragraph -->', array() ),
			'a broken binding'    => array( '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"core/site-facts","args":{"key":["a"]}}}}} --><p></p><!-- /wp:paragraph -->', array() ),
		);
	}

	/**
	 * @covers ::wp_admin_app_delete_site_fact
	 */
	public function test_a_fact_without_uses_is_gone() {
		$this->save( 'Phone', '1' );
		wp_admin_app_delete_site_fact( 'phone' );
		$this->assertSame( array(), wp_get_site_facts() );
	}

	/**
	 * @covers ::wp_admin_app_delete_site_fact
	 * @covers ::wp_get_uses
	 */
	public function test_texts_keep_the_value_of_a_deleted_fact() {
		$this->save( 'Phone', '1' );
		$post_id = self::factory()->post->create(
			array(
				'post_title'   => 'Contact',
				'post_content' => $this->get_text( 'phone' ),
			)
		);
		$uses    = wp_get_uses( 'site_fact', 'phone' );
		$this->assertSame( 'used', $uses['state'] );
		$this->assertSame( array( $post_id ), array_column( $uses['items'], 'id' ) );

		wp_admin_app_delete_site_fact( 'phone' );
		$this->assertSame( array(), wp_admin_app_get_site_facts_screen()['facts'] );
		$this->assertTrue( get_block_bindings_source( 'core/site-facts' )->get_fields()[0]['removed'] );
		$this->assertStringContainsString( 'Call 1</p>', do_blocks( $this->get_text( 'phone' ) ) );

		$this->assertSame( 'phone-2', $this->save( 'Phone', '2' ), 'Another fact with the same name does not change the old texts.' );
		$this->assertStringContainsString( 'Call 1</p>', do_blocks( $this->get_text( 'phone' ) ) );

		$this->save( 'Phone', '1', 'phone' );
		$this->assertCount( 2, wp_admin_app_get_site_facts_screen()['facts'], 'It is back after "Undo".' );
	}

	/**
	 * @covers ::wp_admin_app_delete_site_fact
	 */
	public function test_an_inactive_widget_keeps_the_value() {
		$this->save( 'Phone', '1' );
		update_option( 'widget_block', array( 2 => array( 'content' => $this->get_text( 'phone' ) ) ) );
		wp_set_sidebars_widgets( array( 'wp_inactive_widgets' => array( 'block-2' ) ) );

		$this->assertSame( 'maybe', wp_get_uses( 'site_fact', 'phone' )['state'] );
		wp_admin_app_delete_site_fact( 'phone' );
		$this->assertStringContainsString( 'Call 1</p>', do_blocks( $this->get_text( 'phone' ) ) );
	}

	/**
	 * The database takes these letters for the same.
	 *
	 * @covers ::wp_get_uses
	 */
	public function test_facts_with_similar_keys_are_different() {
		$this->save( 'は', '1' );
		$this->save( 'ば', '2' );
		self::factory()->post->create( array( 'post_content' => $this->get_text( 'は' ) ) );

		$this->assertSame( 1, wp_get_uses( 'site_fact', 'は' )['total'] );
		$this->assertSame( 0, wp_get_uses( 'site_fact', 'ば' )['total'] );
	}

	/**
	 * @covers ::_wp_find_in_theme_php
	 */
	public function test_an_ordinary_word_in_the_code_of_a_theme_is_no_use() {
		$this->save( 'Header', '1' );
		$this->assertSame( 'none', wp_get_uses( 'site_fact', 'header' )['state'] );
	}
}
