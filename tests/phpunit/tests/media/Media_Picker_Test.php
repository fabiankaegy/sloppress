<?php
/**
 * Tests the media library in a dialog.
 *
 * @package WordPress
 * @subpackage Media
 *
 * @group media
 */
class Media_Picker_Test extends WP_UnitTestCase {

	private static string $script;

	public function set_up() {
		parent::set_up();
		$GLOBALS['wp_scripts']    = null;
		$GLOBALS['wp_meta_boxes'] = array();
		set_current_screen( 'post' );
		self::$script = WP_PLUGIN_DIR . '/media-picker-test.js';
	}

	public function tear_down() {
		if ( is_file( self::$script ) ) {
			unlink( self::$script );
		}
		$GLOBALS['wp_scripts']                  = null;
		$GLOBALS['wp_meta_boxes']               = array();
		$GLOBALS['_wp_media_frames_args']       = null;
		$GLOBALS['_wp_is_image_chooser_needed'] = null;
		parent::tear_down();
	}

	/**
	 * @dataProvider data_scripts
	 *
	 * @covers ::_wp_get_media_frames_usage
	 * @covers ::wp_use_media_picker
	 */
	public function test_finds_what_a_plugin_does_with_the_dialog( string $code, string $usage ) {
		file_put_contents( self::$script, $code );
		wp_enqueue_script( 'media-picker-test', plugins_url( 'media-picker-test.js' ), array( 'jquery' ), '1' );

		$this->assertSame( $usage, _wp_get_media_frames_usage() );
		$this->assertSame( 'extended' !== $usage, wp_use_media_picker() );
	}

	public function data_scripts() {
		return array(
			'nothing'       => array( 'jQuery( ".media" ).hide();', '' ),
			'opens it'      => array( 'const frame = wp.media( { multiple: true } );', 'used' ),
			'its own view'  => array( 'n=e.media.view.Button.extend({})', 'used' ),
			'the component' => array( 'const { MediaUpload } = wp.mediaUtils;', 'used' ),
			'adds a filter' => array( 'var b=wp.media.view.AttachmentsBrowser;wp.media.view.AttachmentsBrowser=b.extend({})', 'extended' ),
		);
	}

	/**
	 * @covers ::_wp_get_media_frames_usage
	 */
	public function test_finds_inline_scripts_tabs_and_meta_boxes() {
		wp_enqueue_script( 'jquery' );
		$this->assertSame( '', _wp_get_media_frames_usage() );

		wp_add_inline_script( 'jquery-core', 'wp.media.frame.open()' );
		$this->assertSame( 'used', _wp_get_media_frames_usage() );

		$GLOBALS['wp_scripts'] = null;
		add_meta_box( 'core', 'Core', '__return_null', 'post', 'normal', 'core', array( '__back_compat_meta_box' => true ) );
		$this->assertSame( '', _wp_get_media_frames_usage() );
		add_meta_box( 'plugin', 'Plugin', '__return_null', 'post' );
		$this->assertSame( 'used', _wp_get_media_frames_usage() );

		add_filter( 'media_upload_tabs', '__return_empty_array' );
		$this->assertSame( 'extended', _wp_get_media_frames_usage() );
	}

	/**
	 * @covers ::_wp_prepare_media_dialogs
	 */
	public function test_loads_the_files_from_before_only_when_a_page_needs_them() {
		update_option( 'image_default_link_type', 'file' );
		wp_enqueue_script( 'wp-media-utils' );
		wp_enqueue_media_when_used();
		$this->assertStringContainsString( 'MediaModal = true', get_echo( '_wp_prepare_media_dialogs' ) );
		$this->assertFalse( wp_script_is( 'media-editor', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'media-frames', 'enqueued' ) );
		$this->assertStringContainsString( '"link":"file"', wp_scripts()->get_inline_script_data( 'media-frames', 'before' ) );

		$GLOBALS['wp_scripts'] = null;
		unset( $GLOBALS['wp_actions']['wp_enqueue_media'] );
		add_filter( 'use_media_picker', '__return_false' );
		wp_enqueue_script( 'wp-media-utils' );
		$this->assertSame( '', get_echo( '_wp_prepare_media_dialogs' ) );
		$this->assertTrue( wp_script_is( 'media-editor', 'enqueued' ) );
	}

	/**
	 * @covers ::_wp_prepare_media_dialogs
	 */
	public function test_says_whether_a_plugin_adds_to_files() {
		wp_enqueue_script( 'wp-media-utils' );
		$this->assertStringNotContainsString( '_wpHasPreparedMedia', get_echo( '_wp_prepare_media_dialogs' ) );

		add_filter( 'wp_prepare_attachment_for_js', '__return_empty_array' );
		$this->assertStringContainsString( '_wpHasPreparedMedia = true', get_echo( '_wp_prepare_media_dialogs' ) );
	}

