<?php
/**
 * Tests the `sizes` attribute of images in blocks.
 *
 * @group blocks
 * @group media
 *
 * @covers ::_wp_set_block_image_sizes
 * @covers WP_Block_Width
 */
class Blocks_ImageSizes_Test extends WP_UnitTestCase {

	/**
	 * An attachment of 3000 x 2000 pixels.
	 *
	 * @var int
	 */
	private static $attachment_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$attachment_id = $factory->attachment->create_object(
			array(
				'file'           => 'photo.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);
		$sizes               = array();
		foreach ( array(
			'medium'    => 300,
			'large'     => 1024,
			'2048x2048' => 2048,
		) as $name => $width ) {
			$height         = (int) round( $width / 1.5 );
			$sizes[ $name ] = array(
				'file'      => "photo-{$width}x{$height}.jpg",
				'width'     => $width,
				'height'    => $height,
				'mime-type' => 'image/jpeg',
			);
		}
		wp_update_attachment_metadata(
			self::$attachment_id,
			array(
				'file'   => 'photo.jpg',
				'width'  => 3000,
				'height' => 2000,
				'sizes'  => $sizes,
			)
		);
	}

	/**
	 * Uses a block theme with a content width of 600 and a wide width of 1200 pixels.
	 */
	public function set_up() {
		parent::set_up();
		switch_theme( 'block-theme' );
		add_filter(
			'wp_theme_json_data_theme',
			static function ( $theme_json ) {
				return $theme_json->update_with(
					array(
						'version'  => 3,
						'settings' => array(
							'layout' => array(
								'contentSize' => '600px',
								'wideSize'    => '75rem',
							),
						),
					)
				);
			}
		);
		wp_clean_theme_json_cache();
	}

	public function tear_down() {
		wp_clean_theme_json_cache();
		parent::tear_down();
	}

	/**
	 * @dataProvider data_blocks
	 *
	 * @param string $markup   Block markup. IMAGE is an image of the size "large".
	 * @param string $expected The expected `sizes`.
	 */
	public function test_sizes_follow_the_layout( $markup, $expected ) {
		$this->assertSame( $expected, $this->get_sizes( self::constrained( $markup ) ) );
	}

	public static function data_blocks() {
		$column = '<!-- wp:column --><div class="wp-block-column">IMAGE</div><!-- /wp:column -->';
		return array(
			'content width'                 => array( 'IMAGE', 'min(100vw, 600px)' ),
			'smaller file than the content' => array( self::image( array(), 'photo-300x200.jpg' ), 'min(100vw, 300px)' ),
			'wide, larger than its file'    => array( self::image( array( 'align' => 'wide' ) ), 'min(100vw, 1200px)' ),
			'full'                          => array( self::image( array( 'align' => 'full' ) ), '100vw' ),
			'resized'                       => array( self::image( array( 'width' => '200px' ) ), 'min(100vw, 200px)' ),
			'cropped to a square'           => array(
				self::image(
					array(
						'aspectRatio' => '1',
						'scale'       => 'cover',
					)
				),
				'min(149.93vw, 900px)',
			),
			'two columns'                   => array(
				'<!-- wp:columns --><div class="wp-block-columns">' . $column . $column . '</div><!-- /wp:columns -->',
				'(max-width: 781px) min(100vw, 600px), min(50vw, 300px)',
			),
			'column next to one with 75%'   => array(
				'<!-- wp:columns --><div class="wp-block-columns">' . $column .
				'<!-- wp:column {"width":"75%"} --><div class="wp-block-column"></div><!-- /wp:column --></div><!-- /wp:columns -->',
				'(max-width: 781px) min(100vw, 600px), min(25vw, 150px)',
			),
			'grid of four'                  => array(
				'<!-- wp:group {"align":"wide","layout":{"type":"grid","columnCount":4}} --><div>IMAGE</div><!-- /wp:group -->',
				'(max-width: 781px) min(100vw, 1024px), min(25vw, 300px)',
			),
			'grid that differs on phones'   => array(
				'<!-- wp:group {"align":"wide","layout":{"type":"grid","columnCount":4},"style":{"@mobile":{"layout":{"columnCount":1}}}} --><div>IMAGE</div><!-- /wp:group -->',
				'min(100vw, 1024px)',
			),
			'own content width'             => array(
				'<!-- wp:group {"layout":{"type":"constrained","contentSize":"400px"}} --><div>IMAGE</div><!-- /wp:group -->',
				'min(100vw, 400px)',
			),
			'cover'                         => array(
				self::cover( array( 'align' => 'full' ) ),
				'max(100vw, 645px)',
			),
			'cover as high as the viewport' => array(
				self::cover(
					array(
						'align'         => 'full',
						'minHeight'     => 100,
						'minHeightUnit' => 'vh',
					)
				),
				'max(100vw, 150vh)',
			),
		);
	}

	public function test_content_follows_the_layout_of_the_template() {
		$post = self::factory()->post->create_and_get( array( 'post_content' => self::fill( self::image( array( 'align' => 'wide' ) ) ) ) );
		$this->go_to( get_permalink( $post ) );
		the_post();

		$this->assertSame(
			'min(100vw, 1200px)',
			$this->get_sizes( '<!-- wp:post-content {"align":"full","layout":{"type":"constrained"}} /-->' )
		);
		$this->assertNull( WP_Block_Width::$current );
	}

	public function test_featured_images_in_a_query_follow_its_grid() {
		$post_id = self::factory()->post->create();
		set_post_thumbnail( $post_id, self::$attachment_id );

		// The image loads lazily, so core has already added "auto".
		$this->assertSame(
			'auto, (max-width: 781px) min(100vw, 600px), min(50vw, 300px)',
			$this->get_sizes(
				self::constrained( '<!-- wp:query {"query":{"postType":"post","perPage":1,"inherit":false}} --><div class="wp-block-query"><!-- wp:post-template {"layout":{"type":"grid","columnCount":2}} --><!-- wp:post-featured-image /--><!-- /wp:post-template --></div><!-- /wp:query -->' )
			)
		);
	}

	public function test_the_filter_still_applies() {
		add_filter(
			'wp_calculate_image_sizes',
			static function () {
				return '50vw';
			}
		);

		$this->assertSame( '50vw', $this->get_sizes( self::image() ) );
	}

	public function test_other_values_are_kept() {
		$markup = str_replace( '<img ', '<img sizes="10vw" ', self::image() );

		$this->assertSame( '10vw', $this->get_sizes( $markup ) );
	}

	public function test_classic_themes_do_not_change() {
		switch_theme( 'default' );

		$this->assertNull( $this->get_sizes( self::image() ) );
	}

	/**
	 * Renders blocks and returns the `sizes` of the first image.
	 *
	 * @param string $markup Block markup.
	 * @return string|null The attribute.
	 */
	private function get_sizes( $markup ) {
		$processor = new WP_HTML_Tag_Processor( do_blocks( self::fill( $markup ) ) );
		$this->assertTrue( $processor->next_tag( 'IMG' ), 'The markup has an image.' );
		return $processor->get_attribute( 'sizes' );
	}

	private static function constrained( $markup ) {
		return '<!-- wp:group {"align":"full","layout":{"type":"constrained"}} --><div class="wp-block-group alignfull">' . $markup . '</div><!-- /wp:group -->';
	}

	private static function image( $attributes = array(), $file = 'photo-1024x683.jpg' ) {
		$attributes['id'] = 'ID';
		return '<!-- wp:image ' . wp_json_encode( $attributes ) . ' --><figure class="wp-block-image"><img src="UPLOADS/' . $file . '" alt="" class="wp-image-ID"/></figure><!-- /wp:image -->';
	}

	private static function cover( $attributes ) {
		$attributes['id'] = 'ID';
		return '<!-- wp:cover ' . wp_json_encode( $attributes ) . ' --><div class="wp-block-cover"><img class="wp-block-cover__image-background wp-image-ID" alt="" src="UPLOADS/photo.jpg"/><div class="wp-block-cover__inner-container"></div></div><!-- /wp:cover -->';
	}

	/**
	 * Data providers run before the attachment exists, so its values are added later.
	 *
	 * @param string $markup Block markup.
	 * @return string The markup with the attachment.
	 */
	private static function fill( $markup ) {
		return strtr(
			str_replace( 'IMAGE', self::image(), $markup ),
			array(
				'"ID"'        => (string) self::$attachment_id,
				'wp-image-ID' => 'wp-image-' . self::$attachment_id,
				'UPLOADS'     => wp_get_upload_dir()['baseurl'],
			)
		);
	}

	/**
	 * A gallery with 50 images once needed 50 queries.
	 *
	 * @covers ::_wp_prime_posts_of_blocks
	 *
	 * @dataProvider data_places_of_images
	 *
	 * @param bool $in_patterns Whether each image is in a synced pattern of its own.
	 */
	public function test_more_images_do_not_need_more_queries( $in_patterns ) {
		$get_queries = function ( $count ) use ( $in_patterns ) {
			$content = '';
			$ids     = array();
			for ( $i = 0; $i < $count; $i++ ) {
				$id       = self::factory()->attachment->create_object( array( 'file' => "photo-$i.jpg" ) );
				$image    = str_replace( 'wp-image-' . self::$attachment_id, "wp-image-$id", self::fill( self::image( array( 'id' => $id ) ) ) );
				$ids[]    = $id;
				$ref      = $in_patterns ? self::factory()->post->create(
					array(
						'post_type'    => 'wp_block',
						'post_content' => $image,
					)
				) : 0;
				$ids[]    = $ref;
				$content .= $in_patterns ? '<!-- wp:block {"ref":' . $ref . '} /-->' : $image;
				wp_update_attachment_metadata( $id, wp_get_attachment_metadata( self::$attachment_id ) );
			}
			array_map( 'clean_post_cache', array_filter( $ids ) );

			$before = get_num_queries();
			$html   = apply_filters( 'the_content', $content );
			$this->assertSame( $count, substr_count( $html, '<img' ) );
			return get_num_queries() - $before;
		};

		$get_queries( 2 );
		$this->assertSame( $get_queries( 2 ), $get_queries( 6 ) );
	}

	public static function data_places_of_images() {
		return array(
			'in the content'     => array( false ),
			'in synced patterns' => array( true ),
		);
	}
}
