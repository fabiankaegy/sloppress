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
 *     "style": { "@mobile": { "displayAs": "accordion" } }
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
 *     @type array<string, string> $sizes Other forms, by size, such as `@mobile`. The last one that matches counts.
 * }
 */
function wp_get_block_display_as( $block_name, $style ) {
	$forms = wp_get_block_forms( WP_Block_Type_Registry::get_instance()->get_registered( $block_name ) );
	if ( count( $forms ) < 2 ) {
		return null;
	}

	$theme_json = WP_Theme_JSON_Resolver::get_merged_data()->get_raw_data();
	$layers     = array( $theme_json['styles']['blocks'][ $block_name ] ?? null, $style );
	$get_form   = static function ( $size = null ) use ( $layers, $forms ) {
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
	foreach ( array_keys( WP_Theme_JSON::get_viewport_media_queries( $theme_json['settings']['viewport'] ?? null ) ) as $size ) {
		$sizes[ $size ] = $get_form( $size );
	}
	$sizes = array_filter( $sizes );

	return array( $default ) === array_unique( array( $form, ...array_values( $sizes ) ) ) ? null : array(
		'form'  => $form,
		'sizes' => $sizes,
	);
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
	foreach ( array_intersect_key( WP_Theme_JSON::get_viewport_media_queries( $settings ), $display_as['sizes'] ) as $size => $query ) {
		$css .= "{$query}{{$selector}{--wp--display-as:{$display_as['sizes'][ $size ]}}}";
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
	if ( ! $block_content || ! is_string( $block['blockName'] ) || ! block_has_support( WP_Block_Type_Registry::get_instance()->get_registered( $block['blockName'] ), 'displayAs' ) ) {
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
// After the filters that change the first element of a block.
add_filter( 'render_block', '_wp_render_display_as_support', 30, 2 );
