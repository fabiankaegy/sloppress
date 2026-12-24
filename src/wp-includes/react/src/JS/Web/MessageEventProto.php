<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Arr, Nil, Obj, ObjectApi, Rt};

/** `MessageEvent` */
final class MessageEventProto extends Type {
	public const LENGTH  = 1;
	public const PARENT  = 'Event';
	public const TAG     = 'MessageEvent';
	public const GETTERS = array( 'data', 'lastEventId', 'origin', 'ports', 'source' );

	public static function make( Obj $target, mixed ...$arguments ): Event {
		self::need( $arguments, 1 );
		$event = EventProto::create(
			'MessageEvent',
			$target,
			$arguments[0],
			self::options( $arguments[1] ?? null ),
			array(
				'data'        => Nil::Null,
				'lastEventId' => '',
				'origin'      => '',
				'ports'       => null,
				'source'      => Nil::Null,
			)
		);
		foreach ( array( 'lastEventId', 'origin' ) as $name ) {
			$event->details[ $name ] = Rt::str( $event->details[ $name ] );
		}
		$ports                   = $event->details['ports'];
		$event->details['ports'] = ObjectApi::freeze( null, new Arr( null === $ports ? array() : Rt::list( $ports ) ) );
		return $event;
	}

	public static function data( Event $self ): mixed {
		return $self->details['data'];
	}

	public static function lastEventId( Event $self ): string {
		return $self->details['lastEventId'] ?? '';
	}

	public static function origin( Event $self ): string {
		return $self->details['origin'] ?? '';
	}

	public static function ports( Event $self ): Arr {
		return $self->details['ports'];
	}

	public static function source( Event $self ): mixed {
		return $self->details['source'] ?? Nil::Null;
	}
}
