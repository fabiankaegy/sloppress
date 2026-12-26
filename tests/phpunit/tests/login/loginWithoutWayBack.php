<?php
/**
 * Tests that a site can close the way back.
 *
 * It needs a constant, so it runs in a process of its own.
 *
 * @group auth
 * @group login
 *
 * @covers ::_wp_can_always_use_password
 */
class Tests_Login_LoginWithoutWayBack extends WP_UnitTestCase {
	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_nobody_can_use_a_password() {
		add_action(
			'login_methods_init',
			static function () {
				wp_register_login_method(
					'test/acme',
					array(
						'label' => 'Acme',
						'url'   => '__return_empty_string',
					)
				);
			}
		);
		$GLOBALS['wp_login_methods'] = null;
		update_option( 'login_only_with', 'test/acme' );
		$user = self::factory()->user->create_and_get(
			array(
				'user_pass' => 'password',
				'role'      => 'administrator',
			)
		);
		$this->assertInstanceOf( WP_User::class, wp_authenticate( $user->user_login, 'password' ) );

		define( 'WP_LOGIN_WITHOUT_WAY_BACK', true );
		$this->assertWPError( wp_authenticate( $user->user_login, 'password' ) );
	}
}
