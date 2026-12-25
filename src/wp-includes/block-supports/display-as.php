<?php
/**
 * Blocks that are another thing in another space, such as tabs that are an accordion on a phone.
 *
 * A block names its forms in `block.json`. The first one is the default:
 *
 *     "supports": {
 *         "displayAs": {
 *             "tabs": { "label": "Tabs" },
 *             "accordion": { "label": "Accordion" }
 *         }
 *     }
 *
 * Which one shows is a style, for one block and for all of them in `theme.json`:
 *
 *     "style": { "@tablet": { "displayAs": "accordion" } }
 *
 * It also counts for all smaller sizes that have no form of their own.
 *
 * The page has the block once. CSS can change how it looks, but not what it is for assistive
 * technology and the keyboard. So CSS decides about the form, in the same media or container
 * query as all other styles for that size, and a small script reads the result right after the
 * block, before the browser paints it. The block then has the form in `data-display-as`, for
 * its CSS, and the event `wp-display-as` says that it changed, for its script. Without
 * JavaScript there is no attribute, and the HTML of the block has to be right on its own.
 *
 * The editor does the same in `packages/block-editor/src/hooks/display-as.ts`.
 *
 * @package WordPress
 */

/**
 * Gets the forms that a block type has.
 *
 * @since 7.3.0
 *
 * @param WP_Block_Type|null $block_type The block type.
 * @return array<string, string> Labels by name. The first one is the default.
 */
function wp_get_block_forms( $block_type ) {
	$forms = array();
	foreach ( (array) ( $block_type->supports['displayAs'] ?? array() ) as $name => $form ) {
		if ( is_string( $name ) && preg_match( '/^[a-z][a-z0-9-]*$/D', $name ) ) {
			$label          = $form['label'] ?? null;
			$forms[ $name ] = is_string( $label ) && $label ? $label : ucfirst( str_replace( '-', ' ', $name ) );
		}
	}

	return $forms;
}

/**
 * Gets which form a block has in which space.
 *
 * @since 7.3.0
 *
 * @param string $block_name Name of the block type.
 * @param mixed  $style      The `style` attribute of the block.
 * @return array|null {
 *     The forms, or null if the block always has its default form.
 *
 *     @type string                $form  The form, when no size matches.
 *     @type array<string, string> $sizes Other forms, by size, such as `@mobile`. Each one also counts for smaller
 *                                        sizes that have none.
 * }
 */
function wp_get_block_display_as( $block_name, $style ) {
	$forms = wp_get_block_forms( WP_Block_Type_Registry::get_instance()->get_registered( $block_name ) );
	if ( count( $forms ) < 2 ) {
		return null;
	}

	$layers     = array( _wp_get_display_as_of_theme()[ $block_name ] ?? array(), is_array( $style ) ? $style : array() );
	$has_choice = static fn( $styles ) => isset( $styles['displayAs'] ) || array_filter( $styles, static fn( $size ) => isset( $size['displayAs'] ) );
	// Most blocks have none, so this has to be quick.
	if ( ! array_filter( $layers, $has_choice ) ) {
		return null;
	}

	$get_form = static function ( $size = null ) use ( $layers, $forms ) {
		$form = null;
		foreach ( $layers as $layer ) {
			$value = $size ? ( $layer[ $size ]['displayAs'] ?? null ) : ( $layer['displayAs'] ?? null );
			$form  = is_string( $value ) && isset( $forms[ $value ] ) ? $value : $form;
		}
		return $form;
	};

	$default = array_key_first( $forms );
	$form    = $get_form() ?? $default;
	$sizes   = array();
	foreach ( array_keys( WP_Theme_JSON::get_viewport_media_queries( wp_get_global_settings( array( 'viewport' ) ) ) ) as $size ) {
		$sizes[ $size ] = $get_form( $size );
	}
	$sizes = array_filter( $sizes );

	return array( $default ) === array_unique( array( $form, ...array_values( $sizes ) ) ) ? null : array(
		'form'  => $form,
		'sizes' => $sizes,
	);
}

/**
 * Gets the forms that the theme and the global styles choose for all blocks of a type.
 *
 * @since 7.3.0
 * @access private
 *
 * @return array[] Styles by block type, with only `displayAs`.
 */
