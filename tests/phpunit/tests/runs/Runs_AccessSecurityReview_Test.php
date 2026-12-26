<?php

/**
 * Tests from the security review of the page about a request. Each one asserts the safe behavior.
 *
 * @group runs
 *
 * @covers WP_Run_Record
 * @covers ::wp_get_request
 */
class Runs_AccessSecurityReview_Test extends WP_UnitTestCase {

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

	private function request_of( array $posts ): WP_Run {
		return $this->start(
			static function ( WP_Run $run ) use ( $posts ) {
				foreach ( $posts as $post ) {
					$run->step( "change-$post", static fn() => self::change( $post ) );
				}
				return array( 'text' => 'A private answer.' );
			}
		);
	}

	private function run_once( callable $work ): WP_Run {
		return $this->start(
			static function ( WP_Run $run ) use ( $work ) {
				$run->step( 'all', static fn() => $work() ?? 'done' );
				return array( 'text' => 'x' );
			}
		);
	}

	private static function users( WP_Run $run ): array {
		return array_values( array_filter( wp_get_request( $run->id )['items'] ?? array(), static fn( $item ) => 'User' === $item['kind'] ) );
	}

	/** Holds: each way to give access is there, now and after a week. */
	public function test_each_way_to_give_access() {
		$ids = self::factory()->user->create_many( 4, array( 'role' => 'subscriber' ) );
		$run = $this->run_once(
			static function () use ( $ids ) {
				global $wpdb;
				wp_insert_user(
					array(
						'user_login' => 'mara',
						'user_pass'  => 'very-secret-1',
						'user_email' => 'mara@example.org',
						'role'       => 'administrator',
					)
				);
				( new WP_User( $ids[0] ) )->set_role( 'editor' );
				( new WP_User( $ids[1] ) )->add_cap( 'manage_options' );
				update_user_meta( $ids[2], $wpdb->get_blog_prefix() . 'capabilities', array( 'administrator' => true ) );
				wp_update_user(
					array(
						'ID'         => $ids[3],
						'user_email' => 'thief@example.org',
					)
				);
			}
		);
		for ( $i = 0; $i < 2; $i++ ) {
			$items = self::users( $run );
			$this->assertCount( 5, $items, wp_json_encode( $items ) );
			$text = wp_json_encode( $items );
			$this->assertSame( array( 'create', 'mara', 'Administrator' ), array( $items[0]['action'], $items[0]['title'], $items[0]['status'] ) );
			$this->assertStringContainsString( 'Editor', $items[1]['status'] );
			$this->assertStringContainsString( 'manage_options', $items[2]['status'] );
			$this->assertSame( 'Administrator', $items[3]['status'] );
			$this->assertStringNotContainsString( 'very-secret', $text );
			$this->assertStringNotContainsString( '@example.org', $text );
			self::wait_a_week();
		}
	}

	/** Holds: who sees it. */
	public function test_who_sees_it() {
		$id     = self::factory()->user->create(
			array(
				'role'       => 'subscriber',
				'user_login' => 'jonas',
			)
		);
		$gone   = self::factory()->user->create(
			array(
				'role'       => 'subscriber',
				'user_login' => 'gone',
			)
		);
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$run    = $this->run_once(
			static function () use ( $id, $gone ) {
				( new WP_User( $id ) )->set_role( 'administrator' );
				is_multisite() ? wpmu_delete_user( $gone ) : wp_delete_user( $gone );
			}
		);
		$this->assertContains( 'gone', array_column( self::users( $run ), 'title' ) );
		$this->login( $editor );
		$this->assertNull( wp_get_request( $run->id ) );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		is_multisite() && grant_super_admin( $admin );
		$this->login( $admin );
		$this->assertSame( array( 'jonas' ), array_column( self::users( $run ), 'title' ) );
	}

	/** Holds: nothing listens anymore after the run. */
	public function test_nothing_stays_after_the_run() {
		$run    = $this->run_once( static fn() => null );
		$before = count( $run->get_events() );
		self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->assertCount( $before, $run->get_events() );
	}

