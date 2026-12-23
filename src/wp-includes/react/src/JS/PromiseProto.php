<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `Promise` and `Promise.prototype` */
final class PromiseProto {
	public const METHODS        = array(
		'then'    => 2,
		'catch'   => 1,
		'finally' => 1,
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

	private static function callback( mixed $callback ): ?\Closure {
		return $callback instanceof Func ? static fn ( mixed $value ): mixed => ( $callback->call )( null, $value ) : null;
	}

	public static function then( Promise $self, mixed $on_fulfilled = null, mixed $on_rejected = null ): Promise {
		return $self->then( self::callback( $on_fulfilled ), self::callback( $on_rejected ) );
	}

	public static function catch( mixed $self, mixed $on_rejected = null ): mixed {
		return Rt::invoke( $self, 'then', null, $on_rejected );
	}

	public static function finally( Promise $self, mixed $callback = null ): Promise {
		return $self->then(
			static fn ( mixed $value ): Promise => Promise::of( Rt::call( $callback ) )->then( static fn (): mixed => $value ),
			static fn ( mixed $reason ): Promise => Promise::of( Rt::call( $callback ) )->then( static fn () => throw Rt::throwable( $reason ) )
		);
	}

	public static function resolve( mixed $self, mixed $value = null ): Promise {
		return Promise::of( $value );
	}

	public static function reject( mixed $self, mixed $reason = null ): Promise {
		return Promise::rejected( $reason );
	}

	public static function try( mixed $self, mixed $callback = null, mixed ...$arguments ): Promise {
		return Promise::sync( static fn (): mixed => Rt::call( $callback, null, ...$arguments ) );
	}

	public static function withResolvers( mixed $self ): Obj {
		$promise              = new Promise();
		[ $resolve, $reject ] = $promise->resolvers();
		return new Obj(
			array(
				'promise' => $promise,
				'resolve' => $resolve,
				'reject'  => $reject,
			)
		);
	}

	/** Waits for all values, and maps the result of each. */
	private static function collect( mixed $values, \Closure $fulfilled, \Closure $rejected ): Promise {
		$promise = new Promise();
		$list    = Rt::list( $values );
		$missing = count( $list );
		$results = array_fill( 0, $missing, null );
		$store   = static function ( int $index, mixed $value ) use ( &$results, &$missing, $promise ): void {
			$results[ $index ] = $value;
			if ( 0 === --$missing ) {
				$promise->resolve( new Arr( $results ) );
			}
		};
		foreach ( $list as $index => $value ) {
			Promise::of( $value )->subscribe(
				static fn ( mixed $value ) => $store( $index, $fulfilled( $value ) ),
				static fn ( mixed $reason ) => $rejected( $reason, $promise, static fn ( mixed $value ) => $store( $index, $value ) )
			);
		}
		if ( ! $list ) {
			$promise->resolve( new Arr() );
		}
		return $promise;
	}

	public static function all( mixed $self, mixed $values = null ): Promise {
		return self::collect( $values, static fn ( mixed $value ): mixed => $value, static fn ( mixed $reason, Promise $promise ) => $promise->reject( $reason ) );
	}

	public static function allSettled( mixed $self, mixed $values = null ): Promise {
		return self::collect(
			$values,
			static fn ( mixed $value ): Obj => new Obj(
				array(
					'status' => 'fulfilled',
					'value'  => $value,
				)
			),
			static fn ( mixed $reason, Promise $promise, \Closure $store ) => $store(
				new Obj(
					array(
						'status' => 'rejected',
						'reason' => $reason,
					)
				)
			)
		);
	}

	public static function race( mixed $self, mixed $values = null ): Promise {
		$promise = new Promise();
		foreach ( Rt::list( $values ) as $value ) {
			Promise::of( $value )->subscribe( $promise->resolve( ... ), $promise->reject( ... ) );
		}
		return $promise;
	}

	public static function any( mixed $self, mixed $values = null ): Promise {
		$promise = new Promise();
		$list    = Rt::list( $values );
		$missing = count( $list );
		$errors  = array_fill( 0, $missing, null );
		$fail    = static function () use ( &$errors, $promise ): void {
			$error                  = Err::create( 'AggregateError', 'All promises were rejected' );
			$error->props['errors'] = new Arr( $errors );
			$promise->reject( $error );
		};
		foreach ( $list as $index => $value ) {
			Promise::of( $value )->subscribe(
				$promise->resolve( ... ),
				static function ( mixed $reason ) use ( &$errors, &$missing, $index, $fail ): void {
					$errors[ $index ] = $reason;
					if ( 0 === --$missing ) {
						$fail();
					}
				}
			);
		}
		if ( ! $list ) {
			$fail();
		}
		return $promise;
	}
}
