<?php
/**
 * Tests the password of someone with open steps in the REST API.
 *
 * It needs a constant, so it runs in a process of its own.
 *
 * @group auth
 * @group login
 *
 * @covers ::_wp_refuse_password_with_login_steps
 */
class Tests_Login_LoginStepsRestApi extends WP_UnitTestCase {
	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_password_in_the_rest_api() {
		define( 'REST_REQUEST', true );
		$user_id = self::factory()->user->create(
			array(
				'user_login' => 'steps',
				'user_pass'  => 'password',
			)
		);

		$this->assertInstanceOf( WP_User::class, wp_authenticate( 'steps', 'password' ) );
		add_action(
			'login_steps_init',
			static function () {
				wp_register_login_step( 'test/one', array_fill_keys( array( 'is_needed', 'render', 'submit' ), '__return_true' ) );
			}
		);
		$GLOBALS['wp_login_steps'] = null;
		$result                    = wp_authenticate( 'steps', 'password' );
		$this->assertWPError( $result );
		$this->assertSame( 'login_steps_open', $result->get_error_code() );

		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		add_filter( 'application_password_is_api_request', '__return_true' );
		list( $password ) = WP_Application_Passwords::create_new_application_password( $user_id, array( 'name' => 'test' ) );
		$this->assertInstanceOf( WP_User::class, wp_authenticate( 'steps', $password ) );
		$this->assertWPError( wp_authenticate( 'steps', 'password' ), 'The one before does not count.' );

		wp_set_current_user( $user_id );
		$this->assertInstanceOf( WP_User::class, wp_authenticate( 'steps', 'password' ), 'Someone who is logged in confirms the password.' );
	}
}
