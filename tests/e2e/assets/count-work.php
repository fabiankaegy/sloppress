<?php
/**
 * Prints how much a page needs from the server, for the test of the budget. It asks with a header.
 *
 * @package WordPress
 */

// Each test writes this file with another name, and they stay.
if ( isset( $_SERVER['HTTP_X_E2E_COUNT_WORK'] ) && ! defined( 'E2E_COUNT_WORK' ) ) {
	define( 'E2E_COUNT_WORK', true );
	if ( in_array( $_SERVER['HTTP_X_E2E_COUNT_WORK'], array( 'untouched', 'opened' ), true ) ) {
		// Opening the editor or Styles creates a term for the theme. From then on, each page looks for changes of its
		// styles and templates. Nearly every real site has it, so both have a budget.
		add_action(
			'wp_loaded',
			static function () {
				foreach ( get_terms(
					array(
						'taxonomy'   => 'wp_theme',
						'hide_empty' => false,
						'fields'     => 'ids',
					)
				) as $term_id ) {
					wp_delete_term( $term_id, 'wp_theme' );
				}
				if ( 'opened' === $_SERVER['HTTP_X_E2E_COUNT_WORK'] ) {
					// The same as the editor does. Only administrators can create the term.
					wp_set_current_user( 1 );
					WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
				}
			}
		);
	}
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
						'queries'   => get_num_queries(),
						'filters'   => array_sum( $wp_filters ),
						'php'       => count( $files ),
						'assistant' => array_values( preg_grep( '#/(assistant|references)\.php$|admin-app-assistant#', array_map( 'wp_normalize_path', $files ) ) ),
						'most'      => array_slice( arsort( $wp_filters ) ? $wp_filters : array(), 0, 8 ),
					)
				)
			);
		},
		PHP_INT_MIN
	);
}
