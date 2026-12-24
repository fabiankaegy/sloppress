<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function array_slice, count, max, strlen, substr;

/**
 * Calculates with whole numbers of any size, for servers without the GMP extension.
 *
 * A number is its sign and a list of digits with 28 bits each, the lowest one first.
 */
final class BigMath {
	private const BITS = 28;
	private const BASE = 1 << self::BITS;
	private const MASK = self::BASE - 1;

	/** What fits into one digit when a number is read. */
	private const DECIMALS = 8;
	private const DECIMAL  = 100000000;

	/** Calculates `$a $operator $b`. Shifts and powers need a `$b` that is not negative. */
	public static function operate( string $operator, string $a, string $b ): string {
		$minus_a = '-' === $a[0];
		$minus_b = '-' === $b[0];
		$x       = self::read( $a );

		if ( '**' === $operator ) {
			return self::write( self::power( $x, (int) $b ), $minus_a && 1 === (int) $b % 2 );
		}
		if ( '<<' === $operator ) {
			return self::write( self::left( $x, (int) $b ), $minus_a );
		}
		if ( '>>' === $operator ) {
			// Rounds down: `-5n >> 1n` is `-3n`.
			return $minus_a
				? self::write( self::add( self::right( self::subtract( $x, array( 1 ) ), (int) $b ), array( 1 ) ), true )
				: self::write( self::right( $x, (int) $b ), false );
		}

		$y = self::read( $b );
		switch ( $operator ) {
			case '-':
				$minus_b = ! $minus_b;
				// Fall through, because this adds the opposite.
			case '+':
				if ( $minus_a === $minus_b ) {
					return self::write( self::add( $x, $y ), $minus_a );
				}
				return self::compare( $x, $y ) >= 0
					? self::write( self::subtract( $x, $y ), $minus_a )
					: self::write( self::subtract( $y, $x ), $minus_b );
			case '*':
				return self::write( self::multiply( $x, $y ), $minus_a !== $minus_b );
			case '/':
				return self::write( self::divide( $x, $y )[0], $minus_a !== $minus_b );
			case '%':
				return self::write( self::divide( $x, $y )[1], $minus_a );
			default:
				return self::bitwise( $operator, $x, $minus_a, $y, $minus_b );
		}
	}

	/** Reads a number of zeros and ones. */
	public static function from_bits( string $bits ): string {
		$digits = array();
		foreach ( str_split( strrev( $bits ), self::BITS ) as $part ) {
			$digits[] = (int) bindec( strrev( $part ) );
		}
		return self::write( self::trim( $digits ), false );
	}

	/** Writes a number in another base than ten. */
	public static function in_radix( string $number, int $radix ): string {
		return self::write( self::read( $number ), '-' === $number[0], $radix );
	}

	/** @return list<int> */
	private static function read( string $number ): array {
		$number = ltrim( $number, '-' );
		$first  = strlen( $number ) % self::DECIMALS;
		$digits = $first ? self::trim( array( (int) substr( $number, 0, $first ) ) ) : array();
		foreach ( str_split( substr( $number, $first ), self::DECIMALS ) as $part ) {
			if ( '' === $part ) {
				break;
			}
			$carry = (int) $part;
			foreach ( $digits as $i => $digit ) {
				$carry       += $digit * self::DECIMAL;
				$digits[ $i ] = $carry & self::MASK;
				$carry      >>= self::BITS;
			}
			if ( $carry ) {
				$digits[] = $carry;
			}
		}
		return $digits;
	}

	/** @param list<int> $digits */
	private static function write( array $digits, bool $minus, int $radix = 10 ): string {
		// As many digits as fit into one of ours.
		$size = (int) floor( log( self::BASE, $radix ) );
		$text = '';
		while ( $digits ) {
			list( $digits, $rest ) = self::divide_by_digit( $digits, $radix ** $size );
			$text                  = str_pad( base_convert( (string) $rest, 10, $radix ), $size, '0', STR_PAD_LEFT ) . $text;
		}
		$text = ltrim( $text, '0' );
		return '' === $text ? '0' : ( $minus ? '-' : '' ) . $text;
	}

