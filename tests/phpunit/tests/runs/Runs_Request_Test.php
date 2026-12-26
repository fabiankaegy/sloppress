<?php

/**
 * Tests what a person finds when they come back to a request.
 *
 * @group runs
 *
 * @covers WP_Run_Record
 * @covers ::wp_get_request
 */
class Runs_Request_Test extends WP_UnitTestCase {

	private static int $owner;

	/**
	 * What the run does.
	 *
	 * @var callable
	 */
	private $work;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ): void {
		self::$owner = $factory->user->create(
			array(
				'role'         => 'administrator',
				'display_name' => 'Elena',
			)
		);
	}

	public function set_up() {
		parent::set_up();
		$this->login( self::$owner );
		$this->register();
	}

	public function tear_down() {
		wp_unregister_run_type( 'test/request' );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		parent::tear_down();
	}

	private function register( bool $is_request = true ): void {
		wp_register_run_type(
			'test/request',
			array(
				'label'               => 'Test',
				'is_request'          => $is_request,
				'permission_callback' => '__return_true',
				'callback'            => fn( WP_Run $run ) => ( $this->work )( $run ),
			)
		);
	}

	private function login( int $user_id ): void {
		wp_set_current_user( $user_id );
		$token                       = WP_Session_Tokens::get_instance( $user_id )->create( time() + HOUR_IN_SECONDS );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $user_id, time() + HOUR_IN_SECONDS, 'logged_in', $token );
	}

	private function start( callable $work ): WP_Run {
		$this->work = $work;
		return wp_work_on_run( wp_start_run( 'test/request', array( 'secret' => 'input' ), array( 'title' => 'Fix the opening hours' ) ) );
	}

	/**
	 * Changes a post like an ability does.
	 */
	private static function change( int $id, string $action = 'update' ): void {
		if ( 'trash' === $action ) {
			wp_trash_post( $id );
		} else {
			wp_update_post(
				array(
					'ID'           => $id,
					'post_content' => 'New ' . wp_rand(),
				)
			);
		}
	}

	/**
	 * Moves the end of all runs into the past, and cleans up as WP-Cron does.
	 */
	private static function wait_a_week( int $seconds = 8 * DAY_IN_SECONDS ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET expires = CASE expires WHEN 0 THEN 0 ELSE expires - %d END, state_since = state_since - %d', $wpdb->runs, $seconds, $seconds ) );
		_wp_delete_old_runs();
	}

	public function test_the_person_finds_everything() {
		list( $a, $b ) = self::factory()->post->create_many( 2, array( 'post_title' => 'Hours' ) );
		$run           = $this->start(
			static function ( WP_Run $run ) use ( $a, $b ) {
				$run->step( 'change', static fn() => self::change( $a ) );
				$run->step( 'again', static fn() => self::change( $a ) );
				$run->step( 'trash', static fn() => self::change( $b, 'trash' ) );
				$run->ask(
					'ok',
					array(
						'message' => 'Publish “Hours”?',
						'button'  => 'Publish',
						'object'  => array(
							'type' => 'post',
							'id'   => $a,
						),
					)
				);
				return array( 'text' => 'All done.' );
			}
		);

		$request = wp_get_request( $run->id );
		$this->assertSame( 'waiting', $request['state'] );
		$this->assertSame( 'Fix the opening hours', $request['title'] );
		$this->assertSame( array( 'ok' ), array_keys( $request['questions'] ) );
		$this->assertNull( $request['undo'], 'Not while it still works.' );

		$run->answer( 'ok', array( 'action' => 'accept' ) );
		wp_work_on_run( $run );
		$request = wp_get_request( $run->id );
		$this->assertSame( array( 'completed', 'All done.' ), array( $request['state'], $request['text'] ) );
		$this->assertSame( array( 'update', 'trash' ), array_column( $request['items'], 'action' ), 'Two changes to the same post are one line.' );
		$this->assertSame( array( 'Published', 'Trash' ), array_column( $request['items'], 'status' ) );
		$this->assertStringContainsString( 'action=edit', $request['items'][0]['url'] );
		$this->assertSame( '', $request['items'][1]['view'], 'Visitors do not see it.' );
		$this->assertSame( array( 'Publish “Hours”?', false, true, 'Elena' ), array_values( array_intersect_key( $request['decisions'][0], array_flip( array( 'message', 'is_fact', 'is_yes', 'person' ) ) ) ) );
		$this->assertTrue( $request['undo']['can_undo'] );
		$this->assertSame( array( 'Hours' ), $request['undo']['publishes'] );
	}

	public function test_after_a_week_the_link_still_works() {
		$post = self::factory()->post->create( array( 'post_title' => 'Hours' ) );
		$run  = $this->start(
			static function ( WP_Run $run ) use ( $post ) {
				$run->append( 'text', array( 'text' => 'A long answer with a secret' ) );
				$run->step( 'change', static fn() => self::change( $post ) );
				$run->ask(
					'fact',
					array(
						'message' => 'Which secret?',
						'fields'  => array( 'answer' => array( 'type' => 'string' ) ),
					)
				);
				$run->ask(
					'ok',
					array(
						'message' => 'Give the secret to mara@example.org?',
						'button'  => 'Send',
					)
				);
				return array( 'text' => 'The secret.' );
			}
		);
		$run->answer(
			'fact',
			array(
				'action'  => 'accept',
				'content' => array( 'answer' => 'secret' ),
			)
		);
		wp_work_on_run( $run );
		$run->answer( 'ok', array( 'action' => 'accept' ) );
		wp_work_on_run( $run );
		$this->assertCount( 2, wp_get_request( $run->id )['decisions'] );

		wp_unregister_run_type( 'test/request' );
		self::wait_a_week();

		$request = wp_get_request( $run->id );
		$this->assertTrue( $request['is_short'] );
		$this->assertSame( array( 'Fix the opening hours', 'completed', '' ), array( $request['title'], $request['state'], $request['text'] ) );
		$this->assertSame( 'Hours', $request['items'][0]['title'] );
		$this->assertSame( array( 'Send' ), array_column( $request['decisions'], 'message' ), 'What somebody agreed to stays, without its content.' );

		$row = WP_Run_Store::get( $run->id );
		$all = wp_json_encode( array( $row, WP_Run_Store::get_events( $run->id, 0, 100 ) ) );
		$this->assertStringNotContainsString( 'secret', $all );
		$this->assertStringNotContainsString( 'mara', $all );

		// Cleaning up again changes nothing, and nothing of it is left when the person is gone.
		self::wait_a_week();
		$this->assertSame( $request, wp_get_request( $run->id ) );
		_wp_delete_runs_of_user( self::$owner );
		$this->assertNull( wp_get_request( $run->id ) );
	}

	public function test_a_run_that_nobody_asked_for_is_deleted() {
		wp_unregister_run_type( 'test/request' );
		$this->register( false );
		$run = $this->start( static fn() => 1 );
		$this->assertNull( wp_get_request( $run->id ) );
		self::wait_a_week();
		$this->assertNull( WP_Run_Store::get( $run->id ) );
	}

	public function test_an_error_stays() {
		$run = $this->start( static fn() => new WP_Error( 'x', 'The service did not answer.' ) );
		$this->assertSame( 'The service did not answer.', wp_get_request( $run->id )['error'] );
		self::wait_a_week();
		$this->assertSame( array( 'The service did not answer.', 'failed' ), array_values( array_intersect_key( wp_get_request( $run->id ), array_flip( array( 'error', 'state' ) ) ) ) );
	}

	public function test_a_question_that_nobody_answered_for_a_month_is_an_end() {
		$post = self::factory()->post->create();
		$run  = $this->start(
			static function ( WP_Run $run ) use ( $post ) {
				$run->step( 'change', static fn() => self::change( $post ) );
				return $run->ask( 'ok', array( 'message' => 'x' ) );
			}
		);
		self::wait_a_week( 31 * DAY_IN_SECONDS );
		$request = wp_get_request( $run->id );
		$this->assertSame( 'failed', $request['state'] );
		$this->assertStringContainsString( 'Nobody answered', $request['error'] );
		$this->assertCount( 1, $request['items'] );
		self::wait_a_week();
		$this->assertTrue( wp_get_request( $run->id )['is_short'] );
	}

	public function test_others_only_see_what_they_can_edit() {
		$author  = self::factory()->user->create( array( 'role' => 'author' ) );
		$theirs  = self::factory()->post->create(
			array(
				'post_author' => $author,
				'post_title'  => 'Theirs',
			)
		);
		$private = self::factory()->post->create( array( 'post_title' => 'Private' ) );
		$run     = $this->start(
			static function ( WP_Run $run ) use ( $theirs, $private ) {
				$run->step( 'a', static fn() => self::change( $theirs ) );
				$run->step( 'b', static fn() => self::change( $private ) );
				return array( 'text' => 'Between us.' );
			}
		);

		$this->login( $author );
		$request = wp_get_request( $run->id );
		$this->assertSame( array( 'Theirs' ), array_column( $request['items'], 'title' ) );
		$this->assertSame( array( 1, 'Elena', '', '', null ), array( $request['hidden'], $request['person'], $request['title'], $request['text'], $request['undo'] ) );
		$this->assertStringNotContainsString( 'Private', wp_json_encode( $request ) );

		$this->login( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertNull( wp_get_request( $run->id ), 'Nobody else gets to know that it exists.' );
		wp_set_current_user( 0 );
		$this->assertNull( wp_get_request( $run->id ) );
	}

	public function test_what_is_gone_has_its_name_only_for_the_person() {
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$posts  = self::factory()->post->create_many( 2, array( 'post_title' => 'Gone' ) );
		$run    = $this->start( static fn( WP_Run $run ) => array_map( static fn( $id ) => $run->step( "x$id", static fn() => self::change( $id ) ), $posts ) );
		wp_delete_post( $posts[0], true );

		$items = wp_get_request( $run->id )['items'];
		$this->assertSame( array( true, false ), array_column( $items, 'is_gone' ) );
		$this->assertSame( 'Gone', $items[0]['title'] );
		$this->login( $editor );
		$this->assertCount( 1, wp_get_request( $run->id )['items'] );
	}

	public function test_what_is_deleted_after_the_change_is_in_the_list() {
		$posts = self::factory()->post->create_many( 3, array( 'post_title' => 'Post' ) );
		$run   = $this->start(
			static function ( WP_Run $run ) use ( $posts ) {
				foreach ( $posts as $id ) {
					$run->step(
						"x$id",
						static function () use ( $id ) {
							wp_update_post(
								array(
									'ID'         => $id,
									'post_title' => "New $id",
								)
							);
						}
					);
				}
				return 1;
			}
		);
		$this->assertCount( 3, wp_get_request( $run->id )['items'] );
		wp_delete_post( $posts[1], true );
		$request = wp_get_request( $run->id );
		$this->assertCount( 3, $request['items'], wp_json_encode( array( $request, wp_get_changes( $run->id ) ) ) );
		$this->assertCount( 1, array_filter( array_column( $request['items'], 'is_gone' ) ) );
	}

	public function test_a_revision_leads_to_the_request() {
		$post = self::factory()->post->create();
		$run  = $this->start( static fn( WP_Run $run ) => $run->step( 'a', static fn() => self::change( $post ) ) );
		$new  = wp_get_latest_revision_id_and_total_count( $post )['latest_id'];
		$this->assertSame( $run->id, get_metadata( 'post', $new, WP_Run_Record::REVISION_META, true ) );

		wp_update_post(
			array(
				'ID'           => $post,
				'post_content' => 'By a person',
			)
		);
		$data = rest_do_request( new WP_REST_Request( 'GET', "/wp/v2/posts/$post/revisions" ) )->get_data();
		$this->assertCount( 2, $data );
		$request = new WP_REST_Request( 'GET', "/wp/v2/posts/$post/revisions" );
		$request->set_param( 'context', 'edit' );
		$this->assertSame( array( '', wp_get_request_url( $run->id ) ), array_column( rest_do_request( $request )->get_data(), 'request_url' ) );
	}

	public function test_every_change_of_a_post_has_a_revision_with_the_request() {
		$post = self::factory()->post->create();
		$run  = $this->start(
			static function ( WP_Run $run ) use ( $post ) {
				$run->step( 'a', static fn() => self::change( $post ) );
				$run->step( 'b', static fn() => self::change( $post ) );
			}
		);
		$ids  = array_keys( wp_get_post_revisions( $post ) );
		$this->assertCount( 2, $ids );
		foreach ( $ids as $id ) {
			$this->assertSame( $run->id, get_metadata( 'post', $id, WP_Run_Record::REVISION_META, true ) );
		}
	}

	/** WordPress notes what changed, so code that knows nothing about requests is there too. */
	public function test_an_item_counts_once_with_what_happened_last() {
		$run = $this->start(
			static function ( WP_Run $run ) {
				$id = $run->step(
					'new',
					static fn() => wp_insert_post(
						array(
							'post_title'  => 'New',
							'post_status' => 'publish',
						)
					)
				);
				$run->step( 'update', static fn() => self::change( $id ) );
				$run->step( 'trash', static fn() => self::change( $id, 'trash' ) );
				$run->step( 'setting', static fn() => update_option( 'blogdescription', 'Open on Sundays' ) );
			}
		);
		$this->assertSame( 2, $run->count_changes() );
		$items = wp_get_request( $run->id )['items'];
		$this->assertSame( array( 'trash', 'update' ), array_column( $items, 'action' ) );
	}

	public function test_a_question_is_a_notification_and_a_search_finds_the_request() {
		$run = $this->start( static fn( WP_Run $run ) => $run->ask( 'ok', array( 'message' => 'Publish it?' ) ) );

		$this->assertSame( 1, _wp_count_request_notifications( array() ) );
		$this->assertSame( 0, _wp_count_request_notifications( array( $run->id ) ) );
		$found = _wp_get_request_notifications(
			array(
				'number'  => 5,
				'before'  => null,
				'exclude' => array(),
				'include' => null,
			)
		);
		$this->assertSame( 'Publish it?', $found[ $run->id ]['text'] );

		$request = new WP_REST_Request( 'GET', '/wp-block-editor/v1/admin-search' );
		$request->set_param( 'search', 'OPENING' );
		$this->assertContains( wp_get_request_url( $run->id ), array_column( rest_do_request( $request )->get_data(), 'url' ) );
		$this->login( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertNotContains( wp_get_request_url( $run->id ), array_column( rest_do_request( $request )->get_data(), 'url' ) );
		$this->assertSame( 0, _wp_count_request_notifications( array() ) );
	}
}
