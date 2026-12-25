<?php
/**
 * Administration API: How people log in, in the general settings
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Prints the row that says how people log in, when there is another way than a password.
 */
function wp_login_setting_row() {
	$methods    = array_filter( wp_get_login_methods(), static fn( $method ) => ! $method['is_hidden'] );
	$is_network = is_network_admin();
	$is_fixed   = defined( 'WP_LOGIN_ONLY_WITH' ) || ( ! $is_network && _wp_is_login_rule_of_network() );
	$current    = $is_network ? _wp_get_login_rule_of_network() : wp_get_only_login_method();
	if ( ! $methods && ! $current ) {
		return;
	}

	// The rule stays when its plugin is not active, and has to be there to be turned off.
	if ( $current && ! isset( $methods[ $current ] ) ) {
		$methods[ $current ] = array( 'label' => $current );
	}
	?>
<tr>
<th scope="row"><label for="login_only_with"><?php _e( 'Ways to log in' ); ?></label></th>
<td>
	<select name="login_only_with" id="login_only_with" aria-describedby="login-only-with-description"<?php disabled( $is_fixed ); ?>>
		<option value=""><?php echo esc_html( $is_network ? __( 'Each site decides' ) : __( 'All, also with a password' ) ); ?></option>
		<?php foreach ( $methods as $name => $method ) : ?>
			<option value="<?php echo esc_attr( $name ); ?>"<?php selected( $current, $name ); ?>>
				<?php
				/* translators: %s: The name of a company or a service. */
				echo esc_html( sprintf( __( 'Only with %s' ), $method['label'] ) );
				?>
			</option>
		<?php endforeach; ?>
	</select>
	<p class="description" id="login-only-with-description">
		<?php
		if ( $is_fixed && ! defined( 'WP_LOGIN_ONLY_WITH' ) ) {
			_e( 'The network decides this for all of its sites.' );
		} elseif ( $is_fixed ) {
			/* translators: 1: Name of a constant, 2: Name of a file. */
			printf( __( '%1$s in %2$s decides this.' ), '<code>WP_LOGIN_ONLY_WITH</code>', '<code>wp-config.php</code>' );
		} elseif ( $is_network ) {
			_e( 'Another choice than the first counts for all sites. When that way does not work, super admins can still log in with their password and a code by email.' );
		} else {
			_e( 'When only one way is left and it does not work, administrators can still log in with their password and a code by email.' );
			if ( is_multisite() ) {
				echo ' ' . __( 'People who log in on another site of the network are logged in here too, so only the network can rule that out.' );
			}
		}
		if ( ! $is_fixed ) {
			echo ' ';
			if ( current_user_can( 'edit_users' ) ) {
				printf(
					/* translators: %s: URL of the list of users. */
					__( 'People who are logged in already stay logged in. You can log them out on the page of each <a href="%s">user</a>.' ),
					esc_url( self_admin_url( 'users.php' ) )
				);
			} else {
				_e( 'People who are logged in already stay logged in.' );
			}
		}
		?>
	</p>
</td>
</tr>
	<?php
}

/**
 * Saves how people log in.
 *
 * It is not in the list of options in `options.php`, because WordPress empties those that a form does not have, and
 * the form only has this one when there is a choice. `options.php`, or `settings.php`
 * for a network, has checked the nonce and the user.
 */
function wp_save_login_setting() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- `options.php` checks it.
	$name = $_POST['login_only_with'] ?? null;
	if ( ! is_string( $name ) ) {
		return;
	}

	$name = wp_unslash( $name );
	if ( '' === $name || isset( wp_get_login_methods()[ $name ] ) && ! wp_get_login_methods()[ $name ]['is_hidden'] ) {
		if ( is_network_admin() ) {
			update_site_option( 'login_only_with', $name );
		} elseif ( ! _wp_is_login_rule_of_network() ) {
			update_option( 'login_only_with', $name );
		}
	}
}
