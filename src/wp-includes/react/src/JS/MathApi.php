<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `Math` */
final class MathApi {
	public const METHODS = array(
		'abs'    => 1,
		'acos'   => 1,
		'acosh'  => 1,
		'asin'   => 1,
		'asinh'  => 1,
		'atan'   => 1,
		'atan2'  => 2,
		'atanh'  => 1,
		'cbrt'   => 1,
		'ceil'   => 1,
		'clz32'  => 1,
		'cos'    => 1,
		'cosh'   => 1,
		'exp'    => 1,
		'expm1'  => 1,
		'floor'  => 1,
		'fround' => 1,
		'hypot'  => 2,
		'imul'   => 2,
		'log'    => 1,
		'log10'  => 1,
		'log1p'  => 1,
		'log2'   => 1,
		'max'    => 2,
		'min'    => 2,
		'pow'    => 2,
		'random' => 0,
		'round'  => 1,
		'sign'   => 1,
		'sin'    => 1,
		'sinh'   => 1,
		'sqrt'   => 1,
		'tan'    => 1,
		'tanh'   => 1,
		'trunc'  => 1,
	);
	public const CONSTANTS = array(
		'E'       => M_E,
		'LN10'    => M_LN10,
		'LN2'     => M_LN2,
		'LOG10E'  => M_LOG10E,
		'LOG2E'   => M_LOG2E,
		'PI'      => M_PI,
		'SQRT1_2' => M_SQRT1_2,
		'SQRT2'   => M_SQRT2,
	);

	public static function abs( mixed $self, mixed $value = null ): int|float {
		return abs( Rt::num( $value ) );
	}

	public static function ceil( mixed $self, mixed $value = null ): int|float {
		return Rt::norm( ceil( Rt::num( $value ) ) );
	}

	public static function floor( mixed $self, mixed $value = null ): int|float {
		return is_int( $value ) ? $value : Rt::norm( floor( Rt::num( $value ) ) );
	}

	public static function round( mixed $self, mixed $value = null ): int|float {
		$value = Rt::num( $value );
		if ( is_int( $value ) ) {
			return $value;
		}
		$floor = floor( $value );
		return Rt::norm( $value - $floor >= 0.5 ? $floor + 1 : $floor );
	}

	public static function trunc( mixed $self, mixed $value = null ): int|float {
		$value = Rt::num( $value );
		return is_int( $value ) ? $value : Rt::norm( $value < 0 ? ceil( $value ) : floor( $value ) );
	}

	public static function sign( mixed $self, mixed $value = null ): int|float {
		$value = Rt::num( $value );
		return is_nan( (float) $value ) ? NAN : $value <=> 0;
	}

	/** @return list<int|float>|null `null` if one is not a number. */
	private static function numbers( array $values ): ?array {
		foreach ( $values as $index => $value ) {
			$values[ $index ] = is_int( $value ) ? $value : Rt::num( $value );
			if ( is_float( $values[ $index ] ) && is_nan( $values[ $index ] ) ) {
				return null;
			}
		}
		return $values;
	}

	public static function max( mixed $self, mixed ...$values ): int|float {
		if ( ! $values ) {
			return -INF;
		}
		$values = self::numbers( $values );
		return $values ? max( $values ) : NAN;
	}

	public static function min( mixed $self, mixed ...$values ): int|float {
		if ( ! $values ) {
			return INF;
		}
		$values = self::numbers( $values );
		return $values ? min( $values ) : NAN;
	}

	public static function hypot( mixed $self, mixed ...$values ): int|float {
		return Rt::norm( sqrt( array_sum( array_map( static fn ( mixed $value ): int|float => Rt::num( $value ) ** 2, $values ) ) ) );
	}

	public static function pow( mixed $self, mixed $base = null, mixed $exponent = null ): int|float {
		return Rt::pow( $base, $exponent );
	}

	public static function random( mixed $self ): float {
		return random_int( 0, 0x1FFFFFFFFFFFFF ) / 0x20000000000000;
	}

	public static function sqrt( mixed $self, mixed $value = null ): int|float {
		return Rt::norm( sqrt( Rt::num( $value ) ) );
	}

	public static function cbrt( mixed $self, mixed $value = null ): int|float {
		$value = Rt::num( $value );
		$root  = round( abs( $value ) ** ( 1 / 3 ) );
		$root  = $root ** 3 == abs( $value ) ? $root : abs( $value ) ** ( 1 / 3 );
		return Rt::norm( $value < 0 ? -$root : $root );
	}

	public static function atan2( mixed $self, mixed $y = null, mixed $x = null ): int|float {
		return Rt::norm( atan2( Rt::num( $y ), Rt::num( $x ) ) );
	}

	public static function log2( mixed $self, mixed $value = null ): int|float {
		$value = Rt::num( $value );
		$log   = log( $value, 2 );
		return is_finite( $log ) && 2 ** round( $log ) == $value ? Rt::norm( round( $log ) ) : $log;
	}

	public static function fround( mixed $self, mixed $value = null ): int|float {
		return Rt::norm( unpack( 'f', pack( 'f', Rt::num( $value ) ) )[1] );
	}

	public static function imul( mixed $self, mixed $a = null, mixed $b = null ): int {
		$a = Rt::i32( $a );
		$b = Rt::i32( $b );
		return Rt::i32( ( ( ( $a >> 16 ) * $b & 0xFFFF ) << 16 ) + ( $a & 0xFFFF ) * $b );
	}

	public static function clz32( mixed $self, mixed $value = null ): int {
		$value = Rt::i32( $value ) & 0xFFFFFFFF;
		return $value ? 32 - strlen( decbin( $value ) ) : 32;
	}

	/** The functions that PHP has under the same name. */
	public static function __callStatic( string $name, array $arguments ): int|float {
		return Rt::norm( $name( (float) Rt::num( $arguments[1] ?? null ) ) );
	}
}
