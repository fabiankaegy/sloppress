<?php
/**
 * Blocks API: WP_Block_Pattern_Parts class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * Finds what an instance of a synced pattern can change: content, options, and slots.
 *
 * The rules are the ones of `gutenberg/packages/block-library/src/block/instance.ts`.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Block_Pattern_Parts {

	/**
	 * Returns the parts of a synced pattern.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $ref The `ref` of an instance: the ID, or the name of a pattern from a file.
	 * @return array|null {
	 *     Parts of the pattern, or null if there is no such pattern that visitors can see.
	 *
	 *     @type array[] $content Blocks whose content an instance can replace, by their name in the pattern. Each one has
	 *                            the name of the `block`, and the names of the `attributes`.
	 *     @type array[] $options Options by name, with a `label`, a `default`, and `choices`, which are labels by value.
	 *                            Without `choices` if only the patterns that someone puts into a slot have them.
	 *     @type array[] $slots   Slots by name, as the pattern defines them. `block` is the parsed container.
	 * }
	 */
	public static function get( $ref ): ?array {
		$blocks = self::get_blocks( $ref );
		if ( null === $blocks ) {
			return null;
		}

		$slots   = self::find_slots( $blocks );
		$options = self::add_defaults( wp_get_pattern_options( $blocks ), array() );
		foreach ( $slots as $slot ) {
			$options += self::get_shared_options( $slot );
		}
		return array(
			'content' => self::find_content( $blocks ),
			'options' => $options,
			'slots'   => $slots,
		);
	}

	/**
	 * Describes what an instance can change, for someone who creates one.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $ref The `ref` of the instance.
	 * @return array {
	 *     An empty array if there is no such pattern.
	 *
	 *     @type array $parts   The parts of `get()`. A slot has what it `accepts`, if that is limited.
	 *     @type array $example An instance with everything that it can change, in the format of `WP_Block_Markup::create()`.
	 *                          Its values are the ones of the pattern.
	 * }
	 */
	public static function describe( $ref ): array {
		$parts = self::get( $ref );
		if ( ! $parts ) {
			return array();
		}

		$editor     = new WP_Block_Markup_Editor( self::get_pattern( $ref )->post_content, 'wp_block' );
		$blocks     = $editor->read( $editor->get_refs() );
		$attributes = array( 'ref' => is_numeric( $ref ) ? (int) $ref : $ref );
		foreach ( $parts['content'] as $name => $content ) {
			$block  = self::find_block( $blocks, $name );
			$values = array_intersect_key( $block['attributes'] ?? array(), array_flip( $content['attributes'] ) );
			// An empty list of values would not be an object in JSON.
			$attributes['content'][ $name ] = $values ? $values : array_fill_keys( array_slice( $content['attributes'], 0, 1 ), '' );
		}
		foreach ( $parts['options'] as $name => $option ) {
			if ( isset( $option['choices'] ) ) {
				$attributes['options'][ $name ] = $option['default'];
				// Values such as 0 and 1 would make it a list in JSON.
				$parts['options'][ $name ]['choices'] = (object) $option['choices'];
			}
		}
		$slots = array();
		foreach ( $parts['slots'] as $name => $slot ) {
			$accepts                 = self::get_alternatives( $slot, '', array() );
			$parts['slots'][ $name ] = array_intersect_key( $slot, array_flip( array( 'type', 'min', 'max', 'optional' ) ) ) + ( null === $accepts ? array() : array( 'accepts' => $accepts ) );
			$container               = self::find_block( $blocks, $slot['block']['attrs']['metadata']['name'] ?? '', $slot );
			$slots[]                 = array(
				'name'        => 'core/slot',
				'attributes'  => array( 'name' => $name ),
				'innerBlocks' => self::simplify( $container['innerBlocks'] ?? array() ),
			);
		}
		return array(
			'parts'   => array_filter( $parts ),
			'example' => array(
				'name'       => 'core/block',
				'attributes' => $attributes,
			) + ( $slots ? array( 'innerBlocks' => $slots ) : array() ),
		);
	}

	/**
	 * Finds a block by its name in the pattern.
	 *
	 * @since 7.3.0
	 *
	 * @param array[]    $blocks Blocks from `WP_Block_Markup::read()`.
	 * @param string     $name   Name in the `metadata`.
	 * @param array|null $slot   Optional. The slot that the block must be. Default null.
	 * @return array|null Block.
	 */
	private static function find_block( array $blocks, string $name, ?array $slot = null ): ?array {
		foreach ( $blocks as $block ) {
			$metadata = $block['attributes']['metadata'] ?? array();
			$is_block = $slot ? ( _wp_get_pattern_slot( array( 'attrs' => array( 'metadata' => $metadata ) ) )['name'] ?? null ) === $slot['name'] : ( $metadata['name'] ?? null ) === $name;
			$found    = $is_block ? $block : self::find_block( $block['innerBlocks'] ?? array(), $name, $slot );
			if ( $found ) {
				return $found;
			}
		}
		return null;
	}

	/**
	 * Keeps only what is needed to create blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $blocks Blocks from `WP_Block_Markup::read()`.
	 * @return array[] Blocks for `WP_Block_Markup::create()`.
	 */
	private static function simplify( array $blocks ): array {
		return array_map(
			static function ( array $block ): array {
				$block = array_intersect_key( $block, array_flip( array( 'name', 'attributes', 'innerBlocks' ) ) );
				if ( isset( $block['innerBlocks'] ) ) {
					$block['innerBlocks'] = self::simplify( $block['innerBlocks'] );
				}
				return $block;
			},
			$blocks
		);
	}

	/**
	 * Checks if a slot accepts a block.
	 *
	 * @since 7.3.0
	 *
	 * @param array  $slot       Slot, from `get()`.
	 * @param string $name       Name of the block.
	 * @param array  $attributes Attributes of the block.
	 * @return string[]|null Null if it does. Otherwise, the names of the blocks and patterns that it accepts.
	 */
	public static function get_alternatives( array $slot, string $name, array $attributes ): ?array {
		$get_names  = static fn( string $key ): ?array => is_array( $slot[ $key ] ?? null ) ? array_filter( $slot[ $key ], 'is_string' ) : null;
		$blocks     = $get_names( 'allowedBlocks' );
		$patterns   = $get_names( 'allowedPatterns' );
		$categories = $get_names( 'allowedPatternCategories' );
		$item       = $slot['block']['innerBlocks'][0] ?? null;
		if ( null === ( $blocks ?? $patterns ?? $categories ) ) {
			if ( 'repeat' !== $slot['type'] || ! $item ) {
				return null;
			}
			// Without a list, an item is what the pattern has first.
			if ( 'core/block' === $item['blockName'] ) {
				$patterns = array( self::get_pattern_name( $item['attrs']['ref'] ?? '' ) );
			} else {
				$blocks = array( $item['blockName'] );
			}
		}

		$is_allowed = 'core/block' === $name
			? in_array( self::get_pattern_name( $attributes['ref'] ?? '' ), $patterns ?? array(), true ) || array_intersect( $categories ?? array(), self::get_categories( $attributes['ref'] ?? '' ) )
			: in_array( $name, $blocks ?? array(), true );
		if ( $is_allowed ) {
			return null;
		}

		$names = array_merge( $blocks ?? array(), $patterns ?? array() );
		foreach ( $categories ? WP_Block_Patterns_Registry::get_instance()->get_all_registered() : array() as $pattern ) {
			if ( ! empty( $pattern['synced'] ) && array_intersect( $categories, $pattern['categories'] ?? array() ) ) {
				$names[] = $pattern['name'];
			}
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Returns a synced pattern.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $ref The `ref` of an instance.
	 * @return WP_Post|null Pattern, without an ID if it is from a file. Null if there is none that visitors can see.
	 */
	public static function get_pattern( $ref ): ?WP_Post {
		return is_string( $ref ) && ! is_numeric( $ref ) ? wp_get_synced_pattern( $ref ) : WP_Block_Pattern_Content::get_user_pattern( $ref );
	}

	/**
	 * Returns the blocks of a synced pattern.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $ref The `ref` of an instance.
	 * @return array[]|null Parsed blocks, or null if there is no such pattern that visitors can see.
	 */
	private static function get_blocks( $ref ): ?array {
		$pattern = self::get_pattern( $ref );
		return $pattern ? parse_blocks( $pattern->post_content ) : null;
	}

	/**
	 * Finds the blocks whose content an instance can replace.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $blocks  Parsed blocks.
	 * @param array[] $content Optional. What was found before. Default empty array.
	 * @return array[] See `get()`.
	 */
	private static function find_content( array $blocks, array $content = array() ): array {
		foreach ( $blocks as $block ) {
			$metadata = $block['attrs']['metadata'] ?? array();
			$name     = $metadata['name'] ?? '';
			$bound    = array_keys( array_filter( (array) ( $metadata['bindings'] ?? array() ), static fn( $binding ) => 'core/pattern-overrides' === ( $binding['source'] ?? null ) ) );
			if ( $bound && is_string( $name ) && '' !== $name ) {
				$attributes = get_block_bindings_supported_attributes( $block['blockName'] );
				if ( ! in_array( '__default', $bound, true ) ) {
					$attributes = array_intersect( $attributes, $bound );
				}
				// Several blocks with the same name also have the same content.
				$content[ $name ]             ??= array(
					'block'      => $block['blockName'],
					'attributes' => array(),
				);
				$content[ $name ]['attributes'] = array_values( array_unique( array_merge( $content[ $name ]['attributes'], $attributes ) ) );
			}
			$content = self::find_content( $block['innerBlocks'], $content );
		}
		return $content;
	}

	/**
	 * Finds the containers that an instance can fill with its own blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $blocks Parsed blocks.
	 * @return array[] See `get()`.
	 */
	private static function find_slots( array $blocks ): array {
		$slots = array();
		foreach ( $blocks as $block ) {
			$slot = _wp_get_pattern_slot( $block );
			// What is in a slot belongs to the instance, so there are no slots in it.
			$slots += $slot ? array( $slot['name'] => array( 'block' => $block ) + $slot ) : self::find_slots( $block['innerBlocks'] );
		}
		return $slots;
	}

	/**
	 * Returns the options that a slot sets for all synced patterns in it.
	 *
	 * The choices come from the first pattern that the slot has by default.
	 *
	 * @since 7.3.0
	 *
	 * @param array $slot Slot.
	 * @return array[] See `get()`.
	 */
	private static function get_shared_options( array $slot ): array {
		$names = array_filter( (array) ( $slot['sharedOptions'] ?? array() ), 'is_string' );
		$first = $names ? current( array_filter( $slot['block']['innerBlocks'], static fn( array $block ): bool => 'core/block' === $block['blockName'] ) ) : false;
		$found = $first ? self::add_defaults( wp_get_pattern_options( self::get_blocks( $first['attrs']['ref'] ?? 0 ) ?? array() ), (array) ( $first['attrs']['options'] ?? array() ) ) : array();
		return array_intersect_key( $found, array_flip( $names ) ) + array_fill_keys( $names, array() );
	}

	/**
	 * Adds the value that an option has when nobody chose one.
	 *
	 * @since 7.3.0
	 *
	 * @param array[]  $options Options by name.
	 * @param string[] $values  Values by name that count more than the default of the option.
	 * @return array[] Options by name.
	 */
	private static function add_defaults( array $options, array $values ): array {
		foreach ( $options as $name => $option ) {
			$options[ $name ]['default'] = (string) ( $values[ $name ] ?? $option['default'] ?? array_key_first( $option['choices'] ) );
		}
		return $options;
	}

	/**
	 * Returns the name of a pattern, as slots have it.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $ref The `ref` of an instance.
	 * @return string Name of the pattern.
	 */
	private static function get_pattern_name( $ref ): string {
		return is_numeric( $ref ) ? WP_Block_Pattern_Content::USER_PATTERN_PREFIX . (int) $ref : ( is_string( $ref ) ? $ref : '' );
	}

	/**
	 * Returns the categories of a synced pattern.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $ref The `ref` of an instance.
	 * @return string[] Slugs.
	 */
	private static function get_categories( $ref ): array {
		if ( is_numeric( $ref ) ) {
			$post = WP_Block_Pattern_Content::get_user_pattern( $ref );
			return $post ? wp_list_pluck( WP_Block_Pattern_Content::get_user_categories( $post ), 'slug' ) : array();
		}
		return is_string( $ref ) ? WP_Block_Patterns_Registry::get_instance()->get_registered( $ref )['categories'] ?? array() : array();
	}
}
