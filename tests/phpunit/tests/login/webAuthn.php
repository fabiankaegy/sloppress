<?php
require_once dirname( __DIR__, 2 ) . '/includes/class-passkey-device.php';

/**
 * Tests the check of passkeys, with the examples of the specification, and by comparing it with a library.
 *
 * @group auth
 * @group login
 *
 * @covers WP_WebAuthn
 */
class Tests_Login_WebAuthn extends WP_UnitTestCase {
	const RP_ID  = 'example.org';
	const ORIGIN = 'https://example.org';

	/**
	 * What each example has to lead to. The device did not check the person in some, and others are for a frame of
	 * another website. Everything else in them has to be right.
	 */
	const EXAMPLES = array(
		'ES256 Credential with No Attestation'          => array( 'passkey_not_verified', 'passkey_not_verified' ),
		'ES256 Credential with Self Attestation'        => array( true, 'passkey_not_verified' ),
		'ES256 Credential with "crossOrigin": true in clientDataJSON' => array( 'passkey_wrong', 'passkey_wrong' ),
		'ES256 Credential with "topOrigin" in clientDataJSON' => array( 'passkey_wrong', 'passkey_wrong' ),
		'ES256 Credential with very long credential ID' => array( 'passkey_not_verified', true ),
		'Packed Attestation with ES256 Credential'      => array( true, true ),
		'Packed Attestation with RS256 Credential'      => array( true, 'passkey_not_verified' ),
		'TPM Attestation with ES256 Credential'         => array( true, true ),
		'Android Key Attestation with ES256 Credential' => array( true, 'passkey_not_verified' ),
		'Apple Anonymous Attestation with ES256 Credential' => array( 'passkey_not_verified', 'passkey_not_verified' ),
		'FIDO U2F Attestation with ES256 Credential'    => array( 'passkey_not_verified', 'passkey_not_verified' ),
	);

	private static function get_result( $result ) {
		return is_wp_error( $result ) ? $result->get_error_code() : true;
	}

	/**
	 * The examples of the specification (WebAuthn, level 3, "Test Vectors"). `publicKey` is their key as a browser gives it.
	 */
	public function test_examples_of_the_specification() {
		$examples = json_decode( file_get_contents( DIR_TESTDATA . '/login/webauthn-vectors.json' ), true );
		$this->assertSame( array_keys( self::EXAMPLES ), array_keys( $examples ) );
		foreach ( $examples as $name => $example ) {
			list( $new, $answer ) = self::EXAMPLES[ $name ];
			$result               = WP_WebAuthn::check_new( $example, $example['challenge'], self::RP_ID, self::ORIGIN );
			$this->assertSame( $new, self::get_result( $result ), $name );
			if ( true === $new ) {
				$this->assertSame( $example['id'], WP_WebAuthn::encode( $result['id'] ), $name );
			}

			$passkey = array(
				'key'      => "-----BEGIN PUBLIC KEY-----\n" . chunk_split( strtr( $example['publicKey'], '-_', '+/' ) . str_repeat( '=', -strlen( $example['publicKey'] ) & 3 ), 64, "\n" ) . "-----END PUBLIC KEY-----\n",
				'count'    => 0,
				'can_sync' => (bool) ( ord( WP_WebAuthn::decode( $example['authenticatorData'] )[32] ) & WP_WebAuthn::BACKUP_ELIGIBLE ),
			);
			$login   = $example['login'];
			$this->assertSame( $answer, self::get_result( WP_WebAuthn::check_answer( $login, $passkey, $login['challenge'], self::RP_ID, self::ORIGIN ) ), $name );
			$this->assertSame( 'passkey_wrong', self::get_result( WP_WebAuthn::check_answer( $login, $passkey, $example['challenge'], self::RP_ID, self::ORIGIN ) ), "$name, another challenge" );
		}
	}

	private static function flip( string $bytes, int $position ): string {
		$bytes[ $position ] = $bytes[ $position ] ^ "\x01";
		return $bytes;
	}

