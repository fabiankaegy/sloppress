<?php
/**
 * Tests for changes that can be undone together.
 *
 * @package WordPress
 *
 * @covers WP_Change_Log
 * @covers ::wp_run_as_change
 * @covers ::wp_get_change_id
 * @covers ::wp_get_changes
 * @covers ::wp_undo_change
 *
 * @group changes
 */
class Tests_Changes extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	private static function create( array $more = array() ): WP_Post {
		return self::factory()->post->create_and_get(
			$more + array(
				'post_title'   => 'Title',
				'post_content' => 'Before',
				'post_excerpt' => '',
				'post_status'  => 'publish',
			)
		);
	}

	private static function update( int $id, array $fields ): void {
		wp_update_post( wp_slash( array( 'ID' => $id ) + $fields ) );
	}

	private static function get_fields( int $id ): array {
		clean_post_cache( $id );
		return array_diff_key(
			get_post( $id, ARRAY_A ),
			array_flip( array( 'post_modified', 'post_modified_gmt', 'filter', 'ancestors', 'page_template', 'post_category', 'tags_input' ) )
		);
	}

	public function test_takes_back_everything_that_one_request_did() {
		$post     = self::create();
		$draft    = self::create( array( 'post_status' => 'draft' ) );
		$trashed  = self::create( array( 'post_name' => 'in-the-trash' ) );
		$category = self::factory()->category->create();
		$image    = self::factory()->attachment->create();
		update_post_meta( $image, '_wp_attachment_image_alt', 'Old "text"' );
		$before = array( self::get_fields( $post->ID ), self::get_fields( $draft->ID ), self::get_fields( $trashed->ID ), wp_get_post_categories( $post->ID ) );

		// Several calls, as when an app needs several requests.
		wp_run_as_change(
			'my-request',
			static function () use ( $post, $category, $image ): void {
				self::update(
					$post->ID,
					array(
						'post_content' => 'First \\ "quote"',
						'post_title'   => 'New title',
					)
				);
				self::update( $post->ID, array( 'post_content' => 'Second' ) );
				wp_set_post_categories( $post->ID, array( $category ) );
				set_post_thumbnail( $post->ID, $image );
				update_post_meta( $image, '_wp_attachment_image_alt', 'New text' );
			},
			'Prepare the summer'
		);
		$new = wp_run_as_change(
			'my-request',
			static function () use ( $draft, $trashed ): int {
				wp_publish_post( $draft->ID );
				self::update( $draft->ID, array( 'post_status' => 'publish' ) );
				wp_trash_post( $trashed->ID );
				update_option( 'blogdescription', 'New tagline' );
				return self::create( array( 'post_title' => 'New post' ) )->ID;
			}
		);

		$changes = wp_get_changes();
		$this->assertCount( 1, $changes );
		$this->assertSame( array( 'my-request', 'Prepare the summer', false ), array( $changes[0]['id'], $changes[0]['title'], $changes[0]['is_undone'] ) );

		$undo = wp_undo_change( 'my-request' );
		$this->assertSame( array(), $undo['others'] );
		$this->assertTrue( $undo['is_done'] );
		$this->assertSame( $before[0], self::get_fields( $post->ID ) );
		$this->assertSame( $before[1], self::get_fields( $draft->ID ) );
		$this->assertSame( $before[2], self::get_fields( $trashed->ID ) );
		$this->assertSame( $before[3], wp_get_post_categories( $post->ID ) );
		$this->assertFalse( has_post_thumbnail( $post->ID ) );
		$this->assertSame( 'Old "text"', get_post_meta( $image, '_wp_attachment_image_alt', true ) );
		$this->assertSame( 'trash', get_post_status( $new ) );
		$this->assertNotSame( 'New tagline', get_option( 'blogdescription' ) );
		$this->assertTrue( wp_get_changes( 'my-request' )[0]['is_undone'] );

		// Once more does nothing, and undoing can be undone.
		$count = did_action( 'post_updated' );
		$this->assertSame( array(), wp_undo_change( 'my-request' )['others'] );
		$this->assertSame( $count, did_action( 'post_updated' ) );
		$this->assertSame( array(), wp_undo_change( $undo['change'] )['others'] );
		$this->assertSame( 'Second', get_post( $post->ID )->post_content );
		$this->assertSame( 'publish', get_post_status( $new ) );
		$this->assertSame( 'New tagline', get_option( 'blogdescription' ) );
	}

	/**
	 * An app often needs several calls for what a person asked for.
	 */
	public function test_takes_several_changes_back_together() {
		$post = self::create();
		foreach ( array( 'First', 'Second', 'Third' ) as $content ) {
			wp_run_as_change( "change-$content", static fn() => self::update( $post->ID, array( 'post_content' => $content ) ) );
		}

		// An older one alone would take the newer ones away.
		$this->assertSame( array( $post->ID ), array_column( wp_undo_change( 'change-First' )['others'], 'id' ) );
		$this->assertFalse( wp_get_changes( 'change-First' )[0]['is_undone'] );
		$this->assertSame( 'change_not_found', wp_undo_change( array( 'change-Third', 'no' ) )->get_error_code() );
		$this->assertSame( 'Third', get_post( $post->ID )->post_content );

		// The order does not matter.
		$undo = wp_undo_change( array( 'change-First', 'change-Third', 'change-Second' ) );
		$this->assertSame( array( array( $post->ID ), array() ), array( array_column( $undo['items'], 'id' ), $undo['others'] ) );
		$this->assertSame( 'Before', get_post( $post->ID )->post_content );
	}

	public function test_leaves_what_somebody_changed_since() {
		$posts = array( self::create(), self::create(), self::create() );
		$new   = wp_run_as_change(
			'a',
			static function () use ( $posts ): int {
				foreach ( $posts as $post ) {
					self::update(
						$post->ID,
						array(
							'post_content' => 'After',
							'post_excerpt' => 'New excerpt',
						)
					);
				}
				return self::create()->ID;
			}
		);
		self::update( $posts[0]->ID, array( 'post_content' => 'By a person' ) );
		self::update( $new, array( 'post_title' => 'By a person' ) );
		update_post_meta( $posts[1]->ID, '_edit_lock', time() . ':' . get_current_user_id() );

		$undo = wp_undo_change( 'a' );
		$this->assertSame( array( $posts[2]->ID ), array_column( $undo['items'], 'id' ) );
		$this->assertSame( array( $posts[0]->ID, $posts[1]->ID, $new ), array_column( $undo['others'], 'id' ) );
		$this->assertStringContainsString( 'post_content', $undo['others'][0]['reason'] );
		$this->assertSame( 'By a person', get_post( $posts[0]->ID )->post_content );
		$this->assertSame( '', get_post( $posts[0]->ID )->post_excerpt, 'The other fields go back.' );
		$this->assertSame( 'After', get_post( $posts[1]->ID )->post_content );
		$this->assertSame( 'publish', get_post_status( $new ) );
	}

	/**
	 * The revisions of a post can be limited, turned off, or deleted.
	 */
	public function test_works_without_revisions() {
		$post = self::create();
		add_filter( 'wp_revisions_to_keep', '__return_zero' );
		wp_run_as_change( 'a', static fn() => self::update( $post->ID, array( 'post_content' => 'After' ) ) );
		wp_undo_change( 'a' );
		$this->assertSame( 'Before', get_post( $post->ID )->post_content );
	}

	public function test_says_what_can_not_go_back() {
		$post = self::create( array( 'post_title' => 'Gone' ) );
		wp_run_as_change(
			'a',
			static function () use ( $post ): void {
				wp_mail( 'someone@example.org', 'Hello', 'Text' );
				wp_delete_post( $post->ID, true );
			}
		);

		$notes = array( 'An email was sent: “Hello”.', '“Gone” was deleted permanently.' );
		$this->assertSame( $notes, array_slice( wp_get_changes( 'a' )[0]['cannot_undo'], 0, 2 ) );
		$this->assertSame( $notes, array_slice( wp_undo_change( 'a' )['cannot_undo'], 0, 2 ) );
	}

	public function test_notes_nothing_for_people_and_for_things_that_nobody_edits() {
		$post = self::create();
		$this->assertSame( '', wp_get_change_id() );
		self::update( $post->ID, array( 'post_content' => 'After' ) );
		wp_run_as_change(
			'a',
			static function () use ( $post ): void {
				update_post_meta( $post->ID, '_edit_lock', time() . ':1' );
				update_post_meta( $post->ID, 'counter', 1 );
				set_transient( 'a', 'b' );
				update_option( 'some_cache', 'b' );
				wp_save_post_revision( $post->ID );
			}
		);
		$this->assertSame( array(), wp_get_changes() );
	}

	public function test_a_secret_is_not_kept() {
		register_setting(
			'options',
			'my_api_key',
			array(
				'type'         => 'string',
				'show_in_rest' => true,
			)
		);
		update_option( 'my_api_key', 'very-secret' );
		wp_run_as_change( 'a', static fn() => update_option( 'my_api_key', 'also-secret' ) );
		unregister_setting( 'options', 'my_api_key' );

		$record = get_page_by_path( 'a', OBJECT, 'wp_change' );
		$this->assertStringNotContainsString( 'very-secret', wp_json_encode( get_post_meta( $record->ID ) ) );
		$this->assertCount( 1, wp_get_changes()[0]['cannot_undo'] );
	}

	public function test_only_the_owner_has_it_and_their_rights_count() {
		$owner = get_current_user_id();
		$post  = self::create( array( 'post_author' => self::factory()->user->create() ) );
		wp_run_as_change( 'a', static fn() => self::update( $post->ID, array( 'post_content' => 'After' ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( array(), wp_get_changes() );
		$this->assertSame( 'change_not_found', wp_undo_change( 'a' )->get_error_code() );
		$this->assertSame( 'change_forbidden', wp_run_as_change( 'a', '__return_true' )->get_error_code() );
		$this->assertSame( 'change_invalid_id', wp_run_as_change( 'a b', '__return_true' )->get_error_code() );

		wp_set_current_user( $owner );
		wp_get_current_user()->set_role( 'author' );
		$undo = wp_undo_change( 'a' );
		$this->assertSame( array(), $undo['items'] );
		$this->assertSame( 'After', get_post( $post->ID )->post_content );
	}

	/**
	 * Somebody who can not save a script must not bring one back.
	 */
	public function test_undoing_does_not_save_code_without_the_right() {
		$post = self::create( array( 'post_content' => 'A<script>alert( 1 )</script>' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		kses_init_filters();
		add_filter( 'map_meta_cap', static fn( $caps, $cap ) => 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps, 10, 2 );
		$content = $post->post_content;
		wp_run_as_change( 'a', static fn() => self::update( $post->ID, array( 'post_content' => 'After' ) ) );

		$undo = wp_undo_change( 'a' );
		kses_remove_filters();
		$this->assertStringContainsString( 'code', $undo['others'][0]['reason'] );
		$this->assertStringContainsString( 'script', $content );
		$this->assertSame( 'After', get_post( $post->ID )->post_content );
	}

	public function test_goes_on_where_the_time_was_over() {
		$posts = array( self::create(), self::create() );
		wp_run_as_change(
			'a',
			static function () use ( $posts ): void {
				foreach ( $posts as $post ) {
					self::update( $post->ID, array( 'post_content' => 'After' ) );
				}
			}
		);
		$first = wp_undo_change( 'a', -1 );
		$this->assertFalse( $first['is_done'] );
		$second = wp_undo_change( 'a' );
		$this->assertTrue( $second['is_done'] );
		$this->assertSame( $first['change'], $second['change'] );
		$this->assertCount( 2, $second['items'] );
	}

	public function test_old_changes_are_deleted() {
		$post = self::create();
		wp_run_as_change( 'a', static fn() => self::update( $post->ID, array( 'post_content' => 'After' ) ) );
		do_action( 'wp_scheduled_delete' );
		$this->assertCount( 1, wp_get_changes() );

		$record = get_page_by_path( 'a', OBJECT, 'wp_change' );
		$date   = gmdate( 'Y-m-d H:i:s', time() - 31 * DAY_IN_SECONDS );
		self::update(
			$record->ID,
			array(
				'post_date'     => $date,
				'post_date_gmt' => $date,
				'edit_date'     => true,
			)
		);
		do_action( 'wp_scheduled_delete' );
		$this->assertSame( array(), wp_get_changes() );
	}
}
