<?php
/**
 * A company with accounts, and its plugin. The company is a page of this site.
 *
 * The cookie `e2e_company` turns it on: `works`, `fails`, `sends-back-an-error`, `is-gone`.
 *
 * @package WordPress
 */

$company = $_COOKIE['e2e_company'] ?? '';
if ( $company ) {
	add_action(
		'login_methods_init',
		static function () use ( $company ) {
			wp_register_login_method(
				'e2e/acme',
				array(
					'label' => 'Acme',
					'icon'  => includes_url( 'images/w-logo-blue.png' ),
					'url'   => static function ( $state ) use ( $company ) {
						if ( 'fails' === $company ) {
							return new WP_Error( 'acme', 'Acme does not answer.' );
						}
						if ( 'is-gone' === $company ) {
							return 'http://localhost:1/';
						}
						return home_url( '/?acme_company=1&state=' . $state );
					},
				)
			);
		}
	);
	add_action(
		'init',
		static function () use ( $company ) {
			// The website of the company.
			if ( isset( $_GET['acme_company'] ) ) {
				$back = home_url( '/?acme_answer=1&state=' . rawurlencode( $_GET['state'] ) );
				if ( 'sends-back-an-error' === $company ) {
					wp_redirect( $back . '&error=1' );
					exit;
				}
				echo '<!DOCTYPE html><title>Acme</title><form><input type="hidden" name="acme_answer" value="1">';
				printf( '<input type="hidden" name="state" value="%s">', esc_attr( $_GET['state'] ) );
				echo '<label>Name <input name="user"></label><label><input type="checkbox" name="factor"> With a second factor</label><button>I am this person</button></form>';
				exit;
			}

			// What the plugin does with the answer.
			if ( isset( $_GET['acme_answer'] ) ) {
				$user = get_user_by( 'login', $_GET['user'] ?? '' );
				if ( isset( $_GET['error'] ) || ! $user ) {
					$user = new WP_Error( 'acme', 'Acme does not know you.' );
				}
				wp_finish_login(
					$user,
					array(
						'method'        => 'e2e/acme',
						'state'         => $_GET['state'],
						'second_factor' => isset( $_GET['factor'] ),
					)
				);
			}
		}
	);
}

// The rule is only for the browser with the cookie. It counts for the whole site, and other tests run at the same time.
if ( isset( $_COOKIE['e2e_only_company'] ) ) {
	add_filter( 'pre_option_login_only_with', static fn() => 'e2e/acme' );
}

// The test of the settings stores it in another place, for the same reason. Each test adds a copy of this file.
if ( isset( $_COOKIE['e2e_stored_setting'] ) && ! defined( 'E2E_STORED_SETTING' ) ) {
	define( 'E2E_STORED_SETTING', true );
	add_filter( 'pre_option_login_only_with', static fn() => get_option( 'e2e_login_only_with', '' ) );
	add_filter(
		'pre_update_option_login_only_with',
		static function ( $value, $old_value ) {
			update_option( 'e2e_login_only_with', $value );
			return $old_value;
		},
		10,
		2
	);
}

// A step for everybody who did not use a second factor yet, in the browser with the cookie. It is always registered:
// WordPress remembers the names of all steps, and holds a login when one of them is not there.
add_action(
	'login_steps_init',
	static function () {
		wp_register_login_step(
			'e2e/second-factor',
			array(
				'title'     => 'Second factor',
				'is_needed' => static fn( $user, $login ) => isset( $_COOKIE['e2e_second_factor'] ) && ! $login['second_factor'],
				'render'    => static function () {
					echo '<p>Is it you?</p>';
				},
				'submit'    => '__return_true',
			)
		);
	}
);

// The emails of a user, for the tests.
add_filter(
	'pre_wp_mail',
	static function ( $sent, $mail ) {
		$key     = 'e2e_mail_' . md5( implode( ',', (array) $mail['to'] ) );
		$mails   = get_option( $key, array() );
		$mails[] = $mail['subject'] . "\n" . $mail['message'];
		update_option( $key, $mails, false );
		return true;
	},
	10,
	2
);
add_action(
	'init',
	static function () {
		if ( isset( $_GET['e2e_mails_of'] ) ) {
			wp_send_json( get_option( 'e2e_mail_' . md5( $_GET['e2e_mails_of'] ), array() ) );
		}
	}
);
