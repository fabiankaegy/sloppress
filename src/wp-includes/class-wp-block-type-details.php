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
		return array_key_exists( $name, WP_Block_Save_Functions::BLOCKS ) || WP_Block_Component_Details::is_supported( $name );
	}

	/**
	 * Checks if a block only saves attributes and inner blocks, such as a block with a React component.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Block name, including the namespace.
	 * @return bool Whether it does. False for the blocks of WordPress, also if a component renders them.
	 */
	public static function saves_no_html( string $name ): bool {
		return ! array_key_exists( $name, WP_Block_Save_Functions::BLOCKS ) && WP_Block_Component_Details::is_supported( $name );
	}

	/**
	 * Checks if a block shows its inner blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Block name, including the namespace.
	 * @return bool Whether it does. Only false if a block could save them, but visitors would not see them.
	 */
	public static function has_place_for_blocks( string $name ): bool {
		return ! self::saves_no_html( $name ) || WP_Block_Component_Details::accepts_inner_blocks( $name );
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
		if ( ! self::has_place_for_blocks( $block_type->name ) ) {
			return false;
		}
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
	 *                                                      one. Lists also have `items`, and objects `properties`.
	 *     @type string[]             $style_properties     Paths that the block supports in its `style` attribute,
	 *                                                      such as `spacing.padding`.
	 * }
	 */
	public static function describe( WP_Block_Type $block_type ): array {
		$schemas     = self::get_attribute_schemas( $block_type );
		$description = array(
			'attributes'       => array_map( self::saves_no_html( $block_type->name ) ? array( WP_Block_Component_Details::class, 'describe' ) : array( self::class, 'describe_attribute' ), $schemas ),
			'style_properties' => isset( $schemas['style'] ) ? self::get_style_properties( $block_type ) : array(),
		);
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
}
