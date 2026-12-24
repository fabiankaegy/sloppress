<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Intl;

use WordPress\React\JS\{Arr, Obj, Rt};

use function array_slice, count, explode, in_array, is_int, is_string, max, preg_match, sprintf, substr;

/** `Intl.DurationFormat` */
final class DurationFormatProto extends Service {
	public const TAG     = 'Intl.DurationFormat';
	public const METHODS = array(
		'format'          => 1,
		'formatToParts'   => 1,
		'resolvedOptions' => 0,
	);

	private const UNITS = array( 'years', 'months', 'weeks', 'days', 'hours', 'minutes', 'seconds', 'milliseconds', 'microseconds', 'nanoseconds' );

	/** The parts of a second, and how many digits they are after it. */
	private const FRACTIONS = array(
		'seconds'      => 0,
		'milliseconds' => 3,
		'microseconds' => 6,
		'nanoseconds'  => 9,
	);

	private const WIDTHS = array( 'long', 'short', 'narrow' );

	public static function make( Obj $target, mixed $locales = null, mixed $options = null ): Formatter {
		$self    = self::create( $target, array() );
		$locales = self::locales( $locales );
		$options = self::demandObject( $options );
		self::matcher( $options );
		$numbering = self::keyword( $options, 'numberingSystem' );
		$resolved  = self::resolve( $locales, array( 'nu' => $numbering ), array( 'nu' => self::isNumbering( ... ) ) );
		$style     = self::choice( $options, 'style', array( 'long', 'short', 'narrow', 'digital' ), 'short' );
		$result    = array(
			'locale'          => $resolved['locale'],
			'icu'             => $resolved['icu'],
			'numberingSystem' => $resolved['nu'] ?? self::numbering( $resolved['icu'] ),
			'style'           => $style,
		);
		$previous  = '';
		foreach ( self::UNITS as $index => $unit ) {
			[ $previous, $display ]     = self::unit( $options, $unit, $index, $style, $previous );
			$result[ $unit ]            = $previous;
			$result[ "{$unit}Display" ] = $display;
		}
		$digits = self::number( $options->get( 'fractionalDigits' ), 'fractionalDigits', 0, 9 );
		if ( null !== $digits ) {
			$result['fractionalDigits'] = $digits;
		}
		$self->options = $result;
		return $self;
	}

	/** @return array{0: string, 1: string} The style of a unit, and when to show it. */
	private static function unit( Obj $options, string $unit, int $index, string $base, string $previous ): array {
		$is_time     = $index >= 4;
		$is_fraction = $index >= 7;
		$follows     = in_array( $previous, array( 'numeric', '2-digit', 'fractional' ), true );
		$style       = self::choice( $options, $unit, array( ...self::WIDTHS, ...( $is_time ? array( 'numeric' ) : array() ), ...( $is_time && ! $is_fraction ? array( '2-digit' ) : array() ) ) );
		$display     = 'always';
		if ( null === $style ) {
			if ( 'digital' === $base ) {
				$display = $is_time && ! $is_fraction ? 'always' : 'auto';
				$style   = $is_time ? 'numeric' : 'short';
			} elseif ( $follows ) {
				$display = 'minutes' === $unit || 'seconds' === $unit ? 'always' : 'auto';
				$style   = 'numeric';
			} else {
				$display = 'auto';
				$style   = $base;
			}
		}
		if ( 'numeric' === $style && $is_fraction ) {
			$style   = 'fractional';
			$display = 'auto';
		}
		$display = self::choice( $options, "{$unit}Display", array( 'auto', 'always' ), $display );
		if (
			( 'always' === $display && 'fractional' === $style )
			|| ( 'fractional' === $previous && 'fractional' !== $style )
			|| ( $follows && in_array( $style, self::WIDTHS, true ) )
		) {
			Rt::fail( 'RangeError', "Value $style out of range for Intl.DurationFormat options property $unit" );
		}
		if ( $follows && ( 'minutes' === $unit || 'seconds' === $unit ) ) {
			$style = '2-digit';
		}
		return array( $style, $display );
	}

	public static function resolvedOptions( mixed $self ): Obj {
		$options = self::self( $self )->options;
		unset( $options['icu'] );
		return new Obj( array_map( static fn ( mixed $value ): mixed => 'fractional' === $value ? 'numeric' : $value, $options ) );
	}

