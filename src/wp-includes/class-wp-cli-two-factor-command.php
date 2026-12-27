<?php
/**
 * WP_CLI_Two_Factor_Command class.
 *
 * @package WordPress
 */

/**
 * Shows, resets and imports two-factor authentication.
 *
 * @access private
 */
final class WP_CLI_Two_Factor_Command {

	/**
	 * Lists who has two-factor authentication.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : How to show the list.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - count
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp two-factor list
	 *
	 * @subcommand list
	 *
	 * @param string[]              $args       Not used.
	 * @param array<string, string> $assoc_args The options.
	 */
	public function list_( $args, $assoc_args ) {
		$rows = array();
		foreach ( WP_Two_Factor::get_user_ids() as $id ) {
			$user = get_userdata( $id );
			if ( ! $user ) {
				continue;
			}
			$state  = WP_Two_Factor::get_state( $user->ID );
			$rows[] = array(
				'ID'             => $user->ID,
				'user_login'     => $user->user_login,
				'app'            => $state['app'] ? ( $state['app']['isBroken'] ? 'broken' : 'works' ) : '',
				'passkeys'       => count( WP_Passkeys::get_all( $user->ID ) ),
				'recovery_codes' => $state['recovery']['left'] ?? 0,
			);
		}
		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'ID', 'user_login', 'app', 'passkeys', 'recovery_codes' ) );
	}

	/**
	 * Turns it off for someone who can not log in anymore.
	 *
	 * They get an email about it, and can log in with their password.
	 *
	 * ## OPTIONS
	 *
	 * <user>
	 * : The ID, username or email address.
	 *
	 * ## EXAMPLES
	 *
	 *     wp two-factor reset mara
	 *
	 * @param string[] $args The user.
	 */
	public function reset( $args ) {
		$user   = ( new WP_CLI\Fetchers\User() )->get_check( $args[0] );
		$result = WP_Two_Factor::reset( $user );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result );
		}
		if ( ! $result ) {
			WP_CLI::warning( "$user->user_login has no two-factor authentication and no passkeys." );
			return;
		}
		WP_CLI::success( "$user->user_login can log in with the password." );
	}

	/**
	 * Says which roles need two-factor authentication.
	 *
	 * The roles replace the ones from before. Without any, only the days change, or nothing.
	 *
	 * ## OPTIONS
	 *
	 * [<role>...]
	 * : The roles, such as administrator. In a network, super_admin is one too.
	 *
	 * [--days=<days>]
	 * : How many days people have to set it up.
	 *
	 * [--none]
	 * : Nobody needs it anymore, for example when the site can not send emails.
	 *
	 * ## EXAMPLES
	 *
	 *     wp two-factor require administrator editor --days=14
	 *     wp two-factor require --none
	 *
	 * @subcommand require
	 *
	 * @param string[]              $args       The roles.
	 * @param array<string, string> $assoc_args The options.
	 */
	public function require_( $args, $assoc_args ) {
		$unknown = array_diff( $args, array_keys( WP_Two_Factor_Rule::get_choices() ) );
		if ( $unknown ) {
			WP_CLI::error( 'There is no role ' . implode( ', ', $unknown ) . '.' );
		}
		$rule = WP_Two_Factor_Rule::get();
		$days = $assoc_args['days'] ?? $rule['days'];
		if ( ! preg_match( '/^\d+$/D', (string) $days ) ) {
			WP_CLI::error( 'The days have to be a number.' );
		}
		if ( isset( $assoc_args['none'] ) ) {
			WP_Two_Factor_Rule::save( array(), (int) $days );
		} elseif ( $args || isset( $assoc_args['days'] ) ) {
			WP_Two_Factor_Rule::save( $args ? $args : array_keys( $rule['roles'] ), (int) $days );
		}
		$rule = WP_Two_Factor_Rule::get();
		WP_CLI::success( $rule['roles'] ? implode( ', ', array_keys( $rule['roles'] ) ) . " need it after {$rule['days']} days." : 'Nobody needs it.' );
	}

	/**
	 * Takes over what a plugin has stored, so that nobody has to set up their app again.
	 *
	 * It reads the user meta of the plugin, and does not change it. Turn the plugin off after that, or people are
	 * asked twice. Who has two-factor authentication in WordPress already stays as they are.
	 *
	 * ## OPTIONS
	 *
	 * --secret-key=<key>
	 * : The meta key with the secret of the app. It has to be readable, in Base32, for codes of 6 digits.
	 *
	 * [--codes-key=<key>]
	 * : The meta key with a list of hashed recovery codes.
	 *
	 * [--dry-run]
	 * : Only say what would happen.
	 *
	 * ## EXAMPLES
	 *
	 *     wp two-factor import --secret-key=_my_plugin_secret --codes-key=_my_plugin_codes --dry-run
	 *
	 * @param string[]              $args       Not used.
	 * @param array<string, string> $assoc_args The options.
	 */
	public function import( $args, $assoc_args ) {
		$count = 0;
		foreach ( get_users(
			array(
				'blog_id'  => 0,
				'meta_key' => $assoc_args['secret-key'],
			)
		) as $user ) {
			$secret = get_user_meta( $user->ID, $assoc_args['secret-key'], true );
			$codes  = isset( $assoc_args['codes-key'] ) ? get_user_meta( $user->ID, $assoc_args['codes-key'], true ) : array();
			$result = WP_Two_Factor::import( $user->ID, $secret, $codes, isset( $assoc_args['dry-run'] ) );
			if ( is_wp_error( $result ) ) {
				WP_CLI::warning( "$user->user_login: " . $result->get_error_message() );
			} else {
				WP_CLI::log( "$user->user_login: $result recovery codes" );
				++$count;
			}
		}
		WP_CLI::success( isset( $assoc_args['dry-run'] ) ? "$count users would be imported." : "$count users were imported." );
	}
}
