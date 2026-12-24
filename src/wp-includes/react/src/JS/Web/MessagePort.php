<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Arr, Loop, ObjectApi, Realm};

/** A `MessagePort`. */
final class MessagePort extends EventTarget {
	public ?self $other       = null;
	public bool $is_started   = false;
	public bool $is_detached  = false;

	/** @var list<array{0: mixed, 1: list<MessagePort>}> */
	private array $messages = array();

	public function __construct() {
		parent::__construct( Realm::prototype( 'MessagePort' ) );
	}

	public function className(): string {
		return 'MessagePort';
	}

	/** @param list<MessagePort> $ports */
	public function receive( mixed $data, array $ports ): void {
		$this->messages[] = array( $data, $ports );
		$this->flush();
	}

	public function start(): void {
		$this->is_started = true;
		$this->flush();
	}

	/** Each message is a task of its own. */
	private function flush(): void {
		if ( ! $this->is_started || ! $this->messages ) {
			return;
		}
		$messages       = $this->messages;
		$this->messages = array();
		foreach ( $messages as [ $data, $ports ] ) {
			Loop::immediate(
				function () use ( $data, $ports ): void {
					if ( ! $this->is_detached ) {
						$this->dispatch(
							Event::trusted(
								'message',
								'MessageEvent',
								array(
									'data'  => $data,
									'ports' => ObjectApi::freeze( null, new Arr( $ports ) ),
								)
							)
						);
					}
				}
			);
		}
	}

	public function close(): void {
		if ( $this->other ) {
			$this->other->other = null;
		}
		$this->other       = null;
		$this->is_detached = true;
	}

	/** Moves the connection to another object, for `postMessage()` and `structuredClone()`. */
	public function moveTo( self $port ): void {
		$port->other    = $this->other;
		$port->messages = $this->messages;
		if ( $port->other ) {
			$port->other->other = $port;
		}
		$this->other       = null;
		$this->messages    = array();
		$this->is_detached = true;
	}
}
