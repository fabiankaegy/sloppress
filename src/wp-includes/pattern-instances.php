<?php
/**
 * Options and slots of synced patterns.
 *
 * Both are defined on blocks in the pattern, in their `metadata`:
 *
 * - An option is a list of choices. Each block that takes part in it says what a
 *   choice changes: attributes, or whether the block is there at all. The first
 *   choice is the default, unless `default` has the value of another one. Instances
 *   only store the value of the choice, so the pattern stays in control of what the
 *   choice means.
 *   With the name of a `preset`, the label and the choices come from the theme, so that
 *   several patterns can have the same ones.
 * - A slot is a container that instances fill with their own blocks. What the
 *   pattern has in the container is the default. Slots go by their own name, or the
 *   block's. The type `free` is for any blocks. The type `repeat` is for items of the
 *   same kind, between `min` and `max` of them. An `optional` slot that is empty does
 *   not show at all.
 * - A slot can set options for the synced patterns in it, with their names in its
 *   `sharedOptions`. The instance stores the choice like the ones of its own options.
 *
 * Only the editor enforces what a slot accepts. A pattern can change that later, and
 * blocks that someone added must not disappear from the site then.
 *
 * The editor does the same in `packages/block-library/src/block/instance.ts`.
 *
 * @package WordPress
 */

/**
 * Collects the options that the blocks of a pattern define.
 *
 * Several blocks can take part in the same option. The first one that lists a
 * choice also gives it its position and its label.
 *
 * @param array[] $blocks  Parsed blocks.
 * @param array   $options Optional. Options that were found before. Default empty array.
 * @return array Options by name, each with a `label`, a `default`, and with `choices`,
 *               which are labels by value.
 */
function wp_get_pattern_options( $blocks, $options = array() ) {
	foreach ( $blocks as $block ) {
		foreach ( _wp_get_block_pattern_options( $block ) as $name => $option ) {
			$options[ $name ]            ??= array(
				'label'   => $option['label'] ?? $name,
				'default' => null,
				'choices' => array(),
			);
			$options[ $name ]['default'] ??= $option['default'] ?? null;
			foreach ( $option['choices'] as $choice ) {
				$options[ $name ]['choices'][ $choice['value'] ] ??= $choice['label'] ?? $choice['value'];
			}
		}

		// Blocks in a slot belong to the instance, once it has its own.
		if ( ! _wp_get_pattern_slot( $block ) ) {
			$options = wp_get_pattern_options( $block['innerBlocks'], $options );
		}
	}

	return $options;
}

/**
 * Applies the options and the slots of an instance to the blocks of its pattern.
 *
 * @param array[]  $blocks  Parsed blocks of the pattern.
 * @param string[] $values  Values of the chosen options by name. Unknown values are ignored.
 * @param array[]  $slots   Parsed blocks by slot name. Slots that are not in here keep their default.
 * @return array[] Parsed blocks.
 */
function wp_apply_pattern_instance( $blocks, $values, $slots ) {
	$options = wp_get_pattern_options( $blocks );
	$chosen  = array();
	foreach ( $options as $name => $option ) {
		$chosen[ $name ] = (string) array_key_first( $option['choices'] );
		foreach ( array( $values[ $name ] ?? null, $option['default'] ) as $value ) {
			if ( is_string( $value ) && isset( $option['choices'][ $value ] ) ) {
				$chosen[ $name ] = $value;
				break;
			}
		}
	}

	return array_values( _wp_apply_pattern_instance( $blocks, $chosen, $slots, $values ) );
}

/**
 * Applies options and slots to a list of blocks.
 *
 * @access private
 *
 * @param array[]  $blocks Parsed blocks.
 * @param string[] $chosen Values by option name.
 * @param array[]  $slots  Parsed blocks by slot name.
 * @param string[] $values What the instance stores, which has the shared options too.
 * @return array[] Parsed blocks with their previous keys, without the hidden ones.
 */
