<?php
/**
 * States that a block declares itself, such as an open accordion item.
 *
 * A block says in its `block.json` how to recognize the state:
 *
 *     "selectors": { "states": { "-open": "[aria-expanded=\"true\"]" } },
 *     "supports": { "states": { "-open": { "label": "Open" } } }
 *
 * The state then has styles of its own, under the same name: in `theme.json`, in the global
 * styles, and in the `style` attribute of a single block. The selector should ask for what
 * the block already tells assistive technology. So a design cannot show a state that a
 * screen reader does not know.
 *
 * A selector can be for two things, and starts in the same way as the other `selectors`:
 *
 * - The block itself is in the state: `.wp-block-tests-menu[aria-expanded="true"]`, or
 *   `.wp-block-navigation .current-menu-item`. The class of the block can be left out in
 *   front of `[` and `:`, as in `:has(> button[aria-expanded="true"])`.
 * - Something in the block is: `.wp-block-tab-list button[aria-selected="true"]`, or
 *   `> button[aria-selected="true"]`. All styles of the state are for that element then.
 *
 * The editor does the same in `packages/block-editor/src/hooks/custom-states.ts`.
 *
 * @package WordPress
 */

/**
 * Gets the states that a block type declares.
 *
 * @since 7.3.0
 *
 * @param WP_Block_Type|null $block_type The block type.
 * @return array[] {
 *     States by name, such as `-open`.
 *
 *     @type string $selector Selector of what is in the state.
 *     @type bool   $is_inner Whether that is an element in the block, and not the block itself.
 *     @type string $label    Name for people.
 * }
 */
function wp_get_block_custom_states( $block_type ) {
	$selectors = $block_type->selectors['states'] ?? null;
	if ( ! is_array( $selectors ) ) {
		return array();
	}

	$states = array();
	$root   = is_string( $block_type->selectors['root'] ?? null ) ? $block_type->selectors['root'] : '.' . wp_get_block_default_classname( $block_type->name );
	foreach ( $selectors as $name => $selector ) {
		if ( ! is_string( $name ) || ! preg_match( '/^-[a-z][a-z0-9-]*$/', $name ) || ! is_string( $selector ) || '' === trim( $selector ) ) {
			continue;
		}

		$parts    = array();
		$is_inner = false;
		foreach ( wp_split_selector_list( $selector ) as $part ) {
			$part = trim( $part );
			if ( '[' === $part[0] || ':' === $part[0] ) {
				$part = $root . $part;
			} elseif ( '>' === $part[0] ) {
				$part = "$root $part";
			}
			$is_inner = $is_inner || _wp_is_selector_inside_of( $part, $root );
			$parts[]  = $part;
		}

		$label           = $block_type->supports['states'][ $name ]['label'] ?? null;
		$states[ $name ] = array(
			'selector' => implode( ', ', $parts ),
			'is_inner' => $is_inner,
			'label'    => is_string( $label ) && $label ? $label : _wp_get_block_custom_state_label( $name ),
		);
	}

	return $states;
}

/**
 * Checks if a selector starts with a block, and is for an element inside of it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $selector The selector.
 * @param string $root     Selector of the block.
 * @return bool Whether it is for something in the block.
 */
