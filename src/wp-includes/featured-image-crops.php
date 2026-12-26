<?php
/**
 * Crops of the featured image.
 *
 * A card can be wide, square or tall, and cuts the featured image of a post in its own way. A
 * theme names these crops, in `theme.json`:
 *
 *     "settings": { "featuredImageCrops": [
 *         { "slug": "square", "name": "Square cards", "aspectRatio": "1" }
 *     ] }
 *
 * An editor then chooses once for each post what stays in view, and every card uses it. There is
 * one focal point for all crops. A crop can have its own, and also another picture:
 *
 *     _featured_image_crops: {
 *         "image": 12,
 *         "focalPoint": { "x": 0.2, "y": 0.5 },
 *         "crops": { "square": { "id": 41, "focalPoint": { "x": 0.5, "y": 0.3 } } }
 *     }
 *
 * `image` is the featured image that all of this is for. With another one, it starts again.
 *
 * What is empty falls back: from the picture of a crop to the featured image, and from the focal
 * point of a crop to the one for all, and then to the middle. So nothing changes for a post where
 * nobody chose something.
 *
 * The Featured Image block has the attribute `crop`, and another one for a size of the screen or
 * the space of the block: `"style": { "@mobile": { "crop": "square" } }`.
 *
 * In a template: `the_post_thumbnail( 'large', array( 'crop' => 'square' ) )`.
 *
 * @package WordPress
 */

const WP_FEATURED_IMAGE_CROPS_KEY = '_featured_image_crops';

/**
 * Returns the crops that the theme has.
 *
 * @since 7.3.0
 *
 * @return array<string, array{ name: string, aspectRatio: string }> The crops, by slug.
 */
function wp_get_featured_image_crops(): array {
	$crops = array();
	foreach ( (array) ( wp_get_global_settings()['featuredImageCrops'] ?? array() ) as $crop ) {
		$slug  = is_array( $crop ) ? $crop['slug'] ?? null : null;
		$ratio = is_array( $crop ) ? $crop['aspectRatio'] ?? null : null;
		if ( ! is_string( $slug ) || ! preg_match( '/^[a-z][a-z0-9-]*$/D', $slug ) || ! is_scalar( $ratio ) || ! preg_match( '#^\d*\.?\d+(\s*/\s*\d*\.?\d+)?$#D', (string) $ratio ) ) {
			continue;
		}
		$crops[ $slug ] = array(
			'name'        => is_string( $crop['name'] ?? null ) && '' !== $crop['name'] ? $crop['name'] : ucfirst( str_replace( '-', ' ', $slug ) ),
			'aspectRatio' => (string) $ratio,
		);
	}
	return $crops;
}

/**
 * Keeps only what a post can store about its crops.
 *
 * Crops that the theme does not have stay, because another theme can have them.
 *
 * @since 7.3.0
 * @access private
 *
 * @param mixed $value The value.
 * @return array The value, without what is wrong or empty.
 */
function _wp_sanitize_featured_image_crops( $value ): array {
	$get_point = static function ( $point ) {
		return is_array( $point ) && is_numeric( $point['x'] ?? null ) && is_numeric( $point['y'] ?? null )
			? array(
				'x' => round( min( 1, max( 0, (float) $point['x'] ) ), 3 ),
				'y' => round( min( 1, max( 0, (float) $point['y'] ) ), 3 ),
			)
			: null;
	};

	$value = is_array( $value ) ? $value : array();
	$crops = array();
	foreach ( is_array( $value['crops'] ?? null ) ? $value['crops'] : array() as $slug => $crop ) {
		if ( ! is_string( $slug ) || ! preg_match( '/^[a-z][a-z0-9-]*$/D', $slug ) || ! is_array( $crop ) ) {
			continue;
		}
		$crops[ $slug ] = array_filter(
			array(
				'id'         => absint( is_scalar( $crop['id'] ?? null ) ? $crop['id'] : 0 ),
				'focalPoint' => $get_point( $crop['focalPoint'] ?? null ),
			)
		);
	}
	$image = absint( is_scalar( $value['image'] ?? null ) ? $value['image'] : 0 );
	$value = array_filter(
		array(
			'focalPoint' => $get_point( $value['focalPoint'] ?? null ),
			'crops'      => array_filter( $crops ),
		)
	);
	return $image && $value ? array( 'image' => $image ) + $value : array();
}

