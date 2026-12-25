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
	$methods = wp_get_login_methods();
	if ( ! $methods ) {
		return;
	}
	$is_fixed = defined( 'WP_LOGIN_ONLY_WITH' );
	?>
<tr>
<th scope="row"><label for="login_only_with"><?php _e( 'Ways to log in' ); ?></label></th>
<td>
	<select name="login_only_with" id="login_only_with" aria-describedby="login-only-with-description"<?php disabled( $is_fixed ); ?>>
		<option value=""><?php _e( 'All, also with a password' ); ?></option>
		<?php foreach ( $methods as $name => $method ) : ?>
			<option value="<?php echo esc_attr( $name ); ?>"<?php selected( wp_get_only_login_method(), $name ); ?>>
				<?php
				/* translators: %s: The name of a company or a service. */
				echo esc_html( sprintf( __( 'Only with %s' ), $method['label'] ) );
				?>
			</option>
		<?php endforeach; ?>
	</select>
	<p class="description" id="login-only-with-description">
		<?php
		if ( $is_fixed ) {
			/* translators: 1: Name of a constant, 2: Name of a file. */
			printf( __( '%1$s in %2$s decides this.' ), '<code>WP_LOGIN_ONLY_WITH</code>', '<code>wp-config.php</code>' );
		} else {
			_e( 'When only one way is left and it does not work, administrators can still log in with their password and a code by email.' );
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
 * the form only has this one when there is a choice. `options.php` has checked the nonce and the user.
 */
function wp_save_login_setting() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- `options.php` checks it.
	$name = $_POST['login_only_with'] ?? null;
	if ( ! is_string( $name ) ) {
		return;
	}

	$name = wp_unslash( $name );
	if ( '' === $name || isset( wp_get_login_methods()[ $name ] ) ) {
		update_option( 'login_only_with', $name );
	}
}
