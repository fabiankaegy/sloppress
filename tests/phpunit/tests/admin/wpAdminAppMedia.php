<?php
/**
 * Tests for the screens of files in the admin app.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 * @group media
 *
 * @requires PHP >= 8.4
 */
class Tests_Admin_WpAdminAppMedia extends WP_UnitTestCase {

	/**
	 * The ID of an image.
	 *
	 * @var int
	 */
	private $image_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-admin-app-screen.php';
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'upload' );
		$GLOBALS['_updated_user_settings'] = array();

		$this->image_id = self::factory()->attachment->create_object(
			'2026/12/old-town.jpg',
			0,
			array(
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'Old town',
			)
		);
		wp_update_attachment_metadata(
			$this->image_id,
			array(
				'width'    => 640,
				'height'   => 480,
				'filesize' => 2048,
				'file'     => '2026/12/old-town.jpg',
			)
		);
	}

	public function tear_down() {
		$_GET     = array();
		$_REQUEST = array();
		unset( $GLOBALS['_updated_user_settings'], $GLOBALS['mode'], $GLOBALS['post'] );
		if ( wp_supports_react_server() ) {
			// Otherwise, the scripts of the app are also on the pages of later tests.
			( new ReflectionProperty( 'WordPress\React\Page', 'scripts' ) )->setValue( null, array( 'wp-react-server' => true ) );
		}
		parent::tear_down();
	}

	/**
	 * Parses HTML.
	 *
	 * @param string $html The HTML.
	 * @return Dom\Element The body.
	 */
	private function parse( $html ) {
		return Dom\HTMLDocument::createFromString( "<!DOCTYPE html><meta charset=\"utf-8\"><body>$html", LIBXML_NOERROR )->body;
	}

	/**
	 * Prints the media library like `upload.php`, and reads it.
	 *
	 * @return array The library, the list, and the content.
	 */
	private function read_library() {
		wp_admin_app_prepare_media_library();
		$GLOBALS['mode'] = 'list';
		$table           = _get_list_table( 'WP_Media_List_Table', array( 'screen' => 'upload' ) );
		$table->prepare_items();
		$body  = $this->parse( '<form id="posts-filter" method="get">' . get_echo( array( $table, 'views' ) ) . get_echo( array( $table, 'display' ) ) . '</form>' );
		$media = wp_admin_app_read_media( 'upload.php', $body );
		return array( $media, wp_admin_app_read_list( 'upload.php', $body ), $body );
	}

	/**
	 * @covers ::wp_admin_app_prepare_media_library
	 */
	public function test_wordpress_remembers_the_layout() {
		$_GET['mode'] = 'list';
		$this->assertSame( 'list', $this->read_library()[0]['mode'] );

		$_GET['mode'] = 'grid';
		$this->assertSame( 'grid', $this->read_library()[0]['mode'] );

		list( $media, $list ) = $this->read_library();
		$this->assertSame( 'grid', $media['mode'] );
		$this->assertArrayNotHasKey( 'mode', (array) $list['form']['fields'], 'An action does not change it.' );
	}

	/**
	 * @covers ::wp_admin_app_prepare_media_library
	 */
	public function test_the_type_is_a_filter_in_every_view() {
		$_GET['attachment-filter'] = 'post_mime_type:audio';
		wp_admin_app_prepare_media_library();

		$this->assertSame( array( 'post_mime_type' => 'audio' ), $_GET );
	}

	/**
	 * @covers ::wp_admin_app_get_media_per_page
	 */
	public function test_a_page_has_more_files_unless_the_user_chose_a_number() {
		wp_admin_app_prepare_media_library();
		$this->assertSame( 48, get_user_option( 'upload_per_page' ) );
		update_user_option( get_current_user_id(), 'media_library_mode', 'list' );
		$this->assertSame( 20, get_user_option( 'upload_per_page' ) );

		update_user_option( get_current_user_id(), 'upload_per_page', '10', true );
		$this->assertSame( '10', get_user_option( 'upload_per_page' ) );
	}

	/**
	 * @covers ::wp_admin_app_read_media_library
	 * @covers ::wp_admin_app_prepare_media_row
	 */
	public function test_the_library_has_the_views_the_filters_and_the_files() {
		$parent_id   = self::factory()->post->create( array( 'post_title' => 'A walk' ) );
		$attached_id = self::factory()->attachment->create_object(
			'2026/12/song.mp3',
			$parent_id,
			array(
				'post_mime_type' => 'audio/mpeg',
				'post_title'     => 'Song',
			)
		);
		add_filter(
			'media_row_actions',
			static function ( $actions ) {
				return $actions + array( 'credit' => '<a href="?credit=1">Credit</a>' );
			}
		);

		list( $media, $list, $body ) = $this->read_library();

		$this->assertSame( 'library', $media['kind'] );
		$this->assertNull( $media['item'] );
		$this->assertSame( array( 'All media (2)', 'Mine (2)', 'Unattached (1)' ), array_map( array( 'WP_Admin_App_Screen', 'get_text' ), iterator_to_array( $body->querySelectorAll( '.subsubsub a' ) ) ) );
		$filters = array_column( $list['filters'], null, 'name' );
		$this->assertSame( 'Type', $filters['post_mime_type']['label'] );
		$this->assertSame( 'Date', $filters['m']['label'] );
		$this->assertCount( 1, $filters['m']['elements'] );
		$this->assertContains( 'audio', array_column( $filters['post_mime_type']['elements'], 'value' ) );

		$rows = array_column( $list['rows'], null, 'id' );
		$row  = $rows[ $this->image_id ];
		$this->assertSame( array( 'Old town', 'old-town.jpg' ), array( $row['title'], $row['detail'] ) );
		$this->assertSame( array( 'image', '640 × 480 px', '2 KB' ), array( $row['file']['type'], $row['file']['dimensions'], $row['file']['size'] ) );
		$this->assertArrayHasKey( 'attach', $row['actions'] );
		$this->assertArrayNotHasKey( 'detach', $row['actions'] );
		$this->assertSame( '?credit=1', $row['actions']['credit']['href'] );
		$this->assertStringContainsString( '>Credit</a>', $row['actions']['credit']['html'], 'The app clicks a copy of it.' );
		$this->assertSame( '', $row['actions']['delete']['html'], 'The app only needs its address.' );
		$this->assertObjectNotHasProperty( 'title', $row['cells'] );

		$row = $rows[ $attached_id ];
		$this->assertArrayHasKey( 'detach', $row['actions'] );
		$this->assertStringContainsString( 'A walk', $row['cells']->parent );
		$this->assertStringNotContainsString( 'Detach', $row['cells']->parent );
	}

	/**
	 * @covers ::wp_admin_app_read_media_library
	 */
	public function test_the_details_show_for_a_file_or_when_the_user_wants_them() {
		$this->assertFalse( $this->read_library()[0]['hasDetails'] );

		$GLOBALS['_updated_user_settings'] = array( 'mediadetails' => 'show' );
		$this->assertTrue( $this->read_library()[0]['hasDetails'] );

		$_GET['item'] = (string) $this->image_id;
		$media        = $this->read_library()[0];
		$this->assertTrue( $media['hasDetails'] );
		$this->assertSame( 'Old town', $media['item']['title'] );
	}

	/**
	 * @covers ::wp_admin_app_count_media
	 */
	public function test_the_numbers_of_files_are_of_now() {
		$expected = array(
			'all'      => 1,
			'mine'     => 1,
			'detached' => 1,
			'trash'    => 0,
		);
		$this->assertSame( $expected, wp_admin_app_count_media() );

		$queries = get_num_queries();
		wp_admin_app_count_media();
		$this->assertSame( $queries, get_num_queries() );

		wp_trash_post( $this->image_id );
		$this->assertSame( array_replace( array_fill_keys( array_keys( $expected ), 0 ), array( 'trash' => 1 ) ), wp_admin_app_count_media() );
	}

	/**
	 * @covers ::wp_admin_app_read_media_library
	 */
	public function test_only_files_open_in_the_library() {
		$_GET['item'] = (string) self::factory()->post->create();
		$this->assertNull( $this->read_library()[0]['item'] );
	}

	/**
	 * @covers ::wp_admin_app_get_file
	 */
	public function test_a_file_has_no_nonce_for_users_who_can_not_edit_it() {
		$file = wp_admin_app_get_file( get_post( $this->image_id ) );
		$this->assertNotSame( '', $file['nonce'] );
		$this->assertStringEndsWith( "post.php?post={$this->image_id}&action=edit&post_type=attachment", $file['editUrl'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$file = wp_admin_app_get_file( get_post( $this->image_id ) );
		$this->assertSame( array( '', '' ), array( $file['nonce'], $file['editUrl'] ) );

		$rows = array_column( $this->read_library()[1]['rows'], 'href', 'id' );
		$this->assertSame( "upload.php?item={$this->image_id}", $rows[ $this->image_id ], 'Its details open anyway.' );
	}

	/**
	 * @covers ::wp_admin_app_get_image_editor
	 */
	public function test_only_images_that_the_server_can_change_have_an_editor() {
		$editor = wp_admin_app_get_file( get_post( $this->image_id ) )['imageEditor'];
		$this->assertSame( 1, wp_verify_nonce( $editor['nonce'], "image_editor-{$this->image_id}" ) );
		$this->assertFalse( $editor['canRestore'] );

		$backups = array( 'full-orig' => array( 'file' => 'old-town.jpg' ) );
		update_post_meta( $this->image_id, '_wp_attachment_backup_sizes', $backups );
		$this->assertFalse( wp_admin_app_get_file( get_post( $this->image_id ) )['imageEditor']['canRestore'], 'It is the original.' );
		update_attached_file( $this->image_id, '2026/12/old-town-e1.jpg' );
		$this->assertTrue( wp_admin_app_get_file( get_post( $this->image_id ) )['imageEditor']['canRestore'] );

		$vector = self::factory()->attachment->create_object( 'a.svg', 0, array( 'post_mime_type' => 'image/svg+xml' ) );
		$this->assertNull( wp_admin_app_get_file( get_post( $vector ) )['imageEditor'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertNull( wp_admin_app_get_file( get_post( $this->image_id ) )['imageEditor'] );
	}

	/**
	 * @covers ::wp_admin_app_prepare_media_library
	 */
	public function test_the_address_can_open_the_image_editor() {
		update_user_option( get_current_user_id(), 'media_library_mode', 'grid' );
		$_GET['mode']     = 'edit';
		$_REQUEST['mode'] = 'edit';
		$this->assertSame( 'grid', $this->read_library()[0]['mode'] );
		$this->assertSame( 'edit', wp_admin_app_get_args()->mode );
		$this->assertArrayNotHasKey( 'mode', $_REQUEST );
	}

	/**
	 * Finding the image takes longer than the rest of the row, and nobody sees the table.
	 *
	 * @covers ::wp_admin_app_use_list_table
	 */
	public function test_the_table_has_no_images_of_its_own() {
		list( , $list, $body ) = $this->read_library();
		$this->assertNull( $body->querySelector( '.media-icon img' ) );

		$file = array_column( $list['rows'], 'file', 'id' )[ $this->image_id ];
		$this->assertSame( wp_admin_app_get_file( get_post( $this->image_id ) ), $file );
	}

	/**
	 * In the grid, table cells and detail-only file properties are omitted until a file is opened.
	 *
	 * @covers WP_Admin_App_Media_List_Table::single_row_columns
	 * @covers WP_Admin_App_Media_List_Table::get_app_row
	 * @covers ::wp_admin_app_get_file_summary
	 */
	public function test_grid_skips_cells_and_file_details_until_opened() {
		$parent_id   = self::factory()->post->create( array( 'post_title' => 'A walk' ) );
		$attached_id = self::factory()->attachment->create_object(
			'2026/12/song.mp3',
			$parent_id,
			array(
				'post_mime_type' => 'audio/mpeg',
				'post_title'     => 'Song',
			)
		);
		add_filter(
			'media_row_actions',
			static function ( $actions ) {
				return $actions + array( 'credit' => '<a href="?credit=1">Credit</a>' );
			}
		);

		$_GET['mode'] = 'grid';
		wp_admin_app_prepare_media_library();
		$GLOBALS['mode']    = 'list';
		$table              = _get_list_table( 'WP_Media_List_Table', array( 'screen' => 'upload' ) );
		$table->prints_rows = false;
		$table->prepare_items();
		$body = $this->parse( '<form id="posts-filter" method="get">' . get_echo( array( $table, 'views' ) ) . get_echo( array( $table, 'display' ) ) . '</form>' );
		wp_admin_app_read_media( 'upload.php', $body );
		$list = wp_admin_app_read_list( 'upload.php', $body, false, $table );

		$rows = array_column( $list['rows'], null, 'id' );
		$row  = $rows[ $this->image_id ];
		$this->assertSame( array(), (array) $row['cells'], 'The grid renders no table cells.' );
		$this->assertArrayHasKey( 'attach', $row['actions'] );
		$this->assertSame( '?credit=1', $row['actions']['credit']['href'] );
		$this->assertSame( array( 640, 480 ), $row['file']['previewSize'] );
		$this->assertArrayNotHasKey( 'nonce', $row['file'] );
		$this->assertArrayNotHasKey( 'imageEditor', $row['file'] );
		$this->assertArrayNotHasKey( 'size', $row['file'] );

		$attached = $rows[ $attached_id ];
		$this->assertSame( array(), (array) $attached['cells'] );
		$this->assertArrayHasKey( 'detach', $attached['actions'] );

		// In table mode, cells and full file details stay present.
		$_GET['mode'] = 'list';
		wp_admin_app_prepare_media_library();
		$table              = _get_list_table( 'WP_Media_List_Table', array( 'screen' => 'upload' ) );
		$table->prints_rows = false;
		$table->prepare_items();
		$body = $this->parse( '<form id="posts-filter" method="get">' . get_echo( array( $table, 'views' ) ) . get_echo( array( $table, 'display' ) ) . '</form>' );
		wp_admin_app_read_media( 'upload.php', $body );
		$list = wp_admin_app_read_list( 'upload.php', $body, false, $table );

		$list_rows = array_column( $list['rows'], null, 'id' );
		$this->assertStringContainsString( 'A walk', $list_rows[ $attached_id ]['cells']->parent );
		$this->assertArrayHasKey( 'nonce', $list_rows[ $this->image_id ]['file'] );
	}

	/**
	 * @covers ::wp_ajax_admin_app_get_file
	 */
	public function test_get_file_endpoint_returns_full_details_and_checks_permissions() {
		$private_post = self::factory()->post->create( array( 'post_status' => 'private' ) );
		$private_file = self::factory()->attachment->create_object(
			'2026/12/secret.jpg',
			$private_post,
			array(
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'Secret',
			)
		);

		$call = static function ( $id ) {
			$_REQUEST['id'] = (string) $id;
			$die_handler    = static function () {
				throw new Exception( 'wp_die' );
			};
			add_filter( 'wp_doing_ajax', '__return_true' );
			add_filter( 'wp_die_ajax_handler', static fn() => $die_handler );
			ob_start();
			try {
				wp_ajax_admin_app_get_file();
			} catch ( Exception $e ) {
				unset( $e );
			}
			$json = json_decode( ob_get_clean(), true );
			remove_all_filters( 'wp_doing_ajax' );
			remove_all_filters( 'wp_die_ajax_handler' );
			return $json;
		};

		$ok = $call( $this->image_id );
		$this->assertTrue( $ok['success'] );
		$this->assertSame( wp_admin_app_get_file( get_post( $this->image_id ) ), $ok['data'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$denied = $call( $private_file );
		$this->assertFalse( $denied['success'] );
	}

	/**
	 * @covers ::wp_admin_app_use_list_table
	 */
	public function test_a_plugin_can_choose_the_table() {
		$this->assertSame( 'WP_Admin_App_Media_List_Table', wp_admin_app_use_list_table( 'WP_Media_List_Table' ) );
		$this->assertSame( 'Tea_Media_List_Table', wp_admin_app_use_list_table( 'Tea_Media_List_Table' ) );
	}

	/**
	 * @covers ::wp_admin_app_filter_attachment_link
	 */
	public function test_only_links_to_files_in_the_admin_have_the_post_type() {
		$this->assertStringEndsWith( '&amp;post_type=attachment', get_edit_post_link( $this->image_id ) );
		$this->assertStringNotContainsString( 'post_type', get_edit_post_link( self::factory()->post->create() ) );

		set_current_screen( 'front' );
		$this->assertStringNotContainsString( 'post_type', get_edit_post_link( $this->image_id ) );
	}

	/**
	 * @covers ::wp_admin_app_get_upload_settings
	 */
	public function test_users_who_can_not_upload_get_no_settings() {
		$settings = wp_admin_app_get_upload_settings();
		$this->assertSame( 'upload-attachment', $settings['params']->action );
		$this->assertSame( 1, wp_verify_nonce( $settings['params']->_wpnonce, 'media-form' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$this->assertNull( wp_admin_app_get_upload_settings() );
	}

	/**
	 * @covers ::wp_admin_app_read_upload_form
	 */
	public function test_the_upload_screen_keeps_what_plugins_print() {
		require_once ABSPATH . 'wp-admin/includes/media.php';
		add_filter(
			'upload_post_params',
			static function ( $params ) {
				return $params + array( 'folder' => 'travel' );
			}
		);
		$print = static fn() => '<div class="wrap"><h1>Upload Media</h1><form id="file-form" class="media-upload-form">' . get_echo( 'media_upload_form' ) . '</form></div>';

		$body  = $this->parse( $print() );
		$media = wp_admin_app_read_media( 'media-new.php', $body );
		$this->assertSame( 'travel', $media['upload']['params']->folder );
		$this->assertNull( $body->querySelector( '.wrap' ), 'Nothing is left of the classic screen.' );

		add_action(
			'post-upload-ui',
			static function () {
				echo '<p>Max. 20 files a day.</p>';
			}
		);
		$body = $this->parse( $print() );
		wp_admin_app_read_media( 'media-new.php', $body );
		$this->assertSame( 'Max. 20 files a day.', trim( WP_Admin_App_Screen::get_text( $body->querySelector( '#file-form' ) ) ) );
	}

	/**
	 * @covers ::wp_admin_app_read_file_form
	 * @covers ::wp_admin_app_remove_file_controls
	 */
	public function test_the_form_of_a_file_sends_the_same_fields() {
		$GLOBALS['post'] = get_post( $this->image_id );
		$body            = $this->parse(
			'<form id="post" action="post.php" method="post">
				<input type="hidden" name="action" value="editpost">
				<div id="titlewrap"><input type="text" name="post_title" id="title" value="Tea &amp;amp; milk"></div>
				<textarea name="excerpt" id="attachment_caption">Near the river</textarea>
				<div id="submitdiv" class="postbox"><h2 class="hndle">Save</h2><div class="inside">
					<div class="misc-pub-section">Uploaded by: <a href="user-edit.php?user_id=1"><strong>ada</strong></a></div>
					<div id="major-publishing-actions"><a class="submitdelete" href="post.php?action=delete">Delete permanently</a><input type="submit" value="Update"></div>
				</div></div>
				<div id="commentstatusdiv" class="postbox"><h2 class="hndle">Discussion</h2><div class="inside">
					<input name="advanced_view" type="hidden" value="1">
					<label><input name="comment_status" type="checkbox" id="comment_status" value="open" checked> Allow comments</label>
					<label><input name="ping_status" type="checkbox" id="ping_status" value="open"> Allow pingbacks</label>
				</div></div>
				<div id="license" class="postbox"><h2 class="hndle">License</h2><div class="inside"><input name="license" value="CC BY"></div></div>
			</form>'
		);

		$media = wp_admin_app_read_media( 'post.php', $body );

		$this->assertSame(
			array(
				'post_title'     => 'Tea &amp; milk',
				'excerpt'        => 'Near the river',
				'comment_status' => 'open',
				'ping_status'    => '',
			),
			array_column( $media['fields'], 'value', 'id' )
		);
		foreach ( $media['fields'] as $field ) {
			$input = $body->querySelector( "[name=\"{$field['id']}\"]" );
			$this->assertSame( 'hidden', $input->getAttribute( 'type' ) );
			$this->assertSame( $field['value'], $input->getAttribute( 'value' ) );
			$this->assertSame( 'ping_status' === $field['id'], $input->hasAttribute( 'disabled' ), 'A checkbox that is off sends nothing.' );
		}
		$this->assertNotNull( $body->querySelector( '[name="advanced_view"]' ) );

		$this->assertSame( array( 'Uploaded by', 'ada', 'user-edit.php?user_id=1' ), array_values( $media['facts'][0] ) );
		$this->assertSame( 'post.php?action=delete', $media['delete']['url'] );
		$this->assertTrue( $media['hasMore'] );
		$this->assertNotNull( $body->querySelector( '#license input' ) );
		$this->assertNull( $body->querySelector( '#submitdiv, #commentstatusdiv' ) );
	}

	/**
	 * @covers ::wp_admin_app_read_file_form
	 */
	public function test_the_form_of_another_post_is_not_one_for_files() {
		$GLOBALS['post'] = get_post( self::factory()->post->create() );

		$this->assertNull( wp_admin_app_read_media( 'post.php', $this->parse( '<form id="post"><input id="title" name="post_title"></form>' ) ) );
	}
}
