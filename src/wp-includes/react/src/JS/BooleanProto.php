<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function is_bool;

/** `Boolean` */
final class BooleanProto extends Builtin {
	public const LENGTH  = 1;
	public const METHODS = array(
		'toString' => 0,
		'valueOf'  => 0,
	);

	public static function make( Obj $target, mixed $value = null ): Boxed {
		return new Boxed( Rt::truthy( $value ), Rt::targetPrototype( $target, 'Boolean' ) );
	}

	public static function convert( mixed $self, mixed $value = null ): bool {
		return Rt::truthy( $value );
	}

	public static function valueOf( mixed $self ): bool {
		$value = $self instanceof Boxed ? $self->value : ( Realm::$boolean === $self ? false : $self );
		return is_bool( $value ) ? $value : Rt::fail( 'TypeError', 'Boolean.prototype method called on something that is not a boolean' );
	}

	public static function toString( mixed $self ): string {
		return self::valueOf( $self ) ? 'true' : 'false';
	}
}
