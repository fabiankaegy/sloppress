<?php
/**
 * Other images for other sizes: another crop, or another file.
 *
 * An Image, Featured Image or Cover block has these in its styles for a size, next to the
 * aspect ratio:
 *
 *     "style": { "@mobile": {
 *         "dimensions": { "aspectRatio": "3/4", "objectFit": "cover" },
 *         "focalPoint": { "x": 0.2, "y": 0.5 },
 *         "image": { "id": 12, "url": "https://example.com/portrait.jpg" }
 *     } }
 *
 * The crop works for a screen size and for the space of a block, because it is only CSS. Another
 * file only works for a screen size, with `<picture>`. No browser can choose a file by the width
 * of a container without loading the first one too.
 *
 * The editor does the same in `packages/editor/src/hooks/image-in-states.tsx`.
 *
 * @package WordPress
 */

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
 * Adds the crops and files for other sizes to a block with an image.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $block_content Rendered block.
 * @param array  $block         The block.
 * @return string The block.
 */
function _wp_render_image_states( $block_content, $block ) {
	$style = $block['attrs']['style'] ?? null;
	if ( ! is_array( $style ) || ! preg_grep( '/^@/', array_keys( $style ) ) ) {
		return $block_content;
	}

	$positions = array();
	$images    = array();
	foreach ( WP_Theme_JSON::get_viewport_media_queries( wp_get_global_settings( array( 'viewport' ) ) ) as $size => $query ) {
		$part  = is_array( $style[ $size ] ?? null ) ? $style[ $size ] : array();
		$point = $part['focalPoint'] ?? null;
		if ( is_array( $point ) && is_numeric( $point['x'] ?? null ) && is_numeric( $point['y'] ?? null ) ) {
			$positions[ $query ] = sprintf( '%d%% %d%%', round( 100 * min( 1, max( 0, $point['x'] ) ) ), round( 100 * min( 1, max( 0, $point['y'] ) ) ) );
		}
		$id = $part['image']['id'] ?? null;
		if ( is_int( $id ) && str_starts_with( $query, '@media ' ) ) {
			$images[ substr( $query, 7 ) ] = $id;
		}
	}
	if ( ! $positions && ! $images ) {
		return $block_content;
	}

	$is_cover  = 'core/cover' === $block['blockName'];
	$processor = new WP_Block_Picture_Processor( $block_content );
	if ( ! $processor->next_tag() ) {
		return $block_content;
	}
	$target = array( 'tag_name' => 'IMG' ) + ( $is_cover ? array( 'class_name' => 'wp-block-cover__image-background' ) : array() );
	// A cover can have a video or a fixed background instead of an image.
	if ( ! $processor->next_tag( $target ) ) {
		return $block_content;
	}

	if ( $images ) {
		$sources = '';
		$sizes   = $processor->get_attribute( 'sizes' );
		foreach ( $images as $media => $id ) {
			$source = wp_get_attachment_image_src( $id, 'full' );
			if ( ! $source ) {
				continue;
			}
			$srcset   = wp_get_attachment_image_srcset( $id, 'full' );
			$sources .= sprintf(
				'<source media="%s" srcset="%s"%s width="%d" height="%d">',
				esc_attr( $media ),
				esc_attr( $srcset ? $srcset : $source[0] ),
				$srcset ? sprintf( ' sizes="%s"', esc_attr( is_string( $sizes ) ? $sizes : '100vw' ) ) : '',
				$source[1],
				$source[2]
			);
		}
		if ( $sources ) {
			// The styles of themes and blocks are for the image, so the element around it has no box.
			$processor->wrap( '<picture style="display:contents">' . $sources, '</picture>' );
		}
	}

	if ( $positions ) {
		$class_name = 'wp-crop-' . substr( md5( wp_json_encode( $positions ) ), 0, 8 );
		$processor->add_class( $class_name );
		$rules = array();
		foreach ( $positions as $query => $position ) {
			$rules[] = array(
				'selector'     => ".{$class_name}",
				'declarations' => array( 'object-position' => "{$position} !important" ),
				'rules_group'  => $query,
			);
		}
		wp_style_engine_get_stylesheet_from_css_rules(
			$rules,
			array(
				'context'  => 'block-supports',
				'prettify' => false,
			)
		);
	}

	return $processor->get_updated_html();
}
// After the sizes of the image are known.
add_filter( 'render_block_core/image', '_wp_render_image_states', 20, 2 );
add_filter( 'render_block_core/cover', '_wp_render_image_states', 20, 2 );
add_filter( 'render_block_core/post-featured-image', '_wp_render_image_states', 20, 2 );
