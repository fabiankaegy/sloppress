<?php
/**
 * The screen sizes of a theme.
 *
 * @package WordPress
 * @subpackage Theme
 * @since 7.3.0
 */

/**
 * Reads the screen sizes in `settings.viewport` of `theme.json`.
 *
 * Every theme has `mobile` and `tablet`, which are only a width. A theme can add others with a
 * name of its own:
 *
 *     "viewport": {
 *         "mobile": "480px",
 *         "foldable": { "label": "Open foldable", "max": "720px" },
 *         "tablet": "1024px",
 *         "wide": { "label": "Extra large", "min": "1600px" }
 *     }
 *
 * Each width of a screen belongs to exactly one size. A size with `max` starts where the next
 * smaller one ends, and a size with `min` ends where the next larger one starts. What is
 * between them is the desktop, which has no name in the styles.
 *
 * Mirror of `gutenberg/packages/global-styles-engine/src/utils/viewport-sizes.ts`.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Viewport_Sizes {

	/**
	 * Returns the sizes that a theme adds, in the format of `theme.json`.
	 *
	 * A size that cannot work is left out: without a valid width, with the same width as
	 * another one, or with a `min` that is below a `max`.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed                 $settings    The setting `viewport`.
	 * @param array<string, string> $breakpoints Valid widths of `mobile` and `tablet`.
	 * @return array<string, array<string, string>> The sizes, by name.
	 */
	public static function sanitize( $settings, array $breakpoints ): array {
		if ( ! is_array( $settings ) ) {
			return array();
		}

		$sizes  = array();
		$widths = array_map( array( 'WP_Theme_JSON_Sanitizer', 'get_viewport_breakpoint_value_in_pixels' ), array_values( $breakpoints ) );
		$mins   = array();
		foreach ( $settings as $name => $size ) {
			if ( ! self::is_name( $name ) || ! is_array( $size ) || isset( $size['max'], $size['min'] ) ) {
				continue;
			}
			$bound = isset( $size['max'] ) ? 'max' : 'min';
			$width = WP_Theme_JSON_Sanitizer::get_viewport_breakpoint_value_in_pixels( $size[ $bound ] ?? null );
			if ( null === $width || in_array( $width, 'max' === $bound ? $widths : $mins, true ) ) {
				continue;
			}
			if ( 'max' === $bound ) {
				$widths[] = $width;
			} else {
				$mins[ $name ] = $width;
			}
			$sizes[ $name ] = array( $bound => trim( $size[ $bound ] ) );
			if ( isset( $size['label'] ) && is_string( $size['label'] ) && '' !== trim( $size['label'] ) ) {
				$sizes[ $name ]['label'] = sanitize_text_field( $size['label'] );
			}
		}

		$largest = max( $widths );
		return array_diff_key( $sizes, array_filter( $mins, static fn( $width ) => $width <= $largest ) );
	}

	/**
	 * Checks the name of a size that a theme adds. It is in the styles with an `@`, and in classes.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $name The name.
	 * @return bool Whether it can be used.
	 */
	public static function is_name( $name ): bool {
		return is_string( $name ) && 1 === preg_match( '/^[a-z][a-z0-9-]*$/D', $name ) && ! in_array( $name, array( 'mobile', 'tablet', 'desktop', 'default' ), true );
	}

	/**
	 * Returns all sizes, from small to large.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $settings The setting `viewport`.
	 * @return array<string, array{ label: string, media_query: string }> The sizes, by name. One of
	 *                                                                     them is `desktop`.
	 */
	public static function get_all( $settings ): array {
		$labels = array(
			'mobile'  => __( 'Mobile' ),
			'tablet'  => __( 'Tablet' ),
			'desktop' => __( 'Desktop' ),
		);
		foreach ( WP_Theme_JSON_Sanitizer::sanitize_viewport_settings( $settings ) as $name => $size ) {
			$labels[ $name ] = $size['label'] ?? $labels[ $name ] ?? ucfirst( str_replace( '-', ' ', $name ) );
		}

		$sizes = array();
		foreach ( self::get_media_queries( $settings ) as $name => $media_query ) {
			$sizes[ $name ] = array(
				'label'       => $labels[ $name ],
				'media_query' => $media_query,
			);
		}
		return $sizes;
	}

	/**
	 * Returns the media query of each size, from small to large.
	 *
	 * Rendering a page asks for them for most blocks, always with the same setting. So the last
	 * answer is kept. It only depends on the setting.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $settings The setting `viewport`.
	 * @return array<string, string> The media queries, by name of the size. One of them is `desktop`.
	 */
	public static function get_media_queries( $settings ): array {
		static $last_settings = null, $last_queries = null;
		if ( null !== $last_queries && $settings === $last_settings ) {
			return $last_queries;
		}

		$groups = array(
			'max' => array(),
			'min' => array(),
		);
		foreach ( WP_Theme_JSON_Sanitizer::sanitize_viewport_settings( $settings ) as $name => $size ) {
			$size  = is_array( $size ) ? $size : array( 'max' => $size );
			$bound = isset( $size['max'] ) ? 'max' : 'min';

			$groups[ $bound ][ $name ] = $size[ $bound ];
		}
		$compare = static fn( $a, $b ) => WP_Theme_JSON_Sanitizer::get_viewport_breakpoint_value_in_pixels( $a ) <=> WP_Theme_JSON_Sanitizer::get_viewport_breakpoint_value_in_pixels( $b );
		uasort( $groups['max'], $compare );
		uasort( $groups['min'], $compare );

		$queries = array();
		$lower   = null;
		foreach ( $groups['max'] as $name => $width ) {
			$queries[ $name ] = null === $lower ? "@media (width <= {$width})" : "@media ({$lower} < width <= {$width})";
			$lower            = $width;
		}
		$starts             = array_values( $groups['min'] );
		$queries['desktop'] = $starts ? "@media ({$lower} < width < {$starts[0]})" : "@media (width > {$lower})";
		foreach ( array_keys( $groups['min'] ) as $index => $name ) {
			$next             = $starts[ $index + 1 ] ?? null;
			$queries[ $name ] = null === $next ? "@media (width >= {$starts[ $index ]})" : "@media ({$starts[ $index ]} <= width < {$next})";
		}

		$last_settings = $settings;
		$last_queries  = $queries;
		return $queries;
	}
}
