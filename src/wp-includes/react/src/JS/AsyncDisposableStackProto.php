<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `AsyncDisposableStack`, which waits for each function before it runs the next one. */
final class AsyncDisposableStackProto extends DisposableStackProto {
	public const METHODS = array(
		'adopt'        => 2,
		'defer'        => 1,
		'disposeAsync' => 0,
		'move'         => 0,
		'use'          => 1,
	);
	public const SYMBOLS = array( 'asyncDispose' => 'disposeAsync' );
	public const TAG     = 'AsyncDisposableStack';

	protected static function disposer( Obj $value ): ?\Closure {
		$method = Rt::getMethod( $value, Sym::wellKnown( 'asyncDispose' )->key );
		if ( $method ) {
			return static fn (): mixed => Rt::call( $method, $value );
		}
		$dispose = parent::disposer( $value );
		// Nothing waits for what a function returns that is not async.
		return $dispose ? static function () use ( $dispose ): void {
			$dispose();
		} : null;
	}

	public static function disposeAsync( mixed $self = null ): Promise {
		return Promise::async( static fn () => self::run( $self, Promise::await( ... ) ) );
	}
}
