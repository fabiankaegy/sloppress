<?php
/**
 * The fields of a post in its revisions, autosaves and previews.
 *
 * @group post
 * @group revision
 * @group restapi
 */
class Tests_PostFieldRevisions extends WP_UnitTestCase {

	private int $editor;
	private int $post_id;

	public function set_up() {
		parent::set_up();
		register_post_type(
			'project',
			array(
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor', 'custom-fields', 'revisions' ),
			)
		);
		$this->register( 'client' );
		$this->register( 'year', array( 'type' => 'integer' ) );
		$this->register( 'no_field', array( 'label' => '' ) );

		$this->editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $this->editor );
		$this->post_id = self::factory()->post->create(
			array(
				'post_type'    => 'project',
				'post_content' => 'First',
				'post_author'  => self::factory()->user->create( array( 'role' => 'editor' ) ),
				'meta_input'   => array(
					'client' => 'Atomic',
					'year'   => 2025,
				),
			)
		);
	}

	private function register( string $key, array $args = array() ) {
		register_post_meta(
			'project',
			$key,
			$args + array(
				'label'        => ucfirst( $key ),
				'single'       => true,
				'type'         => 'string',
				'show_in_rest' => true,
			)
		);
	}

	private function save( array $data, string $suffix = '' ): WP_REST_Response {
		do_action( 'rest_api_init', rest_get_server() );
		$request = new WP_REST_Request( 'POST', "/wp/v2/project/$this->post_id$suffix" );
		$request->set_param( 'context', 'edit' );
		$request->set_body_params( $data );
		return rest_do_request( $request );
	}

	/** @return array The meta of the autosave of the current user, as the REST API returns it. */
	private function autosave( array $meta, array $data = array() ): array {
		$response = $this->save( array( 'meta' => $meta ) + $data, '/autosaves' );
		$this->assertSame( 200, $response->get_status() );
		return $response->get_data()['meta'];
	}

	public function test_an_autosave_has_the_changes_and_the_post_keeps_its_values() {
		$meta = $this->autosave(
			array(
				'client' => 'Studio "A" \ B',
				'year'   => 2025,
			)
		);

		$this->assertSame( 'Studio "A" \ B', $meta['client'] );
		$this->assertSame( 2025, $meta['year'] );
		$this->assertSame( 'Atomic', get_post_meta( $this->post_id, 'client', true ) );

		// The next one has nothing left of the one before.
		$meta = $this->autosave(
			array(
				'client' => 'Atomic',
				'year'   => null,
			)
		);
		$this->assertSame( 'Atomic', $meta['client'] );
		$this->assertNull( $meta['year'] );
	}

	public function test_an_autosave_only_exists_when_something_changed() {
		$data = array(
			'title'   => get_post( $this->post_id )->post_title,
			'content' => 'First',
		);
		$this->autosave( array( 'client' => 'Other' ), $data );
		$autosave = wp_get_post_autosave( $this->post_id, $this->editor );
		$this->assertInstanceOf( WP_Post::class, $autosave );

		$fields = _wp_get_autosaved_fields(
			get_post( $this->post_id ),
			array(
				'client' => 'Atomic',
				'year'   => 2025,
			)
		);
		$this->assertSame( array(), $fields );
	}

	public function test_an_autosave_of_an_own_draft_saves_the_fields() {
		wp_update_post(
			array(
				'ID'          => $this->post_id,
				'post_author' => $this->editor,
				'post_status' => 'draft',
			)
		);

		$this->autosave( array( 'client' => 'Studio' ) );

		$this->assertSame( 'Studio', get_post_meta( $this->post_id, 'client', true ) );
		$this->assertSame( '2025', get_post_meta( $this->post_id, 'year', true ) );
	}

	public function test_an_autosave_leaves_out_what_the_user_can_not_edit_or_is_not_valid() {
		$this->register( 'budget', array( 'auth_callback' => '__return_false' ) );
		$this->register(
			'stage',
			array(
				'show_in_rest' => array(
					'schema' => array( 'enum' => array( 'open', 'done' ) ),
				),
			)
		);
		update_post_meta( $this->post_id, 'budget', '100' );
		update_post_meta( $this->post_id, 'stage', 'open' );

		$meta = $this->autosave(
			array(
				'budget' => '999',
				'client' => 'Studio',
				'stage'  => 'other',
			)
		);

		$this->assertSame( '100', $meta['budget'] );
		$this->assertSame( 'open', $meta['stage'] );
		$this->assertSame( 'Studio', $meta['client'] );
	}

	public function test_lists_and_other_names() {
		$this->register( 'tag', array( 'single' => false ) );
		$this->register(
			'_place',
			array(
				'auth_callback' => '__return_true',
				'show_in_rest'  => array( 'name' => 'place' ),
			)
		);

		$meta = $this->autosave(
			array(
				'tag'   => array( 'a', 'b' ),
				'place' => 'Vermont',
			)
		);
		$this->assertSame( array( 'a', 'b' ), $meta['tag'] );
		$this->assertSame( 'Vermont', $meta['place'] );

		wp_restore_post_revision( wp_get_post_autosave( $this->post_id, $this->editor )->ID );
		$this->assertSame( array( 'a', 'b' ), get_post_meta( $this->post_id, 'tag' ) );
		$this->assertSame( 'Vermont', get_post_meta( $this->post_id, '_place', true ) );
	}

	public function test_a_plugin_sanitizes_what_the_preview_shows() {
		$this->register( 'note', array( 'sanitize_callback' => 'sanitize_text_field' ) );

		$meta = $this->autosave( array( 'note' => 'A <script>alert( 1 )</script>' ) );

		$this->assertSame( 'A', $meta['note'] );
	}

	public function test_a_change_of_a_field_makes_a_revision_that_can_be_restored() {
		$this->save( array( 'content' => 'Second' ) );
		$first = array_key_first( wp_get_post_revisions( $this->post_id ) );
		$this->save( array( 'meta' => array( 'client' => 'Studio' ) ) );
		$this->assertCount( 2, wp_get_post_revisions( $this->post_id ) );

		wp_restore_post_revision( $first );

		$this->assertSame( 'Atomic', get_post_meta( $this->post_id, 'client', true ) );
	}

	/** Every site has revisions from before a plugin added a field. */
	public function test_an_older_revision_does_not_empty_a_newer_field() {
		$this->save( array( 'content' => 'Second' ) );
		$old = array_key_first( wp_get_post_revisions( $this->post_id ) );
		$this->register( 'place' );
		$this->save(
			array(
				'meta' => array(
					'place'  => 'Vermont',
					'client' => 'Studio',
				),
			)
		);

		$response = $this->get_revision( $old );
		$this->assertArrayNotHasKey( 'place', $response );
		$this->assertSame( 'Atomic', $response['client'] );

		wp_restore_post_revision( $old );
		$this->assertSame( 'Vermont', get_post_meta( $this->post_id, 'place', true ) );
		$this->assertSame( 'Atomic', get_post_meta( $this->post_id, 'client', true ) );
	}

	public function test_a_revision_restores_an_empty_field() {
		delete_post_meta( $this->post_id, 'client' );
		$this->save( array( 'content' => 'Second' ) );
		$empty = array_key_first( wp_get_post_revisions( $this->post_id ) );
		$this->save( array( 'meta' => array( 'client' => 'Studio' ) ) );

		wp_restore_post_revision( $empty );

		$this->assertSame( '', get_post_meta( $this->post_id, 'client', true ) );
	}

	public function test_restoring_keeps_a_field_that_the_user_can_not_edit() {
		$this->register( 'budget', array( 'auth_callback' => static fn() => current_user_can( 'manage_options' ) ) );
		update_post_meta( $this->post_id, 'budget', '100' );
		$this->save( array( 'content' => 'Second' ) );
		$old = array_key_first( wp_get_post_revisions( $this->post_id ) );
		update_post_meta( $this->post_id, 'budget', '200' );

		wp_restore_post_revision( $old );

		$this->assertSame( '200', get_post_meta( $this->post_id, 'budget', true ) );
	}

	public function test_private_meta_stays_private_in_a_revision() {
		$this->register(
			'secret',
			array(
				'show_in_rest'  => false,
				'field'         => array( 'description' => 'Internal' ),
				'auth_callback' => static fn() => current_user_can( 'manage_options' ),
			)
		);
		update_post_meta( $this->post_id, 'secret', 'x' );
		$this->save( array( 'content' => 'Second' ) );
		$id = array_key_first( wp_get_post_revisions( $this->post_id ) );

		$this->assertSame( 'x', get_metadata_raw( 'post', $id, 'secret', true ) );
		$this->assertArrayNotHasKey( 'secret', $this->get_revision( $id ) );
		$this->assertNotContains( 'secret', array_column( $this->get_diff( $id ), 'id' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 'x', $this->get_revision( $id )['secret'] );
	}

	public function test_the_preview_shows_the_fields_of_the_autosave() {
		$this->autosave( array( 'client' => 'Studio' ) );
		$GLOBALS['post'] = get_post( $this->post_id );

		add_filter( 'get_post_metadata', '_wp_preview_meta_filter', 10, 4 );
		$this->assertSame( 'Studio', get_post_meta( $this->post_id, 'client', true ) );

		// The autosave is older than this one.
		$this->register( 'place' );
		update_post_meta( $this->post_id, 'place', 'Vermont' );
		$this->assertSame( 'Vermont', get_post_meta( $this->post_id, 'place', true ) );
	}

	public function test_the_comparison_shows_fields_with_their_label() {
		$this->save( array( 'content' => 'Second' ) );
		$id = array_key_first( wp_get_post_revisions( $this->post_id ) );
		update_post_meta( $this->post_id, 'client', '<b>Studio</b>' );

		$diff = array_column( $this->get_diff( $id ), null, 'id' );

		$this->assertSame( 'Client', $diff['client']['name'] );
		$this->assertStringContainsString( 'Atomic', $diff['client']['diff'] );
		$this->assertStringNotContainsString( '<b>', $diff['client']['diff'] );
		$this->assertArrayNotHasKey( 'year', $diff );
	}

	public function test_a_plugin_can_leave_a_field_out() {
		add_filter( 'wp_post_revision_meta_keys', static fn( $keys ) => array_diff( $keys, array( 'client' ) ) );
		$this->save( array( 'content' => 'Second' ) );
		$id = array_key_first( wp_get_post_revisions( $this->post_id ) );

		$this->assertFalse( metadata_exists( 'post', $id, 'client' ) );
		$this->assertSame( array( 'year' ), get_metadata_raw( 'post', $id, '_wp_revision_fields', true ) );

		$this->autosave( array( 'client' => 'Studio' ) );
		wp_restore_post_revision( $id );
		$this->assertSame( 'Atomic', get_post_meta( $this->post_id, 'client', true ) );
	}

	public function test_only_fields_are_added() {
		$this->assertSame( array( 'client', 'year' ), wp_post_revision_meta_keys( 'project' ) );
		$this->assertNotContains( 'client', wp_post_revision_meta_keys( 'post' ) );
	}

	/**
	 * @covers ::_wp_add_restore_link_to_revision
	 */
	public function test_a_revision_has_the_link_that_restores_it() {
		$this->save( array( 'content' => 'Second' ) );
		$id        = wp_get_latest_revision_id_and_total_count( $this->post_id )['latest_id'];
		$get_links = static function ( $context, $fields = 'id,_links' ) use ( $id ) {
			$request = new WP_REST_Request( 'GET' );
			$request->set_param( 'context', $context );
			$request->set_param( '_fields', $fields );
			return apply_filters( 'rest_prepare_revision', new WP_REST_Response(), get_post( $id ), $request )->get_links();
		};

		$this->assertSame( array(), $get_links( 'view' ) );
		$this->assertSame( array(), $get_links( 'edit', null ), 'Lists do not need it.' );

		$url = $get_links( 'edit' )['https://api.w.org/action-restore'][0]['href'];
		wp_parse_str( wp_parse_url( $url, PHP_URL_QUERY ), $args );
		$this->assertStringStartsWith( admin_url( 'revision.php' ), $url );
		$this->assertSame( 'restore', $args['action'] );
		$this->assertSame( (string) $id, $args['revision'] );
		$this->assertSame( 1, wp_verify_nonce( $args['_wpnonce'], "restore-post_$id" ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertSame( array(), $get_links( 'edit' ) );
	}

	private function get_revision( int $id ): array {
		do_action( 'rest_api_init', rest_get_server() );
		$request = new WP_REST_Request( 'GET', "/wp/v2/project/$this->post_id/revisions/$id" );
		$request->set_param( 'context', 'edit' );
		return rest_do_request( $request )->get_data()['meta'];
	}

	private function get_diff( int $from ): array {
		require_once ABSPATH . 'wp-admin/includes/revision.php';
		return wp_get_revision_ui_diff( get_post( $this->post_id ), $from, $this->post_id );
	}
}
