<?php
/**
 * Tests for the form of posts that are not in the REST API.
 *
 * They compare it with `edit_post()`, which saves the classic screen.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 *
 * @requires PHP >= 8.4
 */
class Tests_Admin_WpAdminAppPrivatePosts extends WP_UnitTestCase {

	const ROLES = array( 'administrator', 'editor', 'author', 'contributor', 'subscriber' );

	/**
	 * The IDs of the users, by role.
	 *
	 * @var int[]
	 */
	private static $users;

	/**
	 * What plugins heard about.
	 *
	 * @var array
	 */
	private $calls = array();

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		foreach ( self::ROLES as $role ) {
			self::$users[ $role ] = $factory->user->create( array( 'role' => $role ) );
		}
	}

	public function set_up() {
		parent::set_up();
		register_taxonomy(
			'app_shelf',
			'app_note',
			array(
				'show_in_rest' => false,
				'hierarchical' => true,
			)
		);
		register_taxonomy( 'app_mood', 'app_note', array( 'show_in_rest' => false ) );
		register_post_type(
			'app_note',
			array(
				'public'       => true,
				'show_in_rest' => false,
				'supports'     => array( 'title', 'editor', 'excerpt', 'author', 'custom-fields', 'revisions' ),
				'taxonomies'   => array( 'app_shelf', 'app_mood' ),
			)
		);
		register_post_meta(
			'app_note',
			'place',
			array(
				'single'       => true,
				'type'         => 'string',
				'label'        => 'Place',
				'show_in_rest' => true,
			)
		);
		self::reset_registries();
		// Users that may not write any HTML are the difficult ones.
		wp_set_current_user( self::$users['editor'] );
	}

	public function tear_down() {
		unregister_post_type( 'app_note' );
		unregister_taxonomy( 'app_shelf' );
		unregister_taxonomy( 'app_mood' );
		self::reset_registries();
		$_POST    = array();
		$_REQUEST = array();
		// A box that one test removed would not come back in the next one.
		unset( $GLOBALS['wp_meta_boxes'], $GLOBALS['_wp_plugin_post_boxes'] );
		parent::tear_down();
	}

	private static function reset_registries() {
		( new ReflectionProperty( WP_Entity_Fields_Registry::class, 'instance' ) )->setValue( null, null );
		$GLOBALS['wp_rest_server'] = null;
	}

	private function create( $args = array() ) {
		return self::factory()->post->create(
			$args + array(
				'post_type'    => 'app_note',
				'post_title'   => 'Tea',
				'post_content' => 'Black',
				'post_excerpt' => 'Hot',
				'post_status'  => 'draft',
				'post_author'  => get_current_user_id(),
			)
		);
	}

	private function save( $id, $changes ) {
		return wp_admin_app_save_post_form( 'app_note', wp_create_nonce( 'admin-app-posts-app_note' ), $id, $changes );
	}

	/**
	 * Saves the form of the classic screen.
	 */
	private function save_classic( $id, $data ) {
		$post  = get_post( $id );
		$_POST = wp_slash(
			$data + array(
				'post_ID'       => $id,
				'post_type'     => 'app_note',
				'post_title'    => $post->post_title,
				'content'       => $post->post_content,
				'excerpt'       => $post->post_excerpt,
				'post_author'   => $post->post_author,
				'post_status'   => $post->post_status,
				'visibility'    => '' !== $post->post_password ? 'password' : 'public',
				'post_password' => $post->post_password,
			)
		);
		edit_post();
	}

	/**
	 * Returns what the database has for a post, without what is different for each post.
	 */
	private function get_row( $id ) {
		clean_post_cache( $id );
		$row = get_post( $id, ARRAY_A );
		unset( $row['ID'], $row['guid'], $row['post_name'], $row['post_modified'], $row['post_modified_gmt'], $row['ancestors'], $row['page_template'], $row['tags_input'], $row['post_category'] );
		if ( ! str_starts_with( $row['post_date'], '20' ) || strtotime( $row['post_date'] ) < time() + HOUR_IN_SECONDS ) {
			unset( $row['post_date'], $row['post_date_gmt'] );
		}
		foreach ( array( 'app_shelf', 'app_mood' ) as $taxonomy ) {
			$row[ $taxonomy ] = wp_get_object_terms( $id, $taxonomy, array( 'fields' => 'names' ) );
		}
		return $row;
	}

	public function test_form_has_everything_of_the_post() {
		$shelf = self::factory()->term->create(
			array(
				'taxonomy' => 'app_shelf',
				'name'     => 'Top & left',
			)
		);
		$id    = $this->create();
		wp_set_object_terms( $id, array( $shelf ), 'app_shelf' );
		wp_set_object_terms( $id, array( "Quiet & 'calm'" ), 'app_mood' );
		update_post_meta( $id, 'place', 'Harbour' );

		$this->assertTrue( wp_use_post_form( get_post( $id ) ) );
		$form   = wp_admin_app_get_post_form( 'app_note', wp_create_nonce( 'admin-app-posts-app_note' ), $id );
		$fields = array_column( $form['fields'], null, 'id' );

		$this->assertSame( 'Tea', $form['saved']['item']['title'] );
		$this->assertSame( 'Black', $form['saved']['item']['content'] );
		$this->assertSame( 'Harbour', $form['saved']['item']['meta']['place'] );
		$this->assertSame( array( $shelf ), $form['saved']['item']['app_shelf'] );
		$this->assertSame( array( "Quiet & 'calm'" ), $form['saved']['item']['app_mood'] );
		$this->assertSame( 'Top & left', $fields['app_shelf']['elements'][0]['label'] );
		$this->assertArrayHasKey( 'status', $fields );
		$this->assertArrayHasKey( 'meta.place', $fields );
	}

	/**
	 * @dataProvider data_saves
	 */
	public function test_saves_the_same_as_the_classic_screen( $changes, $classic, $post = array(), $status = 'draft' ) {
		foreach ( self::ROLES as $role ) {
			wp_set_current_user( self::$users[ $role ] );
			// The others only see their own.
			$post  += array( 'post_status' => $status );
			$form   = $this->create( $post );
			$screen = $this->create( $post );
			if ( 'subscriber' === $role ) {
				$message = null;
				try {
					$this->save( $form, $changes );
				} catch ( RuntimeException $error ) {
					$message = $error->getMessage();
				}
				$this->assertNotNull( $message, 'A subscriber can not save.' );
				$this->assertSame( $this->get_row( $screen ), $this->get_row( $form ) );
				continue;
			}
			if ( ! current_user_can( 'edit_post', $form ) ) {
				continue;
			}
			$result = $this->save( $form, $changes );
			$this->save_classic( $screen, $classic );
			$this->assertNull( $result['error'], $role );
			$this->assertSame( $this->get_row( $screen ), $this->get_row( $form ), $role );
		}
	}

	public static function data_saves() {
		$html = '<p>It\'s "new" \\ C:\\\\tea</p><script>alert( 1 )</script><iframe src="https://example.org"></iframe>';
		return array(
			'texts with quotes, slashes and code' => array(
				array(
					'title'   => 'O\'Neill "said" \\ <b>no</b><script>1</script>',
					'content' => $html,
					'excerpt' => $html,
				),
				array(
					'post_title' => 'O\'Neill "said" \\ <b>no</b><script>1</script>',
					'content'    => $html,
					'excerpt'    => $html,
				),
			),
			'names of terms'                      => array(
				array( 'app_mood' => array( "O'Neill", 'Calm \\ quiet', 'Tea & cake' ) ),
				array( 'tax_input' => array( 'app_mood' => "O'Neill,Calm \\ quiet,Tea & cake" ) ),
			),
			'no terms'                            => array(
				array(
					'app_mood'  => array(),
					'app_shelf' => array(),
				),
				array(
					'tax_input' => array(
						'app_mood'  => '',
						'app_shelf' => array( 0 ),
					),
				),
			),
			'a password'                          => array(
				array( 'password' => 'o\'pen "se\\same"' ),
				array(
					'visibility'    => 'password',
					'post_password' => 'o\'pen "se\\same"',
				),
			),
			'a change of a post with a password'  => array(
				array( 'title' => 'Coffee' ),
				array( 'post_title' => 'Coffee' ),
				array( 'post_password' => 'secret' ),
			),
			'a change of a published post'        => array(
				array( 'title' => 'Coffee' ),
				array( 'post_title' => 'Coffee' ),
				array(),
				'publish',
			),
			'a change of a scheduled post'        => array(
				array( 'title' => 'Coffee' ),
				array( 'post_title' => 'Coffee' ),
				array( 'post_date' => '2090-05-04 10:00:00' ),
				'future',
			),
		);
	}

	public function test_saves_chosen_terms_like_the_classic_screen() {
		$shelves = self::factory()->term->create_many( 2, array( 'taxonomy' => 'app_shelf' ) );
		$form    = $this->create();
		$screen  = $this->create();
		// The last one does not exist.
		$ids = array( $shelves[1], 999999 );
		$this->save( $form, array( 'app_shelf' => $ids ) );
		$this->save_classic( $screen, array( 'tax_input' => array( 'app_shelf' => $ids ) ) );

		$row = $this->get_row( $form );
		$this->assertCount( 1, $row['app_shelf'] );
		$this->assertSame( $this->get_row( $screen ), $row );
	}

	public function test_who_can_not_assign_terms_does_not_have_them() {
		$taxonomy                    = get_taxonomy( 'app_mood' );
		$taxonomy->cap->assign_terms = 'manage_options';
		$id                          = $this->create();
		$form                        = wp_admin_app_get_post_form( 'app_note', wp_create_nonce( 'admin-app-posts-app_note' ), $id );
		$this->save( $id, array( 'app_mood' => array( 'Calm' ) ) );

		$this->assertNotContains( 'app_mood', array_column( $form['fields'], 'id' ) );
		$this->assertSame( array(), wp_get_object_terms( $id, 'app_mood' ) );
	}

	public function test_only_a_publisher_publishes() {
		$user = self::$users['contributor'];
		wp_set_current_user( $user );
		$id     = $this->create();
		$result = $this->save(
			$id,
			array(
				'status'   => 'publish',
				'app_mood' => array( 'Calm' ),
			)
		);

		$this->assertSame( 'rest_cannot_publish', $result['error']['code'] );
		$this->assertSame( 'draft', get_post_status( $id ) );
		$this->assertSame( array(), wp_get_object_terms( $id, 'app_mood' ), 'Nothing is saved when the API refuses the post.' );
	}

	public function test_nobody_changes_the_post_of_someone_else() {
		wp_set_current_user( self::$users['editor'] );
		$id = $this->create();
		wp_set_current_user( self::$users['author'] );

		$this->expectException( RuntimeException::class );
		$this->save( $id, array( 'title' => 'Mine' ) );
	}

	public function test_who_can_only_edit_the_posts_can_use_the_form() {
		// Many plugins have one capability for everything, and core does not know the one to read then.
		$type               = get_post_type_object( 'app_note' );
		$type->map_meta_cap = false;
		foreach ( array_keys( get_object_vars( $type->cap ) ) as $name ) {
			$type->cap->$name = 'read_post' === $name ? 'read_app_note' : 'edit_pages';
		}
		$id     = $this->create();
		$result = $this->save( $id, array( 'title' => 'Coffee' ) );

		$this->assertFalse( current_user_can( 'read_post', $id ) );
		$this->assertNull( $result['error'] );
		$this->assertSame( 'Coffee', $result['saved']['item']['title'] );
	}

	/**
	 * @dataProvider data_removed_boxes
	 */
	public function test_list_has_no_form_with_the_buttons_of_a_plugin( $box, $has_form ) {
		$post = get_post( $this->create() );
		add_action( 'add_meta_boxes_app_note', static fn() => remove_meta_box( $box, 'app_note', 'side' ) );
		set_current_screen( 'app_note' );

		$this->assertSame( ! $has_form, wp_has_custom_post_screen_output( $post ) );
		$this->assertTrue( wp_use_post_form( $post ), 'It is on a page.' );
	}

	public static function data_removed_boxes() {
		return array(
			'the buttons' => array( 'submitdiv', false ),
			'another box' => array( 'app_shelfdiv', true ),
		);
	}

	public function test_plugins_hear_about_it_with_the_terms() {
		$id = $this->create();
		add_action(
			'save_post_app_note',
			function ( $post_id ) {
				$this->calls['save_post'] = wp_get_object_terms( $post_id, 'app_mood', array( 'fields' => 'names' ) );
			}
		);
		add_filter(
			'rest_prepare_app_note',
			function ( $response ) {
				$this->calls['rest_prepare'] = true;
				return $response;
			}
		);
		$this->save( $id, array( 'app_mood' => array( 'Calm' ) ) );

		$this->assertSame( array( 'Calm' ), $this->calls['save_post'] );
		$this->assertTrue( $this->calls['rest_prepare'] );
		$this->assertFalse( has_filter( 'rest_pre_insert_app_note' ), 'The next save of another post does not get the terms.' );
	}

	public function test_meta_keeps_quotes_and_slashes() {
		$id     = $this->create();
		$value  = 'It\'s "C:\\tea" \\\\server';
		$result = $this->save( $id, array( 'meta' => array( 'place' => $value ) ) );

		$this->assertSame( $value, get_post_meta( $id, 'place', true ) );
		$this->assertSame( $value, $result['saved']['item']['meta']['place'] );
	}

	public function test_refused_meta_says_so_and_returns_what_is_saved() {
		register_post_meta(
			'app_note',
			'pages',
			array(
				'single'        => true,
				'type'          => 'integer',
				'label'         => 'Pages',
				'show_in_rest'  => true,
				'auth_callback' => '__return_false',
			)
		);
		self::reset_registries();
		$id     = $this->create();
		$result = $this->save(
			$id,
			array(
				'title' => 'Coffee',
				'meta'  => array( 'pages' => 3 ),
			)
		);

		$this->assertSame( 'rest_cannot_update', $result['error']['code'] );
		$this->assertStringContainsString( 'pages', $result['error']['message'], 'The message says what is not saved.' );
		$this->assertSame( get_post( $id )->post_title, $result['saved']['item']['title'] );
		$this->assertSame( '', get_post_meta( $id, 'pages', true ) );
	}

	/**
	 * @dataProvider data_in_api
	 */
	public function test_keeps_blocks_when_nobody_changed_the_content( $in_api ) {
		get_post_type_object( 'app_note' )->show_in_rest = $in_api;
		$GLOBALS['wp_rest_server']                       = null;
		add_filter( 'use_block_editor_for_post', '__return_false' );
		$content = "<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">It's \\ \"tea\"</h3>\n<!-- /wp:heading -->\n\n<!-- wp:latest-posts {\"postsToShow\":2} /-->";
		$id      = $this->create( array( 'post_content' => wp_slash( $content ) ) );
		$result  = $this->save( $id, array( 'title' => 'Coffee' ) );

		$this->assertNull( $result['error'] );
		$this->assertSame( 'Coffee', get_post( $id )->post_title );
		$this->assertSame( $content, get_post( $id )->post_content );
	}

	public static function data_in_api() {
		return array(
			'in the REST API'     => array( true ),
			'not in the REST API' => array( false ),
		);
	}

	public function test_type_with_its_own_controller_has_the_same() {
		remove_post_type_support( 'app_note', 'editor' );
		$type                        = get_post_type_object( 'app_note' );
		$type->show_in_rest          = true;
		$type->rest_controller_class = WP_REST_Post_Statuses_Controller::class;
		self::reset_registries();

		$id     = $this->create();
		$result = $this->save(
			$id,
			array(
				'title' => 'Coffee',
				'meta'  => array( 'place' => 'Harbour' ),
			)
		);
		$this->assertTrue( wp_use_post_form( get_post( $id ) ) );
		$this->assertNull( $result['error'] );
		$this->assertSame( 'Coffee', get_post( $id )->post_title );
		$this->assertSame( 'Harbour', get_post_meta( $id, 'place', true ) );
	}

	public function test_type_without_content_has_the_same() {
		remove_post_type_support( 'app_note', 'editor' );
		self::reset_registries();
		$id     = $this->create( array( 'post_status' => 'auto-draft' ) );
		$form   = wp_admin_app_get_post_form( 'app_note', wp_create_nonce( 'admin-app-posts-app_note' ), $id );
		$result = $this->save(
			$id,
			array(
				'title'    => 'Coffee',
				'status'   => 'publish',
				'app_mood' => array( 'Calm' ),
				'meta'     => array( 'place' => 'Harbour' ),
			)
		);

		$this->assertTrue( wp_use_post_form( get_post( $id ) ) );
		$this->assertNotContains( 'content', array_column( $form['fields'], 'id' ) );
		$this->assertNull( $result['error'] );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertSame( 'Harbour', get_post_meta( $id, 'place', true ) );
		$this->assertSame( array( 'Calm' ), $result['saved']['item']['app_mood'] );
	}

	/**
	 * @dataProvider data_who_has_a_password
	 */
	public function test_only_a_publisher_has_the_field_for_a_password( $role, $has_field ) {
		wp_set_current_user( self::$users[ $role ] );
		$fields = wp_admin_app_get_post_form_fields( get_post( $this->create() ) );
		$this->assertSame( $has_field, isset( $fields['password'] ) );
	}

	public static function data_who_has_a_password() {
		return array(
			'author'      => array( 'author', true ),
			'contributor' => array( 'contributor', false ),
		);
	}

	public function test_autosave_and_revisions_work_without_routes() {
		$id = $this->create( array( 'post_status' => 'publish' ) );
		$this->save( $id, array( 'title' => 'Coffee' ) );
		$preview = wp_admin_app_preview_post_form( 'app_note', wp_create_nonce( 'admin-app-posts-app_note' ), $id, array( 'title' => 'Milk \\ "2"' ) );

		$this->assertNull( $preview['error'] );
		$this->assertStringContainsString( 'preview=true', $preview['link'] );
		$this->assertSame( 'Milk \\ "2"', wp_get_post_autosave( $id )->post_title );
		$this->assertSame( 'Coffee', get_post( $id )->post_title );
		$this->assertNotEmpty( wp_get_post_revisions( $id ) );
	}

	/**
	 * @dataProvider data_routes
	 */
	public function test_nothing_gets_public( $route, $params = array() ) {
		wp_set_current_user( self::$users['administrator'] );
		$id = $this->create( array( 'post_status' => 'publish' ) );
		$this->save( $id, array( 'title' => 'Coffee' ) );
		wp_admin_app_preview_post_form( 'app_note', wp_create_nonce( 'admin-app-posts-app_note' ), $id, array( 'title' => 'Milk' ) );

		$request = new WP_REST_Request( 'GET', str_replace( '<id>', $id, $route ) );
		$request->set_query_params( $params );
		$this->assertContains( rest_do_request( $request )->get_status(), array( 403, 404 ) );
		$this->assertFalse( get_post_type_object( 'app_note' )->show_in_rest );
		$this->assertStringNotContainsString( 'app_note', implode( ' ', array_keys( rest_get_server()->get_routes() ) ) );
	}

	public static function data_routes() {
		return array(
			'posts'     => array( '/wp/v2/app_note' ),
			'post'      => array( '/wp/v2/app_note/<id>' ),
			'autosaves' => array( '/wp/v2/app_note/<id>/autosaves' ),
			'revisions' => array( '/wp/v2/app_note/<id>/revisions' ),
			'type'      => array( '/wp/v2/types/app_note' ),
			'fields'    => array(
				'/wp/v2/entity-fields',
				array(
					'kind' => 'postType',
					'name' => 'app_note',
				),
			),
		);
	}
}
