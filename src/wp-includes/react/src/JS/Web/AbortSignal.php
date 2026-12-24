<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Err, Obj, Realm};

/** An `AbortSignal`. */
final class AbortSignal extends EventTarget {
	public bool $is_aborted = false;
	public mixed $reason    = null;

	/** @var array<int, \Closure> */
	private array $callbacks = array();

	/** @var list<self> Signals from `AbortSignal.any()` that depend on this one. */
	public array $dependents = array();

	/** @var list<self> What this one depends on. */
	public array $sources = array();

	public function __construct( ?Obj $proto = null ) {
		parent::__construct( $proto ?? Realm::prototype( 'AbortSignal' ) );
	}

	public function className(): string {
		return 'AbortSignal';
	}

	/**
	 * Runs a function before the listeners when it aborts.
	 *
	 * @return \Closure Removes the function.
	 */
	public function whenAborted( \Closure $callback ): \Closure {
		$this->callbacks[] = $callback;
		$key               = array_key_last( $this->callbacks );
		return function () use ( $key ): void {
			unset( $this->callbacks[ $key ] );
		};
	}

	public function abort( mixed $reason = null ): void {
		if ( $this->is_aborted ) {
			return;
		}
		$signals = array( $this );
		$this->mark( $reason ?? Err::create( 'AbortError', 'This operation was aborted' ) );
		foreach ( $this->dependents as $signal ) {
			if ( ! $signal->is_aborted ) {
				$signal->mark( $this->reason );
				$signals[] = $signal;
			}
		}
		foreach ( $signals as $signal ) {
			$callbacks         = $signal->callbacks;
			$signal->callbacks = array();
			foreach ( $callbacks as $callback ) {
				$callback( $signal->reason );
			}
			$signal->dispatch( Event::trusted( 'abort' ) );
		}
	}

	private function mark( mixed $reason ): void {
		$this->is_aborted = true;
		$this->reason     = $reason;
	}
}
