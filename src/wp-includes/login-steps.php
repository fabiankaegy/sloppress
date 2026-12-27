<?php
/**
 * Steps between the password and being logged in.
 *
 * @package WordPress
 */

/**
 * Registers a step of the login.
 *
 * Someone who needs it is not logged in until it is done: not in the admin, on the site or in the REST API, no
 * matter which plugin has checked who they are. WordPress draws the page, also in the dialog for a session that has
 * ended, and the step has the fields.
 *
 *     add_action(
 *         'login_steps_init',
 *         static function () {
 *             wp_register_login_step(
 *                 'my-plugin/terms',
 *                 array(
 *                     'title'     => __( 'New terms', 'my-plugin' ),
 *                     'is_needed' => static fn( WP_User $user ) => ! get_user_meta( $user->ID, 'my_plugin_terms', true ),
 *                     'render'    => static function () {
 *                         echo '<p><label><input type="checkbox" name="my_plugin_terms" required> ' .
 *                             esc_html__( 'I accept the terms.', 'my-plugin' ) . '</label></p>';
 *                     },
 *                     'submit'    => static function ( WP_User $user ) {
 *                         if ( empty( $_POST['my_plugin_terms'] ) ) {
 *                             return new WP_Error( 'terms', __( 'Please accept the terms.', 'my-plugin' ) );
 *                         }
 *                         update_user_meta( $user->ID, 'my_plugin_terms', time() );
 *                         return true;
 *                     },
 *                 )
 *             );
 *         }
 *     );
 *
 * It only works on the action `login_steps_init`, which runs as soon as someone logs in. Add the callback when the
 * plugin loads and not on `init`, because some plugins log people in before that. The user is not the current user
 * in any of the callbacks. Register the step in each request, and let `is_needed` decide who gets it.
 *
 * In a network, someone who logs in on one site is logged in on all of them. So a plugin with a step has to be active
 * for the whole network, or people can log in on a site without it.
 *
 * @global array[]|null $wp_login_steps The steps, by name.
 *
 * @param string $name The name, with a prefix.
 * @param array  $args {
 *     The step.
 *
 *     @type string   $title       The title of the page.
 *     @type string   $description One sentence that says what to do. Default empty string.
 *     @type string   $button      The text of the button. Default "Continue". An empty string leaves it out.
 *     @type string[] $second_button Optional. The `name` and the `label` of a button for something else, such as "Later".
 *                                 It shows below the main one, and `$_POST` has its name when someone uses it.
 *     @type callable $is_needed   Gets the user, and returns whether they need this step now. The second argument says
 *                                 how they log in: `method` is the name of a registered way to log in, or an empty
 *                                 string, and `second_factor` whether that way has checked one already.
 *     @type callable $render      Gets the user, and prints the fields. The form and the button are there.
 *     @type callable $submit      Gets the user, and returns true or a WP_Error. The fields are in `$_POST`, with
 *                                 slashes. WordPress has checked where the form comes from, and limits how often a
 *                                 user can give a wrong answer. An error with the data `message` is no wrong answer,
 *                                 such as "A new code is on its way". This can run before `init` and `login_init`, so
 *                                 a step must not rely on what other plugins check there.
 *     @type callable $ways        Optional. Gets the user, and returns several ways to do the step, by name. Each has a
 *                                 `label` for the link that leads to it, and can have a `title`, `description` and
 *                                 `button` of its own. `render` and `submit` get the name of the way as the second
 *                                 argument. The first way shows first.
 *     @type int      $order       Lower numbers come first. Default 10.
 * }
 * @return bool Whether the step is registered.
 */
