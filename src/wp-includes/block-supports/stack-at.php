<?php
/**
 * Where blocks with parts next to each other put them below each other.
 *
 * The stylesheets of Columns and Media & Text have a fixed width for this. A block, or the theme
 * for all of them, can name one of its sizes instead: a screen size, or the space of the block.
 * The parts are below each other at this size and at all smaller ones.
 *
 *     <!-- wp:columns {"stackAt":"@tablet"} -->
 *
 *     "settings": { "layout": { "stackAt": "@tablet" } }
 *
 * The setting also works for one type of block, in `settings.blocks`. Without a size, nothing is
 * different from the stylesheet. "Stack on mobile" still turns all of it off.
 *
 * The editor does the same in `packages/block-library/src/utils/stack-at.tsx`.
 *
 * @package WordPress
 */

/**
 * Returns the CSS that puts the parts of a block below each other.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $block_name Name of the block type.
 * @param string $selector   Selector of the block.
 * @return array<string, array<string, string>> Declarations, by selector.
 */
function _wp_get_stacked_styles( string $block_name, string $selector ): array {
	if ( 'core/columns' === $block_name ) {
		return array(
			$selector                        => array( 'flex-wrap' => 'wrap !important' ),
			"{$selector} > .wp-block-column" => array( 'flex-basis' => '100% !important' ),
		);
	}
	return array(
		$selector                                     => array( 'grid-template-columns' => '100% !important' ),
		"{$selector} > .wp-block-media-text__media"   => array(
			'grid-column' => '1',
			'grid-row'    => '1',
		),
		"{$selector} > .wp-block-media-text__content" => array(
			'grid-column' => '1',
			'grid-row'    => '2',
		),
	);
}

/**
 * Puts the parts of a block below each other at the size that the block or the theme names.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $block_content Rendered block.
 * @param array  $block         The block.
 * @return string The block.
 */
function _wp_render_stack_at( $block_content, $block ) {
	$block_name = $block['blockName'];
	if ( false === ( $block['attrs']['isStackedOnMobile'] ?? true ) ) {
		return $block_content;
	}
	$settings = wp_get_global_settings();
	$size     = $block['attrs']['stackAt'] ?? $settings['blocks'][ $block_name ]['layout']['stackAt'] ?? $settings['layout']['stackAt'] ?? null;
	if ( ! is_string( $size ) ) {
		return $block_content;
	}

	$query     = WP_Viewport_Sizes::get_query_up_to( $settings['viewport'] ?? null, $size );
	$processor = new WP_HTML_Tag_Processor( $block_content );
	if ( null === $query || ! $processor->next_tag() ) {
		return $block_content;
	}

	// These turn off the fixed width of the stylesheets.
	if ( 'core/columns' === $block_name ) {
		$processor->add_class( 'is-not-stacked-on-mobile' );
	} else {
		$processor->remove_class( 'is-stacked-on-mobile' );
	}
	$class_name = 'is-stacked-at-' . substr( $size, 1 );
	$processor->add_class( $class_name );
	if ( str_starts_with( $query, '@container' ) ) {
		$processor->add_class( 'wp-in-space' );
		_wp_enqueue_block_space_style();
	}

	$root      = '.' . wp_get_block_default_classname( $block_name );
	$css_rules = array();
	foreach ( _wp_get_stacked_styles( $block_name, "{$root}{$root}.{$class_name}" ) as $selector => $declarations ) {
		$css_rules[] = array(
			'selector'     => $selector,
			'declarations' => $declarations,
			'rules_group'  => $query,
		);
	}
	wp_style_engine_get_stylesheet_from_css_rules(
		$css_rules,
		array(
			'context'  => 'block-supports',
			'prettify' => false,
		)
	);
	return $processor->get_updated_html();
}
add_filter( 'render_block_core/columns', '_wp_render_stack_at', 10, 2 );
add_filter( 'render_block_core/media-text', '_wp_render_stack_at', 10, 2 );

/**
 * Returns the styles for the width of a column at a size.
 *
 * Two columns of 50% and the gap between them are wider than the line, so the second one would go
 * below the first. So columns in percent start smaller, and grow together until they fill it. With
 * 85%, there is room for the gap, but not for one more column.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $width The width.
 * @return array<string, string> Declarations.
 */
function _wp_get_column_width_styles( string $width ): array {
	if ( ! str_ends_with( $width, '%' ) ) {
		return array(
			'flex-basis' => "{$width} !important",
			'flex-grow'  => '0',
		);
	}
	$share = (float) $width;
	return array(
		'flex-basis' => round( $share * 0.85, 2 ) . '% !important',
		'flex-grow'  => (string) $share,
		'max-width'  => $width,
	);
}

/**
 * Gives a column another width at a size.
 *
 * The value is where every block in a flexible layout has it: `layout.flexSize` in the styles for
 * the size. A column needs a rule of its own, because its width is an inline style, and because
 * the stylesheet of Columns gives it all of the width where the columns are below each other.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $block_content Rendered block.
 * @param array  $block         The block.
 * @return string The block.
 */
function _wp_render_column_widths( $block_content, $block ) {
	$style = $block['attrs']['style'] ?? null;
	if ( ! is_array( $style ) || ! preg_grep( '/^@/', array_keys( $style ) ) ) {
		return $block_content;
	}

	$widths = array();
	foreach ( WP_Theme_JSON::get_viewport_media_queries( wp_get_global_settings( array( 'viewport' ) ) ) as $size => $query ) {
		$width = $style[ $size ]['layout']['flexSize'] ?? null;
		if ( is_string( $width ) && preg_match( '/^\d*\.?\d+(%|px|r?em|vw)$/D', $width ) ) {
			$widths[ $query ] = $width;
		}
	}
	$processor = new WP_HTML_Tag_Processor( $block_content );
	if ( ! $widths || ! $processor->next_tag() ) {
		return $block_content;
	}

	$class_name = 'has-width-' . substr( md5( wp_json_encode( $widths ) ), 0, 8 );
	$processor->add_class( $class_name );
	$css_rules = array();
	foreach ( $widths as $query => $width ) {
		$css_rules[] = array(
			// Stronger than the rules that put columns below each other.
			'selector'     => str_repeat( '.wp-block-column', 4 ) . ".{$class_name}",
			'declarations' => _wp_get_column_width_styles( $width ),
			'rules_group'  => $query,
		);
	}
	wp_style_engine_get_stylesheet_from_css_rules(
		$css_rules,
		array(
			'context'  => 'block-supports',
			'prettify' => false,
		)
	);
	return $processor->get_updated_html();
}
add_filter( 'render_block_core/column', '_wp_render_column_widths', 10, 2 );
