<?php
/**
 * Tests for what the forms of the admin app get from the server.
 *
 * @package WordPress
 * @subpackage Administration
 *
 * @group admin
 * @group admin-app
 */
class Tests_Admin_WpAdminAppForm extends WP_UnitTestCase {

	public static function wpSetUpBeforeClass() {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
	}

	public function tear_down() {
		unset( $GLOBALS['wp_scripts'], $GLOBALS['wp_styles'] );
		parent::tear_down();
	}

	/**
	 * Returns the prepared configuration of the control of one field.
	 *
	 * @param array|string $edit  The control.
	 * @param mixed        $value The value.
	 * @return array|string The control.
	 */
	private function prepare( $edit, $value ) {
		$field = array(
			'id'   => 'meta.it',
			'Edit' => $edit,
		);
		return wp_admin_app_prepare_form_fields( array( $field ), array( 'meta' => array( 'it' => $value ) ) )[0]['Edit'];
	}

	/**
	 * @covers ::wp_admin_app_prepare_form_fields
	 * @covers ::wp_admin_app_get_control_items
	 */
	public function test_media_has_previews_and_names() {
		$image_id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$file_id  = self::factory()->attachment->create(
			array(
				'file'           => 'contract.pdf',
				'post_mime_type' => 'application/pdf',
				'post_title'     => 'Terms &amp; conditions',
			)
		);
		update_post_meta( $image_id, '_wp_attachment_image_alt', 'A field' );

		$image = $this->prepare( 'image', $image_id );
		$this->assertSame( 'image', $image['control'] );
		$item = $image['items']->{$image_id};
		$this->assertSame( array( 'canola.jpg', 'A field' ), array( $item['label'], $item['alt'] ) );
		$this->assertStringContainsString( 'canola-300x', $item['image'], 'A smaller size is enough.' );

		$file = $this->prepare( 'file', $file_id );
		$this->assertSame( array( 'label' => 'Terms & conditions' ), $file['items']->{$file_id} );

		$gallery = $this->prepare( 'gallery', array( $file_id, $image_id, 0 ) );
		$this->assertCount( 2, (array) $gallery['items'] );

		wp_delete_attachment( $image_id, true );
	}

	/**
	 * @covers ::wp_admin_app_get_control_items
	 */
	public function test_relations_have_names() {
		$page_id = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Tea &amp; coffee',
			)
		);
		$term_id = self::factory()->category->create( array( 'name' => 'Drinks' ) );
		$user_id = self::factory()->user->create(
			array(
				'role'         => 'author',
				'display_name' => 'Ada',
			)
		);
		// The user can only see users with posts.
		self::factory()->post->create( array( 'post_author' => $user_id ) );
		foreach ( array(
			array( 'postType', 'page', $page_id, 'Tea & coffee' ),
			array( 'taxonomy', 'category', $term_id, 'Drinks' ),
			array( 'root', 'user', $user_id, 'Ada' ),
		) as list( $kind, $name, $id, $label ) ) {
			$control = array(
				'control' => 'relation',
				'kind'    => $kind,
				'name'    => $name,
			);
			$this->assertSame( array( $id => array( 'label' => $label ) ), (array) $this->prepare( $control, $id )['items'], $name );
		}

		$control['name'] = 'unknown';
		$this->assertSame( array(), (array) $this->prepare( $control, 5 )['items'] );
	}

	/**
	 * @covers ::wp_admin_app_get_control_items
	 */
	public function test_items_that_the_user_can_not_read_have_no_name() {
		$draft_id = self::factory()->post->create( array( 'post_status' => 'private' ) );
		$control  = array(
			'control' => 'relation',
			'kind'    => 'postType',
			'name'    => 'post',
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );

		$this->assertSame( array(), (array) $this->prepare( $control, $draft_id )['items'] );
	}

	/**
	 * @covers ::wp_admin_app_get_control_items
	 */
	public function test_more_items_than_one_request_returns() {
		$ids = self::factory()->post->create_many( 101 );

		$items = wp_admin_app_get_control_items(
			array(
				'control' => 'relation',
				'kind'    => 'postType',
				'name'    => 'post',
			),
			array( $ids )
		);
		$this->assertCount( 101, $items );
	}

	/**
	 * @covers ::wp_admin_app_prepare_form_field
	 */
	public function test_rich_text_has_only_what_the_control_knows() {
		$value = '<strong>Tea</strong> &amp; <a href="https://example.org" onclick="alert(1)">more</a><script>alert(2)</script><img src=x onerror=alert(3)>';
		$known = $this->prepare( 'richText', $value )['known'];

		$this->assertSame(
			array(
				array(
					'value' => $value,
					'html'  => '<strong>Tea</strong> &amp; <a>more</a>',
					'text'  => 'Tea & more',
				),
			),
			$known
		);
		$this->assertSame( array(), $this->prepare( 'richText', null )['known'] );
	}

	/**
	 * @covers ::wp_admin_app_prepare_form_field
	 */
	public function test_the_fields_of_objects_and_lists() {
		$first   = self::factory()->post->create( array( 'post_title' => 'First' ) );
		$second  = self::factory()->post->create( array( 'post_title' => 'Second' ) );
		$control = array(
			'control' => 'repeater',
			'fields'  => array(
				array(
					'id'   => 'post',
					'Edit' => array(
						'control' => 'relation',
						'kind'    => 'postType',
						'name'    => 'post',
					),
				),
				array( 'id' => 'note' ),
			),
		);

		$rows   = array( array( 'post' => $first ), array( 'note' => 'None' ), array( 'post' => $second ), 'broken' );
		$fields = $this->prepare( $control, $rows )['fields'];
		$this->assertEquals(
			array(
				$first  => array( 'label' => 'First' ),
				$second => array( 'label' => 'Second' ),
			),
			(array) $fields[0]['Edit']['items']
		);
		$this->assertSame( array( 'id' => 'note' ), $fields[1] );

		$control['control'] = 'group';
		$fields             = $this->prepare( $control, $rows[0] )['fields'];
		$this->assertSame( array( 'First' ), array_column( (array) $fields[0]['Edit']['items'], 'label' ) );
		$this->assertSame( array(), (array) $this->prepare( $control, null )['fields'][0]['Edit']['items'] );
	}

	/**
	 * @covers ::wp_admin_app_prepare_form_field
	 */
	public function test_other_controls_do_not_change() {
		$this->assertSame( 'textarea', $this->prepare( 'textarea', 'Tea' ) );
		$this->assertSame( array( array( 'id' => 'title' ) ), wp_admin_app_prepare_form_fields( array( array( 'id' => 'title' ) ), array() ) );
	}

	/**
	 * @covers ::wp_admin_app_get_control_assets
	 */
	public function test_control_assets() {
		$html = wp_admin_app_get_control_assets();
		foreach ( array( 'wp-editor-js', 'wp-format-library-js', 'media-editor-js', 'tmpl-attachment', 'wp-editor-css' ) as $id ) {
			$this->assertMatchesRegularExpression( "/ id=[\"']{$id}[\"']/", $html );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		wp_admin_app_register_form_functions();
		$this->assertWPError( wp_admin_app_call_function( 'forms/get-control-assets', array() ) );
	}
}
