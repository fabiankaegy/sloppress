<?php
/**
 * WP_Passkeys class.
 *
 * @package WordPress
 */

/**
 * The passkeys of the users.
 *
 * Each one is a row in the user meta, with a hash of its ID in the key, because only keys have an index: the login
 * finds the person by the passkey. The row has the public key, so a copy of the database is worth nothing.
 *
 * WP_WebAuthn checks what a device answers, and WP_Two_Factor decides what passkeys are good for.
 *
 * @access private
 */
final class WP_Passkeys {
	const KEY_PREFIX = '_two_factor_passkey:';

	/**
	 * The user meta with the name of the user for devices. It is random, because devices show it to nobody, and an ID or
	 * a username would tell other people with the device who it is.
	 */
	const HANDLE_KEY = '_two_factor_passkey_user';

	/**
	 * How long someone has to answer, in seconds. The login asks again before that.
	 */
	const LASTS = 15 * MINUTE_IN_SECONDS;

	/**
	 * More than anybody needs, so that nobody fills the database.
	 */
	const MAX_NUMBER = 25;

	/**
	 * Whether passkeys can work on this site: browsers only have them with HTTPS or on the own computer, and not for an
	 * address of numbers.
	 */
	public static function is_available(): bool {
		$host = self::get_host();

		return self::is_possible() && ( is_ssl() || 'localhost' === $host || str_ends_with( $host, '.localhost' ) );
	}

	/**
	 * Whether passkeys work on this site, at least with HTTPS.
	 */
	private static function is_possible(): bool {
		return function_exists( 'openssl_verify' ) && ! filter_var( trim( self::get_host(), '[]' ), FILTER_VALIDATE_IP );
	}

	/**
	 * Whether someone has a passkey for this domain, and only HTTPS is missing in the address to use it.
	 *
	 * @param int $user_id The user.
	 */
	public static function needs_https( int $user_id ): bool {
		return ! self::is_available() && self::is_possible() && in_array( self::get_domain(), array_column( self::get_all( $user_id ), 'domain' ), true );
	}

	private static function get_host(): string {
		$host = strtolower( (string) wp_parse_url( site_url( '', 'login' ), PHP_URL_HOST ) );
		try {
			// Browsers write other letters as `xn--…`.
			return WpOrg\Requests\IdnaEncoder::encode( $host );
		} catch ( WpOrg\Requests\Exception $exception ) {
			return $host;
		}
	}

