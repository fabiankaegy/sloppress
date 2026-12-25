<?php
/**
 * The page where someone allows an app to use their account. It is `wp-login.php?action=authorize_app`.
 *
 * An app can only send people here. So everything in the address is from outside, and nothing here redirects
 * before someone has clicked a button: otherwise, the site would lead to any address for anyone.
 *
 * @package WordPress
 * @subpackage OAuth
 * @since 7.3.0
 */

/**
 * Handles a request for the page.
 *
 * @since 7.3.0
 * @access private
 */
function wp_handle_oauth_consent() {
	// No other page may show this one in a frame, also not one of this site.
	header( 'X-Frame-Options: DENY' );
	header( "Content-Security-Policy: frame-ancestors 'none'" );
	header( 'Referrer-Policy: no-referrer' );

	$is_answer = 'POST' === $_SERVER['REQUEST_METHOD'];
	$params    = wp_get_oauth_consent_params( wp_unslash( $is_answer ? $_POST : $_GET ) );
	$url       = add_query_arg( array_map( 'rawurlencode', array_filter( $params, 'strlen' ) ), site_url( 'wp-login.php?action=authorize_app', 'login' ) );

	if ( ! is_user_logged_in() ) {
		// The login leads back here, also with a second factor or the login of a company.
		wp_safe_redirect( wp_login_url( $url ) );
		exit;
	}

	$user = wp_get_current_user();

	/**
	 * Fires before WordPress asks someone if an app can use their account, and again before it takes the answer.
	 *
	 * The user is logged in. A plugin that wants something else first, such as setting up a second factor, can send them
	 * there and exit.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_User $user The user.
	 * @param string  $url  The address that leads back to the question.
	 */
	do_action( 'wp_before_oauth_consent', $user, $url );

	$request = wp_validate_oauth_consent( $params, $user );
	if ( is_wp_error( $request ) ) {
		status_header( 400 );
		wp_print_oauth_consent_error( $request );
		return;
	}

	// The form and its nonce have the address that the page shows, also when the app has left it out.
	$params['redirect_uri'] = $request['redirect_uri'];

	if ( ! $is_answer ) {
		wp_print_oauth_consent_form( $request, $params, $user, $url );
		return;
	}

	$nonce = $_POST['_wpnonce'] ?? '';
	if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, wp_get_oauth_consent_nonce_action( $params ) ) ) {
		wp_print_oauth_consent_form( $request, $params, $user, $url, __( 'The page was open for too long. Check it again, and then continue.' ) );
		return;
	}

	$answer = array( 'error' => 'access_denied' );
	if ( isset( $_POST['allow'] ) ) {
		$chosen = isset( $_POST['scopes'] ) && is_array( $_POST['scopes'] ) ? $_POST['scopes'] : array();
		$code   = WP_Connected_Apps::create_code(
			$user->ID,
			array(
				'client'       => $request['client'],
				'redirect_uri' => $request['redirect_uri'],
				'challenge'    => $params['code_challenge'],
				'resource'     => wp_get_protected_resource_url( $request['resource']['route'] ),
				// Seeing the content is what a connection is for. Everything else is a choice.
				'scopes'       => array_merge( array( 'read' ), array_values( array_intersect( array_diff( $request['scopes'], array( 'read' ) ), $chosen ) ) ),
			)
		);
		$answer = is_wp_error( $code ) ? array( 'error' => 'server_error' ) : array( 'code' => $code );
	}

	// 303, so that no browser sends the form to the app.
	wp_redirect( wp_get_oauth_answer_url( $request['redirect_uri'], $answer, $params['state'] ), 303 );
	exit;
}

/**
 * Returns the parameters of the request that count.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $source The values from outside.
 * @return string[] The parameters, with an empty string for each that is missing or no text.
 */
