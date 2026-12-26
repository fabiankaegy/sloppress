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
 * A size with `"container": true` is not about the screen, but about the space that a block has:
 * the width of the block around it. So the same card can be a row in the content and a stack
 * in the sidebar.
 *
 *     "narrow": { "label": "Narrow space", "max": "480px", "container": true }
 *
 * These sizes share the widths among themselves in the same way. What is left has no name.
 *
 * Mirror of `gutenberg/packages/global-styles-engine/src/utils/viewport-sizes.ts`.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Viewport_Sizes {

	/**
	 * Name of the CSS container whose width counts. The queries name it, so that containers of
	 * themes and plugins in between do not count.
	 *
	 * @since 7.3.0
	 * @var string
	 */
	public const CONTAINER_NAME = 'wp-space';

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

		$to_pixels = array( 'WP_Theme_JSON_Sanitizer', 'get_viewport_breakpoint_value_in_pixels' );
		$sizes     = array();
		$widths    = array(
			'screen'    => array(
				'max' => array_map( $to_pixels, array_values( $breakpoints ) ),
				'min' => array(),
			),
			'container' => array(
				'max' => array(),
				'min' => array(),
			),
		);
		foreach ( $settings as $name => $size ) {
			if ( ! self::is_name( $name ) || ! is_array( $size ) || isset( $size['max'], $size['min'] ) ) {
				continue;
			}
			$group = true === ( $size['container'] ?? false ) ? 'container' : 'screen';
			$bound = isset( $size['max'] ) ? 'max' : 'min';
			$width = $to_pixels( $size[ $bound ] ?? null );
			if ( null === $width || in_array( $width, $widths[ $group ][ $bound ], true ) ) {
				continue;
			}
			$widths[ $group ][ $bound ][ $name ] = $width;

			$sizes[ $name ] = array( $bound => trim( $size[ $bound ] ) );
			if ( isset( $size['label'] ) && is_string( $size['label'] ) && '' !== trim( $size['label'] ) ) {
				$sizes[ $name ]['label'] = sanitize_text_field( $size['label'] );
			}
			if ( 'container' === $group ) {
				$sizes[ $name ]['container'] = true;
			}
		}

		foreach ( $widths as $bounds ) {
			$largest = $bounds['max'] ? max( $bounds['max'] ) : 0;
			$sizes   = array_diff_key( $sizes, array_filter( $bounds['min'], static fn( $width ) => $width <= $largest ) );
		}
		return $sizes;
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
	 * Returns the sizes of a screen, from small to large.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $settings The setting `viewport`.
	 * @return array<string, array{ label: string, media_query: string }> The sizes, by name. One of
	 *                                                                     them is `desktop`.
	 */
	public static function get_all( $settings ): array {
		return self::get_sizes( $settings, false );
	}

	/**
	 * Returns the sizes of the space that a block has, from small to large.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $settings The setting `viewport`.
	 * @return array<string, array{ label: string, media_query: string }> The sizes, by name.
	 */
	public static function get_containers( $settings ): array {
		$sizes = self::get_sizes( $settings, true );
		unset( $sizes['desktop'] );
		return $sizes;
	}

	/**
	 * Returns the query for a size and all smaller ones.
	 *
	 * With it, a script does not need the number from `theme.json` again. The render file of a
	 * block passes the query on:
	 *
	 *     $viewport = wp_get_global_settings( array( 'viewport' ) );
	 *     $query    = WP_Viewport_Sizes::get_query_up_to( $viewport, '@tablet' );
	 *     $context  = array( 'query' => substr( $query ?? '', strlen( '@media ' ) ) );
	 *
	 * And its script asks the browser:
	 *
	 *     const isSmall = matchMedia( getContext().query ).matches;
	 *
	 * That only works for a size of the screen, and not for the space of a block.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed  $settings The setting `viewport`.
	 * @param string $size     Name of the size in styles, such as `@tablet`.
	 * @return string|null The query, or null when there is no such size, or it has no end.
	 */
	public static function get_query_up_to( $settings, string $size ): ?string {
		$sizes = WP_Theme_JSON_Sanitizer::sanitize_viewport_settings( $settings );
		$value = str_starts_with( $size, '@' ) ? $sizes[ substr( $size, 1 ) ] ?? null : null;
		$max   = is_array( $value ) ? $value['max'] ?? null : $value;
		if ( null === $max ) {
			return null;
		}
		return ( is_array( $value ) && isset( $value['container'] ) ? '@container ' . self::CONTAINER_NAME : '@media' ) . " (width <= {$max})";
	}

	/**
	 * Returns CSS that lets blocks with styles for their space know its width.
	 *
	 * The element around a block is the container, because no element can have styles for its own
	 * width. A container does not get its width from what is in it, so in a row or stack it has
	 * to fill the space instead.
	 *
	 * @since 7.3.0
	 *
	 * @param string $selector Selector of the blocks.
	 * @return string CSS.
	 */
	public static function get_container_css( string $selector ): string {
		$around = ":has(> {$selector})";
		return ":where({$around}){container: " . self::CONTAINER_NAME . ' / inline-size;}'
			. ":where(.is-layout-flex:not(.is-vertical) > {$around}){flex-grow: 1;}"
			. ":where(.is-layout-flex.is-vertical > {$around}){align-self: stretch;}";
	}

	/**
	 * Gives each width to one of the sizes.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $settings      The setting `viewport`.
	 * @param bool  $is_container Whether to return the sizes of the space of a block.
	 * @return array<string, array{ label: string, media_query: string }> The sizes. What is left is
	 *                                                                     `desktop`.
	 */
	private static function get_sizes( $settings, bool $is_container ): array {
		$settings = array_filter(
			WP_Theme_JSON_Sanitizer::sanitize_viewport_settings( $settings ),
			static fn( $size ) => ( is_array( $size ) && isset( $size['container'] ) ) === $is_container
		);
		if ( ! $settings ) {
			return array();
		}

		$labels = array(
			'mobile'  => __( 'Mobile' ),
			'tablet'  => __( 'Tablet' ),
			'desktop' => __( 'Desktop' ),
		);

		$groups = array(
			'max' => array(),
			'min' => array(),
		);
		foreach ( $settings as $name => $size ) {
			$size            = is_array( $size ) ? $size : array( 'max' => $size );
			$labels[ $name ] = $size['label'] ?? $labels[ $name ] ?? ucfirst( str_replace( '-', ' ', $name ) );
			$bound           = isset( $size['max'] ) ? 'max' : 'min';

			$groups[ $bound ][ $name ] = $size[ $bound ];
		}
		$compare = static fn( $a, $b ) => WP_Theme_JSON_Sanitizer::get_viewport_breakpoint_value_in_pixels( $a ) <=> WP_Theme_JSON_Sanitizer::get_viewport_breakpoint_value_in_pixels( $b );
		uasort( $groups['max'], $compare );
		uasort( $groups['min'], $compare );

		$queries = array();
		$lower   = null;
		foreach ( $groups['max'] as $name => $width ) {
			$queries[ $name ] = null === $lower ? "(width <= {$width})" : "({$lower} < width <= {$width})";
			$lower            = $width;
		}
		$starts             = array_values( $groups['min'] );
		$queries['desktop'] = $starts ? "({$lower} < width < {$starts[0]})" : "(width > {$lower})";
		foreach ( array_keys( $groups['min'] ) as $index => $name ) {
			$next             = $starts[ $index + 1 ] ?? null;
			$queries[ $name ] = null === $next ? "(width >= {$starts[ $index ]})" : "({$starts[ $index ]} <= width < {$next})";
		}

		$sizes = array();
		foreach ( $queries as $name => $query ) {
			$sizes[ $name ] = array(
				'label'       => $labels[ $name ],
				'media_query' => ( $is_container ? '@container ' . self::CONTAINER_NAME : '@media' ) . " {$query}",
			);
		}
		return $sizes;
	}
}