function wp_register_login_step( $name, $args ) {
	global $wp_login_steps;

	if ( ! doing_action( 'login_steps_init' ) ) {
		_doing_it_wrong(
			__FUNCTION__,
			/* translators: 1: Name of an action, 2: Name of a step. */
			sprintf( __( 'Steps of the login have to be registered on the action %1$s. The step "%2$s" was not.' ), '<code>login_steps_init</code>', esc_html( $name ) ),
			'7.3.0'
		);
		return false;
	}

	foreach ( array( 'is_needed', 'render', 'submit' ) as $callback ) {
		if ( ! is_callable( $args[ $callback ] ?? null ) ) {
			_doing_it_wrong(
				__FUNCTION__,
				/* translators: 1: Name of a step, 2: Name of an argument. */
				sprintf( __( 'The step "%1$s" needs the callback "%2$s".' ), esc_html( $name ), $callback ),
				'7.3.0'
			);
			return false;
		}
	}

	if ( is_multisite() && ! _wp_is_from_whole_network( $args['is_needed'] ) ) {
		_doing_it_wrong(
			__FUNCTION__,
			/* translators: %s: Name of a step. */
			sprintf( __( 'The plugin with the step "%s" has to be active for the whole network. People can log in without it on the other sites, and are then logged in here too.' ), esc_html( $name ) ),
			'7.3.0'
		);
	}

	$wp_login_steps[ $name ] = wp_parse_args(
		$args,
		array(
			'title'         => __( 'Log In' ),
			'description'   => '',
			'button'        => __( 'Continue' ),
			'second_button' => null,
			'ways'          => null,
			'order'         => 10,
		)
	);

	return true;
}

/**
 * Removes a step of the login. Use it on `login_steps_init`, with a high priority.
 *
 * @global array[]|null $wp_login_steps The steps, by name.
 *
 * @param string $name The name.
 */
function wp_unregister_login_step( $name ) {
	global $wp_login_steps;

	unset( $wp_login_steps[ $name ] );
}

/**
 * Returns the steps that someone still has to do to log in.
 *
 * @global array[]|null $wp_login_steps The steps, by name.
 *
 * @param WP_User  $user  The user.
 * @param string[] $done  Optional. The names of the steps that are done. Default none.
 * @param array    $login Optional. How they log in, with `method` and `second_factor`. Default with a password.
 * @return array[] The steps by name, in their order.
 */
function wp_get_open_login_steps( WP_User $user, array $done = array(), array $login = array() ) {
	global $wp_login_steps;

	$login += array(
		'method'        => '',
		'second_factor' => false,
	);

	$login['steps'] = $done;

	_wp_get_login_step_names();

	$steps = array_filter(
		$wp_login_steps,
		static fn( $step, $name ) => ! in_array( (string) $name, $done, true ) && call_user_func( $step['is_needed'], $user, $login ),
		ARRAY_FILTER_USE_BOTH
	);
	uasort( $steps, static fn( $a, $b ) => $a['order'] <=> $b['order'] );

	return $steps;
}

/**
 * Returns the names of all steps. It registers them first, and again when another callback was added since.
 *
 * @access private
 *
 * @global array[]|null $wp_login_steps The steps, by name. Null until something asks for them.
 * @global WP_Hook[]    $wp_filter      The hooks.
 *
 * @return string[] The names.
 */
function _wp_get_login_step_names() {
	global $wp_login_steps, $wp_filter;
	static $last_callbacks = null;

	$callbacks = isset( $wp_filter['login_steps_init'] ) ? array_map( 'array_keys', $wp_filter['login_steps_init']->callbacks ) : array();
	if ( null === $wp_login_steps || $callbacks !== $last_callbacks ) {
		$last_callbacks = $callbacks;
		$wp_login_steps = array();

		/**
		 * Fires when WordPress needs the steps of the login, to register them with wp_register_login_step().
		 */
		do_action( 'login_steps_init' );
	}

	return array_map( 'strval', array_keys( $wp_login_steps ) );
}