function _wp_get_display_as_of_theme() {
	$can_use_cached = ! wp_is_development_mode( 'theme' );
	$choices        = $can_use_cached ? wp_cache_get( 'wp_display_as', 'theme_json' ) : false;
	if ( is_array( $choices ) ) {
		return $choices;
	}

	$choices = array();
	$styles  = WP_Theme_JSON_Resolver::get_merged_data()->get_raw_data()['styles']['blocks'] ?? array();
	foreach ( $styles as $block_name => $style ) {
		$own   = array_intersect_key( $style, array( 'displayAs' => true ) );
		$sizes = array_filter( $style, static fn( $size, $name ) => str_starts_with( $name, '@' ) && isset( $size['displayAs'] ), ARRAY_FILTER_USE_BOTH );
		if ( $own || $sizes ) {
			$choices[ $block_name ] = $own + array_map( static fn( $size ) => array( 'displayAs' => $size['displayAs'] ), $sizes );
		}
	}
	if ( $can_use_cached ) {
		wp_cache_set( 'wp_display_as', $choices, 'theme_json' );
	}

	return $choices;
}

/**
 * Gets the CSS that decides about the form of a block.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $selector   Selector of the block.
 * @param array  $display_as The forms, from `wp_get_block_display_as()`.
 * @return string CSS.
 */
function _wp_get_display_as_css( $selector, $display_as ) {
	$settings = wp_get_global_settings( array( 'viewport' ) );
	$css      = "{$selector}{--wp--display-as:{$display_as['form']}}";
	if ( array_intersect_key( $display_as['sizes'], array_flip( array_map( static fn( $name ) => "@{$name}", array_keys( WP_Viewport_Sizes::get_containers( $settings ) ) ) ) ) ) {
		$css = WP_Viewport_Sizes::get_container_css( $selector ) . $css;
	}
	// From large to small, so that a smaller size with a form of its own wins. Spaces come last.
	foreach ( array_reverse( WP_Viewport_Sizes::get_all( $settings ) ) + array_reverse( WP_Viewport_Sizes::get_containers( $settings ) ) as $name => $size ) {
		$form = $display_as['sizes'][ "@{$name}" ] ?? null;
		if ( $form ) {
			$query = WP_Viewport_Sizes::get_query_up_to( $settings, "@{$name}" ) ?? $size['media_query'];
			$css  .= "{$query}{{$selector}{--wp--display-as:{$form}}}";
		}
	}

	return $css;
}

/**
 * Adds the CSS that decides about the form of a block, and the script that applies it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $block_content HTML of the block.
 * @param array  $block         The block.
 * @return string HTML of the block, the CSS and the script.
 */
function _wp_render_display_as_support( $block_content, $block ) {
	if ( ! $block_content ) {
		return $block_content;
	}
	$display_as = wp_get_block_display_as( $block['blockName'], $block['attrs']['style'] ?? null );
	$processor  = new WP_HTML_Tag_Processor( $block_content );
	// A feed has no JavaScript.
	if ( ! $display_as || is_feed() || ! $processor->next_tag() ) {
		return $block_content;
	}

	/*
	 * The script is in the page and not a file, because the block would show in another form until
	 * that is there. It is there for each block, because WordPress also renders blocks that are not
	 * on the page then. The same text again adds almost nothing to a compressed page.
	 */
	static $script = null;
	$script      ??= trim( (string) file_get_contents( ABSPATH . WPINC . '/js/display-as' . wp_scripts_get_suffix() . '.js' ) );

	// The CSS is next to the block, because a classic theme has the CSS of blocks at the end of the page.
	$id  = wp_unique_prefixed_id( 'wp-display-as-' );
	$css = _wp_get_display_as_css( "[data-wp-display-as=\"{$id}\"]", $display_as );
	if ( str_contains( $block_content, 'data-display-as-closed' ) ) {
		// Many themes do not show anything with `hidden`, and then the browser finds no text in it.
		$css .= '[data-display-as-closed][hidden="until-found"]{display:revert!important}';
	}
	if ( str_contains( $block_content, 'data-display-as-toggle' ) ) {
		static $toggle_css = null;
		$toggle_css      ??= trim( (string) file_get_contents( ABSPATH . WPINC . '/css/display-as' . wp_scripts_get_suffix() . '.css' ) );

		$css .= $toggle_css;
	}
	$processor->set_attribute( 'data-wp-display-as', $id );

	/*
	 * On a slow connection, the browser paints what is there, also when a block is not complete.
	 * What comes after the block is not there either, so nothing moves when it shows as a whole.
	 * This is a script that removes itself, because without scripts the block has to show, and
	 * themes have styles for the first element.
	 */
	$wait = 'document.getElementById("wp-display-as-css")||document.head.append(Object.assign(document.createElement("style"),{id:"wp-display-as-css",textContent:"[data-wp-display-as]:not([data-display-as]){display:none}"}));document.currentScript.remove();';

	return wp_get_inline_script_tag( $wait ) . $processor->get_updated_html() . "<style>{$css}</style>" . wp_get_inline_script_tag( $script, array( 'data-block' => $id ) );
}

