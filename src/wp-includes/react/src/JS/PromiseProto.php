<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `Promise` */
final class PromiseProto extends Builtin {
	public const LENGTH         = 1;
	public const METHODS        = array(
		'catch'   => 1,
		'finally' => 1,
		'then'    => 2,
	);
	public const STATIC_METHODS = array(
		'all'           => 1,
		'allSettled'    => 1,
		'any'           => 1,
		'race'          => 1,
		'reject'        => 1,
		'resolve'       => 1,
		'try'           => 1,
		'withResolvers' => 0,
	);
	public const TAG            = 'Promise';
	public const SPECIES        = true;

	public static function make( Obj $target, mixed $executor = null ): Promise {
		if ( ! Rt::callable( $executor ) ) {
			Rt::fail( 'TypeError', 'Promise resolver ' . Rt::describe( $executor ) . ' is not a function' );
		}
		$promise              = new Promise( Rt::targetPrototype( $target, 'Promise' ) );
		[ $resolve, $reject ] = $promise->resolvers();
		try {
			Rt::call( $executor, null, $resolve, $reject );
		} catch ( \Throwable $error ) {
			Rt::call( $reject, null, Rt::caught( $error ) );
		}
		return $promise;
	}

	/**
	 * Creates a promise of a class, and the functions that settle it.
	 *
	 * @return array{0: Obj, 1: mixed, 2: mixed}
	 */
	private static function capability( mixed $constructor ): array {
		if ( Realm::intrinsic( 'Promise' ) === $constructor ) {
			$promise = new Promise();
			return array( $promise, ...$promise->resolvers() );
		}
		if ( ! Rt::isConstructor( $constructor ) ) {
			Rt::fail( 'TypeError', Rt::describe( $constructor ) . ' is not a constructor' );
		}
		$resolve  = null;
		$reject   = null;
		$executor = new Func(
			static function ( mixed $self, mixed $on_resolve = null, mixed $on_reject = null ) use ( &$resolve, &$reject ): void {
				if ( null !== $resolve || null !== $reject ) {
					Rt::fail( 'TypeError', 'Promise executor has already been invoked with non-undefined arguments' );
				}
				$resolve = $on_resolve;
				$reject  = $on_reject;
			},
			'',
			2,
			is_arrow: true
		);
		$promise  = Rt::construct( $constructor, array( $executor ) );
		if ( ! Rt::callable( $resolve ) || ! Rt::callable( $reject ) ) {
			Rt::fail( 'TypeError', 'Promise resolve or reject function is not callable' );
		}
		return array( $promise, $resolve, $reject );
	}

	private static function callback( mixed $callback ): ?\Closure {
		return $callback instanceof Func || Rt::callable( $callback ) ? static fn ( mixed $value ): mixed => Rt::call( $callback, null, $value ) : null;
	}

	public static function then( mixed $self, mixed $on_fulfilled = null, mixed $on_rejected = null ): Obj {
		if ( ! $self instanceof Promise ) {
			Rt::fail( 'TypeError', 'Method Promise.prototype.then called on incompatible receiver ' . Rt::describe( $self ) );
		}
		$constructor = Rt::species( $self, 'Promise' );
		if ( Realm::intrinsic( 'Promise' ) === $constructor ) {
			return $self->then( self::callback( $on_fulfilled ), self::callback( $on_rejected ) );
		}
		[ $promise, $resolve, $reject ] = self::capability( $constructor );
		$self->then( self::callback( $on_fulfilled ), self::callback( $on_rejected ), $resolve, $reject );
		return $promise;
	}

	public static function catch( mixed $self, mixed $on_rejected = null ): mixed {
		return Rt::invoke( $self, 'then', null, $on_rejected );
	}

	public static function finally( mixed $self, mixed $callback = null ): mixed {
		if ( ! $self instanceof Obj ) {
			Rt::fail( 'TypeError', 'Promise.prototype.finally called on a non-object' );
		}
		$constructor = Rt::species( $self, 'Promise' );
		if ( ! Rt::callable( $callback ) ) {
			return Rt::invoke( $self, 'then', $callback, $callback );
		}
		$wait = static fn ( \Closure $then ): Func => new Func(
			static fn ( mixed $_, mixed $value = null ): mixed => Rt::invoke( self::resolved( $constructor, Rt::call( $callback ) ), 'then', new Func( static fn (): mixed => $then( $value ), is_arrow: true ) ),
			'',
			1,
			is_arrow: true
		);
		return Rt::invoke( $self, 'then', $wait( static fn ( mixed $value ): mixed => $value ), $wait( static fn ( mixed $reason ) => throw Rt::throwable( $reason ) ) );
	}

	/** Returns the value if it is a promise of this class, or a promise for it. */
	private static function resolved( mixed $constructor, mixed $value ): Obj {
		if ( $value instanceof Promise && $value->get( 'constructor' ) === $constructor ) {
			return $value;
		}
		[ $promise, $resolve ] = self::capability( $constructor );
		Rt::call( $resolve, null, $value );
		return $promise;
	}