function _wp_is_selector_inside_of( $selector, $root ) {
	if ( ! preg_match( '/^' . preg_quote( $root, '/' ) . '(?![-\w])/', $selector ) ) {
		return false;
	}

	$depth = 0;
	foreach ( str_split( substr( $selector, strlen( $root ) ) ) as $char ) {
		if ( '(' === $char || '[' === $char ) {
			++$depth;
		} elseif ( ')' === $char || ']' === $char ) {
			--$depth;
		} elseif ( 0 === $depth && str_contains( " >+~\t\n", $char ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Gets the label of a state that its block does not name.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $name Name of the state, such as `-open`.
 * @return string The label.
 */
function _wp_get_block_custom_state_label( $name ) {
	$labels = array(
		'-current'    => _x( 'Current', 'state of a block' ),
		'-open'       => _x( 'Open', 'state of a block' ),
		'-no-results' => __( 'No results' ),
	);

	return $labels[ $name ] ?? ucfirst( trim( str_replace( '-', ' ', $name ) ) );
}

/**
 * Gets the selector that scopes the class of a single block to one of its states.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $class_selector Selector of the single block, such as `.wp-states-1a2b3c4d`.
 * @param array  $state          The state, from `wp_get_block_custom_states()`.
 * @param string $feature        Selector of the block type for a feature, or an empty string.
 * @param string $pseudo         Pseudo state inside of the state, or an empty string.
 * @param string $block_name     Name of the block type.
 * @return string The selector.
 */
function _wp_build_custom_state_selector( $class_selector, $state, $feature, $pseudo, $block_name ) {
	if ( $state['is_inner'] ) {
		return wp_build_state_selector( $class_selector, $state['selector'], $pseudo, $block_name );
	}

	return wp_build_state_selector( "{$class_selector}:is({$state['selector']})", $feature, $pseudo, $block_name );
}

/**
 * Gets the CSS rules for the states of a single block that its type declares.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array         $style         Style object that can have the states, of the block or of a screen size.
 * @param WP_Block_Type $block_type    The block type.
 * @param string[]      $pseudo_states Pseudo states that the block supports.
 * @param string|null   $rules_group   A media query, or null.
 * @param array         $base_style    Styles that the state is on top of.
 * @return array[] Rules, as `wp_get_block_state_style_rules()` returns them, with the `custom_state`.
 */
function _wp_get_custom_state_style_rules( $style, $block_type, $pseudo_states, $rules_group, $base_style ) {
	$rules = array();
	foreach ( wp_get_block_custom_states( $block_type ) as $name => $state ) {
		if ( empty( $style[ $name ] ) || ! is_array( $style[ $name ] ) ) {
			continue;
		}

		$root_style  = wp_get_root_state_style( $style[ $name ], array_merge( array( 'elements' ), $pseudo_states ) );
		$state_rules = wp_get_block_state_style_rules( array( '' => $root_style ), $block_type, $rules_group, $base_style );
		foreach ( $pseudo_states as $pseudo_state ) {
			if ( empty( $style[ $name ][ $pseudo_state ] ) || ! is_array( $style[ $name ][ $pseudo_state ] ) ) {
				continue;
			}
			$state_rules = array_merge(
				$state_rules,
				wp_get_block_state_style_rules(
					array( $pseudo_state => $style[ $name ][ $pseudo_state ] ),
					$block_type,
					$rules_group,
					wp_merge_state_style_objects( $base_style, $root_style )
				)
			);
		}

		foreach ( $state_rules as $rule ) {
			$rules[] = $rule + array( 'custom_state' => $state );
		}
	}

	return $rules;
}

/**
 * Hides a block while a block around it is in a state.
 *
 * It is in `metadata.blockVisibility`, next to the screen sizes, by the name of the block type
 * that has the state: `"states": { "core/query": { "-no-results": false } }`. With `true`, the
 * block only shows in that state, such as the message of a form that has an error. With several of
 * these, one is enough. The styles decide, so a script can change the state later.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $block_content HTML of the block.
 * @param mixed  $config        The states, by block type. False hides the block, and true hides it in all others.
 * @return string HTML with classes for these states. Empty when the block only shows in states that do not exist.
 */
function _wp_hide_block_in_states( $block_content, $config ) {
	if ( ! is_array( $config ) || ! $block_content ) {
		return $block_content;
	}

	$class_names = array();
	$css_rules   = array();
	$shown_in    = array();
	$is_limited  = false;
	foreach ( $config as $block_name => $states ) {
		$declared = is_array( $states ) ? wp_get_block_custom_states( WP_Block_Type_Registry::get_instance()->get_registered( $block_name ) ) : array();
		// A size of the space, such as `@narrow`, can only hide a block.
		$is_limited = $is_limited || ( is_array( $states ) && array_any( $states, static fn( $shows, $name ) => true === $shows && ! str_starts_with( $name, '@' ) ) );

		foreach ( $declared as $name => $state ) {
			if ( ! is_bool( $states[ $name ] ?? null ) || $state['is_inner'] ) {
				continue;
			}
			if ( $states[ $name ] ) {
				// Without `:is()`, because Safari does not notice when a `:has()` in it changes.
				foreach ( wp_split_selector_list( $state['selector'] ) as $selector ) {
					$shown_in[] = trim( $selector ) . ' *';
				}
				continue;
			}
			$class_name    = 'wp-block-hidden-' . sanitize_html_class( str_replace( '/', '-', $block_name ) . $name );
			$class_names[] = $class_name;
			$css_rules[]   = array(
				'selector'     => ":is({$state['selector']}) .$class_name",
				'declarations' => array( 'display' => 'none !important' ),
			);
		}

		// The space of the block around this one, such as `@narrow`.
		foreach ( is_array( $states ) ? WP_Viewport_Sizes::get_containers( wp_get_global_settings( array( 'viewport' ) ) ) : array() as $name => $size ) {
			if ( false !== ( $states[ "@{$name}" ] ?? null ) ) {
				continue;
			}
			$class_name    = 'wp-block-hidden-' . sanitize_html_class( str_replace( '/', '-', $block_name ) . "-in-{$name}" );
			$class_names[] = $class_name;
			$css_rules[]   = array(
				'selector'     => ".$class_name",
				'declarations' => array( 'display' => 'none !important' ),
				'rules_group'  => $size['media_query'],
			);
		}
	}
	// A message for a state never shows without it, also when the plugin with the state is gone.
	if ( $is_limited && ! $shown_in ) {
		return '';
	}
	if ( $shown_in ) {
		$selector      = ':not(' . implode( ', ', $shown_in ) . ')';
		$class_name    = 'wp-block-hidden-unless-' . substr( md5( $selector ), 0, 8 );
		$class_names[] = $class_name;
		$css_rules[]   = array(
			'selector'     => ".$class_name$selector",
			'declarations' => array( 'display' => 'none !important' ),
		);
	}
	if ( ! $css_rules ) {
		return $block_content;
	}

	wp_style_engine_get_stylesheet_from_css_rules(
		$css_rules,
		array(
			'context'  => 'block-supports',
			'prettify' => false,
		)
	);

	$processor = new WP_HTML_Tag_Processor( $block_content );
	if ( $processor->next_tag() ) {
		$processor->add_class( implode( ' ', $class_names ) );
	}

	return $processor->get_updated_html();
}

/**
 * Lets a block know the width of its space, when its styles or what is hidden in it depend on it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $block_content Rendered block.
 * @param array  $block         The block.
 * @return string The block, with a class if it needs one.
 */
function _wp_render_block_space_support( $block_content, $block ) {
	$style = $block['attrs']['style'] ?? null;
	// Most blocks have neither, so this has to be quick.
	$has_styles = is_array( $style ) && preg_grep( '/^@/', array_keys( $style ) );
	$is_around  = ! empty( $block['innerBlocks'] ) && is_string( $block['blockName'] ) && str_contains( $block_content, 'wp-block-hidden-' );
	if ( ! $has_styles && ! $is_around ) {
		return $block_content;
	}

	$is_styled = false;
	$is_hiding = false;
	foreach ( WP_Viewport_Sizes::get_containers( wp_get_global_settings( array( 'viewport' ) ) ) as $name => $size ) {
		$hidden_class = 'wp-block-hidden-' . sanitize_html_class( str_replace( '/', '-', (string) $block['blockName'] ) . "-in-{$name}" );
		$is_styled    = $is_styled || ( $has_styles && ! empty( $style[ "@{$name}" ] ) );
		$is_hiding    = $is_hiding || ( $is_around && str_contains( $block_content, $hidden_class ) );
	}

	/*
	 * What is hidden belongs to the closest block around it that has styles for the size, and
	 * otherwise to the closest one of its type. A block without a layout, such as an image, is
	 * the same: a picture in a card follows the space of the card. Inner blocks render first, so
	 * a block takes both over from the ones in it.
	 */
	$block_type = WP_Block_Type_Registry::get_instance()->get_registered( $block['blockName'] );
	$has_layout = 'core/media-text' === $block['blockName'] || block_has_support( $block_type, 'layout' );
	if ( $is_styled && ! $has_layout ) {
		$is_styled = false;
		$is_hiding = true;
	}
	$has_closer_one = $is_hiding && str_contains( $block_content, 'wp-follows-space' );
	$processor      = new WP_HTML_Tag_Processor( $block_content );
	if ( ( ! $is_styled && ( ! $is_hiding || $has_closer_one ) ) || ! $processor->next_tag() ) {
		return $block_content;
	}

	$processor->add_class( $is_styled ? 'wp-in-space' : 'wp-follows-space' );
	while ( $is_styled && $has_closer_one && $processor->next_tag( array( 'class_name' => 'wp-follows-space' ) ) ) {
		$processor->remove_class( 'wp-follows-space' );
	}
	if ( ! wp_style_is( 'wp-block-space', 'registered' ) ) {
		wp_register_style( 'wp-block-space', false );
		wp_add_inline_style( 'wp-block-space', WP_Viewport_Sizes::get_container_css( ':is(.wp-in-space, .wp-follows-space)' ) );
	}
	wp_enqueue_style( 'wp-block-space' );
	return $processor->get_updated_html();
}
add_filter( 'render_block', '_wp_render_block_space_support', 20, 2 );
