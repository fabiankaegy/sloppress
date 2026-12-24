<?php
/**
 * Tests for the meta boxes and hooks of plugins in the form of a post.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 *
 * @requires PHP >= 8.4
 */
class Tests_Admin_WpAdminAppPostBoxes extends WP_UnitTestCase {

	/**
	 * A book.
	 *
	 * @var WP_Post
	 */
	private $book;

	/**
	 * The scripts and styles of other tests.
	 *
	 * @var array
	 */
	private $assets;

	public static function wpSetUpBeforeClass() {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	public function set_up() {
		parent::set_up();
		register_post_type(
			'box_book',
			array(
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'author', 'excerpt', 'comments', 'thumbnail', 'custom-fields', 'page-attributes' ),
			)
		);
		// The routes and the fields of the post type.
		$GLOBALS['wp_rest_server'] = null;
		( new ReflectionProperty( WP_Entity_Fields_Registry::class, 'instance' ) )->setValue( null, null );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->book = self::factory()->post->create_and_get( array( 'post_type' => 'box_book' ) );
		set_current_screen( 'box_book' );
		$GLOBALS['wp_meta_boxes'] = array();
		$this->assets             = array( wp_scripts(), wp_styles() );
		unset( $GLOBALS['wp_scripts'], $GLOBALS['wp_styles'] );
	}

	public function tear_down() {
		unregister_post_type( 'box_book' );
		unset( $GLOBALS['wp_meta_boxes'], $GLOBALS['_wp_plugin_post_boxes'], $GLOBALS['current_screen'] );
		$GLOBALS['wp_rest_server'] = null;
		( new ReflectionProperty( WP_Entity_Fields_Registry::class, 'instance' ) )->setValue( null, null );
		list( $GLOBALS['wp_scripts'], $GLOBALS['wp_styles'] ) = $this->assets;

		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		unset( $GLOBALS['hook_suffix'] );
		parent::tear_down();
	}

	/**
	 * Returns the boxes, as the screen of the book has them.
	 *
	 * @return array|null
	 */
	private function get_boxes() {
		wp_admin_app_add_post_boxes( $this->book );
		return wp_admin_app_get_post_boxes( $this->book );
	}

	/**
	 * Adds a meta box to the book.
	 *
	 * @param string $id      The ID.
	 * @param string $html    What it prints.
	 * @param string $context Where it is.
	 */
	private function add_box( $id, $html, $context = 'advanced' ) {
		add_action(
			'add_meta_boxes_box_book',
			static fn() => add_meta_box( $id, ucfirst( $id ), static fn() => print( $html ), null, $context ) // phpcs:ignore WordPress.Security.EscapeOutput
		);
	}

	/**
	 * Checks that texts are in a string, in this order.
	 *
	 * @param string[] $texts The texts.
	 * @param string   $html  The string.
	 */
	private function assertOrder( $texts, $html ) {
		$this->assertMatchesRegularExpression( '/' . implode( '.*', array_map( 'preg_quote', $texts ) ) . '/s', $html );
	}

	/**
	 * @covers ::wp_admin_app_get_post_boxes
	 */
	public function test_nothing_visible_means_no_boxes() {
		$this->assertNull( $this->get_boxes(), 'The boxes of core are fields.' );

		// Many plugins print something like this for every post type.
		add_action( 'post_submitbox_misc_actions', static fn() => print( '<div id="app"></div>' ) );
		add_action( 'edit_form_after_title', static fn() => print( '<div><input type="hidden" name="a" value="1"></div>' ) );
		$this->assertNull( $this->get_boxes() );
	}

