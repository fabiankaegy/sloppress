<?php
/**
 * Steps for users whose name starts with "stepper-", and the ways that people log in outside of the form of WordPress.
 *
 * @package WordPress
 */

add_action(
	'login_steps_init',
	static function () {
		$is_needed = static fn( WP_User $user ) => str_starts_with( $user->user_login, 'stepper-' );

		wp_register_login_step(
			'e2e/code',
			array(
				'title'       => 'Enter the code',
				'description' => 'The code is on your card.',
				'is_needed'   => $is_needed,
				'render'      => static function () {
					echo '<p><label for="e2e_code">Code</label><input type="text" name="e2e_code" id="e2e_code" class="input" autofocus></p>';
				},
				'submit'      => static fn() => '1234' === ( $_POST['e2e_code'] ?? '' ) ? true : new WP_Error( 'code', 'This code is wrong.' ),
			)
		);
		wp_register_login_step(
			'e2e/terms',
			array(
				'title'     => 'New terms',
				'button'    => 'Accept',
				'order'     => 20,
				'is_needed' => $is_needed,
				'render'    => static function () {
					echo '<p>Please accept the terms.</p>';
				},
				'submit'    => '__return_true',
			)
		);
	}
);

// Two kinds of plugins for single sign-on that allow no other way: one sends every visit of the login to the provider,
// and one every visit of the site by someone who is not logged in. The provider sends people back at once.
$redirects = $_COOKIE['e2e_redirects'] ?? '';
if ( $redirects ) {
	add_action(
		'init',
		static function () use ( $redirects ) {
			$is_login = 'wp-login.php' === $GLOBALS['pagenow'] && ! isset( $_POST['wp-submit'] );
			if (
				! isset( $_GET['e2e_login'] ) &&
				( 'login' === $redirects ? $is_login : ! is_user_logged_in() )
			) {
				wp_redirect( home_url( '/?e2e_login=provider&user=' . rawurlencode( $_COOKIE['e2e_user'] ) ) );
				exit;
			}
		},
		'login' === $redirects ? 10 : 1
	);
}

// A form on the site, a login with JavaScript, and two ways to log in without a password.
add_action(
	'init',
	static function () {
		$user   = get_user_by( 'login', $_GET['user'] ?? '' );
		$target = home_url( '/?account=1' );

		switch ( $_REQUEST['e2e_login'] ?? '' ) {
			case 'form':
				$result = wp_signon();
				if ( ! is_wp_error( $result ) ) {
					wp_set_current_user( $result->ID );
				}
				wp_safe_redirect( $target );
				exit;

			case 'script':
				$result = wp_signon();
				wp_send_json( array( 'ok' => ! is_wp_error( $result ) ) );
				// It exits.

			case 'provider':
				wp_set_current_user( $user->ID );
				wp_set_auth_cookie( $user->ID, true );
				do_action( 'wp_login', $user->user_login, $user );
				wp_safe_redirect( $target );
				exit;

			case 'quiet-provider':
				wp_set_auth_cookie( $user->ID, true );
				header( 'Location: ' . $target ); // Not with wp_redirect().
				exit;
		}
	},
	0
);

add_action(
	'template_redirect',
	static function () {
		if ( ! isset( $_GET['account'] ) ) {
			return;
		}
		$name = wp_get_current_user()->user_login;
		?>
		<!DOCTYPE html>
		<title>Account</title>
		<h1><?php echo $name ? 'Hello ' . esc_html( $name ) : 'Hello visitor'; ?></h1>
		<form method="post" action="/?e2e_login=form">
			<label>Name <input name="log"></label>
			<label>Password <input type="password" name="pwd"></label>
			<button>Log in</button>
			<button type="button" id="script">Log in with a script</button>
		</form>
		<script>
			document.getElementById( 'script' ).onclick = async ( { target } ) => {
				await fetch( '/?e2e_login=script', { method: 'POST', body: new FormData( target.form ) } );
				location.reload();
			};
		</script>
		<?php
		exit;
	},
	5
);

// A login at another address, which loads wp-login.php inside of a function.
if ( isset( $_COOKIE['e2e_other_address'] ) ) {
	add_filter( 'site_url', static fn( $url ) => str_replace( 'wp-login.php', 'secret-door/', $url ) );
	add_action(
		'wp_loaded',
		static function () {
			$path = wp_parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
			if ( str_ends_with( $path, '/wp-login.php' ) ) {
				wp_die( 'There is nothing here.', '', 404 );
			}
			if ( str_ends_with( $path, '/secret-door/' ) ) {
				// Such a plugin has to name the globals that the file sets.
				global $error, $interim_login, $action, $user_login;
				require_once ABSPATH . 'wp-login.php';
				exit;
			}
		}
	);
}