	public static function format( mixed $self, mixed $duration = null ): string {
		return self::join( self::describe( self::self( $self )->options, self::duration( $duration ) ) );
	}

	public static function formatToParts( mixed $self, mixed $duration = null ): Arr {
		return self::parts( self::describe( self::self( $self )->options, self::duration( $duration ) ) );
	}

	/** @return array<string, string> The digits of each unit, without a sign, and `sign`. */
	private static function duration( mixed $value ): array {
		$values = array();
		if ( is_string( $value ) ) {
			$values = self::parse( $value );
		} elseif ( ! Rt::isObject( $value ) ) {
			Rt::fail( 'TypeError', 'Invalid duration: ' . Rt::display( $value ) );
		} else {
			$names = self::UNITS;
			sort( $names );
			foreach ( $names as $unit ) {
				$number = $value->get( $unit );
				if ( null !== $number ) {
					$number = Rt::num( $number );
					if ( ! is_finite( $number ) || floor( $number ) !== (float) $number ) {
						Rt::fail( 'RangeError', "Invalid value for $unit: " . Rt::str( $number ) );
					}
					$values[ $unit ] = is_int( $number ) ? (string) $number : sprintf( '%.0F', $number );
				}
			}
			if ( ! $values ) {
				Rt::fail( 'TypeError', 'The duration has no units' );
			}
		}

		$result = array( 'sign' => '' );
		$signs  = array();
		foreach ( self::UNITS as $unit ) {
			$text            = $values[ $unit ] ?? '0';
			$digits          = ltrim( $text, '-0' ) ?: '0';
			$result[ $unit ] = $digits;
			if ( '0' !== $digits ) {
				$signs[ '-' === $text[0] ? '-' : '' ] = true;
				$result['sign']                       = '-' === $text[0] ? '-' : '';
			}
		}
		$seconds = 86400 * (float) $result['days'] + 3600 * (float) $result['hours'] + 60 * (float) $result['minutes'];
		if (
			count( $signs ) > 1
			|| max( (float) $result['years'], (float) $result['months'], (float) $result['weeks'] ) >= 2 ** 32
			|| $seconds + (float) $result['seconds'] + (float) $result['milliseconds'] / 1e3 + (float) $result['microseconds'] / 1e6 + (float) $result['nanoseconds'] / 1e9 > 2 ** 54
			|| (float) ( explode( '.', self::fraction( array( 'seconds' => sprintf( '%.0F', $seconds + (float) $result['seconds'] ) ) + $result, 'seconds' ) )[0] ) >= 2 ** 53
		) {
			Rt::fail( 'RangeError', 'Invalid duration' );
		}
		return $result;
	}

	/** @return array<string, string> The units of a text such as `P1DT2H`. */
	private static function parse( string $text ): array {
		$number = '(\d+)';
		if (
			! preg_match( "/^([+-]?)P(?:{$number}Y)?(?:{$number}M)?(?:{$number}W)?(?:{$number}D)?(?:T(?=\d)(?:{$number}(?:[.,](\d{1,9}))?H)?(?:{$number}(?:[.,](\d{1,9}))?M)?(?:{$number}(?:[.,](\d{1,9}))?S)?)?$/iD", $text, $match, PREG_UNMATCHED_AS_NULL )
			|| ! array_filter( array_slice( $match, 2 ), is_string( ... ) )
			|| ( isset( $match[7] ) && isset( $match[8] ) ) || ( isset( $match[7] ) && isset( $match[10] ) ) || ( isset( $match[9] ) && isset( $match[10] ) )
		) {
			Rt::fail( 'RangeError', "Invalid duration: $text" );
		}
		$sign   = '-' === $match[1] ? '-' : '';
		$values = array_map( static fn ( ?string $digits ): string => $sign . ( $digits ?? '0' ), array_combine( array( 'years', 'months', 'weeks', 'days', 'hours', 'minutes', 'seconds' ), array( $match[2], $match[3], $match[4], $match[5], $match[6], $match[8], $match[10] ) ) );
		// Only the smallest unit can have a fraction.
		$rest = 0;
		foreach ( array( 7 => 3600, 9 => 60, 11 => 1 ) as $index => $seconds ) {
			if ( isset( $match[ $index ] ) ) {
				$rest = (int) str_pad( $match[ $index ], 9, '0' ) * $seconds;
			}
		}
		if ( $rest >= 60000000000 ) {
			$values['minutes'] = $sign . intdiv( $rest, 60000000000 );
			$rest             %= 60000000000;
		}
		if ( $rest >= 1000000000 ) {
			$values['seconds'] = $sign . intdiv( $rest, 1000000000 );
			$rest             %= 1000000000;
		}
		return $values + array(
			'milliseconds' => $sign . intdiv( $rest, 1000000 ),
			'microseconds' => $sign . intdiv( $rest, 1000 ) % 1000,
			'nanoseconds'  => $sign . $rest % 1000,
		);
	}

