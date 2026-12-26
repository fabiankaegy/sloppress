<?php
/**
 * Blocks of a header that move into the menu, where the menu is behind a button.
 *
 * The Navigation block says from which size on it is behind a button, with `menuButtonAt`. A block
 * next to it has `"metadata": { "placeInMenu": true }`, for example a search. So there is only one
 * size, and the page has the block once.
 *
 * Without JavaScript, the block stays in the header.
 *
 * The editor does the same in `packages/block-editor/src/hooks/menu-place.tsx`.
 *
 * @package WordPress
 */

/**
 * Gets the media query for where a menu is behind a button.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $attributes Attributes of the Navigation block.
 * @return string|null The condition, or null if the menu never is.
 */
function _wp_get_menu_button_query( $attributes ) {
	$overlay = $attributes['overlayMenu'] ?? 'mobile';
	if ( 'always' === $overlay ) {
		return 'all';
	}
	if ( 'never' === $overlay ) {
		return null;
	}
	$size  = $attributes['menuButtonAt'] ?? null;
	$query = is_string( $size ) ? WP_Viewport_Sizes::get_query_up_to( wp_get_global_settings( array( 'viewport' ) ), $size ) : null;
	// The space of the menu is not the one of the blocks next to it.
	return is_string( $query ) && str_starts_with( $query, '@media ' ) ? substr( $query, 7 ) : '(width < 600px)';
}

/**
 * Shows the button of a menu at another size than the fixed one of the stylesheet.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $block_content HTML of the Navigation block.
 * @param array  $block         The block.
 * @return string HTML of the Navigation block.
 */
function _wp_render_menu_button_size( $block_content, $block ) {
	$query     = _wp_get_menu_button_query( $block['attrs'] );
	$processor = new WP_HTML_Tag_Processor( $block_content );
	if ( ! $query || empty( $block['attrs']['menuButtonAt'] ) || 'all' === $query || ! $processor->next_tag() ) {
		return $block_content;
	}

	$id = wp_unique_prefixed_id( 'menu-button-' );
	$processor->set_attribute( 'data-menu-button', $id );
	$menu      = "[data-menu-button=\"{$id}\"][data-menu-button]";
	$container = "{$menu} .wp-block-navigation__responsive-container:not(.is-menu-open)";
	$css       = "{$menu} .wp-block-navigation__responsive-container-open{display:none}"
		. "{$container}{display:block;width:100%;position:relative;z-index:auto;background-color:inherit}"
		. "{$container} .wp-block-navigation__responsive-container-close{display:none}"
		. "@media {$query}{{$menu} .wp-block-navigation__responsive-container-open{display:flex}{$container}{display:none}}";
	return $processor->get_updated_html() . "<style>{$css}</style>";
}
add_filter( 'render_block_core/navigation', '_wp_render_menu_button_size', 20, 2 );

/**
 * Marks a block that moves into the menu.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $block_content HTML of the block.
 * @param array  $block         The block.
 * @return string HTML of the block.
 */
function _wp_mark_block_for_menu( $block_content, $block ) {
	if ( true !== ( $block['attrs']['metadata']['placeInMenu'] ?? null ) ) {
		return $block_content;
	}
	$processor = new WP_HTML_Tag_Processor( $block_content );
	if ( $processor->next_tag() ) {
		$processor->set_attribute( 'data-in-menu', true );
	}
	return $processor->get_updated_html();
}
add_filter( 'render_block', '_wp_mark_block_for_menu', 10, 2 );

/**
 * Remembers where the menu of the template part that renders is behind a button.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string      $event `start` or `end` of a template part, or `menu` for a Navigation block in it.
 * @param string|null $query The media query of the menu.
 * @return string|null At the end, the query of the first menu in the template part.
 */
function _wp_follow_menu_of_part( $event, $query = null ) {
	// A template part can have others in it.
	static $parts = array();

	if ( 'end' === $event ) {
		return array_pop( $parts );
	}
	if ( 'start' === $event ) {
		$parts[] = null;
	} elseif ( $parts ) {
		$parts[ array_key_last( $parts ) ] ??= $query;
	}

	return null;
}

add_filter(
	'render_block_data',
	static function ( $parsed_block ) {
		if ( 'core/template-part' === $parsed_block['blockName'] ) {
			_wp_follow_menu_of_part( 'start' );
		}
		return $parsed_block;
	}
);
add_filter(
	'render_block_core/navigation',
	static function ( $block_content, $block ) {
		_wp_follow_menu_of_part( 'menu', _wp_get_menu_button_query( $block['attrs'] ) );
		return $block_content;
	},
	10,
	2
);

/**
 * Adds the CSS and the script that move the blocks of a header into its menu.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $block_content HTML of the template part.
 * @return string HTML of the template part.
 */
function _wp_render_menu_place( $block_content ) {
	$menu_query = _wp_follow_menu_of_part( 'end' );
	$processor  = new WP_HTML_Tag_Processor( $block_content );
	if ( ! $menu_query || ! str_contains( $block_content, ' data-in-menu' ) || is_feed() || ! $processor->next_tag() ) {
		return $block_content;
	}

	$id = wp_unique_prefixed_id( 'menu-part-' );
	$processor->set_attribute( 'data-menu-part', $id );
	$css    = '@media (scripting: enabled){@media ' . $menu_query . "{[data-menu-part=\"{$id}\"] [data-in-menu]:not(.wp-block-navigation__place > *){display:none!important}}}";
	$script = trim( (string) file_get_contents( ABSPATH . WPINC . '/js/menu-place' . wp_scripts_get_suffix() . '.js' ) );
	return $processor->get_updated_html() . "<style>{$css}</style>" . wp_get_inline_script_tag( $script, array( 'data-part' => $id ) );
}
add_filter( 'render_block_core/template-part', '_wp_render_menu_place', 100 );
