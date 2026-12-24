<?php
/**
 * Blocks API: WP_Block_Pattern_Content class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * Prepares the content of patterns, so that it can be added to a post like in the editor.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Block_Pattern_Content {

	/**
	 * Prefix of the names of patterns that users created. The block editor uses the same.
	 *
	 * @since 7.3.0
	 */
	const USER_PATTERN_PREFIX = 'core/block/';

	/**
	 * New names of old pattern categories.
	 *
	 * The editor gets the new ones too, from `WP_REST_Block_Patterns_Controller`.
	 *
	 * @since 7.3.0
	 */
	const CATEGORY_MIGRATIONS = array(
		'buttons' => 'call-to-action',
		'columns' => 'text',
		'query'   => 'posts',
	);

	/**
	 * Returns a pattern that a user created, if everyone can see it.
	 *
	 * The rules are the ones of `render_block_core_block()`.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $id ID of the pattern.
	 * @return WP_Post|null Pattern, or null if there is none.
	 */
	public static function get_user_pattern( $id ): ?WP_Post {
		$post = is_numeric( $id ) && $id > 0 ? get_post( (int) $id ) : null;
		return $post && 'wp_block' === $post->post_type && 'publish' === $post->post_status && '' === $post->post_password ? $post : null;
	}

	/**
	 * Returns the content to add for a pattern.
	 *
	 * This is a copy, or a reference for synced patterns. The editor also updates outdated blocks when
	 * it adds a pattern, and many themes have them.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Name of a registered pattern, or of one that a user created, such as `core/block/12`.
	 * @return string|null Block markup, or null if there is no such pattern.
	 */
	public static function get( string $name ): ?string {
		if ( str_starts_with( $name, self::USER_PATTERN_PREFIX ) ) {
			$post = self::get_user_pattern( substr( $name, strlen( self::USER_PATTERN_PREFIX ) ) );
			if ( ! $post ) {
				return null;
			}
			if ( self::is_synced( $post ) ) {
				return get_comment_delimited_block_content( 'core/block', array( 'ref' => $post->ID ), '' );
			}
			$content    = $post->post_content;
			$title      = $post->post_title;
			$categories = wp_list_pluck( self::get_user_categories( $post ), 'slug' );
		} else {
			$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( $name );
			if ( ! $pattern ) {
				return null;
			}
			if ( ! empty( $pattern['synced'] ) ) {
				return get_comment_delimited_block_content( 'core/block', array( 'ref' => $name ), '' );
			}
			$content    = $pattern['content'];
			$title      = $pattern['title'];
			$categories = isset( $pattern['categories'] ) ? self::get_categories( $pattern ) : null;
		}

		// The editor also gets the content of the patterns inside of a pattern, instead of references.
		if ( has_block( 'core/pattern', $content ) ) {
			$content = serialize_blocks( resolve_pattern_blocks( parse_blocks( $content ) ) );
		}
		$content = WP_Block_Markup::update( trim( $content ) );

		// The same as `parsePattern()` in `gutenberg/packages/block-editor/src/store/utils.ts`.
		$blocks = parse_blocks( $content );
		if ( 1 !== count( $blocks ) || null === $blocks[0]['blockName'] ) {
			return $content;
		}
		$metadata = $blocks[0]['attrs']['metadata'] ?? array();
		if ( null !== $categories ) {
			$metadata['categories'] = $categories;
		}
		$metadata['patternName'] = $name;
		if ( empty( $metadata['name'] ) ) {
			$metadata['name'] = $title;
		}
		$blocks[0]['attrs']['metadata'] = $metadata;
		return serialize_blocks( $blocks );
	}

	/**
	 * Returns the categories of a registered pattern, with their new names.
	 *
	 * @since 7.3.0
	 *
	 * @param array $pattern Registered pattern.
	 * @return string[] Slugs.
	 */
	public static function get_categories( array $pattern ): array {
		return array_map( static fn( $category ) => self::CATEGORY_MIGRATIONS[ $category ] ?? $category, array_values( $pattern['categories'] ?? array() ) );
	}

	/**
	 * Returns the categories of a pattern that a user created.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post Pattern.
	 * @return WP_Term[] Categories.
	 */
	public static function get_user_categories( WP_Post $post ): array {
		$categories = get_the_terms( $post, 'wp_pattern_category' );
		return is_array( $categories ) ? $categories : array();
	}

	/**
	 * Checks if changes to a pattern show up everywhere it is used.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post Pattern.
	 * @return bool Whether the pattern is synced.
	 */
	public static function is_synced( WP_Post $post ): bool {
		return 'unsynced' !== get_post_meta( $post->ID, 'wp_pattern_sync_status', true );
	}
}
