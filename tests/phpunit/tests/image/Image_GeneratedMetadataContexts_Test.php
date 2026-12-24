<?php

/**
 * Tests for when the metadata of an image is generated.
 *
 * @group image
 * @group media
 * @group upload
 */
class Image_GeneratedMetadataContexts_Test extends WP_UnitTestCase {

	/**
	 * The attachment under test.
	 *
	 * @var int
	 */
	private $attachment_id;

	public static function set_up_before_class() {
		parent::set_up_before_class();

		require_once ABSPATH . 'wp-admin/includes/image-edit.php';
	}

	public function set_up() {
		parent::set_up();

		$this->attachment_id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );

		// Records in the metadata when it is generated, like a plugin with data of its own.
		add_filter(
			'wp_generate_attachment_metadata',
			static function ( $metadata, $attachment_id, $context ) {
				$metadata['contexts'][] = $context;
				return $metadata;
			},
			10,
			3
		);
	}

	public function tear_down() {
		unset( $_REQUEST['history'], $_REQUEST['target'] );
		$this->remove_added_uploads();

		parent::tear_down();
	}

	/**
	 * @covers ::wp_update_image_subsizes
	 */
	public function test_an_update_without_missing_sizes_generates_the_metadata() {
		$this->assertSame( array(), wp_get_missing_image_subsizes( $this->attachment_id ), 'No size should be missing.' );
		$sizes = wp_get_attachment_metadata( $this->attachment_id )['sizes'];

		wp_update_image_subsizes( $this->attachment_id );

		$metadata = wp_get_attachment_metadata( $this->attachment_id );
		$this->assertSame( array( 'update' ), $metadata['contexts'], 'The filter should apply once.' );
		$this->assertSame( $sizes, $metadata['sizes'], 'The sizes should stay.' );
	}

	/**
	 * @covers ::wp_save_image
	 * @covers ::wp_restore_image
	 */
	public function test_an_edit_and_a_restore_generate_the_metadata() {
		$_REQUEST['target']  = 'all';
		$_REQUEST['history'] = wp_slash( '[{"r":90}]' );
		$original            = wp_get_attachment_metadata( $this->attachment_id );

		$result = wp_save_image( $this->attachment_id );
		$this->assertObjectNotHasProperty( 'error', $result, 'The edit should succeed.' );

		$edited = wp_get_attachment_metadata( $this->attachment_id );
		$this->assertSame( $original['width'], $edited['height'], 'The image should be rotated.' );
		$this->assertSame( array( 'edit' ), $edited['contexts'], 'The filter should apply to the edited image.' );

		$result = wp_restore_image( $this->attachment_id );
		$this->assertObjectNotHasProperty( 'error', $result, 'The restore should succeed.' );

		$restored = wp_get_attachment_metadata( $this->attachment_id );
		$this->assertSame( $original['file'], $restored['file'], 'The original should be back.' );
		$this->assertSame( array( 'edit', 'restore' ), $restored['contexts'], 'The filter should apply to the restored image.' );
	}
}