/**
 * Returns what a post stores about its crops.
 *
 * Nothing when somebody chose another featured image since then, because the focal points and the
 * other pictures were for the one before.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int $post_id The post.
 * @return array{ focalPoint?: array, crops?: array<string, array> } The value.
 */
function _wp_get_stored_featured_image_crops( int $post_id ): array {
	$value = _wp_sanitize_featured_image_crops( get_post_meta( $post_id, WP_FEATURED_IMAGE_CROPS_KEY, true ) );
	return $value && (int) get_post_thumbnail_id( $post_id ) === $value['image'] ? $value : array();
}

/**
 * Returns the pictures that a post has for its crops, besides the featured image.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int $post_id The post.
 * @return int[] IDs of the attachments.
 */
function _wp_get_featured_image_crop_ids( int $post_id ): array {
	return array_values( array_column( _wp_get_stored_featured_image_crops( $post_id )['crops'] ?? array(), 'id' ) );
}

/**
 * Returns the picture and the focal point for a crop of a post.
 *
 * @since 7.3.0
 *
 * @param int|WP_Post|null $post     The post. Null for the current one.
 * @param string           $slug     Slug of the crop.
 * @param int|null         $image_id Optional. The picture that shows anyway, for a crop that can not
 *                                   bring its own. Default is the one of the crop.
 * @return array|null {
 *     The crop, or null when the theme does not have it, or the post has no featured image.
 *
 *     @type int    $id           ID of the picture.
 *     @type string $position     Focal point, as a value for `object-position`.
 *     @type string $aspect_ratio Aspect ratio.
 * }
 */
function wp_get_featured_image_crop( $post, string $slug, ?int $image_id = null ): ?array {
	$post     = get_post( $post );
	$crop     = wp_get_featured_image_crops()[ $slug ] ?? null;
	$featured = $post ? (int) get_post_thumbnail_id( $post ) : 0;
	if ( ! $crop || ! $featured ) {
		return null;
	}

	$stored = _wp_get_stored_featured_image_crops( $post->ID );
	$own    = $stored['crops'][ $slug ] ?? array();
	$own_id = $own['id'] ?? $featured;
	// Somebody can delete the picture later.
	$image_id ??= wp_attachment_is_image( $own_id ) ? $own_id : $featured;

	// A focal point is only for the picture that it was chosen for.
	$point = $image_id === $own_id ? $own['focalPoint'] ?? null : null;
	$point ??= $image_id === $featured ? $stored['focalPoint'] ?? null : null;

	return array(
		'id'           => $image_id,
		'position'     => $point ? sprintf( '%d%% %d%%', round( 100 * $point['x'] ), round( 100 * $point['y'] ) ) : '50% 50%',
		'aspect_ratio' => $crop['aspectRatio'],
	);
}

/**
 * Uses a crop for the image of `get_the_post_thumbnail()`.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Post      $post     The post.
 * @param int          $image_id The featured image.
 * @param string|array $attr     Attributes of the image, which can have a `crop`.
 * @return array{ 0: int, 1: string|array } The image and its attributes.
 */
function _wp_apply_featured_image_crop( WP_Post $post, int $image_id, $attr ): array {
	$parsed = wp_parse_args( $attr );
	if ( ! isset( $parsed['crop'] ) ) {
		return array( $image_id, $attr );
	}
	$crop = is_string( $parsed['crop'] ) ? wp_get_featured_image_crop( $post, $parsed['crop'] ) : null;
	unset( $parsed['crop'] );
	if ( $crop ) {
		$image_id = $crop['id'];
		// Styles that are there already win.
		$parsed['style'] = "aspect-ratio:{$crop['aspect_ratio']};object-fit:cover;object-position:{$crop['position']};" . ( $parsed['style'] ?? '' );
	}
	return array( $image_id, $parsed );
}