	/**
	 * Damages valid answers in many ways, and compares each result with the one of the library `lbuchs/webauthn`.
	 */
	public function test_the_same_as_a_library() {
		$compared = array( 0, 0 );
		foreach ( array( Passkey_Device::ES256, Passkey_Device::RS256 ) as $algorithm ) {
			$device    = new Passkey_Device( self::RP_ID, self::ORIGIN, $algorithm );
			$challenge = random_bytes( 32 );
			$new       = $device->create( WP_WebAuthn::encode( $challenge ) );
			$passkey   = WP_WebAuthn::check_new( $new, WP_WebAuthn::encode( $challenge ), self::RP_ID, self::ORIGIN );
			$this->assertIsArray( $passkey );
			$library = new \lbuchs\WebAuthn\WebAuthn( 'Test', self::RP_ID, array( 'none' ) );
			$other   = $library->processCreate( WP_WebAuthn::decode( $new['clientDataJSON'] ), $device->attestation, $challenge, true );
			// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The names are the ones of the library.
			$this->assertSame( $other->credentialId, $passkey['id'] );
			$this->assertSame( preg_replace( '/\s/', '', $other->credentialPublicKey ), preg_replace( '/\s/', '', $passkey['key'] ) );
			// phpcs:enable

			$passkey['count'] = 5;
			$cases            = array();
			foreach ( array( 0x00, 0x01, 0x04, 0x05, 0x15, 0x1d, 0x0d ) as $flags ) {
				foreach ( array( 0, 4, 5, 6 ) as $count ) {
					$cases[ "flags $flags, count $count" ] = array(
						'flags' => $flags,
						'count' => $count,
					);
				}
			}
			foreach ( array(
				'another domain'    => array( 'rp_id' => 'evil.example' ),
				'another page'      => array( 'origin' => 'https://evil.example' ),
				'a similar page'    => array( 'origin' => 'https://example.org.evil.example' ),
				'without HTTPS'     => array( 'origin' => 'http://example.org' ),
				'another type'      => array( 'type' => 'webauthn.create' ),
				'another challenge' => array( 'challenge' => WP_WebAuthn::encode( random_bytes( 32 ) ) ),
				'no challenge'      => array( 'challenge' => '' ),
			) as $name => $case ) {
				$cases[ $name ] = $case + array( 'count' => 6 );
			}
			foreach ( $cases as $name => $case ) {
				$answer = $device->get( $case['challenge'] ?? WP_WebAuthn::encode( $challenge ), $case );
				$this->compare( $library, $answer, $passkey, $challenge, "$name, $algorithm", $compared );
			}

			$valid = $device->get( WP_WebAuthn::encode( $challenge ), array( 'count' => 6 ) );
			foreach ( array( 'clientDataJSON', 'authenticatorData', 'signature' ) as $part ) {
				$bytes = WP_WebAuthn::decode( $valid[ $part ] );
				for ( $i = 0; $i < strlen( $bytes ); $i += 7 ) {
					$this->compare( $library, array( $part => WP_WebAuthn::encode( self::flip( $bytes, $i ) ) ) + $valid, $passkey, $challenge, "$part, byte $i, $algorithm", $compared );
				}
				$this->compare( $library, array( $part => WP_WebAuthn::encode( substr( $bytes, 0, -1 ) ) ) + $valid, $passkey, $challenge, "$part, too short", $compared );
				$this->assertWPError( WP_WebAuthn::check_answer( array( $part => null ) + $valid, $passkey, WP_WebAuthn::encode( $challenge ), self::RP_ID, self::ORIGIN ) );
				$this->assertWPError( WP_WebAuthn::check_answer( array( $part => array( $valid[ $part ] ) ) + $valid, $passkey, WP_WebAuthn::encode( $challenge ), self::RP_ID, self::ORIGIN ) );
			}

			$stranger = new Passkey_Device( self::RP_ID, self::ORIGIN, $algorithm );
			$this->compare( $library, $stranger->get( WP_WebAuthn::encode( $challenge ), array( 'count' => 6 ) ), $passkey, $challenge, 'the key of someone else', $compared );
		}
		$this->assertGreaterThan( 1, $compared[1], 'Some were valid.' );
		$this->assertGreaterThan( 100, $compared[0], 'Many were not.' );
	}

