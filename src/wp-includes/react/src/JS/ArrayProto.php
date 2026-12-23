<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `Array.prototype` */
final class ArrayProto {
	public const METHODS = array(
		'at'             => 1,
		'concat'         => 1,
		'copyWithin'     => 2,
		'entries'        => 0,
		'every'          => 1,
		'fill'           => 1,
		'filter'         => 1,
		'find'           => 1,
		'findIndex'      => 1,
		'findLast'       => 1,
		'findLastIndex'  => 1,
		'flat'           => 0,
		'flatMap'        => 1,
		'forEach'        => 1,
		'includes'       => 1,
		'indexOf'        => 1,
		'join'           => 1,
		'keys'           => 0,
		'lastIndexOf'    => 1,
		'map'            => 1,
		'pop'            => 0,
		'push'           => 1,
		'reduce'         => 1,
		'reduceRight'    => 1,
		'reverse'        => 0,
		'shift'          => 0,
		'slice'          => 2,
		'some'           => 1,
		'sort'           => 1,
		'splice'         => 2,
		'toReversed'     => 0,
		'toSorted'       => 1,
		'toSpliced'      => 2,
		'toString'       => 0,
		'toLocaleString' => 0,
		'unshift'        => 1,
		'values'         => 0,
		'with'           => 2,
	);

	/** @return list<mixed> */
	private static function items( mixed $self ): array {
		if ( $self instanceof Arr ) {
			return $self->list;
		}
		if ( is_string( $self ) ) {
			return Rt::list( $self );
		}
		$list   = array();
		$length = Rt::int( Rt::get( $self, 'length' ) );
		for ( $index = 0; $index < $length; $index++ ) {
			$list[] = Rt::get( $self, $index );
		}
		return $list;
	}

	private static function writable( mixed $self ): Arr {
		if ( ! $self instanceof Arr ) {
			Rt::fail( 'TypeError', 'This array method only works on arrays' );
		}
		$self->touch();
		return $self;
	}

	public static function callback( mixed $callback ): \Closure {
		if ( $callback instanceof Func ) {
			return $callback->call;
		}
		if ( ! $callback instanceof \Closure && ! $callback instanceof Proxy ) {
			Rt::fail( 'TypeError', Rt::describe( $callback ) . ' is not a function' );
		}
		return static fn ( $self, ...$arguments ) => Rt::call( $callback, $self, ...$arguments );
	}

	private static function position( mixed $value, int $length, int $default ): int {
		$index = Rt::int( $value, $default );
		return $index < 0 ? max( 0, $length + $index ) : min( $index, $length );
	}

	public static function at( mixed $self, mixed $index = null ): mixed {
		$items = self::items( $self );
		$index = Rt::int( $index );
		return $items[ $index < 0 ? count( $items ) + $index : $index ] ?? null;
	}

	public static function concat( mixed $self, mixed ...$values ): Arr {
		$list = self::items( $self );
		foreach ( $values as $value ) {
			if ( $value instanceof Arr ) {
				array_push( $list, ...$value->list );
			} else {
				$list[] = $value;
			}
		}
		return new Arr( $list );
	}

	public static function copyWithin( mixed $self, mixed $target = null, mixed $start = null, mixed $end = null ): Arr {
		$self   = self::writable( $self );
		$length = count( $self->list );
		$target = self::position( $target, $length, 0 );
		$start  = self::position( $start, $length, 0 );
		$part   = array_slice( $self->list, $start, max( 0, min( self::position( $end, $length, $length ) - $start, $length - $target ) ) );
		foreach ( $part as $index => $value ) {
			$self->list[ $target + $index ] = $value;
		}
		return $self;
	}

	public static function entries( mixed $self ): Gen {
		return Gen::from(
			( static function () use ( $self ) {
				foreach ( Rt::iterate( $self ) as $index => $value ) {
					yield new Arr( array( $index, $value ) );
				}
			} )()
		);
	}

	public static function keys( mixed $self ): Gen {
		return Gen::from( ( static fn () => yield from array_keys( self::items( $self ) ) )() );
	}

	public static function values( mixed $self ): Gen {
		return Gen::from(
			( static function () use ( $self ) {
				for ( $index = 0; $index < Rt::int( Rt::get( $self, 'length' ) ); $index++ ) {
					yield Rt::get( $self, $index );
				}
			} )()
		);
	}

	public static function every( mixed $self, mixed $callback = null, mixed $this_arg = null ): bool {
		$call = self::callback( $callback );
		foreach ( self::items( $self ) as $index => $value ) {
			if ( ! Rt::truthy( $call( $this_arg, $value, $index, $self ) ) ) {
				return false;
			}
		}
		return true;
	}

	public static function some( mixed $self, mixed $callback = null, mixed $this_arg = null ): bool {
		$call = self::callback( $callback );
		foreach ( self::items( $self ) as $index => $value ) {
			if ( Rt::truthy( $call( $this_arg, $value, $index, $self ) ) ) {
				return true;
			}
		}
		return false;
	}

