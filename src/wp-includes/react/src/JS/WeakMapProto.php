<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function is_object;

/** `WeakMap` */
final class WeakMapProto extends Builtin {
	public const METHODS = array(
		'delete'              => 1,
		'get'                 => 1,
		'getOrInsert'         => 2,
		'getOrInsertComputed' => 2,
		'has'                 => 1,
		'set'                 => 2,
	);
	public const TAG     = 'WeakMap';

	public static function make( Obj $target, mixed $entries = null ): Obj {
		return self::filled( new WeakMapObj( Rt::targetPrototype( $target, 'WeakMap' ) ), $entries, 'set' );
	}

	/** Whether PHP can tell when nothing uses the value any more. */
	public static function canBeWeak( mixed $value ): bool {
		return Rt::isObject( $value ) || ( $value instanceof Sym && ! $value->registered );
	}

	private static function map( mixed $self ): \WeakMap {
		return $self instanceof WeakMapObj && ! $self->is_set ? $self->entries : Rt::fail( 'TypeError', 'WeakMap.prototype method called on incompatible receiver' );
	}

	public static function set( mixed $self, mixed $key = null, mixed $value = null ): WeakMapObj {
		$map = self::map( $self );
		if ( ! self::canBeWeak( $key ) ) {
			Rt::fail( 'TypeError', 'Invalid value used as weak map key' );
		}
		$map[ $key ] = array( $value );
		return $self;
	}

	public static function get( mixed $self, mixed $key = null ): mixed {
		$map = self::map( $self );
		return is_object( $key ) ? $map[ $key ][0] ?? null : null;
	}

	public static function has( mixed $self, mixed $key = null ): bool {
		$map = self::map( $self );
		return is_object( $key ) && isset( $map[ $key ] );
	}

	public static function delete( mixed $self, mixed $key = null ): bool {
		$map   = self::map( $self );
		$found = self::has( $self, $key );
		if ( $found ) {
			unset( $map[ $key ] );
		}
		return $found;
	}

	public static function getOrInsert( mixed $self, mixed $key = null, mixed $value = null ): mixed {
		if ( ! self::has( $self, $key ) ) {
			self::set( $self, $key, $value );
		}
		return self::get( $self, $key );
	}

	public static function getOrInsertComputed( mixed $self, mixed $key = null, mixed $callback = null ): mixed {
		self::map( $self );
		if ( ! self::canBeWeak( $key ) ) {
			Rt::fail( 'TypeError', 'Invalid value used as weak map key' );
		}
		$call = ArrayProto::callback( $callback );
		if ( ! self::has( $self, $key ) ) {
			self::set( $self, $key, $call( null, $key ) );
		}
		return self::get( $self, $key );
	}
}
