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

	private function save( $changes, $id = null ) {
		return wp_admin_app_save_post_form( 'app_book', $id ?? $this->book_id, $changes );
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

		$form   = wp_admin_app_get_post_form( 'app_book', $this->book_id );
		$fields = array_column( $form['fields'], null, 'id' );

		// In a network, WordPress stores `&` of an editor as `&amp;`.
		$this->assertSame( get_post( $this->book_id )->post_title, $form['saved']['item']['title'], 'The title is the one to edit.' );
		$this->assertSame( 240, $form['saved']['item']['meta']['pages'] );
		$this->assertFalse( $form['saved']['isNew'] );
		$this->assertSame( array( 'pages' ), $form['saved']['editableMeta'] );
		$this->assertSame( 'integer', $fields['meta.pages']['type'] );
		$this->assertSame( 'Travel', $fields['app_genre']['Edit']['items']->{$term_id}['label'], 'The names of terms are in the first HTML.' );
		$this->assertNull( $form['lockedBy'] );
	}

	/**
	 * @covers ::_wp_admin_app_get_form_sections
	 */
	public function test_each_section_has_a_heading() {
		$get_sections = static function ( $post_type, $id ) {
			$cards = array_filter( wp_admin_app_get_post_form( $post_type, $id )['form']['fields'], static fn( $field ) => 'card' === ( $field['layout']['type'] ?? '' ) );
			return array_combine( array_column( $cards, 'label' ), array_column( $cards, 'children' ) );
		};
		$this->assertSame( array( 'Details' => array( 'title', 'meta.pages' ) ), array_map( static fn( $children ) => array_slice( $children, 0, 2 ), $get_sections( 'app_book', $this->book_id ) ), 'A title alone has no section.' );

		// The sections of a plugin follow.
		add_filter(
			'get_entity_view_config_posttype_app_book',
			static fn( $data ) => $data->merge(
				array(
					'form' => array(
						'fields' => array(
							array(
								'id'       => 'shop',
								'label'    => 'Shop',
								'layout'   => array( 'type' => 'card' ),
								'children' => array( 'meta.stock' ),
							),
						),
					),
				),
				1
			)
		);
		$this->assertSame(
			array(
				'Details' => array( 'title', 'meta.pages' ),
				'Shop'    => array( 'meta.stock' ),
			),
			$get_sections( 'app_book', $this->book_id )
		);

		add_filter( 'use_block_editor_for_post', '__return_false' );
		$post_id = self::factory()->post->create();
		$this->assertSame( array( 'title', 'content', 'excerpt' ), $get_sections( 'post', $post_id )['Content'] );
	}

	/**
	 * @covers ::wp_admin_app_get_post_form
	 */
	public function test_reading_the_form_changes_nothing() {
		wp_admin_app_get_post_form( 'app_book', $this->book_id );

		$this->assertSame( '', get_post_meta( $this->book_id, '_edit_lock', true ), 'It can load before someone opens it.' );
	}

	/**
	 * @covers ::wp_admin_app_get_saved_post
	 */
	public function test_new_post_is_empty_until_it_is_saved() {
		$post = get_default_post_to_edit( 'app_book', true );
		$form = wp_admin_app_get_post_form( 'app_book', $post->ID );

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
	 * @covers ::wp_admin_app_get_known_items
	 */
	public function test_save_has_the_names_of_what_a_plugin_has_set() {
		$term_id = self::factory()->term->create(
			array(
				'taxonomy' => 'app_genre',
				'name'     => 'Salt & pepper',
			)
		);
		add_action( 'save_post_app_book', static fn( $id ) => wp_set_object_terms( $id, $term_id, 'app_genre' ) );
		$saved = $this->save( array( 'title' => 'Tea' ) )['saved'];

		$this->assertSame( array( $term_id ), $saved['item']['app_genre'] );
		$this->assertSame( 'Salt & pepper', $saved['knownItems']->app_genre[ $term_id ]['label'] );
	}

	/**
	 * @covers ::wp_admin_app_save_post_form
	 */
	public function test_save_says_whether_there_is_a_new_revision() {
		$this->assertFalse( $this->save( array( 'title' => 'First' ) )['hasNewRevision'], 'The post type has no revisions.' );

		add_post_type_support( 'app_book', 'revisions' );
		$this->assertTrue( $this->save( array( 'title' => 'Second' ) )['hasNewRevision'] );
		$this->assertFalse( $this->save( array( 'title' => 'Second' ) )['hasNewRevision'], 'Nothing changed.' );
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
	 * @covers ::wp_admin_app_register_post_form_functions
	 *
	 * @dataProvider data_refused_requests
	 */
	public function test_functions_check_the_user_and_the_post( $post_type, $role ) {
		if ( $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		}
		wp_admin_app_register_post_form_functions();
		$title = get_post( $this->book_id )->post_title;

		foreach ( array(
			'get-form'        => array(),
			'save-form'       => array( array( 'title' => 'Hacked' ) ),
			'preview-form'    => array( array( 'title' => 'Hacked' ) ),
			'get-saved-boxes' => array( '' ),
			'lock'            => array( true ),
		) as $name => $args ) {
			$result = wp_admin_app_call_function( "posts/$name", array( $post_type, $this->book_id, ...$args ) );
			$this->assertWPError( $result, $name );
			$this->assertSame( 'not_allowed', $result->get_error_code(), $name );
		}
		$this->assertSame( $title, get_post( $this->book_id )->post_title );
		$this->assertFalse( wp_get_post_autosave( $this->book_id ) );
		$this->assertSame( '', get_post_meta( $this->book_id, '_edit_lock', true ) );
	}

	public function data_refused_requests() {
		return array(
			'other post type'      => array( 'post', null ),
			'no post type'         => array( array( 'app_book' ), null ),
			'subscriber'           => array( 'app_book', 'subscriber' ),
			'post of someone else' => array( 'app_book', 'author' ),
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

		$this->assertSame( $editor, wp_admin_app_get_post_form( 'app_book', $this->book_id )['lockedBy'] );
		$this->assertSame( array( 'lockedBy' => $editor ), $this->save( array( 'title' => 'Mine' ) ) );
		$this->assertSame( array( 'lockedBy' => $editor ), wp_admin_app_lock_post( 'app_book', $this->book_id ) );

		$result = wp_admin_app_lock_post( 'app_book', $this->book_id, true );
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

		$result = wp_admin_app_lock_post( 'app_book', $this->book_id, true );
		$this->assertFalse( $result['lockedBy']['canTakeOver'] );
	}

	/**
	 * @covers ::wp_admin_app_list_has_form
	 * @covers ::wp_admin_app_get_post_list_screen
	 * @covers ::wp_admin_app_get_list_layout
	 */
	public function test_list_of_a_post_type_without_content_has_the_form() {
		set_current_screen( 'edit-app_book' );
		register_post_meta(
			'app_book',
			'author',
			array(
				'single'       => true,
				'type'         => 'string',
				'label'        => 'Author',
				'show_in_rest' => true,
			)
		);
		self::reset_registries();

		$screen = wp_admin_app_get_post_list_screen( 'app_book' );
		$this->assertTrue( $screen['hasForm'] );
		$this->assertSame( 'list', $screen['layers']['defaultView']['type'] );
		$this->assertSame( array( 'meta.author' ), $screen['layers']['defaultLayouts']['list']['fields'], 'A number needs its label.' );
		$this->assertSame( 'edit-app_book', get_current_screen()->id, 'Looking for meta boxes needs the other screen.' );

		$screen = wp_admin_app_get_post_list_screen( 'post' );
		$this->assertFalse( $screen['hasForm'] );
		$this->assertSame( 'table', $screen['layers']['defaultView']['type'] );
	}

	/**
	 * @covers ::wp_admin_app_list_has_form
	 * @covers ::wp_prefers_classic_post_form
	 */
	public function test_someone_can_choose_the_classic_screen() {
		$classic_url = wp_admin_app_get_post_form_screen( $this->book_id )['classicUrl'];
		$this->assertStringContainsString( "post=$this->book_id", $classic_url );
		$this->assertStringContainsString( 'admin_screen=classic', $classic_url );

		update_user_option( self::$editor_id, 'user-settings', 'form_app_book=classic', false );
		unset( $GLOBALS['_updated_user_settings'] );
		$this->assertTrue( wp_prefers_classic_post_form( 'app_book' ) );
		$this->assertFalse( wp_prefers_classic_post_form( 'post' ) );
		$this->assertFalse( wp_admin_app_list_has_form( 'app_book' ), 'The list leads to the same screen.' );
	}

	/**
	 * @covers ::wp_admin_app_list_has_form
	 */
	public function test_list_has_no_form_when_a_plugin_adds_a_meta_box() {
		add_action( 'add_meta_boxes', static fn() => add_meta_box( 'rating', 'Rating', '__return_empty_string' ) );
		$this->assertFalse( wp_admin_app_list_has_form( 'app_book' ) );
	}

	/**
	 * @covers ::wp_admin_app_get_post_list_form
	 */
	public function test_list_only_opens_what_can_be_edited() {
		$get_form = fn( $id ) => wp_admin_app_get_post_list_form( 'app_book', $id );

		$this->assertSame( $this->book_id, $get_form( $this->book_id )['id'] );
		$this->assertNull( $get_form( 0 ) );
		$this->assertNull( $get_form( self::factory()->post->create() ), 'It is a post of another type.' );

		wp_trash_post( $this->book_id );
		$this->assertNull( $get_form( $this->book_id ) );

		wp_untrash_post( $this->book_id );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertNull( $get_form( $this->book_id ) );
	}

	/**
	 * @covers ::wp_admin_app_create_post_form
	 */
	public function test_creates_a_post_for_an_empty_form() {
		$form = wp_admin_app_create_post_form( 'app_book' );
		$this->assertTrue( $form['saved']['isNew'] );
		$this->assertSame( 'auto-draft', get_post_status( $form['id'] ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		wp_admin_app_register_post_form_functions();
		$this->assertWPError( wp_admin_app_call_function( 'posts/create-form', array( 'app_book' ) ) );
	}

	/**
	 * @covers ::wp_admin_app_get_meta_texts
	 */
	public function test_meta_in_the_list_is_text() {
		$image_id = self::factory()->attachment->create( array( 'post_title' => 'Cover' ) );
		foreach (
			array(
				'format'    => 'hardcover',
				'published' => '2026-03-01',
				'signed'    => true,
				'cover'     => $image_id,
				'notes'     => '<b>Tea</b> &amp; coffee',
			) as $key => $value
		) {
			register_post_meta(
				'app_book',
				$key,
				array(
					'single'       => true,
					'type'         => is_bool( $value ) ? 'boolean' : ( is_int( $value ) ? 'integer' : 'string' ),
					'label'        => $key,
					'show_in_rest' => array( 'schema' => 'published' === $key ? array( 'format' => 'date' ) : array() ),
				)
			);
			update_post_meta( $this->book_id, $key, $value );
		}
		add_action(
			'wp_entity_fields_api_init',
			static function () {
				wp_update_entity_fields(
					'app',
					'postType',
					'app_book',
					array(
						array(
							'id'       => 'meta.format',
							'elements' => array(
								array(
									'value' => 'hardcover',
									'label' => 'Hardcover',
								),
							),
						),
						array(
							'id'   => 'meta.cover',
							'Edit' => 'image',
						),
						array(
							'id'   => 'meta.published',
							'type' => 'date',
						),
					)
				);
			}
		);
		self::reset_registries();

		$shown = array( 'title', 'meta.format', 'meta.published', 'meta.signed', 'meta.cover', 'meta.notes' );
		$texts = wp_admin_app_get_meta_texts( array( $this->book_id ), 'app_book', $shown );
		$this->assertSame(
			array(
				'meta.format'    => 'Hardcover',
				'meta.published' => 'Mar 1, 2026',
				'meta.signed'    => 'Yes',
				'meta.cover'     => 'Cover',
				'meta.notes'     => 'Tea & coffee',
			),
			array_replace( array_flip( array_slice( $shown, 1 ) ), array_map( fn( $values ) => $values[ $this->book_id ], $texts ) )
		);
		$this->assertArrayNotHasKey( 'meta.pages', $texts, 'Only what the list shows.' );
	}

	/**
	 * @covers ::wp_admin_app_get_meta_texts
	 */
	public function test_private_meta_in_the_list_is_for_people_who_can_edit_it() {
		foreach ( array( 'fee', 'speakers' ) as $key ) {
			register_post_meta(
				'app_book',
				$key,
				array(
					'single'        => true,
					'type'          => 'fee' === $key ? 'string' : 'array',
					'label'         => $key,
					'field'         => 'fee' === $key ? true : array( 'Edit' => array( 'fields' => array( array( 'id' => 'name' ) ) ) ),
					'auth_callback' => static fn( $allowed, $meta_key, $post_id, $user_id ) => user_can( $user_id, 'manage_options' ),
				)
			);
		}
		update_post_meta( $this->book_id, 'fee', '500' );
		update_post_meta( $this->book_id, 'speakers', array( array( 'name' => 'Ana' ), array( 'name' => 'Ben' ) ) );
		self::reset_registries();

		$args = array( array( $this->book_id ), 'app_book', array( 'meta.fee', 'meta.speakers' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( array(), array_filter( wp_admin_app_get_meta_texts( ...$args ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertEquals(
			array(
				'meta.fee'      => array( $this->book_id => '500' ),
				'meta.speakers' => array( $this->book_id => '2 items' ),
			),
			wp_admin_app_get_meta_texts( ...$args )
		);
	}

	/**
	 * @covers ::wp_admin_app_get_quick_edit
	 * @covers ::wp_admin_app_get_quick_edit_layout
	 * @covers ::wp_admin_app_save_quick_edit
	 */
	public function test_bulk_edit_has_what_books_can_have_in_common() {
		foreach ( array( 'format', 'isbn' ) as $key ) {
			register_post_meta(
				'app_book',
				$key,
				array(
					'single'       => true,
					'type'         => 'string',
					'label'        => $key,
					'show_in_rest' => array( 'schema' => 'format' === $key ? array( 'enum' => array( 'hardcover', 'ebook' ) ) : array() ),
				)
			);
		}
		add_action(
			'wp_entity_fields_api_init',
			static function () {
				wp_update_entity_fields(
					'app',
					'postType',
					'app_book',
					array(
						array(
							'id'      => 'meta.format',
							'isValid' => array( 'required' => true ),
						),
					)
				);
			}
		);
		self::reset_registries();
		list( $fiction, $travel ) = self::factory()->term->create_many( 2, array( 'taxonomy' => 'app_genre' ) );
		$other_id                 = self::factory()->post->create( array( 'post_type' => 'app_book' ) );
		$ids                      = array( $this->book_id, $other_id );
		wp_set_object_terms( $other_id, $fiction, 'app_genre' );

		$data   = wp_admin_app_get_quick_edit( 'app_book', $ids );
		$fields = array_column( $data['fields'], null, 'id' );
		$shown  = wp_json_encode( $data['form'] );
		$this->assertStringContainsString( 'meta.format', $shown );
		$this->assertStringContainsString( 'app_genre', $shown );
		$this->assertStringNotContainsString( 'meta.isbn', $shown );
		$this->assertStringNotContainsString( 'meta.pages', $shown );
		$this->assertFalse( $fields['meta.format']['isValid']['required'], 'Nobody has to change it.' );
		$this->assertSame( array( '', 'hardcover', 'ebook' ), array_column( $fields['meta.format']['elements'], 'value' ), 'The first one is "No Change".' );

		$save = fn( $changes ) => wp_admin_app_save_quick_edit( 'app_book', $ids, $changes );
		$save(
			array(
				'meta'      => array( 'format' => 'ebook' ),
				'app_genre' => array( 'add' => array( $travel ) ),
			)
		);
		$this->assertSame( 'ebook', get_post_meta( $other_id, 'format', true ) );
		$this->assertSame( '240', get_post_meta( $this->book_id, 'pages', true ) );
		$this->assertSameSets( array( $fiction, $travel ), wp_get_object_terms( $other_id, 'app_genre', array( 'fields' => 'ids' ) ), 'No term is lost.' );
		$this->assertSame( array( $travel ), wp_get_object_terms( $this->book_id, 'app_genre', array( 'fields' => 'ids' ) ) );

		$result = $save( array( 'meta' => array( 'format' => '' ) ) );
		$this->assertSame( 2, $result['done'] );
		$this->assertSame( 'ebook', get_post_meta( $other_id, 'format', true ), 'An empty choice is "No Change".' );
	}

	/**
	 * @covers ::wp_admin_app_get_search_label
	 */
	public function test_search_names_the_post_type() {
		register_post_type( 'app_book', array( 'label' => 'Books' ) );
		$this->assertSame( 'Search Books', wp_admin_app_get_search_label( get_post_type_object( 'app_book' ) ) );
		$this->assertSame( 'Search Pages', wp_admin_app_get_search_label( get_post_type_object( 'page' ) ) );

		register_post_type( 'app_book', array( 'labels' => array( 'search_items' => 'Find a book' ) ) );
		$this->assertSame( 'Find a book', wp_admin_app_get_search_label( get_post_type_object( 'app_book' ) ) );
	}
}