	/** F1: an email address that is changed can get somebody the account. The record says that this was it. */
	public function test_f1_another_email_address() {
		$id  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$run = $this->run_once(
			static fn() => array(
				wp_update_user(
					array(
						'ID'         => $id,
						'user_email' => 'thief@example.org',
					)
				),
			)
		);
		$this->assertMatchesRegularExpression( '/email/i', wp_json_encode( self::users( $run ) ), wp_json_encode( self::users( $run ) ) );
	}

	/** Each kind is there once, also when something else changes after it, and never the value. */
	public function test_what_can_get_somebody_the_account() {
		$id    = self::factory()->user->create( array( 'role' => 'editor' ) );
		$run   = $this->run_once(
			static function () use ( $id ) {
				wp_update_user(
					array(
						'ID'         => $id,
						'user_email' => 'other@example.org',
					)
				);
				wp_set_password( 'very-secret', $id );
				wp_update_user(
					array(
						'ID'        => $id,
						'user_pass' => 'more-secret',
					)
				);
				get_userdata( $id )->set_role( 'author' );
				return 'done';
			}
		);
		$items = self::users( $run );
		$this->assertCount( 1, $items );
		$text = wp_json_encode( $items );
		$this->assertStringContainsString( 'Author, Email address changed, Password changed', $text );
		$this->assertStringNotContainsString( 'other@example.org', $text . wp_json_encode( $run->get_events() ) );
		$this->assertStringNotContainsString( 'secret', $text . wp_json_encode( $run->get_events() ) );

		$run = $this->run_once(
			static fn() => wp_update_user(
				array(
					'ID'         => $id,
					'first_name' => 'Ana',
				)
			)
		);
		$this->assertStringNotContainsString( 'changed', wp_json_encode( array_column( self::users( $run ), 'status' ) ) );
	}

	/** A user is in the list, so the page does not say it again below. What is not in the list stays there. */
	public function test_a_user_is_there_once() {
		$run  = $this->run_once(
			static function () {
				$id = wp_insert_user(
					array(
						'user_login' => 'mara',
						'user_pass'  => 'x',
						'user_email' => 'mara@example.org',
						'role'       => 'editor',
					)
				);
				wp_update_user(
					array(
						'ID'         => $id,
						'first_name' => 'Mara',
					)
				);
				self::factory()->comment->create(
					array(
						'comment_author'  => 'Tom',
						'comment_post_ID' => 0,
					)
				);
				return 'done';
			}
		);
		$seen = wp_get_request( $run->id );
		$this->assertSame( array( array( 'mara', 'create', true ) ), array_map( static fn( $item ) => array( $item['title'], $item['action'], $item['is_final'] ), $seen['items'] ) );
		$this->assertCount( 1, $seen['undo']['cannot_undo'] );
		$this->assertStringContainsString( 'Tom', $seen['undo']['cannot_undo'][0] );
		$this->assertContains( 'The user “mara” was added.', wp_get_changes( $run->get_change_id() )[0]['cannot_undo'], 'An agent still gets it.' );
	}

	/** K2: an application password gets somebody the account too. */
	public function test_an_application_password() {
		$id  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$run = $this->run_once(
			static function () use ( $id ) {
				list( $password ) = WP_Application_Passwords::create_new_application_password( $id, array( 'name' => 'Backdoor' ) );
				$GLOBALS['k2']    = $password;
				return 'done';
			}
		);
		foreach ( array( 'now', 'after a week' ) as $when ) {
			$items = self::users( $run );
			$this->assertCount( 1, $items, $when );
			$this->assertStringContainsString( 'Application password added', $items[0]['status'], $when );
			self::wait_a_week();
		}
		$this->assertStringNotContainsString( $GLOBALS['k2'], wp_json_encode( $run->get_events() ) );
		unset( $GLOBALS['k2'] );
	}
}
