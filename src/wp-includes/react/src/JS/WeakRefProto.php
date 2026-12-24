<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `WeakRef`, which keeps its target, because a request is over before that matters. */
final class WeakRefProto extends Builtin {
	public const LENGTH  = 1;
	public const METHODS = array( 'deref' => 0 );
	public const TAG     = 'WeakRef';

	public static function make( Obj $target, mixed $value = null ): Obj {
		if ( ! WeakMapProto::canBeWeak( $value ) ) {
			Rt::fail( 'TypeError', 'WeakRef: target must be an object' );
		}
		return new Obj( array( "\0target" => $value ), Rt::targetPrototype( $target, 'WeakRef' ) );
	}

	public static function deref( mixed $self ): mixed {
		return $self instanceof Obj && isset( $self->props["\0target"] ) ? $self->props["\0target"] : Rt::fail( 'TypeError', 'WeakRef.prototype.deref called on incompatible receiver' );
	}
}
