<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\Promise;

/** Bytes that arrive over time. */
final class Incoming {
	private string $buffer    = '';
	private bool $is_done     = false;
	private bool $has_failed  = false;
	private mixed $reason     = null;
	private bool $is_canceled = false;

	/** @var list<self> Others that get the same bytes. */
	private array $copies = array();

	/** @var list<\Closure> What waits for a change. */
	private array $waiting = array();

	/** @param \Closure|null $cancel Runs when nothing needs the bytes anymore. */
	public function __construct( private readonly ?\Closure $cancel = null ) {}

	private function change( \Closure $change ): void {
		if ( ! $this->is_done && ! $this->has_failed ) {
			if ( ! $this->is_canceled ) {
				$change( $this );
			}
			foreach ( $this->copies as $copy ) {
				$copy->change( $change );
			}
			$waiting       = $this->waiting;
			$this->waiting = array();
			array_map( static fn ( \Closure $callback ) => $callback(), $waiting );
		}
	}

	public function push( string $bytes ): void {
		$this->change(
			static function ( self $self ) use ( $bytes ): void {
				$self->buffer .= $bytes;
			}
		);
	}

	public function end(): void {
		$this->change(
			static function ( self $self ): void {
				$self->is_done = true;
			}
		);
	}

	public function fail( mixed $reason ): void {
		$this->change(
			static function ( self $self ) use ( $reason ): void {
				$self->has_failed = true;
				$self->reason     = $reason;
			}
		);
	}

	/** Returns another one with the bytes from here on. */
	public function copy(): self {
		$copy             = new self( $this->cancel( ... ) );
		$copy->buffer     = $this->buffer;
		$copy->is_done    = $this->is_done;
		$copy->has_failed = $this->has_failed;
		$copy->reason     = $this->reason;
		$this->copies[]   = $copy;
		return $copy;
	}

	/** Says that nothing here needs more bytes. */
	public function cancel(): void {
		$this->is_canceled = true;
		$this->buffer      = '';
		if ( $this->cancel && array_all( $this->copies, static fn ( self $copy ): bool => $copy->is_canceled ) ) {
			( $this->cancel )();
		}
	}

	/** Returns a promise for the bytes that are there, as soon as there are some, or `null` at the end. */
	public function next(): Promise {
		return $this->wait(
			fn (): bool => '' !== $this->buffer || $this->is_done,
			function (): ?string {
				$bytes        = '' === $this->buffer ? null : $this->buffer;
				$this->buffer = '';
				return $bytes;
			}
		);
	}

	/** Returns a promise for all bytes. */
	public function all(): Promise {
		return $this->wait( fn (): bool => $this->is_done, fn (): string => $this->buffer );
	}

	private function wait( \Closure $is_ready, \Closure $result ): Promise {
		$promise = new Promise();
		$check   = function () use ( &$check, $promise, $is_ready, $result ): void {
			if ( $this->has_failed ) {
				$promise->reject( $this->reason );
			} elseif ( $is_ready() ) {
				$promise->resolve( $result() );
			} else {
				$this->waiting[] = $check;
			}
		};
		$check();
		return $promise;
	}
}
