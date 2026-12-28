<?php
/**
 * Connects people with services: where a login starts and ends, and the row in the profile.
 *
 * The login itself is in `wp-includes/class-wp-connector-login.php`. The connection of the site is on the screen
 * Settings → Connections, see `admin-app-connectors.php`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Returns the address that starts the login at a service. It works for the current user, and for a day.
 *
 * @since 7.3.0
 *
 * @param string $id        The ID of the connector.
 * @param bool   $is_own    Optional. Whether it is for the connection of the current user, and not for the one of the site.
 *                          Default true.
 * @param string $return_to Optional. The address in the admin where people come back to. By default, where they see the connection.
 * @return string The address. Empty when the user can not connect this.
 */
function wp_get_connector_login_url( $id, $is_own = true, $return_to = '' ) {
	if ( ! WP_Connector_Login::can_connect( $id, $is_own ? get_current_user_id() : 0 ) ) {
		return '';
	}
	return add_query_arg(
		array_filter(
			array(
				'action'    => 'connector_start',
				'connector' => $id,
				'own'       => $is_own ? 1 : 0,
				'return_to' => rawurlencode( $return_to ),
				'_wpnonce'  => wp_create_nonce( "connector_start_$id" ),
			)
		),
		admin_url( 'admin-post.php' )
	);
}

/**
 * Sends the person to the service.
 *
 * @access private
 */
function _wp_start_connector_login() {
	$id = sanitize_key( $_GET['connector'] ?? '' );
	check_admin_referer( "connector_start_$id" );
	$owner = empty( $_GET['own'] ) ? 0 : get_current_user_id();
	if ( ! WP_Connector_Login::can_connect( $id, $owner ) ) {
		wp_die( __( 'Sorry, you are not allowed to do that.' ), 403 );
	}
	$return_to = wp_validate_redirect( wp_unslash( $_GET['return_to'] ?? '' ) );
	$url       = WP_Connector_Login::start( $id, $owner, $return_to );
	if ( is_wp_error( $url ) ) {
		_wp_return_from_connector_login( $id, $owner, $return_to, $url );
	}
	nocache_headers();
	wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- It is the address of the service, from the code of the connector.
	exit;
}
add_action( 'admin_post_connector_start', '_wp_start_connector_login' );

/**
 * Takes the answer of the service.
 *
 * @access private
 */
function _wp_finish_connector_login() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The state is the nonce, see WP_Connector_Login::finish().
	$id    = sanitize_key( $_GET['connector'] ?? '' );
	$query = array();
	foreach ( array( 'state', 'code', 'error', 'iss' ) as $name ) {
		$query[ $name ] = is_string( $_GET[ $name ] ?? null ) ? wp_unslash( $_GET[ $name ] ) : '';
	}
	// phpcs:enable
	$login = WP_Connector_Login::finish( $id, $query );
	if ( is_wp_error( $login ) ) {
		$data = (array) $login->get_error_data();
		_wp_return_from_connector_login( $id, $data['owner'] ?? get_current_user_id(), $data['return_to'] ?? '', $login );
	}
	_wp_return_from_connector_login( $id, $login['owner'], $login['return_to'] );
}
add_action( 'admin_post_connector_login', '_wp_finish_connector_login' );
// Someone whose login ended in the meantime logs in, and comes back here.
add_action( 'admin_post_nopriv_connector_login', 'auth_redirect' );

/**
 * Leads back to where the login started.
 *
 * @access private
 *
 * @param string        $id        The ID of the connector.
 * @param int           $owner     The ID of the user, or 0 for the site.
 * @param string        $return_to Where to go. Empty for where people see the connection.
 * @param WP_Error|null $error     Optional. Why it did not work. Default null.
 * @return never
 */
function _wp_return_from_connector_login( $id, $owner, $return_to, $error = null ) {
	if ( $error ) {
		set_transient( 'wp_connector_problem_' . get_current_user_id(), $error->get_error_message(), 5 * MINUTE_IN_SECONDS );
	}
	if ( '' === $return_to ) {
		$return_to = $owner ? admin_url( 'profile.php#connected-services' ) : admin_url( "options-connectors.php?connector=$id" );
	}
	nocache_headers();
	wp_safe_redirect( $return_to );
	exit;
}

