<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Intl;

use function explode, preg_match, str_contains, strlen, substr, trim;

/** The rules for plurals of all languages. */
final class Plurals {
	public const CATEGORIES = array( 'zero', 'one', 'two', 'few', 'many', 'other' );

	/** @return array<string, string> The condition of each category. */
	public static function rules( string $icu, bool $is_ordinal = false ): array {
		if ( ! Data::isAvailable() ) {
			return $is_ordinal ? array(
				'one'   => 'n % 10 = 1 and n % 100 != 11',
				'two'   => 'n % 10 = 2 and n % 100 != 12',
				'few'   => 'n % 10 = 3 and n % 100 != 13',
				'other' => '',
			) : array(
				'one'   => 'i = 1 and v = 0',
				'other' => '',
			);
		}
		$table = $is_ordinal ? 'locales_ordinals' : 'locales';
		$name  = strtok( $icu, '@' );
		do {
			$set  = Data::table( 'plurals', $table, $name );
			$name = str_contains( $name, '_' ) ? substr( $name, 0, strrpos( $name, '_' ) ) : null;
		} while ( ! $set && null !== $name );
		$rules = $set ? Data::table( 'plurals', 'rules', $set ) : array( 'other' => '' );
		return array_map( static fn ( string $rule ): string => trim( strtok( " $rule", '@' ) ), $rules );
	}

	/**
	 * Returns the category of a number.
	 *
	 * @param string $number   Its digits after rounding, such as `1.50`.
	 * @param int    $exponent How many zeros a compact number leaves out.
	 */
	public static function select( string $icu, string $number, bool $is_ordinal = false, int $exponent = 0 ): string {
		$number = ltrim( $number, '-' );
		if ( ! preg_match( '/^\d+(\.\d+)?$/D', $number ) ) {
			return 'other';
		}
		[ $whole, $fraction ] = explode( '.', $number ) + array( 1 => '' );
		if ( $exponent ) {
			$whole   .= substr( str_pad( $fraction, $exponent, '0' ), 0, $exponent );
			$fraction = substr( $fraction, $exponent );
		}
		$whole    = ltrim( $whole, '0' ) ?: '0';
		$operands = array(
			'n' => (float) "$whole.$fraction",
			// Rules only look at the last digits, and whether it is a small number.
			'i' => (float) ( strlen( $whole ) > 15 ? '1' . substr( $whole, -14 ) : $whole ),
			'v' => strlen( $fraction ),
			'w' => strlen( rtrim( $fraction, '0' ) ),
			'f' => (float) $fraction,
			't' => (float) rtrim( $fraction, '0' ),
			'c' => $exponent,
			'e' => $exponent,
		);
		foreach ( self::rules( $icu, $is_ordinal ) as $category => $rule ) {
			if ( 'other' !== $category && self::matches( $rule, $operands ) ) {
				return $category;
			}
		}
		return 'other';
	}

	/** @param array<string, int|float> $operands */
	private static function matches( string $rule, array $operands ): bool {
		foreach ( explode( ' or ', $rule ) as $all ) {
			$is_match = true;
			foreach ( explode( ' and ', $all ) as $relation ) {
				preg_match( '/^([a-z])(?: % (\d+))? (!?=) (.+)$/D', trim( $relation ), $match );
				$value    = $operands[ $match[1] ];
				$value    = '' === $match[2] ? $value : fmod( $value, (float) $match[2] );
				$is_found = false;
				foreach ( explode( ',', $match[4] ) as $range ) {
					[ $first, $last ] = explode( '..', $range ) + array( 1 => $range );
					$is_found         = $is_found || ( $value >= (float) $first && $value <= (float) $last && ( $first === $last || floor( $value ) === (float) $value ) );
				}
				if ( $is_found !== ( '=' === $match[3] ) ) {
					$is_match = false;
					break;
				}
			}
			if ( $is_match ) {
				return true;
			}
		}
		return false;
	}

	/** Returns the category of a range, such as "1–2 days". */
	public static function range( string $icu, string $start, string $end ): string {
		$name = strtok( $icu, '@_' );
		$set  = Data::table( 'pluralRanges', 'locales', $name );
		foreach ( $set ? Data::table( 'pluralRanges', 'rules', $set ) : array() as $rule ) {
			if ( $rule[0] === $start && $rule[1] === $end ) {
				return $rule[2];
			}
		}
		return $set ? 'other' : $end;
	}
}
