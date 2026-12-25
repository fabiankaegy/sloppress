<?php
/**
 * Other ways to log in than a password, such as the account of a company.
 *
 * @package WordPress
 */

/**
 * Registers a way to log in.
 *
 * The login shows a button "Continue with …" for it. A click leads to the address that `url` returns. When the
 * person is back, the plugin finds out who they are, and calls wp_finish_login().
 *
 *     add_action(
 *         'login_methods_init',
 *         static function () {
 *             wp_register_login_method(
 *                 'my-plugin/acme',
 *                 array(
 *                     'label' => 'Acme',
 *                     'icon'  => plugins_url( 'acme.svg', __FILE__ ),
 *                     'url'   => 'my_plugin_get_acme_url',
 *                 )
 *             );
 *         }
 *     );
 *
 * It only works on the action `login_methods_init`. Add the callback when the plugin loads.
 *
 * @global array[]|null $wp_login_methods The ways to log in, by name.
 *
 * @param string $name The name, with a prefix.
 * @param array  $args {
 *     The way to log in.
 *
 *     @type string   $label The name that people know, such as the one of the company. It is not translated.
 *     @type string   $icon  The address of a square image. Default empty string.
 *     @type callable $url   Returns the address to go to, or a WP_Error. It runs after the click, so it can store
 *                           what the plugin needs when the person is back.
 *     @type int      $order Lower numbers come first. Default 10.
 * }
 * @return bool Whether it is registered.
 */
function wp_register_login_method( $name, $args ) {
	global $wp_login_methods;

	if ( ! doing_action( 'login_methods_init' ) || ! is_callable( $args['url'] ?? null ) || empty( $args['label'] ) ) {
		_doing_it_wrong(
			__FUNCTION__,
			/* translators: 1: Name of a way to log in, 2: Name of an action. */
			sprintf( __( '"%1$s" needs a label and a callback for the URL, and has to be registered on the action %2$s.' ), esc_html( $name ), '<code>login_methods_init</code>' ),
			'7.3.0'
		);
		return false;
	}

	$wp_login_methods[ $name ] = wp_parse_args(
		$args,
		array(
			'icon'  => '',
			'order' => 10,
		)
	);

	return true;
}

/**
 * Returns the ways to log in, apart from the password.
 *
 * @global array[]|null $wp_login_methods The ways to log in, by name. Null until something asks for them.
 *
 * @return array[] The ways by name, in their order.
 */
function wp_get_login_methods() {
	global $wp_login_methods;

	if ( null === $wp_login_methods ) {
		$wp_login_methods = array();

		/**
		 * Fires when WordPress needs the ways to log in, to register them with wp_register_login_method().
		 */
		do_action( 'login_methods_init' );
		uasort( $wp_login_methods, static fn( $a, $b ) => $a['order'] <=> $b['order'] );
	}

	return $wp_login_methods;
}

/**
 * Returns the name of the only way to log in, when the site allows no other.
 *
 * It is the option `login_only_with`, of the site or of the network. The one of the network counts for all of its
 * sites. The constant `WP_LOGIN_ONLY_WITH` in wp-config.php overrules both, and an empty one turns the rule off. When
 * its plugin is not active, the rule does not apply, because nobody could log in.
 *
 * @return string|null The name, or null when people can use a password.
 */
function wp_get_only_login_method() {
	$name = _wp_is_login_rule_of_network() ? _wp_get_login_rule_of_network() : get_option( 'login_only_with', '' );

	return is_string( $name ) && isset( wp_get_login_methods()[ $name ] ) ? $name : null;
}

/**
 * Returns the only way to log in that wp-config.php or the network has decided, or null when neither has.
 *
 * @access private
 *
 * @return mixed The name, an empty string when the constant turns the rule off, or null.
 */
function _wp_get_login_rule_of_network() {
	if ( defined( 'WP_LOGIN_ONLY_WITH' ) ) {
		return WP_LOGIN_ONLY_WITH;
	}

	$name = is_multisite() ? get_site_option( 'login_only_with', '' ) : '';
	return '' === $name ? null : $name;
}

