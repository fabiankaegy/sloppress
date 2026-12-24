<?php
/**
 * Tests for the site details.
 *
 * @package WordPress
 * @subpackage Bits
 *
 * @group bits
 * @group block-bindings
 */
class Tests_Bits_SiteDetails extends WP_UnitTestCase {

	/**
	 * @covers ::_wp_sanitize_site_details
	 */
	public function test_a_detail_keeps_its_key_when_the_label_changes() {
		update_option( 'site_details', array( $this->detail( 'Phone', '123' ) ) );
		$details             = get_option( 'site_details' );
		$details[0]['label'] = 'Telephone';
		update_option( 'site_details', $details );

		$this->assertSame(
			array(
				array(
					'key'   => 'phone',
					'label' => 'Telephone',
					'type'  => 'string',
					'value' => '123',
				),
			),
			get_option( 'site_details' )
		);
	}

	/**
	 * @covers ::_wp_sanitize_site_details
	 */
	public function test_keys_are_unique_and_readable() {
		update_option(
			'site_details',
			array(
				$this->detail( 'Phone', '1' ),
				$this->detail( 'Phone', '2' ),
				array( 'key' => 'phone' ) + $this->detail( 'Old', '3' ),
				array( 'key' => 'phone' ) + $this->detail( 'Copy', '4' ),
				$this->detail( '電話', '5' ),
				$this->detail( '???', '6' ),
			)
		);

		$this->assertSame(
			array( 'phone-2', 'phone-3', 'phone', 'copy', '電話', 'detail' ),
			array_column( get_option( 'site_details' ), 'key' )
		);
	}

	/**
	 * @dataProvider data_values
	 *
	 * @covers ::_wp_sanitize_site_details
	 *
	 * @param string $type     The type of the detail.
	 * @param string $value    The value from the form.
	 * @param string $expected The saved value.
	 */
	public function test_values_fit_their_type( string $type, string $value, string $expected ) {
		update_option( 'site_details', array( $this->detail( 'Detail', $value, $type ) ) );
		$this->assertSame( $expected, get_option( 'site_details' )[0]['value'] );
	}

	public function data_values(): array {
		return array(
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
	 * @covers ::_wp_sanitize_site_details
	 */
	public function test_an_empty_row_is_dropped_and_a_value_without_a_name_stays() {
		update_option( 'site_details', array( $this->detail( '', '' ), $this->detail( '', '€14' ) ) );

		$this->assertCount( 1, get_option( 'site_details' ) );
		$this->assertSame( '€14', get_option( 'site_details' )[0]['label'] );
	}

	/**
	 * @covers ::_wp_sanitize_site_details
	 */
	public function test_a_form_without_the_details_does_not_remove_them() {
		update_option( 'site_details', array( $this->detail( 'Phone', '123' ) ) );
		update_option( 'site_details', null );
		$this->assertSame( array( 'phone' ), array_column( get_option( 'site_details' ), 'key' ) );

		update_option( 'site_details', array() );
		$this->assertSame( array(), get_option( 'site_details' ) );
	}

	/**
	 * @covers ::_block_bindings_site_details_get_value
	 * @covers ::_block_bindings_site_details_get_fields
	 */
	public function test_details_are_bits() {
		update_option(
			'site_details',
			array(
				$this->detail( 'Name', 'Salt & Sons' ),
				$this->detail( '電話', '123' ),
				$this->detail( 'Opening', '2027-03-20', 'date' ),
				$this->detail( 'Tickets', 'https://example.com/?a=1&b=2', 'url' ),
			)
		);

		$this->assertEqualHTML(
			'<p>Salt &amp; Sons, 123, <time datetime="2027-03-20">20.3.</time>, <a href="https://example.com/?a=1&amp;b=2">Tickets</a>, gone</p>',
			$this->render(
				'<p><data class="wp-bit" value="core/site-details" data-key="name">x</data>, ' .
				'<data class="wp-bit" value="core/site-details" data-key="電話">x</data>, ' .
				'<data class="wp-bit" value="core/site-details" data-key="opening" data-format="j.n.">x</data>, ' .
				'<a href="https://example.com/#wp-bit=core/site-details&amp;key=tickets">Tickets</a>, ' .
				'<data class="wp-bit" value="core/site-details" data-key="removed">gone</data></p>'
			)
		);
	}

	/**
	 * @covers ::_wp_register_site_details_setting
	 */
	public function test_an_administrator_adds_a_detail_with_the_rest_api() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
		$request->set_param(
			'site_details',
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
			$response->get_data()['site_details']
		);
	}

	/**
	 * @covers ::_wp_register_site_details_setting
	 */
	public function test_an_editor_cannot_change_the_details() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
		$request->set_param( 'site_details', array() );

		$this->assertSame( 403, rest_get_server()->dispatch( $request )->get_status() );
	}

	/**
	 * @covers ::_wp_site_details_field
	 */
	public function test_the_form_has_a_row_for_each_detail_and_an_empty_one() {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		update_option( 'site_details', array( $this->detail( '"Quoted"', '2027-03-20', 'date' ) ) );

		$form = new WP_HTML_Tag_Processor( get_echo( '_wp_site_details_field' ) );
		$rows = array();
		while ( $form->next_tag( 'INPUT' ) ) {
			$rows[ $form->get_attribute( 'name' ) ] = array( $form->get_attribute( 'type' ), $form->get_attribute( 'value' ) );
		}

		$this->assertSame(
			array(
				'site_details[0][key]'   => array( 'hidden', 'quoted' ),
				'site_details[0][label]' => array( 'text', '"Quoted"' ),
				'site_details[0][value]' => array( 'date', '2027-03-20' ),
				'site_details[1][key]'   => array( 'hidden', '' ),
				'site_details[1][label]' => array( 'text', '' ),
				'site_details[1][value]' => array( 'text', '' ),
			),
			$rows
		);
	}

	private function detail( string $label, string $value, string $type = 'string' ): array {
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