function _wp_apply_pattern_instance( $blocks, $chosen, $slots, $values ) {
	foreach ( $blocks as $key => $block ) {
		$block = _wp_apply_pattern_options( $block, $chosen );
		if ( null === $block ) {
			unset( $blocks[ $key ] );
			continue;
		}

		$slot = _wp_get_pattern_slot( $block );
		if ( ! $slot ) {
			$inner_blocks = _wp_apply_pattern_instance( $block['innerBlocks'], $chosen, $slots, $values );
			$index        = 0;

			// Remove the positions of hidden blocks.
			$block['innerContent'] = array_values(
				array_filter(
					$block['innerContent'],
					static function ( $chunk ) use ( $inner_blocks, &$index ) {
						return null !== $chunk || isset( $inner_blocks[ $index++ ] );
					}
				)
			);
			$block['innerBlocks']  = array_values( $inner_blocks );
		} else {
			$inner_blocks = $slots[ $slot['name'] ] ?? $block['innerBlocks'];
			if ( ! $inner_blocks && ! empty( $slot['optional'] ) ) {
				unset( $blocks[ $key ] );
				continue;
			}

			$shared = array();
			foreach ( array_filter( (array) ( $slot['sharedOptions'] ?? array() ), 'is_string' ) as $name ) {
				// By default, all of them are like the first one that the pattern has.
				$shared[ $name ] = $chosen[ $name ] ?? $values[ $name ] ?? _wp_get_first_pattern_choice( $block['innerBlocks'], $name );
			}
			if ( $shared ) {
				$inner_blocks = _wp_share_pattern_options( $inner_blocks, $shared );
			}
			if ( $inner_blocks !== $block['innerBlocks'] ) {
				$block = _wp_fill_pattern_slot( $block, $inner_blocks );
			}
		}

		$blocks[ $key ] = $block;
	}

	return $blocks;
}

/**
 * Gets the choice that the first synced pattern in some blocks has.
 *
 * @access private
 *
 * @param array[] $blocks Parsed blocks.
 * @param string  $name   Name of the option.
 * @return string|null Value of the choice, or null for the default of the pattern.
 */
function _wp_get_first_pattern_choice( $blocks, $name ) {
	foreach ( $blocks as $block ) {
		if ( 'core/block' === $block['blockName'] ) {
			return $block['attrs']['options'][ $name ] ?? null;
		}
	}

	return null;
}

/**
 * Sets options for the synced patterns in a slot.
 *
 * @access private
 *
 * @param array[] $blocks Parsed blocks of the slot.
 * @param array   $shared Values by option name. Null means the default of the pattern.
 * @return array[] Parsed blocks.
 */
function _wp_share_pattern_options( $blocks, $shared ) {
	foreach ( $blocks as &$block ) {
		if ( 'core/block' === $block['blockName'] ) {
			// What it has in its own slots is up to its pattern.
			$block['attrs']['options'] = $shared + (array) ( $block['attrs']['options'] ?? array() );
		} else {
			$block['innerBlocks'] = _wp_share_pattern_options( $block['innerBlocks'], $shared );
		}
	}

	return $blocks;
}

/**
 * Replaces the inner blocks of a container.
 *
 * @access private
 *
 * @param array   $block        Parsed block.
 * @param array[] $inner_blocks Parsed blocks to put into it.
 * @return array Parsed block.
 */
function _wp_fill_pattern_slot( $block, $inner_blocks ) {
	$positions = array_keys( $block['innerContent'], null, true );
	if ( $positions ) {
		$before = implode( '', array_slice( $block['innerContent'], 0, $positions[0] ) );
		$after  = implode( '', array_slice( $block['innerContent'], end( $positions ) + 1 ) );
	} else {
		// The container is empty, so its content goes in front of the last closing tag.
		$html   = implode( '', $block['innerContent'] );
		$end    = strrpos( $html, '</' );
		$end    = false === $end ? strlen( $html ) : $end;
		$before = substr( $html, 0, $end );
		$after  = substr( $html, $end );
	}

	$block['innerBlocks']  = $inner_blocks;
	$block['innerContent'] = array( $before, ...array_fill( 0, count( $inner_blocks ), null ), $after );

	return $block;
}

/**
 * Applies the chosen options to one block.
 *
 * @access private
 *
 * @param array    $block  Parsed block.
 * @param string[] $chosen Values by option name.
 * @return array|null Parsed block, or null if a choice hides it.
 */
function _wp_apply_pattern_options( $block, $chosen ) {
	$changed = $block;
	$names   = array();
	foreach ( _wp_get_block_pattern_options( $block ) as $name => $option ) {
		foreach ( $option['choices'] as $choice ) {
			if ( (string) $choice['value'] !== $chosen[ $name ] ) {
				continue;
			}
			if ( ! empty( $choice['hidden'] ) ) {
				return null;
			}

			$changes          = (array) ( $choice['attributes'] ?? array() );
			$changed['attrs'] = _wp_apply_pattern_changes( $changed['attrs'], $changes );
			$names            = array_merge( $names, array_keys( $changes ) );
		}
	}

	return $names ? _wp_update_static_block_wrapper( $changed, $block, array_unique( $names ) ) : $block;
}

