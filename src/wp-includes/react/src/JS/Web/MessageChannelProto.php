<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Obj, Rt};

/** `MessageChannel` */
final class MessageChannelProto extends Type {
	public const TAG     = 'MessageChannel';
	public const GETTERS = array( 'port1', 'port2' );

	public static function make( Obj $target ): MessageChannel {
		return new MessageChannel( Rt::targetPrototype( $target, 'MessageChannel' ) );
	}

	public static function port1( MessageChannel $self ): MessagePort {
		return $self->port1;
	}

	public static function port2( MessageChannel $self ): MessagePort {
		return $self->port2;
	}
}
