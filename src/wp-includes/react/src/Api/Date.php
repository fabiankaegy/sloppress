<?php

declare( strict_types = 1 );

namespace WordPress\React\Api;

use WordPress\React\JS\{DateObj, Interop, Obj, Rt};

use function count, explode, is_float, is_int, is_string, min, preg_match, sprintf, str_contains;

/**
 * The exports of `@wordpress/date`, with the time zone and the language of the site.
 *
 * The package itself needs Moment.js and all time zones, which take longer to start than most pages to render.
 */
final class Date {
	public const METHODS = array(
		'__experimentalGetSettings'  => 0,
		'date'                       => 3,
		'dateI18n'                   => 3,
		'format'                     => 2,
		'getDate'                    => 1,
		'getSettings'                => 0,
		'gmdate'                     => 2,
		'gmdateI18n'                 => 2,
		'humanTimeDiff'              => 2,
		'isInTheFuture'              => 1,
		'setSettings'                => 1,
	);

	private const INVALID = 'Invalid date';

	/** The letters of a format that Moment.js writes like PHP. */
	private const SAME = 'dDjlNSwzFmMntLoYyaAgGhHisuvIOPZcU';

	private static ?Obj $settings = null;

	/** The inline scripts with the settings. */
	private static ?array $scripts = null;

	/** Returns the settings that the script gets in the browser, so that they are the same. */
	public static function getSettings(): Obj {
		$scripts = self::scripts();
		if ( $scripts !== self::$scripts ) {
			self::$scripts  = $scripts;
			self::$settings = null;
			foreach ( $scripts as $code ) {
				if ( preg_match( '/^wp\.date\.setSettings\( (.+) \);$/m', (string) $code, $match ) ) {
					self::$settings = Interop::toJs( json_decode( $match[1], false, 512, JSON_THROW_ON_ERROR ) );
				}
			}
		}
		return self::$settings ?? throw new \LogicException( 'The script `wp-date` has no settings.' );
	}

	private static function scripts(): array {
		return (array) wp_scripts()->get_data( 'wp-date', 'after' );
	}

	public static function __experimentalGetSettings(): Obj {
		return self::getSettings();
	}

	public static function setSettings( mixed $self, mixed $settings = null ): void {
		self::$scripts  = self::scripts();
		self::$settings = $settings;
	}

	/** Reads a setting, such as `timezone.string`. */
	private static function setting( string $path ): mixed {
		return array_reduce( explode( '.', $path ), Rt::get( ... ), self::getSettings() );
	}

	/** Returns the time of a value. Without a time zone, it is in that of the site. */
	private static function time( mixed $value ): int|float {
		return match ( true ) {
			null === $value => DateObj::now(),
			$value instanceof DateObj => $value->time,
			is_int( $value ), is_float( $value ) => DateObj::clip( $value ),
			// Other than in JavaScript, a day starts at the midnight of the time zone.
			is_string( $value ) => DateObj::parse( preg_match( '/^\d{4}-\d\d-\d\d$/D', $value ) ? "{$value}T00:00" : $value ),
			default => NAN,
		};
	}

	/** Returns a time zone, or the one of the site. */
	private static function zone( mixed $timezone ): \DateTimeZone {
		if ( null === $timezone || '' === $timezone || false === $timezone ) {
			$timezone = self::setting( 'timezone.string' );
			$timezone = Rt::truthy( $timezone ) ? $timezone : Rt::num( self::setting( 'timezone.offset' ) );
		}
		if ( is_int( $timezone ) || is_float( $timezone ) ) {
			// Small numbers are hours.
			$minutes  = (int) ( abs( $timezone ) < 16 ? $timezone * 60 : $timezone );
			$timezone = sprintf( '%s%02d:%02d', $minutes < 0 ? '-' : '+', intdiv( abs( $minutes ), 60 ), abs( $minutes ) % 60 );
		}
		try {
			return new \DateTimeZone( $timezone );
		} catch ( \Exception ) {
			return DateObj::timezone();
		}
	}

	/**
	 * @param ?\DateTimeZone $zone      `null` is the time zone of the computer in the browser, which has no name there.
	 * @param bool           $translate Whether to use the language of the site, and not English.
	 */
	private static function write( mixed $format, mixed $value, ?\DateTimeZone $zone, bool $translate = false ): string {
		$date = new DateObj( self::time( $value ) )->toPhp()?->setTimezone( $zone ?? DateObj::timezone() );
		if ( ! $date ) {
			return self::INVALID;
		}
		$result     = '';
		$format     = Rt::str( $format );
		$characters = mb_str_split( '' === $format ? 'c' : $format, 1, 'UTF-8' );
		for ( $index = 0; $index < count( $characters ); $index++ ) {
			$character = $characters[ $index ];
			$result   .= match ( true ) {
				'\\' === $character => $characters[ ++$index ] ?? '',
				$translate && str_contains( 'DlFMaA', $character ) => self::translate( $date, $character ),
				'r' === $character => $date->format( 'D, d M Y H:i:s O' ),
				'B' === $character, 'W' === $character => (string) (int) $date->format( $character ),
				'T' === $character, 'e' === $character => match ( true ) {
					! $zone => '',
					// Moment.js has the same name for all zones that are a number.
					1 === preg_match( '/^[+-]/', $zone->getName() ) => 'T' === $character ? 'UTC' : 'Coordinated Universal Time',
					default => $date->format( 'T' ),
				},
				str_contains( self::SAME, $character ) => $date->format( $character ),
				default => $character,
			};
		}
		return $result;
	}