/**
 * Applies the changes of a choice to the attributes of a block.
 *
 * Objects are merged, so that a choice which changes the background does not hold on to
 * the padding that the block had at the time.
 *
 * @access private
 *
 * @param array $attributes Attributes of the block.
 * @param array $changes    Values to change. Null removes one.
 * @return array Changed attributes.
 */
function _wp_apply_pattern_changes( $attributes, $changes ) {
	foreach ( $changes as $key => $change ) {
		$current   = $attributes[ $key ] ?? null;
		$is_object = is_array( $current ) && ! array_is_list( $current );
		// An empty object is decoded as an empty list.
		if ( is_array( $change ) && ( ! array_is_list( $change ) || ( ! $change && $is_object ) ) ) {
			$change = _wp_apply_pattern_changes( $is_object ? $current : array(), $change );
			$change = $change ? $change : null;
		}

		if ( null === $change ) {
			unset( $attributes[ $key ] );
		} else {
			$attributes[ $key ] = $change;
		}
	}

	return $attributes;
}

/**
 * Updates the saved HTML of a block after its attributes changed.
 *
 * The editor saves the classes and styles of block supports into the HTML of static
 * blocks. This works out what they are before and after the change, and applies the
 * difference to the first tag. It leaves everything else in the HTML alone.
 *
 * @access private
 *
 * @param array    $block    Parsed block with its new attributes.
 * @param array    $previous Parsed block with the attributes that its HTML was saved with.
 * @param string[] $changed  Names of the changed attributes.
 * @return array Parsed block.
 */
function _wp_update_static_block_wrapper( $block, $previous, $changed ) {
	$processor = new WP_HTML_Tag_Processor( (string) ( $block['innerContent'][0] ?? '' ) );
	if ( ! $processor->next_tag() ) {
		// Dynamic blocks without saved HTML read their attributes when they render.
		return $block;
	}

	$supported = array( 'align', 'backgroundColor', 'borderColor', 'className', 'fontFamily', 'fontSize', 'gradient', 'layout', 'metadata', 'style', 'textColor' );
	if ( 'core/media-text' === $block['blockName'] ) {
		array_push( $supported, 'mediaPosition', 'mediaWidth', 'verticalAlignment' );
	}
	$unsupported = array_diff( $changed, $supported );
	if ( $unsupported || _wp_block_saves_own_styles( $block['blockName'] ) ) {
		$saved = _wp_save_static_block( $block, $previous );
		if ( $saved ) {
			return $saved;
		}
	}
	if ( $unsupported ) {
		_doing_it_wrong(
			__FUNCTION__,
			sprintf(
				/* translators: 1: Attribute names, 2: Block name. */
				esc_html__( 'A pattern option cannot change %1$s of the block %2$s, because the change would only show in the editor.' ),
				esc_html( implode( ', ', $unsupported ) ),
				esc_html( $block['blockName'] )
			),
			'7.3.0'
		);
	}

	$before = _wp_get_static_block_wrapper( $previous );
	$after  = _wp_get_static_block_wrapper( $block );

	foreach ( array_diff( $before['classes'], $after['classes'] ) as $class ) {
		$processor->remove_class( $class );
	}
	foreach ( array_diff( $after['classes'], $before['classes'] ) as $class ) {
		$processor->add_class( $class );
	}

	if ( $before['styles'] !== $after['styles'] ) {
		$styles = array_merge(
			array_diff_key( _wp_parse_style_attribute( (string) $processor->get_attribute( 'style' ) ), $before['styles'] ),
			$after['styles']
		);
		if ( $styles ) {
			$declarations = array();
			foreach ( $styles as $property => $value ) {
				$declarations[] = "$property:$value";
			}
			$processor->set_attribute( 'style', implode( ';', $declarations ) );
		} else {
			$processor->remove_attribute( 'style' );
		}
	}

	$block['innerContent'][0] = $processor->get_updated_html();

	return $block;
}

/**
 * Determines whether a block puts some of its classes and styles into its HTML itself.
 *
 * A button has its colors on the link, for example. The block supports in PHP leave these out.
 *
 * @access private
 *
 * @param string $name Name of the block type.
 * @return bool Whether it does.
 */
