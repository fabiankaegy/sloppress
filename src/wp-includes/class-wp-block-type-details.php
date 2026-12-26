<?php
/**
 * Blocks API: WP_Block_Type_Details class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * Describes what blocks support, including what PHP only knows from the JavaScript of the blocks.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Block_Type_Details {

	/**
	 * Checks if `WP_Block_Markup::create()` supports a block.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Block name, including the namespace.
	 * @return bool Whether it supports the block.
	 */
	public static function can_create( string $name ): bool {
		return array_key_exists( $name, WP_Block_Save_Functions::BLOCKS ) || self::is_only_in_php( $name );
	}

	/**
	 * Checks if a block has no JavaScript, so that it only saves its attributes.
	 *
	 * @since 7.3.0
	 *
	 * @see _wp_enqueue_auto_register_blocks()
	 *
	 * @param string $name Block name, including the namespace.
	 * @return bool Whether PHP registers the block in the editor.
	 */
	public static function is_only_in_php( string $name ): bool {
		$block_type = WP_Block_Type_Registry::get_instance()->get_registered( $name );
		return ! array_key_exists( $name, WP_Block_Save_Functions::BLOCKS )
			&& $block_type
			&& ! empty( $block_type->supports['autoRegister'] )
			&& ! empty( $block_type->render_callback );
	}

	/**
	 * Returns the attributes that are saved with a block.
	 *
	 * Some block supports only add their attributes in JavaScript, so PHP does not have all of them.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Block_Type $block_type Block type.
	 * @return array<string, array> Attribute schemas.
	 */
	public static function get_attribute_schemas( WP_Block_Type $block_type ): array {
		$schemas = self::can_create( $block_type->name )
			? WP_Block_Save_Functions::get_version( $block_type )['attributes']
			: $block_type->get_attributes();
		return array_filter(
			$schemas,
			static function ( $schema ) {
				// The editor does not save local attributes.
				return 'local' !== ( $schema['role'] ?? null );
			}
		);
	}

	/**
	 * Returns the styles of a block, from `block.json` and `register_block_style()`.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Block_Type $block_type Block type.
	 * @return array<string, string> Labels by name.
	 */
	public static function get_styles( WP_Block_Type $block_type ): array {
		// This registers the styles that a theme has as files.
		WP_Theme_JSON_Resolver::get_theme_data();

		$styles = array_column( $block_type->styles, 'label', 'name' );
		foreach ( WP_Block_Styles_Registry::get_instance()->get_registered_styles_for_block( $block_type->name ) as $style ) {
			$styles[ $style['name'] ] = $style['label'] ?? $style['name'];
		}
		return $styles;
	}

	/**
	 * Returns the paths that a block supports in its `style` attribute.
	 *
	 * This is `getSupportedStyles()` in `gutenberg/packages/blocks/src/store/private-selectors.ts`,
	 * with the ones that are not part of `theme.json`.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Block_Type $block_type Block type.
	 * @return string[] Paths.
	 */
	public static function get_style_properties( WP_Block_Type $block_type ): array {
		$supports   = $block_type->supports ?? array();
		$properties = array_filter(
			array(
				'spacing.blockGap' => ! empty( $supports['spacing']['blockGap'] ),
				'shadow'           => ! empty( $supports['shadow'] ),
				'position'         => ! empty( $supports['position'] ),
				'css'              => $supports['customCSS'] ?? true,
			)
		);
		foreach ( WP_Block_Save_Functions::STYLE_PROPERTIES as $property => list( $support, $is_opt_out ) ) {
			$default = $is_opt_out && isset( $supports[ $support[0] ] );
			if ( _wp_array_get( $supports, $support, $default ) ) {
				// Blocks store this in another place than `theme.json`.
				$properties[ 'filter.duotone' === $property ? 'color.duotone' : $property ] = true;
			}
		}
		return array_keys( $properties );
	}

	/**
	 * Checks if the markup of a block has a place for inner blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Block_Type        $block_type Block type.
	 * @param array<string, array> $schemas    Attribute schemas of the block type.
	 * @return bool Whether the block can have inner blocks.
	 */
	private static function accepts_inner_blocks( WP_Block_Type $block_type, array $schemas ): bool {
		$inner_html = WP_Block_Markup_Tree::INNER_BLOCKS;
		$attributes = array();
		foreach ( $schemas as $name => $schema ) {
			if ( isset( $schema['default'] ) ) {
				$attributes[ $name ] = $schema['default'];
			}
		}
		try {
			$html = WP_Block_Save_Functions::save( WP_Block_Save_Functions::get_version( $block_type ), $attributes, $inner_html );
		} catch ( Throwable $error ) {
			// Some blocks with text cannot be saved without it, such as core/code.
			return false;
		}
		return str_contains( $html, $inner_html );
	}

	/**
	 * Describes what `WP_Block_Markup::create()` accepts for a block.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Block_Type $block_type Block type.
	 * @return array {
	 *     Description of the block.
	 *
	 *     @type bool                 $accepts_inner_blocks Whether the block can have inner blocks. Only for blocks
	 *                                                      that `create()` supports.
	 *     @type array<string, array> $attributes           Attributes, with the `type`, `enum`, and `default` of each
	 *                                                      one. Lists of objects also have `items`.
	 *     @type string[]             $style_properties     Paths that the block supports in its `style` attribute,
	 *                                                      such as `spacing.padding`.
	 *     @type array[]              $states               States that can have styles of their own, with `name` and
	 *                                                      `label`. Only for blocks that declare some.
	 *     @type array[]              $display_as           Forms of the block, with `name` and `label`. The first
	 *                                                      one is the default. Only for blocks that have some.
	 * }
	 */
	public static function describe( WP_Block_Type $block_type ): array {
		$schemas     = self::get_attribute_schemas( $block_type );
		$description = array(
			'attributes'       => array_map( array( self::class, 'describe_attribute' ), $schemas ),
			'style_properties' => isset( $schemas['style'] ) ? self::get_style_properties( $block_type ) : array(),
		);
		foreach ( wp_get_block_custom_states( $block_type ) as $name => $state ) {
			$description['states'][] = array(
				'name'  => $name,
				'label' => $state['label'],
			);
		}
		foreach ( wp_get_block_forms( $block_type ) as $name => $label ) {
			$description['display_as'][] = array(
				'name'  => $name,
				'label' => $label,
			);
		}
		if ( self::can_create( $block_type->name ) ) {
			$description['accepts_inner_blocks'] = self::accepts_inner_blocks( $block_type, $schemas );
		}
		return $description;
	}

	/**
	 * Describes an attribute without the details of how it is stored.
	 *
	 * @since 7.3.0
	 *
	 * @param array $schema Attribute schema of a block type.
	 * @return array Description.
	 */
	private static function describe_attribute( array $schema ): array {
		$description = array_intersect_key( $schema, array_flip( array( 'type', 'enum', 'default', 'description' ) ) );
		if ( ! isset( $description['description'] ) && is_string( $schema['label'] ?? null ) ) {
			$description['description'] = $schema['label'];
		}
		if ( 'query' === ( $schema['source'] ?? null ) ) {
			$description['items'] = array(
				'type'       => 'object',
				'properties' => array_map( array( self::class, 'describe_attribute' ), $schema['query'] ),
			);
		}
		if ( 'object' === ( $schema['type'] ?? null ) && array() === ( $schema['default'] ?? null ) ) {
			$description['default'] = new stdClass();
		}
		return $description;
	}

	/**
	 * Suggests names for one that does not exist.
	 *
	 * @since 7.3.0
	 *
	 * @param string                  $name  The wrong name.
	 * @param array<string, string[]> $names Names that exist, with other words that people use for them.
	 * @return string A sentence that starts with a space, or an empty string.
	 */
	public static function suggest( string $name, array $names ): string {
		$get_word = static fn( string $value ): string => strtolower( (string) substr( strrchr( "/{$value}", '/' ), 1 ) );
		$word     = $get_word( $name );
		$scores   = array();
		foreach ( $names as $other => $keywords ) {
			similar_text( $word, $get_word( (string) $other ), $score );
			if ( in_array( $word, array_map( 'strtolower', $keywords ), true ) ) {
				$score = 100;
			}
			if ( $score >= 70 ) {
				$scores[ $other ] = $score;
			}
		}
		arsort( $scores );
		$found = array_map( static fn( $other ): string => "`{$other}`", array_slice( array_keys( $scores ), 0, 3 ) );
		/* translators: %s: List of names. */
		return $found ? ' ' . sprintf( __( 'Did you mean %s?' ), implode( ', ', $found ) ) : '';
	}
}