/**
 * Lets `_wp_render_display_as_support()` run after everything else that changes a block.
 *
 * Many plugins change the first element of a block on `render_block_{$name}`, which comes after
 * `render_block`. That has to be the block, and not the script in front of it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $block_content HTML of the block.
 * @param array  $block         The block.
 * @return string The same HTML.
 */
function _wp_wait_for_display_as_support( $block_content, $block ) {
	if (
		is_string( $block['blockName'] ) &&
		! has_filter( "render_block_{$block['blockName']}", '_wp_render_display_as_support' ) &&
		block_has_support( WP_Block_Type_Registry::get_instance()->get_registered( $block['blockName'] ), 'displayAs' )
	) {
		add_filter( "render_block_{$block['blockName']}", '_wp_render_display_as_support', PHP_INT_MAX, 2 );
	}

	return $block_content;
}
add_filter( 'render_block', '_wp_wait_for_display_as_support', 10, 2 );

/**
 * Loads the styles of blocks behind a button into the editor.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_enqueue_display_as_editor_styles() {
	if ( is_admin() ) {
		wp_enqueue_style( 'wp-display-as', includes_url( 'css/display-as' . wp_scripts_get_suffix() . '.css' ), array(), get_bloginfo( 'version' ) );
	}
}
add_action( 'enqueue_block_assets', '_wp_enqueue_display_as_editor_styles' );

/**
 * Puts the blocks of a group behind a button, for the spaces where it has the form `button`.
 *
 * The heading of the group is the button then, and its text is in the page once: a script moves it
 * into the button. Where the group is open, there is no button, and the heading is only a heading.
 * That is also what the page has without JavaScript.
 *
 * It changes the block before it renders, because its HTML does not say where a block in it ends.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $parsed_block The block.
 * @return array The block.
 */
function _wp_prepare_group_behind_button( $parsed_block ) {
	if ( 'core/group' !== $parsed_block['blockName'] || empty( $parsed_block['innerBlocks'] ) || ! wp_get_block_display_as( 'core/group', $parsed_block['attrs']['style'] ?? null ) ) {
		return $parsed_block;
	}

	$content_id = wp_unique_prefixed_id( 'wp-block-group-content-' );
	$button     = '<button type="button" class="wp-display-as-toggle" aria-controls="' . $content_id . '" hidden data-display-as-only="button" data-display-as-toggle';
	$open       = '<div id="' . $content_id . '" class="wp-block-group__content" data-display-as-closed="button">';
	$chunks     = $parsed_block['innerContent'];
	$first      = array_search( null, $chunks, true );
	$last       = array_key_last( array_filter( $chunks, 'is_null' ) );
	$heading    = $parsed_block['innerBlocks'][0];

	array_splice( $chunks, $last + 1, 0, '</div>' );
	if (
		'core/heading' === $heading['blockName'] &&
		// A button cannot have a link in it, and a connected text replaces what is in the heading.
		! str_contains( $heading['innerHTML'], '<a ' ) &&
		empty( $heading['attrs']['metadata']['bindings'] ) &&
		count( $parsed_block['innerBlocks'] ) > 1 &&
		preg_match( '~^(\s*<h[1-6]\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>)(.*)(</h[1-6]>\s*)$~s', $heading['innerHTML'], $matches )
	) {
		$html = $matches[1] . $button . ' data-display-as-place-for="button"></button><span data-display-as-place="button">' . $matches[2] . '</span>' . $matches[3];

		$parsed_block['innerBlocks'][0]['innerHTML']    = $html;
		$parsed_block['innerBlocks'][0]['innerContent'] = array( $html );
		array_splice( $chunks, $first + 1, 0, $open );
	} else {
		$label = $parsed_block['attrs']['ariaLabel'] ?? $parsed_block['attrs']['metadata']['name'] ?? '';
		$label = is_string( $label ) && $label ? $label : __( 'Show more' );
		// A heading with a link stays, and the button is after it.
		$at = 'core/heading' === $heading['blockName'] && count( $parsed_block['innerBlocks'] ) > 1 ? $first + 1 : $first;
		array_splice( $chunks, $at, 0, $button . '>' . esc_html( $label ) . '</button>' . $open );
	}
	$parsed_block['innerContent'] = $chunks;

	return $parsed_block;
}
add_filter( 'render_block_data', '_wp_prepare_group_behind_button' );

