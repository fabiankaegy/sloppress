<?php
/**
 * Tests for the crops of the featured image.
 *
 * @package WordPress
 * @subpackage Post
 *
 * @group post
 * @group thumbnail
 *
 * @covers ::wp_get_featured_image_crop
 * @covers ::_wp_render_featured_image_crops_for_sizes
 */
class Tests_Post_FeaturedImageCrops extends WP_UnitTestCase {
	private static $image;
	private static $other;
	private static $post;
	private static $author;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$image  = $factory->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		self::$other  = $factory->attachment->create_upload_object( DIR_TESTDATA . '/images/waffles.jpg' );
		self::$author = $factory->user->create( array( 'role' => 'author' ) );
		self::$post   = $factory->post->create();
	}

	public static function wpTearDownAfterClass() {
		wp_delete_attachment( self::$image, true );
		wp_delete_attachment( self::$other, true );
	}

	public function set_up() {
		parent::set_up();
		set_post_thumbnail( self::$post, self::$image );
		add_filter( 'wp_theme_json_data_theme', array( $this, 'add_crops' ) );
		wp_clean_theme_json_cache();
		WP_Style_Engine_CSS_Rules_Store::remove_all_stores();
	}

	public function tear_down() {
		remove_filter( 'wp_theme_json_data_theme', array( $this, 'add_crops' ) );
		wp_clean_theme_json_cache();
		parent::tear_down();
	}

	public function add_crops( $data ) {
		return $data->update_with(
			array(
				'version'  => WP_Theme_JSON::LATEST_SCHEMA,
				'settings' => array(
					'viewport'           => array(
						'narrow' => array(
							'max'       => '480px',
							'container' => true,
						),
					),
					'featuredImageCrops' => array(
						array(
							'slug'        => 'square',
							'name'        => 'Square cards',
							'aspectRatio' => '1',
						),
						array(
							'slug'        => 'tall',
							'name'        => 'Tall cards',
							'aspectRatio' => '3/4',
						),
						array(
							'slug'        => 'broken',
							'aspectRatio' => '1;color:red',
						),
					),
				),
			)
		);
	}

	private function store( array $value ) {
		update_post_meta( self::$post, WP_FEATURED_IMAGE_CROPS_KEY, array( 'image' => self::$image ) + $value );
	}

	private function render( array $attributes ) {
		$block = new WP_Block(
			array(
				'blockName'    => 'core/post-featured-image',
				'attrs'        => $attributes,
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			),
			array(
				'postId'   => self::$post,
				'postType' => 'post',
			)
		);
		return array( $block->render(), wp_style_engine_get_stylesheet_from_context( 'block-supports', array( 'prettify' => false ) ) );
	}

	public function test_only_valid_crops_of_the_theme() {
		$this->assertSame( array( 'square', 'tall' ), array_keys( wp_get_featured_image_crops() ) );
		$this->assertNull( wp_get_featured_image_crop( self::$post, 'unknown' ) );
	}

	public function test_what_is_empty_falls_back() {
		$get = static fn( $slug ) => array_values( array_slice( wp_get_featured_image_crop( self::$post, $slug ), 0, 2 ) );
		$this->assertSame( array( self::$image, '50% 50%' ), $get( 'square' ), 'Nothing chosen.' );

		$this->store(
			array(
				'focalPoint' => array(
					'x' => 0.2,
					'y' => 0.4,
				),
				'crops'      => array(
					'tall' => array(
						'focalPoint' => array(
							'x' => 1,
							'y' => 0,
						),
					),
				),
			)
		);
		$this->assertSame( array( self::$image, '20% 40%' ), $get( 'square' ), 'The one for all.' );
		$this->assertSame( array( self::$image, '100% 0%' ), $get( 'tall' ), 'Its own.' );
	}

	public function test_another_picture_and_its_focal_point() {
		$this->store(
			array(
				'focalPoint' => array(
					'x' => 0.2,
					'y' => 0.4,
				),
				'crops'      => array( 'square' => array( 'id' => self::$other ) ),
			)
		);
		$crop = wp_get_featured_image_crop( self::$post, 'square' );
		$this->assertSame( self::$other, $crop['id'] );
		$this->assertSame( '50% 50%', $crop['position'], 'The one for all is for the featured image.' );
		$this->assertSame( '20% 40%', wp_get_featured_image_crop( self::$post, 'square', self::$image )['position'] );
	}

	public function test_a_deleted_picture_falls_back() {
		$id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/waffles.jpg' );
		$this->store(
			array(
				'crops' => array(
					'square' => array(
						'id'         => $id,
						'focalPoint' => array(
							'x' => 1,
							'y' => 1,
						),
					),
				),
			)
		);
		wp_delete_attachment( $id, true );
		$crop = wp_get_featured_image_crop( self::$post, 'square' );
		$this->assertSame( self::$image, $crop['id'] );
		$this->assertSame( '50% 50%', $crop['position'] );
	}

	public function test_another_featured_image_starts_again() {
		$this->store(
			array(
				'focalPoint' => array(
					'x' => 0.2,
					'y' => 0.4,
				),
			)
		);
		set_post_thumbnail( self::$post, self::$other );
		$this->assertSame( '50% 50%', wp_get_featured_image_crop( self::$post, 'square' )['position'] );
	}

	public function test_classic_templates() {
		$this->store( array( 'crops' => array( 'square' => array( 'id' => self::$other ) ) ) );
		$html = get_the_post_thumbnail(
			self::$post,
			'large',
			array(
				'crop'  => 'square',
				'class' => 'card',
			)
		);
		$this->assertStringContainsString( 'waffles', $html );
		$this->assertStringContainsString( 'aspect-ratio:1;object-fit:cover', $html );
		$this->assertStringContainsString( 'class="card', $html );
		$this->assertStringNotContainsString( 'crop="', $html );
		$this->assertStringContainsString( 'canola', get_the_post_thumbnail( self::$post, 'large', array( 'crop' => 'unknown' ) ) );
		$this->assertSame( get_the_post_thumbnail( self::$post ), get_the_post_thumbnail( self::$post, 'post-thumbnail', 'crop=unknown' ) );
	}

	public function test_the_block() {
		$this->assertStringNotContainsString( 'object-position', $this->render( array() )[0] );
		list( $html ) = $this->render( array( 'crop' => 'tall' ) );
		$this->assertStringContainsString( 'aspect-ratio:3/4', $html );
		list( $html ) = $this->render(
			array(
				'crop'        => 'tall',
				'aspectRatio' => '16/9',
			)
		);
		$this->assertGreaterThan( strpos( $html, 'aspect-ratio:3/4' ), strpos( $html, 'aspect-ratio:16/9' ), 'The one of the block wins.' );
	}

	public function test_another_file_for_a_screen_size() {
		$this->store( array( 'crops' => array( 'square' => array( 'id' => self::$other ) ) ) );
		list( $html, $css ) = $this->render( array( 'style' => array( '@mobile' => array( 'crop' => 'square' ) ) ) );
		$this->assertMatchesRegularExpression( '#<picture style="display:contents"><source media="\(width &lt;= 480px\)" srcset="[^"]*waffles[^>]*><img [^>]*canola[^>]*></picture>#', $html );
		$this->assertStringContainsString( 'aspect-ratio:1 !important', $css );
	}

	public function test_no_other_file_for_a_space() {
		$this->store(
			array(
				'focalPoint' => array(
					'x' => 0.2,
					'y' => 0.4,
				),
				'crops'      => array( 'square' => array( 'id' => self::$other ) ),
			)
		);
		list( $html, $css ) = $this->render( array( 'style' => array( '@narrow' => array( 'crop' => 'square' ) ) ) );
		$this->assertStringNotContainsString( 'waffles', $html );
		$this->assertStringContainsString( '@container', $css );
		$this->assertStringContainsString( 'object-position:20% 40% !important', $css );
	}

	public function test_a_list_loads_all_pictures_at_once() {
		$count = function ( $number ) {
			$posts = self::factory()->post->create_many( $number );
			foreach ( $posts as $post ) {
				$ids = array();
				foreach ( range( 0, 1 ) as $index ) {
					$ids[ $index ] = self::factory()->attachment->create_object( "$post-$index.jpg", $post, array( 'post_mime_type' => 'image/jpeg' ) );
				}
				set_post_thumbnail( $post, $ids[0] );
				update_post_meta(
					$post,
					WP_FEATURED_IMAGE_CROPS_KEY,
					array(
						'image' => $ids[0],
						'crops' => array( 'square' => array( 'id' => $ids[1] ) ),
					)
				);
			}
			$card = self::factory()->post->create(
				array(
					'post_type'    => 'wp_block',
					'post_content' => '<!-- wp:post-featured-image {"crop":"square"} /-->',
				)
			);
			wp_cache_flush();
			wp_get_global_settings();
			$before = get_num_queries();

			$html = do_blocks( '<!-- wp:query {"query":{"perPage":' . $number . ',"postType":"post","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:block {"ref":' . $card . '} /--><!-- /wp:post-template --></div><!-- /wp:query -->' );
			$this->assertSame( $number, substr_count( $html, '-1.jpg' ) );
			return get_num_queries() - $before;
		};
		// The first one also reads what WordPress only needs once.
		$count( 1 );
		$this->assertSame( $count( 5 ), $count( 30 ) );
	}

	public function test_rest_api() {
		global $wp_rest_server, $wp_rest_additional_fields;
		// Without crops of the theme, there is no field.
		$fields = $wp_rest_additional_fields;
		remove_filter( 'wp_theme_json_data_theme', array( $this, 'add_crops' ) );
		wp_clean_theme_json_cache();
		_wp_register_featured_image_crops_field();
		$this->assertSame( $fields, $wp_rest_additional_fields );
		add_filter( 'wp_theme_json_data_theme', array( $this, 'add_crops' ) );
		wp_clean_theme_json_cache();
		$wp_rest_server = null;

		$request = static function ( $post, $value ) {
			$request = new WP_REST_Request( 'POST', "/wp/v2/posts/$post" );
			$request->set_body_params( array( 'featured_image_crops' => $value ) );
			return rest_do_request( $request );
		};
		$value   = array(
			'image'      => self::$image,
			'focalPoint' => array(
				'x' => 0.2,
				'y' => 0.4,
			),
		);

		wp_set_current_user( self::$author );
		$this->assertSame( 403, $request( self::$post, $value )->get_status() );
		$this->assertSame( '', get_post_meta( self::$post, WP_FEATURED_IMAGE_CROPS_KEY, true ) );

		$own = self::factory()->post->create( array( 'post_author' => self::$author ) );
		$this->assertEquals( (object) $value, $request( $own, $value )->get_data()['featured_image_crops'] );
		$value['focalPoint']['x'] = 2;
		$this->assertSame( 400, $request( $own, $value )->get_status() );

		wp_set_current_user( 0 );
		$this->assertArrayNotHasKey( 'featured_image_crops', rest_do_request( "/wp/v2/posts/$own" )->get_data() );
		$wp_rest_additional_fields = $fields;
		$wp_rest_server            = null;
	}

	public function test_agents_learn_about_a_wrong_name() {
		$get_problems = static fn( $attributes ) => array_column( WP_Block_Markup::validate( '<!-- wp:post-featured-image ' . $attributes . ' /-->' ), 'message' );
		$this->assertSame( array(), $get_problems( '{"crop":"square","style":{"@mobile":{"crop":"tall"}}}' ) );
		foreach ( array( '{"crop":"round"}', '{"style":{"@mobile":{"crop":"round"}}}' ) as $attributes ) {
			$this->assertSame( array( 'This site has no crop of the featured image with the name "round". It has: square, tall.' ), $get_problems( $attributes ) );
		}
	}

	public function test_restoring_a_revision() {
		wp_set_current_user( 1 );
		$post     = self::factory()->post->create();
		$save     = static function ( $x ) use ( $post ) {
			update_post_meta(
				$post,
				WP_FEATURED_IMAGE_CROPS_KEY,
				array(
					'image'      => self::$image,
					'focalPoint' => array(
						'x' => $x,
						'y' => 0,
					),
				)
			);
			return wp_save_post_revision( $post );
		};
		$revision = $save( 0.1 );
		$save( 0.9 );
		wp_restore_post_revision( $revision );
		$this->assertSame( 0.1, get_post_meta( $post, WP_FEATURED_IMAGE_CROPS_KEY, true )['focalPoint']['x'] );
	}

	public function test_where_a_picture_is_used() {
		$this->store( array( 'crops' => array( 'square' => array( 'id' => self::$other ) ) ) );
		wp_update_post( array( 'ID' => self::$post ) );
		$this->assertSame( 'used', wp_get_uses( 'attachment', self::$other )['state'] );
	}
}