	private static function translate( \DateTimeImmutable $date, string $character ): string {
		return Rt::str(
			match ( $character ) {
				'D' => Rt::get( self::setting( 'l10n.weekdaysShort' ), (int) $date->format( 'w' ) ),
				'l' => Rt::get( self::setting( 'l10n.weekdays' ), (int) $date->format( 'w' ) ),
				'M' => Rt::get( self::setting( 'l10n.monthsShort' ), (int) $date->format( 'n' ) - 1 ),
				'F' => Rt::get( self::setting( 'l10n.months' ), (int) $date->format( 'n' ) - 1 ),
				default => Rt::get( self::setting( 'l10n.meridiem' ), $date->format( $character ) ),
			}
		);
	}

	public static function format( mixed $self, mixed $format = null, mixed $value = null ): string {
		return self::write( $format, $value, null );
	}

	public static function date( mixed $self, mixed $format = null, mixed $value = null, mixed $timezone = null ): string {
		return self::write( $format, $value, self::zone( $timezone ) );
	}

	public static function gmdate( mixed $self, mixed $format = null, mixed $value = null ): string {
		return self::write( $format, $value, new \DateTimeZone( '+00:00' ) );
	}

	public static function dateI18n( mixed $self, mixed $format = null, mixed $value = null, mixed $timezone = null ): string {
		return self::write( $format, $value, true === $timezone ? new \DateTimeZone( '+00:00' ) : self::zone( $timezone ), true );
	}

	public static function gmdateI18n( mixed $self, mixed $format = null, mixed $value = null ): string {
		return self::dateI18n( null, $format, $value, true );
	}

	public static function getDate( mixed $self, mixed $value = null ): DateObj {
		return new DateObj( self::time( Rt::truthy( $value ) ? $value : null ) );
	}

	public static function isInTheFuture( mixed $self, mixed $value = null ): bool {
		return self::time( $value ) > DateObj::now();
	}

	/** Like `from()` of Moment.js. The package does not translate it either. */
	public static function humanTimeDiff( mixed $self, mixed $from = null, mixed $to = null ): string {
		$from = new DateObj( self::time( $from ) )->toPhp()?->setTimezone( self::zone( null ) );
		$to   = new DateObj( self::time( Rt::truthy( $to ) ? $to : null ) )->toPhp()?->setTimezone( self::zone( null ) );
		if ( ! $from || ! $to ) {
			return self::INVALID;
		}
		$is_future        = $from > $to;
		[ $start, $end ]  = $is_future ? array( $to, $from ) : array( $from, $to );
		[ $whole, $rest ] = self::difference( $start, $end );
		$as_days          = $rest + round( $whole * 146097 / 4800 );
		$as_months        = $whole + $rest * 4800 / 146097;
		$count            = static fn ( float $value ): int => (int) floor( $value + 0.5 );
		$minutes          = $count( $as_days * 1440 );
		$hours            = $count( $as_days * 24 );
		$days             = $count( $as_days );
		$months           = $count( $as_months );
		$years            = $count( $as_months / 12 );
		$text             = match ( true ) {
			$count( $as_days * 86400 ) < 45 => 'a few seconds',
			$minutes <= 1 => 'a minute',
			$minutes < 45 => "$minutes minutes",
			$hours <= 1 => 'an hour',
			$hours < 22 => "$hours hours",
			$days <= 1 => 'a day',
			$days < 26 => "$days days",
			$months <= 1 => 'a month',
			$months < 11 => "$months months",
			$years <= 1 => 'a year',
			default => "$years years",
		};
		return $is_future ? "in $text" : "$text ago";
	}

	/** @return array{0: int, 1: float} The whole months between two dates, and the days after them. */
	private static function difference( \DateTimeImmutable $start, \DateTimeImmutable $end ): array {
		$add    = static function ( int $months ) use ( $start ): \DateTimeImmutable {
			$month = $start->setDate( (int) $start->format( 'Y' ), (int) $start->format( 'n' ) + $months, 1 );
			return $month->setDate( (int) $month->format( 'Y' ), (int) $month->format( 'n' ), min( (int) $start->format( 'j' ), (int) $month->format( 't' ) ) );
		};
		$months = 12 * ( (int) $end->format( 'Y' ) - (int) $start->format( 'Y' ) ) + (int) $end->format( 'n' ) - (int) $start->format( 'n' );
		if ( $add( $months ) > $end ) {
			--$months;
		}
		return array( $months, ( (float) $end->format( 'U.u' ) - (float) $add( $months )->format( 'U.u' ) ) / 86400 );
	}
}
