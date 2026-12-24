<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function count, is_float;

/** `Map` */
final class MapProto extends Builtin {
	public const METHODS        = array(
		'clear'               => 0,
		'delete'              => 1,
		'entries'             => 0,
		'forEach'             => 1,
		'get'                 => 1,
		'getOrInsert'         => 2,
		'getOrInsertComputed' => 2,
		'has'                 => 1,
		'keys'                => 0,
		'set'                 => 2,
		'values'              => 0,
	);
	public const GETTERS        = array( 'size' );
	public const STATIC_METHODS = array( 'groupBy' => 2 );
	public const SYMBOLS        = array( 'iterator' => 'entries' );
	public const TAG            = 'Map';
	public const SPECIES        = true;

	public static function make( Obj $target, mixed $entries = null ): MapObj {
		return self::fill( new MapObj( Rt::targetPrototype( $target, 'Map' ) ), $entries );
	}

	/** Adds entries with the `set()` method, which a subclass can replace. */
	public static function fill( Obj $map, mixed $entries ): Obj {
		if ( null === $entries || Nil::Null === $entries ) {
			return $map;
		}
		$set = $map->get( 'set' );
		if ( ! Rt::callable( $set ) ) {
			Rt::fail( 'TypeError', "'set' returned for property 'set' of object is not a function" );
		}
		$items = Rt::iterate( $entries );
		foreach ( $items as $entry ) {
			try {
				if ( ! $entry instanceof Obj ) {
					Rt::fail( 'TypeError', 'Iterator value ' . Rt::display( $entry ) . ' is not an entry object' );
				}
				Rt::call( $set, $map, $entry->get( 0 ), $entry->get( 1 ) );
			} catch ( \Throwable $error ) {
				Rt::abort( $items, $error );
			}
		}
		return $map;
	}

	public static function size( MapObj $self ): int {
		return count( $self->entries );
	}

	public static function clear( MapObj $self ): void {
		$self->clear();
	}

	public static function delete( MapObj $self, mixed $key = null ): bool {
		return $self->remove( $key );
	}

	public static function entries( MapObj $self ): Gen {
		return Gen::native( 'Map Iterator', $self->entries( ... ) );
	}

	public static function forEach( MapObj $self, mixed $callback = null, mixed $this_arg = null ): void {
		$call = ArrayProto::callback( $callback );
		foreach ( $self->each() as [ $key, $value ] ) {
			$call( $this_arg, $value, $key, $self );
		}
	}

	public static function get( MapObj $self, mixed $key = null ): mixed {
		return $self->entries[ MapObj::hash( $key ) ][1] ?? null;
	}

	public static function getOrInsert( MapObj $self, mixed $key = null, mixed $value = null ): mixed {
		if ( ! self::has( $self, $key ) ) {
			$self->put( $key, $value );
		}
		return self::get( $self, $key );
	}

	public static function getOrInsertComputed( MapObj $self, mixed $key = null, mixed $callback = null ): mixed {
		$call = ArrayProto::callback( $callback );
		if ( ! self::has( $self, $key ) ) {
			$self->put( $key, $call( null, is_float( $key ) && 0.0 === $key ? 0 : $key ) );
		}
		return self::get( $self, $key );
	}

	public static function has( MapObj $self, mixed $key = null ): bool {
		return isset( $self->entries[ MapObj::hash( $key ) ] );
	}

	public static function keys( MapObj $self ): Gen {
		return self::iterator( $self, 0 );
	}

	public static function values( MapObj $self ): Gen {
		return self::iterator( $self, 1 );
	}

	private static function iterator( MapObj $self, int $part ): Gen {
		return Gen::native(
			'Map Iterator',
			static function () use ( $self, $part ): \Generator {
				foreach ( $self->each() as $entry ) {
					yield $entry[ $part ];
				}
			}
		);
	}

	public static function set( MapObj $self, mixed $key = null, mixed $value = null ): MapObj {
		$self->put( $key, $value );
		return $self;
	}

	/** Returns the values with their keys, for `Map.groupBy()` and `Object.groupBy()`. */
	public static function group( mixed $items, mixed $callback ): \Generator {
		if ( null === $items || Nil::Null === $items ) {
			Rt::fail( 'TypeError', Rt::str( $items ) . ' is not iterable' );
		}
		$call   = ArrayProto::callback( $callback );
		$source = Rt::iterate( $items );
		$index  = 0;
		foreach ( $source as $item ) {
			try {
				yield array( $call( null, $item, $index++ ), $item );
			} catch ( \Throwable $error ) {
				Rt::abort( $source, $error );
			}
		}
	}

	public static function groupBy( mixed $self, mixed $items = null, mixed $callback = null ): MapObj {
		$map = new MapObj();
		foreach ( self::group( $items, $callback ) as [ $key, $item ] ) {
			self::getOrInsert( $map, $key, new Arr() )->list[] = $item;
		}
		return $map;
	}
}
