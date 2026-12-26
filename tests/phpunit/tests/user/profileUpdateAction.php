<?php

/**
 * Tests what WordPress does on the action `profile_update`.
 *
 * @group user
 *
 * @covers ::_wp_end_connected_apps_after_profile_update
 * @covers ::_wp_check_runs_after_profile_update
 * @covers ::_wp_end_login_wait_after_new_password
 */
class Tests_User_ProfileUpdateAction extends WP_UnitTestCase {

	/**
	 * Some plugins do the action on their own, with only the ID. That was an error on the page.
	 */
	public function test_a_plugin_can_leave_out_the_user_from_before() {
		$user = self::factory()->user->create();
		// This one of upstream is only there in the admin, and needs both.
		remove_action( 'profile_update', 'default_password_nag_edit_user' );
		do_action( 'profile_update', $user );
		$this->assertSame( '', get_user_meta( $user, WP_Run_Owner::PASSWORD_META, true ), 'Nobody knows if there is a new password.' );
	}

	public function test_a_new_password_still_counts() {
		$user = self::factory()->user->create();
		wp_update_user(
			array(
				'ID'         => $user,
				'first_name' => 'Ana',
			)
		);
		$this->assertSame( '', get_user_meta( $user, WP_Run_Owner::PASSWORD_META, true ) );
		wp_update_user(
			array(
				'ID'        => $user,
				'user_pass' => 'something new',
			)
		);
		$this->assertNotSame( '', get_user_meta( $user, WP_Run_Owner::PASSWORD_META, true ) );
	}
}
