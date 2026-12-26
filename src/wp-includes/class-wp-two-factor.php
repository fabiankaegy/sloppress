<?php
/**
 * Two-factor authentication.
 *
 * @package WordPress
 */

/**
 * What someone needs next to the password: a passkey, a code from an app, or a recovery code.
 *
 * Both are user meta, so they count for all sites of a network.
 *
 * - The secret of the app has to be readable, so it is encrypted with a key from the salts in wp-config.php. Who only
 *   has the database can not use it. When the salts change, nobody can read it anymore. The person then gets a code
 *   by email in its place, see WP_Login_Email_Code, and sets the app up again.
 * - Recovery codes are hashes, and do not depend on the salts.
 *
 * @access private
 */
final class WP_Two_Factor {
	/**
	 * The app: `secret` (encrypted), `created`, `used` (timestamps), and `counter`, the last code that was used.
	 */
	const APP_KEY = '_two_factor_app_codes';

	/**
	 * An app that someone sets up at the moment: `secret` (encrypted) and `expires`.
	 */
	const NEW_APP_KEY = '_two_factor_new_app';

	/**
	 * The recovery codes: `hashes` and `created`.
	 */
	const RECOVERY_KEY = '_two_factor_recovery_codes';

	/**
	 * The time since when a passkey is the second step, for someone without an app. It stays when no passkey works, so
	 * that two-factor authentication never goes off on its own.
	 */
	const PASSKEYS_KEY = '_two_factor_with_passkeys';

	const DIGITS         = 6;
	const PERIOD         = 30;
	const RECOVERY_CODES = 10;

	/**
	 * With this many recovery codes or fewer, someone should create new ones.
	 */
	const FEW_CODES = 2;

	/**
	 * How long a second factor counts for changing the settings of it, in seconds.
	 */
	const CONFIRMED_FOR = 10 * MINUTE_IN_SECONDS;

	/**
	 * Letters of the recovery codes, without those that look the same, and how many a code has.
	 *
	 * The hashes are fast, so a code has to be so long (79 bits) that nobody with the database can find it by trying.
	 */
	const LETTERS              = '23456789abcdefghjkmnpqrstuvwxyz';
	const RECOVERY_CODE_LENGTH = 16;

	const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

	/**
	 * Whether someone has set it up. This is also true when the secret of the app can not be read anymore.
	 *
	 * @param int $user_id The user.
	 */
	public static function is_on( int $user_id ): bool {
		return self::has_app( $user_id ) || ( $user_id > 0 && metadata_exists( 'user', $user_id, self::PASSKEYS_KEY ) );
	}

	/**
	 * Whether someone has an app, also one that does not work anymore.
	 *
	 * @param int $user_id The user.
	 */
	public static function has_app( int $user_id ): bool {
		return $user_id > 0 && metadata_exists( 'user', $user_id, self::APP_KEY );
	}

	/**
	 * Returns the IDs of all users who have it on.
	 *
	 * @return int[]
	 */
	public static function get_user_ids(): array {
		global $wpdb;

		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM $wpdb->usermeta WHERE meta_key IN ( %s, %s ) ORDER BY user_id", self::APP_KEY, self::PASSKEYS_KEY ) ) );
	}

	/**
	 * Whether the secret of the app can not be read, because the salts have changed or the data is damaged.
	 *
	 * @param int $user_id The user.
	 */
	public static function is_app_broken( int $user_id ): bool {
		return self::has_app( $user_id ) && null === self::get_secret( $user_id );
	}

	/**
	 * Returns the state of a user, for the settings.
	 *
	 * @param int $user_id The user.
	 * @return array{app: ?array{created: int, used: int, isBroken: bool}, recovery: ?array{left: int, total: int, created: int}}
	 */
	public static function get_state( int $user_id ): array {
		$app      = get_user_meta( $user_id, self::APP_KEY, true );
		$recovery = get_user_meta( $user_id, self::RECOVERY_KEY, true );

		return array(
			'app'      => self::has_app( $user_id ) ? array(
				'created'  => (int) ( $app['created'] ?? 0 ),
				'used'     => (int) ( $app['used'] ?? 0 ),
				'isBroken' => self::is_app_broken( $user_id ),
			) : null,
			'recovery' => is_array( $recovery ) ? array(
				'left'    => count( (array) ( $recovery['hashes'] ?? array() ) ),
				'total'   => self::RECOVERY_CODES,
				'created' => (int) ( $recovery['created'] ?? 0 ),
			) : null,
		);
	}

