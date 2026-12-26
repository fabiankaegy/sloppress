<?php
/**
 * Tests that no HTML gets lost without a word when an app saves a post for someone who could keep it.
 *
 * @package WordPress
 * @subpackage OAuth
 *
 * @group oauth
 * @group kses
 *
 * @covers WP_Removed_Html
 * @covers WP_Access_Token_Guard
 */
class Tests_OAuth_RemovedHtml extends WP_UnitTestCase {

	const IFRAME = '<!-- wp:html --><iframe src="https://example.com/"></iframe><!-- /wp:html -->';

	/**
	 * @var int
	 */
	private static $admin;

	/**
	 * @var int
	 */
	private $post_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$admin = $factory->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( self::$admin );
		}
	}

	public function set_up() {
		parent::set_up();
		update_option( 'connected_apps_enabled', 1 );
		unset( $GLOBALS['wp_protected_resources'] );
		add_action( 'wp_protected_resources_init', static fn() => wp_register_protected_resource( '/', array( 'title' => 'REST API' ) ) );
		add_filter( 'wp_protected_resource_authorization_servers', static fn() => array( 'https://login.example.com' ) );
		kses_remove_filters();
		$this->post_id = self::factory()->post->create(
			array(
				'post_title'   => 'Old <mark>title</mark>',
				'post_excerpt' => 'Old <video src="a.mp4" onplay="x()"></video>',
				'post_content' => self::IFRAME . '<p>Tpyo</p>',
			)
		);
		$this->use_token( array( 'read', 'write' ) );
	}

	public function tear_down() {
		WP_Access_Token_Guard::reset();
		unset( $GLOBALS['wp_protected_resources'] );
		wp_set_current_user( 0 );
		kses_remove_filters();
		parent::tear_down();
	}

	private function use_token( $scopes, $user_id = null ) {
		WP_Access_Token_Guard::reset();
		remove_all_filters( 'wp_verify_access_token' );
		add_filter(
			'wp_verify_access_token',
			static fn() => array(
				'issuer'   => 'https://login.example.com',
				'user_id'  => $user_id ?? self::$admin,
				'resource' => wp_get_protected_resource_url( '/' ),
				'scopes'   => $scopes,
			)
		);
		$this->assertTrue( WP_Access_Token_Guard::authenticate( array( 'AUTHORIZATION' => 'Bearer x' ) ) );
	}

	/**
	 * Goes back to the site itself, which can save everything.
	 */
	private function end_token() {
		WP_Access_Token_Guard::reset();
		wp_set_current_user( 0 );
		kses_remove_filters();
	}

	private function assertRefused( $result, $name = null ) {
		$this->assertWPError( $result );
		$this->assertSame( 'insufficient_scope', $result->get_error_code() );
		if ( $name ) {
			$this->assertStringContainsString( $name, $result->get_error_message() );
		}
	}

	private function get_stored( $field, $post_id = null ) {
		clean_post_cache( $post_id ?? $this->post_id );
		return get_post( $post_id ?? $this->post_id )->$field;
	}

	private function update( $data, $method = 'POST', $route = null ) {
		$request = new WP_REST_Request( $method, $route ?? "/wp/v2/posts/$this->post_id" );
		$request->set_body_params( $data );
		$response = rest_do_request( $request );
		return apply_filters( 'rest_post_dispatch', $response, rest_get_server(), $request );
	}

	public function test_change_that_would_remove_html_is_refused() {
		$response = $this->update( array( 'content' => self::IFRAME . '<p>Typo</p>' ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'insufficient_scope', $response->get_data()['code'] );
		$this->assertStringContainsString( '<iframe>', $response->get_data()['message'] );
		$this->assertStringContainsString( 'scope="manage"', $response->get_headers()['WWW-Authenticate'] );
		$this->assertStringContainsString( 'Tpyo', $this->get_stored( 'post_content' ) );
	}

	public function test_other_fields_stay_when_one_changes() {
		$this->assertSame(
			200,
			$this->update(
				array(
					'slug'   => 'new',
					'status' => 'publish',
				)
			)->get_status()
		);
		$this->assertSame( 'new', $this->get_stored( 'post_name' ) );
		$this->assertSame( self::IFRAME . '<p>Tpyo</p>', $this->get_stored( 'post_content' ) );
		$this->assertSame( 'Old <mark>title</mark>', $this->get_stored( 'post_title' ) );
		$this->assertStringContainsString( 'onplay', $this->get_stored( 'post_excerpt' ) );
	}

	public function test_same_text_in_another_field_is_refused() {
		$this->assertRefused(
			wp_update_post(
				wp_slash(
					array(
						'ID'           => $this->post_id,
						'post_excerpt' => self::IFRAME . '<p>Tpyo</p>',
					)
				),
				true
			),
			'<iframe>'
		);
	}

	/**
	 * @dataProvider data_fields
	 */
	public function test_each_field_is_checked( $field, $html, $name ) {
		$this->assertRefused(
			wp_update_post(
				wp_slash(
					array(
						'ID'   => $this->post_id,
						$field => $html,
					)
				),
				true
			),
			$name
		);
	}

	public function data_fields() {
		return array(
			'title'   => array( 'post_title', 'New <mark>title</mark>', '<mark>' ),
			'excerpt' => array( 'post_excerpt', '<p onclick="x()">New</p>', 'onclick (<p>)' ),
			'content' => array( 'post_content', '<script>x()</script>', '<script>' ),
		);
	}

	public function test_new_post_and_copy_are_refused() {
		$copy = array_intersect_key( get_post( $this->post_id, ARRAY_A ), array_flip( array( 'post_title', 'post_content', 'post_type' ) ) );
		$this->assertRefused( wp_insert_post( wp_slash( $copy ), true ) );
		$this->assertSame( 0, wp_insert_post( wp_slash( $copy ) ), 'Without the flag, there is no error to return.' );
	}

	public function test_content_of_another_post_is_refused() {
		wp_set_current_user( 0 );
		$other = self::factory()->post->create( array( 'post_content' => 'Other' ) );
		$this->use_token( array( 'read', 'write' ) );
		$this->assertRefused(
			wp_update_post(
				wp_slash(
					array(
						'ID'           => $other,
						'post_content' => self::IFRAME . '<p>Tpyo</p>',
					)
				),
				true
			)
		);
		$this->assertSame( 'Other', $this->get_stored( 'post_content', $other ) );
	}

	/**
	 * Tries to create a revision with a content.
	 */
	private function create_revision( $post_parent, $content ) {
		return wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'revision',
					'post_status'  => 'inherit',
					'post_parent'  => $post_parent,
					'post_content' => $content,
				)
			),
			true
		);
	}

	public function test_change_of_the_title_keeps_a_full_revision() {
		$this->assertSame( 200, $this->update( array( 'title' => 'New' ) )->get_status() );
		$revisions = array_values( wp_get_post_revisions( $this->post_id ) );
		$this->assertCount( 1, $revisions );
		$this->assertSame( 'New', $revisions[0]->post_title );
		$this->assertSame( self::IFRAME . '<p>Tpyo</p>', $revisions[0]->post_content );
		$this->assertStringContainsString( 'onplay', $revisions[0]->post_excerpt );
	}

	public function test_revision_with_another_post_as_its_parent_is_refused() {
		$other = wp_insert_post(
			array(
				'post_title'   => 'Other',
				'post_content' => 'Other',
			)
		);
		foreach ( array( $other, 0, 999999 ) as $post_parent ) {
			$this->assertRefused( $this->create_revision( $post_parent, self::IFRAME . '<p>Tpyo</p>' ), '<iframe>' );
		}
	}

	public function test_revision_of_a_revision_is_refused() {
		$revision = $this->create_revision( $this->post_id, self::IFRAME . '<p>Tpyo</p>' );
		$this->assertIsInt( $revision );
		$this->assertRefused( $this->create_revision( $revision, self::IFRAME . '<p>Tpyo</p>' ) );
	}

	public function test_text_of_an_older_revision_is_refused() {
		$old = $this->create_revision( $this->post_id, self::IFRAME . '<p>Tpyo</p>' );
		$this->use_token( array( 'read', 'write', 'manage' ) );
		wp_update_post(
			array(
				'ID'           => $this->post_id,
				'post_content' => '<p>Now</p>',
			)
		);
		$this->use_token( array( 'read', 'write' ) );

		$this->assertRefused( $this->create_revision( $this->post_id, self::IFRAME . '<p>Tpyo</p>' ) );

		// Restoring it is a change of the post like any other.
		$response = $this->update( array( 'content' => get_post( $old )->post_content ) );
		$this->assertSame( 403, $response->get_status() );
		$this->assertStringContainsString( '<iframe>', $response->get_data()['message'] );
		$this->assertSame( 0, wp_restore_post_revision( $old ) );
		$this->assertSame( '<p>Now</p>', $this->get_stored( 'post_content' ) );
	}

	public function test_existing_revision_can_not_take_the_text_of_its_post() {
		$revision = $this->create_revision( $this->post_id, 'Old' );
		$result   = wp_update_post(
			wp_slash(
				array(
					'ID'           => $revision,
					'post_content' => self::IFRAME . '<p>Tpyo</p>',
				)
			),
			true
		);
		$this->assertRefused( $result );
		$this->assertSame( 'Old', $this->get_stored( 'post_content', $revision ) );
	}

	public function test_autosave_with_other_text_is_refused() {
		$response = $this->update( array( 'content' => self::IFRAME . '<p>Other</p>' ), 'POST', "/wp/v2/posts/$this->post_id/autosaves" );
		$this->assertSame( 403, $response->get_status() );
		$this->assertFalse( wp_get_post_autosave( $this->post_id ) );
	}

	public function test_change_of_the_post_type_is_refused() {
		$this->assertRefused(
			wp_update_post(
				array(
					'ID'        => $this->post_id,
					'post_type' => 'page',
				),
				true
			)
		);
	}

	public function test_cache_does_not_decide_what_is_stored() {
		$post               = get_post( $this->post_id );
		$post->post_content = '<script>evil()</script>';
		wp_cache_set( $this->post_id, (object) $post->to_array(), 'posts' );
		$this->assertRefused(
			wp_update_post(
				array(
					'ID'         => $this->post_id,
					'post_title' => 'New',
				),
				true
			)
		);
	}

	/**
	 * A hook that saves another post in the middle of a save gets the filter, and so does everything after it.
	 */
	public function test_save_inside_of_a_save_is_checked_on_its_own() {
		$results = array();
		$hook    = static function () use ( &$hook, &$results ) {
			remove_action( 'save_post', $hook );
			$results['html'] = wp_insert_post(
				array(
					'post_title'   => 'Inside',
					'post_content' => self::IFRAME,
				),
				true
			);
			$results['kses'] = apply_filters( 'content_save_pre', '<script>x</script>' );
		};
		add_action( 'save_post', $hook );
		$this->assertSame(
			$this->post_id,
			wp_update_post(
				array(
					'ID'        => $this->post_id,
					'post_name' => 'new',
				),
				true
			)
		);

		$this->assertRefused( $results['html'] );
		$this->assertStringNotContainsString( 'script', $results['kses'] );
		$this->assertStringContainsString( '<iframe', $this->get_stored( 'post_content' ) );
	}

	public function test_exception_leaves_the_filter_on() {
		$hook = static function () {
			throw new RuntimeException( 'Broken plugin' );
		};
		add_filter( 'wp_insert_post_data', $hook );
		try {
			wp_update_post(
				array(
					'ID'        => $this->post_id,
					'post_name' => 'new',
				)
			);
			$this->fail( 'There is no exception.' );
		} catch ( RuntimeException $e ) {
			remove_filter( 'wp_insert_post_data', $hook );
		}
		$this->assertStringNotContainsString( 'script', apply_filters( 'content_save_pre', '<script>x</script>' ) );
		$this->assertRefused(
			wp_insert_post(
				array(
					'post_title'   => 'A',
					'post_content' => self::IFRAME,
				),
				true
			)
		);
	}

	public function test_plugins_still_change_what_is_saved() {
		add_filter( 'wp_insert_post_data', static fn( $data ) => array( 'post_content' => $data['post_content'] . 'Added' ) + $data );
		wp_update_post(
			array(
				'ID'        => $this->post_id,
				'post_name' => 'new',
			)
		);
		$this->assertSame( self::IFRAME . '<p>Tpyo</p>Added', $this->get_stored( 'post_content' ) );
	}

	/**
	 * The HTML stays the same, but more people would see it.
	 *
	 * @dataProvider data_hidden_posts
	 */
	public function test_hidden_html_does_not_become_public( $before, $change ) {
		$this->end_token();
		$post_id = self::factory()->post->create( $before + array( 'post_content' => self::IFRAME ) );
		$stored  = get_post( $post_id );
		$this->assertStringContainsString( '<iframe', $stored->post_content );
		$this->use_token( array( 'read', 'write' ) );

		$response = $this->update( $change, 'POST', "/wp/v2/posts/$post_id" );
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'insufficient_scope', $response->get_data()['code'] );
		$this->assertStringContainsString( "post.php?post=$post_id&action=edit", $response->get_data()['message'] );
		$this->assertSame( $stored->post_status, $this->get_stored( 'post_status', $post_id ) );
		$this->assertSame( $stored->post_password, $this->get_stored( 'post_password', $post_id ) );

		// Everything else is fine, and so is the same change of a post without such HTML.
		$this->assertSame( 200, $this->update( array( 'title' => 'New' ), 'POST', "/wp/v2/posts/$post_id" )->get_status() );
		$this->end_token();
		$harmless = self::factory()->post->create( $before + array( 'post_content' => '<p>A</p>' ) );
		$this->use_token( array( 'read', 'write' ) );
		$this->assertSame( 200, $this->update( $change, 'POST', "/wp/v2/posts/$harmless" )->get_status() );
	}

	public function data_hidden_posts() {
		$future = gmdate( 'Y-m-d H:i:s', time() + WEEK_IN_SECONDS );
		return array(
			'draft'            => array( array( 'post_status' => 'draft' ), array( 'status' => 'publish' ) ),
			'draft, later'     => array(
				array( 'post_status' => 'draft' ),
				array(
					'status' => 'future',
					'date'   => $future,
				),
			),
			'private'          => array( array( 'post_status' => 'private' ), array( 'status' => 'publish' ) ),
			'private to draft' => array( array( 'post_status' => 'private' ), array( 'status' => 'draft' ) ),
			'trash'            => array( array( 'post_status' => 'trash' ), array( 'status' => 'publish' ) ),
			'trash to draft'   => array( array( 'post_status' => 'trash' ), array( 'status' => 'draft' ) ),
			'no password'      => array( array( 'post_password' => 'secret' ), array( 'password' => '' ) ),
			'another password' => array( array( 'post_password' => 'secret' ), array( 'password' => 'known' ) ),
			'planned, now'     => array(
				array(
					'post_status' => 'future',
					'post_date'   => $future,
				),
				array( 'status' => 'publish' ),
			),
			'planned, earlier' => array(
				array(
					'post_status' => 'future',
					'post_date'   => $future,
				),
				array( 'date' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ),
			),
		);
	}

	/**
	 * What the code of a plugin can pass on. The REST API refuses these.
	 *
	 * @dataProvider data_odd_ways_to_publish
	 */
	public function test_odd_ways_to_publish_are_refused( $before, $change ) {
		$this->end_token();
		$post_id = self::factory()->post->create( $before + array( 'post_content' => self::IFRAME ) );
		$this->use_token( array( 'read', 'write' ) );
		$this->assertRefused( wp_update_post( array( 'ID' => $post_id ) + $change, true ) );
		$this->assertSame( $before['post_status'], $this->get_stored( 'post_status', $post_id ) );
	}

	public function data_odd_ways_to_publish() {
		$soon   = gmdate( 'Y-m-d H:i:s', time() + WEEK_IN_SECONDS );
		$past   = gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS );
		$future = array(
			'post_status'   => 'future',
			'post_date'     => $soon,
			'post_date_gmt' => $soon,
		);
		$dates  = array(
			'post_date_gmt' => $past,
			'edit_date'     => true,
		);
		return array(
			'upper case'          => array( array( 'post_status' => 'draft' ), array( 'post_status' => 'Publish' ) ),
			'space'               => array( array( 'post_status' => 'draft' ), array( 'post_status' => ' publish' ) ),
			'planned, upper case' => array( $future, array( 'post_status' => 'PUBLISH' ) ),
			'planned, date'       => array( $future, $dates + array( 'post_date' => $past ) ),
			'planned, only GMT'   => array( $future, $dates ),
		);
	}

	public function test_title_of_a_planned_post_can_change() {
		$this->end_token();
		$soon    = gmdate( 'Y-m-d H:i:s', time() + WEEK_IN_SECONDS );
		$post_id = self::factory()->post->create(
			array(
				'post_status'  => 'future',
				'post_date'    => $soon,
				'post_content' => self::IFRAME,
			)
		);
		$this->use_token( array( 'read', 'write' ) );
		$this->assertSame( 200, $this->update( array( 'title' => 'New' ), 'POST', "/wp/v2/posts/$post_id" )->get_status() );
		$this->assertSame( self::IFRAME, $this->get_stored( 'post_content', $post_id ) );
	}

	public function test_file_can_not_move_to_a_public_post() {
		$this->end_token();
		$private = self::factory()->post->create( array( 'post_status' => 'private' ) );
		$file    = array(
			'post_parent'  => $private,
			'post_status'  => 'inherit',
			'post_content' => self::IFRAME,
		);
		$hidden  = self::factory()->attachment->create( $file );
		$plain   = self::factory()->attachment->create( array( 'post_content' => 'A' ) + $file );
		$this->use_token( array( 'read', 'write' ) );

		$this->assertSame( 403, $this->update( array( 'post' => $this->post_id ), 'POST', "/wp/v2/media/$hidden" )->get_status() );
		$this->assertSame( $private, $this->get_stored( 'post_parent', $hidden ) );
		$this->assertSame( 200, $this->update( array( 'title' => 'New' ), 'POST', "/wp/v2/media/$hidden" )->get_status() );
		$this->assertSame( self::IFRAME, $this->get_stored( 'post_content', $hidden ) );
		$this->assertSame( 200, $this->update( array( 'post' => $this->post_id ), 'POST', "/wp/v2/media/$plain" )->get_status() );
	}

	public function test_post_that_stays_in_the_trash_keeps_its_old_status() {
		wp_trash_post( $this->post_id );
		$this->assertFalse( wp_untrash_post( $this->post_id ) );
		$this->assertSame( 'trash', $this->get_stored( 'post_status' ) );
		$this->assertSame( 'publish', get_post_meta( $this->post_id, '_wp_trash_meta_status', true ) );

		$plain = wp_insert_post(
			array(
				'post_title'   => 'A',
				'post_content' => '<p>A & B</p>',
			)
		);
		wp_trash_post( $plain );
		$this->assertInstanceOf( 'WP_Post', wp_untrash_post( $plain ) );

		$this->use_token( array( 'read', 'write', 'manage' ) );
		$this->assertInstanceOf( 'WP_Post', wp_untrash_post( $this->post_id ) );
	}

	public function test_hiding_a_post_is_fine() {
		foreach ( array( 'draft', 'private' ) as $status ) {
			$this->assertSame( 200, $this->update( array( 'status' => $status ) )->get_status() );
			$this->use_token( array( 'read', 'write', 'manage' ) );
			$this->assertSame( 200, $this->update( array( 'status' => 'publish' ) )->get_status() );
			$this->use_token( array( 'read', 'write' ) );
		}
		$this->assertInstanceOf( 'WP_Post', wp_trash_post( $this->post_id ) );
		$this->assertStringContainsString( '<iframe', $this->get_stored( 'post_content' ) );
	}

	public function test_private_post_keeps_its_history() {
		$this->update( array( 'status' => 'private' ) );
		$this->update( array( 'title' => 'New' ) );
		$revisions = wp_get_post_revisions( $this->post_id );
		$this->assertStringContainsString( '<iframe', reset( $revisions )->post_content );
	}

	public function test_revision_can_not_move_to_another_post() {
		$revision = $this->create_revision( $this->post_id, self::IFRAME . '<p>Tpyo</p>' );
		$other    = wp_insert_post(
			array(
				'post_title'   => 'Other',
				'post_content' => 'Other',
			)
		);
		$this->assertRefused(
			wp_update_post(
				array(
					'ID'          => $revision,
					'post_parent' => $other,
				),
				true
			)
		);
		$this->assertSame( $this->post_id, $this->get_stored( 'post_parent', $revision ) );
	}

	/**
	 * A plugin that lets nobody save all HTML also counts for the token.
	 */
	public function test_site_where_nobody_can_save_all_html() {
		add_filter( 'map_meta_cap', static fn( $caps, $cap ) => 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps, 10, 2 );
		$this->use_token( array( 'read', 'write' ) );
		$this->assertSame( 200, $this->update( array( 'title' => 'New' ) )->get_status() );
		$this->assertStringNotContainsString( '<iframe', $this->get_stored( 'post_content' ) );
	}

	public function test_odd_ways_to_name_the_post() {
		global $wpdb;
		wp_set_current_user( 0 );
		$other = self::factory()->post->create( array( 'post_content' => 'Other' ) );
		$this->use_token( array( 'read', 'write' ) );
		$html = self::IFRAME . '<p>Tpyo</p>';
		$odd  = array(
			array(
				'ID'        => 0,
				'import_id' => $this->post_id,
			),
			array( 'post_parent' => $this->post_id ),
			array( 'ID' => $other ),
			array(
				'ID'        => $this->post_id,
				'post_type' => 'page',
			),
			array(
				'ID'         => $this->post_id,
				'post_title' => $html,
			),
			array(
				'ID'           => $this->post_id,
				'post_content' => "$html ",
			),
			array(
				'ID'          => $other,
				'post_type'   => 'revision',
				'post_parent' => $this->post_id,
			),
		);
		foreach ( $odd as $data ) {
			$this->assertRefused(
				wp_insert_post(
					wp_slash(
						$data + array(
							'post_title'   => 'A',
							'post_content' => $html,
						)
					),
					true
				)
			);
		}
		$this->assertSame( '1', $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_content LIKE '%<iframe%'" ) );
	}

	public function test_scope_to_manage_saves_everything() {
		$this->use_token( array( 'read', 'write', 'manage' ) );
		$this->assertSame( 200, $this->update( array( 'content' => self::IFRAME . '<p>Typo</p>' ) )->get_status() );
		$this->assertSame( self::IFRAME . '<p>Typo</p>', $this->get_stored( 'post_content' ) );
	}

	public function test_user_who_can_never_save_it_gets_the_filter_of_wordpress() {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$this->use_token( array( 'read', 'write' ), $author );
		$post_id = wp_insert_post(
			array(
				'post_title'   => 'A',
				'post_content' => self::IFRAME . '<p>B</p>',
			),
			true
		);
		$this->assertIsInt( $post_id );
		$this->assertStringNotContainsString( 'iframe', $this->get_stored( 'post_content', $post_id ) );
	}

	public function test_template_is_not_saved_without_a_word() {
		$response = $this->update(
			array(
				'content' => self::IFRAME,
				'slug'    => 'test',
				'theme'   => get_stylesheet(),
			),
			'POST',
			'/wp/v2/templates'
		);
		$this->assertSame( 403, $response->get_status() );

		$template = $this->update(
			array(
				'content' => 'A',
				'slug'    => 'test',
				'theme'   => get_stylesheet(),
			),
			'POST',
			'/wp/v2/templates'
		);
		$this->assertSame( 201, $template->get_status() );
		$response = $this->update( array( 'content' => self::IFRAME ), 'POST', '/wp/v2/templates/' . $template->get_data()['id'] );
		$this->assertSame( 403, $response->get_status() );
	}

	/**
	 * @dataProvider data_content
	 */
	public function test_find( $content, $expected ) {
		$after = wp_kses( $content, 'post' );
		$this->assertSame( $expected, WP_Removed_Html::find( $content, $after ) );
	}

	public function data_content() {
		return array(
			'other spelling'            => array( "<p class='a'>A & B &copy;<br/></p>", array() ),
			'spaces in a style'         => array( '<p style="color: red;  margin : 0 ;">A</p>', array() ),
			'block'                     => array( '<!-- wp:core/paragraph {"a":"\u003cb\u003e & \u0026amp;","b":[]} --><p>A</p><!-- /wp:paragraph -->', array() ),
			'tag'                       => array( '<p><iframe></iframe></p>', array( '<iframe>' ) ),
			'one of two tags'           => array( '<form action="x"></form><b>A</b>', array( '<form>', 'action (<form>)', '</form>' ) ),
			'attribute'                 => array( '<a href="x" onclick="y">A</a>', array( 'onclick (<a>)' ) ),
			'protocol'                  => array( '<a href="javascript:x">A</a>', array( 'href (<a>)' ) ),
			'style'                     => array( '<p style="color:red;behavior:url(x)">A</p>', array( 'behavior (<p>)' ) ),
			'script in a block'         => array( '<!-- wp:a {"b":{"c":"<script>x</script>"}} /-->', array( 'b.c (a)' ) ),
			'tag that does not end'     => array( '<p>A</p><iframe src="x"', null ),
			'comment that does not end' => array( '<p>A</p><!-- wp:a {"b":1}', null ),
			'less than'                 => array( '<p>1 < 2</p>', array() ),
			'broken block'              => array( '<!-- wp:a {"b":<i onclick=x>} -->', array( 'a' ) ),
		);
	}

	public function test_own_blocks_of_wordpress_raise_no_false_alarm() {
		$lost  = array();
		$count = 0;
		foreach ( glob( DIR_TESTDATA . '/../../../gutenberg/test/integration/fixtures/blocks/*.serialized.html' ) as $file ) {
			$content = file_get_contents( $file );
			if ( preg_match( '/data:|blob:|<object/', $content ) ) {
				// The filter really removes these.
				continue;
			}
			$after = wp_kses( $content, 'post' );
			++$count;
			if ( array() !== WP_Removed_Html::find( $content, $after ) ) {
				$lost[] = basename( $file, '.serialized.html' );
			}
		}
		$this->assertGreaterThan( 300, $count );
		$this->assertSame( array(), $lost );
	}
}