	/**
	 * @covers ::wp_admin_app_get_post_boxes
	 * @covers ::_wp_get_publish_box_additions
	 */
	public function test_everything_has_the_place_of_the_classic_screen() {
		foreach ( array( 'edit_form_top', 'edit_form_after_title', 'edit_form_after_editor', 'submitpost_box', 'post_submitbox_misc_actions', 'post_submitbox_start', 'edit_form_advanced', 'dbx_post_sidebar' ) as $action ) {
			add_action( $action, static fn() => print( "<p>[$action]</p>" ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		$this->add_box( 'loan', 'Lender' );
		$this->add_box( 'rating', 'Stars', 'normal' );
		$this->add_box( 'room', 'Number', 'side' );

		$boxes = $this->get_boxes();
		$this->assertSame( '<p>[edit_form_top]</p>', $boxes['top'] );
		$this->assertOrder( array( '[edit_form_after_title]', '[edit_form_after_editor]', 'Stars', '[edit_form_advanced]', 'Lender', '[dbx_post_sidebar]' ), $boxes['main'] );
		$this->assertOrder( array( '[submitpost_box]', 'id="submitdiv"', '[post_submitbox_misc_actions]', '[post_submitbox_start]', 'Number' ), $boxes['side'] );
		$this->assertStringNotContainsString( 'postexcerpt', $boxes['main'], 'The excerpt is a field.' );
		$this->assertStringNotContainsString( 'pageparentdiv', $boxes['side'] );
	}

	/**
	 * @covers ::_wp_print_post_box
	 * @covers ::_wp_get_post_box_output
	 */
	public function test_problem_of_a_plugin_stays_in_its_place() {
		$log   = ini_set( 'error_log', '/dev/null' ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$level = ob_get_level();
		$throw = static function () {
			ob_start();
			echo '<div class="half">';
			throw new Error( 'It does not work.' );
		};
		add_action( 'add_meta_boxes_box_book', static fn() => add_meta_box( 'broken', 'Broken', $throw ) );
		add_action( 'edit_form_after_title', $throw );
		$this->add_box( 'open', '<div class="open"><p>Never closed' );
		$this->add_box( 'after', 'Still there' );

		$boxes = $this->get_boxes();
		ini_set( 'error_log', $log ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$this->assertSame( $level, ob_get_level() );
		$this->assertStringContainsString( 'This box does not work right now.', $boxes['main'] );
		$this->assertStringNotContainsString( 'half', $boxes['main'] );

		$document = Dom\HTMLDocument::createFromString( '<!DOCTYPE html><body>' . $boxes['main'], LIBXML_NOERROR );
		$this->assertNull( $document->querySelector( '#open #after' ) );
		$this->assertNotNull( $document->querySelector( '#advanced-sortables > #after' ) );
	}

	/**
	 * @covers ::wp_admin_app_get_post_boxes
	 */
	public function test_user_can_get_a_hidden_box_back() {
		$this->add_box( 'loan', 'Lender' );
		update_user_meta( get_current_user_id(), 'metaboxhidden_box_book', array( 'loan' ) );
		$boxes = $this->get_boxes();
		$this->assertStringContainsString( 'Lender', $boxes['main'] );
		$this->assertStringContainsString( '<div id="submitdiv" hidden="">', $boxes['side'], 'It is not a box, because the browser would store that it is hidden.' );
	}

	/**
	 * @covers ::_wp_has_own_post_buttons
	 * @covers ::wp_admin_app_get_post_boxes
	 */
	public function test_plugin_can_have_the_buttons_to_save() {
		$this->assertArrayHasKey( 'status', wp_admin_app_get_post_form_fields( $this->book ) );
		add_action( 'add_meta_boxes_box_book', static fn() => remove_meta_box( 'submitdiv', 'box_book', 'side' ) );
		add_action( 'post_submitbox_start', static fn() => print( 'Only in the box of core' ) );
		$boxes = $this->get_boxes();
		$this->assertTrue( $boxes['hasOwnButtons'], 'Nobody can save then, as on the classic screen.' );
		$this->assertStringNotContainsString( 'submitdiv', $boxes['side'] );

		$this->add_box( 'submitdiv', '<input type="submit" name="save" value="Lend">', 'side' );
		$boxes = $this->get_boxes();
		$this->assertTrue( $boxes['hasOwnButtons'] );
		$this->assertStringContainsString( 'value="Lend"', $boxes['side'] );
		$this->assertStringNotContainsString( 'Only in the box of core', $boxes['side'] );
		$this->assertTrue( wp_script_is( 'post' ), 'It opens the parts of the box.' );

		$fields = wp_admin_app_get_post_form_fields( $this->book );
		foreach ( array( 'status', 'date', 'password' ) as $id ) {
			$this->assertArrayNotHasKey( $id, $fields );
		}
	}

	/**
	 * @covers ::wp_admin_app_get_saved_post_boxes
	 * @covers ::_wp_get_post_updated_message
	 */
	public function test_message_says_what_the_button_of_a_plugin_did() {
		$GLOBALS['hook_suffix'] = 'post.php';
		$get_message            = fn( $number ) => wp_admin_app_get_saved_post_boxes( 'box_book', wp_create_nonce( 'admin-app-posts-box_book' ), $this->book->ID, admin_url( "post.php?message=$number" ) )['message'];
		$this->assertNull( $get_message( 6 ), 'The form has said it.' );

		add_action( 'add_meta_boxes_box_book', static fn() => remove_meta_box( 'submitdiv', 'box_book', 'side' ) );
		$this->assertSame( 'Post published.', $get_message( 6 ) );
		$this->assertSame( 'Draft saved.', $get_message( 10 ) );
		$this->assertNull( $get_message( 4 ) );
		add_filter( 'post_updated_messages', static fn( $messages ) => $messages + array( 'box_book' => array( 6 => 'It is on the shelf.' ) ) );
		$this->assertSame( 'It is on the shelf.', $get_message( 6 ) );
	}

	/**
	 * @covers ::wp_admin_app_get_saved_post_boxes
	 */
	public function test_boxes_after_a_save_are_the_ones_of_a_new_page() {
		$_GET      = array( 'post' => (string) $this->book->ID );
		$is_loaded = false;
		add_action(
			'admin_enqueue_scripts',
			static function () use ( &$is_loaded ) {
				$is_loaded = true;
				echo 'Printed too early';
			}
		);
		add_action(
			'admin_notices',
			static function () {
				// What the plugin added to the URL after the save.
				if ( isset( $_GET['stock_problem'] ) ) {
					echo '<div class="notice"><p>' . esc_html( wp_unslash( $_GET['stock_problem'] ) );
				}
			}
		);
		add_action(
			'add_meta_boxes_box_book',
			static function ( $post ) use ( &$is_loaded ) {
				add_meta_box(
					'stock',
					'Stock',
					static function () use ( $post, &$is_loaded ) {
						echo $is_loaded && $post->ID === $GLOBALS['post']->ID ? 'Seven' : 'Too early';
					}
				);
			}
		);
		$nonce                  = wp_create_nonce( 'admin-app-posts-box_book' );
		$GLOBALS['hook_suffix'] = 'post.php';
		$url                    = admin_url( 'post.php?post=' . $this->book->ID . '&action=edit&stock_problem=It%27s+gone' );
		$result                 = wp_admin_app_get_saved_post_boxes( 'box_book', $nonce, $this->book->ID, $url );
		$this->assertStringContainsString( 'Seven', $result['boxes']['main'] );
		$this->assertSame( '<div class="notice"><p>It\'s gone</p></div>', $result['notices'] );
		$this->assertSame( $this->book->post_title, $result['saved']['item']['title'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->expectException( RuntimeException::class );
		wp_admin_app_get_saved_post_boxes( 'box_book', $nonce, $this->book->ID, $url );
	}

	/**
	 * @covers ::wp_admin_app_get_post_form_fields
	 */
	public function test_taxonomy_with_its_own_box_is_no_field() {
		$args = array(
			'show_in_rest' => true,
			'show_ui'      => true,
			'capabilities' => array( 'assign_terms' => 'read' ),
		);
		register_taxonomy( 'box_genre', 'box_book', $args );
		register_taxonomy( 'box_shelf', 'box_book', array( 'meta_box_cb' => static fn() => print( 'Shelves' ) ) + $args );
		register_taxonomy( 'box_secret', 'box_book', array( 'meta_box_cb' => false ) + $args );

		$fields = wp_admin_app_get_post_form_fields( $this->book );
		$boxes  = $this->get_boxes();
		unregister_taxonomy( 'box_genre' );
		unregister_taxonomy( 'box_shelf' );
		unregister_taxonomy( 'box_secret' );

		$this->assertArrayHasKey( 'box_genre', $fields );
		$this->assertArrayNotHasKey( 'box_shelf', $fields );
		$this->assertArrayNotHasKey( 'box_secret', $fields );
		$this->assertStringContainsString( 'Shelves', $boxes['side'] );
		$this->assertStringNotContainsString( 'box_genre', $boxes['side'] );
	}

	/**
	 * The request for the boxes goes through the functions of the classic screen, which save the whole post.
	 *
	 * @covers ::_wp_print_post_box_inputs
	 */
	public function test_saving_the_boxes_changes_nothing_else() {
		$this->add_box( 'loan', 'Lender' );
		$id = self::factory()->post->create(
			array(
				'post_type'      => 'box_book',
				'post_title'     => 'Tea & "coffee" \\ milk',
				'post_excerpt'   => 'Short',
				'post_status'    => 'publish',
				'post_date'      => '2020-02-03 04:05:06',
				'post_password'  => 'secret',
				'post_author'    => get_current_user_id(),
				'menu_order'     => 4,
				'comment_status' => 'open',
				'ping_status'    => 'open',
				'meta_input'     => array( '_thumbnail_id' => 12 ),
			)
		);

		$this->book = get_post( $id );
		$before     = $this->book->to_array();
		$document   = Dom\HTMLDocument::createFromString( '<!DOCTYPE html><body>' . $this->get_boxes()['hidden'], LIBXML_NOERROR );
		$values     = array(
			// What `use-post-boxes.tsx` adds.
			'comment_status' => 'open',
			'ping_status'    => 'open',
			'post_author'    => (string) get_current_user_id(),
		);
		foreach ( $document->querySelectorAll( 'input' ) as $input ) {
			$values[ $input->getAttribute( 'name' ) ] = $input->getAttribute( 'value' );
		}
		$_POST    = wp_slash( $values );
		$_REQUEST = $_POST;

		$this->assertSame( 1, check_admin_referer( "update-post_$id" ) );
		$this->assertSame( $id, edit_post() );
		clean_post_cache( $id );
		$changed = array_diff_assoc( array_filter( get_post( $id )->to_array(), 'is_scalar' ), array_filter( $before, 'is_scalar' ) );
		unset( $changed['post_modified'], $changed['post_modified_gmt'] );
		$this->assertSame( array(), $changed );
		$this->assertSame( '12', get_post_meta( $id, '_thumbnail_id', true ) );
	}
}
