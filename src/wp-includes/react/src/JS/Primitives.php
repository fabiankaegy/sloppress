<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** The prototypes of functions, numbers, booleans, symbols, errors and regular expressions. */
final class Primitives {
	public const FUNCTION_METHODS = array(
		'apply'    => 2,
		'bind'     => 1,
		'call'     => 1,
		'toString' => 0,
	);
	public const NUMBER_METHODS   = array(
		'toExponential'  => 1,
		'toFixed'        => 1,
		'toLocaleString' => 0,
		'toPrecision'    => 1,
		'toString'       => 1,
		'valueOf'        => 0,
	);
	public const NUMBER_STATIC    = array(
		'isFinite'      => 1,
		'isInteger'     => 1,
		'isNaN'         => 1,
		'isSafeInteger' => 1,
		'parseFloat'    => 1,
		'parseInt'      => 2,
	);
	public const PLAIN_METHODS    = array(
		'toString' => 0,
		'valueOf'  => 0,
	);
	public const REGEXP_METHODS   = array(
		'exec'     => 1,
		'test'     => 1,
		'toString' => 0,
	);
	public const STRING_STATIC    = array(
		'fromCharCode'  => 1,
		'fromCodePoint' => 1,
		'raw'           => 1,
	);
	public const ARRAY_STATIC     = array(
		'from'      => 1,
		'fromAsync' => 1,
		'isArray'   => 1,
		'of'        => 0,
	);

	// `Function.prototype`

	public static function call( mixed $self, mixed $this_arg = null, mixed ...$arguments ): mixed {
		return Rt::call( $self, $this_arg, ...$arguments );
	}

	public static function apply( mixed $self, mixed $this_arg = null, mixed $arguments = null ): mixed {
		return Rt::call( $self, $this_arg, ...( null === $arguments || Nil::Null === $arguments ? array() : ArrayProto::slice( $arguments )->list ) );
	}

	public static function bind( mixed $self, mixed $this_arg = null, mixed ...$bound ): Func {
		$function = new Func(
			static fn ( mixed $_, mixed ...$arguments ): mixed => Rt::call( $self, $this_arg, ...$bound, ...$arguments ),
			'bound ' . ( $self instanceof Func ? $self->name : '' ),
			max( 0, ( $self instanceof Func ? $self->length : 0 ) - count( $bound ) ),
			static fn ( Obj $target, mixed ...$arguments ): mixed => Rt::construct( $self, array( ...$bound, ...$arguments ) )
		);
		return $function;
	}

	// Everything with a `toString()` and a `valueOf()`.

	public static function toString( mixed $self, mixed $radix = null ): string {
		if ( $self instanceof Boxed ) {
			$self = $self->value;
		}
		if ( $self instanceof Func ) {
			return $self->is_class ? "class $self->name { }" : "function $self->name() { [native code] }";
		}
		if ( $self instanceof RegExp ) {
			return '/' . ( '' === $self->source ? '(?:)' : $self->source ) . '/' . $self->flags;
		}
		if ( $self instanceof Obj ) {
			// An error.
			$name    = Rt::str( $self->get( 'name' ) ?? 'Error' );
			$message = Rt::str( $self->get( 'message' ) ?? '' );
			return '' === $message ? $name : ( '' === $name ? $message : "$name: $message" );
		}
		$radix = Rt::int( $radix, 10 );
		if ( 10 === $radix || ! ( is_int( $self ) || is_float( $self ) ) || ! is_finite( $self ) ) {
			return Rt::display( $self );
		}
		if ( $radix < 2 || $radix > 36 ) {
			Rt::fail( 'RangeError', 'toString() radix must be between 2 and 36' );
		}
		return self::inRadix( $self, $radix );
	}

