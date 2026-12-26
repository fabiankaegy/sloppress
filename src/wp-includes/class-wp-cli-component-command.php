<?php
/**
 * WP_CLI_Component_Command class.
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * Lists the versions of a component, which is a synced pattern, and checks them.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_CLI_Component_Command {

	/**
	 * Lists the versions: each screen size, state, and choice of an option.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The name of the pattern, such as `my-theme/card`. For one that a user created, it is `core/block/<ID>`.
	 *
	 * [--format=<format>]
	 * : The format of the list.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp component versions my-theme/card
	 *
	 * @since 7.3.0
	 *
	 * @param string[]              $args       The name.
	 * @param array<string, string> $assoc_args The options.
	 */
	public function versions( $args, $assoc_args ) {
		$versions = wp_get_component_versions( $args[0] );
		if ( is_wp_error( $versions ) ) {
			WP_CLI::error( $versions );
		}
		WP_CLI\Utils\format_items( $assoc_args['format'], $versions, 'json' === $assoc_args['format'] ? array_keys( $versions[0] ) : array( 'group', 'label', 'width' ) );
	}

	/**
	 * Checks all versions in a browser without a window. It finds text that is cut, scrolling to the side, too
	 * little contrast, targets that are hard to tap, and states that only have another color.
	 *
	 * The command fails when something is broken, so that it can be a step of a build.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The name of the pattern, such as `my-theme/card`. For one that a user created, it is `core/block/<ID>`.
	 *
	 * [--browser=<path>]
	 * : Path to Chrome, Chromium or Edge. By default, one that is installed.
	 *
	 * [--format=<format>]
	 * : The format of the result.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp component check my-theme/card
	 *     wp component check core/block/12 --format=json
	 *
	 * @since 7.3.0
	 *
	 * @param string[]              $args       The name.
	 * @param array<string, string> $assoc_args The options.
	 */
	public function check( $args, $assoc_args ) {
		$result = wp_check_component( $args[0], $assoc_args['browser'] ?? '' );
		if ( is_wp_error( $result ) ) {
			if ( 'no_browser' === $result->get_error_code() ) {
				WP_CLI::log( wp_get_component_check_url( $args[0] ) );
			}
			WP_CLI::error( $result );
		}
		if ( 'json' === $assoc_args['format'] ) {
			WP_CLI::print_value( $result, array( 'format' => 'json' ) );
			if ( $result['problems'] ) {
				WP_CLI::halt( 1 );
			}
			return;
		}
		$count = count( $result['versions'] );
		if ( ! $result['problems'] ) {
			WP_CLI::success( "Nothing is broken in $count versions." );
			return;
		}
		$rows = array_map(
			static fn( $problem ) => array(
				'block'    => $problem['name'] ? $problem['name'] : $problem['block'],
				'problem'  => $problem['message'],
				'versions' => implode( ', ', $problem['versions'] ),
			),
			$result['problems']
		);
		WP_CLI\Utils\format_items( 'table', $rows, array( 'block', 'problem', 'versions' ) );
		WP_CLI::error( sprintf( 'Checked %d versions, and found %d problems.', $count, count( $rows ) ) );
	}
}
