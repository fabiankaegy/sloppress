<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function is_object;

/** `WeakSet` */
final class WeakSetProto extends Builtin {
	public const METHODS = array(
		'add'    => 1,
		'delete' => 1,
		'has'    => 1,
	);
	public const TAG     = 'WeakSet';

	public static function make( Obj $target, mixed $values = null ): Obj {
		return self::filled( new WeakMapObj( Rt::targetPrototype( $target, 'WeakSet' ), true ), $values, 'add' );
	}

	private static function map( mixed $self ): \WeakMap {
		return $self instanceof WeakMapObj && $self->is_set ? $self->entries : Rt::fail( 'TypeError', 'WeakSet.prototype method called on incompatible receiver' );
	}

	public static function add( mixed $self, mixed $value = null ): WeakMapObj {
		$map = self::map( $self );
		if ( ! WeakMapProto::canBeWeak( $value ) ) {
			Rt::fail( 'TypeError', 'Invalid value used in weak set' );
		}
		$map[ $value ] = array( null );
		return $self;
	}

	public static function has( mixed $self, mixed $value = null ): bool {
		$map = self::map( $self );
		return is_object( $value ) && isset( $map[ $value ] );
	}

	public static function delete( mixed $self, mixed $value = null ): bool {
		$map   = self::map( $self );
		$found = self::has( $self, $value );
		if ( $found ) {
			unset( $map[ $value ] );
		}
		return $found;
	}
}
