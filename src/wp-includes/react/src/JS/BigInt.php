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

	/** Converts a value like the operators of `BigInt` do, which do not accept numbers. */
	public static function from( mixed $value ): self {
		$value = Rt::primitive( $value, 'number' );
		if ( $value instanceof self ) {
			return $value;
		}
		if ( is_bool( $value ) ) {
			return new self( (int) $value );
		}
		if ( ! is_string( $value ) ) {
			Rt::fail( 'TypeError', 'Cannot convert ' . Rt::display( $value ) . ' to a BigInt' );
		}
		return self::parse( $value ) ?? Rt::fail( 'SyntaxError', "Cannot convert $value to a BigInt" );
	}

	public static function parse( string $text ): ?self {
		$text = Str::trim( $text );
		if ( preg_match( '/^[+-]?\d+$/D', $text ) ) {
			return new self( ltrim( $text, '+' ) );
		}
		if ( preg_match( '/^0(?:x[\da-f]+|o[0-7]+|b[01]+)$/iD', $text ) ) {
			self::demand();
			$base = array(
				'x' => 16,
				'o' => 8,
				'b' => 2,
			);
			return new self( gmp_strval( gmp_init( substr( $text, 2 ), $base[ strtolower( $text[1] ) ] ) ) );
		}
		return '' === $text ? new self( 0 ) : null;
	}

	private static function demand(): void {
		if ( ! function_exists( 'gmp_init' ) ) {
			Rt::fail( 'RangeError', 'BigInt arithmetic needs the GMP extension of PHP' );
		}
	}

	public function gmp(): \GMP {
		self::demand();
		return gmp_init( $this->digits );
	}

	public function toNumber(): int|float {
		return Rt::norm( (float) $this->digits );
	}

	/** Keeps only some of the bits. */
	public function wrap( int $bits, bool $signed ): self {
		if ( 0 === $bits ) {
			return new self( 0 );
		}
		if ( $bits > 64 && 4 * strlen( $this->digits ) < $bits && ( $signed || '-' !== $this->digits[0] ) ) {
			return $this;
		}
		if ( $bits > 0x3FFFFFFF ) {
			Rt::fail( 'RangeError', 'Maximum BigInt size exceeded' );
		}
		$size  = gmp_pow( 2, $bits );
		$value = gmp_mod( $this->gmp(), $size );
		if ( $signed && gmp_cmp( $value, gmp_pow( 2, $bits - 1 ) ) >= 0 ) {
			$value = gmp_sub( $value, $size );
		}
		return new self( gmp_strval( $value ) );
	}

	public static function operate( string $operator, mixed $a, mixed $b ): self|bool {
		if ( ! $a instanceof self || ! $b instanceof self ) {
			Rt::fail( 'TypeError', 'Cannot mix BigInt and other types, use explicit conversions' );
		}
		$x = $a->gmp();
		$y = $b->gmp();
		if ( '>>>' === $operator ) {
			Rt::fail( 'TypeError', 'BigInts have no unsigned right shift, use >> instead' );
		}
		if ( '**' === $operator && gmp_sign( $y ) < 0 ) {
			Rt::fail( 'RangeError', 'Exponent must be non-negative' );
		}
		if ( ( '<<' === $operator || '>>' === $operator ) && gmp_sign( $y ) < 0 ) {
			$operator = '<<' === $operator ? '>>' : '<<';
			$y        = gmp_neg( $y );
		}
		if ( ( '**' === $operator || '<<' === $operator ) && gmp_cmp( $y, 0x3FFFFFFF ) > 0 && ( '**' !== $operator || gmp_cmp( gmp_abs( $x ), 1 ) > 0 ) && gmp_sign( $x ) ) {
			Rt::fail( 'RangeError', 'Maximum BigInt size exceeded' );
		}
		$bits = (int) gmp_strval( $y );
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
					'**' => gmp_cmp( gmp_abs( $x ), 1 ) > 0 ? gmp_pow( $x, $bits ) : ( 0 === $bits || gmp_testbit( $y, 0 ) ? ( 0 === $bits ? gmp_init( 1 ) : $x ) : gmp_abs( $x ) ),
					'&'  => gmp_and( $x, $y ),
					'|'  => gmp_or( $x, $y ),
					'^'  => gmp_xor( $x, $y ),
					'<<' => gmp_sign( $x ) ? gmp_mul( $x, gmp_pow( 2, $bits ) ) : $x,
					'>>' => gmp_div_q( $x, gmp_pow( 2, min( $bits, 4 * strlen( $a->digits ) + 1 ) ), GMP_ROUND_MINUSINF ),
				}
			)
		);
	}

	/** Compares with another number, or returns `null` when that is not one. */
	public static function compare( self $a, int|float|self $b ): ?int {
		if ( is_int( $b ) ) {
			$b = new self( $b );
		}
		if ( is_float( $b ) ) {
			if ( is_nan( $b ) ) {
				return null;
			}
			if ( is_infinite( $b ) ) {
				return $b > 0 ? -1 : 1;
			}
			$whole = floor( $b );
			$order = self::compare( $a, new self( sprintf( '%.0F', $whole ) ) );
			return 0 === $order && $b > $whole ? -1 : $order;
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
