<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use WordPress\React\JS\Intl\NumberFormatProto;

use function abs, base_convert, is_float, is_int, is_nan, max, min, preg_match, sprintf, str_ends_with, str_replace, strlen, strpos, strtr, substr;

/** `Number` */
final class NumberProto extends Builtin {
	public const LENGTH         = 1;
	public const METHODS        = array(
		'toExponential'  => 1,
		'toFixed'        => 1,
		'toLocaleString' => 0,
		'toPrecision'    => 1,
		'toString'       => 1,
		'valueOf'        => 0,
	);
	public const STATIC_METHODS = array(
		'isFinite'      => 1,
		'isInteger'     => 1,
		'isNaN'         => 1,
		'isSafeInteger' => 1,
	);
	public const CONSTANTS      = array(
		'MAX_SAFE_INTEGER'  => 9007199254740991,
		'MIN_SAFE_INTEGER'  => -9007199254740991,
		'MAX_VALUE'         => PHP_FLOAT_MAX,
		'MIN_VALUE'         => 4.9E-324,
		'EPSILON'           => PHP_FLOAT_EPSILON,
		'POSITIVE_INFINITY' => INF,
		'NEGATIVE_INFINITY' => -INF,
		'NaN'               => NAN,
	);

	private const DIGITS = '0123456789abcdefghijklmnopqrstuvwxyz';

	public static function make( Obj $target, mixed ...$value ): Boxed {
		$number = self::convert( null, ...$value );
		return new Boxed( $number, Rt::targetPrototype( $target, 'Number' ) );
	}

	public static function convert( mixed $self, mixed ...$value ): int|float {
		if ( ! $value ) {
			return 0;
		}
		$number = Rt::numeric( $value[0] );
		return $number instanceof BigInt ? $number->toNumber() : $number;
	}

	public static function setUpConstructor( Func $function ): void {
		// The global functions are the same ones.
		foreach ( array( 'parseFloat', 'parseInt' ) as $name ) {
			$function->define( $name, Realm::intrinsic( $name ), Obj::NOT_ENUMERABLE );
		}
	}

	private static function self( mixed $self ): int|float {
		if ( $self instanceof Boxed ) {
			$self = $self->value;
		}
		if ( Realm::$number === $self ) {
			return 0;
		}
		return is_int( $self ) || is_float( $self ) ? $self : Rt::fail( 'TypeError', 'Number.prototype method called on something that is not a number' );
	}

	public static function valueOf( mixed $self ): int|float {
		return self::self( $self );
	}

	public static function toString( mixed $self, mixed $radix = null ): string {
		$value = self::self( $self );
		$radix = Rt::int( $radix, 10 );
		if ( $radix < 2 || $radix > 36 ) {
			Rt::fail( 'RangeError', 'toString() radix must be between 2 and 36' );
		}
		return 10 === $radix || ! is_finite( $value ) ? Rt::str( $value ) : self::inRadix( $value, $radix );
	}

	private static function inRadix( int|float $value, int $radix ): string {
		$sign  = $value < 0 ? '-' : '';
		$value = abs( $value );
		if ( is_int( $value ) && $value < 2 ** 53 ) {
			return $sign . base_convert( (string) $value, 10, $radix );
		}
		$whole    = floor( $value );
		$fraction = $value - $whole;
		$digits   = '';
		do {
			$digit  = (int) fmod( $whole, $radix );
			$digits = self::DIGITS[ $digit ] . $digits;
			$whole  = floor( $whole / $radix );
		} while ( $whole > 0 );
		if ( $fraction <= 0 ) {
			return $sign . $digits;
		}
		// As many digits as are needed to tell the number from its neighbors, like V8.
		$delta   = max( 0.5 * ( self::nextUp( $value ) - $value ), 4.9E-324 );
		$digits .= '.';
		do {
			$fraction *= $radix;
			$delta    *= $radix;
			$digit     = (int) $fraction;
			$digits   .= self::DIGITS[ $digit ];
			$fraction -= $digit;
			if ( ( $fraction > 0.5 || ( 0.5 === $fraction && $digit & 1 ) ) && $fraction + $delta > 1 ) {
				// Round up, and carry.
				$position = strlen( $digits ) - 1;
				while ( true ) {
					if ( '.' === $digits[ $position ] ) {
						return $sign . self::inRadix( floor( $value ) + 1, $radix );
					}
					$digit = (int) base_convert( $digits[ $position ], 36, 10 ) + 1;
					if ( $digit < $radix ) {
						return $sign . substr( $digits, 0, $position ) . self::DIGITS[ $digit ];
					}
					--$position;
				}
			}
		} while ( $fraction >= $delta );
		return $sign . $digits;
	}

