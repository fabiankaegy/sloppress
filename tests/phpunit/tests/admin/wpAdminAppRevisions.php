<?php
/**
 * Tests for the revisions in the admin app.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 *
 * @requires PHP >= 8.4
 */
class Tests_Admin_WpAdminAppRevisions extends WP_UnitTestCase {

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/revision.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-admin-app-screen.php';
	}

	public function tear_down() {
		unset( $GLOBALS['post'], $GLOBALS['wp_scripts'] );
		parent::tear_down();
	}

	/**
	 * Creates a post with three revisions, and gives them to the script as `revision.php` does.
	 *
	 * @param int|null $from The place of the revision to compare with.
	 * @return int[] The IDs of the revisions, from old to new.
	 */
	private function prepare( $from = null ) {
		$post_id = self::factory()->post->create( array( 'post_content' => 'Text 0' ) );
		foreach ( array( 1, 2, 3 ) as $number ) {
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => "Text $number",
				)
			);
		}
		$ids             = array_values(
			wp_get_post_revisions(
				$post_id,
				array(
					'fields'  => 'ids',
					'order'   => 'ASC',
					'orderby' => 'ID',
				)
			)
		);
		$GLOBALS['post'] = get_post( $post_id );
		wp_enqueue_script( 'revisions' );
		wp_localize_script( 'revisions', '_wpRevisionsSettings', wp_prepare_revisions_for_js( $GLOBALS['post'], end( $ids ), null === $from ? null : $ids[ $from ] ) );
		return $ids;
	}

	/**
	 * @covers ::wp_admin_app_read_revisions
	 */
	public function test_it_has_what_the_script_has() {
		$user_id = self::factory()->user->create(
			array(
				'role'         => 'administrator',
				'display_name' => 'Ada </script>',
			)
		);
		wp_set_current_user( $user_id );
		$ids  = $this->prepare();
		$tool = wp_admin_app_read_revisions();

		$this->assertSame( $GLOBALS['post']->ID, $tool['postId'] );
		$this->assertSame( $ids, wp_list_pluck( $tool['revisions'], 'id' ) );
		$this->assertCount( 1, $tool['authors'] );
		$this->assertSame( array( false, false, true ), wp_list_pluck( $tool['revisions'], 'isCurrent' ) );
		$this->assertSame( array( $ids[1], $ids[2], false ), array( $tool['from'], $tool['to'], $tool['isCompare'] ) );
		$this->assertStringContainsString( 'action=restore', $tool['revisions'][0]['restoreUrl'] );

		// Only the first difference is there.
		$this->assertCount( 1, $tool['diffs'] );
		$this->assertSame( "$ids[1]:$ids[2]", $tool['diffs'][0]['id'] );
		$this->assertStringContainsString( '<ins>3</ins>', wp_json_encode( $tool['diffs'][0]['fields'], JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * @covers ::wp_admin_app_read_revisions
	 */
	public function test_it_compares_two() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$ids  = $this->prepare( 0 );
		$tool = wp_admin_app_read_revisions();
		$this->assertSame( array( $ids[0], $ids[2], true ), array( $tool['from'], $tool['to'], $tool['isCompare'] ) );
	}

	/**
	 * @covers ::wp_admin_app_read_revisions
	 */
	public function test_it_says_who_is_editing() {
		require_once ABSPATH . 'wp-admin/includes/post.php';
		$editor = self::factory()->user->create( array( 'display_name' => 'Grace' ) );
		wp_set_current_user( $editor );
		$this->prepare();
		wp_set_post_lock( $GLOBALS['post']->ID );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 'Grace', wp_admin_app_read_revisions()['lockedBy'] );
	}

	/**
	 * @covers ::wp_admin_app_read_revisions
	 */
	public function test_the_classic_screen_shows_without_the_data() {
		$this->assertNull( wp_admin_app_read_revisions() );
	}
}