/**
 * Returns the names of steps that this site has, but that are not registered yet, because `init` is not done.
 *
 * A theme, or a plugin that adds its callback too late, is not there when another plugin logs someone in early. The
 * names are from the last time that everything was loaded. Without them, that person would be logged in without the
 * step. With them, the login waits, and the page of the step knows more.
 *
 * @access private
 *
 * @return string[] The names.
 */
function _wp_get_missing_login_steps() {
	if ( did_action( 'init' ) && ! doing_action( 'init' ) ) {
		return array();
	}

	return array_values( array_diff( (array) get_option( 'login_step_names', array() ), _wp_get_login_step_names() ) );
}

/**
 * Remembers the names of the steps of this site, see _wp_get_missing_login_steps().
 *
 * It runs in the admin, so also right after someone has activated a plugin, and at the login.
 *
 * @access private
 */
function _wp_store_login_step_names() {
	$names = _wp_get_login_step_names();
	sort( $names );
	if ( get_option( 'login_step_names', array() ) !== $names ) {
		update_option( 'login_step_names', $names, true );
	}
}

/**
 * Whether a callback is from WordPress, or from a plugin that is active for the whole network.
 *
 * @access private
 *
 * @param callable $callback The callback.
 * @return bool Whether it is. Also true when nobody can say it.
 */
function _wp_is_from_whole_network( $callback ) {
	try {
		$file = ( new ReflectionFunction( Closure::fromCallable( $callback ) ) )->getFileName();
	} catch ( ReflectionException $error ) {
		return true;
	}

	$file = wp_normalize_path( (string) $file );
	if ( str_starts_with( $file, wp_normalize_path( get_theme_root() ) . '/' ) ) {
		return false;
	}
	if ( ! str_starts_with( $file, wp_normalize_path( WP_PLUGIN_DIR ) . '/' ) ) {
		return true;
	}

	$folder = strtok( plugin_basename( $file ), '/' );
	foreach ( array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) as $plugin ) {
		if ( strtok( $plugin, '/' ) === $folder ) {
			return true;
		}
	}
	return false;
}

/**
 * Returns the address of the open step of a login.
 *
 * @access private
 *
 * @param array $args Optional. Arguments for the address, such as `redirect_to`. They are encoded here.
 * @return string The address.
 */
function _wp_get_login_step_url( array $args = array() ) {
	return add_query_arg( urlencode_deep( array_filter( $args ) ), site_url( 'wp-login.php?action=login_step', 'login' ) );
}

/**
 * Finishes what a login does, for wp_signon() and for a login with steps.
 *
 * @access private
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 *
 * @param WP_User $user The user.
 */
function _wp_after_login( WP_User $user ) {
	global $wpdb;

	// Clear `user_activation_key` after a successful login.
	if ( ! empty( $user->user_activation_key ) ) {
		$wpdb->update(
			$wpdb->users,
			array(
				'user_activation_key' => '',
			),
			array( 'ID' => $user->ID )
		);

		$user->user_activation_key = '';
	}

	/**
	 * Fires after the user has successfully logged in.
	 *
	 * @since 1.5.0
	 *
	 * @param string  $user_login Username.
	 * @param WP_User $user       WP_User object of the logged-in user.
	 */
	do_action( 'wp_login', $user->user_login, $user );
}

/**
 * Stops `wp_login` when a plugin fires it for someone who has open steps. It fires again after the last one.
 *
 * It runs before all others, and removes them for the rest of this request.
 *
 * @access private
 *
 * @param string       $user_login The username.
 * @param WP_User|null $user       The user. Some plugins leave it out.
 */
function _wp_stop_early_wp_login( $user_login, $user = null ) {
	$user = $user instanceof WP_User ? $user : get_user_by( 'login', $user_login );

	if ( $user && WP_Pending_Login::is_held( $user->ID ) ) {
		remove_all_actions( 'wp_login' );
		if ( get_current_user_id() === $user->ID ) {
			wp_set_current_user( 0 );
		}
	}
}

