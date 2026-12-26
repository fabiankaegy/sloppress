<?php
/**
 * Tests that a plugin can do an action of WordPress with only its first argument, as many old ones do.
 *
 * @group hooks
 */
class Hooks_ListenersWithFewerArguments_Test extends WP_UnitTestCase {
	private static int $user_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$user_id = $factory->user->create( array( 'user_pass' => 'password' ) );
	}

	/**
	 * Each one is a listener that WordPress does not have without the fork.
	 *
	 * @dataProvider data_listeners
	 *
	 * @param string  $hook     Name of the action.
	 * @param string  $callback Name of the function.
	 * @param Closure $get      Returns the first argument.
	 */
	public function test_one_argument_is_enough( string $hook, string $callback, Closure $get ) {
		$this->assertNotFalse( has_action( $hook, $callback ), 'It listens to that.' );
		$callback( $get( self::factory() ) );
		$this->assertSame( 1, count( array_filter( ( new ReflectionFunction( $callback ) )->getParameters(), static fn( $parameter ) => ! $parameter->isOptional() ) ) );
	}

	public static function data_listeners(): array {
		$user   = static fn() => self::$user_id;
		$post   = static fn( $factory ) => $factory->post->create();
		$status = static fn() => 'publish';
		$list   = array(
			array( 'profile_update', '_wp_end_connected_apps_after_profile_update', $user ),
			array( 'profile_update', '_wp_check_runs_after_profile_update', $user ),
			array( 'profile_update', '_wp_end_login_wait_after_new_password', $user ),
			array( 'wp_set_password', '_wp_end_connected_apps_after_password_change', static fn() => 'password' ),
			array( 'wp_set_password', '_wp_check_runs_after_new_password', static fn() => 'password' ),
			array( 'wp_login', '_wp_stop_early_wp_login', static fn() => get_userdata( self::$user_id )->user_login ),
			array( 'updated_user_meta', '_wp_check_runs_of_user', static fn() => 1 ),
			array( 'added_comment_meta', '_wp_clean_waiting_comments_cache', static fn() => 1 ),
			array( 'transition_comment_status', '_wp_update_comment_notifications', static fn() => 'approved' ),
			array( 'transition_post_status', '_wp_notice_post_published', $status ),
			array( 'transition_post_status', 'wp_add_new_page_to_menus', $status ),
			array( 'post_updated', 'wp_update_post_in_menus', $post ),
			array( 'post_updated', '_wp_claim_edited_synced_pattern_copy', $post ),
			array( 'edit_terms', 'wp_update_term_in_menus', static fn( $factory ) => $factory->category->create() ),
			array( 'switch_theme', '_wp_keep_synced_patterns_on_theme_switch', static fn() => 'Theme' ),
			array( 'upgrader_process_complete', '_wp_notice_updated', static fn() => new stdClass() ),
			array( 'registered_post_type', 'wp_admin_app_register_post_type', static fn() => 'post' ),
			array( '_wp_put_post_revision', '_wp_note_fields_of_revision', static fn( $factory ) => wp_save_post_revision( $factory->post->create( array( 'post_content' => 'New' ) ) ) ),
		);
		return array_combine( array_map( static fn( $item ) => "$item[0]: $item[1]", $list ), $list );
	}

	/**
	 * The change log listens with functions that have no name, and methods of its own.
	 */
	public function test_the_change_log_needs_one_argument() {
		global $wp_filter;

		$checked = 0;
		foreach ( $wp_filter as $hook => $listeners ) {
			foreach ( array_merge( ...array_values( $listeners->callbacks ) ) as $listener ) {
				$callback = $listener['function'];
				if ( ! $callback instanceof Closure && ! ( is_array( $callback ) && WP_Change_Log::class === $callback[0] ) ) {
					continue;
				}
				$function = new ReflectionFunction( Closure::fromCallable( $callback ) );
				if ( WP_Change_Log::class === $function->getClosureScopeClass()?->name ) {
					$this->assertLessThanOrEqual( 1, $function->getNumberOfRequiredParameters(), $hook );
					++$checked;
				}
			}
		}
		$this->assertGreaterThan( 30, $checked );
	}

	/** Lets somebody connect an app, wait after wrong answers, and have a run that ends with a new password. */
	private function prepare_user(): void {
		WP_Connected_Apps::create_code(
			self::$user_id,
			array(
				'client'       => array(
					'id'   => 'https://app.example/client',
					'name' => 'App',
					'host' => 'app.example',
				),
				'redirect_uri' => 'https://app.example/back',
				'challenge'    => str_repeat( 'a', 43 ),
				'resource'     => rest_url(),
				'scopes'       => array( 'read' ),
			)
		);
		for ( $i = 0; $i < WP_Login_Limit::TRIES; $i++ ) {
			WP_Login_Limit::take( get_userdata( self::$user_id ) );
		}
		delete_user_meta( self::$user_id, WP_Run_Owner::PASSWORD_META );
	}

	/** @return array{apps: bool, waits: bool, runs: bool} What is still as it was. */
	private function get_state(): array {
		return array(
			'apps'  => WP_Connected_Apps::has_any( self::$user_id ),
			'waits' => WP_Login_Limit::read( self::$user_id )['from'] > time(),
			'runs'  => ! metadata_exists( 'user', self::$user_id, WP_Run_Owner::PASSWORD_META ),
		);
	}

	public function test_a_profile_without_the_old_data_ends_nothing() {
		// This one is from WordPress itself, only runs in the admin, and needs both.
		remove_action( 'profile_update', 'default_password_nag_edit_user' );
		$this->prepare_user();
		do_action( 'profile_update', self::$user_id );
		$this->assertSame(
			array(
				'apps'  => true,
				'waits' => true,
				'runs'  => true,
			),
			$this->get_state()
		);

		// Nobody knows the old password from this either.
		do_action( 'profile_update', self::$user_id, (object) array( 'ID' => self::$user_id ) );
		$this->assertSame(
			array(
				'apps'  => true,
				'waits' => true,
				'runs'  => true,
			),
			$this->get_state()
		);

		$old = (object) array( 'user_pass' => 'another' );
		do_action( 'profile_update', self::$user_id, $old );
		$this->assertSame(
			array(
				'apps'  => false,
				'waits' => false,
				'runs'  => false,
			),
			$this->get_state()
		);
	}

	public function test_a_new_password_without_the_old_user_ends_the_connections() {
		$this->prepare_user();
		do_action( 'wp_set_password', 'password', self::$user_id );
		$state = $this->get_state();
		$this->assertFalse( $state['apps'] );
		$this->assertFalse( $state['runs'] );
	}
}