	/**
	 * Returns the domain that new passkeys are for. They never work for another one.
	 *
	 * It is without `www.`, so that they still work when a site adds or removes that. In a network with subdomains, it is
	 * the domain of the network, because a user is the same person on all sites.
	 */
	public static function get_domain(): string {
		$host = self::get_host();
		if ( is_multisite() ) {
			$network = strtolower( (string) wp_parse_url( 'http://' . get_network()->domain, PHP_URL_HOST ) );
			if ( $host === $network || str_ends_with( $host, ".$network" ) ) {
				$host = $network;
			}
		}

		return str_starts_with( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}

	/**
	 * Returns the address of the pages where passkeys can be used, as browsers write it.
	 */
	private static function get_origin(): string {
		$port = wp_parse_url( site_url( '', 'login' ), PHP_URL_PORT );

		// Browsers leave out the usual port.
		return ( is_ssl() ? 'https://' : 'http://' ) . self::get_host() . ( $port && ( is_ssl() ? 443 : 80 ) !== $port ? ":$port" : '' );
	}

	/**
	 * Returns the passkeys of a user, the oldest first.
	 *
	 * @param int $user_id The user.
	 * @return array[] For each key of the row: `id`, `key`, `count`, `can_sync` and `is_synced` as in WP_WebAuthn, with
	 *                 the ID as base64url, and `name`, `domain`, `created` and `used`.
	 */
	public static function get_all( int $user_id ): array {
		$passkeys = array();
		foreach ( $user_id > 0 ? (array) get_user_meta( $user_id ) : array() as $key => $values ) {
			$passkey = str_starts_with( $key, self::KEY_PREFIX ) ? maybe_unserialize( $values[0] ) : null;
			if ( is_array( $passkey ) && isset( $passkey['id'], $passkey['key'], $passkey['domain'] ) ) {
				$passkeys[ $key ] = $passkey + array(
					'name'      => '',
					'count'     => 0,
					'can_sync'  => false,
					'is_synced' => false,
					'created'   => 0,
					'used'      => 0,
				);
			}
		}
		uasort( $passkeys, static fn( $a, $b ) => $a['created'] <=> $b['created'] );

		return $passkeys;
	}

	/**
	 * Returns the passkeys of a user that work at the current address.
	 *
	 * @param int $user_id The user.
	 */
	public static function get_usable( int $user_id ): array {
		$domain = self::get_domain();

		return self::is_available() ? array_filter( self::get_all( $user_id ), static fn( $passkey ) => $domain === $passkey['domain'] ) : array();
	}

	/**
	 * Returns what a browser needs to create or use a passkey, and gives it the cookie that belongs to it.
	 *
	 * @param string       $purpose `create`, `setup` (in the login), `login`, `step` or `confirm`. An answer only works for
	 *                              the same.
	 * @param WP_User|null $user    The user, or null for a login without a name.
	 * @return array The data for `wp.passkeys` in `src/js/_enqueues/lib/passkeys.js`.
	 */
	public static function get_question( string $purpose, ?WP_User $user = null ): array {
		$secret = self::get_secret();
		if ( '' === $secret ) {
			$secret = wp_generate_password( 40, false );
			foreach ( array_unique( array( COOKIEPATH, SITECOOKIEPATH ) ) as $path ) {
				$options = array(
					'expires'  => 0,
					'path'     => $path,
					'domain'   => COOKIE_DOMAIN,
					'secure'   => is_ssl(),
					'httponly' => true,
				);
				wp_set_cookie( PASSKEY_COOKIE, $secret, $options );
			}
			$_COOKIE[ PASSKEY_COOKIE ] = $secret;
		}

		$start    = pack( 'N', time() ) . random_bytes( 16 );
		$question = array(
			'challenge' => WP_WebAuthn::encode( $start . self::sign( $start, $purpose, $user, $secret ) ),
			'domain'    => self::get_domain(),
			'ids'       => $user ? array_column( self::get_usable( $user->ID ), 'id' ) : array(),
		);
		if ( in_array( $purpose, array( 'create', 'setup' ), true ) ) {
			$question += array(
				'site'  => wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ),
				'user'  => self::get_handle( $user->ID ),
				'name'  => $user->user_login,
				'label' => $user->display_name,
			);
		}

		return $question;
	}

	private static function get_secret(): string {
		$secret = $_COOKIE[ PASSKEY_COOKIE ] ?? '';
		return is_string( $secret ) && preg_match( '/^[A-Za-z0-9]{40}$/D', $secret ) ? $secret : '';
	}

	/**
	 * Signs a challenge for one browser, one purpose and one user. So the server does not have to store it.
	 */
	private static function sign( string $start, string $purpose, ?WP_User $user, string $secret ): string {
		return hash_hmac( 'sha256', "passkey|$purpose|" . ( $user->ID ?? 0 ) . "|$secret|" . bin2hex( $start ), wp_salt( 'nonce' ), true );
	}

	/**
	 * Returns the challenge of an answer, when it is one of ours, for this browser, and not too old.
	 */
	private static function find_challenge( array $response, string $purpose, ?WP_User $user ): string {
		$client    = json_decode( WP_WebAuthn::decode( $response['clientDataJSON'] ?? null ), true );
		$challenge = is_array( $client ) && is_string( $client['challenge'] ?? null ) ? $client['challenge'] : '';
		$bytes     = WP_WebAuthn::decode( $challenge );
		$secret    = self::get_secret();
		if ( 52 !== strlen( $bytes ) || '' === $secret ) {
			return '';
		}

		$start = substr( $bytes, 0, 20 );
		$age   = time() - unpack( 'N', $start )[1];
		return $age >= 0 && $age <= self::LASTS && hash_equals( self::sign( $start, $purpose, $user, $secret ), substr( $bytes, 20 ) ) ? $challenge : '';
	}

