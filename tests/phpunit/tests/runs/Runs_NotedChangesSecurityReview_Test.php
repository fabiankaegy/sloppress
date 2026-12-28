<?php

/**
 * Tests from the security review of the page about a request. Each one asserts the safe behavior.
 *
 * @group runs
 *
 * @covers WP_Run_Record
 * @covers ::wp_get_request
 */
class Runs_NotedChangesSecurityReview_Test extends WP_UnitTestCase {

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

	private function mixed(): WP_Run {
		register_setting(
			'general',
			'review_api_key',
			array(
				'type'         => 'string',
				'show_in_rest' => true,
			)
		);
		$post = self::factory()->post->create(
			array(
				'post_title'  => 'Private plan',
				'post_status' => 'private',
				'post_author' => self::$owner,
			)
		);
		$term = self::factory()->category->create( array( 'name' => 'Before' ) );
		return $this->start(
			static function ( WP_Run $run ) use ( $post, $term ) {
				$run->step(
					'all',
					static function () use ( $post, $term ) {
						update_option( 'blogname', 'Another name' );
						update_option( 'review_api_key', 'sk-very-secret' );
						wp_update_term( $term, 'category', array( 'name' => 'After' ) );
						wp_update_post(
							array(
								'ID'           => $post,
								'post_content' => 'New',
							)
						);
						return 'done';
					}
				);
				return array( 'text' => 'A private answer.' );
			}
		);
	}

	/** Holds: each person only sees what they can edit, and nobody a secret. Before and after a week. */
	public function test_who_sees_what() {
		$run    = $this->mixed();
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		for ( $i = 0; $i < 2; $i++ ) {
			$this->login( self::$owner );
			$mine = wp_get_request( $run->id );
			$this->assertSame( (bool) $i, $mine['is_short'] );
			$text = wp_json_encode( $mine );
			foreach ( array( 'Private plan', 'After' ) as $title ) {
				$this->assertStringContainsString( $title, $text );
			}
			$this->assertStringNotContainsString( 'sk-very-secret', $text );
			$this->assertStringNotContainsString( 'sk-very-secret', wp_json_encode( $run->get_events() ) );

			$this->login( $author );
			$this->assertNull( wp_get_request( $run->id ) );

			$this->login( $editor );
			$kinds = array_column( wp_get_request( $run->id )['items'], 'kind' );
			sort( $kinds );
			$this->assertSame( array( 'Category', 'Post' ), $kinds, 'No setting.' );

			$this->login( $admin );
			$other = wp_get_request( $run->id );
			$this->assertSame( array( '', '', array() ), array( $other['title'], $other['text'], $other['decisions'] ) );
			$this->assertStringNotContainsString( 'Another name', wp_json_encode( $other ) );
			$this->assertCount( 3, $other['items'] );

			$this->login( self::$owner );
			$this->assertNotEmpty( wp_get_run( $run->id ) );
			self::wait_a_week();
		}
	}

	/** Holds: the last action counts, and a deleted post has its name only for the owner. */
	public function test_the_last_action() {
		$a     = self::factory()->post->create( array( 'post_title' => 'Gone' ) );
		$b     = self::factory()->post->create( array( 'post_title' => 'Back' ) );
		$run   = $this->start(
			static function ( WP_Run $run ) use ( $a, $b ) {
				$run->step(
					'all',
					static function () use ( $a, $b ) {
						wp_update_post(
							array(
								'ID'           => $a,
								'post_content' => 'New',
							)
						);
						wp_delete_post( $a, true );
						wp_trash_post( $b );
						wp_untrash_post( $b );
						return 'done';
					}
				);
				return array( 'text' => 'x' );
			}
		);
		$items = array_column( wp_get_request( $run->id )['items'], 'action', 'title' );
		$this->assertSame(
			array(
				'Gone' => 'delete',
				'Back' => 'update',
			),
			$items
		);
		$this->login( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertStringNotContainsString( 'Gone', wp_json_encode( wp_get_request( $run->id ) ) );
	}

	/** D1: users are what matters most, and the page of the request says something about them. */
	public function test_d1_a_user_is_in_the_record() {
		$run  = $this->start(
			static function ( WP_Run $run ) {
				$run->step(
					'user',
					static fn() => wp_insert_user(
						array(
							'user_login' => 'mara',
							'user_pass'  => 'x',
							'user_email' => 'mara@example.org',
							'role'       => 'administrator',
						)
					)
				);
				return array( 'text' => 'x' );
			}
		);
		$seen = wp_get_request( $run->id );
		$this->assertTrue( (bool) $seen['items'] || ! empty( $seen['undo']['cannot_undo'] ), wp_json_encode( array( $seen['items'], $seen['undo'] ) ) );
		self::wait_a_week( 40 * DAY_IN_SECONDS );
		$seen = wp_get_request( $run->id );
		$this->assertNotEmpty( $seen['items'], 'After a week, nothing says that there is a new administrator.' );
	}

	/** Who got access is there for good, for the owner and for people who can edit users. */
	public function test_who_got_access() {
		$user     = self::factory()->user->create(
			array(
				'role'       => 'subscriber',
				'user_login' => 'known',
			)
		);
		$gone     = self::factory()->user->create(
			array(
				'role'       => 'editor',
				'user_login' => 'gone',
			)
		);
		$run      = $this->start(
			static function ( WP_Run $run ) use ( $user, $gone ) {
				$new = $run->step(
					'add',
					static fn() => wp_insert_user(
						array(
							'user_login' => 'mara',
							'user_pass'  => 'x',
							'user_email' => 'mara@example.org',
							'role'       => 'editor',
						)
					)
				);
				$run->step( 'more', static fn() => get_userdata( $new )->set_role( 'administrator' ) );
				$run->step( 'cap', static fn() => get_userdata( $user )->add_cap( 'manage_options' ) );
				$run->step(
					'delete',
					static function () use ( $gone ) {
						require_once ABSPATH . 'wp-admin/includes/user.php';
						return wp_delete_user( $gone );
					}
				);
				return array( 'text' => 'x' );
			}
		);
		$expected = array(
			'mara'  => array( 'create', 'Administrator', false ),
			'known' => array( 'update', 'Subscriber, manage_options', false ),
			'gone'  => array( 'delete', '', true ),
		);
		$get      = static function () use ( $run ): array {
			$items = array();
			foreach ( wp_get_request( $run->id )['items'] ?? array() as $item ) {
				$items[ $item['title'] ] = array( $item['action'], $item['status'], $item['is_gone'] );
			}
			return $items;
		};
		$this->assertSame( $expected, $get() );
		$this->assertSame( 3, $run->count_changes() );
		self::wait_a_week();
		$this->assertSame( $expected, $get() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertNull( wp_get_request( $run->id ) );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $admin );
		}
		wp_set_current_user( $admin );
		$this->assertSame( array( 'mara', 'known' ), array_keys( $get() ) );
	}
}
