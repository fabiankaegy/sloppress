<?php
/**
 * Tests from a security review of the log of changes.
 *
 * @group changes
 */
class Tests_ChangesSecurityReview extends WP_UnitTestCase {
	private $log;

	public function set_up() {
		parent::set_up();
		$this->log = ini_set( 'error_log', '/dev/null' );
		WP_Change_Log::init();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		ini_set( 'error_log', $this->log );
		unset( $GLOBALS['wp_rest_application_password_uuid'] );
		parent::tear_down();
	}

	private function refuse( string $pattern, int $count = PHP_INT_MAX ): Closure {
		$refuse = static function ( $query ) use ( $pattern, &$count ) {
			return preg_match( '/^\s*(INSERT|UPDATE)/i', $query ) && preg_match( $pattern, $query ) && $count-- > 0 ? 'NO SQL' : $query;
		};
		add_filter( 'query', $refuse );
		return $refuse;
	}

	private function as_app( callable $work ) {
		return wp_run_as_ability_caller(
			array(
				'type' => 'app',
				'id'   => 'x',
				'name' => 'x',
			),
			$work
		);
	}

	/** HH1: an app with the ordinary REST API. There is neither a change nor an ability around it. */
	public function test_hh1_rest_api() {
		$id             = self::factory()->post->create( array( 'post_title' => 'Before' ) );
		list( , $item ) = WP_Application_Passwords::create_new_application_password( get_current_user_id(), array( 'name' => 'App' ) );
		$GLOBALS['wp_rest_application_password_uuid'] = $item['uuid'];
		$refuse                                       = $this->refuse( '/_was:/' );
		$request                                      = new WP_REST_Request( 'POST', "/wp/v2/posts/$id" );
		$request->set_param( 'title', 'After' );
		$thrown = null;
		$status = 0;
		try {
			$status = rest_do_request( $request )->get_status();
		} catch ( Throwable $e ) {
			$thrown = get_class( $e );
		}
		remove_filter( 'query', $refuse );
		clean_post_cache( $id );
		$this->assertSame( array( null, 503, 'Before' ), array( $thrown, $status, get_post( $id )->post_title ), 'What was thrown, the status, and the title now' );
	}

	/** HH2: the database refuses the row that says which app it was. */
	public function test_hh2_which_app() {
		$key    = ( new ReflectionClassConstant( 'WP_Change_Log', 'CALLERS_KEY' ) )->getValue();
		$id     = self::factory()->post->create( array( 'post_title' => 'Before' ) );
		$refuse = $this->refuse( '/' . preg_quote( $key, '/' ) . '/', 1 );
		$result = $this->as_app(
			static fn() => wp_run_as_change(
				'a',
				static fn() => wp_update_post(
					array(
						'ID'         => $id,
						'post_title' => 'After',
					),
					true
				)
			)
		);
		remove_filter( 'query', $refuse );
		$this->assertNotWPError( $result );
		$this->assertCount( 1, $this->as_app( static fn() => wp_get_changes( 'a' ) ), 'The app does not find its own change' );
	}

	/** Holds: after it, everything is as before, also in another site of a network. */
	public function test_ok_state_after_it() {
		$site = is_multisite() ? self::factory()->blog->create( array( 'user_id' => get_current_user_id() ) ) : get_current_blog_id();
		$here = get_current_blog_id();
		$work = static function () use ( $site, $here ) {
			$site === $here || switch_to_blog( $site );
			try {
				$id = wp_insert_post(
					array(
						'post_title'  => 'New',
						'post_status' => 'draft',
					),
					true
				);
				return is_int( $id ) ? $id : 0;
			} finally {
				$site === $here || restore_current_blog();
			}
		};
		foreach ( array( '/_was:site/', '/_was:/' ) as $pattern ) {
			$refuse = $this->refuse( $pattern );
			$error  = $this->as_app( static fn() => wp_run_as_change( 'b', $work ) );
			remove_filter( 'query', $refuse );
			$this->assertSame( $here, get_current_blog_id() );
			$this->assertSame( '', $this->state( 'id' ) );
			$this->assertFalse( $this->state( 'is_writing' ) );
			if ( is_multisite() || '/_was:/' === $pattern ) {
				$this->assertWPError( $error );
				$this->assertStringNotContainsString( 'SQL', wp_json_encode( $error ) );
			}
		}
		$id = self::factory()->post->create( array( 'post_title' => 'Before' ) );
		$this->as_app(
			static fn() => wp_run_as_change(
				'c',
				static fn() => wp_update_post(
					array(
						'ID'         => $id,
						'post_title' => 'After',
					)
				)
			)
		);
		$this->assertNotWPError( $this->as_app( static fn() => wp_undo_change( 'c' ) ) );
		$this->assertSame( 'Before', get_post( $id )->post_title );
	}

	private function state( string $name ) {
		return ( new ReflectionProperty( 'WP_Change_Log', $name ) )->getValue();
	}

	/** Holds: undo stops as well, and can go on. A person without an app does not notice anything of the log. */
	public function test_ok_undo_and_people() {
		$id = self::factory()->post->create( array( 'post_title' => 'Before' ) );
		wp_run_as_change(
			'd',
			static fn() => wp_update_post(
				array(
					'ID'         => $id,
					'post_title' => 'After',
				)
			)
		);
		$refuse = $this->refuse( '/_was:/' );
		$error  = wp_undo_change( 'd' );
		$this->assertWPError( $error );
		$this->assertSame( 'change_not_noted', $error->get_error_code() );
		$this->assertSame(
			$id,
			wp_update_post(
				array(
					'ID'           => $id,
					'post_excerpt' => 'Of a person',
				),
				true
			)
		);
		remove_filter( 'query', $refuse );
		clean_post_cache( $id );
		$this->assertNotWPError( wp_undo_change( 'd' ) );
		$this->assertSame( 'Before', get_post( $id )->post_title );
	}
}