/**
 * Refuses to make someone the current user, in the request in which they gave the password but have open steps.
 *
 * @access private
 */
function _wp_refuse_current_user_with_login_steps() {
	$user_id = get_current_user_id();

	if ( $user_id && WP_Pending_Login::is_held( $user_id ) ) {
		wp_set_current_user( 0 );
	}
}

/**
 * Leads to the open step in place of the page that comes after a login, whichever form or plugin it is from.
 *
 * @access private
 *
 * @param string $location The address of the redirect.
 * @return string The address of the step, which leads to that page later.
 */
function _wp_redirect_to_login_step( $location ) {
	if ( ! $location || ! WP_Pending_Login::is_held() || str_contains( $location, 'action=login_step' ) ) {
		return $location;
	}

	return _wp_get_login_step_url( array( 'redirect_to' => wp_validate_redirect( $location, '' ) ) );
}
// Not in `default-filters.php`: without an installed site, WordPress leads to the installation before it loads this file.
add_filter( 'wp_redirect', '_wp_redirect_to_login_step', PHP_INT_MAX );

/**
 * Leads to the open step from a page of the site, after a login that did not redirect, such as one with JavaScript.
 *
 * This happens once. After that, someone who does not want to go on can use the site.
 *
 * @access private
 */
function _wp_show_login_step_on_site() {
	if ( empty( $_COOKIE[ PENDING_LOGIN_COOKIE ] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] || is_user_logged_in() ) {
		return;
	}
	if ( is_feed() || is_robots() || is_favicon() || is_embed() ) {
		return;
	}

	// Only for a page that someone looks at, and not for a script or a page that loads ahead.
	if ( 'document' !== ( $_SERVER['HTTP_SEC_FETCH_DEST'] ?? 'document' ) || ! empty( $_SERVER['HTTP_SEC_PURPOSE'] ) ) {
		return;
	}

	$login = WP_Pending_Login::get_current();
	if ( ! $login || $login->was_shown() ) {
		return;
	}

	nocache_headers();
	wp_safe_redirect(
		_wp_get_login_step_url(
			array( 'redirect_to' => set_url_scheme( 'http://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'] ) )
		)
	);
	exit;
}

/**
 * Shows the step before anything else runs on `init`, when something has led away from it.
 *
 * Some plugins send every visit of the login, or of the site, to another website, which sends people back at once.
 * Nobody would ever see the step. The login knows when someone came back without having seen it, and only then this
 * runs. It checks the answers too, but never logs anyone in: other plugins have not added their callbacks for that
 * yet. So after the last answer, the request goes on. Either wp-login.php finishes the login, or the plugin
 * leads away once more, and the next login has these steps done.
 *
 * @access private
 *
 * @global string $pagenow       The filename of the current screen.
 * @global string $action        The action of wp-login.php.
 * @global bool   $interim_login Whether this is the dialog for a session that has ended.
 */
function _wp_show_login_step_early() {
	global $pagenow, $action, $interim_login;

	if (
		'wp-login.php' !== $pagenow ||
		'login_step' !== ( $_REQUEST['action'] ?? '' ) ||
		isset( $_GET['cancel'] )
	) {
		return;
	}

	$login = WP_Pending_Login::get_current();
	if ( $login && $login->was_led_away() && $login->get_step() ) {
		// It is not there yet when a plugin has moved the login to another address.
		if ( ! function_exists( 'login_header' ) ) {
			require_once ABSPATH . WPINC . '/login-page.php';
		}
		$action        = 'login_step';
		$interim_login = isset( $_REQUEST['interim-login'] );

		// What wp-login.php does before its first hook, and what WordPress has on that hook.
		nocache_headers();
		header( 'Content-Type: ' . get_bloginfo( 'html_type' ) . '; charset=' . get_bloginfo( 'charset' ) );
		send_frame_options_header();
		wp_admin_headers();

		_wp_handle_login_step( false );
	}
}