/**
 * Returns why the last login of the current user at a service did not work, and forgets it.
 *
 * @since 7.3.0
 *
 * @return string The text. Empty when it worked.
 */
function wp_get_connector_login_problem() {
	$name    = 'wp_connector_problem_' . get_current_user_id();
	$problem = get_transient( $name );
	if ( $problem ) {
		delete_transient( $name );
	}
	return (string) $problem;
}

/**
 * Ends the connection of the current user.
 *
 * @access private
 */
function _wp_end_connector_login() {
	$id = sanitize_key( $_GET['connector'] ?? '' );
	check_admin_referer( "connector_end_$id" );
	if ( wp_is_connector_registered( $id ) ) {
		wp_disconnect_connector( $id, get_current_user_id() );
	}
	_wp_return_from_connector_login( $id, get_current_user_id(), '' );
}
add_action( 'admin_post_connector_end', '_wp_end_connector_login' );

/**
 * Prints the row with the services in the profile.
 *
 * @access private
 *
 * @param WP_User $user The user of the profile.
 */
function _wp_print_connected_services_row( $user ) {
	// Nobody else can see or change them.
	if ( get_current_user_id() !== $user->ID ) {
		return;
	}
	$rows = array();
	foreach ( wp_get_connectors() as $id => $connector ) {
		$url = wp_get_connector_login_url( $id );
		if ( ! $url ) {
			continue;
		}
		$state = wp_get_connector_state( $id, $user->ID );
		$name  = $connector['name'];
		if ( 'none' === $state['state'] ) {
			$text = __( 'Not connected' );
		} elseif ( 'connected' === $state['state'] ) {
			/* translators: %s: Name of an account in another service. */
			$text = $state['account'] ? sprintf( __( 'Connected as %s' ), $state['account'] ) : __( 'Connected' );
		} else {
			$text = $state['reason'];
		}
		$links = array();
		if ( ! WP_Connector_Login::get_app( $id ) && ( ! isset( $connector['authentication']['server'] ) || get_option( "wp_connector.needs_app.$id" ) ) ) {
			$text = __( 'An administrator has to set this up first.' );
		} elseif ( 'connected' !== $state['state'] ) {
			$links[] = '<a href="' . esc_url( $url ) . '">' . esc_html(
				/* translators: %s: Name of a service. */
				sprintf( __( 'Connect with %s' ), $name )
			) . '</a>';
		}
		if ( 'none' !== $state['state'] ) {
			$links[] = '<a href="' . esc_url( wp_nonce_url( admin_url( "admin-post.php?action=connector_end&connector=$id" ), "connector_end_$id" ) ) . '" aria-label="' . esc_attr(
				/* translators: %s: Name of a service. */
				sprintf( __( 'Disconnect %s' ), $name )
			) . '">' . esc_html__( 'Disconnect' ) . '</a>';
		}
		$rows[] = '<li><strong>' . esc_html( $name ) . '</strong> ' . esc_html( $text ) . ' ' . implode( ' ', $links ) . '</li>';
	}
	if ( ! $rows ) {
		return;
	}
	$problem = wp_get_connector_login_problem();
	?>
	<tr class="user-connected-services-wrap" id="connected-services">
		<th><?php esc_html_e( 'Connected services' ); ?></th>
		<td>
			<?php if ( $problem ) : ?>
				<p class="connected-services-problem" role="alert"><?php echo esc_html( $problem ); ?></p>
			<?php endif; ?>
			<ul><?php echo implode( '', $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?></ul>
			<p class="description"><?php esc_html_e( 'With your own account, WordPress can also read what only you can open there. Nobody else sees it, until you bring it into a post. The assistant on this site can search there for you without asking, and the service sees what it searches for.' ); ?></p>
		</td>
	</tr>
	<?php
}
