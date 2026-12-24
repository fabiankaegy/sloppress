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
		return array_key_exists( $name, WP_Block_Save_Functions::BLOCKS );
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
}
