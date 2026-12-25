<?php
/**
 * Finds HTML that only people with the capability `unfiltered_html` can save, such as a script.
 *
 * There is no list of what is dangerous here. It compares content with what the filter of WordPress leaves of it, tag by
 * tag, as a browser reads it.
 *
 * @package WordPress
 * @subpackage KSES
 * @since 7.3.0
 */

/**
 * Returns the HTML in the content of a post that the filter would remove, and where it is.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $content The content, with or without blocks.
 * @return array[] What was found. Each has `what`, such as "<script>" or "onclick", the title of the `block`, and a `key`
 *                 that is the same for the same HTML.
 */
function _wp_find_unfiltered_html( string $content ): array {
	$found = array();
	$walk  = static function ( array $blocks ) use ( &$walk, &$found ): void {
		foreach ( $blocks as $block ) {
			$inner                = $block['innerBlocks'];
			$block['innerBlocks'] = array();
			$html                 = $block['innerHTML'];
			$pieces               = _wp_compare_filtered_html( $html, wp_kses( $html, 'post' ) );
			array_walk_recursive(
				$block['attrs'],
				static function ( $value ) use ( &$pieces ) {
					if ( is_string( $value ) ) {
						array_push( $pieces, ..._wp_compare_filtered_html( $value, wp_kses( $value, 'post' ) ) );
					}
				}
			);
			$type  = $block['blockName'] ? WP_Block_Type_Registry::get_instance()->get_registered( $block['blockName'] ) : null;
			$title = $type && $type->title ? $type->title : ( $block['blockName'] ?? __( 'Classic' ) );
			foreach ( $pieces as $piece ) {
				$found[] = $piece + array( 'block' => $title );
			}
			$walk( $inner );
		}
	};
	$walk( parse_blocks( $content ) );
	return $found;
}

/**
 * Returns what a browser finds in some HTML, and not in the filtered version of it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $html     The HTML.
 * @param string $filtered What the filter leaves of it.
 * @return array[] The tags and attributes, each with `what` and a `key`.
 */
function _wp_compare_filtered_html( string $html, string $filtered ): array {
	if ( $html === $filtered ) {
		return array();
	}
	$read   = static function ( string $html ): array {
		$pieces    = array();
		$processor = new WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag() ) {
			$tag      = strtolower( $processor->get_tag() );
			$pieces[] = array(
				'what' => "<$tag>",
				// With the code in it, so that another script is not the same one.
				'key'  => "$tag " . $processor->get_modifiable_text(),
			);
			foreach ( $processor->get_attribute_names_with_prefix( '' ) ?? array() as $name ) {
				$value = $processor->get_attribute( $name );
				$value = is_string( $value ) ? $value : '';
				if ( 'style' === $name ) {
					// The filter writes the same styles with other spaces.
					$value = trim( (string) preg_replace( '/\s+/', '', $value ), ';' );
				}
				$pieces[] = array(
					'what' => $name,
					'key'  => "$tag $name=$value",
				);
			}
		}
		if ( $processor->paused_at_incomplete_token() ) {
			// It can go on in the next block, so nobody knows what it is.
			$pieces[] = array(
				'what' => __( 'unfinished HTML' ),
				'key'  => 'unfinished ' . $html,
			);
		}
		return $pieces;
	};
	$left   = array_count_values( array_column( $read( $filtered ), 'key' ) );
	$pieces = array();
	$gone   = array();
	foreach ( $read( $html ) as $piece ) {
		if ( ! empty( $left[ $piece['key'] ] ) ) {
			--$left[ $piece['key'] ];
			continue;
		}
		$tag = strtok( $piece['key'], ' ' );
		if ( '<' === $piece['what'][0] ) {
			$gone[ $tag ] = true;
		} elseif ( isset( $gone[ $tag ] ) ) {
			// The tag says it already.
			continue;
		}
		$pieces[] = $piece;
	}
	return $pieces;
}

/**
 * Returns what of the first list is not in the second one, or more often.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array[] $found What was found. See _wp_find_unfiltered_html().
 * @param array[] $known What was there before.
 * @return array[] What is new.
 */
function _wp_get_new_unfiltered_html( array $found, array $known ): array {
	$left = array_count_values( array_column( $known, 'key' ) );
	return array_values(
		array_filter(
			$found,
			static function ( $piece ) use ( &$left ) {
				if ( empty( $left[ $piece['key'] ] ) ) {
					return true;
				}
				--$left[ $piece['key'] ];
				return false;
			}
		)
	);
}
