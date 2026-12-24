<?php

/**
 * @group admin
 * @group upgrade
 *
 * @covers ::dismiss_core_update
 * @covers ::undismiss_core_update
 */
class Admin_Includes_Update_DismissCoreUpdate_Test extends WP_UnitTestCase {

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/update.php';
	}

	/**
	 * PHP reports a deprecation when the first one is added to `false`, and that breaks the
	 * redirect after it on sites that display errors.
	 */
	public function test_hides_the_first_update() {
		delete_site_option( 'dismissed_update_core' );
		$update = (object) array(
			'current' => '99.0',
			'locale'  => 'de_DE',
		);

		$this->assertTrue( dismiss_core_update( $update ) );
		$this->assertSame( array( '99.0|de_DE' => true ), get_site_option( 'dismissed_update_core' ) );

		$this->assertTrue( undismiss_core_update( '99.0', 'de_DE' ) );
		$this->assertSame( array(), get_site_option( 'dismissed_update_core' ) );
	}
}