/**
 * Finds a tag, and can put HTML around it.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Block_Picture_Processor extends WP_HTML_Tag_Processor {

	/**
	 * Puts HTML around the current tag, which has no closing tag.
	 *
	 * @since 7.3.0
	 *
	 * @param string $before HTML before the tag.
	 * @param string $after  HTML after the tag.
	 */
	public function wrap( string $before, string $after ): void {
		$this->set_bookmark( 'picture' );
		$span = $this->bookmarks['picture'];

		$this->lexical_updates[] = new WP_HTML_Text_Replacement( $span->start, 0, $before );
		$this->lexical_updates[] = new WP_HTML_Text_Replacement( $span->start + $span->length, 0, $after );
	}
}

/**
 * Adds the crops for other sizes to the Featured Image block.
 *
 * For a size of the screen, the browser gets both pictures in a `picture` element, and loads one.
 * For the space of a block, no browser can choose a file, so the crop only changes the shape and
 * the focal point there.
 *
 * The editor does the same in `packages/editor/src/hooks/featured-image-crops.tsx`.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string   $block_content Rendered block.
 * @param array    $block         The block.
 * @param WP_Block $instance      The block with its context.
 * @return string The block.
 */
function _wp_render_featured_image_crops_for_sizes( $block_content, $block, $instance ) {
	$style   = $block['attrs']['style'] ?? null;
	$post_id = $instance->context['postId'] ?? null;
	if ( ! is_array( $style ) || ! $post_id || ! preg_grep( '/^@/', array_keys( $style ) ) ) {
		return $block_content;
	}
	$base     = $block['attrs']['crop'] ?? null;
	$image_id = wp_get_featured_image_crop( $post_id, is_string( $base ) ? $base : '' )['id'] ?? (int) get_post_thumbnail_id( $post_id );

	$images = array();
	$rules  = array();
	foreach ( WP_Theme_JSON::get_viewport_media_queries( wp_get_global_settings( array( 'viewport' ) ) ) as $size => $query ) {
		$part = is_array( $style[ $size ] ?? null ) ? $style[ $size ] : array();
		$slug = $part['crop'] ?? null;
		if ( ! is_string( $slug ) ) {
			continue;
		}
		$is_screen = str_starts_with( $query, '@media ' );
		$crop      = wp_get_featured_image_crop( $post_id, $slug, $is_screen ? null : $image_id );
		if ( ! $crop ) {
			continue;
		}
		if ( $crop['id'] !== $image_id ) {
			$images[ substr( $query, 7 ) ] = $crop['id'];
		}
		// What the block itself has for this size wins.
		$declarations = array( 'width' => '100% !important' );
		if ( empty( $part['dimensions']['aspectRatio'] ) ) {
			$declarations['aspect-ratio'] = "{$crop['aspect_ratio']} !important";
		}
		if ( empty( $part['dimensions']['objectFit'] ) ) {
			$declarations['object-fit'] = 'cover !important';
		}
		if ( empty( $part['focalPoint'] ) ) {
			$declarations['object-position'] = "{$crop['position']} !important";
		}
		$rules[ $query ] = $declarations;
	}

	$processor = new WP_Block_Picture_Processor( $block_content );
	if ( ! $rules || ! $processor->next_tag( 'IMG' ) ) {
		return $block_content;
	}

	$sources = '';
	$sizes   = $processor->get_attribute( 'sizes' );
	foreach ( $images as $media => $id ) {
		$source = wp_get_attachment_image_src( $id, 'full' );
		$srcset = wp_get_attachment_image_srcset( $id, 'full' );
		if ( $source ) {
			$sources .= sprintf(
				'<source media="%s" srcset="%s"%s width="%d" height="%d">',
				esc_attr( $media ),
				esc_attr( $srcset ? $srcset : $source[0] ),
				$srcset ? sprintf( ' sizes="%s"', esc_attr( is_string( $sizes ) ? $sizes : '100vw' ) ) : '',
				$source[1],
				$source[2]
			);
		}
	}
	if ( $sources ) {
		// The styles of themes and blocks are for the image, so the element around it has no box.
		$processor->wrap( '<picture style="display:contents">' . $sources, '</picture>' );
	}

	$class_name = 'wp-featured-crop-' . substr( md5( wp_json_encode( $rules ) ), 0, 8 );
	$processor->add_class( $class_name );
	wp_style_engine_get_stylesheet_from_css_rules(
		array_map(
			static fn( $query, $declarations ) => array(
				'selector'     => ".{$class_name}",
				'declarations' => $declarations,
				'rules_group'  => $query,
			),
			array_keys( $rules ),
			$rules
		),
		array(
			'context'  => 'block-supports',
			'prettify' => false,
		)
	);
	return $processor->get_updated_html();
}
// After the sizes of the image are known.
add_filter( 'render_block_core/post-featured-image', '_wp_render_featured_image_crops_for_sizes', 20, 3 );

