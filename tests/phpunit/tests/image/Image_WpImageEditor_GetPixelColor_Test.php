<?php

/**
 * Tests for the get_pixel_color() method of the image editors.
 *
 * @group image
 * @group media
 *
 * @covers WP_Image_Editor_GD::get_pixel_color
 * @covers WP_Image_Editor_Imagick::get_pixel_color
 */
class Image_WpImageEditor_GetPixelColor_Test extends WP_UnitTestCase {

	public static function set_up_before_class() {
		parent::set_up_before_class();

		require_once ABSPATH . WPINC . '/class-wp-image-editor.php';
		require_once ABSPATH . WPINC . '/class-wp-image-editor-gd.php';
		require_once ABSPATH . WPINC . '/class-wp-image-editor-imagick.php';
	}

	/**
	 * Returns an editor with an image.
	 *
	 * @param string $class_name The class of the editor.
	 * @param string $image      The file name of the image.
	 * @return WP_Image_Editor The editor.
	 */
	private function get_editor( $class_name, $image ) {
		if ( ! $class_name::test() || ! $class_name::supports_mime_type( 'image/png' ) ) {
			$this->markTestSkipped( "$class_name is not available." );
		}

		$editor = new $class_name( DIR_TESTDATA . "/images/$image" );
		$this->assertNotWPError( $editor->load(), 'The image should load.' );

		return $editor;
	}

	/**
	 * @dataProvider data_editors
	 *
	 * @param string $class_name The class of the editor.
	 */
	public function test_returns_the_color( $class_name ) {
		$editor = $this->get_editor( $class_name, 'one-blue-pixel-100x100.png' );

		$this->assertEquals(
			array(
				'red'   => 0,
				'green' => 0,
				'blue'  => 255,
				'alpha' => 1,
			),
			$editor->get_pixel_color( 0, 0 ),
			'The first pixel should be blue.'
		);
		$this->assertEquals(
			array(
				'red'   => 255,
				'green' => 255,
				'blue'  => 255,
				'alpha' => 1,
			),
			$editor->get_pixel_color( 99, 99 ),
			'The last pixel should be white.'
		);
	}

	/**
	 * @dataProvider data_editors
	 *
	 * @param string $class_name The class of the editor.
	 */
	public function test_returns_the_transparency( $class_name ) {
		$editor = $this->get_editor( $class_name, 'transparent.png' );

		$this->assertEquals( 0, $editor->get_pixel_color( 0, 0 )['alpha'] );
	}

	/**
	 * @dataProvider data_editors
	 *
	 * @param string $class_name The class of the editor.
	 */
	public function test_returns_the_average_color_of_a_resized_image( $class_name ) {
		$editor = $this->get_editor( $class_name, 'canola.jpg' );
		$editor->resize( 1, 1, true );
		$color = $editor->get_pixel_color( 0, 0 );

		// A yellow field under a blue sky.
		$this->assertGreaterThan( $color['blue'], $color['red'] );
		$this->assertGreaterThan( $color['blue'], $color['green'] );
	}

	/**
	 * @dataProvider data_editors
	 *
	 * @param string $class_name The class of the editor.
	 */
	public function test_returns_an_error_outside_the_image( $class_name ) {
		$editor = $this->get_editor( $class_name, 'one-blue-pixel-100x100.png' );

		$this->assertWPError( $editor->get_pixel_color( 100, 0 ) );
		$this->assertWPError( $editor->get_pixel_color( 0, -1 ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function data_editors() {
		return self::text_array_to_dataprovider( array( WP_Image_Editor_GD::class, WP_Image_Editor_Imagick::class ) );
	}
}
