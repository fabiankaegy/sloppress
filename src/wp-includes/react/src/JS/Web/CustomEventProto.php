<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Nil, Obj};

use function array_slice;

/** `CustomEvent` */
final class CustomEventProto extends Type {
	public const LENGTH  = 1;
	public const PARENT  = 'Event';
	public const TAG     = 'CustomEvent';
	public const METHODS = array( 'initCustomEvent' => 1 );
	public const GETTERS = array( 'detail' );

	public static function make( Obj $target, mixed ...$arguments ): Event {
		self::need( $arguments, 1 );
		return EventProto::create( 'CustomEvent', $target, $arguments[0], self::options( $arguments[1] ?? null ), array( 'detail' => Nil::Null ) );
	}

	public static function detail( Event $self ): mixed {
		return $self->details['detail'];
	}

	public static function initCustomEvent( Event $self, mixed ...$arguments ): void {
		if ( ! $self->is_dispatching ) {
			EventProto::initEvent( $self, ...array_slice( $arguments, 0, 3 ) );
			$self->details['detail'] = $arguments[3] ?? Nil::Null;
		}
	}
}
