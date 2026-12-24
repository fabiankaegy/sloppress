<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function array_key_exists, array_slice, count, implode, is_float, is_int, is_string, max, min;

/**
 * `Array`
 *
 * The methods work on everything with a length. Items of ordinary arrays are read directly from `Arr::$list`.
 */
final class ArrayProto extends Builtin {
	public const LENGTH         = 1;
	public const METHODS        = array(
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
		'toLocaleString' => 0,
		'toReversed'     => 0,
		'toSorted'       => 1,
		'toSpliced'      => 2,
		'toString'       => 0,
		'unshift'        => 1,
		'values'         => 0,
		'with'           => 2,
	);
	public const STATIC_METHODS = array(
		'from'      => 1,
		'fromAsync' => 1,
		'isArray'   => 1,
		'of'        => 0,
	);
	public const SYMBOLS        = array( 'iterator' => 'values' );
	public const SPECIES        = true;

	private const MAX = 9007199254740991;

	public static function setUp( Obj $proto ): void {
		$proto->define( 'length', 0, Obj::NOT_ENUMERABLE | Obj::NOT_CONFIGURABLE );
		$proto->define( Sym::wellKnown( 'unscopables' )->key, Obj::bare( array_fill_keys( array( 'at', 'copyWithin', 'entries', 'fill', 'find', 'findIndex', 'findLast', 'findLastIndex', 'flat', 'flatMap', 'includes', 'keys', 'toReversed', 'toSorted', 'toSpliced', 'values' ), true ) ), Obj::NOT_ENUMERABLE | Obj::NOT_WRITABLE );
	}

	// `Array`

	public static function make( ?Obj $target, mixed ...$items ): Arr {
		$proto = $target && Realm::intrinsic( 'Array' ) !== $target ? Rt::targetPrototype( $target, 'Array' ) : null;
		if ( 1 === count( $items ) && ( is_int( $items[0] ) || is_float( $items[0] ) ) ) {
			$array = Arr::ofLength( $items[0] >= 0 && $items[0] <= 4294967295 && NumberProto::isInteger( null, $items[0] ) ? (int) $items[0] : Rt::fail( 'RangeError', 'Invalid array length' ) );
		} else {
			$array = new Arr( $items );
		}
		if ( $proto ) {
			$array->proto = $proto;
		}
		return $array;
	}

	public static function convert( mixed $self, mixed ...$items ): Arr {
		return self::make( null, ...$items );
	}

	public static function isArray( mixed $self, mixed $value = null ): bool {
		while ( $value instanceof Proxy ) {
			$value = $value->target ?? Rt::fail( 'TypeError', "Cannot perform 'IsArray' on a proxy that has been revoked" );
		}
		return $value instanceof Arr || ( Realm::$array === $value && null !== $value );
	}

	public static function of( mixed $self, mixed ...$values ): Obj {
		if ( ! Rt::isConstructor( $self ) || Realm::intrinsic( 'Array' ) === $self ) {
			return new Arr( $values );
		}
		$array = Rt::construct( $self, array( count( $values ) ) );
		foreach ( $values as $index => $value ) {
			$array->define( $index, $value );
		}
		$array->set( 'length', count( $values ) );
		return $array;
	}

