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
	wp_start_oauth_consent_page();

	// The same for everyone, and with nothing from the address.
	if ( ! wp_is_oauth_server_enabled() ) {
		status_header( 403 );
		wp_print_oauth_consent_error( new WP_Error( 'apps_off', __( 'This site does not allow apps at the moment.' ) ) );
		return;
	}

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
 * Sends the headers that every version of the page needs, and adds its styles.
 *
 * @since 7.3.0
 * @access private
 */
function wp_start_oauth_consent_page() {
	// No other page may show this one in a frame, also not one of this site.
	header( 'X-Frame-Options: DENY' );
	header( "Content-Security-Policy: frame-ancestors 'none'" );
	header( 'Referrer-Policy: no-referrer' );

	add_action( 'login_enqueue_scripts', static fn() => wp_enqueue_style( 'login-authorize-app' ) );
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
 * Returns what a part of the access means for an app.
 *
 * It says all that the access allows, also for an app that does not behave. For the tools of AI apps, a limit of the site can
 * make that less, and WordPress makes sure of it. That is not true for a question: WordPress gives it to the app, which sends
 * the answer, so nobody knows if a person saw it. That is why this page never says that an app asks.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string  $name    The scope: 'read', 'write' or 'manage'.
 * @param array   $request What the app asks for, see wp_validate_oauth_consent().
 * @param WP_User $user    The user.
 * @return string The text.
 */
function wp_get_oauth_consent_scope_text( $name, $request, $user ) {
	$text = wp_get_access_token_scopes()[ $name ]['description'];
	// The REST API and other resources know nothing about the limits.
	if ( 'write' !== $name || '/wp/v2/mcp' !== $request['resource']['route'] ) {
		return $text;
	}

	$app    = array(
		'type' => 'app',
		'id'   => WP_Connected_Apps::hash_client_id( $request['client']['id'] ),
		'name' => $request['client']['name'],
	);
	$access = wp_get_app_access_summary( $user, $app, array( 'read', 'write' ) );
	if ( ! $access['reasons'] ) {
		return $text;
	}
	// Reading is the scope before this one.
	$reads   = wp_get_app_access_summary( $user, $app, array( 'read' ) )['can'];
	$changes = array_diff( array_merge( $access['can'], $access['asks'] ), $reads );
	return $text . ' ' . ( $changes
		/* translators: %s: What an app can do, such as "Edit drafts, Change media". */
		? sprintf( __( 'At the moment, the limits of this site only allow: %s.' ), implode( ', ', $changes ) )
		: __( 'At the moment, the limits of this site allow no changes.' ) );
}

/**
 * Returns up to two letters that stand for a name, in place of a picture.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $name The name.
 * @return string The letters.
 */
function wp_get_oauth_consent_initials( $name ) {
	preg_match_all( '/[\p{L}\p{N}]+/u', $name, $words );
	$words = array_slice( $words[0] ?? array(), 0, 2 );
	return mb_strtoupper( 1 === count( $words ) ? mb_substr( $words[0], 0, 2 ) : implode( '', array_map( static fn( $word ) => mb_substr( $word, 0, 1 ), $words ) ) );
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
	$site_name = wp_specialchars_decode( get_bloginfo( 'name', 'display' ), ENT_QUOTES );
	$host      = WP_OAuth_Clients::get_redirect_host( $request['redirect_uri'] );
	$is_here   = '' === $host;
	// When WordPress has checked the app, and the answer goes to the same place, that is one line. Anything else has its own.
	$is_one_place = '' !== $client['host'] && $client['host'] === $host;
	$icon         = get_site_icon_url( 128 );

	// The name of the resource only helps when there is a choice. The whole REST API is always one, and the widest.
	$others     = array_diff_key( wp_get_protected_resources(), array( '/' => true ) );
	$has_choice = count( $others ) > ( '/' === $request['resource']['route'] ? 0 : 1 );

	login_header(
		__( 'Connect an app' ),
		'',
		'' === $error ? null : new WP_Error( 'authorize_app', esc_html( $error ) )
	);
	?>
	<form method="post" action="<?php echo esc_url( site_url( 'wp-login.php?action=authorize_app', 'login_post' ) ); ?>" class="authorize-app">
		<div class="authorize-app-pair" aria-hidden="true">
			<span><?php echo esc_html( wp_get_oauth_consent_initials( $client['name'] ) ); ?></span>
			<i></i>
			<span class="is-site">
				<?php if ( $icon ) : ?>
					<img src="<?php echo esc_url( $icon ); ?>" alt="" width="56" height="56" />
				<?php else : ?>
					<?php echo esc_html( wp_get_oauth_consent_initials( $site_name ) ); ?>
				<?php endif; ?>
			</span>
		</div>

		<h2>
			<?php
			/* translators: 1: The name of an app. 2: The name of the site. */
			echo esc_html( sprintf( __( 'Connect %1$s with %2$s?' ), $client['name'], $site_name ) );
			?>
		</h2>

		<p class="authorize-app-origin">
			<?php
			if ( '' === $client['host'] ) {
				esc_html_e( 'The app has chosen this name itself. WordPress can\'t check it.' );
			} elseif ( $is_one_place ) {
				/* translators: %s: A host, such as example.com. */
				echo wp_kses( sprintf( __( 'From %s, which you go back to' ), '<strong>' . esc_html( $host ) . '</strong>' ), array( 'strong' => array() ) );
			} else {
				/* translators: %s: A host, such as example.com. */
				echo esc_html( sprintf( __( 'From %s' ), $client['host'] ) );
			}
			?>
		</p>

		<?php if ( ! $is_one_place || $has_choice ) : ?>
			<dl>
				<?php if ( ! $is_one_place ) : ?>
					<dt><?php esc_html_e( 'Sends you back to' ); ?></dt>
					<dd><?php echo $is_here ? esc_html__( 'An app on this device' ) : '<strong>' . esc_html( $host ) . '</strong>'; ?></dd>
				<?php endif; ?>
				<?php if ( $has_choice ) : ?>
					<dt><?php esc_html_e( 'Uses' ); ?></dt>
					<dd><?php echo esc_html( $request['resource']['title'] ); ?></dd>
				<?php endif; ?>
			</dl>
		<?php endif; ?>

		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'The app can' ); ?></legend>
			<?php foreach ( array_intersect_key( wp_get_access_token_scopes(), array_flip( $request['scopes'] ) ) as $name => $scope ) : ?>
				<p>
					<input type="checkbox" name="scopes[]" value="<?php echo esc_attr( $name ); ?>" id="scope-<?php echo esc_attr( $name ); ?>" aria-describedby="scope-<?php echo esc_attr( $name ); ?>-text"
						<?php checked( 'manage' !== $name ); ?> <?php disabled( 'read' === $name ); ?> />
					<label for="scope-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $scope['label'] ); ?></label>
					<span id="scope-<?php echo esc_attr( $name ); ?>-text"><?php echo esc_html( wp_get_oauth_consent_scope_text( $name, $request, $user ) ); ?></span>
				</p>
			<?php endforeach; ?>
		</fieldset>

		<div class="authorize-app-account">
			<?php echo get_avatar( $user, 32 ); ?>
			<span>
				<?php echo esc_html( $user->display_name === $user->user_login ? $user->user_login : "{$user->display_name} ({$user->user_login})" ); ?>
				<small><?php esc_html_e( 'The app can never do more than you.' ); ?></small>
			</span>
			<a href="<?php echo esc_url( wp_logout_url( $url ) ); ?>"><?php esc_html_e( 'Use another one' ); ?></a>
		</div>

		<?php
		if ( $is_here ) {
			_wp_print_login_notice(
				'<p><strong>' . esc_html__( 'Did you start this yourself?' ) . '</strong></p><p>' . esc_html__( 'The app runs on this device, and any program on it can say that it is this app. Only continue if you have just connected it there.' ) . '</p>',
				array(
					'type'               => 'warning',
					'additional_classes' => array( 'authorize-app-warning' ),
					'paragraph_wrap'     => false,
				)
			);
		}

		foreach ( $params as $name => $value ) {
			printf( '<input type="hidden" name="%s" value="%s" />', esc_attr( $name ), esc_attr( $value ) );
		}
		wp_nonce_field( wp_get_oauth_consent_nonce_action( $params ), '_wpnonce', false );
		?>
		<p class="authorize-app-buttons">
			<button type="submit" name="cancel" value="1" class="button button-large"><?php esc_html_e( 'Cancel' ); ?></button>
			<button type="submit" name="allow" value="1" class="button button-primary button-large"><?php esc_html_e( 'Connect' ); ?></button>
		</p>
		<p class="authorize-app-note"><?php esc_html_e( 'It never sees your password. You can end the connection at any time.' ); ?></p>
	</form>
	<?php
	login_footer();
}