	private static function inRadix( int|float $value, int $radix ): string {
		$sign     = $value < 0 ? '-' : '';
		$value    = abs( $value );
		$whole    = floor( $value );
		$fraction = $value - $whole;
		$digits   = '';
		do {
			$digit  = (int) fmod( $whole, $radix );
			$digits = '0123456789abcdefghijklmnopqrstuvwxyz'[ $digit ] . $digits;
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
			$digits   .= '0123456789abcdefghijklmnopqrstuvwxyz'[ $digit ];
			$fraction -= $digit;
			if ( $fraction > 0.5 || ( 0.5 === $fraction && $digit & 1 ) ) {
				if ( $fraction + $delta > 1 ) {
					// Round up, and carry.
					$position = strlen( $digits ) - 1;
					while ( true ) {
						if ( '.' === $digits[ $position ] ) {
							return $sign . self::inRadix( floor( $value ) + 1, $radix );
						}
						$digit = (int) base_convert( $digits[ $position ], 36, 10 ) + 1;
						if ( $digit < $radix ) {
							return $sign . substr( $digits, 0, $position ) . '0123456789abcdefghijklmnopqrstuvwxyz'[ $digit ];
						}
						--$position;
					}
				}
			}
		} while ( $fraction >= $delta );
		return $sign . $digits;
	}

	private static function nextUp( float $value ): float {
		return unpack( 'E', pack( 'J', unpack( 'J', pack( 'E', $value ) )[1] + 1 ) )[1];
	}

	public static function valueOf( mixed $self ): mixed {
		return $self instanceof Boxed ? $self->value : $self;
	}

	// `Number`

	private static function number( mixed $self ): int|float {
		return Rt::num( $self instanceof Boxed ? $self->value : $self );
	}

	public static function toFixed( mixed $self, mixed $digits = null ): string {
		$value  = self::number( $self );
		$digits = Rt::int( $digits );
		if ( $digits < 0 || $digits > 100 ) {
			Rt::fail( 'RangeError', 'toFixed() digits argument must be between 0 and 100' );
		}
		if ( ! is_finite( $value ) || abs( $value ) >= 1e21 ) {
			return Rt::str( $value );
		}
		// Rounds the exact value of the number, and half away from zero.
		$exact = sprintf( '%.' . min( 53, $digits + 30 ) . 'F', abs( $value ) );
		[ $whole, $fraction ] = explode( '.', $exact );
		$text                 = $whole . substr( str_pad( $fraction, $digits + 1, '0' ), 0, $digits );
		if ( ( $fraction[ $digits ] ?? '0' ) >= '5' ) {
			for ( $index = strlen( $text ) - 1; $index >= 0 && '9' === $text[ $index ]; $index-- ) {
				$text[ $index ] = '0';
			}
			if ( $index < 0 ) {
				$text = '1' . $text;
			} else {
				$text[ $index ] = (string) ( (int) $text[ $index ] + 1 );
			}
		}
		$text = $digits ? substr( $text, 0, -$digits ) . '.' . substr( $text, -$digits ) : $text;
		return ( $value < 0 && trim( $text, '0.' ) !== '' || $value < 0 ? '-' : '' ) . $text;
	}

	public static function toExponential( mixed $self, mixed $digits = null ): string {
		$value = self::number( $self );
		if ( ! is_finite( $value ) ) {
			return Rt::str( $value );
		}
		if ( null === $digits ) {
			for ( $digits = 0; $digits < 17 && (float) sprintf( "%.{$digits}e", $value ) !== (float) $value; $digits++ );
		}
		return sprintf( '%.' . Rt::int( $digits ) . 'e', $value );
	}

	public static function toPrecision( mixed $self, mixed $precision = null ): string {
		$value = self::number( $self );
		if ( null === $precision || ! is_finite( $value ) ) {
			return Rt::str( $value );
		}
		$precision = Rt::int( $precision );
		$text      = sprintf( '%.' . ( $precision - 1 ) . 'e', $value );
		$exponent  = (int) substr( $text, strpos( $text, 'e' ) + 1 );
		return $exponent < -6 || $exponent >= $precision ? $text : sprintf( '%.' . max( 0, $precision - 1 - $exponent ) . 'F', (float) $text );
	}