	private static function self( mixed $self ): Obj {
		return $self instanceof Obj ? $self : Rt::fail( 'TypeError', 'PromiseResolve called on non-object' );
	}

	public static function resolve( mixed $self, mixed $value = null ): Obj {
		return self::resolved( self::self( $self ), $value );
	}

	public static function reject( mixed $self, mixed $reason = null ): Obj {
		[ $promise, , $reject ] = self::capability( $self );
		Rt::call( $reject, null, $reason );
		return $promise;
	}

	public static function try( mixed $self, mixed $callback = null, mixed ...$arguments ): Obj {
		[ $promise, $resolve, $reject ] = self::capability( self::self( $self ) );
		try {
			Rt::call( $resolve, null, Rt::call( $callback, null, ...$arguments ) );
		} catch ( \Throwable $error ) {
			Rt::call( $reject, null, Rt::caught( $error ) );
		}
		return $promise;
	}

	public static function withResolvers( mixed $self ): Obj {
		[ $promise, $resolve, $reject ] = self::capability( $self );
		return new Obj(
			array(
				'promise' => $promise,
				'resolve' => $resolve,
				'reject'  => $reject,
			)
		);
	}

	/**
	 * Subscribes to all values.
	 *
	 * @param \Closure $start Gets the function that settles the result, and returns a function that gets
	 *                        the index of a value and returns the two callbacks for it.
	 */
	private static function subscribe( mixed $self, mixed $values, \Closure $start ): Obj {
		[ $promise, $resolve, $reject ] = self::capability( $self );
		try {
			$promise_resolve = $self->get( 'resolve' );
			if ( ! Rt::callable( $promise_resolve ) ) {
				Rt::fail( 'TypeError', 'Promise resolve or reject function is not callable' );
			}
			[ $callbacks, $end ] = $start( $resolve, $reject );
			$items               = Rt::iterate( $values );
			$index               = 0;
			foreach ( $items as $value ) {
				try {
					$next = Rt::call( $promise_resolve, $self, $value );
					Rt::invoke( $next, 'then', ...$callbacks( $index++ ) );
				} catch ( \Throwable $error ) {
					Rt::abort( $items, $error );
				}
			}
			$end();
		} catch ( \Throwable $error ) {
			Rt::call( $reject, null, Rt::caught( $error ) );
		}
		return $promise;
	}

	/** Waits for all values. */
	private static function collect( mixed $self, mixed $values, \Closure $callbacks, ?\Closure $finish = null ): Obj {
		return self::subscribe(
			$self,
			$values,
			static function ( mixed $resolve, mixed $reject ) use ( $callbacks, $finish ): array {
				$results = array();
				$missing = 1;
				$end     = static function () use ( &$results, &$missing, $resolve, $reject, $finish ): void {
					if ( 0 === --$missing ) {
						$finish ? $finish( $results, $reject ) : Rt::call( $resolve, null, new Arr( $results ) );
					}
				};
				$add     = static function ( int $index ) use ( &$results, &$missing, $end, $callbacks, $resolve, $reject ): array {
					$results[ $index ] = null;
					$is_done           = false;
					++$missing;
					$save  = static function ( mixed $value ) use ( &$results, &$is_done, $end, $index ): void {
						if ( ! $is_done ) {
							$is_done           = true;
							$results[ $index ] = $value;
							$end();
						}
					};
					$store = static fn ( \Closure $map ): Func => new Func( static fn ( mixed $_, mixed $value = null ) => $save( $map( $value ) ), '', 1, is_arrow: true );
					return $callbacks( $store, $resolve, $reject );
				};
				return array( $add, $end );
			}
		);
	}

	public static function all( mixed $self, mixed $values = null ): Obj {
		return self::collect( $self, $values, static fn ( \Closure $store, mixed $resolve, mixed $reject ): array => array( $store( static fn ( mixed $value ): mixed => $value ), $reject ) );
	}

	public static function allSettled( mixed $self, mixed $values = null ): Obj {
		$result = static fn ( string $status, string $key ): \Closure => static fn ( mixed $value ): Obj => new Obj(
			array(
				'status' => $status,
				$key     => $value,
			)
		);
		return self::collect( $self, $values, static fn ( \Closure $store ): array => array( $store( $result( 'fulfilled', 'value' ) ), $store( $result( 'rejected', 'reason' ) ) ) );
	}

	public static function any( mixed $self, mixed $values = null ): Obj {
		return self::collect(
			$self,
			$values,
			static fn ( \Closure $store, mixed $resolve ): array => array( $resolve, $store( static fn ( mixed $reason ): mixed => $reason ) ),
			static function ( array $errors, mixed $reject ): void {
				$error = Err::create( 'AggregateError', 'All promises were rejected' );
				$error->define( 'errors', new Arr( $errors ), Obj::NOT_ENUMERABLE );
				Rt::call( $reject, null, $error );
			}
		);
	}

	public static function race( mixed $self, mixed $values = null ): Obj {
		return self::subscribe( $self, $values, static fn ( mixed $resolve, mixed $reject ): array => array( static fn (): array => array( $resolve, $reject ), static fn () => null ) );
	}
}
