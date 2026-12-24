<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `Date` and `Date.prototype` */
final class DateProto {
	public const STATIC_METHODS = array(
		'now'   => 0,
		'parse' => 1,
		'UTC'   => 7,
	);

	private const PARTS = array(
		'FullYear'     => 0,
		'Month'        => 1,
		'Date'         => 2,
		'Hours'        => 3,
		'Minutes'      => 4,
		'Seconds'      => 5,
		'Milliseconds' => 6,
	);

	public static function methods(): array {
		$methods = array(
			'getTime'            => 0,
			'setTime'            => 1,
			'valueOf'            => 0,
			'getTimezoneOffset'  => 0,
			'getDay'             => 0,
			'getUTCDay'          => 0,
			'toISOString'        => 0,
			'toJSON'             => 1,
			'toString'           => 0,
			'toDateString'       => 0,
			'toTimeString'       => 0,
			'toUTCString'        => 0,
			'toLocaleString'     => 0,
			'toLocaleDateString' => 0,
			'toLocaleTimeString' => 0,
		);
		foreach ( self::PARTS as $part => $_ ) {
			$methods += array(
				"get$part"    => 0,
				"getUTC$part" => 0,
				"set$part"    => 1,
				"setUTC$part" => 1,
			);
		}
		return $methods;
	}

	/** Reads and changes the parts of a date, such as `getMonth()`. */
	public static function __callStatic( string $name, array $arguments ): int|float {
		preg_match( '/^(get|set)(UTC)?(\w+)$/', $name, $match );
		$self  = $arguments[0];
		$utc   = 'UTC' === $match[2];
		$index = self::PARTS[ $match[3] ];
		$set   = 'set' === $match[1];
		if ( ! is_finite( $self->time ) && ! ( $set && 0 === $index ) ) {
			return NAN;
		}
		$parts = is_finite( $self->time ) ? $self->parts( $utc ) : array( 1970, 1, 1, 0, 0, 0, 0 );
		--$parts[1];
		if ( ! $set ) {
			return $parts[ $index ];
		}
		foreach ( array_slice( $arguments, 1 ) as $offset => $value ) {
			$value = Rt::num( $value );
			if ( ! is_finite( $value ) ) {
				return $self->time = NAN;
			}
			$parts[ $index + $offset ] = (int) $value;
		}
		return $self->time = DateObj::clip( DateObj::compose( $parts, $utc ) );
	}

	/** Creates a date from the arguments of `new Date()`. */
	public static function construct( Obj $target, mixed ...$arguments ): DateObj {
		$first = $arguments[0] ?? null;
		if ( ! $arguments ) {
			$time = DateObj::now();
		} elseif ( count( $arguments ) > 1 ) {
			$time = self::fromParts( $arguments, false );
		} elseif ( $first instanceof DateObj ) {
			$time = $first->time;
		} else {
			$first = Rt::primitive( $first );
			$time  = is_string( $first ) ? DateObj::parse( $first ) : DateObj::clip( Rt::num( $first ) );
		}
		return new DateObj( $time, Rt::targetPrototype( $target ) );
	}

	private static function fromParts( array $arguments, bool $utc ): int|float {
		$parts = array( 1970, 0, 1, 0, 0, 0, 0 );
		foreach ( array_slice( $arguments, 0, 7 ) as $index => $value ) {
			$value = Rt::num( $value );
			if ( ! is_finite( $value ) ) {
				return NAN;
			}
			$parts[ $index ] = (int) $value;
		}
		if ( $parts[0] >= 0 && $parts[0] <= 99 ) {
			$parts[0] += 1900;
		}
		return DateObj::clip( DateObj::compose( $parts, $utc ) );
	}

	public static function now( mixed $self ): int {
		return DateObj::now();
	}

	public static function parse( mixed $self, mixed $text = null ): int|float {
		return DateObj::parse( Rt::str( $text ) );
	}

	public static function UTC( mixed $self, mixed ...$arguments ): int|float {
		return self::fromParts( $arguments, true );
	}

	public static function getTime( DateObj $self ): int|float {
		return $self->time;
	}

	public static function valueOf( DateObj $self ): int|float {
		return $self->time;
	}

	public static function setTime( DateObj $self, mixed $time = null ): int|float {
		return $self->time = DateObj::clip( Rt::num( $time ) );
	}

	public static function getTimezoneOffset( DateObj $self ): int|float {
		return is_finite( $self->time ) ? Rt::norm( -$self->toPhp()->getOffset() / 60 ) : NAN;
	}

	public static function getDay( DateObj $self ): int|float {
		return is_finite( $self->time ) ? (int) $self->toPhp()->format( 'w' ) : NAN;
	}

	public static function getUTCDay( DateObj $self ): int|float {
		return is_finite( $self->time ) ? (int) $self->toPhp( true )->format( 'w' ) : NAN;
	}

	private static function format( DateObj $self, string $format, bool $utc = false ): string {
		return is_finite( $self->time ) ? $self->toPhp( $utc )->format( $format ) : 'Invalid Date';
	}

	public static function toISOString( DateObj $self ): string {
		return is_finite( $self->time ) ? self::format( $self, 'Y-m-d\TH:i:s.v\Z', true ) : Rt::fail( 'RangeError', 'Invalid time value' );
	}

	public static function toJSON( DateObj $self ): string|Nil {
		return is_finite( $self->time ) ? self::toISOString( $self ) : Nil::Null;
	}

	public static function toString( DateObj $self ): string {
		return self::format( $self, 'D M d Y H:i:s \G\M\TO' ) . ( is_finite( $self->time ) ? ' (' . Intl::zoneName( $self->toPhp() ) . ')' : '' );
	}

	public static function toDateString( DateObj $self ): string {
		return self::format( $self, 'D M d Y' );
	}

	public static function toTimeString( DateObj $self ): string {
		return substr( self::toString( $self ), 16 );
	}

	public static function toUTCString( DateObj $self ): string {
		return self::format( $self, 'D, d M Y H:i:s \G\M\T', true );
	}

	public static function toLocaleString( DateObj $self, mixed $locales = null, mixed $options = null ): string {
		return Intl::formatDate( $self, $locales, $options, 'any', 'all' );
	}

	public static function toLocaleDateString( DateObj $self, mixed $locales = null, mixed $options = null ): string {
		return Intl::formatDate( $self, $locales, $options, 'date', 'date' );
	}

	public static function toLocaleTimeString( DateObj $self, mixed $locales = null, mixed $options = null ): string {
		return Intl::formatDate( $self, $locales, $options, 'time', 'time' );
	}
}
