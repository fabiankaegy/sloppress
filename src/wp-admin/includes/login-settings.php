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

/**
 * Prints the row that says which roles need two-factor authentication. In a network, only the network has it.
 */
function wp_two_factor_rule_setting_row() {
	if ( is_multisite() && ! is_network_admin() ) {
		return;
	}
	$rule   = WP_Two_Factor_Rule::get();
	$reason = WP_Two_Factor_Rule::can_turn_on();
	// Who can not turn it on can still turn it off.
	$is_locked = is_wp_error( $reason ) && ! $rule['roles'];
	?>
<tr class="two-factor-required-wrap">
<th scope="row"><?php _e( 'Require two-factor authentication' ); ?></th>
<td>
	<fieldset aria-describedby="two-factor-required-description"<?php disabled( $is_locked || WP_Two_Factor_Rule::is_off_by_constant() ); ?>>
		<legend class="screen-reader-text"><span><?php _e( 'Require two-factor authentication' ); ?></span></legend>
		<input type="hidden" name="two_factor_rule" value="1" />
		<?php foreach ( WP_Two_Factor_Rule::get_choices() as $role => $label ) : ?>
			<label><input type="checkbox" name="two_factor_roles[]" value="<?php echo esc_attr( $role ); ?>"<?php checked( isset( $rule['roles'][ $role ] ) ); ?> /> <?php echo esc_html( $label ); ?></label><br />
		<?php endforeach; ?>
		<label for="two_factor_days"><?php _e( 'Days to set it up' ); ?></label>
		<input type="number" class="small-text" name="two_factor_days" id="two_factor_days" min="0" max="<?php echo WP_Two_Factor_Rule::LONGEST_DAYS; ?>" value="<?php echo $rule['days']; ?>" />
	</fieldset>
	<p class="description" id="two-factor-required-description">
		<?php
		if ( WP_Two_Factor_Rule::is_off_by_constant() ) {
			/* translators: 1: Name of a constant, 2: Name of a file. */
			printf( __( '%1$s in %2$s turns this off.' ), '<code>WP_TWO_FACTOR_REQUIRED</code>', '<code>wp-config.php</code>' );
		} elseif ( $is_locked ) {
			echo esc_html( $reason->get_error_message() ) . ' <a href="' . esc_url( WP_Two_Factor::get_url() ) . '">' . __( 'Two-factor authentication' ) . '</a>';
		} else {
			_e( 'The login reminds people until then. After that, they get a code by email when they log in, and set it up right there. So the site has to be able to send emails. People who log in with the account of a company are not asked.' );
		}
		?>
	</p>
	<?php
	$count = $rule['roles'] && ! WP_Two_Factor_Rule::is_off_by_constant() ? WP_Two_Factor_Rule::count_users() : array( 'all' => 0 );
	if ( $count['all'] ) :
		?>
	<p class="two-factor-missing">
		<?php
		if ( $count['missing'] ) {
			$text = sprintf(
				/* translators: 1: Number of people who have not set it up, 2: Number of all people who need it. */
				_n( '%1$s of %2$s person has not set it up yet.', '%1$s of %2$s people have not set it up yet.', $count['all'] ),
				number_format_i18n( $count['missing'] ),
				number_format_i18n( $count['all'] )
			);
			echo esc_html( $text );
			if ( current_user_can( 'edit_users' ) ) {
				echo ' <a href="' . esc_url( WP_Two_Factor_Rule::get_missing_url() ) . '">' . esc_html__( 'Show them' ) . '</a>';
			}
		} else {
			_e( 'Everybody who needs it has set it up.' );
		}
		?>
	</p>
	<?php endif; ?>
</td>
</tr>
	<?php
}

/**
 * Saves which roles need two-factor authentication. See wp_save_login_setting().
 */
function wp_save_two_factor_rule() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- `options.php` checks it.
	if ( ! isset( $_POST['two_factor_rule'] ) || ( is_multisite() && ! is_network_admin() ) ) {
		return;
	}
	$roles = array_filter( (array) wp_unslash( $_POST['two_factor_roles'] ?? array() ), 'is_string' );
	$days  = $_POST['two_factor_days'] ?? '';
	$days  = is_numeric( $days ) ? (int) $days : WP_Two_Factor_Rule::DAYS;
	// phpcs:enable

	// Someone who has not tried it can only take roles out.
	if ( is_wp_error( WP_Two_Factor_Rule::can_turn_on() ) ) {
		$old   = WP_Two_Factor_Rule::get();
		$roles = array_intersect( $roles, array_keys( $old['roles'] ) );
		$days  = max( $days, $old['days'] );
	}
	WP_Two_Factor_Rule::save( $roles, $days );
}
