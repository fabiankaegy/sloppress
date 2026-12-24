<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{GlobalObj, Obj, Rt};

/** `EventTarget` */
final class EventTargetProto extends Type {
	public const TAG     = 'EventTarget';
	public const METHODS = array(
		'addEventListener'    => 2,
		'dispatchEvent'       => 1,
		'removeEventListener' => 2,
	);

	public static function make( Obj $target ): EventTarget {
		return new EventTarget( Rt::targetPrototype( $target, 'EventTarget' ) );
	}

	private static function isCapture( mixed $options ): bool {
		return $options instanceof Obj ? self::flag( $options, 'capture' ) : Rt::truthy( $options );
	}

	private static function find( EventTarget $self, string $type, mixed $callback, bool $is_capture ): ?Listener {
		return array_find( $self->listeners, static fn ( Listener $listener ): bool => $listener->type === $type && $listener->callback === $callback && $listener->is_capture === $is_capture );
	}

	public static function addEventListener( EventTarget $self, mixed ...$arguments ): void {
		self::need( $arguments, 2 );
		[ $type, $callback, $options ] = $arguments + array( null, null, null );

		$type       = Rt::str( $type );
		$is_capture = self::isCapture( $options );
		$is_once    = false;
		$is_passive = false;
		$signal     = null;
		if ( $options instanceof Obj ) {
			$is_once    = self::flag( $options, 'once' );
			$is_passive = self::flag( $options, 'passive' );
			$signal     = AbortSignalProto::option( $options );
		}
		if ( self::isMissing( $callback ) ) {
			return;
		}
		if ( ! $callback instanceof Obj ) {
			Rt::fail( 'TypeError', 'The listener has to be a function or an object' );
		}
		if ( $signal?->is_aborted || self::find( $self, $type, $callback, $is_capture ) ) {
			return;
		}
		$listener          = new Listener( $type, $callback, $is_capture, $is_once, $is_passive );
		$self->listeners[] = $listener;
		$signal?->whenAborted( static fn () => $self->remove( $listener ) );
	}

	public static function removeEventListener( EventTarget $self, mixed ...$arguments ): void {
		self::need( $arguments, 2 );
		$listener = self::find( $self, Rt::str( $arguments[0] ), $arguments[1], self::isCapture( $arguments[2] ?? null ) );
		if ( $listener ) {
			$self->remove( $listener );
		}
	}

	public static function dispatchEvent( EventTarget $self, Event $event ): bool {
		if ( $event->is_dispatching || ! $event->is_initialized ) {
			Rt::fail( 'InvalidStateError', 'The event is already being dispatched.' );
		}
		$event->is_trusted = false;
		return $self->dispatch( $event );
	}
}
