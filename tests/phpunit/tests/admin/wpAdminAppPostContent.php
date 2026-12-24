<?php
/**
 * Tests for the form of a post with the classic editor.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 *
 * @requires PHP >= 8.4
 */
class Tests_Admin_WpAdminAppPostContent extends WP_UnitTestCase {

	/**
	 * A review.
	 *
	 * @var WP_Post
	 */
	private $review;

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
			'app_review',
			array(
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor', 'excerpt', 'custom-fields', 'revisions', 'comments' ),
			)
		);
		register_taxonomy(
			'app_topic',
			'app_review',
			array(
				'show_in_rest' => true,
				'capabilities' => array( 'assign_terms' => 'read' ),
			)
		);
		register_post_meta(
			'app_review',
			'score',
			array(
				'label'        => 'Score',
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
			)
		);
		self::reset_registries();
		add_filter( 'use_block_editor_for_post_type', array( $this, 'turn_off_block_editor' ), 10, 2 );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->review = self::factory()->post->create_and_get(
			array(
				'post_type'    => 'app_review',
				'post_content' => 'Quiet',
				'post_author'  => self::factory()->user->create(),
			)
		);
		set_current_screen( 'app_review' );
		$GLOBALS['wp_meta_boxes'] = array();
		$this->assets             = array( wp_scripts(), wp_styles() );
		unset( $GLOBALS['wp_scripts'], $GLOBALS['wp_styles'] );
	}

	public function tear_down() {
		unregister_post_type( 'app_review' );
		unregister_taxonomy( 'app_topic' );
		unset( $GLOBALS['wp_meta_boxes'], $GLOBALS['current_screen'], $GLOBALS['_wp_plugin_post_boxes'] );
		list( $GLOBALS['wp_scripts'], $GLOBALS['wp_styles'] ) = $this->assets;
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

	public function turn_off_block_editor( $use_block_editor, $post_type ) {
		return $use_block_editor && 'app_review' !== $post_type;
	}

	private function get_nonce() {
		return wp_create_nonce( 'admin-app-posts-app_review' );
	}

	/**
	 * @covers ::wp_use_post_form
	 */
	public function test_form_is_for_content_without_blocks() {
		$this->assertTrue( wp_use_post_form( $this->review ) );
		$this->assertFalse( wp_admin_app_list_has_form( 'app_review' ), 'The editor is only on a page.' );

		// A user can choose the editor for each post.
		add_filter( 'use_block_editor_for_post', '__return_true' );
		$this->assertFalse( wp_use_post_form( $this->review ) );
		remove_filter( 'use_block_editor_for_post', '__return_true' );

		add_filter( 'use_block_editor_for_post', '__return_false' );
		$this->assertTrue( wp_use_post_form( self::factory()->post->create_and_get() ) );
		$this->assertTrue( wp_use_post_form( self::factory()->post->create_and_get( array( 'post_type' => 'page' ) ) ) );
		$this->assertFalse( wp_use_post_form( self::factory()->post->create_and_get( array( 'post_type' => 'wp_block' ) ) ), 'Other post types of core have screens of their own.' );
	}

	/**
	 * @covers ::wp_admin_app_add_post_boxes
	 */
	public function test_page_for_posts_has_no_content() {
		add_filter( 'use_block_editor_for_post', '__return_false' );
		$page = self::factory()->post->create_and_get(
			array(
				'post_type'    => 'page',
				'post_title'   => 'News',
				'post_content' => '',
			)
		);
		update_option( 'page_for_posts', $page->ID );
		$GLOBALS['post'] = $page;
		set_current_screen( 'page' );
		wp_admin_app_add_post_boxes( $page );
		$screen = wp_admin_app_get_post_form_screen( $page->ID );
		add_post_type_support( 'page', 'editor' );
		$this->assertNotContains( 'content', array_column( $screen['form']['fields'], 'id' ) );
		$this->assertStringContainsString( 'the page that shows your latest posts', wp_json_encode( $screen['boxes'] ) );
	}

	/**
	 * @covers ::wp_admin_app_save_post_form
	 */
	public function test_sticky_post_gets_a_password_instead() {
		$id = self::factory()->post->create();
		stick_post( $id );
		$nonce = wp_create_nonce( 'admin-app-posts-post' );
		$saved = wp_admin_app_save_post_form( 'post', $nonce, $id, array( 'password' => 'harbour' ) );
		$this->assertSame( 'A sticky post can not be password protected.', $saved['error']['message'] );

		$saved = wp_admin_app_save_post_form(
			'post',
			$nonce,
			$id,
			array(
				'password' => 'harbour',
				'sticky'   => false,
			)
		);
		$this->assertNull( $saved['error'] );
		$this->assertFalse( is_sticky( $id ) );
		$this->assertSame( 'harbour', get_post( $id )->post_password );
	}

	/**
	 * @covers ::wp_admin_app_get_post_form_fields
	 */
	public function test_people_create_terms_if_they_can() {
		$post = self::factory()->post->create_and_get();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$fields = wp_admin_app_get_post_form_fields( $post );
		$this->assertTrue( $fields['categories']['Edit']['canCreate'] );
		$this->assertTrue( $fields['tags']['Edit']['canCreate'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$fields = wp_admin_app_get_post_form_fields( $post );
		$this->assertFalse( $fields['categories']['Edit']['canCreate'] );
		$this->assertTrue( $fields['tags']['Edit']['canCreate'], 'Everyone who can assign tags can create them.' );
	}

	/**
	 * @covers ::wp_admin_app_get_post_form
	 * @covers ::_wp_add_content_card
	 */
	public function test_content_is_in_the_card_with_the_title() {
		$form = wp_admin_app_get_post_form( 'app_review', $this->get_nonce(), $this->review->ID );
		$this->assertSame( array( 'title', 'content', 'excerpt' ), $form['form']['fields'][0]['children'] );
		$this->assertStringContainsString( '"meta.score"', wp_json_encode( $form['form'] ), 'The block editor has the meta elsewhere, and this form needs it.' );
		$this->assertContains( 'content', array_column( $form['fields'], 'id' ) );
		$this->assertSame( 'Quiet', $form['saved']['item']['content'] );
	}

	/**
	 * @covers ::wp_admin_app_get_post_boxes
	 * @covers ::_wp_get_content_editor
	 */
	public function test_editor_has_what_plugins_print_around_it() {
		foreach ( array( 'edit_form_after_title', 'media_buttons', 'edit_form_after_editor' ) as $action ) {
			add_action( $action, static fn() => print( "[$action]" ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		wp_admin_app_add_post_boxes( $this->review );
		$boxes = wp_admin_app_get_post_boxes( $this->review );
		$this->assertMatchesRegularExpression( '/\[edit_form_after_title\].*\[media_buttons\].*<textarea[^>]* name="content" id="content">.*Quiet.*\[edit_form_after_editor\]/s', $boxes['content'] );
		$this->assertStringNotContainsString( '[edit_form_after_title]', $boxes['main'] );
		$this->assertTrue( wp_script_is( 'autosave' ) );
	}

	/**
	 * @covers ::wp_admin_app_add_post_boxes
	 * @covers ::wp_admin_app_get_post_form_screen
	 * @covers ::wp_admin_app_get_saved_post_boxes
	 */
	public function test_boxes_get_the_post_like_on_the_classic_screen() {
		wp_update_post(
			array(
				'ID'           => $this->review->ID,
				'post_content' => 'Fish &amp; chips',
				'post_excerpt' => 'Salt &amp; <b>vinegar</b>',
			)
		);
		update_user_meta( get_current_user_id(), 'rich_editing', 'false' );
		unset( $GLOBALS['wp_rich_edit'] );
		add_meta_box( 'app-short', 'Short', static fn( $post ) => print( "<p>$post->post_excerpt</p>" ), 'app_review' );

		wp_admin_app_add_post_boxes( get_post( $this->review->ID ) );
		$screen = wp_admin_app_get_post_form_screen( $this->review->ID );
		unset( $GLOBALS['wp_rich_edit'] );

		$this->assertStringContainsString( '<p>Salt &amp;amp; &lt;b&gt;vinegar&lt;/b&gt;</p>', $screen['boxes']['main'], 'A box can print it as it is.' );
		$this->assertMatchesRegularExpression( '~<textarea[^>]*id="content"[^>]*>Fish &amp;amp; chips</textarea>~', $screen['boxes']['content'], 'People see the code without the visual editor.' );
		$this->assertSame( 'Salt &amp; <b>vinegar</b>', $screen['form']['saved']['item']['excerpt'], 'The fields have what is stored.' );
		$this->assertSame( array(), $screen['form']['defaults'] );

		$GLOBALS['wp_meta_boxes'] = array();
		add_action( 'add_meta_boxes', static fn() => add_meta_box( 'app-short', 'Short', static fn( $post ) => print( "<p>$post->post_excerpt</p>" ), 'app_review' ) );
		$GLOBALS['hook_suffix'] = 'post.php';
		$saved                  = wp_admin_app_get_saved_post_boxes( 'app_review', $this->get_nonce(), $this->review->ID, '' );
		$this->assertStringContainsString( '<p>Salt &amp;amp; ', $saved['boxes']['main'], 'It is the same after a save.' );
	}

	/**
	 * @covers ::wp_admin_app_get_post_form
	 */
	public function test_new_post_has_what_plugins_want() {
		add_filter( 'default_title', static fn() => 'My review' );
		add_filter( 'default_content', static fn() => 'What did you <em>like</em>?' );
		$post = get_default_post_to_edit( 'app_review', true );
		wp_admin_app_add_post_boxes( $post );
		$screen = wp_admin_app_get_post_form_screen( $post->ID );

		$this->assertSame(
			array(
				'title'   => 'My review',
				'content' => 'What did you <em>like</em>?',
			),
			$screen['form']['defaults']
		);
		$this->assertStringContainsString( 'What did you', $screen['boxes']['content'] );
		$this->assertSame( '', $screen['form']['saved']['item']['title'], 'Nothing is stored before someone saves the post.' );
	}

	/**
	 * @covers ::_wp_find_plugin_post_boxes
	 * @covers ::_wp_get_fields_of_plugin_boxes
	 */
	public function test_box_of_a_plugin_takes_the_place_of_a_field() {
		add_action(
			'add_meta_boxes_app_review',
			static function () {
				// A plugin can have its own editor for the excerpt.
				remove_meta_box( 'postexcerpt', 'app_review', 'normal' );
				add_meta_box( 'postexcerpt', 'Short description', static fn() => print( '<textarea name="excerpt"></textarea>' ), null, 'normal' );
				remove_meta_box( 'commentstatusdiv', 'app_review', 'normal' );
				// Only in another place.
				remove_meta_box( 'tagsdiv-app_topic', 'app_review', 'side' );
				add_meta_box( 'tagsdiv-app_topic', 'Topics', 'post_tags_meta_box', null, 'normal', 'high', array( 'taxonomy' => 'app_topic' ) );
			}
		);
		wp_admin_app_add_post_boxes( $this->review );
		$fields = array_keys( wp_admin_app_get_post_form_fields( $this->review ) );
		$this->assertNotContains( 'excerpt', $fields );
		$this->assertNotContains( 'comment_status', $fields );
		$this->assertContains( 'app_topic', $fields );
		$this->assertSameSets( array( 'comment_status', 'ping_status', 'excerpt' ), wp_admin_app_get_post_boxes( $this->review )['pluginFields'] );
	}

	/**
	 * @covers ::_wp_is_post_box_extended
	 *
	 * @dataProvider data_hooks_in_boxes
	 *
	 * @param string   $hook    The hook.
	 * @param string   $output  What the plugin prints.
	 * @param string   $box     The ID of the box.
	 * @param string[] $missing The fields that are in the box then.
	 */
	public function test_box_of_core_stays_when_a_plugin_adds_something_to_it( $hook, $output, $box, $missing ) {
		add_post_type_support( 'app_review', array( 'page-attributes', 'thumbnail' ) );
		add_theme_support( 'post-thumbnails' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( 'admin_post_thumbnail_html' === $hook ) {
			add_filter( $hook, static fn( $html ) => $html . $output );
		} else {
			add_action( $hook, static fn() => print( $output ) );
		}
		wp_admin_app_add_post_boxes( $this->review );
		$boxes  = wp_admin_app_get_post_boxes( $this->review );
		$markup = $boxes['main'] . $boxes['side'];
		$fields = array_keys( wp_admin_app_get_post_form_fields( $this->review ) );
		if ( $missing ) {
			$this->assertStringContainsString( "id=\"$box\"", $markup );
			$this->assertStringContainsString( $output, $markup );
		} else {
			$this->assertStringNotContainsString( "id=\"$box\"", $markup );
		}
		$this->assertSame( array(), array_intersect( $missing, $fields ) );
		$this->assertSame( array(), array_diff( array_diff( array( 'featured_media', 'menu_order', 'comment_status' ), $missing ), $fields ) );
	}

	public static function data_hooks_in_boxes() {
		return array(
			'an attribute'            => array( 'page_attributes_misc_attributes', '<label>Color</label>', 'pageparentdiv', array( 'menu_order' ) ),
			'nothing that shows'      => array( 'page_attributes_misc_attributes', '<input type="hidden" name="color">', 'pageparentdiv', array() ),
			'a setting for comments'  => array( 'post_comment_status_meta_box-options', '<label>Only members</label>', 'commentstatusdiv', array( 'comment_status' ) ),
			'a setting for the image' => array( 'admin_post_thumbnail_html', '<label>Hide it</label>', 'postimagediv', array( 'featured_media' ) ),
		);
	}

	/**
	 * @covers ::wp_admin_app_add_post_boxes
	 * @covers ::_wp_print_post_box
	 */
	public function test_custom_fields_are_a_hidden_box_without_the_ones_that_have_a_field() {
		add_post_meta( $this->review->ID, 'score', '5' );
		add_post_meta( $this->review->ID, 'source', 'Newspaper' );
		wp_admin_app_add_post_boxes( $this->review );
		$box = Dom\HTMLDocument::createFromString( wp_admin_app_get_post_boxes( $this->review )['main'], LIBXML_NOERROR )->getElementById( 'postcustom' );
		$this->assertStringContainsString( 'hide-if-js', $box->getAttribute( 'class' ) );
		$values = array_map( static fn( $input ) => $input->getAttribute( 'value' ), iterator_to_array( $box->querySelectorAll( 'input[name^="meta["]' ) ) );
		$this->assertContains( 'source', $values );
		$this->assertNotContains( 'score', $values );
		$this->assertFalse( is_protected_meta( 'score', 'post' ) );

		// Someone who has them on the classic screen has them here.
		update_user_option( get_current_user_id(), 'metaboxhidden_app_review', array( 'slugdiv' ), true );
		$box = Dom\HTMLDocument::createFromString( wp_admin_app_get_post_boxes( $this->review )['main'], LIBXML_NOERROR )->getElementById( 'postcustom' );
		$this->assertStringNotContainsString( 'hide-if-js', $box->getAttribute( 'class' ) );
	}

	/**
	 * @covers ::wp_admin_app_get_saved_post
	 */
	public function test_form_leads_to_revisions_and_comments() {
		$item = wp_admin_app_get_saved_post( $this->review )['item'];
		$this->assertNull( $item['revisions'] );
		$this->assertNull( $item['comments'] );

		wp_update_post(
			array(
				'ID'           => $this->review->ID,
				'post_content' => 'Loud',
			)
		);
		wp_update_post(
			array(
				'ID'           => $this->review->ID,
				'post_content' => 'Very loud',
			)
		);
		self::factory()->comment->create( array( 'comment_post_ID' => $this->review->ID ) );
		$item = wp_admin_app_get_saved_post( get_post( $this->review->ID ) )['item'];
		$this->assertSame( 2, $item['revisions']['count'] );
		$this->assertStringContainsString( 'revision.php?revision=', $item['revisions']['url'] );
		$this->assertSame( 1, $item['comments']['count'] );
		$this->assertStringEndsWith( "edit-comments.php?p={$this->review->ID}", $item['comments']['url'] );
	}

	/**
	 * @covers ::_wp_get_post_updated_message
	 */
	public function test_save_returns_the_message_of_a_plugin() {
		$save = fn( $changes ) => wp_admin_app_save_post_form( 'app_review', $this->get_nonce(), $this->review->ID, $changes )['message'];
		$this->assertNull( $save( array( 'title' => 'Before' ) ) );

		add_filter(
			'post_updated_messages',
			static function ( $messages ) {
				$messages['app_review'] = array(
					1  => 'Review updated: ' . get_the_title( $GLOBALS['post'] ),
					6  => 'Review published.',
					9  => '',
					10 => 'Review kept.',
				);
				return $messages;
			}
		);
		$this->assertSame( 'Review updated: After', $save( array( 'title' => 'After' ) ) );
		$this->assertSame( 'Review kept.', $save( array( 'status' => 'draft' ) ) );
		$this->assertSame( 'Review published.', $save( array( 'status' => 'publish' ) ) );
		$this->assertNull( $save( array( 'date' => '2099-01-01T00:00:00' ) ), 'An empty message is none.' );
	}

	/**
	 * @covers ::wp_admin_app_get_saved_post_boxes
	 */
	public function test_plugin_can_choose_another_message_while_it_saves_its_boxes() {
		add_filter(
			'post_updated_messages',
			static fn( $messages ) => array(
				'app_review' => array(
					4  => 'Saved.',
					20 => 'No score.',
				),
			) + $messages
		);
		$GLOBALS['hook_suffix'] = 'post.php';

		$get = fn( $number ) => wp_admin_app_get_saved_post_boxes( 'app_review', $this->get_nonce(), $this->review->ID, admin_url( "post.php?action=edit&message=$number" ) )['message'];
		$this->assertNull( $get( 4 ) );
		$this->assertSame( 'No score.', $get( 20 ) );
	}

	/**
	 * @covers ::wp_admin_app_save_post_form
	 * @covers ::_wp_set_no_terms
	 */
	public function test_plugins_can_set_default_terms_of_a_new_post() {
		$term_id = self::factory()->term->create( array( 'taxonomy' => 'app_topic' ) );
		// A default category.
		add_action(
			'set_object_terms',
			static function ( $id, $terms, $tt_ids, $taxonomy, $append ) use ( $term_id ) {
				if ( 'app_topic' === $taxonomy && ! $tt_ids && ! $append ) {
					wp_set_object_terms( $id, array( $term_id ), $taxonomy, true );
				}
			},
			10,
			5
		);
		$id = get_default_post_to_edit( 'app_review', true )->ID;
		wp_admin_app_save_post_form( 'app_review', $this->get_nonce(), $id, array( 'status' => 'publish' ) );
		$this->assertSame( array( $term_id ), wp_get_object_terms( $id, 'app_topic', array( 'fields' => 'ids' ) ) );

		$other_id = self::factory()->term->create( array( 'taxonomy' => 'app_topic' ) );
		$id       = get_default_post_to_edit( 'app_review', true )->ID;
		wp_admin_app_save_post_form(
			'app_review',
			$this->get_nonce(),
			$id,
			array(
				'status'    => 'publish',
				'app_topic' => array( $other_id ),
			)
		);
		$this->assertSame( array( $other_id ), wp_get_object_terms( $id, 'app_topic', array( 'fields' => 'ids' ) ) );
	}

	/**
	 * @covers ::wp_admin_app_preview_post_form
	 */
	public function test_preview_of_a_live_post_changes_nothing_for_visitors() {
		$result = wp_admin_app_preview_post_form(
			'app_review',
			$this->get_nonce(),
			$this->review->ID,
			array(
				'content' => 'Loud',
				'meta'    => array( 'score' => '5' ),
			)
		);
		$this->assertNull( $result['error'] );
		$this->assertStringContainsString( 'preview_id=' . $this->review->ID, $result['link'] );
		$this->assertSame( 'Quiet', get_post( $this->review->ID )->post_content );
		$this->assertSame( '', get_post_meta( $this->review->ID, 'score', true ) );
		$autosave = wp_get_post_autosave( $this->review->ID, get_current_user_id() );
		$this->assertSame( 'Loud', $autosave->post_content );
		$this->assertSame( '5', get_metadata( 'post', $autosave->ID, 'score', true ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->expectException( RuntimeException::class );
		wp_admin_app_preview_post_form( 'app_review', $this->get_nonce(), $this->review->ID, array() );
	}
}