	/**
	 * Returns what someone has to do so that they are not locked out one day.
	 *
	 * @param int $user_id The user.
	 * @return string `required` when they have not set it up and will have to, `app` when it does not work anymore, `address` when no passkey works at this address and there is no
	 *                app, `codes` when few are left, or an empty string.
	 */
	public static function get_problem( int $user_id ): string {
		if ( ! self::is_on( $user_id ) ) {
			$user = get_userdata( $user_id );
			return $user && WP_Two_Factor_Rule::is_required( $user ) ? 'required' : '';
		}
		if ( self::is_app_broken( $user_id ) ) {
			return 'app';
		}
		if ( ! self::has_app( $user_id ) && ! WP_Passkeys::get_usable( $user_id ) ) {
			return 'address';
		}
		return ( self::get_state( $user_id )['recovery']['left'] ?? 0 ) <= self::FEW_CODES ? 'codes' : '';
	}

	/**
	 * Returns the address of the screen where someone sets it up.
	 *
	 * @param int $user_id Optional. Another user. Default 0, for the current one.
	 */
	public static function get_url( int $user_id = 0 ): string {
		return add_query_arg(
			array_filter(
				array(
					'page'    => 'two-factor',
					'user_id' => $user_id,
				)
			),
			self_admin_url( current_user_can( 'edit_users' ) ? 'users.php' : 'profile.php' )
		);
	}

	/**
	 * Returns the notification for the current user, see get_problem().
	 *
	 * @param array $args Which ones. See wp_register_notification_kind().
	 * @return array[] The notifications, by ID.
	 */
	public static function get_notifications( array $args ): array {
		$problem = self::get_problem( get_current_user_id() );
		if ( ! $problem || null !== $args['before'] ) {
			return array();
		}

		if ( 'required' === $problem ) {
			return array(
				'required' => array(
					'title'   => __( 'Set up two-factor authentication' ),
					'text'    => sprintf(
						/* translators: %s: Date. */
						__( 'You need it from %s on. If you do not have it by then, you set it up when you log in.' ),
						wp_date( get_option( 'date_format' ), WP_Two_Factor_Rule::get_deadline( wp_get_current_user() ) )
					),
					'actions' => array(
						array(
							'label' => __( 'Set up' ),
							'url'   => self::get_url(),
						),
					),
				),
			);
		}

		$left = self::get_state( get_current_user_id() )['recovery']['left'] ?? 0;
		return array(
			$problem => 'address' === $problem ? array(
				'title'    => __( 'Your passkeys do not work at this address' ),
				'text'     => __( 'They are for another domain, because the address of this site has changed. Until you add a new one, you need a recovery code or a code by email to log in.' ),
				'isBroken' => true,
				'actions'  => array(
					array(
						'label' => __( 'Add a passkey' ),
						'url'   => self::get_url(),
					),
				),
			) : ( 'app' === $problem ? array(
				'title'    => __( 'Your authenticator app does not work anymore' ),
				'text'     => __( 'The security keys of this site have changed. Until you set the app up again, you need a recovery code or a code by email to log in.' ),
				'isBroken' => true,
				'actions'  => array(
					array(
						'label' => __( 'Set up the app' ),
						'url'   => self::get_url(),
					),
				),
			) : array(
				'title'   => $left
					/* translators: %d: Number of codes. */
					? sprintf( _n( 'You have only %d recovery code left', 'You have only %d recovery codes left', $left ), $left )
					: __( 'You have no recovery codes left' ),
				'text'    => __( 'Without your phone, you need one of them to log in. Create new ones before that happens.' ),
				'actions' => array(
					array(
						'label' => __( 'Create new codes' ),
						'url'   => self::get_url(),
					),
				),
			) ),
		);
	}

	/**
	 * Starts to set up an app. Nothing counts before confirm_app().
	 *
	 * @param WP_User $user The user.
	 * @param string  $id   Optional. The `id` of an app that this function has returned for the same page. It stays, so
	 *                      that someone who enters a wrong code does not have to scan again. Default empty string.
	 * @return array{id: string, secret: string, uri: string} The secret, and the address for the QR code.
	 */
	public static function start_app( WP_User $user, string $id = '' ): array {
		$old    = get_user_meta( $user->ID, self::NEW_APP_KEY, true );
		$stored = is_array( $old ) && ( $old['expires'] ?? 0 ) > time() && is_string( $old['secret'] ?? null ) ? $old['secret'] : '';
		// Only the same one: somebody with a stolen session could have started one, and knows its secret.
		$secret = '' !== $stored && '' !== $id && hash_equals( hash( 'sha256', $stored ), $id ) ? self::decrypt( $stored ) : null;
		if ( null === $secret ) {
			$secret = '';
			foreach ( str_split( random_bytes( 32 ) ) as $byte ) {
				$secret .= self::BASE32[ ord( $byte ) & 31 ];
			}
			$stored = self::encrypt( $secret );
			update_user_meta(
				$user->ID,
				self::NEW_APP_KEY,
				array(
					'secret'  => $stored,
					'expires' => time() + HOUR_IN_SECONDS,
				)
			);
		}

		// The apps show these two names. A colon would be a separator there.
		$site = str_replace( ':', ' ', wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ) );
		$site = '' === trim( $site ) ? wp_parse_url( home_url(), PHP_URL_HOST ) : mb_substr( $site, 0, 40 );
		$name = str_replace( ':', ' ', mb_substr( $user->user_login, 0, 60 ) );

