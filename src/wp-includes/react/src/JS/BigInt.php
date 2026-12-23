<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** A `BigInt`. Arithmetic needs the GMP extension. */
final class BigInt {
	public readonly string $digits;

	public function __construct( string|int $value ) {
		$value        = (string) $value;
		$negative     = str_starts_with( $value, '-' );
		$digits       = ltrim( $negative ? substr( $value, 1 ) : $value, '0' );
		$this->digits = '' === $digits ? '0' : ( $negative ? '-' : '' ) . $digits;
	}

	public static function operate( string $operator, mixed $a, mixed $b ): self|bool {
		if ( ! $a instanceof self || ! $b instanceof self ) {
			Rt::fail( 'TypeError', 'Cannot mix BigInt and other types, use explicit conversions' );
		}
		if ( ! function_exists( 'gmp_init' ) ) {
			Rt::fail( 'RangeError', 'BigInt arithmetic needs the GMP extension of PHP' );
		}
		$x = gmp_init( $a->digits );
		$y = gmp_init( $b->digits );
		if ( ( '/' === $operator || '%' === $operator ) && 0 === gmp_sign( $y ) ) {
			Rt::fail( 'RangeError', 'Division by zero' );
		}
		return new self(
			gmp_strval(
				match ( $operator ) {
					'+'  => gmp_add( $x, $y ),
					'-'  => gmp_sub( $x, $y ),
					'*'  => gmp_mul( $x, $y ),
					'/'  => gmp_div_q( $x, $y ),
					'%'  => gmp_div_r( $x, $y ),
					'**' => gmp_pow( $x, (int) $b->digits ),
					'&'  => gmp_and( $x, $y ),
					'|'  => gmp_or( $x, $y ),
					'^'  => gmp_xor( $x, $y ),
					'<<' => gmp_mul( $x, gmp_pow( 2, (int) $b->digits ) ),
					'>>' => gmp_div_q( $x, gmp_pow( 2, (int) $b->digits ), GMP_ROUND_MINUSINF ),
				}
			)
		);
	}

	public static function compare( self $a, mixed $b ): int {
		if ( ! $b instanceof self ) {
			return (float) $a->digits <=> $b;
		}
		$negative = '-' === $a->digits[0];
		if ( $negative !== ( '-' === $b->digits[0] ) ) {
			return $negative ? -1 : 1;
		}
		$order = strlen( $a->digits ) <=> strlen( $b->digits );
		$order = $order ? $order : strcmp( $a->digits, $b->digits ) <=> 0;
		return $negative ? -$order : $order;
	}
}