	/**
	 * Removes the zeros in front.
	 *
	 * @param list<int> $digits
	 * @return list<int>
	 */
	private static function trim( array $digits ): array {
		for ( $i = count( $digits ) - 1; $i >= 0 && 0 === $digits[ $i ]; $i-- ) {
			array_pop( $digits );
		}
		return $digits;
	}

	/**
	 * @param list<int> $a
	 * @param list<int> $b
	 */
	private static function compare( array $a, array $b ): int {
		$order = count( $a ) <=> count( $b );
		for ( $i = count( $a ) - 1; 0 === $order && $i >= 0; $i-- ) {
			$order = $a[ $i ] <=> $b[ $i ];
		}
		return $order;
	}

	/**
	 * @param list<int> $a
	 * @param list<int> $b
	 * @return list<int>
	 */
	private static function add( array $a, array $b ): array {
		$sum   = array();
		$carry = 0;
		for ( $i = 0, $size = max( count( $a ), count( $b ) ); $i < $size; $i++ ) {
			$carry  += ( $a[ $i ] ?? 0 ) + ( $b[ $i ] ?? 0 );
			$sum[]   = $carry & self::MASK;
			$carry >>= self::BITS;
		}
		if ( $carry ) {
			$sum[] = $carry;
		}
		return $sum;
	}

	/**
	 * Subtracts a number that is not larger.
	 *
	 * @param list<int> $a
	 * @param list<int> $b
	 * @return list<int>
	 */
	private static function subtract( array $a, array $b ): array {
		$carry = 0;
		foreach ( $a as $i => $digit ) {
			$carry  += $digit - ( $b[ $i ] ?? 0 );
			$a[ $i ] = $carry & self::MASK;
			$carry >>= self::BITS;
		}
		return self::trim( $a );
	}

	/**
	 * @param list<int> $a
	 * @param list<int> $b
	 * @return list<int>
	 */
	private static function multiply( array $a, array $b ): array {
		if ( ! $a || ! $b ) {
			return array();
		}
		$size    = count( $b );
		$product = array_fill( 0, count( $a ) + $size, 0 );
		foreach ( $a as $i => $digit ) {
			$carry = 0;
			foreach ( $b as $j => $other ) {
				$carry              += $product[ $i + $j ] + $digit * $other;
				$product[ $i + $j ]  = $carry & self::MASK;
				$carry             >>= self::BITS;
			}
			$product[ $i + $size ] = $carry;
		}
		return self::trim( $product );
	}

	/**
	 * @param list<int> $a
	 * @return list<int>
	 */
	private static function power( array $a, int $exponent ): array {
		$result = array( 1 );
		while ( $exponent > 0 ) {
			if ( $exponent & 1 ) {
				$result = self::multiply( $result, $a );
			}
			$exponent >>= 1;
			if ( $exponent ) {
				$a = self::multiply( $a, $a );
			}
		}
		return $result;
	}

	/**
	 * @param list<int> $a
	 * @return array{list<int>, int} The result and what remains.
	 */
	private static function divide_by_digit( array $a, int $digit ): array {
		$rest = 0;
		for ( $i = count( $a ) - 1; $i >= 0; $i-- ) {
			$rest    = ( $rest << self::BITS ) | $a[ $i ];
			$a[ $i ] = intdiv( $rest, $digit );
			$rest   %= $digit;
		}
		return array( self::trim( $a ), $rest );
	}

