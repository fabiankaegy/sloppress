<?php
/**
 * Tests for other images for other sizes.
 *
 * @package WordPress
 * @subpackage Block Supports
 *
 * @group block-supports
 *
 * @covers ::_wp_render_image_states
 * @covers WP_Block_Picture_Processor
 */
class Tests_Block_Supports_ImageStates extends WP_UnitTestCase {
	private static $image;
	private static $portrait;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$image    = $factory->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		self::$portrait = $factory->attachment->create_upload_object( DIR_TESTDATA . '/images/2004-07-22-DSC_0008.jpg' );
	}

	public static function wpTearDownAfterClass() {
		wp_delete_attachment( self::$image, true );
		wp_delete_attachment( self::$portrait, true );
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

	public function test_another_file_for_a_screen_size() {
		list( $html ) = $this->render( 'core/image', array( '@mobile' => array( 'image' => array( 'id' => self::$portrait ) ) ) );

		$this->assertMatchesRegularExpression( '~<figure[^>]*><picture style="display:contents"><source media="\(width &lt;= 480px\)" srcset="[^"]*DSC_0008[^"]*"[^>]* width="\d+" height="\d+"><img [^>]*alt="A > B"[^>]*></picture></figure>~', $html );
		$this->assertSame( 1, substr_count( $html, '<img' ) );
	}

	public function test_no_other_file_for_a_space() {
		list( $html, $css ) = $this->render(
			'core/image',
			array(
				'@narrow' => array(
					'image'      => array( 'id' => self::$portrait ),
					'focalPoint' => array(
						'x' => 0.2,
						'y' => 7,
					),
				),
			)
		);

		$this->assertStringNotContainsString( '<picture', $html );
		$this->assertMatchesRegularExpression( '/@container wp-space \(width <= 480px\)\{\.wp-crop-\w{8}\{object-position:20% 100% !important;\}\}/', $css );
		$this->assertMatchesRegularExpression( '/<img .*class="[^"]*wp-crop-/', $html );
	}

	public function test_only_the_background_of_a_cover_changes() {
		$url          = wp_get_attachment_url( self::$image );
		$cover        = '<div class="wp-block-cover"><img class="wp-block-cover__image-background" alt="" src="' . $url . '" data-object-fit="cover"/><div class="wp-block-cover__inner-container"><img src="' . $url . '" alt="Inside"/></div></div>';
		list( $html ) = $this->render( 'core/cover', array( '@mobile' => array( 'image' => array( 'id' => self::$portrait ) ) ), $cover );

		$this->assertSame( 1, substr_count( $html, '<picture' ) );
		$this->assertMatchesRegularExpression( '~<source [^>]*><img [^>]*wp-block-cover__image-background[^>]*></picture>~', $html );
	}

	public function test_a_featured_image_has_other_files_too() {
		$post = self::factory()->post->create_and_get();
		set_post_thumbnail( $post, self::$image );
		$block = new WP_Block(
			array(
				'blockName' => 'core/post-featured-image',
				'attrs'     => array( 'style' => array( '@mobile' => array( 'image' => array( 'id' => self::$portrait ) ) ) ),
			),
			array(
				'postId'   => $post->ID,
				'postType' => 'post',
			)
		);
		$this->assertStringContainsString( '<picture', $block->render() );
	}

	/**
	 * @dataProvider data_nothing_to_do
	 */
	public function test_leaves_other_images_alone( $style ) {
		list( $html, $css ) = $this->render( 'core/image', $style );
		$this->assertStringNotContainsString( '<picture', $html );
		$this->assertStringNotContainsString( 'object-position', $css );
	}

	public function data_nothing_to_do() {
		return array(
			'no sizes'         => array( array( 'border' => array( 'radius' => '1px' ) ) ),
			'an unknown size'  => array( array( '@gone' => array( 'image' => array( 'id' => 1 ) ) ) ),
			'an unknown image' => array( array( '@mobile' => array( 'image' => array( 'id' => 999999 ) ) ) ),
			'wrong types'      => array(
				array(
					'@mobile' => array(
						'image'      => 'x',
						'focalPoint' => array( 'x' => '}' ),
					),
				),
			),
			'text for a size'  => array( array( '@mobile' => 'text' ) ),
		);
	}
}
