<?php
/**
 * WP_CLI_Uses_Command class.
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * Tells where templates, patterns, menus, and images are used.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_CLI_Uses_Command {

	/**
	 * Tells where something is used.
	 *
	 * ## OPTIONS
	 *
	 * <type>
	 * : What it is.
	 * ---
	 * options:
	 *   - wp_template
	 *   - wp_template_part
	 *   - wp_block
	 *   - wp_navigation
	 *   - nav_menu
	 *   - attachment
	 * ---
	 *
	 * <id>
	 * : Its ID. Templates and template parts have one like `theme//slug`, and patterns from a file have their slug.
	 *
	 * [--per_page=<number>]
	 * : How many places to list.
	 * ---
	 * default: 100
	 * ---
	 *
	 * [--format=<format>]
	 * : `table` lists the places, and `json` has everything.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp uses get wp_block 12
	 *     wp uses get wp_template_part twentytwentyfive//header
	 *
	 * @since 7.3.0
	 *
	 * @param string[]              $args       The type and the ID.
	 * @param array<string, string> $assoc_args The options.
	 */
	public function get( $args, $assoc_args ) {
		$uses = wp_get_uses(
			$args[0],
			$args[1],
			array(
				'per_page'          => (int) $assoc_args['per_page'],
				// Who can run commands can read everything, unless they choose a user with `--user`.
				'check_permissions' => is_user_logged_in(),
			)
		);
		if ( is_wp_error( $uses ) ) {
			WP_CLI::error( $uses );
		}
		if ( 'json' === $assoc_args['format'] ) {
			WP_CLI::print_value( $uses, array( 'format' => 'json' ) );
			return;
		}

		WP_CLI::log( $uses['message'] );
		$places = $uses['items'] ? $uses['items'] : $uses['maybe'];
		if ( $places ) {
			WP_CLI\Utils\format_items( 'table', $places, array_keys( $places[0] ) );
		}
	}

	/**
	 * Counts the uses in all content now, instead of in the background.
	 *
	 * ## OPTIONS
	 *
	 * [--again]
	 * : Also counts what is counted already, for example after a change directly in the database.
	 *
	 * @since 7.3.0
	 *
	 * @param string[]              $args       Not used.
	 * @param array<string, string> $assoc_args The options.
	 */
	public function count( $args, $assoc_args ) {
		if ( ! empty( $assoc_args['again'] ) ) {
			WP_Uses_Index::start_again();
		}
		$start = microtime( true );
		do {
			$is_done = WP_Uses_Index::count_next();
			if ( ! $is_done && $GLOBALS['wpdb']->last_error ) {
				WP_CLI::error( $GLOBALS['wpdb']->last_error );
			}
		} while ( ! $is_done );

		WP_CLI::success( sprintf( 'All content is counted, in %.1f seconds.', microtime( true ) - $start ) );
	}
}
