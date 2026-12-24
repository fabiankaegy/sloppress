<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function is_bool, is_float, is_int, is_nan, is_string, min, preg_match, sprintf, str_starts_with, strlen, substr;

/** A `BigInt`. It is text, because PHP has no numbers of any size. */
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
			$size = array(
				'x' => 4,
				'o' => 3,
				'b' => 1,
			)[ strtolower( $text[1] ) ];
			$bits = '';
			foreach ( str_split( substr( $text, 2 ) ) as $digit ) {
				$bits .= str_pad( decbin( (int) hexdec( $digit ) ), $size, '0', STR_PAD_LEFT );
			}
			return new self( function_exists( 'gmp_init' ) ? gmp_strval( gmp_init( $bits, 2 ) ) : BigMath::from_bits( $bits ) );
		}
		return '' === $text ? new self( 0 ) : null;
	}

	public function in_radix( int $radix ): string {
		if ( 10 === $radix ) {
			return $this->digits;
		}
		return function_exists( 'gmp_init' ) ? gmp_strval( gmp_init( $this->digits ), $radix ) : BigMath::in_radix( $this->digits, $radix );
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
		$size  = self::calculate( '<<', '1', (string) $bits );
		$value = new self( self::calculate( '&', $this->digits, self::calculate( '-', $size, '1' ) ) );
		if ( $signed && self::compare( $value, new self( self::calculate( '<<', '1', (string) ( $bits - 1 ) ) ) ) >= 0 ) {
			return new self( self::calculate( '-', $value->digits, $size ) );
		}
		return $value;
	}

	public static function operate( string $operator, mixed $a, mixed $b ): self|bool {
		if ( ! $a instanceof self || ! $b instanceof self ) {
			Rt::fail( 'TypeError', 'Cannot mix BigInt and other types, use explicit conversions' );
		}
		$x = $a->digits;
		$y = $b->digits;
		switch ( $operator ) {
			case '>>>':
				Rt::fail( 'TypeError', 'BigInts have no unsigned right shift, use >> instead' );
				// It throws.
			case '/':
			case '%':
				if ( '0' === $y ) {
					Rt::fail( 'RangeError', 'Division by zero' );
				}
				break;
			case '**':
				if ( '-' === $y[0] ) {
					Rt::fail( 'RangeError', 'Exponent must be non-negative' );
				}
				if ( '0' === $x || '1' === $x || '-1' === $x ) {
					// The same for all exponents, apart from whether they are 0 or odd.
					return '0' === $y ? new self( 1 ) : ( (int) $y[-1] % 2 ? $a : new self( ltrim( $x, '-' ) ) );
				}
				break;
			case '<<':
			case '>>':
				if ( '0' === $x ) {
					return $a;
				}
				if ( '-' === $y[0] ) {
					$operator = '<<' === $operator ? '>>' : '<<';
					$y        = substr( $y, 1 );
				}
				if ( '>>' === $operator ) {
					// More than all bits is the same as all of them.
					$y = (string) min( (int) $y, 4 * strlen( $x ) );
				}
				break;
		}
		if ( ( '**' === $operator || '<<' === $operator ) && (int) $y > 0x3FFFFFFF ) {
			Rt::fail( 'RangeError', 'Maximum BigInt size exceeded' );
		}
		return new self( self::calculate( $operator, $x, $y ) );
	}

	/**
	 * Calculates with whole numbers, which are text. Not all servers have the GMP extension.
	 *
	 * Shifts and powers need a `$b` that is not negative.
	 */
	public static function calculate( string $operator, string $a, string $b ): string {
		if ( strlen( $a ) <= 18 && strlen( $b ) <= 18 ) {
			// PHP returns a float when the result does not fit.
			$x      = (int) $a;
			$y      = (int) $b;
			$result = match ( $operator ) {
				'+'  => $x + $y,
				'-'  => $x - $y,
				'*'  => $x * $y,
				'/'  => intdiv( $x, $y ),
				'%'  => $x % $y,
				'**' => $x ** $y,
				'&'  => $x & $y,
				'|'  => $x | $y,
				'^'  => $x ^ $y,
				'<<' => $y < 62 ? $x * ( 1 << $y ) : null,
				'>>' => $x >> $y,
			};
			if ( is_int( $result ) ) {
				return (string) $result;
			}
		}
		if ( ! function_exists( 'gmp_init' ) ) {
			return BigMath::operate( $operator, $a, $b );
		}
		$x = gmp_init( $a );
		return gmp_strval(
			match ( $operator ) {
				'+'  => gmp_add( $x, $b ),
				'-'  => gmp_sub( $x, $b ),
				'*'  => gmp_mul( $x, $b ),
				'/'  => gmp_div_q( $x, $b ),
				'%'  => gmp_div_r( $x, $b ),
				'**' => gmp_pow( $x, (int) $b ),
				'&'  => gmp_and( $x, $b ),
				'|'  => gmp_or( $x, $b ),
				'^'  => gmp_xor( $x, $b ),
				'<<' => gmp_mul( $x, gmp_pow( 2, (int) $b ) ),
				'>>' => gmp_div_q( $x, gmp_pow( 2, (int) $b ), GMP_ROUND_MINUSINF ),
			}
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