	public static function fill( mixed $self, mixed $value = null, mixed $start = null, mixed $end = null ): Arr {
		$self   = self::writable( $self );
		$length = count( $self->list );
		for ( $index = self::position( $start, $length, 0 ), $stop = self::position( $end, $length, $length ); $index < $stop; $index++ ) {
			$self->list[ $index ] = $value;
		}
		return $self;
	}

	public static function filter( mixed $self, mixed $callback = null, mixed $this_arg = null ): Arr {
		$call = self::callback( $callback );
		$list = array();
		foreach ( self::items( $self ) as $index => $value ) {
			if ( Rt::truthy( $call( $this_arg, $value, $index, $self ) ) ) {
				$list[] = $value;
			}
		}
		return new Arr( $list );
	}

	/** @return array{0: int, 1: mixed} */
	private static function search( mixed $self, mixed $callback, mixed $this_arg, bool $backwards = false ): array {
		$call  = self::callback( $callback );
		$items = self::items( $self );
		foreach ( $backwards ? array_reverse( $items, true ) : $items as $index => $value ) {
			if ( Rt::truthy( $call( $this_arg, $value, $index, $self ) ) ) {
				return array( $index, $value );
			}
		}
		return array( -1, null );
	}

	public static function find( mixed $self, mixed $callback = null, mixed $this_arg = null ): mixed {
		return self::search( $self, $callback, $this_arg )[1];
	}

	public static function findIndex( mixed $self, mixed $callback = null, mixed $this_arg = null ): int {
		return self::search( $self, $callback, $this_arg )[0];
	}

	public static function findLast( mixed $self, mixed $callback = null, mixed $this_arg = null ): mixed {
		return self::search( $self, $callback, $this_arg, true )[1];
	}

	public static function findLastIndex( mixed $self, mixed $callback = null, mixed $this_arg = null ): int {
		return self::search( $self, $callback, $this_arg, true )[0];
	}

	private static function flatten( array $items, int $depth ): array {
		$list = array();
		foreach ( $items as $item ) {
			if ( $item instanceof Arr && $depth > 0 ) {
				array_push( $list, ...self::flatten( $item->list, $depth - 1 ) );
			} else {
				$list[] = $item;
			}
		}
		return $list;
	}

	public static function flat( mixed $self, mixed $depth = null ): Arr {
		return new Arr( self::flatten( self::items( $self ), Rt::int( $depth, 1 ) ) );
	}

	public static function flatMap( mixed $self, mixed $callback = null, mixed $this_arg = null ): Arr {
		return new Arr( self::flatten( self::map( $self, $callback, $this_arg )->list, 1 ) );
	}

	public static function forEach( mixed $self, mixed $callback = null, mixed $this_arg = null ): void {
		$call = self::callback( $callback );
		foreach ( self::items( $self ) as $index => $value ) {
			$call( $this_arg, $value, $index, $self );
		}
	}

	public static function includes( mixed $self, mixed $search = null, mixed $from = null ): bool {
		$items = self::items( $self );
		foreach ( $from ? array_slice( $items, self::position( $from, count( $items ), 0 ) ) : $items as $value ) {
			if ( Rt::sameZero( $value, $search ) ) {
				return true;
			}
		}
		return false;
	}

	public static function indexOf( mixed $self, mixed $search = null, mixed $from = null ): int {
		$items  = self::items( $self );
		$length = count( $items );
		for ( $index = self::position( $from, $length, 0 ); $index < $length; $index++ ) {
			if ( Rt::same( $items[ $index ], $search ) ) {
				return $index;
			}
		}
		return -1;
	}

	public static function lastIndexOf( mixed $self, mixed $search = null, mixed ...$from ): int {
		$items = self::items( $self );
		$start = $from ? Rt::int( $from[0] ) : count( $items ) - 1;
		for ( $index = $start < 0 ? count( $items ) + $start : min( $start, count( $items ) - 1 ); $index >= 0; $index-- ) {
			if ( Rt::same( $items[ $index ], $search ) ) {
				return $index;
			}
		}
		return -1;
	}

	public static function join( mixed $self, mixed $separator = null ): string {
		static $joining = array();
		// An array that contains itself.
		$id = is_object( $self ) ? spl_object_id( $self ) : 0;
		if ( isset( $joining[ $id ] ) ) {
			return '';
		}
		$joining[ $id ] = true;
		try {
			return implode(
				null === $separator ? ',' : Rt::str( $separator ),
				array_map( static fn ( mixed $value ): string => null === $value || Nil::Null === $value ? '' : Rt::str( $value ), self::items( $self ) )
			);
		} finally {
			unset( $joining[ $id ] );
		}
	}

	public static function map( mixed $self, mixed $callback = null, mixed $this_arg = null ): Arr {
		$call = self::callback( $callback );
		$list = array();
		foreach ( self::items( $self ) as $index => $value ) {
			$list[] = $call( $this_arg, $value, $index, $self );
		}
		return new Arr( $list );
	}