	public static function toLocaleString( mixed $self, mixed $locales = null, mixed $options = null ): string {
		return Intl::formatNumber( self::number( $self ), $locales, $options );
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
		return preg_match( '/^[+-]?(?:Infinity|(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?)/i', Str::trim( Rt::str( $value ) ), $match )
			? ( str_ends_with( $match[0], 'Infinity' ) ? ( '-' === $match[0][0] ? -INF : INF ) : ( stripos( $match[0], 'inf' ) ? NAN : Rt::norm( (float) $match[0] ) ) )
			: NAN;
	}

	public static function parseInt( mixed $self, mixed $value = null, mixed $radix = null ): int|float {
		if ( is_int( $value ) && null === $radix ) {
			return $value;
		}
		$text  = Str::trim( Rt::str( $value ) );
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
		$count = strspn( strtolower( $text ), substr( '0123456789abcdefghijklmnopqrstuvwxyz', 0, $radix ) );
		if ( 0 === $count ) {
			return NAN;
		}
		$result = 0;
		foreach ( str_split( strtolower( substr( $text, 0, $count ) ) ) as $digit ) {
			$result = $result * $radix + strpos( '0123456789abcdefghijklmnopqrstuvwxyz', $digit );
		}
		return 0 === $result && -1 === $sign ? -0.0 : Rt::norm( $sign * $result );
	}

	// `RegExp.prototype`

	public static function exec( RegExp $self, mixed $subject = null ): Arr|Nil {
		return $self->exec( Rt::str( $subject ) );
	}

	public static function test( RegExp $self, mixed $subject = null ): bool {
		return $self->global || $self->sticky ? Nil::Null !== $self->exec( Rt::str( $subject ) ) : null !== $self->find( Rt::str( $subject ) );
	}

	// `String`

	public static function fromCharCode( mixed $self, mixed ...$units ): string {
		return Str::fromUtf16( pack( 'n*', ...array_map( static fn ( mixed $unit ): int => Rt::i32( $unit ) & 0xFFFF, $units ) ) );
	}

	public static function fromCodePoint( mixed $self, mixed ...$points ): string {
		return implode( '', array_map( static fn ( mixed $point ): string => $point > 0xFFFF ? mb_chr( $point, 'UTF-8' ) : Str::fromUnit( Rt::int( $point ) ), $points ) );
	}

	public static function raw( mixed $self, mixed $template = null, mixed ...$values ): string {
		$result = '';
		foreach ( Rt::list( Rt::get( $template, 'raw' ) ) as $index => $part ) {
			$result .= ( $index ? Rt::str( $values[ $index - 1 ] ?? '' ) : '' ) . Rt::str( $part );
		}
		return $result;
	}

	// `Array`

	public static function from( mixed $self, mixed $source = null, mixed $callback = null, mixed $this_arg = null ): Arr {
		if ( null === $source || Nil::Null === $source ) {
			Rt::fail( 'TypeError', Rt::str( $source ) . ' is not iterable' );
		}
		$iterable = ! $source instanceof Obj || null !== $source->get( Sym::wellKnown( 'iterator' )->key );
		$array    = new Arr( $iterable && ( is_string( $source ) || $source instanceof Obj ) ? Rt::list( $source ) : ( $source instanceof Obj ? ArrayProto::slice( $source )->list : array() ) );
		return null === $callback ? $array : ArrayProto::map( $array, $callback, $this_arg );
	}

	public static function fromAsync( mixed $self, mixed $source = null, mixed $callback = null ): Promise {
		return Promise::async(
			static function () use ( $source, $callback ): Arr {
				$list = iterator_to_array( AsyncGen::iterate( $source ), false );
				return null === $callback ? new Arr( $list ) : new Arr( array_map( static fn ( mixed $value, int $index ): mixed => Promise::await( Rt::call( $callback, null, $value, $index ) ), $list, array_keys( $list ) ) );
			}
		);
	}

	public static function isArray( mixed $self, mixed $value = null ): bool {
		return $value instanceof Arr || ( $value instanceof Proxy && $value->target instanceof Arr );
	}

	public static function of( mixed $self, mixed ...$values ): Arr {
		return new Arr( $values );
	}
}