	public static function from( mixed $self, mixed $source = null, mixed $callback = null, mixed $this_arg = null ): Obj {
		$is_custom = Rt::isConstructor( $self ) && Realm::intrinsic( 'Array' ) !== $self;
		$call      = null === $callback ? null : self::callback( $callback );
		if ( ! $is_custom && ! $call && ( is_string( $source ) || $source instanceof Arr || $source instanceof Gen ) ) {
			return new Arr( Rt::list( $source ) );
		}
		if ( null === $source || Nil::Null === $source ) {
			Rt::fail( 'TypeError', Rt::str( $source ) . ' is not iterable' );
		}
		if ( Rt::getMethod( $source, Sym::wellKnown( 'iterator' )->key ) ) {
			$array = $is_custom ? Rt::construct( $self ) : new Arr();
			$items = Rt::iterate( $source );
			$index = 0;
			foreach ( $items as $value ) {
				try {
					$array->define( $index, $call ? $call( $this_arg, $value, $index ) : $value );
				} catch ( \Throwable $error ) {
					Rt::abort( $items, $error );
				}
				++$index;
			}
			$array->set( 'length', $index );
			return $array;
		}
		$source = Rt::object( $source );
		$length = Rt::length( $source->get( 'length' ) );
		$array  = $is_custom ? Rt::construct( $self, array( $length ) ) : new Arr();
		for ( $index = 0; $index < $length; $index++ ) {
			$value = $source->get( $index );
			$array->define( $index, $call ? $call( $this_arg, $value, $index ) : $value );
		}
		$array->set( 'length', $length );
		return $array;
	}

	public static function fromAsync( mixed $self, mixed $source = null, mixed $callback = null, mixed $this_arg = null ): Promise {
		return Promise::async(
			static function () use ( $self, $source, $callback, $this_arg ): Obj {
				$call      = null === $callback ? null : self::callback( $callback );
				$is_custom = Rt::isConstructor( $self ) && Realm::intrinsic( 'Array' ) !== $self;
				if ( null === $source || Nil::Null === $source ) {
					Rt::fail( 'TypeError', Rt::str( $source ) . ' is not iterable' );
				}
				$is_async = (bool) Rt::getMethod( $source, Sym::wellKnown( 'asyncIterator' )->key );
				$add      = static function ( Obj $array, int $index, mixed $value ) use ( $call, $this_arg ): void {
					$array->define( $index, $call ? Promise::await( $call( $this_arg, $value, $index ) ) : $value );
				};
				$index    = 0;
				if ( $is_async || Rt::getMethod( $source, Sym::wellKnown( 'iterator' )->key ) ) {
					$items = AsyncGen::iterate( $source );
					$items->current();
					$array = $is_custom ? Rt::construct( $self ) : new Arr();
					foreach ( $items as $value ) {
						try {
							$add( $array, $index++, $value );
						} catch ( \Throwable $error ) {
							Rt::abort( $items, $error );
						}
					}
				} else {
					$source = Rt::object( $source );
					$length = Rt::length( $source->get( 'length' ) );
					$array  = $is_custom ? Rt::construct( $self, array( $length ) ) : new Arr();
					for ( ; $index < $length; $index++ ) {
						$add( $array, $index, Promise::await( $source->get( $index ) ) );
					}
				}
				$array->set( 'length', $index );
				return $array;
			}
		);
	}

	// `Array.prototype`

	private static function length( Obj $self ): int {
		return $self instanceof Arr || $self instanceof TypedArray ? $self->length() : Rt::length( $self->get( 'length' ) );
	}

	public static function callback( mixed $callback ): \Closure {
		if ( $callback instanceof Func ) {
			return $callback->call;
		}
		if ( ! Rt::callable( $callback ) ) {
			Rt::fail( 'TypeError', Rt::describe( $callback ) . ' is not a function' );
		}
		return Rt::callee( $callback );
	}

	/** Whether it has an item. A typed array never has holes, and has `undefined` where its buffer became too small. */
	private static function hasItem( Obj $self, int $index ): bool {
		return $self instanceof TypedArray || $self->has( $index );
	}

	/** Goes through the items, without holes. */
	private static function each( Obj $self, int $length ): \Generator {
		for ( $index = 0; $index < $length; $index++ ) {
			if ( $self instanceof Arr && isset( $self->list[ $index ] ) ) {
				yield $index => $self->list[ $index ];
			} elseif ( self::hasItem( $self, $index ) ) {
				yield $index => $self->get( $index );
			}
		}
	}