	private static function nextUp( float $value ): float {
		return unpack( 'E', pack( 'J', unpack( 'J', pack( 'E', $value ) )[1] + 1 ) )[1];
	}

	/**
	 * Rounds the exact value of a positive number to some digits, and half away from zero.
	 *
	 * @return array{0: string, 1: int} The digits, and the power of ten of the first one.
	 */
	private static function digits( float $value, int $count ): array {
		if ( 0.0 === $value ) {
			return array( str_repeat( '0', $count ), 0 );
		}
		if ( $count > 40 ) {
			// PHP writes at most 53 digits. A number is a whole number times a power of two.
			$bits     = unpack( 'J', pack( 'E', $value ) )[1];
			$power    = max( 1, $bits >> 52 & 0x7FF ) - 1075;
			$mantissa = ( $bits & 0xFFFFFFFFFFFFF ) | ( $bits >> 52 & 0x7FF ? 0x10000000000000 : 0 );
			$text     = BigInt::calculate( '*', (string) $mantissa, BigInt::calculate( '**', $power < 0 ? '5' : '2', (string) abs( $power ) ) );
			$exponent = strlen( $text ) - 1 + min( 0, $power );
		} else {
			$exact    = sprintf( '%.53e', $value );
			$exponent = (int) substr( $exact, strpos( $exact, 'e' ) + 1 );
			$text     = str_replace( '.', '', substr( $exact, 0, strpos( $exact, 'e' ) ) );
		}
		$text   = str_pad( $text, $count + 1, '0' );
		$digits = substr( $text, 0, $count );
		if ( $text[ $count ] >= '5' ) {
			for ( $index = $count - 1; $index >= 0 && '9' === $digits[ $index ]; $index-- ) {
				$digits[ $index ] = '0';
			}
			if ( $index < 0 ) {
				$digits = '1' . substr( $digits, 0, -1 );
				++$exponent;
			} else {
				$digits[ $index ] = (string) ( (int) $digits[ $index ] + 1 );
			}
		}
		return array( $digits, $exponent );
	}

	public static function toFixed( mixed $self, mixed $digits = null ): string {
		$value  = self::self( $self );
		$digits = Rt::int( $digits );
		if ( $digits < 0 || $digits > 100 ) {
			Rt::fail( 'RangeError', 'toFixed() digits argument must be between 0 and 100' );
		}
		if ( ! is_finite( $value ) || abs( $value ) >= 1e21 ) {
			return Rt::str( $value );
		}
		$number = (float) abs( $value );
		$sign   = $value < 0 ? '-' : '';
		// PHP rounds in the same way, except for numbers that are exactly in the middle.
		if ( $digits < 20 && ! str_ends_with( sprintf( '%.' . ( $digits + 1 ) . 'F', $number ), '5' ) ) {
			return $sign . sprintf( "%.{$digits}F", $number );
		}
		$text = '';
		if ( $number > 0 ) {
			// The number of digits before the point decides how many there are in total.
			$exponent = (int) floor( log10( $number ) );
			foreach ( array( $exponent + 1, $exponent, $exponent - 1 ) as $power ) {
				if ( $number >= 10 ** $power ) {
					break;
				}
			}
			$count = $power + 1 + $digits;
			if ( $count >= 0 ) {
				[ $text, $first ] = self::digits( $number, max( 1, $count ) );
				if ( 0 === $count ) {
					$text = $number * 10 ** $digits >= 0.5 ? '1' : '';
				} elseif ( $first > $power ) {
					$text .= '0';
				}
			}
		}
		$text = str_pad( $text, $digits + 1, '0', STR_PAD_LEFT );
		return $sign . ( $digits ? substr( $text, 0, -$digits ) . '.' . substr( $text, -$digits ) : $text );
	}

