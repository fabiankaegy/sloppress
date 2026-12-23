<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `Map.prototype` */
final class MapProto {
	public const METHODS = array(
		'clear'   => 0,
		'delete'  => 1,
		'entries' => 0,
		'forEach' => 1,
		'get'     => 1,
		'has'     => 1,
		'keys'    => 0,
		'set'     => 2,
		'values'  => 0,
	);

	public static function clear( MapObj $self ): void {
		$self->entries = array();
	}

	public static function delete( MapObj $self, mixed $key = null ): bool {
		$hash  = MapObj::hash( $key );
		$found = isset( $self->entries[ $hash ] );
		unset( $self->entries[ $hash ] );
		return $found;
	}

	public static function entries( MapObj $self ): Gen {
		return Gen::from( $self->entries() );
	}

	public static function forEach( MapObj $self, mixed $callback = null, mixed $this_arg = null ): void {
		foreach ( MapObj::each( $self->entries ) as [ $key, $value ] ) {
			Rt::call( $callback, $this_arg, $value, $key, $self );
		}
	}

	public static function get( MapObj $self, mixed $key = null ): mixed {
		return $self->entries[ MapObj::hash( $key ) ][1] ?? null;
	}

	public static function has( MapObj $self, mixed $key = null ): bool {
		return isset( $self->entries[ MapObj::hash( $key ) ] );
	}

	public static function keys( MapObj $self ): Gen {
		return Gen::from(
			( static function () use ( $self ) {
				foreach ( MapObj::each( $self->entries ) as $entry ) {
					yield $entry[0];
				}
			} )()
		);
	}

	public static function set( MapObj $self, mixed $key = null, mixed $value = null ): MapObj {
		$self->entries[ MapObj::hash( $key ) ] = array( $key, $value );
		return $self;
	}

	public static function values( MapObj $self ): Gen {
		return Gen::from(
			( static function () use ( $self ) {
				foreach ( MapObj::each( $self->entries ) as $entry ) {
					yield $entry[1];
				}
			} )()
		);
	}

	/** `Map.groupBy()` */
	public static function groupBy( mixed $self, mixed $items = null, mixed $callback = null ): MapObj {
		$map   = new MapObj();
		$index = 0;
		foreach ( Rt::iterate( $items ) as $item ) {
			$key                           = Rt::call( $callback, null, $item, $index++ );
			$hash                          = MapObj::hash( $key );
			$map->entries[ $hash ]       ??= array( $key, new Arr() );
			$map->entries[ $hash ][1]->list[] = $item;
		}
		return $map;
	}
}