/**
 * Gives the content of a group behind a button the layout of the group, and opens it when something in it is chosen.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $block_content HTML of the group.
 * @param array  $block         The group.
 * @return string HTML of the group.
 */
function _wp_render_group_behind_button( $block_content, $block ) {
	// The HTML can also have it from a group in this one.
	if ( ! $block_content || ! str_contains( implode( '', $block['innerContent'] ), 'data-display-as-closed="button"' ) ) {
		return $block_content;
	}

	$processor = new WP_HTML_Tag_Processor( $block_content );
	$processor->next_tag();
	$classes = preg_grep( '/^(is-(layout-|content-justification-|vertical$|horizontal$|nowrap$)|wp-container-|wp-block-group-is-layout-)/', iterator_to_array( $processor->class_list(), false ) );
	$processor->set_bookmark( 'group' );
	$processor->next_tag( array( 'class_name' => 'wp-block-group__content' ) );
	foreach ( $classes as $class_name ) {
		$processor->add_class( $class_name );
	}

	// Such as the filter for a category that the page shows, or the link to this page.
	while ( $processor->next_tag() ) {
		$current = $processor->get_attribute( 'aria-current' );
		if (
			( is_string( $current ) && 'false' !== $current ) ||
			'true' === $processor->get_attribute( 'aria-pressed' ) ||
			( 'INPUT' === $processor->get_tag() && 'checkbox' === $processor->get_attribute( 'type' ) && null !== $processor->get_attribute( 'checked' ) )
		) {
			$processor->seek( 'group' );
			$processor->set_attribute( 'data-display-as-open', true );
			break;
		}
	}

	return $processor->get_updated_html();
}
add_filter( 'render_block_core/group', '_wp_render_group_behind_button', 20, 2 );

/**
 * Lets the list open and close where the block is a dropdown, for example on a phone.
 *
 * Without JavaScript, the list is open, and there is no button.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $block_content HTML of the block.
 * @param array  $block         The block.
 * @return string HTML of the block.
 */
function _wp_render_table_of_contents_dropdown( $block_content, $block ) {
	$processor = new WP_HTML_Tag_Processor( $block_content );
	if ( ! wp_get_block_display_as( 'core/table-of-contents', $block['attrs']['style'] ?? null ) || ! $processor->next_tag( 'nav' ) ) {
		return $block_content;
	}

	$label   = (string) $processor->get_attribute( 'aria-label' );
	$list_id = wp_unique_prefixed_id( 'table-of-contents-' );
	$processor->next_tag();
	$processor->set_attribute( 'id', $list_id );
	$processor->set_attribute( 'data-display-as-closed', 'dropdown' );

	// The section that someone reads, on the button.
	wp_enqueue_script_module( '@wordpress/block-library/table-of-contents/view' );

	$button = sprintf(
		'<button type="button" class="wp-display-as-toggle wp-block-table-of-contents__toggle" aria-controls="%s" hidden data-display-as-only="dropdown" data-display-as-toggle="menu"><span class="wp-block-table-of-contents__label">%s</span></button>',
		esc_attr( $list_id ),
		esc_html( $label )
	);
	return (string) preg_replace_callback( '~^\s*<nav\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>~', static fn( $matches ) => $matches[0] . $button, $processor->get_updated_html(), 1 );
}
add_filter( 'render_block_core/table-of-contents', '_wp_render_table_of_contents_dropdown', 20, 2 );
