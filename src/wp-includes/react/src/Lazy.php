<?php

declare( strict_types = 1 );

namespace WordPress\React;

use WordPress\React\JS\{Func, Nil, Obj, Promise, Rt, Sym};

/** What `lazy()` returns, and a reference to a part of a Flight response that is not there yet. */
final class Lazy extends Obj {
	/** @var array<string, mixed>|null */
	private static ?array $internals = null;

	private ?Obj $thenable = null;

	/**
	 * @param \Closure      $load Returns a promise, for a module unless `$is_module` is false.
	 * @param bool          $is_module
	 */
	public function __construct( private readonly \Closure $load, private readonly bool $is_module = true ) {
		parent::__construct(
			self::$internals ??= array(
				'$$typeof' => Sym::for( 'react.lazy' ),
				'_payload' => Nil::Null,
				'_init'    => Nil::Null,
			)
		);
	}

	/** Creates the function for `_init` when something asks for it, because a response can have thousands of these. */
	public function get( int|string $key, mixed $receiver = null ): mixed {
		return '_init' === $key ? new Func( fn (): mixed => $this->read() ) : parent::get( $key, $receiver );
	}

	/** Returns the value, or throws the promise for it or the reason why there is none. */
	public function read(): mixed {
		$this->thenable ??= ( $this->load )();

		$promise = Promise::adopt( $this->thenable );
		return match ( $promise->state ) {
			Promise::FULFILLED => $this->is_module ? Rt::get( $promise->value, 'default' ) : $promise->value,
			Promise::REJECTED => throw Rt::throwable( $promise->value ),
			default => throw Rt::throwable( $promise ),
		};
	}
}
