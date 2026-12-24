<?php
/**
 * Tests for the screens of the admin app that are only for WordPress itself.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 *
 * @requires PHP >= 8.4
 */
class Tests_Admin_WpAdminAppCorePages extends WP_UnitTestCase {

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-admin-app-screen.php';
	}

	public function set_up() {
		parent::set_up();
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $user_id );
		}
		wp_set_current_user( $user_id );
	}

	public function tear_down() {
		unset( $GLOBALS['wp_admin_app_screen'] );
		parent::tear_down();
	}

	/**
	 * Runs the file of a screen, and parses what it prints.
	 *
	 * @param string $file The file.
	 * @param array  $args The arguments in the URL.
	 * @return Dom\Element The body.
	 */
	private function read_file( $file, $args = array() ) {
		$_GET     = $args;
		$_REQUEST = $args;
		set_current_screen( basename( $file, '.php' ) );
		$content = file_get_contents( ABSPATH . "wp-admin/$file" );
		// The rest of the page is not part of this test.
		$content = preg_replace( "/^require.* '(\/admin|.*admin-(header|footer))\.php';$/m", '', $content );
		$path    = get_temp_dir() . wp_unique_filename( get_temp_dir(), $file );
		file_put_contents( $path, str_replace( '__DIR__', "ABSPATH . 'wp-admin'", $content ) );
		$html = get_echo(
			static function () use ( $path ) {
				global $wpdb, $wp_version;
				require $path;
			}
		);
		unlink( $path );
		return Dom\HTMLDocument::createFromString( "<!DOCTYPE html><meta charset=\"utf-8\"><body>$html", LIBXML_NOERROR )->body;
	}

	/**
	 * @covers ::wp_admin_app_read_authorization
	 * @covers ::wp_admin_app_read_introduction
	 */
	public function test_the_request_of_an_application_has_what_wordpress_says_about_it() {
		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		$body = $this->read_file(
			'authorize-application.php',
			array(
				'app_name'    => 'Tea & Co',
				'app_id'      => '6fcfb112-ecf6-470d-bd0c-4c445c17964b',
				'success_url' => 'https://example.com/callback?state=1&key=2',
			)
		);
		$this->assertSame( 'An application would like to connect to your account.', wp_admin_app_read_introduction( $body ) );

		$request = wp_admin_app_read_authorization( $body );
		$this->assertSame( 'Tea & Co', $request['name'] );
		$this->assertSame( 'New Application Password Name', $request['nameLabel'] );
		$this->assertSame( '6fcfb112-ecf6-470d-bd0c-4c445c17964b', $request['appId'] );
		$this->assertStringContainsString( 'identifying itself as Tea & Co access to your account?', $request['question'] );
		$this->assertSame( 'https://example.com/callback?state=1&key=2', $request['successUrl'] );
		$this->assertSame( 'example.com', $request['host'] );
		$this->assertStringContainsString( 'will be sent to an external site:', $request['result'] );
		$this->assertSame( 'Only proceed if you initiated this request.', $request['caution'] );
		$this->assertStringEndsWith( 'will be sent to example.com', $request['confirmation'] );
		$this->assertSame( wp_get_current_user()->user_login, $request['userLogin'] );
		$this->assertArrayNotHasKey( 'fields', $request['parts'] );
	}

	/**
	 * @covers ::wp_admin_app_read_authorization
	 */
	public function test_an_application_without_an_address_needs_no_confirmation_and_plugins_can_ask_for_more() {
		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		add_action(
			'wp_authorize_application_password_form',
			static function () {
				echo '<p class="form-field"><label for="reason">Reason</label><input id="reason"></p>Text';
			}
		);
		$request = wp_admin_app_read_authorization( $this->read_file( 'authorize-application.php', array( 'app_name' => 'Tea' ) ) );

		$this->assertSame( '', $request['successUrl'] );
		$this->assertSame( '', $request['host'] );
		$this->assertSame( '', $request['confirmation'] );
		$this->assertStringContainsString( 'you will be given a password', $request['result'] );
		$this->assertSame( '<p class="form-field"><label for="reason">Reason</label><input id="reason"></p>Text', $request['parts']['fields'] );
	}

	/**
	 * @covers ::wp_admin_app_read_all_settings
	 */
	public function test_options_that_the_form_would_break_can_not_change() {
		add_option( 'app_tea', 'Green & "black"' );
		add_option( 'app_lines', "\nOne\nTwo" );
		add_option( 'app_list', array( 'Green' ) );
		add_option( 'app.dots', 'Green' );
		add_option( 'action', 'Green' );
		$body    = $this->read_file( 'options.php' );
		$options = wp_admin_app_read_all_settings( $body );
		$items   = array_column( $options['items'], null, 'name' );

		$this->assertSame( 1, wp_verify_nonce( array_column( $options['fields'], 1, 0 )['_wpnonce'], 'options-options' ) );
		$this->assertSame( $body->querySelectorAll( '#all-options tr' )->length, count( $items ), 'An option is missing.' );
		$this->assertSame(
			array(
				'name'       => 'app_tea',
				'value'      => 'Green & "black"',
				'isEditable' => true,
			),
			$items['app_tea']
		);
		$this->assertStringEndsWith( "One\nTwo", $items['app_lines']['value'] );
		$this->assertTrue( $items['app_lines']['isEditable'] );
		$this->assertSame( 'SERIALIZED DATA', $items['app_list']['value'] );
		foreach ( array( 'app_list', 'app.dots', 'action' ) as $name ) {
			$this->assertFalse( $items[ $name ]['isEditable'], $name );
		}
	}

	/**
	 * @covers ::wp_admin_app_read_introduction
	 *
	 * @dataProvider data_screens_about_wordpress
	 *
	 * @param string $file The file.
	 */
	public function test_the_screens_about_wordpress_have_their_sentence_below_the_title( $file ) {
		$this->assertArrayHasKey( $file, wp_get_admin_app_screens() );
		$this->assertNotSame( '', wp_admin_app_read_introduction( $this->read_file( $file ) ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[] The arguments.
	 */
	public static function data_screens_about_wordpress() {
		return array(
			array( 'freedoms.php' ),
			array( 'privacy.php' ),
			array( 'contribute.php' ),
		);
	}
}
