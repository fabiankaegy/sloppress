<?php
/**
 * WP_WebAuthn class.
 *
 * @package WordPress
 */

/**
 * Checks what a browser and a device answer when someone creates or uses a passkey (WebAuthn, level 3).
 *
 * It only calculates: it knows no user, no database and no request. WP_Passkeys has everything else.
 *
 * - The device has to check the person, with a finger, a face or a PIN. So a passkey is two factors.
 * - Browsers give the public key in a format that OpenSSL reads. So there is no parser for the one of the device. The
 *   key is from the browser of the person anyway: nobody checks who made the device (`attestation: none`).
 * - Only the algorithms ES256 and RS256. Every device can do one of them.
 *
 * @access private
 */
final class WP_WebAuthn {
	const ES256 = -7;
	const RS256 = -257;

	// What the device says about itself, in one byte. The names are the ones of the specification.
	const USER_PRESENT    = 0x01;
	const USER_VERIFIED   = 0x04;
	const BACKUP_ELIGIBLE = 0x08;
	const BACKED_UP       = 0x10;
	const HAS_CREDENTIAL  = 0x40;

	/**
	 * The longest ID that the specification allows, in bytes.
	 */
	const LONGEST_ID = 1023;

	/**
	 * Checks a new passkey.
	 *
	 * @param array  $response  What the browser has sent: `clientDataJSON`, `authenticatorData`, `publicKey` (all as
	 *                          base64url) and `algorithm`.
	 * @param string $challenge What the server has asked with, as base64url.
	 * @param string $rp_id     The domain that the passkey is for.
	 * @param string $origin    The address of the page, such as `https://example.com`.
	 * @return array{id: string, key: string, count: int, can_sync: bool, is_synced: bool}|WP_Error The ID (binary), the
	 *                          public key (PEM), and what the device says about the passkey.
	 */
	public static function check_new( array $response, string $challenge, string $rp_id, string $origin ): array|WP_Error {
		$client = self::decode( $response['clientDataJSON'] ?? null );
		$data   = self::decode( $response['authenticatorData'] ?? null );
		$key    = self::decode( $response['publicKey'] ?? null );

		$device = self::check_client( $client, 'webauthn.create', $challenge, $origin ) ? self::read_device_data( $data, $rp_id ) : null;
		if ( ! $device || ! ( $device['flags'] & self::HAS_CREDENTIAL ) || strlen( $data ) < 55 ) {
			return self::get_error();
		}

		// After 16 bytes about the kind of device, there is the ID with its length, and then the key.
		$length = unpack( 'n', $data, 53 )[1];
		$id     = substr( $data, 55, $length );
		$rest   = substr( $data, 55 + $length );
		if ( ! $length || $length > self::LONGEST_ID || strlen( $id ) < $length ) {
			return self::get_error();
		}

		$pem     = "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $key ), 64, "\n" ) . "-----END PUBLIC KEY-----\n";
		$details = self::read_key( $pem );
		if ( ! $details || ( $response['algorithm'] ?? null ) !== $details['algorithm'] ) {
			return self::get_error();
		}
		// The browser and the device have to mean the same key.
		foreach ( $details['numbers'] as $number ) {
			if ( ! str_contains( $rest, $number ) ) {
				return self::get_error();
			}
		}

		return self::check_person( $device ) ?? array(
			'id'        => $id,
			'key'       => $pem,
			'count'     => $device['count'],
			'can_sync'  => (bool) ( $device['flags'] & self::BACKUP_ELIGIBLE ),
			'is_synced' => (bool) ( $device['flags'] & self::BACKED_UP ),
		);
	}

	/**
	 * Checks the answer of a passkey.
	 *
	 * @param array  $response  What the browser has sent: `clientDataJSON`, `authenticatorData` and `signature`, all as
	 *                          base64url.
	 * @param array  $passkey   What check_new() has returned, with the last `count`.
	 * @param string $challenge What the server has asked with, as base64url.
	 * @param string $rp_id     The domain that the passkey is for.
	 * @param string $origin    The address of the page.
	 * @return array{count: int, is_synced: bool}|WP_Error What to remember.
	 */
	public static function check_answer( array $response, array $passkey, string $challenge, string $rp_id, string $origin ): array|WP_Error {
		$client    = self::decode( $response['clientDataJSON'] ?? null );
		$data      = self::decode( $response['authenticatorData'] ?? null );
		$signature = self::decode( $response['signature'] ?? null );

		$device = self::check_client( $client, 'webauthn.get', $challenge, $origin ) ? self::read_device_data( $data, $rp_id ) : null;
		if ( ! $device || ! self::read_key( $passkey['key'] ) ) {
			return self::get_error();
		}

		if ( 1 !== openssl_verify( $data . hash( 'sha256', $client, true ), $signature, $passkey['key'], OPENSSL_ALGO_SHA256 ) ) {
			return self::get_error();
		}

		// Whether a passkey can be on several devices never changes.
		if ( (bool) ( $device['flags'] & self::BACKUP_ELIGIBLE ) !== $passkey['can_sync'] ) {
			return self::get_error();
		}

		// Some devices count. When the number does not go up, there is a copy of the passkey.
		if ( ( $device['count'] || $passkey['count'] ) && $device['count'] <= $passkey['count'] ) {
			return new WP_Error( 'passkey_copied', __( 'Somebody may have a copy of this passkey. Log in in another way, and remove it.' ) );
		}

		return self::check_person( $device ) ?? array(
			'count'     => $device['count'],
			'is_synced' => (bool) ( $device['flags'] & self::BACKED_UP ),
		);
	}