	/** Creates the array for the result of a method, which can be of another class. */
	private static function create( Obj $self, int $length ): Obj {
		if ( ! self::isArray( null, $self ) ) {
			return $length > 4294967295 ? Rt::fail( 'RangeError', 'Invalid array length' ) : new Arr();
		}
		$array       = Realm::intrinsic( 'Array' );
		$constructor = $self->get( 'constructor' );
		if ( $constructor instanceof Obj ) {
			$constructor = $constructor->get( Sym::wellKnown( 'species' )->key );
			$constructor = Nil::Null === $constructor ? null : $constructor;
		}
		if ( null === $constructor || $constructor === $array ) {
			return new Arr();
		}
		return Rt::isConstructor( $constructor ) ? Rt::construct( $constructor, array( $length ) ) : Rt::fail( 'TypeError', 'object.constructor[Symbol.species] is not a constructor' );
	}

	/**
	 * Whether a method can change `$list` directly.
	 *
	 * @phpstan-assert-if-true Arr $self
	 */
	private static function isPlain( Obj $self ): bool {
		return $self instanceof Arr && $self->isPlain();
	}

	public static function at( mixed $self, mixed $index = null ): mixed {
		$self   = Rt::object( $self );
		$length = self::length( $self );
		$index  = Rt::int( $index );
		$index  = $index < 0 ? $length + $index : $index;
		return $index < 0 || $index >= $length ? null : $self->get( $index );
	}

	public static function concat( mixed $self, mixed ...$values ): Obj {
		$self   = Rt::object( $self );
		$result = self::create( $self, 0 );
		$next   = 0;
		foreach ( array( $self, ...$values ) as $value ) {
			if ( ! $value instanceof Obj ) {
				$spread = false;
			} else {
				$spread = $value->get( Sym::wellKnown( 'isConcatSpreadable' )->key );
				$spread = null === $spread ? self::isArray( null, $value ) : Rt::truthy( $spread );
			}
			$length = $spread ? self::length( $value ) : 1;
			if ( $next + $length > self::MAX ) {
				Rt::fail( 'TypeError', 'The array is too long' );
			}
			if ( ! $spread ) {
				$result->define( $next, $value );
			} elseif ( self::isPlain( $value ) && self::isPlain( $result ) && count( $result->list ) === $next ) {
				array_push( $result->list, ...$value->list );
			} else {
				foreach ( self::each( $value, $length ) as $index => $item ) {
					$result->define( $next + $index, $item );
				}
			}
			$next += $length;
		}
		if ( ! $result instanceof Arr || $result->length() !== $next ) {
			$result->set( 'length', $next );
		}
		return $result;
	}

	/** Moves items, and the holes between them. */
	private static function move( Obj $self, int $from, int $to ): void {
		if ( $self->has( $from ) ) {
			$self->set( $to, $self->get( $from ) );
		} else {
			$self->delete( $to );
		}
	}

	public static function copyWithin( mixed $self, mixed $target = null, mixed $start = null, mixed $end = null ): Obj {
		$self   = Rt::object( $self );
		$length = self::length( $self );
		$to     = Rt::position( $target, $length );
		$from   = Rt::position( $start, $length );
		$count  = min( Rt::position( $end, $length, $length ) - $from, $length - $to );
		if ( $from < $to && $to < $from + $count ) {
			for ( $index = $count - 1; $index >= 0; $index-- ) {
				self::move( $self, $from + $index, $to + $index );
			}
		} else {
			for ( $index = 0; $index < $count; $index++ ) {
				self::move( $self, $from + $index, $to + $index );
			}
		}
		return $self;
	}

	/** Creates an iterator. */
	private static function iterator( mixed $self, \Closure $value ): Gen {
		$self = Rt::object( $self );
		return Gen::native(
			'Array Iterator',
			static function () use ( $self, $value ): \Generator {
				for ( $index = 0; $index < ( $self instanceof TypedArray ? $self->validate()->length() : self::length( $self ) ); $index++ ) {
					yield $value( $self, $index );
				}
			}
		);
	}