/**
 * Adds the crops to the REST API, for posts that can have a featured image, when the theme has some.
 *
 * Only people who can edit the post get the value, and can change it. The controller of posts
 * checks that before it changes anything.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_register_featured_image_crops_field() {
	if ( ! wp_get_featured_image_crops() ) {
		return;
	}

	$point = array(
		'type'       => 'object',
		'properties' => array(
			'x' => array(
				'type'    => 'number',
				'minimum' => 0,
				'maximum' => 1,
			),
			'y' => array(
				'type'    => 'number',
				'minimum' => 0,
				'maximum' => 1,
			),
		),
	);
	register_rest_field(
		get_post_types_by_support( 'thumbnail' ),
		'featured_image_crops',
		array(
			'get_callback'    => static fn( $post ) => (object) _wp_sanitize_featured_image_crops( get_post_meta( $post['id'], WP_FEATURED_IMAGE_CROPS_KEY, true ) ),
			'update_callback' => static function ( $value, $post ) {
				if ( ! current_user_can( 'edit_post', $post->ID ) ) {
					return new WP_Error( 'rest_cannot_edit', __( 'Sorry, you are not allowed to edit this post.' ), array( 'status' => rest_authorization_required_code() ) );
				}
				$value = _wp_sanitize_featured_image_crops( $value );
				$value ? update_post_meta( $post->ID, WP_FEATURED_IMAGE_CROPS_KEY, $value ) : delete_post_meta( $post->ID, WP_FEATURED_IMAGE_CROPS_KEY );
				return true;
			},
			'schema'          => array(
				'description' => __( 'What stays in view when a card cuts the featured image.' ),
				'type'        => 'object',
				'context'     => array( 'edit' ),
				'properties'  => array(
					'image'      => array( 'type' => 'integer' ),
					'focalPoint' => $point,
					'crops'      => array(
						'type'                 => 'object',
						'additionalProperties' => array(
							'type'       => 'object',
							'properties' => array(
								'id'         => array( 'type' => 'integer' ),
								'focalPoint' => $point,
							),
						),
					),
				),
			),
		)
	);
}
add_action( 'rest_api_init', '_wp_register_featured_image_crops_field' );

// Revisions keep the crops, and restoring one brings them back.
add_filter(
	'wp_post_revision_meta_keys',
	static fn( $keys, $post_type ) => post_type_supports( $post_type, 'thumbnail' ) ? array_merge( (array) $keys, array( WP_FEATURED_IMAGE_CROPS_KEY ) ) : $keys,
	10,
	2
);