/**
 * Whether a single site can not decide how people log in.
 *
 * @access private
 *
 * @return bool Whether wp-config.php or the network has decided it.
 */
function _wp_is_login_rule_of_network() {
	return null !== _wp_get_login_rule_of_network();
}

/**
 * Finishes the login of someone who comes back from another way to log in. This function exits.
 *
 * It does all that a login does: the open steps, the cookies, the hooks, and the page that the person wanted to see.
 *
 *     $user = my_plugin_check_answer(); // A WP_User, or a WP_Error with a text for the person.
 *     wp_finish_login( $user, array( 'method' => 'my-plugin/acme' ) );
 *
 * Only call it when the plugin has checked itself, on the server, that the provider says who this is, that the
 * answer is for this site, and that it belongs to a login that this browser has started.
 *
 * About `second_factor`: it says that nobody has to ask this person for a second factor again. It is only true when
 * the provider tells you so for this login, in what you have checked, such as `amr` or `acr` of OpenID Connect or
 * the `AuthnContextClassRef` of SAML. That the provider has two-factor authentication, or that the company requires
 * it, is not enough. When in doubt, leave it out: WordPress then asks people who have a second factor here.
 *
 * @param WP_User|WP_Error $user The user, or what went wrong. The login shows the text of an error.
 * @param array            $args {
 *     The login.
 *
 *     @type string      $method        The name of the registered way to log in.
 *     @type bool        $second_factor Whether the provider has checked a second factor in this login. Default false.
 *     @type bool        $remember      Whether to remember the user. Default false.
 *     @type string|null $redirect_to   Where to go. Default null, for the page where the login has started.
 * }
 */
function wp_finish_login( $user, $args ): never {
	$args   = wp_parse_args(
		$args,
		array(
			'method'        => '',
			'second_factor' => false,
			'remember'      => false,
			'redirect_to'   => null,
		)
	);
	$return = _wp_get_login_return();
	$target = (string) ( $args['redirect_to'] ?? $return['redirect_to'] );

	if ( $user instanceof WP_User && ! isset( wp_get_login_methods()[ $args['method'] ] ) ) {
		_doing_it_wrong( __FUNCTION__, __( 'The way to log in is not registered.' ), '7.3.0' );
		$user = new WP_Error( 'login_method_unknown', __( 'This way to log in is not available.' ) );
	}

	if ( $user instanceof WP_User ) {
		$user = $user->exists() ? wp_authenticate_spam_check( $user ) : new WP_Error( 'login_user_unknown', __( 'This account does not exist.' ) );
	}

	nocache_headers();

	if ( ! $user instanceof WP_User ) {
		$message = is_wp_error( $user ) ? wp_strip_all_tags( $user->get_error_message() ) : __( 'That did not work. Please try again.' );
		wp_safe_redirect(
			add_query_arg(
				urlencode_deep(
					array_filter(
						array(
							'login_error'     => $message,
							'login_error_key' => wp_hash( 'login_error|' . $message, 'nonce' ),
							'redirect_to'     => $target,
						)
					)
				),
				site_url( 'wp-login.php', 'login' )
			)
		);
		exit;
	}

	_wp_set_login_return( null );
	WP_Pending_Login::set_method( $user->ID, $args['method'], true === $args['second_factor'] );
	wp_set_auth_cookie( $user->ID, (bool) $args['remember'] );

	if ( WP_Pending_Login::is_held( $user->ID ) ) {
		wp_safe_redirect( _wp_get_login_step_url( array( 'redirect_to' => $target ) ) );
		exit;
	}

	_wp_after_login( $user );
	_wp_redirect_after_login( $user, '' === $target ? admin_url() : $target, $target );
}

/**
 * Leads to the right page after a login. This function exits.
 *
 * @access private
 *
 * @param WP_User $user        The user.
 * @param string  $redirect_to Where to go.
 * @param string  $requested   Where the person wanted to go, or an empty string.
 */
