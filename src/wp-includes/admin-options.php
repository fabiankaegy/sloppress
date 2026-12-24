<?php
/**
 * Reads the options that every screen of the admin needs with one query.
 *
 * WordPress loads the options with `autoload` together. Every other option takes a query of its own, also one that
 * does not exist. WordPress and plugins read many of those on every screen, and most sites have no object cache that
 * keeps them. So WordPress remembers the names of those that two different screens have read. It never remembers a
 * value.
 *
 * @package WordPress
 * @subpackage Option
 * @since 7.3.0
 */

/**
 * Loads the options that the screens of the admin have in common.
 *
 * It runs before plugins load, because they read most of them.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_prime_admin_options(): void {
	if ( ! is_admin() || wp_doing_ajax() || wp_installing() || wp_using_ext_object_cache() ) {
		return;
	}

	$known = get_option( 'admin_option_names' );
	if ( ! is_array( $known ) || ! isset( $known['names'], $known['time'], $known['screen'] ) ) {
		$known = array(
			'names'  => array(),
			'time'   => 0,
			'screen' => '',
		);
	}
	// After a week, it learns again. That needs a screen that reads them as usual, to find those that nobody reads anymore.
	if ( $known['names'] && '' === $known['screen'] && $known['time'] > time() - WEEK_IN_SECONDS ) {
		wp_prime_option_caches( $known['names'] );
	}

	// The last thing on a screen that is complete.
	add_action( 'admin_footer', static fn() => add_action( 'shutdown', static fn() => _wp_learn_admin_options( $known ), 0 ) );
}

/**
 * Remembers which options a screen has read one by one.
 *
 * The names of the first screen wait for a second one, and only those that both have stay. That starts again after a
 * week, or when a screen reads many others, for example because of a new plugin.
 *
 * @since 7.3.0
 * @access private
 *
 * @global WP_Object_Cache $wp_object_cache The object cache.
 *
 * @param array $known {
 *     What WordPress remembers.
 *
 *     @type string[] $names  The names that it loads together.
 *     @type int      $time   When it learned them.
 *     @type string   $screen The screen that waits for a second one. Empty when nothing waits.
 *     @type string[] $new    The names of that screen.
 * }
 */
function _wp_learn_admin_options( array $known ): void {
	global $wp_object_cache;

	$screen = get_current_screen()->id ?? '';
	if ( $screen === $known['screen'] ) {
		return;
	}

	$missing = wp_cache_get( 'notoptions', 'options' );
	$prefix  = is_multisite() ? get_current_blog_id() . ':' : '';
	$names   = is_array( $missing ) ? array_keys( $missing ) : array();
	foreach ( array_keys( $wp_object_cache->cache['options'] ?? array() ) as $key ) {
		if ( '' === $prefix || str_starts_with( (string) $key, $prefix ) ) {
			$names[] = substr( (string) $key, strlen( $prefix ) );
		}
	}
	$names = array_values(
		array_filter(
			array_diff( $names, array( 'alloptions', 'notoptions', 'admin_option_names' ) ),
			// Only its current value counts for a lock. The names with a hash are different for each user or day.
			static fn( $name ) => ! preg_match( '/(?<![a-z])lock|[0-9a-f]{32}/i', $name ) && strlen( $name ) <= 191
		)
	);

	if ( '' !== $known['screen'] ) {
		$known = array(
			'names'  => array_slice( array_values( array_intersect( $names, $known['new'] ?? array() ) ), 0, 500 ),
			'time'   => time(),
			'screen' => '',
		);
	} elseif (
		$known['time'] <= time() - WEEK_IN_SECONDS ||
		// Not each time that someone opens a screen with many options of its own.
		( $known['time'] <= time() - HOUR_IN_SECONDS && count( array_diff( $names, $known['names'] ) ) > 40 )
	) {
		$known['screen'] = $screen;
		$known['new']    = $names;
	} else {
		return;
	}
	update_option( 'admin_option_names', $known, true );
}