function wp_get_oauth_consent_params( $source ) {
	$params = array();
	foreach ( array( 'response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'scope', 'state', 'resource' ) as $name ) {
		$params[ $name ] = isset( $source[ $name ] ) && is_string( $source[ $name ] ) ? $source[ $name ] : '';
	}
	return $params;
}

/**
 * Checks what an app asks for.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string[] $params The parameters.
 * @param WP_User  $user   The user.
 * @return array|WP_Error {
 *     What it asks for, or an error. When the address of the app is right, the data of the error has the
 *     address that tells the app about it as `url`, and its host as `host`.
 *
 *     @type array    $client       The app, see WP_OAuth_Clients::get().
 *     @type string   $redirect_uri Where the answer goes.
 *     @type array    $resource     The resource, see wp_register_protected_resource().
 *     @type string[] $scopes       What the app wants, and the user could allow.
 * }
 */
function wp_validate_oauth_consent( $params, $user ) {
	if ( ! _wp_can_use_access_tokens( $user ) ) {
		return new WP_Error( 'access_denied', __( 'Your account does not belong to this site.' ) );
	}

	$client = '' === $params['client_id'] ? new WP_Error( 'invalid_client', __( 'The app does not say who it is.' ) ) : WP_OAuth_Clients::get( $params['client_id'] );
	if ( is_wp_error( $client ) ) {
		return $client;
	}

	$redirect_uri = $params['redirect_uri'];
	if ( '' === $redirect_uri && 1 === count( $client['redirect_uris'] ) ) {
		$redirect_uri = $client['redirect_uris'][0];
	}
	if ( ! WP_OAuth_Clients::is_redirect_uri_of( $client, $redirect_uri ) ) {
		return new WP_Error( 'invalid_request', __( 'The answer would go to an address that does not belong to the app. Do not continue, and check where you got the link from.' ) );
	}

	$get_error = static function ( $code, $message ) use ( $redirect_uri, $params ) {
		return new WP_Error(
			$code,
			$message,
			array(
				'url'  => wp_get_oauth_answer_url( $redirect_uri, array( 'error' => $code ), $params['state'] ),
				'host' => WP_OAuth_Clients::get_redirect_host( $redirect_uri ),
			)
		);
	};

	if ( 'code' !== $params['response_type'] ) {
		return $get_error( 'unsupported_response_type', __( 'The app needs a way to log in that this site does not have.' ) );
	}
	if ( 'S256' !== $params['code_challenge_method'] || ! preg_match( '/^[A-Za-z0-9_-]{43}$/D', $params['code_challenge'] ) ) {
		return $get_error( 'invalid_request', __( 'The app does not protect its connection. It needs an update.' ) );
	}
	if ( strlen( $params['state'] ) > 2048 ) {
		return $get_error( 'invalid_request', __( 'The app has sent too much data.' ) );
	}

	$resource = wp_get_protected_resource_for_url( $params['resource'] );
	if ( ! $resource || ! in_array( wp_get_oauth_issuer(), wp_get_protected_resource_authorization_servers( $resource ), true ) ) {
		return $get_error( 'invalid_target', __( 'The app wants to use a part of this site that does not exist, or that is for other logins.' ) );
	}

	$wanted = preg_split( '/ +/', $params['scope'], -1, PREG_SPLIT_NO_EMPTY );
	$scopes = array( 'read' );
	if ( in_array( 'write', $wanted, true ) && wp_can_user_allow_write( $user ) ) {
		$scopes[] = 'write';
	}
	if ( in_array( 'manage', $wanted, true ) && $user->has_cap( 'manage_options' ) ) {
		$scopes[] = 'manage';
	}

	return array(
		'client'       => $client,
		'redirect_uri' => $redirect_uri,
		'resource'     => $resource,
		'scopes'       => $scopes,
	);
}

/**
 * Checks if a user can change any content, so that the question makes sense.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_User $user The user.
 * @return bool Whether the user has more than the capabilities of a subscriber.
 */
function wp_can_user_allow_write( $user ) {
	$caps = array_keys( array_filter( $user->allcaps ) );
	return is_super_admin( $user->ID ) || array_diff( preg_grep( '/^level_/', $caps, PREG_GREP_INVERT ), $user->roles, array( 'read', 'exist' ) );
}

/**
 * Returns the address that tells an app how it ended.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string   $redirect_uri The address of the app.
 * @param string[] $answer       The `code` or the `error`.
 * @param string   $state        What the app wants to get back.
 * @return string The address.
 */
function wp_get_oauth_answer_url( $redirect_uri, $answer, $state ) {
	if ( '' !== $state ) {
		$answer['state'] = $state;
	}
	$answer['iss'] = wp_get_oauth_issuer();
	$separator     = str_contains( $redirect_uri, '?' ) ? '&' : '?';
	return $redirect_uri . $separator . http_build_query( $answer, '', '&', PHP_QUERY_RFC3986 );
}

/**
 * Returns the name of the nonce. It is different for each app, address and request.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string[] $params The parameters.
 * @return string The name.
 */
function wp_get_oauth_consent_nonce_action( $params ) {
	return 'authorize_app_' . hash( 'sha256', wp_json_encode( $params ) );
}

/**
 * Prints why an app can not connect.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Error $error The error.
 */
function wp_print_oauth_consent_error( $error ) {
	login_header( __( 'Connect an app' ), '', new WP_Error( 'authorize_app', esc_html( $error->get_error_message() ) ) );

	$data = $error->get_error_data();
	if ( isset( $data['url'] ) ) {
		$text = '' === $data['host']
			? __( 'Go back to the app' )
			/* translators: %s: The host of an app, such as example.com. */
			: sprintf( __( 'Go back to %s' ), $data['host'] );
		$scheme = wp_parse_url( $data['url'], PHP_URL_SCHEME );
		printf( '<p id="nav"><a href="%s">%s</a></p>', esc_url( $data['url'], array( $scheme ) ), esc_html( $text ) );
	}
	login_footer();
}

/**
 * Prints the question.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array    $request What the app asks for, see wp_validate_oauth_consent().
 * @param string[] $params  The parameters.
 * @param WP_User  $user    The user.
 * @param string   $url     The address of this page.
 * @param string   $error   Optional. A message about the last answer.
 */
function wp_print_oauth_consent_form( $request, $params, $user, $url, $error = '' ) {
	$client    = $request['client'];
	$site_name = get_bloginfo( 'name', 'display' );
	$host      = WP_OAuth_Clients::get_redirect_host( $request['redirect_uri'] );
	$is_here   = '' === $host;

	add_action( 'login_enqueue_scripts', static fn() => wp_add_inline_style( 'login', wp_get_oauth_consent_css() ) );
	login_header(
		__( 'Connect an app' ),
		'',
		'' === $error ? null : new WP_Error( 'authorize_app', esc_html( $error ) )
	);
	?>
	<form method="post" action="<?php echo esc_url( site_url( 'wp-login.php?action=authorize_app', 'login_post' ) ); ?>" class="authorize-app">
		<h2>
			<?php
			/* translators: 1: The name of an app. 2: The name of the site. */
			echo esc_html( sprintf( __( 'Connect %1$s with %2$s?' ), $client['name'], wp_specialchars_decode( $site_name, ENT_QUOTES ) ) );
			?>
		</h2>

		<p class="authorize-app-origin">
			<?php
			if ( '' === $client['host'] ) {
				esc_html_e( 'The app has chosen this name itself. WordPress can not check it.' );
			} else {
				/* translators: %s: A host, such as example.com. */
				echo esc_html( sprintf( __( 'From %s' ), $client['host'] ) );
			}
			?>
		</p>

		<dl>
			<dt><?php esc_html_e( 'Sends you back to' ); ?></dt>
			<dd><?php echo $is_here ? esc_html__( 'An app on this device' ) : '<strong>' . esc_html( $host ) . '</strong>'; ?></dd>
			<dt><?php esc_html_e( 'Your account' ); ?></dt>
			<dd>
				<?php echo esc_html( $user->display_name === $user->user_login ? $user->user_login : "{$user->display_name} ({$user->user_login})" ); ?>
				<a href="<?php echo esc_url( wp_logout_url( $url ) ); ?>"><?php esc_html_e( 'Use another one' ); ?></a>
			</dd>
			<?php if ( '/' !== $request['resource']['route'] ) : ?>
				<dt><?php esc_html_e( 'Uses' ); ?></dt>
				<dd><?php echo esc_html( $request['resource']['title'] ); ?></dd>
			<?php endif; ?>
		</dl>

		<fieldset>
			<legend><?php esc_html_e( 'The app can' ); ?></legend>
			<?php foreach ( array_intersect_key( wp_get_access_token_scopes(), array_flip( $request['scopes'] ) ) as $name => $scope ) : ?>
				<p>
					<input type="checkbox" name="scopes[]" value="<?php echo esc_attr( $name ); ?>" id="scope-<?php echo esc_attr( $name ); ?>" aria-describedby="scope-<?php echo esc_attr( $name ); ?>-text"
						<?php checked( 'manage' !== $name ); ?> <?php disabled( 'read' === $name ); ?> />
					<label for="scope-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $scope['label'] ); ?></label>
					<span id="scope-<?php echo esc_attr( $name ); ?>-text"><?php echo esc_html( $scope['description'] ); ?></span>
				</p>
			<?php endforeach; ?>
		</fieldset>

		<?php if ( $is_here ) : ?>
			<p class="authorize-app-warning">
				<strong><?php esc_html_e( 'Did you start this yourself?' ); ?></strong>
				<?php esc_html_e( 'The app runs on this device, and any program on it can say that it is this app. Only continue if you have just connected it there.' ); ?>
			</p>
		<?php endif; ?>

		<p class="authorize-app-note"><?php esc_html_e( 'It never sees your password, and can do nothing that you can not do. You can end the connection in your profile at any time.' ); ?></p>

		<?php
		foreach ( $params as $name => $value ) {
			printf( '<input type="hidden" name="%s" value="%s" />', esc_attr( $name ), esc_attr( $value ) );
		}
		wp_nonce_field( wp_get_oauth_consent_nonce_action( $params ), '_wpnonce', false );
		?>
		<p class="authorize-app-buttons">
			<button type="submit" name="cancel" value="1" class="button button-large"><?php esc_html_e( 'Cancel' ); ?></button>
			<button type="submit" name="allow" value="1" class="button button-primary button-large"><?php esc_html_e( 'Connect' ); ?></button>
		</p>
	</form>
	<?php
	login_footer();
}

/**
 * Returns the styles of the page.
 *
 * @since 7.3.0
 * @access private
 *
 * @return string The styles, on top of those of the login page.
 */
function wp_get_oauth_consent_css() {
	return <<<'CSS'
.login #login:has(.authorize-app) { width: min(420px, 100% - 32px); padding-top: 4%; }
#login form.authorize-app { padding-bottom: 24px; }
#login form.authorize-app h2 { margin: 0; font-size: 20px; line-height: 1.3; font-weight: 600; overflow-wrap: anywhere; }
#login form.authorize-app .authorize-app-origin { margin: 6px 0 20px; color: #50575e; font-size: 13px; line-height: 1.5; }
.authorize-app dl { display: grid; grid-template-columns: max-content 1fr; gap: 6px 16px; margin: 0 0 20px; font-size: 13px; line-height: 1.5; }
.authorize-app dt { color: #50575e; }
.authorize-app dd { margin: 0; min-width: 0; overflow-wrap: anywhere; }
.authorize-app fieldset { margin: 0 0 20px; padding: 0; border: 0; border-bottom: 1px solid #dcdcde; }
.authorize-app legend { margin-bottom: 10px; font-size: 14px; font-weight: 600; }
#login form.authorize-app fieldset p { display: grid; grid-template-columns: auto 1fr; column-gap: 10px; margin: 0; padding: 12px 0; border-top: 1px solid #dcdcde; }
#login form.authorize-app fieldset input { margin: 0; }
#login form.authorize-app fieldset label { align-self: center; margin: 0; font-size: 14px; line-height: 1.4; }
.authorize-app fieldset span { grid-column: 2; color: #50575e; font-size: 13px; line-height: 1.5; }
#login form.authorize-app .authorize-app-warning { margin: 0 0 20px; padding: 12px; border-inline-start: 4px solid #dba617; background: #fcf9e8; font-size: 13px; line-height: 1.5; }
.authorize-app-warning strong { display: block; }
#login form.authorize-app .authorize-app-note { margin: 0 0 20px; color: #50575e; font-size: 13px; line-height: 1.5; }
#login form.authorize-app .authorize-app-buttons { display: flex; justify-content: flex-end; gap: 8px; }
#login form.authorize-app .button-large { float: none; margin: 0; }
CSS;
}
