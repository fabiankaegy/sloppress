<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{BlobProto, Buffer, DataViewObj, Native, Obj, Promise, Rt, TypedArray};

use function chr, ord, str_starts_with;

/** `crypto`, with random numbers and hashes. For everything else there are the functions of PHP, from the module `wordpress`. */
final class Crypto {
	public const METHODS = array(
		'getRandomValues' => 1,
		'randomUUID'      => 0,
	);

	private const HASHES = array(
		'SHA-1'   => 'sha1',
		'SHA-256' => 'sha256',
		'SHA-384' => 'sha384',
		'SHA-512' => 'sha512',
	);

	public static function create(): Native {
		$subtle = new Native( self::class, array( 'digest' => 2 ), tag: 'SubtleCrypto', is_web: true );
		return new Native( self::class, self::METHODS, tag: 'Crypto', constants: array( 'subtle' => $subtle ), is_web: true );
	}

	public static function randomUUID(): string {
		$bytes    = random_bytes( 16 );
		$bytes[6] = chr( ord( $bytes[6] ) & 0x0F | 0x40 );
		$bytes[8] = chr( ord( $bytes[8] ) & 0x3F | 0x80 );
		return vsprintf( '%s%s-%s-%s-%s-%s%s%s', str_split( bin2hex( $bytes ), 4 ) );
	}

	public static function getRandomValues( mixed $self, mixed $array = null ): TypedArray {
		if ( ! $array instanceof TypedArray || str_starts_with( $array->type, 'Float' ) ) {
			Rt::fail( $array instanceof TypedArray || $array instanceof DataViewObj ? 'TypeMismatchError' : 'TypeError', 'getRandomValues() needs a typed array of integers' );
		}
		$size = $array->size();
		if ( $size > 65536 ) {
			Rt::fail( 'QuotaExceededError', 'This is more than the 65536 bytes that getRandomValues() returns' );
		}
		$array->write( 0, $size ? random_bytes( $size ) : '' );
		return $array;
	}

	public static function digest( mixed $self, mixed $algorithm = null, mixed $data = null ): Promise {
		return Promise::sync(
			static function () use ( $algorithm, $data ): Buffer {
				$name  = strtoupper( Rt::str( $algorithm instanceof Obj ? $algorithm->get( 'name' ) : $algorithm ) );
				$bytes = BlobProto::bytesOf( $data ) ?? Rt::fail( 'TypeError', 'digest() needs an ArrayBuffer or a view of one' );
				return new Buffer( hash( self::HASHES[ $name ] ?? Rt::fail( 'NotSupportedError', "Unrecognized algorithm name: $name" ), $bytes, true ) );
			}
		);
	}
}
