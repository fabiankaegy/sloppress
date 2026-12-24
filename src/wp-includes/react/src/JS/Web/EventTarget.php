<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Func, Nil, Obj, Realm, Rt, Web};

/** An `EventTarget`. */
class EventTarget extends Obj {
	/** @var list<Listener> */
	public array $listeners = array();

	/** @var array<string, array{0: Obj, 1: Listener}> The functions of properties such as `onabort`, by the name of the event. */
	private array $handlers = array();

	public function __construct( ?Obj $proto = null ) {
		parent::__construct( array(), $proto ?? Realm::prototype( 'EventTarget' ) );
	}

	public function className(): string {
		return 'EventTarget';
	}

	public function handler( string $type ): Obj|Nil {
		return $this->handlers[ $type ][0] ?? Nil::Null;
	}

	/** Sets a property such as `onabort`. It keeps the place in the order that its first function had. */
	public function setHandler( string $type, mixed $handler ): void {
		if ( ! $handler instanceof Obj ) {
			if ( isset( $this->handlers[ $type ] ) ) {
				$this->remove( $this->handlers[ $type ][1] );
				unset( $this->handlers[ $type ] );
			}
			return;
		}
		if ( isset( $this->handlers[ $type ] ) ) {
			$this->handlers[ $type ][0] = $handler;
			return;
		}
		$call     = new Func(
			function ( mixed $self, Event $event ) use ( $type ): void {
				$handler = $this->handlers[ $type ][0] ?? null;
				if ( Rt::callable( $handler ) && false === Rt::call( $handler, $self, $event ) ) {
					EventProto::preventDefault( $event );
				}
			}
		);
		$listener = new Listener( $type, $call );

		$this->handlers[ $type ] = array( $handler, $listener );
		$this->listeners[]       = $listener;
	}

	public function remove( Listener $listener ): void {
		$listener->is_removed = true;
		$this->listeners      = array_values( array_filter( $this->listeners, static fn ( Listener $other ): bool => $other !== $listener ) );
	}

	/** Calls the listeners. Returns whether nothing prevented the default. */
	public function dispatch( Event $event ): bool {
		$event->is_dispatching = true;
		$event->target         = $this;
		$event->current        = $this;
		// Those for the way to the target are first.
		$listeners = $event->is_stopped ? array() : array_filter( $this->listeners, static fn ( Listener $listener ): bool => $listener->type === $event->type );
		foreach ( array( true, false ) as $is_capture ) {
			if ( $event->is_stopped ) {
				break;
			}
			foreach ( $listeners as $listener ) {
				if ( $listener->is_capture !== $is_capture || $listener->is_removed ) {
					continue;
				}
				if ( $listener->is_once ) {
					$this->remove( $listener );
				}
				$event->is_passive = $listener->is_passive;
				try {
					if ( Rt::callable( $listener->callback ) ) {
						Rt::call( $listener->callback, $this, $event );
					} else {
						$handle = $listener->callback->get( 'handleEvent' );
						Rt::callable( $handle ) ? Rt::call( $handle, $listener->callback, $event ) : Rt::fail( 'TypeError', 'The listener has no handleEvent() method' );
					}
				} catch ( \Throwable $error ) {
					// The other listeners still run.
					Web::report( $error );
				}
				$event->is_passive = false;
				if ( $event->is_stopped_now ) {
					break 2;
				}
			}
		}
		$event->is_dispatching = false;
		$event->is_stopped     = false;
		$event->is_stopped_now = false;
		$event->current        = null;
		return ! $event->is_canceled;
	}
}
