<?php
/**
 * Prints how much a page needs from the server, for the test of the budget. It asks with a header.
 *
 * @package WordPress
 */

// Each test writes this file with another name, and they stay.
if ( isset( $_SERVER['HTTP_X_E2E_COUNT_WORK'] ) && ! defined( 'E2E_COUNT_WORK' ) ) {
	define( 'E2E_COUNT_WORK', true );
	add_action(
		'shutdown',
		static function () {
			global $wp_filters;
			// The plugins of the tests that ran before are still there, and are not a part of the page.
			$files = array_filter(
				get_included_files(),
				static fn( $file ) => ! str_starts_with( wp_normalize_path( $file ), wp_normalize_path( realpath( WPMU_PLUGIN_DIR ) ) )
			);
			printf(
				'<!-- work: %s -->',
				wp_json_encode(
					array(
						'queries' => get_num_queries(),
						'filters' => array_sum( $wp_filters ),
						'php'     => count( $files ),
						'most'    => array_slice( arsort( $wp_filters ) ? $wp_filters : array(), 0, 8 ),
					)
				)
			);
		},
		PHP_INT_MIN
	);
}
