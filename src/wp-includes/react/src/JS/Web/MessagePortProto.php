<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Nil, Obj, Rt};

use function in_array;

/** `MessagePort` */
final class MessagePortProto extends Type {
	public const PARENT  = 'EventTarget';
	public const TAG     = 'MessagePort';
	public const METHODS = array(
		'close'       => 0,
		'postMessage' => 1,
		'start'       => 0,
	);
	public const GETTERS = array( 'onmessage', 'onmessageerror' );
	public const SETTERS = array( 'onmessage', 'onmessageerror' );

	public static function postMessage( MessagePort $self, mixed ...$arguments ): void {
		self::need( $arguments, 1 );
		$transfer = Copy::transfer( $arguments[1] ?? null );
		if ( in_array( $self, $transfer, true ) ) {
			Rt::fail( 'DataCloneError', 'A port cannot transfer itself.' );
		}
		$other            = $self->other;
		[ $data, $ports ] = Copy::message( $arguments[0], $transfer );
		// A port that went through itself can never receive something.
		if ( $other && ! in_array( $other, $transfer, true ) ) {
			$other->receive( $data, $ports );
		}
	}

	public static function start( MessagePort $self ): void {
		$self->start();
	}

	public static function close( MessagePort $self ): void {
		$self->close();
	}

	public static function onmessage( MessagePort $self ): Obj|Nil {
		return $self->handler( 'message' );
	}

	/** Also starts it, unlike `addEventListener()`. */
	public static function setOnmessage( MessagePort $self, mixed $handler = null ): void {
		$self->setHandler( 'message', $handler );
		$self->start();
	}

	public static function onmessageerror( MessagePort $self ): Obj|Nil {
		return $self->handler( 'messageerror' );
	}

	public static function setOnmessageerror( MessagePort $self, mixed $handler = null ): void {
		$self->setHandler( 'messageerror', $handler );
	}
}
