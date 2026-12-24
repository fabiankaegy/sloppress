<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `WeakMap.prototype` and `WeakSet.prototype` */
final class WeakMapProto {
	public const METHODS     = array(
		'delete' => 1,
		'get'    => 1,
		'has'    => 1,
		'set'    => 2,
	);
	public const SET_METHODS = array(
		'add'    => 1,
		'delete' => 1,
		'has'    => 1,
	);

	public static function set( WeakMapObj $self, mixed $key = null, mixed $value = null ): WeakMapObj {
		if ( ! is_object( $key ) || $key instanceof Nil || $key instanceof BigInt ) {
			Rt::fail( 'TypeError', 'Invalid value used as weak map key' );
		}
		$self->entries[ $key ] = array( $value );
		return $self;
	}

	public static function add( WeakMapObj $self, mixed $key = null ): WeakMapObj {
		return self::set( $self, $key );
	}

	public static function get( WeakMapObj $self, mixed $key = null ): mixed {
		return is_object( $key ) ? $self->entries[ $key ][0] ?? null : null;
	}

	public static function has( WeakMapObj $self, mixed $key = null ): bool {
		return is_object( $key ) && isset( $self->entries[ $key ] );
	}

	public static function delete( WeakMapObj $self, mixed $key = null ): bool {
		$found = self::has( $self, $key );
		if ( $found ) {
			unset( $self->entries[ $key ] );
		}
		return $found;
	}
}