	public static function entries( mixed $self ): Gen {
		return self::iterator( $self, static fn ( Obj $self, int $index ): Arr => new Arr( array( $index, $self->get( $index ) ) ) );
	}

	public static function keys( mixed $self ): Gen {
		return self::iterator( $self, static fn ( Obj $self, int $index ): int => $index );
	}

	public static function values( mixed $self ): Gen {
		return self::iterator( $self, static fn ( Obj $self, int $index ): mixed => $self->get( $index ) );
	}

	public static function every( mixed $self, mixed $callback = null, mixed $this_arg = null ): bool {
		$self   = Rt::object( $self );
		$length = self::length( $self );
		$call   = self::callback( $callback );
		foreach ( self::each( $self, $length ) as $index => $value ) {
			if ( ! Rt::truthy( $call( $this_arg, $value, $index, $self ) ) ) {
				return false;
			}
		}
		return true;
	}

	public static function some( mixed $self, mixed $callback = null, mixed $this_arg = null ): bool {
		$self   = Rt::object( $self );
		$length = self::length( $self );
		$call   = self::callback( $callback );
		foreach ( self::each( $self, $length ) as $index => $value ) {
			if ( Rt::truthy( $call( $this_arg, $value, $index, $self ) ) ) {
				return true;
			}
		}
		return false;
	}

	public static function fill( mixed $self, mixed $value = null, mixed $start = null, mixed $end = null ): Obj {
		$self   = Rt::object( $self );
		$length = self::length( $self );
		$index  = Rt::position( $start, $length );
		$end    = Rt::position( $end, $length, $length );
		if ( 0 === $index && $end === $length && $self instanceof Arr && ! $self->integrity && ! $self->attributes && ! array_filter( $self->props, static fn ( mixed $item ): bool => $item instanceof Accessor ) && $length < 1000000 ) {
			// This also is the way to get rid of the holes of `new Array( length )`.
			$self->resize( 0 );
			$self->list = $length ? array_fill( 0, $length, $value ) : array();
			return $self;
		}
		for ( ; $index < $end; $index++ ) {
			$self->set( $index, $value );
		}
		return $self;
	}

	public static function filter( mixed $self, mixed $callback = null, mixed $this_arg = null ): Obj {
		$self   = Rt::object( $self );
		$length = self::length( $self );
		$call   = self::callback( $callback );
		$result = self::create( $self, 0 );
		$next   = 0;
		$plain  = $result instanceof Arr && $result->isPlain();
		foreach ( self::each( $self, $length ) as $index => $value ) {
			$keep = $call( $this_arg, $value, $index, $self );
			if ( true === $keep || Rt::truthy( $keep ) ) {
				$plain ? $result->list[] = $value : $result->define( $next++, $value );
			}
		}
		return $result;
	}