	/**
	 * Checks what the browser says: what it was asked, by which server, and for which page.
	 */
	private static function check_client( string $json, string $type, string $challenge, string $origin ): bool {
		$client = json_decode( $json, true );

		return is_array( $client )
			&& ( $client['type'] ?? null ) === $type
			&& is_string( $client['challenge'] ?? null )
			&& '' !== $challenge
			&& hash_equals( $challenge, $client['challenge'] )
			&& ( $client['origin'] ?? null ) === $origin
			// Not in a frame of another website.
			&& ! ( $client['crossOrigin'] ?? false )
			&& ! isset( $client['topOrigin'] );
	}

	/**
	 * Reads what the device says: a hash of the domain, the flags, and a counter.
	 *
	 * @return array{flags: int, count: int}|null Null when it is not for this domain, or not readable.
	 */
	private static function read_device_data( string $data, string $rp_id ): ?array {
		if ( strlen( $data ) < 37 || ! hash_equals( hash( 'sha256', $rp_id, true ), substr( $data, 0, 32 ) ) ) {
			return null;
		}

		$flags = ord( $data[32] );
		// A passkey that can not be on several devices can not be backed up.
		if ( ! ( $flags & self::USER_PRESENT ) || ( $flags & self::BACKED_UP && ! ( $flags & self::BACKUP_ELIGIBLE ) ) ) {
			return null;
		}

		return array(
			'flags' => $flags,
			'count' => unpack( 'N', $data, 33 )[1],
		);
	}

	/**
	 * Returns an error when the device has not checked who the person is. Without that, a passkey is only one factor.
	 */
	private static function check_person( array $device ): ?WP_Error {
		return $device['flags'] & self::USER_VERIFIED ? null : new WP_Error(
			'passkey_not_verified',
			__( 'Your device did not check that it is you. Turn on a screen lock, such as a PIN or a fingerprint, and try again.' )
		);
	}

	/**
	 * Reads a public key, and only takes the two kinds that are allowed.
	 *
	 * @return array{algorithm: int, numbers: string[]}|null The algorithm, and the numbers that the key is made of.
	 */
	private static function read_key( string $pem ): ?array {
		$key     = openssl_pkey_get_public( $pem );
		$details = $key ? openssl_pkey_get_details( $key ) : false;
		if ( ! $details ) {
			return null;
		}

		if ( OPENSSL_KEYTYPE_EC === $details['type'] && 'prime256v1' === ( $details['ec']['curve_name'] ?? '' ) ) {
			return array(
				'algorithm' => self::ES256,
				'numbers'   => array(
					str_pad( $details['ec']['x'], 32, "\0", STR_PAD_LEFT ),
					str_pad( $details['ec']['y'], 32, "\0", STR_PAD_LEFT ),
				),
			);
		}

		// All devices use 65537. With 1, everybody could make a signature.
		if ( OPENSSL_KEYTYPE_RSA === $details['type'] && $details['bits'] >= 2048 && "\x01\x00\x01" === ltrim( $details['rsa']['e'], "\0" ) ) {
			return array(
				'algorithm' => self::RS256,
				'numbers'   => array( $details['rsa']['n'], $details['rsa']['e'] ),
			);
		}

		return null;
	}

	/**
	 * Decodes base64url, as browsers and the specification use it. Anything else is an empty string.
	 *
	 * @param mixed $value The value.
	 */
	public static function decode( $value ): string {
		if ( ! is_string( $value ) || ! preg_match( '/^[A-Za-z0-9_-]+$/D', $value ) ) {
			return '';
		}
		return (string) base64_decode( strtr( $value, '-_', '+/' ), true );
	}

	/**
	 * Encodes as base64url.
	 *
	 * @param string $value The bytes.
	 */
	public static function encode( string $value ): string {
		return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' );
	}

	/**
	 * Every mistake has the same text, because none of them is one that the person can fix.
	 */
	private static function get_error(): WP_Error {
		return new WP_Error( 'passkey_wrong', __( 'This passkey could not be checked. Please try again.' ) );
	}
}
