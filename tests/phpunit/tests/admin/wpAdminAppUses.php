<?php
/**
 * Tests for "Used by" in the lists of the admin app.
 *
 * @package WordPress
 * @group admin
 *
 * @covers ::wp_admin_app_get_uses
 */
class Tests_Admin_WpAdminAppUses extends WP_UnitTestCase {

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	public function test_returns_the_uses_of_each_item() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$used = (string) self::factory()->post->create( array( 'post_type' => 'wp_block' ) );
		$free = (string) self::factory()->post->create( array( 'post_type' => 'wp_block' ) );
		self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => "<!-- wp:block {\"ref\":$used} /-->",
			)
		);

		$uses = wp_admin_app_get_uses( 'wp_block', wp_create_nonce( 'admin-app-posts-wp_block' ), array( $used, $free, 'no/pattern' ) );

		$this->assertSame( array( $used, $free, 'no/pattern' ), array_column( $uses, 'id' ) );
		$this->assertSame( 'used', $uses[0]['usedBy']['state'] );
		$this->assertSame( '1 page', $uses[0]['usedBy']['places'][0]['label'] );
		$this->assertSame( 0, $uses[1]['usedBy']['total'] );
		$this->assertNull( $uses[2]['usedBy'] );
	}

	public function test_a_subscriber_gets_nothing() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->expectException( RuntimeException::class );
		wp_admin_app_get_uses( 'wp_block', wp_create_nonce( 'admin-app-posts-wp_block' ), array( '1' ) );
	}
}