	/** Returns a unit together with all smaller ones, such as seconds with three digits for milliseconds. */
	private static function fraction( array $duration, string $unit ): string {
		$whole = 0;
		$rest  = 0;
		foreach ( self::FRACTIONS as $name => $digits ) {
			if ( $digits < self::FRACTIONS[ $unit ] ) {
				continue;
			}
			$shift  = $digits - self::FRACTIONS[ $unit ];
			$text   = str_pad( $duration[ $name ], $shift + 1, '0', STR_PAD_LEFT );
			$whole += (int) ( $shift ? substr( $text, 0, -$shift ) : $text );
			$rest  += $shift ? (int) str_pad( substr( $text, -$shift ), 9, '0' ) : 0;
		}
		$whole += intdiv( $rest, 1000000000 );
		return rtrim( rtrim( $whole . '.' . str_pad( (string) ( $rest % 1000000000 ), 9, '0', STR_PAD_LEFT ), '0' ), '.' );
	}

	/** @return list<array> */
	private static function describe( array $options, array $duration ): array {
		$groups    = array();
		$is_joined = false;
		$sign      = $duration['sign'];
		$separator = Data::get( $options['icu'], 'ICUDATA', 'NumberElements', $options['numberingSystem'], 'symbols', 'timeSeparator' ) ?? Data::get( $options['icu'], 'ICUDATA', 'NumberElements', 'latn', 'symbols', 'timeSeparator' ) ?? ':';
		foreach ( self::UNITS as $index => $unit ) {
			$style   = $options[ $unit ];
			$format  = array();
			$value   = $duration[ $unit ];
			$is_last = $index >= 6 && 'fractional' === ( $options[ self::UNITS[ $index + 1 ] ?? '' ] ?? '' );
			if ( $is_last ) {
				$value  = self::fraction( $duration, $unit );
				$format = array(
					'maximumFractionDigits' => $options['fractionalDigits'] ?? 9,
					'minimumFractionDigits' => $options['fractionalDigits'] ?? 0,
					'roundingMode'          => 'trunc',
				);
			}
			// Zero minutes are necessary between hours and seconds.
			$is_required = 'minutes' === $unit && $is_joined && ( 'always' === $options['secondsDisplay'] || '0' !== self::fraction( $duration, 'seconds' ) );
			if ( '0' !== $value || 'auto' !== $options[ "{$unit}Display" ] || $is_required ) {
				$name    = substr( $unit, 0, -1 );
				$number  = '0' === $value && '-' === $sign ? -0.0 : NumberFormatProto::value( $sign . $value );
				$format += '' === $sign && $groups ? array( 'signDisplay' => 'never' ) : array();
				$sign    = '';
				$format += '2-digit' === $style ? array( 'minimumIntegerDigits' => 2 ) : array();
				$format += in_array( $style, self::WIDTHS, true ) ? array(
					'style'       => 'unit',
					'unit'        => $name,
					'unitDisplay' => $style,
				) : array( 'useGrouping' => false );
				$parts   = array_map(
					static fn ( array $part ): array => array( $part[0], $part[1], array( 'unit' => $name ) ),
					NumberFormatProto::split( NumberFormatProto::plain( $options['icu'], $options['numberingSystem'], $format ), $number )
				);
				if ( $is_joined ) {
					array_push( $groups[ array_key_last( $groups ) ], array( 'literal', $separator ), ...$parts );
				} else {
					$groups[]  = $parts;
					$is_joined = ! in_array( $style, self::WIDTHS, true );
				}
			}
			if ( $is_last ) {
				break;
			}
		}
		return ListFormatProto::combine( $options['icu'], 'unit', 'digital' === $options['style'] ? 'short' : $options['style'], $groups );
	}
}