/**
 * Refuses the password of someone who has open steps, where nobody can do them: XML-RPC and the REST API.
 *
 * Application passwords work.
 *
 * @access private
 *
 * @param WP_User|WP_Error|null $user The user, or an error.
 * @return WP_User|WP_Error|null The user, or an error.
 */
function _wp_refuse_password_with_login_steps( $user ) {
	$is_application_password = $user instanceof WP_User && _wp_note_application_password() === $user->ID;
	_wp_note_application_password( false );

	if ( ! $user instanceof WP_User || $is_application_password ) {
		return $user;
	}

	// A plugin that takes the password from the headers of a request, such as for Basic authentication, asks before
	// WordPress knows what the request is for.
	$is_header = doing_filter( 'determine_current_user' );
	$is_api    = $is_header || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || wp_is_serving_rest_request();
	if ( ! $is_api ) {
		return $user;
	}

	// Someone who is logged in can confirm their password.
	if ( ! $is_header && get_current_user_id() === $user->ID ) {
		return $user;
	}

	if ( ! wp_get_open_login_steps( $user ) && ! _wp_get_missing_login_steps() ) {
		return $user;
	}

	return new WP_Error(
		'login_steps_open',
		__( '<strong>Error:</strong> This account needs more than a password. Please log in in the browser, or use an application password.' ),
		array( 'status' => 401 )
	);
}

/**
 * Lets someone answer again when they have a new password from their profile or from an administrator.
 *
 * @access private
 *
 * @param int     $user_id  The user.
 * @param WP_User $old_user The user before the change.
 */
function _wp_end_login_wait_after_new_password( $user_id, $old_user ) {
	$user = get_userdata( $user_id );
	if ( $user && $user->user_pass !== $old_user->user_pass ) {
		WP_Login_Limit::end_wait( $user );
	}
}

/**
 * Remembers who has just used an application password.
 *
 * @access private
 *
 * @param WP_User|false|null $user Optional. The user, or false to forget them. Default null, to only return the ID.
 * @return int The ID of the user, or 0.
 */
function _wp_note_application_password( $user = null ) {
	static $user_id = 0;

	if ( null !== $user ) {
		$user_id = $user instanceof WP_User ? $user->ID : 0;
	}

	return $user_id;
}

/**
 * Shows the open step of a login, and checks the answer.
 *
 * Returns only after the last step. wp-login.php then does what it does after every login.
 *
 * @access private
 *
 * @param bool $can_finish Optional. Whether to log the person in after the last step. Default true.
 * @return WP_User The user, who is logged in now if `$can_finish` is true.
 */
