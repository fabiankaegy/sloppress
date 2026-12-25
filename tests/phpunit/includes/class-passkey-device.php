<?php
/**
 * A device with one passkey, for the tests. It answers like a browser and a phone do.
 */
final class Passkey_Device {
	const ES256 = -7;
	const RS256 = -257;

	public string $id;

	/** What a device sends as the `attestationObject`. Only the library in the tests needs it. */
	public string $attestation = '';

	private OpenSSLAsymmetricKey $key;
	private int $count = 0;

	public function __construct( private string $rp_id, private string $origin, private int $algorithm = self::ES256 ) {
		$this->id  = random_bytes( 32 );
		$this->key = openssl_pkey_new(
			self::ES256 === $algorithm
				? array(
					'private_key_type' => OPENSSL_KEYTYPE_EC,
					'curve_name'       => 'prime256v1',
				)
				: array(
					'private_key_type' => OPENSSL_KEYTYPE_RSA,
					'private_key_bits' => 2048,
				)
		);
	}

	private static function encode( string $value ): string {
		return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' );
	}

	/** Text and bytes in CBOR. The type is 2 for bytes and 3 for text. */
	private static function cbor( int $type, string $value ): string {
		$length = strlen( $value );
		return ( $length < 24 ? chr( $type << 5 | $length ) : ( $length < 256 ? chr( $type << 5 | 24 ) . chr( $length ) : chr( $type << 5 | 25 ) . pack( 'n', $length ) ) ) . $value;
	}

	private function get_client_data( string $type, string $challenge, array $args ): string {
		return wp_json_encode(
			array(
				'type'        => $args['type'] ?? $type,
				'challenge'   => $challenge,
				'origin'      => $args['origin'] ?? $this->origin,
				'crossOrigin' => $args['cross_origin'] ?? false,
			),
			JSON_UNESCAPED_SLASHES
		);
	}

	private function get_device_data( int $flags, array $args ): string {
		return hash( 'sha256', $args['rp_id'] ?? $this->rp_id, true ) . chr( $args['flags'] ?? $flags ) . pack( 'N', $args['count'] ?? $this->count );
	}

	/**
	 * Creates the passkey.
	 *
	 * @param string $challenge The challenge of the server.
	 * @param array  $args      What is different: `rp_id`, `origin`, `type`, `flags`, `count`, `id`.
	 */
	public function create( string $challenge, array $args = array() ): array {
		$details = openssl_pkey_get_details( $this->key );
		$id      = $args['id'] ?? $this->id;
		if ( self::ES256 === $this->algorithm ) {
			$x    = str_pad( $details['ec']['x'], 32, "\0", STR_PAD_LEFT );
			$y    = str_pad( $details['ec']['y'], 32, "\0", STR_PAD_LEFT );
			$cose = "\xa5\x01\x02\x03\x26\x20\x01\x21" . self::cbor( 2, $x ) . "\x22" . self::cbor( 2, $y );
		} else {
			$cose = "\xa4\x01\x03\x03\x39\x01\x00\x20" . self::cbor( 2, $details['rsa']['n'] ) . "\x21" . self::cbor( 2, $details['rsa']['e'] );
		}
		$data              = $this->get_device_data( 0x45, $args ) . str_repeat( "\0", 16 ) . pack( 'n', strlen( $id ) ) . $id . $cose;
		$this->attestation = "\xa3" . self::cbor( 3, 'fmt' ) . self::cbor( 3, 'none' ) . self::cbor( 3, 'attStmt' ) . "\xa0" . self::cbor( 3, 'authData' ) . self::cbor( 2, $data );

		return array(
			'id'                => self::encode( $id ),
			'clientDataJSON'    => self::encode( $this->get_client_data( 'webauthn.create', $challenge, $args ) ),
			'authenticatorData' => self::encode( $data ),
			'publicKey'         => preg_replace( array( '/-----.*?-----|\s|=/', '/\+/', '/\//' ), array( '', '-', '_' ), $details['key'] ),
			'algorithm'         => $this->algorithm,
		);
	}

	/**
	 * Uses the passkey.
	 *
	 * @param string $challenge The challenge of the server.
	 * @param array  $args      What is different, as in create(), and `user`.
	 */
	public function get( string $challenge, array $args = array() ): array {
		$client = $this->get_client_data( 'webauthn.get', $challenge, $args );
		$data   = $this->get_device_data( 0x05, $args );
		openssl_sign( $data . hash( 'sha256', $client, true ), $signature, $this->key, OPENSSL_ALGO_SHA256 );

		return array(
			'id'                => self::encode( $this->id ),
			'clientDataJSON'    => self::encode( $client ),
			'authenticatorData' => self::encode( $data ),
			'signature'         => self::encode( $signature ),
			'userHandle'        => $args['user'] ?? '',
		);
	}
}
