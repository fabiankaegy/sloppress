<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `BigInt` */
final class BigIntProto extends Builtin {
	public const LENGTH         = 1;
	public const METHODS        = array(
		'toLocaleString' => 0,
		'toString'       => 0,
		'valueOf'        => 0,
	);
	public const STATIC_METHODS = array(
		'asIntN'  => 2,
		'asUintN' => 2,
	);
	public const TAG            = 'BigInt';

	public static function convert( mixed $self, mixed $value = null ): BigInt {
		$value = Rt::primitive( $value, 'number' );
		if ( is_int( $value ) || is_float( $value ) ) {
			return NumberProto::isInteger( null, $value )
				? new BigInt( is_int( $value ) ? $value : sprintf( '%.0F', $value ) )
				: Rt::fail( 'RangeError', 'The number ' . Rt::str( $value ) . ' cannot be converted to a BigInt because it is not an integer' );
		}
		return BigInt::from( $value );
	}

	public static function valueOf( mixed $self ): BigInt {
		$value = $self instanceof Boxed ? $self->value : $self;
		return $value instanceof BigInt ? $value : Rt::fail( 'TypeError', 'BigInt.prototype method called on something that is not a BigInt' );
	}

	public static function toString( mixed $self, mixed $radix = null ): string {
		$value = self::valueOf( $self );
		$radix = Rt::int( $radix, 10 );
		if ( $radix < 2 || $radix > 36 ) {
			Rt::fail( 'RangeError', 'toString() radix must be between 2 and 36' );
		}
		return 10 === $radix ? $value->digits : gmp_strval( $value->gmp(), $radix );
	}

	public static function toLocaleString( mixed $self, mixed $locales = null, mixed $options = null ): string {
		$digits = self::valueOf( $self )->digits;
		return Intl::formatNumber( is_int( $digits + 0 ) ? (int) $digits : (float) $digits, $locales, $options );
	}

	public static function asIntN( mixed $self, mixed $bits = null, mixed $value = null ): BigInt {
		$bits  = Rt::index( $bits );
		$value = BigInt::from( $value );
		return $value->wrap( $bits, true );
	}

	public static function asUintN( mixed $self, mixed $bits = null, mixed $value = null ): BigInt {
		$bits  = Rt::index( $bits );
		$value = BigInt::from( $value );
		return $value->wrap( $bits, false );
	}
}