function _wp_handle_login_step( $can_finish = true ) {
	$args = array(
		'redirect_to'     => isset( $_REQUEST['redirect_to'] ) && is_string( $_REQUEST['redirect_to'] ) ? wp_unslash( $_REQUEST['redirect_to'] ) : '',
		'interim-login'   => isset( $_REQUEST['interim-login'] ) ? '1' : '',
		'customize-login' => isset( $_REQUEST['customize-login'] ) ? '1' : '',
	);
	$back = static function ( $reason = '' ) use ( $args ) {
		wp_safe_redirect(
			add_query_arg(
				urlencode_deep( array_filter( $args + array( 'login_step' => $reason ) ) ),
				site_url( 'wp-login.php', 'login' )
			)
		);
		exit;
	};

	$login = WP_Pending_Login::get_current();
	if ( ! $login ) {
		WP_Pending_Login::forget();
		$back( 'expired' );
	}

	if ( isset( $_GET['cancel'] ) ) {
		// Another site can not end it with a link.
		if ( is_string( $_GET['cancel'] ) && hash_equals( $login->get_key( 'cancel' ), $_GET['cancel'] ) ) {
			$login->cancel();
		}
		$back();
	}

	$step   = $login->get_step();
	$errors = new WP_Error();

	if (
		$step &&
		'POST' === $_SERVER['REQUEST_METHOD'] &&
		isset( $_POST['login_step_key'] ) &&
		is_string( $_POST['login_step_key'] ) &&
		hash_equals( $login->get_key( $step['name'] ), $_POST['login_step_key'] )
	) {
		$result = $login->submit( $step );
		if ( is_wp_error( $result ) ) {
			if ( $login->is_over() ) {
				$back( 'failed' );
			}
			if ( $login->has_ended() ) {
				$back( 'expired' );
			}
			$errors = $result;
		} else {
			$step = $login->get_step();
			if ( $step ) {
				// Reloading the next step must not send this answer again.
				wp_safe_redirect( _wp_get_login_step_url( $args ) );
				exit;
			}
		}
	}

	if ( ! $step ) {
		if ( $can_finish && $login->get_missing_steps() ) {
			$login->cancel();
			$back( 'missing' );
		}
		if ( $can_finish && ! $login->finish() ) {
			wp_safe_redirect( _wp_get_login_step_url( $args ) );
			exit;
		}
		return $login->user;
	}

	// Another way can be there since the form was sent.
	$ways = $login->get_ways( $step );
	$way  = $login->get_way( $step );
	$step = array_merge( $step, $ways[ $way ] ?? array() );

	$login->mark_as_shown();
	login_header( $step['title'], '', $errors );
	?>

	<form name="loginstepform" id="loginstepform" action="<?php echo esc_url( site_url( 'wp-login.php?action=login_step', 'login_post' ) ); ?>" method="post">
		<?php if ( $step['description'] ) : ?>
			<p class="login-step-description"><?php echo esc_html( $step['description'] ); ?></p>
		<?php endif; ?>
		<?php if ( $step['button'] ) : ?>
			<?php // The Enter key uses the first button of a form, and a step can have others, such as for a new code. ?>
			<input type="submit" name="wp-submit" value="<?php echo esc_attr( $step['button'] ); ?>" style="display: none" />
		<?php endif; ?>
		<?php call_user_func( $step['render'], $login->user, $way ); ?>
		<?php if ( $way ) : ?>
			<input type="hidden" name="way" value="<?php echo esc_attr( $way ); ?>" />
		<?php endif; ?>
		<input type="hidden" name="login_step_key" value="<?php echo esc_attr( $login->get_key( $step['name'] ) ); ?>" />
		<?php foreach ( array_filter( $args ) as $name => $value ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" />
		<?php endforeach; ?>
		<?php if ( $step['button'] ) : ?>
			<p class="submit">
				<input type="submit" name="wp-submit" id="wp-submit" class="button button-primary button-large" value="<?php echo esc_attr( $step['button'] ); ?>" />
			</p>
		<?php endif; ?>
		<?php if ( $step['second_button'] ) : ?>
			<p class="login-step-again">
				<button type="submit" class="button-link" name="<?php echo esc_attr( $step['second_button']['name'] ); ?>" value="1"><?php echo esc_html( $step['second_button']['label'] ); ?></button>
			</p>
		<?php endif; ?>
	</form>

	<?php if ( count( $ways ) > 1 ) : ?>
		<p class="login-step-ways">
			<?php foreach ( array_diff_key( $ways, array( $way => true ) ) as $name => $other ) : ?>
				<a href="<?php echo esc_url( _wp_get_login_step_url( array( 'way' => $name ) + $args ) ); ?>"><?php echo esc_html( $other['label'] ); ?></a>
			<?php endforeach; ?>
		</p>
	<?php endif; ?>

	<p id="nav">
		<a href="<?php echo esc_url( _wp_get_login_step_url( array( 'cancel' => $login->get_key( 'cancel' ) ) + $args ) ); ?>"><?php echo esc_html( _wp_get_back_to_login_text() ); ?></a>
	</p>
	<?php
	login_footer();
	exit;
}
