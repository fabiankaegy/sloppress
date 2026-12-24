<?php

/**
 * Tests the Site Facts screen of the admin app.
 *
 * @group admin
 * @group admin-app
 * @group bits
 *
 * @requires PHP 8.4
 */
class Tests_Admin_WpAdminAppSiteFacts extends WP_UnitTestCase {

	/**
	 * The nonce of the screen.
	 *
	 * @var string
	 */
	private $nonce;

	public static function wpSetUpBeforeClass() {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'dashboard' );
		wp_admin_app_register_site_facts();
		$this->nonce = wp_create_nonce( 'admin-app-site-facts' );
	}

	public function tear_down() {
		unset( $GLOBALS['wp_admin_app_pages'], $GLOBALS['submenu'], $_GET['fact'] );
		wp_unregister_site_fact( 'test/broken' );
		parent::tear_down();
	}

	private function save( $label, $value, $type = 'string', $key = '', $position = 0 ) {
		return wp_admin_app_save_site_fact( $this->nonce, compact( 'key', 'label', 'type', 'value' ), $position );
	}

	private function get_labels() {
		return wp_list_pluck( get_option( 'site_facts' ), 'label' );
	}

	/**
	 * @covers ::wp_admin_app_save_site_fact
	 */
	public function test_adds_changes_and_renames_a_fact() {
		$this->assertSame( 'phone', $this->save( 'Phone', '123' )['key'] );
		$this->assertSame( 'price', $this->save( 'Price', '€14' )['key'] );
		$this->assertSame( array( 'Price', 'Phone' ), $this->get_labels(), 'A new fact is the first one.' );

		$this->assertSame( 'phone', $this->save( 'Telephone', '456', 'string', 'phone' )['key'] );
		$this->assertSame( array( 'Price', 'Telephone' ), $this->get_labels() );
		$this->assertSame( '456', wp_get_site_fact_value( 'phone' ) );
	}

	/**
	 * @covers ::wp_admin_app_remove_site_fact
	 * @covers ::wp_admin_app_save_site_fact
	 */
	public function test_a_removed_fact_comes_back_where_it_was() {
		foreach ( array( 'C', 'B', 'A' ) as $label ) {
			$this->save( $label, '1' );
		}
		wp_admin_app_remove_site_fact( $this->nonce, 'b' );
		$this->assertSame( array( 'A', 'C' ), $this->get_labels() );

		$this->assertSame( 'b', $this->save( 'B', '1', 'string', 'b', 1 )['key'] );
		$this->assertSame( array( 'A', 'B', 'C' ), $this->get_labels() );
	}

	/**
	 * @dataProvider data_refused
	 *
	 * @covers ::wp_admin_app_save_site_fact
	 *
	 * @param string $field The field with the problem.
	 * @param string $label The name.
	 * @param string $value The value.
	 * @param string $type  The type.
	 */
	public function test_refuses_what_is_not_valid( $field, $label, $value, $type ) {
		$result = $this->save( $label, $value, $type );

		$this->assertSame( $field, $result['field'] );
		$this->assertNotEmpty( $result['error'] );
		$this->assertSame( array(), get_option( 'site_facts' ) );
	}

	public function data_refused() {
		return array(
			'no name'             => array( 'label', ' ', '123', 'string' ),
			'no value'            => array( 'value', 'Phone', '', 'string' ),
			'not a date'          => array( 'value', 'Opening', 'soon', 'date' ),
			'not an address'      => array( 'value', 'Shop', 'our shop', 'url' ),
			'a dangerous address' => array( 'value', 'Shop', 'javascript:alert(1)', 'url' ),
		);
	}

	/**
	 * @covers ::wp_admin_app_get_site_facts
	 * @covers ::wp_admin_app_get_site_fact_places
	 */
	public function test_shows_where_a_fact_is_used() {
		$this->save( 'Phone', '123' );
		$post_id = self::factory()->post->create(
			array(
				'post_title'   => 'Tom & Jerry',
				'post_type'    => 'page',
				'post_content' => '<p><data class="wp-bit" value="core/site-facts" data-key="phone">x</data></p>',
			)
		);

		$this->assertSame( 1, wp_admin_app_get_site_facts()['facts'][0]['places'] );
		$this->assertSame(
			array(
				array(
					'id'    => "post-$post_id",
					'title' => 'Tom & Jerry',
					'type'  => 'Page',
					'url'   => get_edit_post_link( $post_id, 'raw' ),
				),
			),
			wp_admin_app_get_site_fact_places( $this->nonce, 'phone' )
		);
	}

	/**
	 * @covers ::wp_admin_app_get_site_fact_places
	 */
	public function test_shows_that_a_widget_uses_a_fact() {
		$this->save( 'Phone', '123' );
		update_option( 'widget_block', array( 2 => array( 'content' => '<p>Call <data class="wp-bit" value="core/site-facts" data-key="phone">x</data></p>' ) ) );

		$this->assertSame( 1, wp_admin_app_get_site_facts()['facts'][0]['places'] );
		$place = wp_admin_app_get_site_fact_places( $this->nonce, 'phone' )[0];
		$this->assertSame( 'Call 123', $place['title'] );
		$this->assertSame( 'Widget', $place['type'] );
	}

	/**
	 * @covers ::wp_admin_app_remove_site_fact
	 * @covers ::wp_admin_app_save_site_fact
	 * @covers ::wp_admin_app_split_site_facts
	 */
	public function test_a_removed_fact_stays_for_as_long_as_something_uses_it() {
		$this->save( 'Price', '€14' );
		$this->save( 'Phone', '456' );
		$post_id = self::factory()->post->create( array( 'post_content' => '<p><data class="wp-bit" value="core/site-facts" data-key="phone">123</data></p>' ) );
		$this->save( 'Phone', '789', 'string', 'phone' );

		wp_admin_app_remove_site_fact( $this->nonce, 'phone' );
		$this->assertSame( array( 'Price' ), wp_list_pluck( wp_admin_app_get_site_facts()['facts'], 'label' ) );
		$this->assertSame( '789', wp_get_site_fact_value( 'phone' ) );

		// A new fact with the same name is another one.
		$this->assertSame( 'phone-2', $this->save( 'Phone', '000' )['key'] );
		wp_admin_app_remove_site_fact( $this->nonce, 'phone-2' );
		$this->assertNull( wp_get_site_fact_value( 'phone-2' ), 'Nothing uses it.' );

		// Undo.
		$this->save( 'Phone', '789', 'string', 'phone', 0 );
		$this->assertSame( array( 'Phone', 'Price' ), wp_list_pluck( wp_admin_app_get_site_facts()['facts'], 'label' ) );
		$this->assertArrayNotHasKey( 'removed', get_option( 'site_facts' )[0] );

		// A post in the trash can come back.
		wp_admin_app_remove_site_fact( $this->nonce, 'phone' );
		wp_trash_post( $post_id );
		$this->save( 'Price', '€15', 'string', 'price' );
		$this->assertSame( '789', wp_get_site_fact_value( 'phone' ) );

		wp_delete_post( $post_id, true );
		$this->save( 'Price', '€16', 'string', 'price' );
		$this->assertNull( wp_get_site_fact_value( 'phone' ) );
	}

	/**
	 * @covers ::wp_admin_app_get_site_facts
	 */
	public function test_a_fact_of_a_plugin_is_read_only_and_can_fail() {
		wp_register_site_fact(
			'test/broken',
			array(
				'label'              => 'Broken',
				'get_value_callback' => static function () {
					throw new Exception( 'Broken' );
				},
			)
		);
		$log  = ini_set( 'error_log', '/dev/null' );
		$fact = wp_admin_app_get_site_facts()['facts'][0];
		ini_set( 'error_log', $log );

		$this->assertTrue( $fact['isReadOnly'] );
		$this->assertSame( '', $fact['value'] );
	}

	/**
	 * @dataProvider data_requests
	 *
	 * @covers ::wp_admin_app_check_site_facts_request
	 *
	 * @param string $role     The role of the user.
	 * @param bool   $is_valid Whether the nonce is the one of the screen.
	 */
	public function test_refuses_other_requests( $role, $is_valid ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		$nonce = wp_create_nonce( $is_valid ? 'admin-app-site-facts' : 'other' );

		$this->expectException( RuntimeException::class );
		wp_admin_app_remove_site_fact( $nonce, 'phone' );
	}

	public function data_requests() {
		return array(
			'an editor'     => array( 'editor', true ),
			'another nonce' => array( 'administrator', false ),
		);
	}
}
