<?php
/**
 * Tests for the notifications about comments that are for one person.
 *
 * @package WordPress
 * @group notices
 *
 * @covers ::_wp_add_comment_notifications
 * @covers ::_wp_update_comment_notifications
 * @covers ::_wp_get_waiting_comment_notifications
 * @covers ::wp_finish_comment_notification
 */
class Tests_Notices_WpCommentNotifications extends WP_UnitTestCase {

	private static $author;
	private static $editor;
	private static $subscriber;
	private static $post;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$author     = $factory->user->create( array( 'role' => 'author' ) );
		self::$editor     = $factory->user->create(
			array(
				'role'         => 'editor',
				'display_name' => 'Mara',
			)
		);
		self::$subscriber = $factory->user->create( array( 'role' => 'subscriber' ) );
		self::$post       = $factory->post->create(
			array(
				'post_title'  => 'Tides',
				'post_author' => self::$author,
			)
		);
	}

	private function request( $user_id, $path, $data ) {
		wp_set_current_user( $user_id );
		$request = new WP_REST_Request( 'POST', $path );
		foreach ( $data as $name => $value ) {
			$request->set_param( $name, $value );
		}
		return rest_do_request( $request );
	}

	private function add_comment( $user_id, $content, $data = array() ) {
		$response = $this->request(
			$user_id,
			'/wp/v2/comments',
			$data + array(
				'post'    => self::$post,
				'content' => $content,
			)
		);
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );
		return $response->get_data()['id'];
	}

	private function add_note( $user_id, $content, $parent_id = 0 ) {
		return $this->add_comment(
			$user_id,
			$content,
			array(
				'type'   => 'note',
				'status' => 'hold',
				'parent' => $parent_id,
			)
		);
	}

	private function mention( $user_id ) {
		return '<span class="wp-note-mention user-' . $user_id . '">@Someone</span> Is this right?';
	}

	private function get_ids( $user_id ) {
		wp_set_current_user( $user_id );
		$kinds = array( 'core/mention', 'core/own-comment' );
		$ids   = array_column( wp_get_notifications( array( 'kinds' => $kinds ) ), 'id' );
		$this->assertSame( count( $ids ), array_sum( array_intersect_key( wp_get_notification_counts(), array_flip( $kinds ) ) ), 'The number is the one of the list.' );
		return $ids;
	}

	public function test_a_mention_waits_for_the_person() {
		$id = $this->add_note( self::$editor, $this->mention( self::$author ) );
		$this->assertSame( array( "core/mention/$id" ), $this->get_ids( self::$author ) );
		$item = wp_get_notifications( array( 'kinds' => array( 'core/mention' ) ) )[0];
		$this->assertSame( 'Mara mentioned you on “Tides”', $item['title'] );
		$this->assertSame( '@Someone Is this right?', $item['text'] );
		$this->assertStringContainsString( 'post=' . self::$post . '&action=edit', $item['actions'][1]['url'] );
		$this->assertSame( array(), $this->get_ids( self::$editor ) );
	}

	public function test_only_people_who_can_read_a_note_have_it() {
		$this->add_note( self::$editor, $this->mention( self::$subscriber ) . $this->mention( self::$editor ) );
		$this->assertSame( array(), $this->get_ids( self::$subscriber ) );
		$this->assertSame( array(), $this->get_ids( self::$editor ) );
	}

	public function test_an_answer_from_the_card_finishes_the_thread() {
		$first  = $this->add_note( self::$editor, $this->mention( self::$author ) );
		$second = $this->add_note( self::$editor, $this->mention( self::$author ), $first );
		$this->assertEqualSets( array( "core/mention/$first", "core/mention/$second" ), $this->get_ids( self::$author ) );

		$item = wp_get_notifications( array( 'include' => array( "core/mention/$second" ) ) )[0];
		$this->assertSame( 'Answer to “@Someone Is this right?”', $item['line'] );
		$data   = $item['actions'][0]['requests'][0]['data'];
		$answer = $this->request( self::$author, '/wp/v2/comments', $data + array( 'content' => 'Yes' ) );
		$this->assertSame( 201, $answer->get_status() );
		$this->assertSame( $first, $answer->get_data()['parent'] );
		$this->assertSame( 'note', get_comment_type( $answer->get_data()['id'] ) );
		$this->assertSame( array(), $this->get_ids( self::$author ) );
	}

	public function test_a_resolved_thread_waits_for_nobody() {
		$first = $this->add_note( self::$editor, 'Look' );
		$this->add_note( self::$editor, $this->mention( self::$author ), $first );
		$this->assertCount( 1, $this->get_ids( self::$author ) );
		$this->request( self::$editor, "/wp/v2/comments/$first", array( 'status' => 'approved' ) );
		$this->assertSame( array(), $this->get_ids( self::$author ) );
	}

	public function test_a_comment_waits_for_the_author_of_the_post() {
		$id = $this->add_comment( self::$subscriber, 'When is low tide?' );
		wp_set_comment_status( $id, 'approve' );
		$this->assertSame( array( "core/own-comment/$id" ), $this->get_ids( self::$author ) );

		$this->add_comment( self::$author, 'At six', array( 'parent' => $id ) );
		$this->assertSame( array(), $this->get_ids( self::$author ) );
	}

	public function test_a_comment_waits_after_someone_else_approved_it() {
		$id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::$post,
				'comment_approved' => '0',
			)
		);
		do_action( 'comment_post', $id, 0, array() );
		$this->assertSame( array(), $this->get_ids( self::$author ) );

		wp_set_current_user( self::$editor );
		wp_set_comment_status( $id, 'approve' );
		$this->assertSame( array( "core/own-comment/$id" ), $this->get_ids( self::$author ) );

		wp_set_comment_status( $id, 'spam' );
		$this->assertSame( array(), $this->get_ids( self::$author ) );

		// The author has read it.
		wp_set_comment_status( $id, 'hold' );
		wp_set_comment_status( $id, 'approve' );
		$this->assertSame( array(), $this->get_ids( self::$author ) );
	}

	public function test_someone_can_be_done_and_take_it_back() {
		$id   = $this->add_note( self::$editor, $this->mention( self::$author ) );
		$done = static fn( $is_done ) => array(
			'comment' => $id,
			'isDone'  => $is_done,
		);
		$this->assertSame( 200, $this->request( self::$author, '/wp/v2/notifications/done', $done( true ) )->get_status() );
		$this->assertSame( array(), $this->get_ids( self::$author ) );
		$this->assertSame( 200, $this->request( self::$author, '/wp/v2/notifications/done', $done( false ) )->get_status() );
		$this->assertCount( 1, $this->get_ids( self::$author ) );
		// Not for someone else.
		$this->assertSame( 404, $this->request( self::$editor, '/wp/v2/notifications/done', $done( false ) )->get_status() );
		$this->assertSame( 401, $this->request( 0, '/wp/v2/notifications/done', $done( true ) )->get_status() );
	}

	public function test_someone_without_the_right_does_not_have_it_anymore() {
		$this->add_note( self::$editor, $this->mention( self::$author ) );
		wp_update_post(
			array(
				'ID'          => self::$post,
				'post_author' => self::$editor,
			)
		);
		$this->assertSame( array(), $this->get_ids( self::$author ) );
	}

	public function test_only_the_newest_hundred_wait() {
		$ids = self::factory()->comment->create_many( 102, array( 'comment_post_ID' => self::$post ) );
		array_map( '_wp_add_comment_notifications', $ids );
		wp_set_current_user( self::$author );
		$this->assertSame( array_reverse( array_slice( $ids, 2 ) ), _wp_get_waiting_comments( 'core/own-comment' ) );
	}

	public function test_an_import_tells_nobody() {
		self::factory()->comment->create( array( 'comment_post_ID' => self::$post ) );
		$this->assertSame( array(), $this->get_ids( self::$author ) );
	}

	public function test_an_export_does_not_have_the_people() {
		$this->assertTrue( apply_filters( 'wxr_export_skip_commentmeta', false, '_waits:core/mention:1' ) );
		$this->assertFalse( apply_filters( 'wxr_export_skip_commentmeta', false, 'rating' ) );
	}
}
