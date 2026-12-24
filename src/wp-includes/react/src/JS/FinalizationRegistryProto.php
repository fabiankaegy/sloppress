<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `FinalizationRegistry`, which never calls back. JavaScript does not promise that it does. */
final class FinalizationRegistryProto extends Builtin {
	public const LENGTH  = 1;
	public const METHODS = array(
		'register'   => 2,
		'unregister' => 1,
	);
	public const TAG     = 'FinalizationRegistry';

	public static function make( Obj $target, mixed $callback = null ): Obj {
		ArrayProto::callback( $callback );
		return new Obj( array( "\0tokens" => new \WeakMap() ), Rt::targetPrototype( $target, 'FinalizationRegistry' ) );
	}

	private static function tokens( mixed $self ): \WeakMap {
		return $self instanceof Obj && isset( $self->props["\0tokens"] ) ? $self->props["\0tokens"] : Rt::fail( 'TypeError', 'FinalizationRegistry.prototype method called on incompatible receiver' );
	}

	public static function register( mixed $self, mixed $target = null, mixed $held = null, mixed $token = null ): void {
		$tokens = self::tokens( $self );
		if ( ! WeakMapProto::canBeWeak( $target ) || Rt::is( $target, $held ) || ( null !== $token && ! WeakMapProto::canBeWeak( $token ) ) ) {
			Rt::fail( 'TypeError', 'FinalizationRegistry.prototype.register: invalid target or token' );
		}
		if ( null !== $token ) {
			$tokens[ $token ] = true;
		}
	}

	public static function unregister( mixed $self, mixed $token = null ): bool {
		$tokens = self::tokens( $self );
		if ( ! WeakMapProto::canBeWeak( $token ) ) {
			Rt::fail( 'TypeError', 'Invalid unregister token' );
		}
		$found = isset( $tokens[ $token ] );
		unset( $tokens[ $token ] );
		return $found;
	}
}
