<?php
/**
 * Tests for the errors in the admin app.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 *
 * @requires PHP >= 8.4
 */
class Tests_Admin_WpAdminAppErrors extends WP_UnitTestCase {

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	private function read( $message, $args = array() ) {
		list( $message, , $args ) = _wp_die_process_input( $message, '', $args );
		return wp_admin_app_read_error( $message, $args );
	}

	/**
	 * @covers ::wp_admin_app_read_error
	 */
	public function test_a_short_message_is_the_title() {
		$this->assertSame(
			array(
				'title'   => 'Sorry, you are not allowed to access this page',
				'html'    => '',
				'actions' => array(),
			),
			$this->read( 'Sorry, you are not allowed to access this page.' )
		);
	}

	/**
	 * @covers ::wp_admin_app_read_error
	 */
	public function test_a_heading_is_the_title() {
		$error = $this->read( '<h1>You need a higher level of permission.</h1><p>Sorry, you are not allowed to list <em>users</em>.</p>' );

		$this->assertSame( 'You need a higher level of permission', $error['title'] );
		$this->assertSame( '<p>Sorry, you are not allowed to list <em>users</em>.</p>', $error['html'] );
	}

	/**
	 * This is how wp_nonce_ays() does it.
	 *
	 * @covers ::wp_admin_app_read_error
	 */
	public function test_a_link_that_is_alone_is_a_button() {
		$error = $this->read(
			'The link you followed has expired.</p><p><a href="/wp-admin/edit.php?a=1&amp;b=2">Please try again.</a>',
			array(
				'link_url'  => 'https://example.org/',
				'link_text' => 'Read more',
			)
		);

		$this->assertSame( 'The link you followed has expired', $error['title'] );
		$this->assertSame( '', $error['html'] );
		$this->assertSame(
			array(
				array(
					'label' => 'Read more',
					'url'   => 'https://example.org/',
				),
				array(
					'label' => 'Please try again',
					'url'   => '/wp-admin/edit.php?a=1&b=2',
				),
			),
			$error['actions']
		);
	}

	/**
	 * @covers ::wp_admin_app_read_error
	 */
	public function test_a_message_with_a_link_in_it_stays_whole() {
		$message = 'The <a href="https://example.org/">Press This</a> plugin is required.';
		$error   = $this->read( $message . '<script>alert( 1 )</script>' );

		$this->assertSame( 'Something went wrong', $error['title'] );
		$this->assertStringContainsString( $message, $error['html'] );
		$this->assertStringNotContainsString( '<script', $error['html'] );
	}

	/**
	 * @covers ::wp_admin_app_read_error
	 */
	public function test_shows_all_messages_of_an_error() {
		$error = new WP_Error( 'one', 'The first.' );
		$error->add( 'two', 'The <b>second</b>.' );

		$this->assertSame( '<p>The second.</p>', $this->read( $error )['html'] );
	}

	/**
	 * @covers ::wp_admin_app_filter_die_handler
	 */
	public function test_the_handler_of_a_plugin_stays() {
		$this->assertSame( 'acme_die', wp_admin_app_filter_die_handler( 'acme_die' ) );
	}

	/**
	 * @covers ::wp_admin_app_can_show_error
	 */
	public function test_only_errors_with_a_menu_are_in_the_app() {
		wp_set_current_user( self::factory()->user->create() );
		unset( $GLOBALS['menu'] );
		$this->assertFalse( wp_admin_app_can_show_error() );
	}
}
