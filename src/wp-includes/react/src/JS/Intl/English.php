<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Intl;

use function implode, in_array, preg_replace, str_replace, str_starts_with, strlen;

/**
 * Dates and prices in English, for servers without the intl extension, such as WordPress Playground.
 *
 * Fails for everything that is not here, instead of returning a text that is different in the browser.
 */
final class English {
	private const STYLES = array(
		'full'   => array( 'EEEE, MMMM d, y', 'h:mm:ss a' ),
		'long'   => array( 'MMMM d, y', 'h:mm:ss a' ),
		'medium' => array( 'MMM d, y', 'h:mm:ss a' ),
		'short'  => array( 'M/d/yy', 'h:mm a' ),
	);

	private const WIDTHS = array(
		'numeric' => 1,
		'2-digit' => 2,
		'short'   => 3,
		'long'    => 4,
	);

	/** What PHP has for the letters of ICU. */
	private const LETTERS = array(
		'EEE'  => 'D',
		'EEEE' => 'l',
		'M'    => 'n',
		'MM'   => 'm',
		'MMM'  => 'M',
		'MMMM' => 'F',
		'd'    => 'j',
		'dd'   => 'd',
		'y'    => 'Y',
		'yy'   => 'y',
		'h'    => 'g',
		'hh'   => 'h',
		'H'    => 'G',
		'HH'   => 'H',
		'mm'   => 'i',
		'ss'   => 's',
		'a'    => 'A',
	);

	private const CURRENCIES = array(
		'AUD' => 'A$',
		'BRL' => 'R$',
		'CAD' => 'CA$',
		'CNY' => 'CN¥',
		'EUR' => '€',
		'GBP' => '£',
		'INR' => '₹',
		'JPY' => '¥',
		'USD' => '$',
	);

	/** Returns the pattern for a combination of fields. */
	public static function pattern( array $fields, ?string $cycle ): string {
		if ( array_diff_key( $fields, array_flip( array( 'weekday', 'year', 'month', 'day', 'hour', 'minute', 'second' ) ) ) || in_array( 'narrow', $fields, true ) ) {
			Data::demand();
		}
		$get     = static fn ( string $name, string $letter ): string => isset( $fields[ $name ] ) ? str_repeat( $letter, self::WIDTHS[ $fields[ $name ] ] ) : '';
		$month   = $get( 'month', 'M' );
		$weekday = $get( 'weekday', 'E' );
		$numbers = array_filter( array( $month, $get( 'day', 'd' ), $get( 'year', 'y' ) ) );
		if ( strlen( $month ) > 2 ) {
			$date = rtrim( $month . ' ' . $get( 'day', 'd' ) );
			$date = implode( isset( $fields['day'] ) ? ', ' : ' ', array_filter( array( $date, $get( 'year', 'y' ) ) ) );
		} else {
			$date = implode( '/', $numbers );
		}
		$date  = implode( ', ', array_filter( array( $weekday, $date ) ) );
		$time  = '';
		$short = in_array( $cycle, array( null, 'h12' ), true );
		if ( isset( $fields['hour'] ) ) {
			$hour = $short ? $get( 'hour', 'h' ) : 'HH';
			$time = $hour . ( isset( $fields['minute'] ) ? ':mm' : '' ) . ( isset( $fields['second'] ) ? ':ss' : '' ) . ( $short ? ' a' : '' );
		} elseif ( isset( $fields['minute'] ) || isset( $fields['second'] ) ) {
			Data::demand();
		}
		if ( ! in_array( $cycle, array( null, 'h12', 'h23' ), true ) ) {
			Data::demand();
		}
		$join = $date === $weekday ? ' ' : ( 'MMMM' === $month ? " 'at' " : ', ' );
		return implode( $join, array_filter( array( $date, $time ) ) );
	}

	/** Returns the pattern for `dateStyle` and `timeStyle`. */
	public static function stylePattern( ?string $date, ?string $time, ?string $cycle ): string {
		if ( ! in_array( $cycle, array( null, 'h12', 'h23' ), true ) || 'full' === $time || 'long' === $time ) {
			Data::demand();
		}
		$pattern = $time ? self::STYLES[ $time ][1] : '';
		if ( 'h23' === $cycle ) {
			$pattern = str_replace( array( 'h', ' a' ), array( 'HH', '' ), $pattern );
		}
		if ( null === $date ) {
			return $pattern;
		}
		return self::STYLES[ $date ][0] . ( $time ? ( 'full' === $date || 'long' === $date ? " 'at' " : ', ' ) . $pattern : '' );
	}

	/**
	 * Returns an object with the method of `IntlDateFormatter`.
	 *
	 * @param list<array{0: string, 1: int, 2: string}> $tokens
	 */
	public static function formatter( array $tokens, \DateTimeZone $zone ): object {
		$format = '';
		foreach ( $tokens as [ $letter, , $text ] ) {
			$format .= '' === $letter ? preg_replace( '/[a-z]/i', '\\\\$0', str_replace( "'", '', $text ) ) : self::LETTERS[ $text ];
		}
		return new class( $format, $zone ) {
			public function __construct( private string $format, private \DateTimeZone $zone ) {}

			public function format( int|float $time ): string {
				return new \DateTimeImmutable( '@' . (int) floor( $time ) )->setTimezone( $this->zone )->format( $this->format );
			}
		};
	}

	/** Adds the currency to an amount. */
	public static function price( string $amount, string $currency ): string {
		$sign = str_starts_with( $amount, '-' ) ? '-' : '';
		return $sign . ( self::CURRENCIES[ $currency ] ?? "$currency\u{A0}" ) . ltrim( $amount, '-' );
	}
}
