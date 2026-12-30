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

	public function tear_down(): void {
		// The other tests are not at the end of a request.
		( new ReflectionProperty( WP_Change_Log::class, 'is_request_over' ) )->setValue( null, false );
		parent::tear_down();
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
	 * "Tidy up our categories" deletes, renames and adds terms.
	 */
	public function test_brings_terms_back() {
		$parent = self::factory()->category->create( array( 'name' => 'Courses' ) );
		$gone   = self::factory()->category->create(
			array(
				'name'        => 'Wheel "one"',
				'parent'      => $parent,
				'description' => 'About it',
			)
		);
		$child  = self::factory()->category->create( array( 'parent' => $gone ) );
		$tag    = self::factory()->tag->create( array( 'name' => 'Clay' ) );
		$posts  = array( self::create(), self::create() );
		add_term_meta( $gone, 'color', array( 'a' => 'red' ) );
		wp_set_post_categories( $posts[0]->ID, array( $gone ) );
		wp_set_post_categories( $posts[1]->ID, array( $gone, $parent ) );
		$get_state = static fn(): array => array(
			get_term( $gone )->to_array(),
			get_term_meta( $gone, 'color', true ),
			get_term( $child )->parent,
			get_term( $tag )->to_array(),
			wp_get_post_categories( $posts[0]->ID ),
			wp_get_post_categories( $posts[1]->ID, array( 'orderby' => 'term_id' ) ),
			wp_count_terms( array( 'hide_empty' => false ) ),
		);
		$before    = $get_state();

		wp_run_as_change(
			'a',
			static function () use ( $gone, $tag, $posts ): void {
				wp_delete_term( $gone, 'category' );
				wp_update_term(
					$tag,
					'post_tag',
					array(
						'name' => 'Stoneware',
						'slug' => 'stoneware',
					)
				);
				$new = wp_insert_term( 'New', 'category' );
				wp_set_post_categories( $posts[0]->ID, array( $new['term_id'] ) );
			}
		);
		$this->assertSame( array(), wp_get_changes( 'a' )[0]['cannot_undo'] );
		$undo = wp_undo_change( 'a' );
		$this->assertSame( array(), $undo['others'] );
		$this->assertSame( $before, $get_state() );

		// And again, both ways.
		$again = wp_undo_change( $undo['change'] );
		$this->assertSame( array(), $again['others'] );
		$this->assertNull( get_term( $gone ) );
		$this->assertSame( 'Stoneware', get_term( $tag )->name );
	}

	public function test_a_deleted_term_does_not_replace_a_new_one() {
		$term = self::factory()->category->create( array( 'slug' => 'news' ) );
		wp_run_as_change( 'a', static fn() => wp_delete_term( $term, 'category' ) );
		self::factory()->category->create( array( 'slug' => 'news' ) );
		$undo = wp_undo_change( 'a' );
		$this->assertSame( array(), $undo['items'] );
		$this->assertStringContainsString( 'same address', $undo['others'][0]['reason'] );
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
		$this->assertStringContainsString( '“no”', wp_undo_change( array( 'change-Third', 'no' ) )->get_error_message() );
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
		$this->assertStringContainsString( 'HTML “By a person”', $undo['others'][0]['reason'] );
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
		kses_remove_filters();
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

	/**
	 * A callback can call `exit`, for example with `wp_die()`. Then PHP does not come back to end the change.
	 */
	public function test_shutdown_does_not_belong_to_the_change() {
		$post = self::create();
		wp_run_as_change(
			'a',
			static function () use ( $post ): void {
				WP_Change_Log::leave();
				self::update( $post->ID, array( 'post_content' => 'By a plugin on shutdown' ) );
			}
		);
		$this->assertSame( '', wp_get_change_id() );
		$this->assertSame( array(), wp_get_changes() );
	}

	/**
	 * What was before has to be there first, because PHP can stop between two writes.
	 */
	public function test_what_was_before_is_noted_before_it_changes() {
		$post     = self::create();
		$category = self::factory()->category->create();
		update_post_meta( $post->ID, '_wp_page_template', 'old' );
		$get_rows = static function (): array {
			$record = get_page_by_path( 'a', OBJECT, 'wp_change' );
			return $record ? array_keys( get_post_meta( $record->ID ) ) : array();
		};
		$seen     = array();
		$look     = static function ( $value = null ) use ( &$seen, $get_rows ) {
			$seen[ current_action() ] = $seen[ current_action() ] ?? $get_rows();
			return $value;
		};
		foreach ( array( 'pre_post_update', 'update_post_meta', 'add_term_relationship', 'delete_term_relationships', 'update_option' ) as $hook ) {
			add_action( $hook, $look, PHP_INT_MAX );
		}
		wp_run_as_change(
			'a',
			static function () use ( $post, $category ): void {
				self::update( $post->ID, array( 'post_content' => 'After' ) );
				update_post_meta( $post->ID, '_wp_page_template', 'new' );
				wp_set_post_categories( $post->ID, array( $category ) );
				update_option( 'blogdescription', 'New' );
			}
		);

		$this->assertContains( "_was:post:{$post->ID}:post_content", $seen['pre_post_update'] );
		$this->assertContains( "_was:meta:{$post->ID}:_wp_page_template", $seen['update_post_meta'] );
		$this->assertContains( "_was:terms:{$post->ID}:category", $seen['add_term_relationship'] );
		$this->assertContains( '_was:option:blogdescription', $seen['update_option'] );
	}

	public function test_an_app_only_has_its_own_changes() {
		$post   = self::create();
		$change = '';
		wp_run_as_ability_caller(
			array(
				'type' => 'app',
				'id'   => 'one',
				'name' => 'App One',
			),
			static function () use ( $post, &$change ): void {
				self::update( $post->ID, array( 'post_content' => 'After' ) );
				$change = wp_get_change_id();
			}
		);
		$this->assertNotSame( '', $change );

		$other = wp_run_as_ability_caller(
			array(
				'type' => 'app',
				'id'   => 'two',
			),
			static fn(): array => array( wp_get_changes(), wp_undo_change( $change )->get_error_code() )
		);
		$this->assertSame( array( array(), 'change_not_found' ), $other );

		// The person has all of them.
		$this->assertSame( array( 'App One' ), array_column( wp_get_changes(), 'title' ) );
		$this->assertSame( array( $post->ID ), array_column( wp_undo_change( $change )['items'], 'id' ) );
	}

	/**
	 * What was before can be private, so nobody inherits it.
	 */
	public function test_changes_go_away_with_the_user() {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$owner = get_current_user_id();
		$other = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$post  = self::create();
		wp_run_as_change( 'a', static fn() => self::update( $post->ID, array( 'post_content' => 'After' ) ) );

		$email = wp_get_current_user()->user_email;
		$data  = apply_filters( 'wp_privacy_personal_data_exporters', array() )['wordpress-changes']['callback']( $email, 1 );
		$this->assertStringContainsString( 'Title', $data['data'][0]['data'][2]['value'] );

		wp_delete_user( $owner, $other );
		$this->assertNull( get_page_by_path( 'a', OBJECT, 'wp_change' ) );
	}

	public function test_the_eraser_deletes_the_changes() {
		$post = self::create();
		wp_run_as_change( 'a', static fn() => self::update( $post->ID, array( 'post_content' => 'After' ) ) );
		$result = apply_filters( 'wp_privacy_personal_data_erasers', array() )['wordpress-changes']['callback']( wp_get_current_user()->user_email, 1 );
		$this->assertSame( 1, $result['items_removed'] );
		$this->assertSame( array(), wp_get_changes() );
	}

	/**
	 * @group ms-required
	 */
	public function test_goes_back_on_all_sites_of_a_network() {
		grant_super_admin( get_current_user_id() );
		$site = self::factory()->blog->create();
		$here = self::create();
		switch_to_blog( $site );
		$there = self::create();
		restore_current_blog();

		wp_run_as_change(
			'a',
			static function () use ( $site, $here, $there ): void {
				self::update( $here->ID, array( 'post_content' => 'After' ) );
				switch_to_blog( $site );
				self::update( $there->ID, array( 'post_content' => 'After' ) );
				restore_current_blog();
			}
		);
		$this->assertSame( 2, wp_get_changes( 'a' )[0]['count'] );
		$this->assertSame( array( $site ), array_column( wp_get_changes( 'a' )[0]['items'], 'site' ) );

		$undo = wp_undo_change( 'a' );
		$this->assertCount( 2, $undo['items'] );
		$this->assertSame( 'Before', get_post( $here->ID )->post_content );
		switch_to_blog( $site );
		$content = get_post( $there->ID )->post_content;
		restore_current_blog();
		$this->assertSame( 'Before', $content );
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

	/**
	 * @testWith ["a run"]
	 *           ["a request"]
	 *
	 * @covers WP_Run_Worker
	 * @covers WP_Run::get_change_id
	 */
	public function test_everything_that_a_run_did_is_one_change( string $started_by ) {
		global $wpdb;
		$posts = array( self::create(), self::create() );
		$found = array();
		wp_register_run_type(
			'test/changes',
			array(
				'callback'            => static function ( WP_Run $run ) use ( $posts, &$found ): bool {
					$run->step( 'first', static fn() => self::update( $posts[0]->ID, array( 'post_title' => 'By a run' ) ) );
					$found[] = wp_get_change_id();
					if ( 1 === count( $found ) ) {
						$run->pause();
					}
					$run->step( 'second', static fn() => self::update( $posts[1]->ID, array( 'post_title' => 'By a run' ) ) );
					return true;
				},
				'permission_callback' => '__return_true',
			)
		);
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'no', 'timed out' ) );

		$run = 'a run' === $started_by
			? wp_start_run( 'test/changes' )
			: wp_run_as_change( 'my-request', static fn() => wp_start_run( 'test/changes' ) );
		$id  = 'a run' === $started_by ? strtolower( $run->id ) : 'my-request';
		wp_work_on_run( $run );
		$wpdb->query( "UPDATE $wpdb->runs SET not_before = 0" );
		$run = wp_run_as_change( 'another-request', static fn() => wp_work_on_run( $run ) );
		wp_unregister_run_type( 'test/changes' );

		$this->assertSame( 'completed', $run->state );
		$this->assertSame( array( $id, $id ), $found, 'Both slices have the same ID.' );
		$this->assertSame( '', wp_get_change_id() );
		$this->assertCount( 2, wp_get_changes( $id )[0]['items'] );
		$this->assertSame( array(), wp_get_changes( 'another-request' ), 'It only helped.' );

		$this->assertTrue( wp_undo_change( $id )['is_done'] );
		$this->assertSame( array( 'Title', 'Title' ), array( get_post( $posts[0]->ID )->post_title, get_post( $posts[1]->ID )->post_title ) );
	}

	/**
	 * What a run takes back is not what its title says.
	 *
	 * @covers WP_Run_Worker
	 */
	public function test_a_change_has_the_title_of_its_run() {
		$post = self::create();
		$old  = $post->post_content;
		wp_run_as_change( 'before', static fn() => self::update( $post->ID, array( 'post_content' => 'Before the run' ) ) );
		$other = self::create();
		wp_register_run_type(
			'test/title',
			array(
				'callback'            => static function () use ( $other ): bool {
					self::update( $other->ID, array( 'post_content' => 'By the run' ) );
					return wp_undo_change( 'before' )['is_done'];
				},
				'permission_callback' => '__return_true',
			)
		);
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'no', 'timed out' ) );
		$run = wp_work_on_run( wp_start_run( 'test/title', array(), array( 'title' => 'Fix the opening hours' ) ) );
		wp_unregister_run_type( 'test/title' );

		$this->assertSame( 'completed', $run->state );
		$this->assertSame( 'Fix the opening hours', wp_get_changes( $run->get_change_id() )[0]['title'] );
		$this->assertSame( $old, get_post( $post->ID )->post_content );
		$revisions = wp_get_post_revisions( $post->ID );
		$this->assertSame( 'Undone', get_metadata( 'post', reset( $revisions )->ID, WP_Abilities_Content_Blocks::SUMMARY_KEY, true ) );
	}

	/**
	 * Plugins do these actions too, and some leave out an argument that is new.
	 */
	public function test_actions_with_only_an_id_are_no_fatal_error() {
		$id = self::create()->ID;
		wp_run_as_change(
			'a',
			static function () use ( $id ): void {
				foreach ( array( 'after_delete_post', 'add_attachment' ) as $hook ) {
					do_action( $hook, $id );
				}
			}
		);
		$this->assertSame( array(), array_filter( wp_get_changes( 'a' )[0]['items'] ?? array(), static fn( $item ) => 'delete' === $item['action'] ) );
	}

	public function test_a_new_file_is_named_and_stays() {
		$noted = array();
		add_action(
			'wp_change_noted',
			static function ( $item ) use ( &$noted ): void {
				$noted[] = "{$item['action']} {$item['type']} {$item['title']}";
			}
		);
		$file = wp_run_as_change( 'a', static fn(): int => self::factory()->attachment->create( array( 'post_title' => 'Photo' ) ) );
		$this->assertSame( array( 'create attachment Photo' ), $noted );
		$undo = wp_undo_change( 'a' );
		$this->assertSame( array( array( $file, 'The file stays in the media library.' ) ), array_map( static fn( $item ) => array( $item['id'], $item['reason'] ), $undo['others'] ) );

		wp_run_as_change( 'b', static fn() => self::update( $file, array( 'post_title' => 'Better title' ) ) );
		$this->assertSame( array(), wp_undo_change( 'b' )['others'] );
		$this->assertSame( 'Photo', get_post( $file )->post_title );
	}

	/**
	 * Whoever shows the progress gets each item when it is really changed.
	 */
	public function test_says_what_changes_while_it_happens() {
		$post     = self::create();
		$gone     = self::create( array( 'post_title' => 'Gone' ) );
		$trash    = self::create( array( 'post_title' => 'Trash' ) );
		$category = self::factory()->category->create( array( 'name' => 'Old name' ) );
		$noted    = array();
		$titles   = array();
		add_action(
			'wp_change_noted',
			static function ( $item, $change ) use ( &$noted, &$titles ): void {
				$noted[]  = "{$item['action']} {$item['type']} {$item['title']}";
				$titles[] = is_int( $item['id'] ) && get_post( $item['id'] ) ? get_post_field( 'post_title', $item['id'], 'raw' ) : '';
				self::assertSame( 'a', $change );
			},
			10,
			2
		);

		self::update( $post->ID, array( 'post_title' => 'Not by an app' ) );
		$this->assertSame( array(), $noted );
		$new      = wp_run_as_change(
			'a',
			static function () use ( $post, $gone, $trash, $category ): int {
				self::update( $post->ID, array( 'post_title' => 'New title' ) );
				self::update( $post->ID, array( 'post_content' => 'Once more' ) );
				update_post_meta( $post->ID, '_wp_attachment_image_alt', 'Text' );
				// Nothing is different.
				self::update( $gone->ID, array( 'post_title' => 'Gone' ) );
				wp_delete_post( $gone->ID, true );
				self::update( $trash->ID, array( 'post_excerpt' => 'New' ) );
				wp_trash_post( $trash->ID );
				$new = wp_insert_post(
					array(
						'post_title'    => 'Made',
						'post_status'   => 'publish',
						'post_category' => array( $category ),
						'meta_input'    => array( '_wp_attachment_image_alt' => 'Text' ),
					)
				);
				self::update( $new, array( 'post_content' => 'More' ) );
				wp_update_term( $category, 'category', array( 'name' => 'New name' ) );
				wp_delete_term( $category, 'category' );
				update_option( 'blogdescription', 'New tagline' );
				return $new;
			}
		);
		$expected = array( 'update post New title', 'delete post Gone', 'update post Trash', 'trash post Trash', 'create post Made', 'update category New name' );
		$this->assertSame( $expected, array_slice( $noted, 0, 6 ) );
		$this->assertContains( 'delete category New name', $noted );
		$this->assertStringStartsWith( 'update option ', end( $noted ) );
		$this->assertCount( 8, $noted );
		$this->assertSame( array( 'New title', '', 'Trash', 'Trash', 'Made' ), array_slice( $titles, 0, 5 ), 'It is saved already.' );

		$items = wp_get_changes( 'a' )[0]['items'];
		$this->assertSame(
			array(
				$post->ID  => 'update New title',
				$gone->ID  => 'delete Gone',
				$trash->ID => 'trash Trash',
				$new       => 'create Made',
			),
			array_column( array_map( static fn( $item ) => array( $item['id'], "{$item['action']} {$item['title']}" ), array_slice( $items, 0, 4 ) ), 1, 0 )
		);

		// Somebody else deletes it later.
		wp_delete_post( $new, true );
		$items = array_column( wp_get_changes( 'a' )[0]['items'], null, 'id' );
		$this->assertSame( array( 'post', 'Made' ), array( $items[ $new ]['type'], $items[ $new ]['title'] ) );
		$this->assertSame( count( $items ), wp_get_changes( 'a' )[0]['count'] );
		$this->assertSame( array( 'update', 'delete' ), array_column( array_slice( $items, 4 ), 'action' ) );
	}

	/**
	 * Lets the database refuse writes of the log, as after a deadlock.
	 *
	 * @param int $count How many.
	 */
	private static function refuse( int $count ): Closure {
		$refuse = static function ( $query ) use ( &$count ) {
			$is_log = preg_match( '/^\s*(INSERT|UPDATE).*postmeta.*_was:/s', $query );
			return $is_log && $count-- > 0 ? 'NO SQL' : $query;
		};
		add_filter( 'query', $refuse );
		return $refuse;
	}

	public function test_a_deadlock_does_not_take_the_way_back() {
		$post = self::create();
		self::refuse( 4 );
		wp_run_as_change( 'a', static fn() => self::update( $post->ID, array( 'post_title' => 'New' ) ) );
		$this->assertSame( 'New', get_post( $post->ID )->post_title );
		$this->assertNotWPError( wp_undo_change( 'a' ) );
		$this->assertSame( 'Title', get_post( $post->ID )->post_title );
	}

	public function test_nothing_changes_when_it_could_not_go_back() {
		$log    = ini_set( 'error_log', '/dev/null' );
		$post   = self::create();
		$refuse = self::refuse( PHP_INT_MAX );
		$error  = wp_run_as_change( 'a', static fn() => self::update( $post->ID, array( 'post_title' => 'New' ) ) );
		remove_filter( 'query', $refuse );
		ini_set( 'error_log', $log );
		$this->assertWPError( $error );
		$this->assertStringStartsWith( 'WordPress stopped this, because its database did not accept the note', $error->get_error_message() );
		$this->assertStringNotContainsString( 'SQL', $error->get_error_message() );
		$this->assertSame( 'Title', self::get_fields( $post->ID )['post_title'] );

		// The next one works again.
		wp_run_as_change( 'a', static fn() => self::update( $post->ID, array( 'post_title' => 'New' ) ) );
		$this->assertNotWPError( wp_undo_change( 'a' ) );
		$this->assertSame( 'Title', self::get_fields( $post->ID )['post_title'] );
	}

	/**
	 * A revision only saves room: the log has the content already.
	 */
	public function test_it_goes_on_without_what_is_not_needed() {
		$post   = self::create();
		$count  = 0;
		$refuse = static function ( $query ) use ( &$count ) {
			$is_optional = str_contains( $query, '_was:' ) && str_contains( $query, 'revision' );
			$count      += $is_optional ? 1 : 0;
			return $is_optional ? 'NO SQL' : $query;
		};
		add_filter( 'query', $refuse );
		$result = wp_run_as_change( 'a', static fn() => wp_update_post( array( 'ID' => $post->ID, 'post_content' => 'After' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One line.
		remove_filter( 'query', $refuse );
		$this->assertGreaterThan( 0, $count, 'The test itself.' );
		$this->assertSame( $post->ID, $result );
		$this->assertNotWPError( wp_undo_change( 'a' ) );
		$this->assertSame( 'Before', self::get_fields( $post->ID )['post_content'] );
	}

	public function test_an_app_gets_the_same_sentence_from_an_ability() {
		$log     = ini_set( 'error_log', '/dev/null' );
		$post    = self::create();
		$ability = new WP_Ability(
			'test/change',
			array(
				'label'               => 'Change',
				'description'         => 'Changes a title.',
				'category'            => 'test',
				'permission_callback' => '__return_true',
				'execute_callback'    => static fn() => self::update( $post->ID, array( 'post_title' => 'New' ) ),
			)
		);
		// The error log has the reason.
		add_filter( 'wp_trigger_error_trigger_error', '__return_false' );
		self::refuse( PHP_INT_MAX );
		$error = wp_run_as_change( 'a', static fn() => $ability->execute() );
		ini_set( 'error_log', $log );
		$this->assertSame( 'change_not_noted', $error->get_error_code() );
		$this->assertStringContainsString( 'needed to undo it', $error->get_error_message() );
		$this->assertSame( 'Title', self::get_fields( $post->ID )['post_title'] );
	}
}

// Until WordPress knows who acts, the tests have the smallest version of it.
if ( ! function_exists( 'wp_get_ability_callers' ) ) {
	function wp_get_ability_callers(): array {
		return $GLOBALS['wp_ability_callers'] ?? array();
	}

	function wp_run_as_ability_caller( array $caller, callable $callback ) {
		$GLOBALS['wp_ability_callers'] = array( $caller );
		try {
			return $callback();
		} finally {
			unset( $GLOBALS['wp_ability_callers'] );
		}
	}
}
