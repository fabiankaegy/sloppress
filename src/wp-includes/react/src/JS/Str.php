<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function chr, count, implode, min, ord, preg_match, preg_replace, strlen, substr, trim;

/**
 * Strings, which are UTF-16 in JavaScript and UTF-8 here.
 *
 * Positions only differ when a string is not ASCII, so those are converted when something asks for
 * a position. Half of a surrogate pair is stored as three bytes, as WTF-8 does.
 */
final class Str {
	/** The last string that was converted, because loops ask for one character after the other. */
	private static string $utf8  = '';
	private static string $utf16 = '';

	private const SPACE = '[\x{9}-\x{D}\x{20}\x{A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]';

	public static function isAscii( string $string ): bool {
		return mb_check_encoding( $string, 'ASCII' );
	}

	/** Returns the string as UTF-16BE. */
	public static function toUtf16( string $string ): string {
		if ( $string !== self::$utf8 ) {
			if ( mb_check_encoding( $string, 'UTF-8' ) ) {
				self::$utf16 = mb_convert_encoding( $string, 'UTF-16BE', 'UTF-8' );
			} else {
				self::$utf16 = implode(
					'',
					array_map(
						static fn ( string $part ): string => preg_match( '/^\xED[\xA0-\xBF][\x80-\xBF]$/D', $part )
							? pack( 'n', 0xD000 | ( ord( $part[1] ) & 0x3F ) << 6 | ( ord( $part[2] ) & 0x3F ) )
							: mb_convert_encoding( $part, 'UTF-16BE', 'UTF-8' ),
						preg_split( '/(\xED[\xA0-\xBF][\x80-\xBF])/', $string, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY )
					)
				);
			}
			self::$utf8 = $string;
		}
		return self::$utf16;
	}

	public static function fromUtf16( string $string ): string {
		if ( ! preg_match( '/^(?:..)*?[\xD8-\xDF]/s', $string ) ) {
			return mb_convert_encoding( $string, 'UTF-8', 'UTF-16BE' );
		}
		$result = '';
		$units  = array_values( unpack( 'n*', $string ) );
		$count  = count( $units );
		for ( $index = 0; $index < $count; $index++ ) {
			$unit = $units[ $index ];
			if ( $unit >= 0xD800 && $unit <= 0xDBFF && ( $units[ $index + 1 ] ?? 0 ) >= 0xDC00 && $units[ $index + 1 ] <= 0xDFFF ) {
				$result .= mb_chr( 0x10000 + ( ( $unit - 0xD800 ) << 10 ) + $units[ ++$index ] - 0xDC00, 'UTF-8' );
			} else {
				$result .= self::fromUnit( $unit );
			}
		}
		return $result;
	}

	public static function fromUnit( int $unit ): string {
		return $unit >= 0xD800 && $unit <= 0xDFFF
			? chr( 0xE0 | $unit >> 12 ) . chr( 0x80 | $unit >> 6 & 0x3F ) . chr( 0x80 | $unit & 0x3F )
			: mb_chr( $unit, 'UTF-8' );
	}

	/** Changes the text between halves of surrogate pairs, which PHP does not accept. */
	public static function map( string $string, \Closure $change ): string {
		if ( mb_check_encoding( $string, 'UTF-8' ) ) {
			return $change( $string );
		}
		$parts = preg_split( '/(\xED[\xA0-\xBF][\x80-\xBF])/', $string, -1, PREG_SPLIT_DELIM_CAPTURE );
		foreach ( $parts as $index => $part ) {
			$parts[ $index ] = $index % 2 ? $part : $change( $part );
		}
		return implode( '', $parts );
	}

	/** Concatenates, and joins the halves of a surrogate pair. */
	public static function join( string $a, string $b ): string {
		return isset( $b[2] ) && "\xED" === $b[0] && $b[1] >= "\xB0" && preg_match( '/\xED[\xA0-\xAF][\x80-\xBF]$/D', $a )
			? substr( $a, 0, -3 ) . self::fromUtf16( substr( self::toUtf16( $a ), -2 ) . substr( self::toUtf16( $b ), 0, 2 ) ) . substr( $b, 3 )
			: $a . $b;
	}

	/** @return list<string> The characters, where a surrogate pair is one. */
	public static function characters( string $string ): array {
		if ( self::isAscii( $string ) ) {
			return '' === $string ? array() : str_split( $string );
		}
		return mb_check_encoding( $string, 'UTF-8' ) ? mb_str_split( $string ) : preg_split( '/(?<=[\\x00-\\x7F]|[\\xC0-\\xDF].|[\\xE0-\\xEF]..|[\\xF0-\\xF7]...)/s', $string, -1, PREG_SPLIT_NO_EMPTY );
	}

	public static function length( string $string ): int {
		return self::isAscii( $string ) ? strlen( $string ) : strlen( self::toUtf16( $string ) ) >> 1;
	}

	public static function at( string $string, int $index ): ?string {
		if ( $index < 0 ) {
			return null;
		}
		if ( self::isAscii( $string ) ) {
			return $string[ $index ] ?? null;
		}
		$unit = substr( self::toUtf16( $string ), $index * 2, 2 );
		return '' === $unit ? null : self::fromUtf16( $unit );
	}

	public static function unitAt( string $string, int $index ): ?int {
		if ( $index < 0 ) {
			return null;
		}
		if ( self::isAscii( $string ) ) {
			return isset( $string[ $index ] ) ? ord( $string[ $index ] ) : null;
		}
		$unit = substr( self::toUtf16( $string ), $index * 2, 2 );
		return '' === $unit ? null : unpack( 'n', $unit )[1];
	}

	public static function slice( string $string, int $start, int $end ): string {
		if ( $end <= $start ) {
			return '';
		}
		return self::isAscii( $string )
			? substr( $string, $start, $end - $start )
			: self::fromUtf16( substr( self::toUtf16( $string ), $start * 2, ( $end - $start ) * 2 ) );
	}

	/** Converts a position in bytes to one in UTF-16. */
	public static function toIndex( string $string, int $offset ): int {
		return self::isAscii( $string ) ? $offset : self::length( substr( $string, 0, $offset ) );
	}

	/** Converts a position in UTF-16 to one in bytes. */
	public static function toOffset( string $string, int $index ): int {
		return self::isAscii( $string ) ? min( $index, strlen( $string ) ) : strlen( self::slice( $string, 0, $index ) );
	}

	public static function compare( string $a, string $b ): int {
		// The order of UTF-8 and UTF-16 only differs for surrogate pairs.
		return ( preg_match( '/[\xEE-\xF4]/', $a . $b ) ? strcmp( self::toUtf16( $a ), self::toUtf16( $b ) ) : strcmp( $a, $b ) ) <=> 0;
	}

	public static function trim( string $string, string $sides = 'both' ): string {
		if ( self::isAscii( $string ) ) {
			$space = " \t\n\r\v\f";
			return match ( $sides ) {
				'both' => trim( $string, $space ),
				'start' => ltrim( $string, $space ),
				'end' => rtrim( $string, $space ),
			};
		}
		if ( 'end' !== $sides ) {
			$string = preg_replace( '/^' . self::SPACE . '+/u', '', $string ) ?? $string;
		}
		if ( 'start' !== $sides ) {
			$string = preg_replace( '/' . self::SPACE . '+$/uD', '', $string ) ?? $string;
		}
		return $string;
	}
}
