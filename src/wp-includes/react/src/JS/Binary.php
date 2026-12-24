<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function is_int, is_nan, max, min, sprintf, strlen;

/** How numbers become bytes. A type is the name of a typed array without "Array". The bytes are little-endian. */
final class Binary {
	/** @var array<string, int> The number of bytes. */
	public const SIZES = array(
		'Int8'         => 1,
		'Uint8'        => 1,
		'Uint8Clamped' => 1,
		'Int16'        => 2,
		'Uint16'       => 2,
		'Int32'        => 4,
		'Uint32'       => 4,
		'Float16'      => 2,
		'Float32'      => 4,
		'Float64'      => 8,
		'BigInt64'     => 8,
		'BigUint64'    => 8,
	);

	/** For `pack()` and `unpack()`. */
	private const CODES = array(
		'Int8'         => 'c',
		'Uint8'        => 'C',
		'Uint8Clamped' => 'C',
		'Int16'        => 'v',
		'Uint16'       => 'v',
		'Int32'        => 'V',
		'Uint32'       => 'V',
		'Float16'      => 'v',
		'Float32'      => 'g',
		'Float64'      => 'e',
		'BigInt64'     => 'P',
		'BigUint64'    => 'P',
	);

	public static function isBig( string $type ): bool {
		return 'B' === $type[0];
	}

	/** Converts a value to the kind of number that a type has. This can run code of the value. */
	public static function number( string $type, mixed $value ): int|float|BigInt {
		return self::isBig( $type ) ? BigInt::from( $value ) : Rt::num( $value );
	}

	public static function encode( string $type, int|float|BigInt $value ): string {
		return pack( self::CODES[ $type ], self::raw( $type, $value ) );
	}

	/** @param list<int|float|BigInt> $values */
	public static function encodeAll( string $type, array $values ): string {
		return $values ? pack( self::CODES[ $type ] . '*', ...array_map( static fn ( int|float|BigInt $value ): int|float => self::raw( $type, $value ), $values ) ) : '';
	}

	/** Reads the number at an offset. */
	public static function decode( string $type, string $bytes, int $offset = 0 ): int|float|BigInt {
		return self::value( $type, unpack( self::CODES[ $type ], $bytes, $offset )[1] );
	}

	/** @return list<int|float|BigInt> */
	public static function decodeAll( string $type, string $bytes ): array {
		$values = array_values( unpack( self::CODES[ $type ] . '*', $bytes ) );
		return match ( $type ) {
			'Int8', 'Uint8', 'Uint8Clamped', 'Uint16', 'Uint32' => $values,
			default => array_map( static fn ( int|float $value ): int|float|BigInt => self::value( $type, $value ), $values ),
		};
	}

	/** Returns what `pack()` needs for a value. */
	private static function raw( string $type, int|float|BigInt $value ): int|float {
		if ( $value instanceof BigInt ) {
			return strlen( $value->digits ) < 19 ? (int) $value->digits : (int) $value->wrap( 64, true )->digits;
		}
		return match ( $type ) {
			'Float32', 'Float64' => $value,
			'Float16' => self::toHalf( (float) $value ),
			'Uint8Clamped' => is_int( $value ) ? max( 0, min( 255, $value ) ) : ( is_nan( $value ) ? 0 : self::round( max( 0.0, min( 255.0, $value ) ) ) ),
			default => is_int( $value ) ? $value : Rt::i32( $value ),
		};
	}

	/** Returns the value for what `unpack()` read. */
	private static function value( string $type, int|float $raw ): int|float|BigInt {
		return match ( $type ) {
			'Int16' => ( $raw ^ 0x8000 ) - 0x8000,
			'Int32' => ( $raw ^ 0x80000000 ) - 0x80000000,
			'Float16' => self::fromHalf( $raw ),
			'Float32', 'Float64' => Rt::norm( $raw ),
			'BigInt64' => new BigInt( $raw ),
			'BigUint64' => new BigInt( sprintf( '%u', $raw ) ),
			default => $raw,
		};
	}

	/** Rounds to the closest whole number, and to the even one of two. */
	private static function round( float $value ): int {
		$whole = (int) floor( $value );
		$rest  = $value - $whole;
		return $rest > 0.5 || ( 0.5 === $rest && $whole & 1 ) ? $whole + 1 : $whole;
	}

	/** Returns the bits of a number with half precision, which `pack()` cannot do. */
	private static function toHalf( float $value ): int {
		if ( is_nan( $value ) ) {
			return 0x7E00;
		}
		$bits = unpack( 'P', pack( 'e', $value ) )[1];
		$sign = $bits < 0 ? 0x8000 : 0;
		$size = abs( $value );
		if ( $size >= 65520 ) {
			return $sign | 0x7C00;
		}
		// The numbers below 2 ** -14 all have the same distance.
		$exponent = max( -14, ( $bits >> 52 & 0x7FF ) - 1023 );
		$fraction = self::round( $size * 2.0 ** ( 10 - $exponent ) );
		return $sign | ( ( $exponent + 14 << 10 ) + $fraction );
	}

	private static function fromHalf( int $bits ): int|float {
		$sign     = $bits & 0x8000 ? -1.0 : 1.0;
		$exponent = $bits >> 10 & 31;
		$fraction = $bits & 0x3FF;
		return match ( $exponent ) {
			31 => $fraction ? NAN : $sign * INF,
			0 => Rt::norm( $sign * $fraction * 2.0 ** -24 ),
			default => Rt::norm( $sign * ( 1024 + $fraction ) * 2.0 ** ( $exponent - 25 ) ),
		};
	}

	/** `Math.f16round()` */
	public static function half( int|float $value ): int|float {
		return self::fromHalf( self::toHalf( (float) $value ) );
	}
}
