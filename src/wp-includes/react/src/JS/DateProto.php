<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use WordPress\React\JS\Intl\DateTimeFormatProto;

use function array_slice, count, in_array, is_float, is_string, preg_match, substr;

/** `Date` and `Date.prototype` */
final class DateProto extends Builtin {
	public const LENGTH         = 7;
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

	public const METHODS        = array(
		'getDate'            => 0,
		'getDay'             => 0,
		'getFullYear'        => 0,
		'getHours'           => 0,
		'getMilliseconds'    => 0,
		'getMinutes'         => 0,
		'getMonth'           => 0,
		'getSeconds'         => 0,
		'getTime'            => 0,
		'getTimezoneOffset'  => 0,
		'getUTCDate'         => 0,
		'getUTCDay'          => 0,
		'getUTCFullYear'     => 0,
		'getUTCHours'        => 0,
		'getUTCMilliseconds' => 0,
		'getUTCMinutes'      => 0,
		'getUTCMonth'        => 0,
		'getUTCSeconds'      => 0,
		'getYear'            => 0,
		'setDate'            => 1,
		'setFullYear'        => 3,
		'setHours'           => 4,
		'setMilliseconds'    => 1,
		'setMinutes'         => 3,
		'setMonth'           => 2,
		'setSeconds'         => 2,
		'setTime'            => 1,
		'setUTCDate'         => 1,
		'setUTCFullYear'     => 3,
		'setUTCHours'        => 4,
		'setUTCMilliseconds' => 1,
		'setUTCMinutes'      => 3,
		'setUTCMonth'        => 2,
		'setUTCSeconds'      => 2,
		'setYear'            => 1,
		'toDateString'       => 0,
		'toISOString'        => 0,
		'toJSON'             => 1,
		'toLocaleDateString' => 0,
		'toLocaleString'     => 0,
		'toLocaleTimeString' => 0,
		'toString'           => 0,
		'toTimeString'       => 0,
		'toUTCString'        => 0,
		'valueOf'            => 0,
	);

	/** Reads and changes the parts of a date, such as `getMonth()`. */
	public static function __callStatic( string $name, array $arguments ): int|float {
		preg_match( '/^(get|set)(UTC)?(\w+)$/', $name, $match );
		$self  = $arguments[0];
		$utc   = 'UTC' === $match[2];
		$index = self::PARTS[ $match[3] ];
		$set   = 'set' === $match[1];
		// The values come first, because their `valueOf()` can change the date.
		$time   = $self instanceof DateObj ? $self->time : Rt::fail( 'TypeError', 'this is not a Date object.' );
		$values = $set ? array_map( Rt::num( ... ), array_slice( $arguments, 1, self::METHODS[ $name ] ) ) : array();
		if ( ! is_finite( $time ) && ! ( $set && 0 === $index ) ) {
			return NAN;
		}
		$parts = is_finite( $time ) ? new DateObj( $time )->parts( $utc ) : array( 1970, 1, 1, 0, 0, 0, 0 );
		--$parts[1];
		if ( ! $set ) {
			return $parts[ $index ];
		}
		foreach ( $values ? $values : array( NAN ) as $offset => $value ) {
			if ( ! is_finite( $value ) ) {
				return $self->time = NAN;
			}
			$parts[ $index + $offset ] = (int) $value;
		}
		return $self->time = DateObj::clip( DateObj::compose( $parts, $utc ) );
	}

	public static function setUp( Obj $proto ): void {
		$proto->define( 'toGMTString', $proto->get( 'toUTCString' ), Obj::NOT_ENUMERABLE );
		$proto->define( Sym::wellKnown( 'toPrimitive' )->key, new Func( self::toPrimitive( ... ), '[Symbol.toPrimitive]', 1, is_arrow: true ), Obj::NOT_ENUMERABLE | Obj::NOT_WRITABLE );
	}

	public static function convert(): string {
		return self::toString( new DateObj( DateObj::now() ) );
	}

	/** `Date.prototype[ Symbol.toPrimitive ]` */
	public static function toPrimitive( mixed $self, mixed $hint = null ): mixed {
		if ( ! $self instanceof Obj || ! in_array( $hint, array( 'default', 'string', 'number' ), true ) ) {
			Rt::fail( 'TypeError', 'Invalid hint: ' . Rt::display( $hint ) );
		}
		return Rt::ordinaryPrimitive( $self, 'number' === $hint ? 'number' : 'string' );
	}

	/** Creates a date from the arguments of `new Date()`. */
	public static function make( Obj $target, mixed ...$arguments ): DateObj {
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
		return new DateObj( $time, Rt::targetPrototype( $target, 'Date' ) );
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

	public static function toJSON( mixed $self ): mixed {
		$self = Rt::object( $self );
		$time = Rt::primitive( $self, 'number' );
		return is_float( $time ) && ! is_finite( $time ) ? Nil::Null : Rt::invoke( $self, 'toISOString' );
	}

	public static function getYear( DateObj $self ): int|float {
		return is_finite( $self->time ) ? $self->parts( false )[0] - 1900 : NAN;
	}

	public static function setYear( DateObj $self, mixed $year = null ): int|float {
		$year = Rt::num( $year );
		if ( ! is_finite( $year ) ) {
			return $self->time = NAN;
		}
		$year = Rt::int( $year );
		return self::setFullYear( $self, $year >= 0 && $year <= 99 ? 1900 + $year : $year );
	}

	public static function toString( DateObj $self ): string {
		return self::format( $self, 'D M d Y H:i:s \G\M\TO' ) . ( is_finite( $self->time ) ? ' (' . DateTimeFormatProto::zoneName( $self->toPhp() ) . ')' : '' );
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
		return DateTimeFormatProto::toText( $self, $locales, $options, 'any', 'all' );
	}

	public static function toLocaleDateString( DateObj $self, mixed $locales = null, mixed $options = null ): string {
		return DateTimeFormatProto::toText( $self, $locales, $options, 'date', 'date' );
	}

	public static function toLocaleTimeString( DateObj $self, mixed $locales = null, mixed $options = null ): string {
		return DateTimeFormatProto::toText( $self, $locales, $options, 'time', 'time' );
	}
}
