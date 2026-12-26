<?php
/**
 * WP_Unchanged_Global_Styles class
 *
 * @package WordPress
 * @subpackage Theme
 * @since 7.3.0
 */

/**
 * Keeps what is stored in the global styles when someone saves them who may not write all of it.
 *
 * WordPress runs wp_filter_global_styles_post() for users without `unfiltered_html`, such as the administrator of one
 * site in a network. It removes custom CSS, values that are not known to be safe, and most settings. Everybody saves
 * the whole of the global styles, so the CSS of a network administrator was gone after somebody else had picked a font.
 *
 * The filter always runs, and nothing gets in that it refuses. Only a value that is already stored at the same place,
 * and that comes back as it is, stays, or one that someone tried to replace with a refused one. What is left out is in get_removed(), so that a screen can say it.
 *
 * @since 7.3.0
 * @access private
 */
final class WP_Unchanged_Global_Styles {

	/**
	 * What the filter has removed with the last save, by the ID of the post.
	 *
	 * @since 7.3.0
	 * @var array<int, string[]>
	 */
	private static $removed = array();

	/**
	 * Puts back what the filter has removed, although it is stored already. For the filter `wp_insert_post_data`.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param array $data                The slashed data of the post, after the filters.
	 * @param array $postarr             The slashed data that wp_insert_post() got, after the filters.
	 * @param array $unsanitized_postarr The slashed data before the filters.
	 * @return array The data.
	 */
	public static function keep( $data, $postarr, $unsanitized_postarr ) {
		global $wpdb;

		if ( ! in_array( $data['post_type'] ?? '', array( 'wp_global_styles', 'revision' ), true ) ) {
			return $data;
		}
		// A revision is a copy of its post.
		$is_revision = 'revision' === $data['post_type'];
		$post_id     = (int) ( $is_revision ? $data['post_parent'] ?? 0 : $postarr['ID'] ?? 0 );
		if ( ! $is_revision ) {
			unset( self::$removed[ $post_id ] );
		}
		if ( ! $post_id || false === has_filter( 'content_save_pre', 'wp_filter_global_styles_post' ) ) {
			return $data;
		}
		// Not from the cache: somebody can have removed something since this request has read the post.
		$post = $wpdb->get_row( $wpdb->prepare( "SELECT post_type, post_content FROM $wpdb->posts WHERE ID = %d", $post_id ) );
		if ( 'wp_global_styles' !== $post?->post_type ) {
			return $data;
		}

		$removed = array();
		$before  = self::decode( wp_unslash( $unsanitized_postarr['post_content'] ?? '' ) );
		$after   = self::decode( wp_unslash( $data['post_content'] ) );
		if ( $before && $after && ! self::is_same( $before, $after ) ) {
			$config = self::merge( $before, $after, self::decode( $post->post_content ), array(), $removed );
			if ( ! self::is_same( $config, $after ) ) {
				// The same flags as in wp_filter_global_styles_post().
				$data['post_content'] = wp_slash( wp_json_encode( $config, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ) );
			}
		}
		if ( ! $is_revision ) {
			self::$removed[ $post_id ] = $removed;
		}
		return $data;
	}

	/**
	 * Returns what the last save of global styles in this request has left out.
	 *
	 * @since 7.3.0
	 *
	 * @param int $post_id The ID of the post.
	 * @return string[] The places, such as `styles.css`.
	 */
	public static function get_removed( $post_id ) {
		return self::$removed[ $post_id ] ?? array();
	}

	/**
	 * Reads global styles, in the current format.
	 *
	 * @since 7.3.0
	 *
	 * @param string $content The content of a post.
	 * @return array|null The global styles, or null when it is something else.
	 */
	private static function decode( $content ) {
		$config = json_decode( $content, true );
		return empty( $config['isGlobalStylesUserThemeJSON'] ) ? null : WP_Theme_JSON_Schema::migrate( $config, 'custom' );
	}

	/**
	 * Adds what is stored already to what the filter has left.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed    $before  What someone saves.
	 * @param mixed    $after   What the filter has left of it. Null when that is nothing.
	 * @param mixed    $stored  What is stored at this place. Null when that is nothing.
	 * @param string[] $path    The keys that lead here.
	 * @param string[] $removed The places of what stays out.
	 * @return mixed The value, or null for nothing.
	 */
	private static function merge( $before, $after, $stored, $path, &$removed ) {
		if ( self::is_same( $before, $after ) || self::is_same( $before, $stored ) ) {
			return $before;
		}
		// Who may not write the new value does not delete the old one with it.
		$fallback = $after ?? ( array() !== $before && is_scalar( $stored ) ? $stored : null );
		if ( ! is_array( $before ) || ( $before && ! is_array( $after ?? array() ) ) ) {
			$removed[] = implode( '.', $path );
			return $fallback;
		}
		$stored = is_array( $stored ) ? $stored : array();
		if ( $before && $stored && array_is_list( $before ) !== array_is_list( $stored ) ) {
			// A list and an object have nothing in common, so parts of both together would be neither.
			$removed[] = implode( '.', $path );
			return $stored;
		}

		$result = array();
		if ( array_is_list( $before ) ) {
			// Such as the colors of a palette. The filter takes out whole items.
			$known = array_map( array( self::class, 'normalize' ), array_merge( (array) $after, $stored ) );
			$slugs = array_column( $stored, null, 'slug' );
			foreach ( $before as $index => $item ) {
				if ( in_array( self::normalize( $item ), $known, true ) ) {
					$result[] = $item;
				} else {
					$slug      = is_array( $item ) && is_string( $item['slug'] ?? null ) ? $item['slug'] : null;
					$removed[] = implode( '.', $path ) . '.' . ( $slug ?? $index );
					if ( null !== $slug && isset( $slugs[ $slug ] ) ) {
						$result[] = $slugs[ $slug ];
					}
				}
			}
		} else {
			foreach ( $before as $key => $value ) {
				$merged = self::merge( $value, $after[ $key ] ?? null, $stored[ $key ] ?? null, array( ...$path, (string) $key ), $removed );
				if ( null !== $merged ) {
					$result[ $key ] = $merged;
				}
			}
			$result += array_diff_key( (array) $after, $before );
		}
		return $result ? $result : $fallback;
	}

	/**
	 * Checks whether two values are the same. The order of keys has no meaning.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $a A value.
	 * @param mixed $b Another one.
	 * @return bool Whether they are the same.
	 */
	private static function is_same( $a, $b ) {
		return $a === $b || ( is_array( $a ) && is_array( $b ) && self::normalize( $a ) === self::normalize( $b ) );
	}

	/**
	 * Sorts the keys of a value.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $value The value.
	 * @return mixed The value.
	 */
	private static function normalize( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		if ( ! array_is_list( $value ) ) {
			ksort( $value );
		}
		return array_map( array( self::class, 'normalize' ), $value );
	}
}
