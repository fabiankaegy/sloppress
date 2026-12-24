<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Obj, Rt};

/** `AbortController` */
final class AbortControllerProto extends Type {
	public const TAG     = 'AbortController';
	public const METHODS = array( 'abort' => 0 );
	public const GETTERS = array( 'signal' );

	public static function make( Obj $target ): AbortController {
		return new AbortController( Rt::targetPrototype( $target, 'AbortController' ) );
	}

	public static function signal( AbortController $self ): AbortSignal {
		return $self->signal;
	}

	public static function abort( AbortController $self, mixed $reason = null ): void {
		$self->signal->abort( $reason );
	}
}
