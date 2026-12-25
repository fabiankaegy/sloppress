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
	 * Returns the blocks of a synced pattern.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $ref The `ref` of an instance.
	 * @return array[]|null Parsed blocks, or null if there is no such pattern that visitors can see.
	 */
	private static function get_blocks( $ref ): ?array {
		$pattern = is_string( $ref ) && ! is_numeric( $ref ) ? wp_get_synced_pattern( $ref ) : WP_Block_Pattern_Content::get_user_pattern( $ref );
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
