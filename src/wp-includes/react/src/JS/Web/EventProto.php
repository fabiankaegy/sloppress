<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Arr, Nil, Obj, Rt};

/** `Event` */
final class EventProto extends Type {
	public const LENGTH    = 1;
	public const TAG       = 'Event';
	public const METHODS   = array(
		'composedPath'             => 0,
		'initEvent'                => 1,
		'preventDefault'           => 0,
		'stopImmediatePropagation' => 0,
		'stopPropagation'          => 0,
	);
	public const GETTERS   = array( 'bubbles', 'cancelable', 'cancelBubble', 'composed', 'currentTarget', 'defaultPrevented', 'eventPhase', 'returnValue', 'srcElement', 'target', 'timeStamp', 'type' );
	public const SETTERS   = array( 'cancelBubble', 'returnValue' );
	public const CONSTANTS = array(
		'NONE'            => 0,
		'CAPTURING_PHASE' => 1,
		'AT_TARGET'       => 2,
		'BUBBLING_PHASE'  => 3,
	);

	public static function make( Obj $target, mixed ...$arguments ): Event {
		self::need( $arguments, 1 );
		return self::create( 'Event', $target, $arguments[0], self::options( $arguments[1] ?? null ) );
	}

	/** @param array<string, mixed> $details The names and default values of what only a subclass has. */
	public static function create( string $class_name, Obj $target, mixed $type, Obj $options, array $details = array() ): Event {
		$type  = Rt::str( $type );
		$flags = array_map( static fn ( string $name ): bool => self::flag( $options, $name ), array( 'bubbles', 'cancelable', 'composed' ) );
		foreach ( $details as $name => $default ) {
			$details[ $name ] = $options->get( $name ) ?? $default;
		}
		return new Event( $type, ...$flags, details: $details, proto: Rt::targetPrototype( $target, $class_name ) );
	}

	public static function bubbles( Event $self ): bool {
		return $self->bubbles;
	}

	public static function cancelable( Event $self ): bool {
		return $self->cancelable;
	}

	public static function cancelBubble( Event $self ): bool {
		return $self->is_stopped;
	}

	public static function setCancelBubble( Event $self, mixed $value = null ): void {
		$self->is_stopped = $self->is_stopped || Rt::truthy( $value );
	}

	public static function composed( Event $self ): bool {
		return $self->composed;
	}

	public static function currentTarget( Event $self ): Obj|Nil {
		return $self->current ?? Nil::Null;
	}

	public static function defaultPrevented( Event $self ): bool {
		return $self->is_canceled;
	}

	public static function eventPhase( Event $self ): int {
		return $self->is_dispatching ? self::CONSTANTS['AT_TARGET'] : self::CONSTANTS['NONE'];
	}

	public static function returnValue( Event $self ): bool {
		return ! $self->is_canceled;
	}

	public static function setReturnValue( Event $self, mixed $value = null ): void {
		if ( ! Rt::truthy( $value ) ) {
			self::preventDefault( $self );
		}
	}

	public static function srcElement( Event $self ): Obj|Nil {
		return self::target( $self );
	}

	public static function target( Event $self ): Obj|Nil {
		return $self->target ?? Nil::Null;
	}

	public static function timeStamp( Event $self ): float {
		return $self->time;
	}

	public static function type( Event $self ): string {
		return $self->type;
	}

	/** Without a document, there is nothing around the target. */
	public static function composedPath( Event $self ): Arr {
		return new Arr( $self->current ? array( $self->current ) : array() );
	}

	public static function initEvent( Event $self, mixed ...$arguments ): void {
		self::need( $arguments, 1 );
		if ( $self->is_dispatching ) {
			return;
		}
		$self->type           = Rt::str( $arguments[0] );
		$self->bubbles        = Rt::truthy( $arguments[1] ?? null );
		$self->cancelable     = Rt::truthy( $arguments[2] ?? null );
		$self->is_initialized = true;
		$self->is_stopped     = false;
		$self->is_stopped_now = false;
		$self->is_canceled    = false;
		$self->is_trusted     = false;
		$self->target         = null;
	}

	public static function preventDefault( Event $self ): void {
		$self->is_canceled = $self->is_canceled || ( $self->cancelable && ! $self->is_passive );
	}

	public static function stopImmediatePropagation( Event $self ): void {
		$self->is_stopped     = true;
		$self->is_stopped_now = true;
	}

	public static function stopPropagation( Event $self ): void {
		$self->is_stopped = true;
	}
}
