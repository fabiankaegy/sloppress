<?php
/**
 * Blocks API: WP_Block_Markup class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * Creates the markup of blocks.
 *
 * The markup is what the block editor saves for the same blocks, so it loads there without
 * validation errors.
 *
 * @since 7.3.0
 */
final class WP_Block_Markup {

	/**
	 * Creates the markup of a list of blocks.
	 *
	 * Problems with the blocks are never ignored or repaired, except for unclosed tags and
	 * unescaped characters in rich text.
	 *
	 * @since 7.3.0
	 *
	 * @param array $blocks {
	 *     List of blocks.
	 *
	 *     @type string $name        Block name, including the namespace.
	 *     @type array  $attributes  Optional. Block attributes, including the ones that are stored in the
	 *                               HTML, such as the `content` of a paragraph. Default empty array.
	 *     @type array  $innerBlocks Optional. List of blocks inside of this block. Default empty array.
	 * }
	 * @return string|WP_Error Block markup, or an error with a message for each problem.
	 */
	public static function create( array $blocks ) {
		self::load();

		return ( new WP_Block_Markup_Creator() )->create( $blocks );
	}

	/**
	 * Loads the code for all of this, which most requests do not need.
	 *
	 * @since 7.3.0
	 *
	 * @access private
	 */
	public static function load(): void {
		require_once ABSPATH . WPINC . '/class-wp-block-html-node.php';
		require_once ABSPATH . WPINC . '/class-wp-block-save-runtime.php';
		// Written by the build.
		require_once ABSPATH . WPINC . '/blocks/save.php';
		require_once ABSPATH . WPINC . '/class-wp-block-type-details.php';
		require_once ABSPATH . WPINC . '/class-wp-block-markup-creator.php';
	}
}
