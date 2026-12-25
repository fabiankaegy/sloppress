<?php
/**
 * Tests for other crops of an image for other sizes.
 *
 * @package WordPress
 * @subpackage Block Supports
 *
 * @group block-supports
 *
 * @covers ::_wp_render_image_states
 */
class Tests_Block_Supports_ImageStates extends WP_UnitTestCase {
	private static $image;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$image = $factory->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
	}

	public static function wpTearDownAfterClass() {
		wp_delete_attachment( self::$image, true );
	}

	public function set_up() {
		parent::set_up();
		add_filter( 'wp_theme_json_data_theme', array( $this, 'add_space' ) );
		wp_clean_theme_json_cache();
		WP_Style_Engine_CSS_Rules_Store::remove_all_stores();
	}

	public function tear_down() {
		remove_filter( 'wp_theme_json_data_theme', array( $this, 'add_space' ) );
		wp_clean_theme_json_cache();
		parent::tear_down();
	}

	public function add_space( $data ) {
		return $data->update_with(
			array(
				'version'  => WP_Theme_JSON::LATEST_SCHEMA,
				'settings' => array(
					'viewport' => array(
						'narrow' => array(
							'max'       => '480px',
							'container' => true,
						),
					),
				),
			)
		);
	}

	private function render( $block, $style, $html = null ) {
		$html ??= '<figure class="wp-block-image"><img src="' . wp_get_attachment_url( self::$image ) . '" alt="A > B" class="wp-image-' . self::$image . '"/></figure>';
		$html   = do_blocks(
			get_comment_delimited_block_content(
				$block,
				array(
					'id'    => self::$image,
					'style' => $style,
				),
				$html
			)
		);
		return array( $html, wp_style_engine_get_stylesheet_from_context( 'block-supports', array( 'prettify' => false ) ) );
	}

	public function test_another_crop_for_a_space() {
		list( $html, $css ) = $this->render(
			'core/image',
			array(
				'@narrow' => array(
					'focalPoint' => array(
						'x' => 0.2,
						'y' => 7,
					),
				),
			)
		);

		$this->assertMatchesRegularExpression( '/@container wp-space \(width <= 480px\)\{\.wp-crop-\w{8}\{object-position:20% 100% !important;\}\}/', $css );
		$this->assertMatchesRegularExpression( '/<img .*class="[^"]*wp-crop-/', $html );
	}

	public function test_only_the_background_of_a_cover_changes() {
		$url          = wp_get_attachment_url( self::$image );
		$cover        = '<div class="wp-block-cover"><img class="wp-block-cover__image-background" alt="" src="' . $url . '" data-object-fit="cover"/><div class="wp-block-cover__inner-container"><img src="' . $url . '" alt="Inside"/></div></div>';
		list( $html ) = $this->render(
			'core/cover',
			array(
				'@mobile' => array(
					'focalPoint' => array(
						'x' => 0.5,
						'y' => 0,
					),
				),
			),
			$cover
		);

		$this->assertSame( 1, substr_count( $html, 'wp-crop-' ) );
		$this->assertMatchesRegularExpression( '/wp-block-cover__image-background wp-crop-/', $html );
	}

	/**
	 * @dataProvider data_nothing_to_do
	 */
	public function test_leaves_other_images_alone( $style ) {
		list( $html, $css ) = $this->render( 'core/image', $style );
		$this->assertStringNotContainsString( 'object-position', $css );
	}

	public function data_nothing_to_do() {
		return array(
			'no sizes'        => array( array( 'border' => array( 'radius' => '1px' ) ) ),
			'an unknown size' => array(
				array(
					'@gone' => array(
						'focalPoint' => array(
							'x' => 0,
							'y' => 0,
						),
					),
				),
			),
			'a wrong type'    => array( array( '@mobile' => array( 'focalPoint' => array( 'x' => '}' ) ) ) ),
			'text for a size' => array( array( '@mobile' => 'text' ) ),
		);
	}
}