	public static function toExponential( mixed $self, mixed $digits = null ): string {
		$value = self::self( $self );
		$count = Rt::int( $digits );
		if ( ! is_finite( $value ) ) {
			return Rt::str( $value );
		}
		if ( $count < 0 || $count > 100 ) {
			Rt::fail( 'RangeError', 'toExponential() argument must be between 0 and 100' );
		}
		$number = (float) abs( $value );
		if ( null === $digits ) {
			for ( $count = 0; $count < 17 && (float) sprintf( "%.{$count}e", $number ) !== $number; $count++ );
		}
		return ( $value < 0 ? '-' : '' ) . self::exponential( ...self::digits( $number, $count + 1 ) );
	}

	private static function exponential( string $digits, int $exponent ): string {
		return $digits[0] . ( strlen( $digits ) > 1 ? '.' . substr( $digits, 1 ) : '' ) . 'e' . ( $exponent < 0 ? '-' : '+' ) . abs( $exponent );
	}

	public static function toPrecision( mixed $self, mixed $precision = null ): string {
		$value = self::self( $self );
		if ( null === $precision ) {
			return Rt::str( $value );
		}
		$count = Rt::int( $precision );
		if ( ! is_finite( $value ) ) {
			return Rt::str( $value );
		}
		if ( $count < 1 || $count > 100 ) {
			Rt::fail( 'RangeError', 'toPrecision() argument must be between 1 and 100' );
		}
		[ $digits, $exponent ] = self::digits( (float) abs( $value ), $count );

		return ( $value < 0 ? '-' : '' ) . match ( true ) {
			$exponent < -6 || $exponent >= $count => self::exponential( $digits, $exponent ),
			$exponent === $count - 1 => $digits,
			$exponent >= 0 => substr( $digits, 0, $exponent + 1 ) . '.' . substr( $digits, $exponent + 1 ),
			default => '0.' . str_repeat( '0', -$exponent - 1 ) . $digits,
		};
	}

	public static function toLocaleString( mixed $self, mixed $locales = null, mixed $options = null ): string {
		return NumberFormatProto::toText( self::self( $self ), $locales, $options );
	}

	public static function isFinite( mixed $self, mixed $value = null ): bool {
		return is_int( $value ) || ( is_float( $value ) && is_finite( $value ) );
	}

	public static function isInteger( mixed $self, mixed $value = null ): bool {
		return is_int( $value ) || ( is_float( $value ) && is_finite( $value ) && floor( $value ) === $value );
	}

	public static function isSafeInteger( mixed $self, mixed $value = null ): bool {
		return self::isInteger( null, $value ) && abs( $value ) <= 9007199254740991;
	}

	public static function isNaN( mixed $self, mixed $value = null ): bool {
		return is_float( $value ) && is_nan( $value );
	}

	public static function parseFloat( mixed $self, mixed $value = null ): int|float {
		if ( is_int( $value ) ) {
			return $value;
		}
		if ( ! preg_match( '/^([+-]?)(?:(Infinity)|(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?)/', strtr( Str::trim( Rt::str( $value ) ), 'E', 'e' ), $match ) ) {
			return NAN;
		}
		return isset( $match[2] ) ? ( '-' === $match[1] ? -INF : INF ) : Rt::norm( (float) $match[0] );
	}

	public static function parseInt( mixed $self, mixed $value = null, mixed $radix = null ): int|float {
		if ( is_int( $value ) && null === $radix ) {
			return $value;
		}
		$text  = Str::trim( Rt::str( $value ), 'start' );
		$sign  = 1;
		$radix = Rt::i32( $radix ?? 0 );
		if ( '' !== $text && ( '-' === $text[0] || '+' === $text[0] ) ) {
			$sign = '-' === $text[0] ? -1 : 1;
			$text = substr( $text, 1 );
		}
		if ( ( 0 === $radix || 16 === $radix ) && 0 === stripos( $text, '0x' ) ) {
			$radix = 16;
			$text  = substr( $text, 2 );
		}
		$radix = 0 === $radix ? 10 : $radix;
		if ( $radix < 2 || $radix > 36 ) {
			return NAN;
		}
		$count = strspn( strtolower( $text ), substr( self::DIGITS, 0, $radix ) );
		if ( 0 === $count ) {
			return NAN;
		}
		$text   = strtolower( substr( $text, 0, $count ) );
		$result = 0;
		if ( 10 === $radix ) {
			$result = Rt::norm( (float) $text );
		} else {
			foreach ( str_split( $text ) as $digit ) {
				$result = $result * $radix + strpos( self::DIGITS, $digit );
			}
		}
		return 0 === $result && -1 === $sign ? -0.0 : Rt::norm( $sign * $result );
	}
}