	/**
	 * Yoast SEO loads the scripts of the editor in the head.
	 *
	 * @covers ::_wp_prepare_media_dialogs
	 */
	public function test_has_the_new_dialog_when_its_script_is_in_the_head() {
		wp_enqueue_script( 'wp-media-utils' );
		get_echo( 'wp_print_head_scripts' );
		wp_scripts()->done[] = 'wp-media-utils';

		$this->assertStringContainsString( 'MediaModal = true', get_echo( '_wp_prepare_media_dialogs' ) );
	}

	/**
	 * @dataProvider data_dialogs_of_forms
	 *
	 * @covers ::wp_enqueue_image_chooser
	 * @covers ::_wp_prepare_media_dialogs
	 *
	 * @param string $code       The script of a plugin.
	 * @param bool   $has_new    Whether the form can load the new dialog.
	 * @param bool   $has_before Whether the page has the one from before.
	 */
	public function test_a_form_loads_the_new_dialog_later( string $code, bool $has_new, bool $has_before ) {
		unset( $GLOBALS['wp_actions']['wp_enqueue_media'] );
		file_put_contents( self::$script, $code );
		wp_enqueue_script( 'media-picker-test', plugins_url( 'media-picker-test.js' ), array(), md5( $code ) );
		wp_enqueue_image_chooser();
		get_echo( '_wp_prepare_media_dialogs' );

		$this->assertSame( $has_new, wp_script_is( 'media-frames', 'enqueued' ) );
		$this->assertSame( $has_before, wp_script_is( 'media-editor', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'wp-media-utils', 'enqueued' ) );
	}

	public function data_dialogs_of_forms() {
		return array(
			'nothing uses wp.media()'          => array( 'jQuery( ".media" ).hide();', true, false ),
			'a plugin opens the dialog'        => array( 'wp.media( {} ).open();', true, true ),
			'a plugin changes it for everyone' => array( 'wp.media.view.AttachmentsBrowser=b.extend({})', false, true ),
		);
	}

	/**
	 * @covers ::wp_is_media_picker_request
	 * @covers WP_REST_Attachments_Controller::check_list_permission
	 */
	public function test_people_who_can_upload_can_choose_the_files_of_others() {
		$file     = self::factory()->attachment->create( array( 'post_author' => 1 ) );
		$get_list = static function ( string $role, array $args ) use ( $file ): array {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$request = new WP_REST_Request( 'GET', '/wp/v2/media' );
			$request->set_query_params(
				$args + array(
					'context' => 'edit',
					'include' => $file,
				)
			);
			return rest_do_request( $request )->get_data();
		};

		$files = $get_list( 'author', array( 'media_picker' => 'true' ) );
		$this->assertSame( array( $file ), array_column( $files, 'id' ) );
		$this->assertSame( array( 'GET' ), $files[0]['_links']['self'][0]['targetHints']['allow'] );

		$this->assertSame( array(), $get_list( 'author', array() ) );
		$this->assertSame( array(), $get_list( 'contributor', array( 'media_picker' => 'true' ) ) );
	}

	/**
	 * @covers ::_wp_filter_media_picker_query
	 */
	public function test_plugins_decide_which_files_people_see() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$date  = '2026-01-01 10:00:00';
		$own   = array(
			self::factory()->attachment->create(
				array(
					'post_author' => get_current_user_id(),
					'post_date'   => $date,
				)
			),
			self::factory()->attachment->create(
				array(
					'post_author' => get_current_user_id(),
					'post_date'   => $date,
				)
			),
		);
		$other = self::factory()->attachment->create(
			array(
				'post_author' => 1,
				'post_date'   => $date,
			)
		);
		add_filter( 'ajax_query_attachments_args', static fn( $args ) => array( 'author' => get_current_user_id() ) + $args );

		$get_ids = static function ( array $args ): array {
			$request = new WP_REST_Request( 'GET', '/wp/v2/media' );
			$request->set_query_params( $args );
			return array_column( rest_do_request( $request )->get_data(), 'id' );
		};
		// The newest first, also when they are from the same second.
		$this->assertSame( array_reverse( $own ), $get_ids( array( 'media_picker' => 'true' ) ) );
		$this->assertContains( $other, $get_ids( array() ) );
	}

	/**
	 * @covers ::_wp_get_plugin_script_path
	 */
	public function test_only_reads_files_of_plugins_and_themes() {
		file_put_contents( self::$script, '' );
		$this->assertSame( self::$script, _wp_get_plugin_script_path( plugins_url( 'media-picker-test.js?ver=1' ) ) );
		$this->assertNull( _wp_get_plugin_script_path( plugins_url( '../../wp-config.php' ) ) );
		$this->assertNull( _wp_get_plugin_script_path( '/wp-includes/js/jquery/jquery.js' ) );
		$this->assertNull( _wp_get_plugin_script_path( 'https://example.org/plugin.js' ) );
	}
}