	public static function pop( mixed $self ): mixed {
		return array_pop( self::writable( $self )->list );
	}

	public static function push( mixed $self, mixed ...$values ): int {
		if ( ! $self instanceof Arr || $self->integrity ) {
			self::writable( $self );
		}
		foreach ( $values as $value ) {
			$self->list[] = $value;
		}
		return count( $self->list );
	}

	public static function reduce( mixed $self, mixed $callback = null, mixed ...$initial ): mixed {
		return self::fold( $self, self::items( $self ), $callback, $initial );
	}

	public static function reduceRight( mixed $self, mixed $callback = null, mixed ...$initial ): mixed {
		return self::fold( $self, array_reverse( self::items( $self ), true ), $callback, $initial );
	}

	private static function fold( mixed $self, array $items, mixed $callback, array $initial ): mixed {
		$call = self::callback( $callback );
		if ( $initial ) {
			$result = $initial[0];
		} elseif ( $items ) {
			$first  = array_key_first( $items );
			$result = $items[ $first ];
			unset( $items[ $first ] );
		} else {
			Rt::fail( 'TypeError', 'Reduce of empty array with no initial value' );
		}
		foreach ( $items as $index => $value ) {
			$result = $call( null, $result, $value, $index, $self );
		}
		return $result;
	}

	public static function reverse( mixed $self ): Arr {
		$self       = self::writable( $self );
		$self->list = array_reverse( $self->list );
		return $self;
	}

	public static function shift( mixed $self ): mixed {
		return array_shift( self::writable( $self )->list );
	}

	public static function slice( mixed $self, mixed $start = null, mixed $end = null ): Arr {
		$items  = self::items( $self );
		$length = count( $items );
		$start  = self::position( $start, $length, 0 );
		return new Arr( array_slice( $items, $start, max( 0, self::position( $end, $length, $length ) - $start ) ) );
	}

	private static function sorted( array $items, mixed $compare ): array {
		$defined = array_values( array_filter( $items, static fn ( mixed $item ): bool => null !== $item ) );
		if ( null === $compare ) {
			$strings = array_map( Rt::str( ... ), $defined );
			uasort( $strings, Str::compare( ... ) );
			$defined = array_map( static fn ( int $index ): mixed => $defined[ $index ], array_keys( $strings ) );
		} else {
			$call = self::callback( $compare );
			usort(
				$defined,
				static function ( mixed $a, mixed $b ) use ( $call ): int {
					$order = Rt::num( $call( null, $a, $b ) );
					return $order > 0 ? 1 : ( $order < 0 ? -1 : 0 );
				}
			);
		}
		return array_pad( $defined, count( $items ), null );
	}

	public static function sort( mixed $self, mixed $compare = null ): Arr {
		$self       = self::writable( $self );
		$self->list = self::sorted( $self->list, $compare );
		return $self;
	}

	public static function splice( mixed $self, mixed ...$arguments ): Arr {
		$self   = self::writable( $self );
		$length = count( $self->list );
		$start  = self::position( $arguments[0] ?? null, $length, 0 );
		$count  = match ( count( $arguments ) ) {
			0 => 0,
			1 => $length - $start,
			default => max( 0, min( Rt::int( $arguments[1] ), $length - $start ) ),
		};
		return new Arr( array_splice( $self->list, $start, $count, array_slice( $arguments, 2 ) ) );
	}

	public static function toReversed( mixed $self ): Arr {
		return new Arr( array_reverse( self::items( $self ) ) );
	}

	public static function toSorted( mixed $self, mixed $compare = null ): Arr {
		return new Arr( self::sorted( self::items( $self ), $compare ) );
	}

	public static function toSpliced( mixed $self, mixed ...$arguments ): Arr {
		$copy = new Arr( self::items( $self ) );
		self::splice( $copy, ...$arguments );
		return $copy;
	}

	public static function toString( mixed $self ): string {
		return self::join( $self );
	}

	public static function toLocaleString( mixed $self, mixed ...$arguments ): string {
		return implode(
			',',
			array_map(
				static fn ( mixed $value ): string => null === $value || Nil::Null === $value ? '' : Rt::str( Rt::invoke( $value, 'toLocaleString', ...$arguments ) ),
				self::items( $self )
			)
		);
	}

	public static function unshift( mixed $self, mixed ...$values ): int {
		return array_unshift( self::writable( $self )->list, ...$values );
	}

	public static function with( mixed $self, mixed $index = null, mixed $value = null ): Arr {
		$items = self::items( $self );
		$index = Rt::int( $index );
		$index = $index < 0 ? count( $items ) + $index : $index;
		if ( $index < 0 || $index >= count( $items ) ) {
			Rt::fail( 'RangeError', 'Invalid index : ' . $index );
		}
		$items[ $index ] = $value;
		return new Arr( $items );
	}
}