	/**
	 * Ours may refuse more than the library, but only for the reasons that are listed here.
	 */
	private function compare( $library, array $answer, array $passkey, string $challenge, string $name, array &$compared ): void {
		$ours = self::get_result( WP_WebAuthn::check_answer( $answer, $passkey, WP_WebAuthn::encode( $challenge ), self::RP_ID, self::ORIGIN ) );
		$data = WP_WebAuthn::decode( $answer['authenticatorData'] );
		try {
			$theirs = $library->processGet( WP_WebAuthn::decode( $answer['clientDataJSON'] ), $data, WP_WebAuthn::decode( $answer['signature'] ), $passkey['key'], $challenge, $passkey['count'], true );
		} catch ( Throwable $error ) {
			$theirs = false;
		}

		$flags       = ord( $data[32] ?? "\0" );
		$is_stricter = 'https://example.org' !== ( json_decode( WP_WebAuthn::decode( $answer['clientDataJSON'] ), true )['origin'] ?? '' )
			|| (bool) ( $flags & WP_WebAuthn::BACKUP_ELIGIBLE ) !== $passkey['can_sync']
			|| ( $flags & WP_WebAuthn::BACKED_UP && ! ( $flags & WP_WebAuthn::BACKUP_ELIGIBLE ) )
			// The library takes a passkey that has counted, and then says 0.
			|| ( $passkey['count'] && "\0\0\0\0" === substr( $data, 33, 4 ) );
		if ( $theirs && $is_stricter ) {
			$this->assertNotTrue( $ours, $name );
		} else {
			$this->assertSame( $theirs, true === $ours, $name );
		}
		++$compared[ true === $ours ? 1 : 0 ];
	}

	/**
	 * @dataProvider data_wrong_new
	 */
	public function test_a_wrong_new_passkey( callable $change, string $code = 'passkey_wrong' ) {
		$device    = new Passkey_Device( self::RP_ID, self::ORIGIN );
		$challenge = WP_WebAuthn::encode( random_bytes( 32 ) );
		$this->assertIsArray( WP_WebAuthn::check_new( $device->create( $challenge ), $challenge, self::RP_ID, self::ORIGIN ) );
		$this->assertSame( $code, self::get_result( WP_WebAuthn::check_new( $change( $device, $challenge ), $challenge, self::RP_ID, self::ORIGIN ) ) );
	}

	public static function data_wrong_new(): array {
		return array(
			'nothing'                => array( static fn() => array() ),
			'the key of another'     => array( static fn( $device, $challenge ) => array( 'publicKey' => ( new Passkey_Device( self::RP_ID, self::ORIGIN ) )->create( $challenge )['publicKey'] ) + $device->create( $challenge ) ),
			'a key that is none'     => array( static fn( $device, $challenge ) => array( 'publicKey' => 'AAAA' ) + $device->create( $challenge ) ),
			'another algorithm'      => array( static fn( $device, $challenge ) => array( 'algorithm' => WP_WebAuthn::RS256 ) + $device->create( $challenge ) ),
			'the algorithm as text'  => array( static fn( $device, $challenge ) => array( 'algorithm' => '-7' ) + $device->create( $challenge ) ),
			'an answer'              => array( static fn( $device, $challenge ) => $device->get( $challenge ) + $device->create( $challenge ) ),
			'another domain'         => array( static fn( $device, $challenge ) => $device->create( $challenge, array( 'rp_id' => 'evil.example' ) ) ),
			'another page'           => array( static fn( $device, $challenge ) => $device->create( $challenge, array( 'origin' => 'https://evil.example' ) ) ),
			'another challenge'      => array( static fn( $device ) => $device->create( WP_WebAuthn::encode( random_bytes( 32 ) ) ) ),
			'nobody was there'       => array( static fn( $device, $challenge ) => $device->create( $challenge, array( 'flags' => 0x44 ) ) ),
			'nobody checked'         => array( static fn( $device, $challenge ) => $device->create( $challenge, array( 'flags' => 0x41 ) ), 'passkey_not_verified' ),
			'no passkey in it'       => array( static fn( $device, $challenge ) => $device->create( $challenge, array( 'flags' => 0x05 ) ) ),
			'an ID that is cut off'  => array( static fn( $device, $challenge ) => array( 'authenticatorData' => WP_WebAuthn::encode( substr( WP_WebAuthn::decode( $device->create( $challenge )['authenticatorData'] ), 0, 60 ) ) ) + $device->create( $challenge ) ),
			'an ID that is too long' => array( static fn( $device, $challenge ) => $device->create( $challenge, array( 'id' => random_bytes( 1024 ) ) ) ),
		);
	}
}