function _wp_block_saves_own_styles( $name ) {
	$block_type = WP_Block_Type_Registry::get_instance()->get_registered( $name );
	foreach ( (array) ( $block_type->supports ?? array() ) as $support ) {
		if ( is_array( $support ) && ! empty( $support['__experimentalSkipSerialization'] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Creates the HTML of a static block again after its attributes changed, like the editor does.
 *
 * @access private
 *
 * @param array $block    Parsed block with its new attributes.
 * @param array $previous Parsed block with the attributes that its HTML was saved with.
 * @return array|null Parsed block, or null if PHP does not know how to save it.
 */
function _wp_save_static_block( $block, $previous ) {
	$changes = $block['attrs'] + array_fill_keys( array_keys( $previous['attrs'] ), null );
	foreach ( $previous['attrs'] as $name => $value ) {
		if ( $changes[ $name ] === $value ) {
			unset( $changes[ $name ] );
		}
	}
	$markup = WP_Block_Markup::change_attributes( serialize_block( $previous ), $changes );

	return is_wp_error( $markup ) ? null : parse_blocks( $markup )[0];
}

/**
 * Gets the classes and styles that a static block has on its wrapper because of its attributes.
 *
 * @access private
 *
 * @param array $block Parsed block.
 * @return array {
 *     @type string[] $classes Class names.
 *     @type string[] $styles  CSS values by property.
 * }
 */
function _wp_get_static_block_wrapper( $block ) {
	$parent                             = WP_Block_Supports::$block_to_render;
	WP_Block_Supports::$block_to_render = $block;
	$attributes                         = WP_Block_Supports::get_instance()->apply_block_supports();
	WP_Block_Supports::$block_to_render = $parent;

	$classes = preg_split( '/\s+/', $attributes['class'] ?? '', -1, PREG_SPLIT_NO_EMPTY );
	$styles  = _wp_parse_style_attribute( $attributes['style'] ?? '' );

	// The position of the media is only a class and a style too. CSS puts it on its side.
	if ( 'core/media-text' === $block['blockName'] ) {
		$is_right = 'right' === ( $block['attrs']['mediaPosition'] ?? 'left' );
		$width    = $block['attrs']['mediaWidth'] ?? 50;
		if ( $is_right ) {
			$classes[] = 'has-media-on-the-right';
		}
		if ( ! empty( $block['attrs']['verticalAlignment'] ) ) {
			$classes[] = 'is-vertically-aligned-' . $block['attrs']['verticalAlignment'];
		}
		if ( is_numeric( $width ) && 50 != $width ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual
			$styles['grid-template-columns'] = $is_right ? "auto $width%" : "$width% auto";
		}
	}

	return array(
		'classes' => $classes,
		'styles'  => $styles,
	);
}

/**
 * Splits a `style` attribute into its declarations.
 *
 * @access private
 *
 * @param string $style Value of the attribute.
 * @return string[] CSS values by property.
 */
function _wp_parse_style_attribute( $style ) {
	$styles = array();
	// Semicolons in parentheses belong to a URL.
	foreach ( preg_split( '/;(?![^(]*\))/', $style ) as $declaration ) {
		$parts = explode( ':', $declaration, 2 );
		if ( 2 === count( $parts ) ) {
			$styles[ trim( $parts[0] ) ] = trim( $parts[1] );
		}
	}

	return $styles;
}

/**
 * Gets the valid options that a block defines.
 *
 * @access private
 *
 * @param array $block Parsed block.
 * @return array[] Options by name.
 */
function _wp_get_block_pattern_options( $block ) {
	$options = array();
	foreach ( (array) ( $block['attrs']['metadata']['options'] ?? array() ) as $name => $option ) {
		if ( is_string( $option['preset'] ?? null ) ) {
			$option = _wp_apply_pattern_option_preset( $option, $block['attrs'] );
		}
		$choices = array_filter(
			(array) ( $option['choices'] ?? array() ),
			static function ( $choice ) {
				return isset( $choice['value'] ) && is_scalar( $choice['value'] );
			}
		);
		if ( $choices ) {
			$options[ $name ] = array_merge( $option, array( 'choices' => $choices ) );
		}
	}

	return $options;
}

/**
 * Gives an option the choices of its preset, from `settings.patternOptions` in theme.json.
 *
 * Different blocks use a preset, so its choices cannot depend on what a block looks like,
 * like the ones of the block do. What only some of the choices set is removed for the
 * others. All classes stay that are neither a block style nor from one of the choices.
 *
 * @access private
 *
 * @param array $option     Option that has a `preset`. Its own label and default win.
 * @param array $attributes Attributes of the block.
 * @return array The option. Without choices, if the theme does not have the preset.
 */
function _wp_apply_pattern_option_preset( $option, $attributes ) {
	$presets = wp_get_global_settings()['patternOptions'] ?? array();
	$preset  = $presets[ $option['preset'] ] ?? array();
	$choices = array_filter( (array) ( $preset['choices'] ?? array() ), 'is_array' );
	$split   = static function ( $attributes ) {
		return preg_split( '/\s+/', (string) ( $attributes['className'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY );
	};
	$all     = array();
	$classes = array_diff( $split( $attributes ), preg_grep( '/^is-style-/', $split( $attributes ) ) );
	foreach ( $choices as $choice ) {
		$all     = array_replace_recursive( $all, (array) ( $choice['attributes'] ?? array() ) );
		$classes = array_diff( $classes, $split( $choice['attributes'] ?? array() ) );
	}

	foreach ( $choices as &$choice ) {
		$changes = _wp_unset_other_pattern_changes( (array) ( $choice['attributes'] ?? array() ), $all );
		if ( $classes && array_key_exists( 'className', $changes ) ) {
			$changes['className'] = implode( ' ', array_merge( $classes, $split( $changes ) ) );
		}
		$choice['attributes'] = $changes;
	}
	unset( $choice );

	return array_merge( $preset, $option, array( 'choices' => $choices ) );
}

/**
 * Adds a null for everything that other choices change.
 *
 * @access private
 *
 * @param array $changes Changes of a choice.
 * @param array $all     Changes of all choices.
 * @return array The changes, with the additional ones.
 */
function _wp_unset_other_pattern_changes( $changes, $all ) {
	foreach ( $all as $key => $value ) {
		$change = $changes[ $key ] ?? null;
		if ( is_array( $value ) && ! array_is_list( $value ) && ( null === $change || is_array( $change ) ) ) {
			$changes[ $key ] = _wp_unset_other_pattern_changes( (array) $change, $value );
		} else {
			$changes[ $key ] = $change;
		}
	}

	return $changes;
}

/**
 * Gets the slot that a block is, if it is one.
 *
 * Other types than these two are not supported, and leave the block closed.
 *
 * @access private
 *
 * @param array $block Parsed block.
 * @return array|null What the pattern defines about the slot, always with its `name`, or null.
 */
function _wp_get_pattern_slot( $block ) {
	$metadata = $block['attrs']['metadata'] ?? array();
	$slot     = $metadata['slot'] ?? null;
	if ( ! is_array( $slot ) || ! in_array( $slot['type'] ?? null, array( 'free', 'repeat' ), true ) ) {
		return null;
	}

	$name = $slot['name'] ?? '';
	$name = $name ? $name : ( $metadata['name'] ?? '' );

	return $name ? array( 'name' => $name ) + $slot : null;
}

/**
 * Gets the blocks that an instance has in its slots.
 *
 * @access private
 *
 * @param array $block Parsed `core/block` block.
 * @return array[] Parsed blocks by slot name.
 */
function _wp_get_pattern_instance_slots( $block ) {
	$slots = array();
	foreach ( $block['innerBlocks'] ?? array() as $inner_block ) {
		if ( 'core/slot' === $inner_block['blockName'] && ! empty( $inner_block['attrs']['name'] ) ) {
			$slots[ $inner_block['attrs']['name'] ] = _wp_remove_pattern_overrides( $inner_block['innerBlocks'] );
		}
	}

	return $slots;
}

/**
 * Disconnects blocks in a slot from the overrides of the pattern around it.
 *
 * Overrides go by the name of the block. A block that someone copied from another pattern
 * can have the same name as one of this pattern, and would show its content.
 *
 * @access private
 *
 * @param array[] $blocks Parsed blocks.
 * @return array[] Parsed blocks.
 */
function _wp_remove_pattern_overrides( $blocks ) {
	foreach ( $blocks as &$block ) {
		$bindings = $block['attrs']['metadata']['bindings'] ?? null;
		if ( is_array( $bindings ) ) {
			$block['attrs']['metadata']['bindings'] = array_filter(
				$bindings,
				static function ( $binding ) {
					return 'core/pattern-overrides' !== ( $binding['source'] ?? null );
				}
			);
		}
		$block['innerBlocks'] = _wp_remove_pattern_overrides( $block['innerBlocks'] );
	}

	return $blocks;
}