		return array(
			'id'     => hash( 'sha256', $stored ),
			'secret' => $secret,
			'uri'    => 'otpauth://totp/' . rawurlencode( $site ) . ':' . rawurlencode( $name ) . '?secret=' . $secret . '&issuer=' . rawurlencode( $site ),
		);
	}

	/**
	 * Turns the app on, when the person can enter a code of it.
	 *
	 * @param WP_User $user The user.
	 * @param string  $code The code.
	 * @param bool    $has_codes Optional. Whether to create recovery codes when there are none. Without that, the caller
	 *                           shows some right after it. Default true.
	 * @return string[]|WP_Error The recovery codes when there were none before, which nobody can read again.
	 */
	public static function confirm_app( WP_User $user, #[\SensitiveParameter] string $code, bool $has_codes = true ): array|WP_Error {
		$new    = get_user_meta( $user->ID, self::NEW_APP_KEY, true );
		$secret = is_array( $new ) && ( $new['expires'] ?? 0 ) > time() ? self::decrypt( $new['secret'] ?? '' ) : null;
		if ( null === $secret ) {
			return new WP_Error( 'two_factor_expired', __( 'This took too long. Please scan the new QR code.' ) );
		}

		$counter = self::find_counter( $secret, $code, 0 );
		if ( null === $counter ) {
			return new WP_Error( 'two_factor_wrong_code', __( 'This code is not correct. Enter the one that your app shows now. If it still does not work, check that the time of your phone is right.' ) );
		}

		$had_app = self::has_app( $user->ID );
		$was_on  = self::is_on( $user->ID );
		$is_done = update_user_meta(
			$user->ID,
			self::APP_KEY,
			array(
				'secret'  => self::encrypt( $secret ),
				'created' => time(),
				'used'    => time(),
				'counter' => $counter,
			)
		);
		if ( ! $is_done ) {
			return self::get_not_saved_error();
		}
		delete_user_meta( $user->ID, self::NEW_APP_KEY );

		self::tell(
			$user,
			$was_on ? ( $had_app ? __( 'The authenticator app was replaced' ) : __( 'An authenticator app was set up' ) ) : __( 'Two-factor authentication is on' ),
			$was_on
				? ( $had_app ? __( 'A new authenticator app was set up for your account. The one before does not work anymore.' ) : __( 'You can now also log in with your password and a code from an authenticator app.' ) )
				: __( 'From now on, you need a code from your authenticator app to log in.' )
		);

		return $has_codes ? self::get_first_recovery_codes( $user->ID ) : array();
	}

	/**
	 * Creates recovery codes when someone has none. So nobody has only one thing that they can lose.
	 *
	 * @return string[] The new codes. None when they could not be saved: the screen and the bell say that then.
	 */
	private static function get_first_recovery_codes( int $user_id ): array {
		$codes = self::get_state( $user_id )['recovery'] ? array() : self::create_recovery_codes( $user_id );
		return is_wp_error( $codes ) ? array() : $codes;
	}

	/**
	 * Returns the error for a change that the database did not take. Nobody may read or get an email that it worked then.
	 */
	private static function get_not_saved_error(): WP_Error {
		return new WP_Error( 'two_factor_not_saved', __( 'The change could not be saved, so nothing is different. Please try again.' ), array( 'status' => 500 ) );
	}

	/**
	 * Deletes rows of a user, and looks if they are gone. The functions for user meta do not say why nothing was deleted.
	 *
	 * @param int      $user_id The user.
	 * @param string[] $keys    The keys.
	 * @return bool Whether none of them is there anymore.
	 */
	private static function delete_rows( int $user_id, array $keys ): bool {
		global $wpdb;

		foreach ( $keys as $key ) {
			delete_user_meta( $user_id, $key );
		}
		wp_cache_delete( $user_id, 'user_meta' );
		if ( ! $keys ) {
			return true;
		}

		$places = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
		// No answer is not a zero.
		return '0' === (string) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->usermeta WHERE user_id = %d AND meta_key IN ( $places )", $user_id, ...$keys ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Only placeholders.
	}

	/**
	 * Adds a passkey.
	 *
	 * It is a way to log in, and changes nothing about the password. So it does not turn two-factor authentication on:
	 * the screen offers that after the first one, see turn_on_with_passkeys(). To turn it on right away, call that here.
	 *
	 * @param WP_User $user     The current user.
	 * @param array   $response The answer of the browser.
	 * @param string  $name     What the user calls it.
	 * @param string  $purpose  Optional. See WP_Passkeys::get_question(). Default 'create'.
	 * @return true|WP_Error
	 */
	public static function add_passkey( WP_User $user, array $response, string $name, string $purpose = 'create' ): true|WP_Error {
		$result = WP_Passkeys::add( $user, $response, $name, $purpose );
		if ( true === $result ) {
			self::tell(
				$user,
				__( 'A passkey was added' ),
				__( 'A passkey was added to your account. Whoever has it can log in without your password, also after you change it.' )
			);
		}
		return $result;
	}

	/**
	 * Asks for a second step after the password from now on, which is a passkey.
	 *
	 * @param WP_User $user      The user.
	 * @param bool    $has_codes Optional. See confirm_app(). Default true.
	 * @return string[]|WP_Error The recovery codes when there were none before, which nobody can read again.
	 */
	public static function turn_on_with_passkeys( WP_User $user, bool $has_codes = true ): array|WP_Error {
		if ( ! WP_Passkeys::get_usable( $user->ID ) ) {
			return new WP_Error( 'two_factor_no_passkey', __( 'Please add a passkey first.' ) );
		}
		if ( self::is_on( $user->ID ) ) {
			return array();
		}

		if ( ! update_user_meta( $user->ID, self::PASSKEYS_KEY, time() ) ) {
			return self::get_not_saved_error();
		}
		self::tell( $user, __( 'Two-factor authentication is on' ), __( 'From now on, your password alone is not enough to log in. WordPress also asks for a passkey or a recovery code.' ) );
		return $has_codes ? self::get_first_recovery_codes( $user->ID ) : array();
	}

	/**
	 * Removes a passkey. When it was the only second step, two-factor authentication is off after that.
	 *
	 * @param WP_User $user The user.
	 * @param string  $key  The key from WP_Passkeys::get_all().
	 * @return bool|WP_Error Whether it was there.
	 */
	public static function remove_passkey( WP_User $user, string $key ): bool|WP_Error {
		if ( ! isset( WP_Passkeys::get_all( $user->ID )[ $key ] ) ) {
			return false;
		}
		if ( ! self::delete_rows( $user->ID, array( $key ) ) ) {
			return self::get_not_saved_error();
		}
		$is_last = self::is_on( $user->ID ) && ! self::has_app( $user->ID ) && ! WP_Passkeys::has_any( $user->ID );
		if ( $is_last && true === self::turn_off( $user ) ) {
			return true;
		}

		self::tell( $user, __( 'A passkey was removed' ), __( 'A passkey of your account does not work here anymore.' ) );
		return $is_last
			? new WP_Error( 'two_factor_still_on', __( 'The passkey was removed, but two-factor authentication could not be turned off. You need a recovery code to log in now. Please try to turn it off again.' ), array( 'status' => 500 ) )
			: true;
	}

	/**
	 * Creates new recovery codes. Those before do not work anymore.
	 *
	 * @param int $user_id The user.
	 * @return string[]|WP_Error The codes. Nobody can read them again.
	 */
	public static function create_recovery_codes( int $user_id ): array|WP_Error {
		$codes = array();
		while ( count( $codes ) < self::RECOVERY_CODES ) {
			$code = '';
			for ( $i = 0; $i < self::RECOVERY_CODE_LENGTH; $i++ ) {
				$code .= self::LETTERS[ random_int( 0, strlen( self::LETTERS ) - 1 ) ];
			}
			$codes[] = implode( '-', str_split( $code, 4 ) );
		}

		$is_done = update_user_meta(
			$user_id,
			self::RECOVERY_KEY,
			array(
				'hashes'  => array_map( static fn( $code ) => wp_fast_hash( str_replace( '-', '', $code ) ), $codes ),
				'created' => time(),
			)
		);

		return $is_done ? $codes : self::get_not_saved_error();
	}

	/**
	 * Takes over the app and the recovery codes from another place, such as the data of a plugin.
	 *
	 * @param int   $user_id The user.
	 * @param mixed $secret  The secret, in Base32.
	 * @param mixed $hashes  The recovery codes, as hashes of wp_hash_password() or wp_fast_hash().
	 * @param bool  $is_test Optional. Whether to only check it. Default false.
	 * @return int|WP_Error The number of recovery codes.
	 */
	public static function import( int $user_id, #[\SensitiveParameter] $secret, $hashes = array(), bool $is_test = false ): int|WP_Error {
		if ( self::is_on( $user_id ) ) {
			return new WP_Error( 'two_factor_exists', __( 'Two-factor authentication is on already.' ) );
		}
		$secret = is_string( $secret ) ? strtoupper( rtrim( preg_replace( '/\s/', '', $secret ), '=' ) ) : '';
		if ( ! preg_match( '/^[A-Z2-7]{16,}$/D', $secret ) ) {
			return new WP_Error( 'two_factor_no_secret', __( 'The secret can not be read.' ) );
		}

		$hashes = array_values( array_filter( (array) $hashes, static fn( $hash ) => is_string( $hash ) && preg_match( '/^\$(wp|2y|P|generic|argon2)/', $hash ) ) );
		if ( ! $is_test ) {
			$is_done = update_user_meta(
				$user_id,
				self::APP_KEY,
				array(
					'secret'  => self::encrypt( $secret ),
					'created' => time(),
					'used'    => 0,
					'counter' => 0,
				)
			);
			if ( ! $is_done ) {
				return self::get_not_saved_error();
			}
			if ( $hashes ) {
				update_user_meta(
					$user_id,
					self::RECOVERY_KEY,
					array(
						'hashes'  => $hashes,
						'created' => time(),
					)
				);
			}
		}

		return count( $hashes );
	}

	/**
	 * Turns two-factor authentication off. Passkeys stay, because they are also a way to log in without a password.
	 *
	 * @param WP_User $user The user.
	 * @return true|WP_Error
	 */
	public static function turn_off( WP_User $user ): true|WP_Error {
		if ( ! self::is_on( $user->ID ) ) {
			return true;
		}
		if ( ! self::delete_all( $user->ID ) ) {
			return self::get_not_saved_error();
		}
		self::tell(
			$user,
			__( 'Two-factor authentication is off' ),
			__( 'Your password is enough to log in now. Your app and your recovery codes do not work anymore.' )
		);
		return true;
	}

	/**
	 * Removes everything that someone has, also passkeys, because they have lost their device.
	 *
	 * @param WP_User $user The user.
	 * @return bool|WP_Error Whether there was something.
	 */
	public static function reset( WP_User $user ): bool|WP_Error {
		if ( ! self::is_on( $user->ID ) && ! WP_Passkeys::has_any( $user->ID ) ) {
			return false;
		}
		if ( ! self::delete_all( $user->ID ) || ! self::delete_rows( $user->ID, array_merge( WP_Passkeys::get_keys( $user->ID ), array( WP_Passkeys::HANDLE_KEY ) ) ) ) {
			return new WP_Error( 'two_factor_not_saved', __( 'The reset did not work completely. Some of what they have can still log in. Please try again.' ), array( 'status' => 500 ) );
		}
		self::tell(
			$user,
			__( 'Two-factor authentication was reset' ),
			__( 'You only need your password to log in now. Your app, your passkeys and your recovery codes do not work anymore.' )
		);
		return true;
	}

	/**
	 * Deletes all but the passkeys. What makes it on goes first: someone for whom it stays on keeps the recovery codes.
	 */
	private static function delete_all( int $user_id ): bool {
		return self::delete_rows( $user_id, array( self::APP_KEY, self::PASSKEYS_KEY ) )
			&& self::delete_rows( $user_id, array( self::NEW_APP_KEY, self::RECOVERY_KEY ) );
	}


	/**
	 * Checks a code of the app. Each one works once.
	 *
	 * @param WP_User $user The user.
	 * @param string  $code The code.
	 */
	public static function check_app_code( WP_User $user, #[\SensitiveParameter] string $code ): bool {
		$app     = get_user_meta( $user->ID, self::APP_KEY, true );
		$secret  = self::get_secret( $user->ID );
		$counter = null === $secret ? null : self::find_counter( $secret, $code, (int) ( $app['counter'] ?? 0 ) );
		if ( null === $counter ) {
			return false;
		}

		// Only one of two requests with the same code can change the row.
		return true === update_user_meta(
			$user->ID,
			self::APP_KEY,
			array(
				'counter' => $counter,
				'used'    => time(),
			) + $app,
			$app
		);
	}

	/**
	 * Checks a recovery code. Each one works once.
	 *
	 * @param WP_User $user The user.
	 * @param string  $code The code.
	 */
	public static function use_recovery_code( WP_User $user, #[\SensitiveParameter] string $code ): bool {
		$code     = preg_replace( '/[^a-z0-9]/', '', strtolower( $code ) );
		$recovery = get_user_meta( $user->ID, self::RECOVERY_KEY, true );
		foreach ( (array) ( $recovery['hashes'] ?? array() ) as $i => $hash ) {
			// Those that come from a plugin are hashes of passwords.
			$check = str_starts_with( (string) $hash, '$generic$' ) ? 'wp_verify_fast_hash' : 'wp_check_password';
			if ( '' === $code || ! $check( $code, (string) $hash ) ) {
				continue;
			}

			$rest = $recovery;
			unset( $rest['hashes'][ $i ] );
			$rest['hashes'] = array_values( $rest['hashes'] );
			if ( true !== update_user_meta( $user->ID, self::RECOVERY_KEY, $rest, $recovery ) ) {
				return false;
			}

			self::tell(
				$user,
				__( 'A recovery code was used' ),
				/* translators: %d: Number of codes. */
				sprintf( _n( 'Someone has logged in to your account with a recovery code. You have %d left.', 'Someone has logged in to your account with a recovery code. You have %d left.', count( $rest['hashes'] ) ), count( $rest['hashes'] ) )
			);
			return true;
		}
		return false;
	}

	/**
	 * Whether the current session has had a second factor a short time ago, so that it can change the settings.
	 *
	 * @param int $user_id The user, who has to be the current one.
	 */
	public static function is_confirmed( int $user_id ): bool {
		if ( ! self::is_on( $user_id ) ) {
			return true;
		}
		$session = WP_Session_Tokens::get_instance( $user_id )->get( wp_get_session_token() );
		$steps   = $session['login_steps'] ?? array();
		$time    = max( (int) ( $session['two_factor'] ?? 0 ), (int) ( $steps['core/two-factor'] ?? 0 ) );
		if ( ! self::get_ways( get_userdata( $user_id ) ) ) {
			// They have nothing else than the code by email. Without this, they could not set the app up again.
			$time = max( $time, (int) ( $steps['core/email-code'] ?? 0 ) );
		}
		if ( 'core/passkey' === ( $session['login_method']['method'] ?? '' ) ) {
			$time = max( $time, (int) ( $session['login'] ?? 0 ) );
		}
		return $time > time() - self::CONFIRMED_FOR;
	}

	/**
	 * Returns what someone can do who has no code to confirm a session with, see get_ways().
	 */
	public static function get_text_without_ways(): string {
		return __( 'Nothing that you have set up works anymore, and you have no recovery codes. Log out and log in again, with a code by email. Then you have 10 minutes.' );
	}

	/**
	 * Confirms a session with a code, see is_confirmed().
	 *
	 * @param WP_User $user The current user.
	 * @param string  $code A code of the app, or a recovery code. With a passkey, its answer as JSON.
	 * @param string  $way  Optional. `passkey`, or an empty string to find out. Default empty string.
	 * @return true|WP_Error
	 */
	public static function confirm( WP_User $user, #[\SensitiveParameter] string $code, string $way = '' ): true|WP_Error {
		$limit = WP_Login_Limit::take( $user );
		if ( is_wp_error( $limit ) ) {
			// The text has markup for the login.
			return new WP_Error( $limit->get_error_code(), wp_strip_all_tags( $limit->get_error_message() ) );
		}

		if ( 'passkey' !== $way ) {
			$way = preg_match( '/^\s*(\d\s*){6}$/', $code ) ? 'app' : 'recovery';
		}
		$result = self::check( $user, $code, $way, 'confirm' );
		if ( true === $result ) {
			WP_Login_Limit::clear( $user );
			self::confirm_session( $user );
		} elseif ( 'message' === $result->get_error_data() ) {
			WP_Login_Limit::give_back( $user );
		}
		return $result;
	}

	/**
	 * Remembers that the current session has had a second factor now.
	 *
	 * @param WP_User $user The current user.
	 */
	public static function confirm_session( WP_User $user ): void {
		$sessions = WP_Session_Tokens::get_instance( $user->ID );
		$session  = $sessions->get( wp_get_session_token() );
		if ( $session ) {
			$sessions->update( wp_get_session_token(), array( 'two_factor' => time() ) + $session );
		}
	}

	/**
	 * Checks a code. The caller asks WP_Login_Limit before that.
	 *
	 * @param WP_User $user The user.
	 * @param string  $code The code.
	 * @param string  $way  `passkey`, `app` or `recovery`.
	 * @param string  $purpose Optional. What a passkey was asked for. Default 'step'.
	 * @return true|WP_Error
	 */
	public static function check( WP_User $user, #[\SensitiveParameter] string $code, string $way, string $purpose = 'step' ): true|WP_Error {
		if ( '' === trim( $code ) ) {
			return new WP_Error( 'two_factor_empty', 'passkey' === $way ? __( 'Please use your passkey.' ) : __( 'Please enter the code.' ), 'message' );
		}

		if ( 'passkey' === $way ) {
			$answer = json_decode( $code, true );
			$result = WP_Passkeys::check( is_array( $answer ) ? $answer : array(), $purpose, $user );
			return is_wp_error( $result ) ? $result : true;
		}

		if ( 'app' === $way ? self::check_app_code( $user, $code ) : self::use_recovery_code( $user, $code ) ) {
			return true;
		}

		return new WP_Error(
			'two_factor_wrong_code',
			'app' === $way
				? __( 'This code is not correct, or it has expired. Enter the one that your app shows now.' )
				: __( 'This code is not correct, or it was used before.' )
		);
	}

	/**
	 * Whether the login has to ask for it.
	 *
	 * @param WP_User $user  The user.
	 * @param array   $login How they log in.
	 */
	public static function is_step_needed( WP_User $user, array $login ): bool {
		return ! $login['second_factor'] && self::is_on( $user->ID ) && ! WP_Two_Factor_Rule::needs_codes( $user, $login ) && (bool) self::get_ways( $user );
	}

	/**
	 * Returns the ways that a user has at the login.
	 *
	 * @param WP_User $user The user.
	 * @return array[] The ways, with the texts of the page. The first one shows first.
	 */
	public static function get_ways( WP_User $user ): array {
		$ways = array();
		if ( WP_Passkeys::get_usable( $user->ID ) ) {
			$ways['passkey'] = array(
				'label'       => __( 'Use a passkey' ),
				'title'       => __( 'Use your passkey' ),
				'description' => __( 'Your device asks for your finger, your face or your PIN.' ),
				'button'      => __( 'Use passkey' ),
			);
		} elseif ( WP_Passkeys::needs_https( $user->ID ) ) {
			// Not a code by email in its place: someone could open the address without HTTPS to get that.
			$ways['passkey'] = array(
				'label'       => __( 'Use a passkey' ),
				'title'       => __( 'Use your passkey' ),
				'description' => __( 'Browsers only have passkeys at an address with HTTPS. If you see this again there, ask your host why WordPress does not notice HTTPS.' ),
				'button'      => '',
			);
		}
		if ( self::has_app( $user->ID ) && ! self::is_app_broken( $user->ID ) ) {
			$ways['app'] = array(
				'label'       => __( 'Use an authenticator app' ),
				'title'       => __( 'Enter your code' ),
				/* translators: %s: Name of the site. */
				'description' => sprintf( __( 'Open your authenticator app, and enter the code for %s.' ), wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ) ),
			);
		}
		if ( self::get_state( $user->ID )['recovery']['left'] ?? 0 ) {
			$ways['recovery'] = array(
				'label'       => __( 'Use a recovery code' ),
				'title'       => __( 'Enter a recovery code' ),
				'description' => __( 'Use one of the codes that you saved when you turned on two-factor authentication. Each code works once.' ),
			);
		}
		return $ways;
	}

	/**
	 * Prints the field of a way.
	 *
	 * @param WP_User $user The user.
	 * @param string  $way  The way.
	 * @param string  $purpose Optional. What a passkey is asked for. Default 'step'.
	 */
	public static function render_step( WP_User $user, string $way, string $purpose = 'step' ): void {
		if ( 'passkey' === $way && ! WP_Passkeys::is_available() ) :
			?>
			<p><a class="button button-primary button-large" href="<?php echo esc_url( set_url_scheme( wp_login_url(), 'https' ) ); ?>"><?php _e( 'Log in with HTTPS' ); ?></a></p>
			<?php
		elseif ( 'passkey' === $way ) :
			_wp_print_passkey_field( $purpose );
		elseif ( 'recovery' === $way ) :
			?>
			<p>
				<label for="recovery_code"><?php _e( 'Recovery code' ); ?></label>
				<input type="text" name="recovery_code" id="recovery_code" class="input ltr" autocapitalize="off" autocomplete="off" spellcheck="false" autofocus />
			</p>
			<?php
		else :
			?>
			<p>
				<label for="two_factor_code"><?php _e( 'Authentication code' ); ?></label>
				<input type="text" name="two_factor_code" id="two_factor_code" class="input ltr" inputmode="numeric" autocomplete="one-time-code" maxlength="<?php echo self::DIGITS + 2; ?>" data-digits="<?php echo self::DIGITS; ?>" autofocus />
			</p>
			<?php
		endif;
	}

	/**
	 * Checks the answer at the login.
	 *
	 * @param WP_User $user The user.
	 * @param string  $way  The way.
	 * @return true|WP_Error
	 */
	public static function submit_step( WP_User $user, string $way ): true|WP_Error {
		return self::check( $user, self::get_posted_code( $way ), $way );
	}

	/**
	 * Returns what someone has entered in the field of render_step().
	 *
	 * @param string $way The way.
	 */
	public static function get_posted_code( string $way ): string {
		$names = array(
			'passkey'  => 'passkey',
			'recovery' => 'recovery_code',
		);
		$code  = $_POST[ $names[ $way ] ?? 'two_factor_code' ] ?? '';
		return is_string( $code ) ? wp_unslash( $code ) : '';
	}

	/**
	 * Returns which 30 seconds a code is from, or null when it is wrong.
	 *
	 * The clock of the phone can be up to 30 seconds off.
	 *
	 * @param string $secret The secret.
	 * @param string $code   The code.
	 * @param int    $after  The last one that was used. Only later ones count.
	 */
	private static function find_counter( #[\SensitiveParameter] string $secret, #[\SensitiveParameter] string $code, int $after ): ?int {
		$code = preg_replace( '/\s/', '', $code );
		$now  = intdiv( time(), self::PERIOD );
		foreach ( array( $now, $now - 1, $now + 1 ) as $counter ) {
			if ( $counter > $after && hash_equals( self::get_code( $secret, $counter ), $code ) ) {
				return $counter;
			}
		}
		return null;
	}

	/**
	 * Returns the code for a time (RFC 6238, with SHA-1, which is what all apps can do).
	 *
	 * @param string $secret  The secret, in Base32.
	 * @param int    $counter The number of the 30 seconds.
	 */
	public static function get_code( #[\SensitiveParameter] string $secret, int $counter ): string {
		$bits = '';
		foreach ( str_split( $secret ) as $letter ) {
			$bits .= str_pad( decbin( (int) strpos( self::BASE32, $letter ) ), 5, '0', STR_PAD_LEFT );
		}
		$key  = implode( '', array_map( static fn( $byte ) => chr( bindec( $byte ) ), str_split( substr( $bits, 0, intdiv( strlen( $bits ), 8 ) * 8 ), 8 ) ) );
		$hash = hash_hmac( 'sha1', pack( 'J', $counter ), $key, true );
		$from = ord( $hash[19] ) & 15;
		$code = ( unpack( 'N', substr( $hash, $from, 4 ) )[1] & 0x7FFFFFFF ) % 10 ** self::DIGITS;
		return str_pad( (string) $code, self::DIGITS, '0', STR_PAD_LEFT );
	}

	private static function get_secret( int $user_id ): ?string {
		$app = get_user_meta( $user_id, self::APP_KEY, true );
		return is_array( $app ) && is_string( $app['secret'] ?? null ) ? self::decrypt( $app['secret'] ) : null;
	}

	private static function get_encryption_key(): string {
		return sodium_crypto_generichash( 'two-factor|' . wp_salt( 'secure_auth' ), '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	private static function encrypt( #[\SensitiveParameter] string $text ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return base64_encode( $nonce . sodium_crypto_secretbox( $text, $nonce, self::get_encryption_key() ) );
	}

	private static function decrypt( string $text ): ?string {
		$data = (string) base64_decode( $text, true );
		if ( strlen( $data ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
			return null;
		}
		$result = sodium_crypto_secretbox_open( substr( $data, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $data, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::get_encryption_key() );
		return false === $result ? null : $result;
	}

	/**
	 * Tells someone by email what has changed, so that nobody else can do it in secret.
	 */
	private static function tell( WP_User $user, string $subject, string $message ): void {
		$site = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
		wp_mail(
			$user->user_email,
			"[$site] $subject",
			$message . "\n\n" . sprintf(
				/* translators: 1: Username, 2: URL of the site. */
				__( 'This is about the account %1$s on %2$s. If it was not you, please log in and change your password, or tell the administrator of the site.' ),
				$user->user_login,
				home_url()
			)
		);
	}
}
