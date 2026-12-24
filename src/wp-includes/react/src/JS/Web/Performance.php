<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Arr, Native, Nil, Obj, Rt, Web};

use function in_array, is_string;

/** `performance` */
final class Performance {
	public const METHODS = array(
		'clearMarks'       => 0,
		'clearMeasures'    => 0,
		'getEntries'       => 0,
		'getEntriesByName' => 1,
		'getEntriesByType' => 1,
		'mark'             => 1,
		'measure'          => 1,
		'now'              => 0,
		'toJSON'           => 0,
	);

	/** @var list<Obj> The marks and measures. */
	private static array $entries = array();

	public static function create(): Native {
		return new Native( self::class, self::METHODS, tag: 'Performance', constants: array( 'timeOrigin' => Web::timeOrigin() ), is_web: true );
	}

	public static function now(): float {
		return Web::now();
	}

	public static function toJSON( Native $self ): Obj {
		return new Obj( array( 'timeOrigin' => $self->get( 'timeOrigin' ) ) );
	}

	public static function mark( mixed $self, mixed $name = null, mixed $options = null ): Obj {
		$start = $options instanceof Obj ? $options->get( 'startTime' ) : null;
		return self::add( 'mark', $name, null === $start ? Web::now() : Rt::num( $start ), 0, $options );
	}

	/** The start and the end are the names of marks or times. */
	public static function measure( mixed $self, mixed $name = null, mixed $start = null, mixed $end = null ): Obj {
		$options  = $start instanceof Obj ? $start : null;
		$end      = $options ? $options->get( 'end' ) : $end;
		$duration = $options?->get( 'duration' );
		$start    = $options ? $options->get( 'start' ) : $start;
		$end      = match ( true ) {
			null !== $end => self::time( $end ),
			null !== $start && null !== $duration => self::time( $start ) + Rt::num( $duration ),
			default => Web::now(),
		};
		$start    = match ( true ) {
			null !== $start => self::time( $start ),
			null !== $duration => $end - Rt::num( $duration ),
			default => 0,
		};
		return self::add( 'measure', $name, $start, $end - $start, $options );
	}

	private static function time( mixed $mark ): int|float {
		if ( ! is_string( $mark ) ) {
			return Rt::num( $mark );
		}
		foreach ( array_reverse( self::$entries ) as $entry ) {
			if ( $mark === $entry->props['name'] && 'mark' === $entry->props['entryType'] ) {
				return $entry->props['startTime'];
			}
		}
		Rt::fail( 'SyntaxError', "The mark '$mark' does not exist." );
	}

	private static function add( string $type, mixed $name, int|float $start, int|float $duration, mixed $options ): Obj {
		$detail = $options instanceof Obj ? $options->get( 'detail' ) : null;
		$entry  = new Obj(
			array(
				'name'      => Rt::str( $name ),
				'entryType' => $type,
				'startTime' => $start,
				'duration'  => $duration,
				'detail'    => null === $detail ? Nil::Null : Copy::message( $detail )[0],
			)
		);

		self::$entries[] = $entry;
		return $entry;
	}

	/** @return list<Obj> */
	private static function find( ?string $name, ?string $type ): array {
		$found = array_values( array_filter( self::$entries, static fn ( Obj $entry ): bool => ( null === $name || $name === $entry->props['name'] ) && ( null === $type || $type === $entry->props['entryType'] ) ) );
		usort( $found, static fn ( Obj $a, Obj $b ): int => $a->props['startTime'] <=> $b->props['startTime'] );
		return $found;
	}

	public static function getEntries(): Arr {
		return new Arr( self::find( null, null ) );
	}

	public static function getEntriesByName( mixed $self, mixed $name = null, mixed $type = null ): Arr {
		return new Arr( self::find( Rt::str( $name ), null === $type ? null : Rt::str( $type ) ) );
	}

	public static function getEntriesByType( mixed $self, mixed $type = null ): Arr {
		return new Arr( self::find( null, Rt::str( $type ) ) );
	}

	public static function clearMarks( mixed $self, mixed $name = null ): void {
		self::clear( 'mark', $name );
	}

	public static function clearMeasures( mixed $self, mixed $name = null ): void {
		self::clear( 'measure', $name );
	}

	private static function clear( string $type, mixed $name ): void {
		$remove        = self::find( null === $name ? null : Rt::str( $name ), $type );
		self::$entries = array_values( array_filter( self::$entries, static fn ( Obj $entry ): bool => ! in_array( $entry, $remove, true ) ) );
	}
}
