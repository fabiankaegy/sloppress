<?php
/**
 * Sets the `sizes` attribute of images in blocks from the layout of the page.
 *
 * Browsers choose the file of an image before they know the layout. Without help, WordPress
 * can only say that an image is as wide as its file. The idea comes from the Enhanced
 * Responsive Images plugin of the WordPress Performance team.
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * Sets the `sizes` attribute of the image of a block.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string   $content      The rendered block.
 * @param array    $parsed_block The parsed block.
 * @param WP_Block $block        The block instance.
 * @return string The block with the `sizes` attribute.
 */
function _wp_set_block_image_sizes( $content, $parsed_block, $block ) {
	if ( ! WP_Block_Width::$current ) {
		return $content;
	}

	$is_cover  = 'core/cover' === $block->name;
	$processor = new WP_HTML_Tag_Processor( $content );
	$query     = array( 'tag_name' => 'IMG' );
	if ( $is_cover ) {
		$query['class_name'] = 'wp-block-cover__image-background';
	}
	if ( ! $processor->next_tag( $query ) ) {
		return $content;
	}

	// Keep a value that did not come from wp_calculate_image_sizes().
	$sizes = $processor->get_attribute( 'sizes' );
	if ( is_string( $sizes ) && ! preg_match( '/^(?:auto, )?\(max-width: (\d+)px\) 100vw, \1px$/', $sizes ) ) {
		return $content;
	}

	$attributes = $block->attributes;
	$id         = preg_match( '/\bwp-image-(\d+)\b/', (string) $processor->get_attribute( 'class' ), $match ) ? (int) $match[1] : 0;
	if ( 'core/post-featured-image' === $block->name || ( $is_cover && ! empty( $attributes['useFeaturedImage'] ) ) ) {
		$id = (int) get_post_thumbnail_id( $block->context['postId'] ?? null );
	}

	$src  = strtok( (string) $processor->get_attribute( 'src' ), '?' );
	$meta = $id ? wp_get_attachment_metadata( $id ) : false;
	$file = $src && $meta ? wp_image_src_get_dimensions( $src, $meta, $id ) : false;
	if ( ! $file || ! $file[0] || ! $file[1] ) {
		return $content;
	}
	// Without a `srcset`, the attribute is not valid.
	if ( ! $processor->get_attribute( 'srcset' ) && ! wp_calculate_image_srcset( $file, $src, $meta, $id ) ) {
		return $content;
	}

	$width      = clone WP_Block_Width::$current;
	$scale      = 1.0;
	$min_length = '';
	$file_ratio = $file[0] / $file[1];
	$align      = $attributes['align'] ?? '';
	$ratio      = $attributes['aspectRatio'] ?? '';

	if ( $is_cover ) {
		if ( in_array( $align, array( 'left', 'right' ), true ) ) {
			// The maximum width in the styles of the block.
			$width->limit( 420 );
		}
		$ratio = $attributes['style']['dimensions']['aspectRatio'] ?? '';
		if ( ! $ratio || 'auto' === $ratio ) {
			$unit       = $attributes['minHeightUnit'] ?? 'px';
			$min_height = $attributes['minHeight'] ?? 430;
			if ( in_array( $unit, array( 'px', 'rem', 'em', 'vh' ), true ) && is_numeric( $min_height ) ) {
				$min_length = WP_Block_Width::format( $min_height * $file_ratio ) . ( 'em' === $unit ? 'rem' : $unit );
			}
		}
	} else {
		$box_width  = WP_Block_Width::to_pixels( $attributes['width'] ?? null );
		$box_height = WP_Block_Width::to_pixels( $attributes['height'] ?? null );
		if ( null !== $box_width ) {
			$width->limit( $box_width );
			if ( $box_height ) {
				$ratio = "$box_width/$box_height";
			}
		} elseif ( 'core/image' === $block->name && ! in_array( $align, array( 'wide', 'full' ), true ) ) {
			// Only wide and full images grow beyond the size of their file.
			$width->limit( $file[0] );
		}
	}

	if (
		( $is_cover || 'cover' === ( $attributes['scale'] ?? '' ) ) &&
		is_scalar( $ratio ) &&
		preg_match( '#^([\d.]+)(?:\s*/\s*([\d.]+))?$#', (string) $ratio, $match ) &&
		(float) $match[1] > 0 && (float) ( $match[2] ?? 1 ) > 0
	) {
		$scale = max( 1.0, $file_ratio / ( (float) $match[1] / (float) ( $match[2] ?? 1 ) ) );
	}

	/** This filter is documented in wp-includes/media.php */
	$new_sizes = apply_filters( 'wp_calculate_image_sizes', $width->get_sizes( $scale, $min_length ), $file, $src, $meta, $id );
	if ( ! $new_sizes ) {
		return $content;
	}
	$processor->set_attribute( 'sizes', ( is_string( $sizes ) && str_starts_with( $sizes, 'auto, ' ) ? 'auto, ' : '' ) . $new_sizes );
	return $processor->get_updated_html();
}
add_filter( 'render_block_core/image', '_wp_set_block_image_sizes', 10, 3 );
add_filter( 'render_block_core/cover', '_wp_set_block_image_sizes', 10, 3 );
add_filter( 'render_block_core/post-featured-image', '_wp_set_block_image_sizes', 10, 3 );

/**
 * Loads the images and the synced patterns of a content with a few queries, before its blocks render.
 *
 * Without this, each image needs a query for its metadata, and each synced pattern one for its post.
 * wp_filter_content_tags() loads the images together too, but only after all blocks are done.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $content The content, with its block comments.
 * @return string The same content.
 */
function _wp_prime_posts_of_blocks( $content ) {
	$all = (string) $content;
	if ( preg_match_all( '/<!-- wp:block \{[^>]*?"ref":(\d+)\b/', $all, $matches ) ) {
		$patterns = array_unique( array_map( 'intval', $matches[1] ) );
		_prime_post_caches( $patterns, false, true );
		foreach ( $patterns as $id ) {
			$all .= get_post( $id )->post_content ?? '';
		}
	}

	if ( preg_match_all( '/\bwp-image-(\d+)\b/', $all, $matches ) ) {
		$images = array_unique( array_map( 'intval', $matches[1] ) );
		if ( count( $images ) > 1 ) {
			_prime_post_caches( $images, false, true );
		}
	}
	return $content;
}
add_filter( 'the_content', '_wp_prime_posts_of_blocks', 8 );
