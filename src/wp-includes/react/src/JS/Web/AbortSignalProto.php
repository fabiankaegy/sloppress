<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Err, Loop, Nil, Obj, Rt};

use function in_array;

/** `AbortSignal` */
final class AbortSignalProto extends Type {
	public const PARENT         = 'EventTarget';
	public const TAG            = 'AbortSignal';
	public const METHODS        = array( 'throwIfAborted' => 0 );
	public const GETTERS        = array( 'aborted', 'onabort', 'reason' );
	public const SETTERS        = array( 'onabort' );
	public const STATIC_METHODS = array(
		'abort'   => 0,
		'any'     => 1,
		'timeout' => 1,
	);

	/** Returns the `signal` of some options. */
	public static function option( Obj $options ): ?AbortSignal {
		$signal = $options->get( 'signal' );
		return null === $signal || $signal instanceof AbortSignal ? $signal : Rt::fail( 'TypeError', "The option 'signal' has to be an AbortSignal" );
	}

	public static function abort( mixed $self, mixed $reason = null ): AbortSignal {
		$signal = new AbortSignal();
		$signal->abort( $reason );
		return $signal;
	}

	public static function timeout( mixed $self, mixed ...$arguments ): AbortSignal {
		self::need( $arguments, 1 );
		$delay = Rt::num( $arguments[0] );
		if ( ! is_finite( (float) $delay ) || $delay < 0 || $delay > 9007199254740991 ) {
			Rt::fail( 'TypeError', 'The delay has to be a positive number' );
		}
		$signal = new AbortSignal();
		Loop::timer( static fn () => $signal->abort( Err::create( 'TimeoutError', 'The operation was aborted due to timeout' ) ), (float) $delay );
		return $signal;
	}

	/** Returns a signal that aborts with the first one of a list. */
	public static function any( mixed $self, mixed ...$arguments ): AbortSignal {
		self::need( $arguments, 1 );
		$signals = Rt::list( $arguments[0] );
		foreach ( $signals as $signal ) {
			if ( ! $signal instanceof AbortSignal ) {
				Rt::fail( 'TypeError', 'The list may only have signals' );
			}
		}
		$result = new AbortSignal();
		$first  = array_find( $signals, static fn ( AbortSignal $signal ): bool => $signal->is_aborted );
		if ( $first ) {
			$result->is_aborted = true;
			$result->reason     = $first->reason;
			return $result;
		}
		foreach ( $signals as $signal ) {
			// Those that depend on others themselves cannot abort before these.
			foreach ( $signal->sources ? $signal->sources : array( $signal ) as $source ) {
				if ( ! in_array( $source, $result->sources, true ) ) {
					$result->sources[]    = $source;
					$source->dependents[] = $result;
				}
			}
		}
		return $result;
	}

	public static function aborted( AbortSignal $self ): bool {
		return $self->is_aborted;
	}

	public static function reason( AbortSignal $self ): mixed {
		return $self->reason;
	}

	public static function throwIfAborted( AbortSignal $self ): void {
		if ( $self->is_aborted ) {
			throw Rt::throwable( $self->reason );
		}
	}

	public static function onabort( AbortSignal $self ): Obj|Nil {
		return $self->handler( 'abort' );
	}

	public static function setOnabort( AbortSignal $self, mixed $handler = null ): void {
		$self->setHandler( 'abort', $handler );
	}
}
