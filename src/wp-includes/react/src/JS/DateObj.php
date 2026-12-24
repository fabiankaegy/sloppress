<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function explode, intval, preg_match, preg_replace, str_replace, substr, trim;

/** A `Date`. Local time is the time zone of the site. */
final class DateObj extends Obj {
	private static ?\DateTimeZone $timezone = null;

	/** @param int|float $time Milliseconds since 1970, or `NAN`. */
	public function __construct( public int|float $time, ?Obj $proto = null ) {
		$this->props = array();
		$this->proto = $proto ?? Realm::$date ??= Realm::prototype( 'Date' );
	}

	public function className(): string {
		return 'Date';
	}

	public static function setTimezone( \DateTimeZone $timezone ): void {
		self::$timezone = $timezone;
	}

	public static function timezone(): \DateTimeZone {
		return self::$timezone ??= new \DateTimeZone( date_default_timezone_get() );
	}

	public static function now(): int {
		return (int) floor( microtime( true ) * 1000 );
	}

	public static function fromPhp( \DateTimeInterface $date ): self {
		return new self( $date->getTimestamp() * 1000 + (int) $date->format( 'v' ) );
	}

	public function toPhp( bool $utc = false ): ?\DateTimeImmutable {
		if ( ! is_finite( $this->time ) ) {
			return null;
		}
		$seconds = (int) floor( $this->time / 1000 );
		return new \DateTimeImmutable( '@' . $seconds )
			->setMicrosecond( (int) ( $this->time - $seconds * 1000 ) * 1000 )
			->setTimezone( $utc ? new \DateTimeZone( 'UTC' ) : self::timezone() );
	}

	public static function clip( int|float $time ): int|float {
		return is_finite( $time ) && abs( $time ) <= 8.64e15 ? (int) $time : NAN;
	}

	public static function parse( string $text ): int|float {
		if ( preg_match( '/^([+-]\d{6}|\d{4})(?:-(\d\d)(?:-(\d\d))?)?(?:[T ](\d\d):(\d\d)(?::(\d\d)(?:[.,](\d{1,9}))?)?)?\s*(Z|[+-]\d\d:?\d\d)?$/D', trim( $text ), $match, PREG_UNMATCHED_AS_NULL ) ) {
			$parts = array( (int) $match[1], (int) ( $match[2] ?? 1 ) - 1, (int) ( $match[3] ?? 1 ), (int) $match[4], (int) $match[5], (int) $match[6], (int) substr( str_pad( $match[7] ?? '', 3, '0' ), 0, 3 ) );
			if ( $parts[1] > 11 || $parts[1] < 0 || $parts[2] < 1 || $parts[2] > 31 || $parts[3] > 24 || $parts[4] > 59 || $parts[5] > 59 ) {
				return NAN;
			}
			// A date without a time is in UTC.
			$utc  = null !== $match[8] || null === $match[4];
			$time = self::compose( $parts, $utc );
			if ( null !== $match[8] && 'Z' !== $match[8] ) {
				$offset = str_replace( ':', '', $match[8] );
				$time  -= ( '-' === $offset[0] ? -1 : 1 ) * ( (int) substr( $offset, 1, 2 ) * 60 + (int) substr( $offset, 3, 2 ) ) * 60000;
			}
			return self::clip( $time );
		}
		// PHP also knows words such as "tomorrow".
		if ( ! preg_match( '/\d/', $text ) ) {
			return NAN;
		}
		try {
			$date = new \DateTimeImmutable( preg_replace( '/\s*\([^)]*\)$/', '', $text ), self::timezone() );
			return $date->getTimestamp() * 1000 + (int) $date->format( 'v' );
		} catch ( \Exception ) {
			return NAN;
		}
	}

	/** @param array{0: int, 1: int, 2: int, 3: int, 4: int, 5: int, 6: int} $parts Year, month from 0, day, hours, minutes, seconds, milliseconds. */
	public static function compose( array $parts, bool $utc ): int|float {
		[ $year, $month, $day, $hours, $minutes, $seconds, $milliseconds ] = $parts;

		$date = new \DateTimeImmutable( '2000-01-01 00:00:00', $utc ? new \DateTimeZone( 'UTC' ) : self::timezone() )
			->setDate( $year, $month + 1, $day )
			->setTime( $hours, $minutes, $seconds );
		return $date->getTimestamp() * 1000 + $milliseconds;
	}

	/** @return array{0: int, 1: int, 2: int, 3: int, 4: int, 5: int, 6: int} The same as for `compose()`, but the month from 1. */
	public function parts( bool $utc ): array {
		return array_map( intval( ... ), explode( ' ', $this->toPhp( $utc )->format( 'Y n j G i s v' ) ) );
	}
}