function _wp_redirect_after_login( WP_User $user, $redirect_to, $requested ): never {
	/** This filter is documented in wp-login.php */
	$redirect_to = apply_filters( 'login_redirect', $redirect_to, $requested, $user );

	if ( empty( $redirect_to ) || 'wp-admin/' === $redirect_to || admin_url() === $redirect_to ) {
		// The same as in wp-login.php.
		if ( is_multisite() && ! get_active_blog_for_user( $user->ID ) && ! is_super_admin( $user->ID ) ) {
			$redirect_to = user_admin_url();
		} elseif ( is_multisite() && ! $user->has_cap( 'read' ) ) {
			$redirect_to = get_dashboard_url( $user->ID );
		} elseif ( ! $user->has_cap( 'edit_posts' ) ) {
			$redirect_to = $user->has_cap( 'read' ) ? admin_url( 'profile.php' ) : home_url();
		} else {
			$redirect_to = admin_url();
		}
	}

	wp_safe_redirect( $redirect_to );
	exit;
}

/**
 * Returns the address that starts a way to log in.
 *
 * @access private
 *
 * @param string $name        The name.
 * @param string $redirect_to Optional. Where to go after the login. Default empty string.
 * @return string The address.
 */
function _wp_get_login_method_url( $name, $redirect_to = '' ) {
	return add_query_arg(
		urlencode_deep(
			array_filter(
				array(
					'method'      => $name,
					'redirect_to' => $redirect_to,
				)
			)
		),
		site_url( 'wp-login.php?action=login_with', 'login' )
	);
}

/**
 * Leads to the provider. This function exits.
 *
 * @access private
 */
