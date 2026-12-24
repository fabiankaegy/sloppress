<?php
/**
 * Tests for the form of a post in the admin app.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 *
 * @requires PHP >= 8.4
 */
class Tests_Admin_WpAdminAppPostForm extends WP_UnitTestCase {

	private static $editor_id;
	private static $other_editor_id;

	/**
	 * A book with a page count.
	 *
	 * @var int
	 */
	private $book_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		self::$editor_id       = $factory->user->create( array( 'role' => 'editor' ) );
		self::$other_editor_id = $factory->user->create(
			array(
				'role'         => 'editor',
				'display_name' => 'Ada',
			)
		);
	}

	public function set_up() {
		parent::set_up();
		register_taxonomy( 'app_genre', 'app_book', array( 'show_in_rest' => true ) );
		register_post_type(
			'app_book',
			array(
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'custom-fields' ),
				'taxonomies'   => array( 'app_genre' ),
			)
		);
		foreach ( array( 'pages', 'stock' ) as $key ) {
			register_post_meta(
				'app_book',
				$key,
				array(
					'single'        => true,
					'type'          => 'integer',
					'label'         => ucfirst( $key ),
					'show_in_rest'  => array( 'schema' => array( 'minimum' => 1 ) ),
					'auth_callback' => 'pages' === $key ? '__return_true' : '__return_false',
				)
			);
		}
		self::reset_registries();

		wp_set_current_user( self::$editor_id );
		$this->book_id = self::factory()->post->create(
			array(
				'post_type'  => 'app_book',
				'post_title' => 'Tea & <em>coffee</em>',
				'meta_input' => array( 'pages' => 240 ),
			)
		);
	}

	public function tear_down() {
		unregister_post_type( 'app_book' );
		unregister_taxonomy( 'app_genre' );
		self::reset_registries();
		parent::tear_down();
	}

	/**
	 * Registers the fields and the routes anew, because the post type is only there for one test.
	 */
	private static function reset_registries() {
		( new ReflectionProperty( WP_Entity_Fields_Registry::class, 'instance' ) )->setValue( null, null );
		$GLOBALS['wp_rest_server'] = null;
	}

	private function get_nonce( $post_type = 'app_book' ) {
		return wp_create_nonce( "admin-app-posts-$post_type" );
	}

	private function save( $changes, $id = null ) {
		return wp_admin_app_save_post_form( 'app_book', $this->get_nonce(), $id ?? $this->book_id, $changes );
	}

	/**
	 * Locks the book for someone else.
	 */
	private function lock_for_other_user() {
		wp_set_current_user( self::$other_editor_id );
		wp_set_post_lock( $this->book_id );
		wp_set_current_user( self::$editor_id );
	}

	/**
	 * @covers ::wp_admin_app_get_post_form
	 * @covers ::wp_admin_app_get_post_form_fields
	 * @covers ::wp_admin_app_get_saved_post
	 */
	public function test_form_has_the_values_and_the_fields() {
		$term_id = self::factory()->term->create(
			array(
				'taxonomy' => 'app_genre',
				'name'     => 'Travel',
			)
		);
		wp_set_object_terms( $this->book_id, $term_id, 'app_genre' );

		$form   = wp_admin_app_get_post_form( 'app_book', $this->get_nonce(), $this->book_id );
		$fields = array_column( $form['fields'], null, 'id' );

		$this->assertSame( 'Tea & <em>coffee</em>', $form['saved']['item']['title'], 'The title is the one to edit.' );
		$this->assertSame( 240, $form['saved']['item']['meta']['pages'] );
		$this->assertFalse( $form['saved']['isNew'] );
		$this->assertSame( array( 'pages' ), $form['saved']['editableMeta'] );
		$this->assertSame( 'integer', $fields['meta.pages']['type'] );
		$this->assertSame( 'Travel', $fields['app_genre']['Edit']['items']->{$term_id}['label'], 'The names of terms are in the first HTML.' );
		$this->assertNull( $form['lockedBy'] );
	}

	/**
	 * @covers ::wp_admin_app_get_post_form
	 */
	public function test_reading_the_form_changes_nothing() {
		wp_admin_app_get_post_form( 'app_book', $this->get_nonce(), $this->book_id );

		$this->assertSame( '', get_post_meta( $this->book_id, '_edit_lock', true ), 'It can load before someone opens it.' );
	}

	/**
	 * @covers ::wp_admin_app_get_saved_post
	 */
	public function test_new_post_is_empty_until_it_is_saved() {
		$post = get_default_post_to_edit( 'app_book', true );
		$form = wp_admin_app_get_post_form( 'app_book', $this->get_nonce(), $post->ID );

		$this->assertTrue( $form['saved']['isNew'] );
		$this->assertSame( array( '', 'draft' ), array( $form['saved']['item']['title'], $form['saved']['item']['status'] ) );

		$result = $this->save(
			array(
				'title'  => 'New',
				'status' => 'draft',
			),
			$post->ID
		);
		$this->assertFalse( $result['saved']['isNew'] );
		$this->assertSame( 'draft', get_post_status( $post->ID ) );
	}

	/**
	 * @covers ::wp_admin_app_save_post_form
	 */
	public function test_saves_and_returns_what_the_server_has() {
		$result = $this->save(
			array(
				'title' => 'Slack Water ',
				'meta'  => array( 'pages' => null ),
			)
		);

		$this->assertSame( 'Slack Water', $result['saved']['item']['title'], 'WordPress changed the value.' );
		$this->assertNull( $result['saved']['item']['meta']['pages'] );
		$this->assertFalse( metadata_exists( 'post', $this->book_id, 'pages' ) );
	}

	/**
	 * @covers ::wp_admin_app_save_post_form
	 */
	public function test_refused_values_say_which_field_is_wrong() {
		$result = $this->save(
			array(
				'title' => 'Slack Water',
				'meta'  => array( 'pages' => 0 ),
			)
		);

		$this->assertSame( 'pages', $result['error']['data']['key'] );
		$this->assertSame( 240, $result['saved']['item']['meta']['pages'] );
		$this->assertSame( get_post( $this->book_id )->post_title, $result['saved']['item']['title'], 'The API can save a part of the values.' );
	}

	/**
	 * @covers ::wp_admin_app_save_post_form
	 */
	public function test_meta_of_others_can_not_be_changed() {
		$result = $this->save( array( 'meta' => array( 'stock' => 5 ) ) );

		$this->assertSame( 'rest_cannot_update', $result['error']['code'] );
		$this->assertSame( '', get_post_meta( $this->book_id, 'stock', true ) );
	}

	/**
	 * @covers ::wp_admin_app_check_post_form_request
	 *
	 * @dataProvider data_refused_requests
	 */
	public function test_requests_are_checked( $post_type, $has_nonce, $role ) {
		if ( $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		}
		$nonce = $has_nonce ? $this->get_nonce( $post_type ) : 'wrong';

		foreach ( array(
			static fn( $id ) => wp_admin_app_get_post_form( $post_type, $nonce, $id ),
			static fn( $id ) => wp_admin_app_save_post_form( $post_type, $nonce, $id, array( 'title' => 'Hacked' ) ),
			static fn( $id ) => wp_admin_app_lock_post( $post_type, $nonce, $id, true ),
		) as $request ) {
			try {
				$request( $this->book_id );
				$this->fail( 'The request was not refused.' );
			} catch ( RuntimeException $error ) {
				$this->assertSame( 'Tea & <em>coffee</em>', get_post( $this->book_id )->post_title );
			}
		}
		$this->assertSame( '', get_post_meta( $this->book_id, '_edit_lock', true ) );
	}

	public function data_refused_requests() {
		return array(
			'wrong nonce'          => array( 'app_book', false, null ),
			'other post type'      => array( 'post', true, null ),
			'subscriber'           => array( 'app_book', true, 'subscriber' ),
			'post of someone else' => array( 'app_book', true, 'author' ),
		);
	}

	/**
	 * @covers ::wp_admin_app_get_post_editor
	 * @covers ::wp_admin_app_save_post_form
	 * @covers ::wp_admin_app_lock_post
	 */
	public function test_locked_post_can_only_be_changed_after_taking_over() {
		$this->lock_for_other_user();
		$editor = array(
			'name'        => 'Ada',
			'canTakeOver' => true,
		);

		$this->assertSame( $editor, wp_admin_app_get_post_form( 'app_book', $this->get_nonce(), $this->book_id )['lockedBy'] );
		$this->assertSame( array( 'lockedBy' => $editor ), $this->save( array( 'title' => 'Mine' ) ) );
		$this->assertSame( array( 'lockedBy' => $editor ), wp_admin_app_lock_post( 'app_book', $this->get_nonce(), $this->book_id ) );

		$result = wp_admin_app_lock_post( 'app_book', $this->get_nonce(), $this->book_id, true );
		$this->assertStringEndsWith( ':' . self::$editor_id, $result['lock'] );
		$this->assertSame( 240, $result['saved']['item']['meta']['pages'], 'The other person may have changed the values.' );
		$this->assertSame( 'Mine', $this->save( array( 'title' => 'Mine' ) )['saved']['item']['title'] );
	}

	/**
	 * @covers ::wp_admin_app_lock_post
	 */
	public function test_plugins_decide_who_can_take_over() {
		$this->lock_for_other_user();
		add_filter( 'override_post_lock', '__return_false' );

		$result = wp_admin_app_lock_post( 'app_book', $this->get_nonce(), $this->book_id, true );
		$this->assertFalse( $result['lockedBy']['canTakeOver'] );
	}
}