	/**
	 * Divides like on paper. This is "algorithm D" of Knuth.
	 *
	 * @param list<int> $a
	 * @param list<int> $b
	 * @return array{list<int>, list<int>} The result and what remains.
	 */
	private static function divide( array $a, array $b ): array {
		if ( self::compare( $a, $b ) < 0 ) {
			return array( array(), $a );
		}
		$size = count( $b );
		if ( 1 === $size ) {
			list( $result, $rest ) = self::divide_by_digit( $a, $b[0] );
			return array( $result, $rest ? array( $rest ) : array() );
		}

		// With a large first digit, the guess below is at most two too high.
		$shift  = self::BITS - strlen( decbin( $b[ $size - 1 ] ) );
		$b      = self::left( $b, $shift );
		$count  = count( $a );
		$a      = array_pad( self::left( $a, $shift ), $count + 1, 0 );
		$result = array();
		for ( $i = $count - $size; $i >= 0; $i-- ) {
			$start = ( $a[ $i + $size ] << self::BITS ) | $a[ $i + $size - 1 ];
			$guess = intdiv( $start, $b[ $size - 1 ] );
			$rest  = $start % $b[ $size - 1 ];
			while ( $guess >= self::BASE || ( $guess * $b[ $size - 2 ] ) > ( ( $rest << self::BITS ) | $a[ $i + $size - 2 ] ) ) {
				--$guess;
				$rest += $b[ $size - 1 ];
				if ( $rest >= self::BASE ) {
					break;
				}
			}

			$carry = 0;
			foreach ( $b as $j => $digit ) {
				$carry        += $a[ $i + $j ] - $guess * $digit;
				$a[ $i + $j ]  = $carry & self::MASK;
				$carry       >>= self::BITS;
			}
			$carry          += $a[ $i + $size ];
			$a[ $i + $size ] = $carry & self::MASK;
			if ( $carry < 0 ) {
				--$guess;
				$carry = 0;
				foreach ( $b as $j => $digit ) {
					$carry        += $a[ $i + $j ] + $digit;
					$a[ $i + $j ]  = $carry & self::MASK;
					$carry       >>= self::BITS;
				}
				$a[ $i + $size ] = ( $a[ $i + $size ] + $carry ) & self::MASK;
			}
			$result[ $i ] = $guess;
		}
		return array( self::trim( array_reverse( $result ) ), self::right( self::trim( $a ), $shift ) );
	}

	/**
	 * @param list<int> $a
	 * @return list<int>
	 */
	private static function left( array $a, int $bits ): array {
		if ( ! $a ) {
			return $a;
		}
		$shift  = $bits % self::BITS;
		$result = array_fill( 0, intdiv( $bits, self::BITS ), 0 );
		$carry  = 0;
		foreach ( $a as $digit ) {
			$carry   |= $digit << $shift;
			$result[] = $carry & self::MASK;
			$carry  >>= self::BITS;
		}
		if ( $carry ) {
			$result[] = $carry;
		}
		return $result;
	}

	/**
	 * @param list<int> $a
	 * @return list<int>
	 */
	private static function right( array $a, int $bits ): array {
		$a     = array_slice( $a, intdiv( $bits, self::BITS ) );
		$shift = $bits % self::BITS;
		foreach ( $a as $i => $digit ) {
			$a[ $i ] = ( ( ( $a[ $i + 1 ] ?? 0 ) << self::BITS | $digit ) >> $shift ) & self::MASK;
		}
		return self::trim( $a );
	}

	/**
	 * A negative number has all bits of the number before it, but inverted.
	 *
	 * @param list<int> $x
	 * @param list<int> $y
	 */
	private static function bitwise( string $operator, array $x, bool $minus_x, array $y, bool $minus_y ): string {
		$x      = $minus_x ? self::subtract( $x, array( 1 ) ) : $x;
		$y      = $minus_y ? self::subtract( $y, array( 1 ) ) : $y;
		$flip_x = $minus_x ? self::MASK : 0;
		$flip_y = $minus_y ? self::MASK : 0;
		$apply  = static fn( int $a, int $b ): int => match ( $operator ) {
			'&' => $a & $b,
			'|' => $a | $b,
			'^' => $a ^ $b,
		};
		$flip   = $apply( $flip_x, $flip_y );
		$result = array();
		for ( $i = 0, $size = max( count( $x ), count( $y ) ); $i < $size; $i++ ) {
			$result[] = $apply( ( $x[ $i ] ?? 0 ) ^ $flip_x, ( $y[ $i ] ?? 0 ) ^ $flip_y ) ^ $flip;
		}
		$result = self::trim( $result );
		return self::write( $flip ? self::add( $result, array( 1 ) ) : $result, 0 !== $flip );
	}
}