	/** @return array{0: int, 1: mixed} */
	private static function search( mixed $self, mixed $callback, mixed $this_arg, bool $backwards = false ): array {
		$self   = Rt::object( $self );
		$length = self::length( $self );
		$call   = self::callback( $callback );
		for ( $step = 0; $step < $length; $step++ ) {
			$index = $backwards ? $length - 1 - $step : $step;
			$value = $self->get( $index );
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

	/** Adds items, and the items of arrays in them, to an array. */
	private static function flatten( Obj $result, int $next, Obj $source, int $length, int $depth, ?\Closure $map = null ): int {
		foreach ( self::each( $source, $length ) as $index => $value ) {
			if ( $map ) {
				$value = $map( $value, $index );
			}
			if ( $depth > 0 && self::isArray( null, $value ) ) {
				$next = self::flatten( $result, $next, $value, self::length( $value ), $depth - 1 );
			} else {
				$result->define( $next++, $value );
			}
		}
		return $next;
	}

	public static function flat( mixed $self, mixed $depth = null ): Obj {
		$self   = Rt::object( $self );
		$length = self::length( $self );
		$depth  = Rt::int( $depth, 1 );
		$result = self::create( $self, 0 );
		self::flatten( $result, 0, $self, $length, $depth );
		return $result;
	}

	public static function flatMap( mixed $self, mixed $callback = null, mixed $this_arg = null ): Obj {
		$self   = Rt::object( $self );
		$length = self::length( $self );
		$call   = self::callback( $callback );
		$result = self::create( $self, 0 );
		self::flatten( $result, 0, $self, $length, 1, static fn ( mixed $value, int $index ): mixed => $call( $this_arg, $value, $index, $self ) );
		return $result;
	}

	public static function forEach( mixed $self, mixed $callback = null, mixed $this_arg = null ): void {
		$self   = Rt::object( $self );
		$length = self::length( $self );
		$call   = self::callback( $callback );
		foreach ( self::each( $self, $length ) as $index => $value ) {
			$call( $this_arg, $value, $index, $self );
		}
	}

	public static function includes( mixed $self, mixed $search = null, mixed $from = null ): bool {
		$self   = Rt::object( $self );
		$length = self::length( $self );
		for ( $index = $length ? Rt::position( $from, $length ) : 0; $index < $length; $index++ ) {
			if ( Rt::sameZero( $self->get( $index ), $search ) ) {
				return true;
			}
		}
		return false;
	}

	public static function indexOf( mixed $self, mixed $search = null, mixed $from = null ): int {
		$self   = Rt::object( $self );
		$length = self::length( $self );
		for ( $index = $length ? Rt::position( $from, $length ) : 0; $index < $length; $index++ ) {
			if ( $self->has( $index ) && Rt::same( $self->get( $index ), $search ) ) {
				return $index;
			}
		}
		return -1;
	}

	public static function lastIndexOf( mixed $self, mixed $search = null, mixed ...$from ): int {
		$self   = Rt::object( $self );
		$length = self::length( $self );
		if ( ! $length ) {
			return -1;
		}
		$start = $from ? Rt::int( Rt::num( $from[0] ) ) : $length - 1;
		for ( $index = $start < 0 ? $length + $start : min( $start, $length - 1 ); $index >= 0; $index-- ) {
			if ( $self->has( $index ) && Rt::same( $self->get( $index ), $search ) ) {
				return $index;
			}
		}
		return -1;
	}

	/** @var array<int, true> The arrays that are being joined, because one can contain itself. */
	private static array $joining = array();

	public static function join( mixed $self, mixed $separator = null ): string {
		$self      = Rt::object( $self );
		$length    = self::length( $self );
		$separator = null === $separator ? ',' : Rt::str( $separator );
		return self::combine( $self, $length, $separator, static fn ( mixed $value ): string => is_string( $value ) ? $value : Rt::str( $value ) );
	}

	private static function combine( Obj $self, int $length, string $separator, \Closure $text ): string {
		$id = spl_object_id( $self );
		if ( isset( self::$joining[ $id ] ) ) {
			return '';
		}
		self::$joining[ $id ] = true;
		try {
			$parts = array();
			for ( $index = 0; $index < $length; $index++ ) {
				$value   = $self->get( $index );
				$parts[] = null === $value || Nil::Null === $value ? '' : $text( $value );
			}
			return implode( $separator, $parts );
		} finally {
			unset( self::$joining[ $id ] );
		}
	}

	public static function map( mixed $self, mixed $callback = null, mixed $this_arg = null ): Obj {
		$self   = Rt::object( $self );
		$length = self::length( $self );
		$call   = self::callback( $callback );
		$result = self::create( $self, $length );
		if ( $result instanceof Arr && $self instanceof Arr && $self->isPlain() && $result->isPlain() ) {
			for ( $index = 0; $index < $length && array_key_exists( $index, $self->list ); $index++ ) {
				$result->list[] = $call( $this_arg, $self->list[ $index ], $index, $self );
			}
			if ( $index === $length ) {
				return $result;
			}
			// The callback made it shorter.
			for ( ; $index < $length; $index++ ) {
				if ( $self->has( $index ) ) {
					$result->define( $index, $call( $this_arg, $self->get( $index ), $index, $self ) );
				}
			}
		} else {
			foreach ( self::each( $self, $length ) as $index => $value ) {
				$result->define( $index, $call( $this_arg, $value, $index, $self ) );
			}
		}
		if ( $result instanceof Arr && $result->length() < $length ) {
			$result->resize( $length );
		}
		return $result;
	}

	public static function pop( mixed $self ): mixed {
		$self = Rt::object( $self );
		if ( self::isPlain( $self ) ) {
			return array_pop( $self->list );
		}
		$length = self::length( $self );
		if ( 0 === $length ) {
			$self->set( 'length', 0 );
			return null;
		}
		$value = $self->get( $length - 1 );
		$self->delete( $length - 1 );
		$self->set( 'length', $length - 1 );
		return $value;
	}

	public static function push( mixed $self, mixed ...$values ): int {
		if ( $self instanceof Arr && $self->isPlain() ) {
			foreach ( $values as $value ) {
				$self->list[] = $value;
			}
			return count( $self->list );
		}
		$self   = Rt::object( $self );
		$length = self::length( $self );
		if ( $length + count( $values ) > self::MAX ) {
			Rt::fail( 'TypeError', 'The array is too long' );
		}
		foreach ( $values as $value ) {
			$self->set( $length++, $value );
		}
		$self->set( 'length', $length );
		return $length;
	}

	public static function reduce( mixed $self, mixed $callback = null, mixed ...$initial ): mixed {
		return self::fold( $self, $callback, $initial, false );
	}

	public static function reduceRight( mixed $self, mixed $callback = null, mixed ...$initial ): mixed {
		return self::fold( $self, $callback, $initial, true );
	}

	private static function fold( mixed $self, mixed $callback, array $initial, bool $backwards ): mixed {
		$self   = Rt::object( $self );
		$length = self::length( $self );
		$call   = self::callback( $callback );
		$found  = (bool) $initial;
		$result = $initial[0] ?? null;
		for ( $step = 0; $step < $length; $step++ ) {
			$index = $backwards ? $length - 1 - $step : $step;
			if ( ! self::hasItem( $self, $index ) ) {
				continue;
			}
			$value = $self->get( $index );
			if ( $found ) {
				$result = $call( null, $result, $value, $index, $self );
			} else {
				$result = $value;
				$found  = true;
			}
		}
		return $found ? $result : Rt::fail( 'TypeError', 'Reduce of empty array with no initial value' );
	}

	public static function reverse( mixed $self ): Obj {
		$self = Rt::object( $self );
		if ( self::isPlain( $self ) ) {
			$self->list = array_reverse( $self->list );
			return $self;
		}
		$length = self::length( $self );
		for ( $lower = 0, $upper = $length - 1; $lower < $upper; $lower++, $upper-- ) {
			$has_lower = $self->has( $lower );
			$low       = $has_lower ? $self->get( $lower ) : null;
			$has_upper = $self->has( $upper );
			$high      = $has_upper ? $self->get( $upper ) : null;
			if ( $has_upper ) {
				$self->set( $lower, $high );
			} elseif ( $has_lower ) {
				$self->delete( $lower );
			}
			if ( $has_lower ) {
				$self->set( $upper, $low );
			} elseif ( $has_upper ) {
				$self->delete( $upper );
			}
		}
		return $self;
	}

	public static function shift( mixed $self ): mixed {
		$self = Rt::object( $self );
		if ( self::isPlain( $self ) ) {
			return array_shift( $self->list );
		}
		$length = self::length( $self );
		if ( 0 === $length ) {
			$self->set( 'length', 0 );
			return null;
		}
		$first = $self->get( 0 );
		for ( $index = 1; $index < $length; $index++ ) {
			self::move( $self, $index, $index - 1 );
		}
		$self->delete( $length - 1 );
		$self->set( 'length', $length - 1 );
		return $first;
	}

	public static function slice( mixed $self, mixed $start = null, mixed $end = null ): Obj {
		$self   = Rt::object( $self );
		$length = self::length( $self );
		$from   = Rt::position( $start, $length );
		$to     = Rt::position( $end, $length, $length );
		$count  = max( 0, $to - $from );
		$result = self::create( $self, $count );
		if ( self::isPlain( $self ) && $result instanceof Arr && $result->isPlain() && ! $result->list && $length === $self->length() ) {
			$result->list = array_slice( $self->list, $from, $count );
			return $result;
		}
		for ( $index = 0; $index < $count; $index++ ) {
			if ( $self->has( $from + $index ) ) {
				$result->define( $index, $self->get( $from + $index ) );
			}
		}
		$result->set( 'length', $count );
		return $result;
	}

	/** @param list<mixed> $items */
	public static function sorted( array $items, ?\Closure $compare ): array {
		$defined = array_values( array_filter( $items, static fn ( mixed $item ): bool => null !== $item ) );
		if ( $compare ) {
			usort(
				$defined,
				static function ( mixed $a, mixed $b ) use ( $compare ): int {
					$order = $compare( null, $a, $b );
					$order = is_int( $order ) ? $order : Rt::num( $order );
					return $order > 0 ? 1 : ( $order < 0 ? -1 : 0 );
				}
			);
		} else {
			$strings = array_map( Rt::str( ... ), $defined );
			uasort( $strings, Str::compare( ... ) );
			$defined = array_map( static fn ( int $index ): mixed => $defined[ $index ], array_keys( $strings ) );
		}
		return array_pad( $defined, count( $items ), null );
	}

	public static function sort( mixed $self, mixed $compare = null ): Obj {
		$call = null === $compare ? null : self::callback( $compare );
		$self = Rt::object( $self );
		if ( self::isPlain( $self ) ) {
			$sorted     = self::sorted( $self->list, $call );
			$self->list = $sorted;
			return $self;
		}
		$length = self::length( $self );
		$items  = self::sorted( iterator_to_array( self::each( $self, $length ), false ), $call );
		foreach ( $items as $index => $value ) {
			$self->set( $index, $value );
		}
		for ( $index = count( $items ); $index < $length; $index++ ) {
			if ( $self->has( $index ) ) {
				$self->delete( $index );
			}
		}
		return $self;
	}

	/** @return array{0: int, 1: int} Where to start, and how many items to remove. */
	private static function range( array $arguments, int $length ): array {
		$start = Rt::position( $arguments[0] ?? null, $length );
		return array(
			$start,
			match ( count( $arguments ) ) {
				0 => 0,
				1 => $length - $start,
				default => max( 0, min( Rt::int( $arguments[1] ), $length - $start ) ),
			},
		);
	}

	public static function splice( mixed $self, mixed ...$arguments ): Obj {
		$self              = Rt::object( $self );
		$length            = self::length( $self );
		[ $start, $count ] = self::range( $arguments, $length );
		$items             = array_slice( $arguments, 2 );
		if ( $length + count( $items ) - $count > self::MAX ) {
			Rt::fail( 'TypeError', 'The array is too long' );
		}
		$removed = self::create( $self, $count );
		if ( self::isPlain( $self ) && $removed instanceof Arr && $removed->isPlain() && ! $removed->list && $length === $self->length() ) {
			$removed->list = array_splice( $self->list, $start, $count, $items );
			return $removed;
		}
		for ( $index = 0; $index < $count; $index++ ) {
			if ( $self->has( $start + $index ) ) {
				$removed->define( $index, $self->get( $start + $index ) );
			}
		}
		$removed->set( 'length', $count );
		$change = count( $items ) - $count;
		if ( $change < 0 ) {
			for ( $index = $start; $index < $length - $count; $index++ ) {
				self::move( $self, $index + $count, $index + count( $items ) );
			}
			for ( $index = $length; $index > $length + $change; $index-- ) {
				$self->delete( $index - 1 );
			}
		} elseif ( $change > 0 ) {
			for ( $index = $length - $count; $index > $start; $index-- ) {
				self::move( $self, $index + $count - 1, $index + count( $items ) - 1 );
			}
		}
		foreach ( $items as $index => $item ) {
			$self->set( $start + $index, $item );
		}
		$self->set( 'length', $length + $change );
		return $removed;
	}

	/** @return list<mixed> All items, where holes are `undefined`. */
	private static function copy( Obj $self ): array {
		if ( $self instanceof Arr ) {
			return $self->items();
		}
		$length = self::length( $self );
		return $length > 4294967295 ? Rt::fail( 'RangeError', 'Invalid array length' ) : Rt::arrayLike( $self );
	}

	public static function toReversed( mixed $self ): Arr {
		return new Arr( array_reverse( self::copy( Rt::object( $self ) ) ) );
	}

	public static function toSorted( mixed $self, mixed $compare = null ): Arr {
		$call = null === $compare ? null : self::callback( $compare );
		return new Arr( self::sorted( self::copy( Rt::object( $self ) ), $call ) );
	}

	public static function toSpliced( mixed $self, mixed ...$arguments ): Arr {
		$self              = Rt::object( $self );
		$length            = self::length( $self );
		[ $start, $count ] = self::range( $arguments, $length );
		$items             = array_slice( $arguments, 2 );
		$total             = $length - $count + count( $items );
		if ( $total > 4294967295 ) {
			Rt::fail( $total > self::MAX ? 'TypeError' : 'RangeError', 'Invalid array length' );
		}
		$list = array();
		for ( $index = 0; $index < $start; $index++ ) {
			$list[] = $self->get( $index );
		}
		array_push( $list, ...$items );
		for ( $index = $start + $count; $index < $length; $index++ ) {
			$list[] = $self->get( $index );
		}
		return new Arr( $list );
	}

	public static function toString( mixed $self ): mixed {
		$self = Rt::object( $self );
		$join = $self->get( 'join' );
		return Rt::callable( $join ) ? Rt::call( $join, $self ) : ObjectApi::toString( $self );
	}

	public static function toLocaleString( mixed $self, mixed $locales = null, mixed $options = null ): string {
		$self = Rt::object( $self );
		return self::combine( $self, self::length( $self ), ',', static fn ( mixed $value ): string => Rt::str( Rt::invoke( $value, 'toLocaleString', $locales, $options ) ) );
	}

	public static function unshift( mixed $self, mixed ...$values ): int {
		$self = Rt::object( $self );
		if ( self::isPlain( $self ) ) {
			return array_unshift( $self->list, ...$values );
		}
		$length = self::length( $self );
		$count  = count( $values );
		if ( $count ) {
			if ( $length + $count > self::MAX ) {
				Rt::fail( 'TypeError', 'The array is too long' );
			}
			for ( $index = $length - 1; $index >= 0; $index-- ) {
				self::move( $self, $index, $index + $count );
			}
			foreach ( $values as $index => $value ) {
				$self->set( $index, $value );
			}
		}
		$self->set( 'length', $length + $count );
		return $length + $count;
	}

	public static function with( mixed $self, mixed $index = null, mixed $value = null ): Arr {
		$self   = Rt::object( $self );
		$length = self::length( $self );
		$index  = Rt::int( $index );
		$index  = $index < 0 ? $length + $index : $index;
		if ( $index < 0 || $index >= $length ) {
			Rt::fail( 'RangeError', "Invalid index : $index" );
		}
		$items           = self::copy( $self );
		$items[ $index ] = $value;
		return new Arr( $items );
	}
}