function _wp_start_login_method(): never {
	$name        = isset( $_GET['method'] ) && is_string( $_GET['method'] ) ? wp_unslash( $_GET['method'] ) : '';
	$redirect_to = isset( $_GET['redirect_to'] ) && is_string( $_GET['redirect_to'] ) ? wp_unslash( $_GET['redirect_to'] ) : '';
	$method      = wp_get_login_methods()[ $name ] ?? null;
	$return      = _wp_get_login_return();

	_wp_set_login_return(
		array(
			'redirect_to' => $redirect_to,
			'time'        => $return['time'] > time() - MINUTE_IN_SECONDS ? $return['time'] : time(),
			'count'       => $return['time'] > time() - MINUTE_IN_SECONDS ? $return['count'] + 1 : 1,
		)
	);

	$url = $method ? call_user_func( $method['url'] ) : new WP_Error( 'login_method_unknown', __( 'This way to log in is not available.' ) );
	if ( ! is_string( $url ) || ! in_array( wp_parse_url( $url, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) ) {
		wp_finish_login( is_wp_error( $url ) ? $url : new WP_Error( 'login_method_url', __( 'This way to log in does not work at the moment.' ) ), array( 'redirect_to' => $redirect_to ) );
	}

	// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- The plugin says where the provider is.
	wp_redirect( $url );
	exit;
}

/**
 * Returns what the browser remembers while someone is at the provider.
 *
 * @access private
 *
 * @return array{redirect_to: string, time: int, count: int} The page to come back to, and how often a login has
 *                                                           started since a time.
 */
function _wp_get_login_return() {
	$cookie = $_COOKIE[ LOGIN_RETURN_COOKIE ] ?? '';
	$value  = is_string( $cookie ) ? json_decode( wp_unslash( $cookie ), true ) : null;

	return array(
		'redirect_to' => is_string( $value['redirect_to'] ?? null ) ? $value['redirect_to'] : '',
		'time'        => (int) ( $value['time'] ?? 0 ),
		'count'       => (int) ( $value['count'] ?? 0 ),
	);
}

/**
 * Sets what the browser remembers while someone is at the provider.
 *
 * @access private
 *
 * @param array|null $value The value, or null to forget it.
 */
function _wp_set_login_return( $value ) {
	$options = array(
		'expires'  => time() + HOUR_IN_SECONDS,
		'path'     => SITECOOKIEPATH,
		'domain'   => COOKIE_DOMAIN,
		'secure'   => is_ssl(),
		'httponly' => true,
	);

	if ( null !== $value ) {
		wp_set_cookie( LOGIN_RETURN_COOKIE, wp_json_encode( $value ), $options );
	} elseif ( isset( $_COOKIE[ LOGIN_RETURN_COOKIE ] ) ) {
		wp_remove_cookie( LOGIN_RETURN_COOKIE, $options );
	}
}

/**
 * Returns the error that a way to log in has sent to the login, or an empty string.
 *
 * Only WordPress can make such an address, so nobody can put a text of their own on the login of a site.
 *
 * @access private
 *
 * @return string The text, not escaped.
 */
function _wp_get_login_method_error() {
	$message = $_GET['login_error'] ?? '';
	$key     = $_GET['login_error_key'] ?? '';
	if ( ! is_string( $message ) || ! is_string( $key ) || '' === $message ) {
		return '';
	}

	$message = wp_unslash( $message );
	return hash_equals( wp_hash( 'login_error|' . $message, 'nonce' ), $key ) ? $message : '';
}

/**
 * Whether someone went to the provider three times in a minute, and always came back without being logged in.
 *
 * The provider can be gone, and then nothing tells WordPress about it.
 *
 * @access private
 *
 * @return bool Whether it looks like it.
 */
function _wp_is_login_method_broken() {
	$return = _wp_get_login_return();

	return $return['count'] >= 3 && $return['time'] > time() - MINUTE_IN_SECONDS;
}

/**
 * Whether the login has no form for a password, because the site allows only one way to log in.
 *
 * It leads there at once, except after an error, after logging out, and in the dialog for a session that has ended,
 * because other websites do not open in a frame.
 *
 * @access private
 *
 * @param bool   $interim_login Whether this is the dialog.
 * @param string $redirect_to   Where to go after the login, or an empty string.
 * @return bool Whether to leave out the form.
 */
function _wp_hide_password_login( $interim_login, $redirect_to ) {
	$only = wp_get_only_login_method();
	if ( ! $only || isset( $_REQUEST['password_login'] ) || 'POST' === $_SERVER['REQUEST_METHOD'] ) {
		return false;
	}

	$is_loop    = _wp_is_login_method_broken();
	$has_reason = array_intersect_key( $_GET, array_flip( array( 'loggedout', 'login_error', 'login_step', 'checkemail', 'registration' ) ) );

	if ( ! $interim_login && ! $is_loop && ! $has_reason ) {
		wp_safe_redirect( _wp_get_login_method_url( $only, $redirect_to ) );
		exit;
	}

	return true;
}

/**
 * Prints the buttons for the other ways to log in.
 *
 * @access private
 *
 * @param bool   $is_only       Whether there is no form above them.
 * @param bool   $interim_login Whether this is the dialog for a session that has ended.
 * @param string $redirect_to   Where to go after the login, or an empty string.
 */
function _wp_print_login_methods( $is_only, $interim_login, $redirect_to ) {
	$methods = wp_get_login_methods();
	$only    = wp_get_only_login_method();
	if ( $only ) {
		$methods = array( $only => $methods[ $only ] );
	}
	if ( ! $methods ) {
		return;
	}
	?>
	<div class="login-methods">
		<?php if ( ! $is_only ) : ?>
			<p class="login-methods-or"><span><?php _ex( 'or', 'Between the password and other ways to log in' ); ?></span></p>
		<?php endif; ?>
		<?php foreach ( $methods as $name => $method ) : ?>
			<p>
				<a class="button button-large login-method<?php echo $is_only ? ' button-primary' : ''; ?>" rel="nofollow" href="<?php echo esc_url( _wp_get_login_method_url( $name, $redirect_to ) ); ?>"<?php echo $interim_login ? ' target="_blank"' : ''; ?>>
					<?php if ( $method['icon'] ) : ?>
						<img src="<?php echo esc_url( $method['icon'] ); ?>" alt="" width="16" height="16" />
					<?php endif; ?>
					<?php
					/* translators: %s: The name of a company or a service. */
					echo esc_html( sprintf( __( 'Continue with %s' ), $method['label'] ) );
					?>
				</a>
			</p>
		<?php endforeach; ?>
		<?php if ( $is_only && ! $interim_login && ! ( defined( 'WP_LOGIN_WITHOUT_WAY_BACK' ) && WP_LOGIN_WITHOUT_WAY_BACK ) && ( _wp_get_login_method_error() || _wp_is_login_method_broken() ) ) : ?>
			<p class="login-methods-password">
				<a href="<?php echo esc_url( add_query_arg( urlencode_deep( array_filter( array( 'redirect_to' => $redirect_to ) ) ), site_url( 'wp-login.php?password_login=1', 'login' ) ) ); ?>"><?php _e( 'Log in as an administrator with a password' ); ?></a>
			</p>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Whether someone can use a password when the site allows only another way, so that nobody is locked out when that
 * way does not work. They get a code by email too, see WP_Login_Email_Code.
 *
 * Who can change the rule can do this. So when a network has decided it, the administrators of a single site can not
 * get around it. With the constant `WP_LOGIN_WITHOUT_WAY_BACK`, nobody can. Then only wp-config.php and WP-CLI help.
 *
 * @access private
 *
 * @param WP_User $user The user.
 * @return bool Whether they can.
 */
function _wp_can_always_use_password( WP_User $user ) {
	if ( defined( 'WP_LOGIN_WITHOUT_WAY_BACK' ) && WP_LOGIN_WITHOUT_WAY_BACK ) {
		return false;
	}

	if ( is_multisite() && _wp_is_login_rule_of_network() ) {
		return is_super_admin( $user->ID );
	}

	return is_super_admin( $user->ID ) || user_can( $user, 'manage_options' );
}

/**
 * Refuses passwords when the site allows only another way to log in.
 *
 * The answer is the same for a wrong and a right password.
 *
 * @access private
 *
 * @param WP_User|WP_Error|null $user     The user, or an error.
 * @param string                $username The username.
 * @param string                $password The password.
 * @return WP_User|WP_Error|null The user, or an error.
 */
function _wp_refuse_password_login( $user, $username = '', #[\SensitiveParameter] $password = '' ) {
	// Without a password, this is a plugin that has checked the person in another way.
	if ( '' === (string) $password || ! wp_get_only_login_method() ) {
		return $user;
	}

	if ( $user instanceof WP_User ) {
		if ( _wp_note_application_password() === $user->ID || get_current_user_id() === $user->ID ) {
			return $user;
		}

		$is_api = ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || wp_is_serving_rest_request();
		if ( ! $is_api && _wp_can_always_use_password( $user ) ) {
			return $user;
		}
	}

	return new WP_Error(
		'password_login_off',
		sprintf(
			/* translators: %s: The name of a company or a service. */
			__( '<strong>Error:</strong> You could not be logged in. On this site, people log in with %s. Only administrators can also use a password.' ),
			esc_html( wp_get_login_methods()[ wp_get_only_login_method() ]['label'] )
		)
	);
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once __DIR__ . '/class-wp-cli-two-factor-command.php';
	WP_CLI::add_command( 'two-factor', 'WP_CLI_Two_Factor_Command' );
}

/**
 * Registers the steps of WordPress.
 *
 * @access private
 */
function _wp_register_core_login_steps() {
	wp_register_login_step(
		'core/email-code',
		array(
			'title'     => __( 'Check your email' ),
			'button'    => __( 'Verify' ),
			'order'     => 5,
			'is_needed' => array( 'WP_Login_Email_Code', 'is_needed' ),
			'render'    => array( 'WP_Login_Email_Code', 'render' ),
			'submit'    => array( 'WP_Login_Email_Code', 'submit' ),
		)
	);
	wp_register_login_step(
		'core/two-factor',
		array(
			'title'     => __( 'Enter your code' ),
			'button'    => __( 'Verify' ),
			'order'     => 5,
			'is_needed' => array( 'WP_Two_Factor', 'is_step_needed' ),
			'ways'      => array( 'WP_Two_Factor', 'get_ways' ),
			'render'    => array( 'WP_Two_Factor', 'render_step' ),
			'submit'    => array( 'WP_Two_Factor', 'submit_step' ),
		)
	);
}
