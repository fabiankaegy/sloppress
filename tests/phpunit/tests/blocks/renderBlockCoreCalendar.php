<?php
/**
 * Tests for the Calendar block.
 *
 * @package WordPress
 * @subpackage Blocks
 *
 * @group blocks
 *
 * @covers ::render_block_core_calendar
 */
class Tests_Blocks_RenderBlockCoreCalendar extends WP_UnitTestCase {

	/**
	 * `get_calendar()` does not look for posts when the page already has some, such as those of the test before.
	 */
	public function set_up() {
		parent::set_up();
		unset( $GLOBALS['posts'] );
	}

	/**
	 * Deletes the only published post for good. Without the fix, the block still expects one, and PHP reports an error.
	 */
	public function test_knows_when_the_last_post_is_deleted() {
		$post_id = self::factory()->post->create();
		$this->assertStringContainsString( '<table', render_block_core_calendar( array() ) );

		wp_delete_post( $post_id, true );
		$this->assertFalse( block_core_calendar_has_published_posts() );
		$this->assertSame( '', render_block_core_calendar( array() ) );
	}

	/**
	 * Something can delete posts without telling WordPress.
	 */
	public function test_shows_no_error_when_the_option_is_wrong() {
		update_option( 'wp_calendar_block_has_published_posts', true );
		$this->assertStringNotContainsString( '<table', render_block_core_calendar( array() ) );
	}
}