	/**
	 * Takes a challenge, so that nobody can send the same answer again. Only one of several requests gets it.
	 */
	private static function take_challenge( string $challenge ): bool {
		global $wpdb;

		$table  = is_multisite() ? $wpdb->get_blog_prefix( get_main_site_id() ) . 'options' : $wpdb->options;
		$prefix = '_passkey_used_';
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s AND option_value < %s', $table, $wpdb->esc_like( $prefix ) . '%', (string) time() ) );

		return 1 === $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $table, $prefix . hash( 'sha256', $challenge ), (string) ( time() + 2 * self::LASTS ) ) );
	}

	/**
	 * Stores a new passkey.
	 *
	 * @param WP_User $user     The current user.
	 * @param array   $response The answer of the browser.
	 * @param string  $name     What the user calls it.
	 * @param string  $purpose  Optional. See get_question(). Default 'create'.
	 * @return true|WP_Error
	 */
	public static function add( WP_User $user, array $response, string $name, string $purpose = 'create' ): true|WP_Error {
		if ( ! self::is_available() ) {
			return new WP_Error( 'passkey_unavailable', __( 'Passkeys need HTTPS.' ) );
		}
		if ( count( self::get_all( $user->ID ) ) >= self::MAX_NUMBER ) {
			return new WP_Error( 'passkey_too_many', __( 'You have too many passkeys. Remove one that you do not use anymore.' ) );
		}

		$challenge = self::find_challenge( $response, $purpose, $user );
		$new       = WP_WebAuthn::check_new( $response, $challenge, self::get_domain(), self::get_origin() );
		if ( is_wp_error( $new ) ) {
			return $new;
		}

		$key = self::get_key( $new['id'] );
		if ( self::find_user( $key ) || ! self::take_challenge( $challenge ) ) {
			return new WP_Error( 'passkey_exists', __( 'This passkey is there already.' ) );
		}

		$new['id'] = WP_WebAuthn::encode( $new['id'] );
		add_user_meta(
			$user->ID,
			$key,
			wp_slash(
				$new + array(
					'name'    => self::clean_name( $name ),
					'domain'  => self::get_domain(),
					'created' => time(),
					'used'    => 0,
				)
			),
			true
		);
		if ( ! get_site_option( 'passkeys_in_use' ) ) {
			update_site_option( 'passkeys_in_use', 1 );
		}

		return true;
	}

	/**
	 * Checks the answer of a passkey.
	 *
	 * @param array        $response The answer of the browser.
	 * @param string       $purpose  See get_question().
	 * @param WP_User|null $user     The user that it has to belong to, or null to find them.
	 * @return WP_User|WP_Error The user.
	 */
	public static function check( array $response, string $purpose, ?WP_User $user = null ): WP_User|WP_Error {
		$error     = new WP_Error( 'passkey_unknown', __( 'This passkey does not belong to an account here. Log in in another way.' ) );
		$key       = self::get_key( WP_WebAuthn::decode( $response['id'] ?? null ) );
		$owner     = self::is_available() ? self::find_user( $key ) : null;
		$passkey   = $owner ? self::get_usable( $owner->ID )[ $key ] ?? null : null;
		$challenge = self::find_challenge( $response, $purpose, $user );
		if ( ! $passkey || ( $user && $user->ID !== $owner->ID ) ) {
			return $error;
		}

		// The device also says who the person is. Without a name, it has to.
		$handle = $response['userHandle'] ?? '';
		if ( ( ! $user || '' !== $handle ) && ( ! is_string( $handle ) || ! hash_equals( self::get_handle( $owner->ID ), $handle ) ) ) {
			return $error;
		}
		if ( '' === $challenge ) {
			return new WP_Error( 'passkey_expired', __( 'This took too long. Please try again.' ) );
		}

		$result = WP_WebAuthn::check_answer( $response, $passkey, $challenge, self::get_domain(), self::get_origin() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! self::take_challenge( $challenge ) ) {
			return new WP_Error( 'passkey_expired', __( 'This took too long. Please try again.' ) );
		}

		$changes = array( 'used' => time() ) + $result;
		return self::change( $owner->ID, $key, $changes, $passkey['count'] ) ? $owner : $error;
	}

	/**
	 * Changes the row of a passkey, but never brings back one that somebody has removed in the meantime. For that,
	 * update_user_meta() would add it again.
	 *
	 * @param int      $user_id The user.
	 * @param string   $key     The key of the row.
	 * @param array    $changes What is different.
	 * @param int|null $count   Optional. The number that the passkey had when it was checked. Another answer with the
	 *                          same number at the same moment does not count. Default null.
	 * @return bool Whether it is still there.
	 */
	private static function change( int $user_id, string $key, array $changes, ?int $count = null ): bool {
		global $wpdb;

		for ( $i = 0; $i < 10; $i++ ) {
			$row     = $wpdb->get_row( $wpdb->prepare( "SELECT umeta_id, meta_value FROM $wpdb->usermeta WHERE user_id = %d AND meta_key = %s", $user_id, $key ) );
			$passkey = $row ? maybe_unserialize( $row->meta_value ) : null;
			if ( ! is_array( $passkey ) || ( $count && ( $passkey['count'] ?? 0 ) !== $count ) ) {
				return false;
			}

			$value = maybe_serialize( $changes + $passkey );
			if ( $value === $row->meta_value ) {
				return true;
			}
			$changed = $wpdb->query( $wpdb->prepare( "UPDATE $wpdb->usermeta SET meta_value = %s WHERE umeta_id = %d AND meta_value = %s", $value, $row->umeta_id, $row->meta_value ) );
			wp_cache_delete( $user_id, 'user_meta' );
			if ( $changed ) {
				return true;
			}
		}

		return false;
	}

	private static function get_key( string $id ): string {
		return self::KEY_PREFIX . hash( 'sha256', $id );
	}

	/**
	 * Finds who has a passkey.
	 */
	private static function find_user( string $key ): ?WP_User {
		global $wpdb;

		$ids  = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM $wpdb->usermeta WHERE meta_key = %s LIMIT 2", $key ) );
		$user = 1 === count( $ids ) ? get_userdata( (int) $ids[0] ) : false;
		return $user ? $user : null;
	}

	/**
	 * Returns the name of a user for devices, as base64url.
	 */
	private static function get_handle( int $user_id ): string {
		$handle = get_user_meta( $user_id, self::HANDLE_KEY, true );
		if ( ! is_string( $handle ) || '' === $handle ) {
			$handle = WP_WebAuthn::encode( random_bytes( 32 ) );
			update_user_meta( $user_id, self::HANDLE_KEY, $handle );
		}
		return $handle;
	}

	private static function clean_name( string $name ): string {
		$name = mb_substr( sanitize_text_field( $name ), 0, 60 );
		return '' === $name ? __( 'Passkey' ) : $name;
	}

	/**
	 * Gives a passkey another name.
	 *
	 * @param int    $user_id The user.
	 * @param string $key     The key of the row, from get_all().
	 * @param string $name    The name.
	 */
	public static function rename( int $user_id, string $key, string $name ): bool {
		return isset( self::get_all( $user_id )[ $key ] ) && self::change( $user_id, $key, array( 'name' => self::clean_name( $name ) ) );
	}

	/**
	 * Removes a passkey.
	 *
	 * @param int    $user_id The user.
	 * @param string $key     The key of the row, from get_all().
	 */
	public static function remove( int $user_id, string $key ): bool {
		return str_starts_with( $key, self::KEY_PREFIX ) && delete_user_meta( $user_id, $key );
	}

	/**
	 * Removes all passkeys of a user, also damaged ones.
	 *
	 * @param int $user_id The user.
	 */
	public static function remove_all( int $user_id ): void {
		foreach ( array_keys( (array) get_user_meta( $user_id ) ) as $key ) {
			self::remove( $user_id, (string) $key );
		}
		delete_user_meta( $user_id, self::HANDLE_KEY );
	}

	/**
	 * Whether a user has a passkey, also one that is damaged or for another address.
	 *
	 * @param int $user_id The user.
	 */
	public static function has_any( int $user_id ): bool {
		foreach ( $user_id > 0 ? array_keys( (array) get_user_meta( $user_id ) ) : array() as $key ) {
			if ( str_starts_with( (string) $key, self::KEY_PREFIX ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Returns how many people have a passkey, for the warning before the address of the site changes.
	 *
	 * @return array{all: int, second_step: int} All, and those whose only second step after the password it is.
	 */
	public static function count_users(): array {
		global $wpdb;

		if ( ! get_site_option( 'passkeys_in_use' ) ) {
			return array(
				'all'         => 0,
				'second_step' => 0,
			);
		}

		return array(
			'all'         => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT user_id) FROM $wpdb->usermeta WHERE meta_key LIKE %s", $wpdb->esc_like( self::KEY_PREFIX ) . '%' ) ),
			'second_step' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT user_id) FROM $wpdb->usermeta WHERE meta_key = %s AND user_id NOT IN ( SELECT user_id FROM $wpdb->usermeta WHERE meta_key = %s )", WP_Two_Factor::PASSKEYS_KEY, WP_Two_Factor::APP_KEY ) ),
		);
	}
}
