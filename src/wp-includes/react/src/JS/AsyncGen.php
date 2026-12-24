<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** The object that an async generator function returns. */
final class AsyncGen extends Obj {
	public const METHODS = Gen::METHODS;

	/** @var list<array{0: string, 1: mixed, 2: Promise}> */
	private array $queue  = array();
	private bool $running = false;

	public function __construct( private readonly Gen $generator, Obj $proto ) {
		$this->props = array();
		$this->proto = $proto;
	}

	private static ?Obj $iterator_prototype = null;

	/** The prototype of all async iterators. */
	public static function iteratorPrototype(): Obj {
		if ( ! self::$iterator_prototype ) {
			self::$iterator_prototype = new Obj();
			self::$iterator_prototype->define( Sym::wellKnown( 'asyncIterator' )->key, new Func( static fn ( mixed $self ): mixed => $self, '[Symbol.asyncIterator]', is_arrow: true ), Obj::NOT_ENUMERABLE );
			$dispose = static fn ( mixed $self ): Promise => Promise::async(
				static function () use ( $self ): void {
					$return = Rt::getMethod( $self, 'return' );
					Promise::await( $return ? Rt::call( $return, $self, null ) : null );
				}
			);
			self::$iterator_prototype->define( Sym::wellKnown( 'asyncDispose' )->key, new Func( $dispose, '[Symbol.asyncDispose]', is_arrow: true ), Obj::NOT_ENUMERABLE );
		}
		return self::$iterator_prototype;
	}

	private function step( string $method, mixed $value ): Promise {
		$promise       = new Promise();
		$this->queue[] = array( $method, $value, $promise );
		if ( ! $this->running ) {
			$this->running = true;
			Promise::async( $this->work( ... ) );
		}
		return $promise;
	}

	/** Answers the calls one after the other. The first one starts at once. */
	private function work(): void {
		while ( $this->queue ) {
			[ $method, $value, $promise ] = array_shift( $this->queue );
			try {
				if ( 'return' === $method ) {
					try {
						$value = Promise::await( $value );
					} catch ( \Throwable $error ) {
						$method = 'throw';
						$value  = Rt::caught( $error );
					}
				}
				$result = Gen::$method( $this->generator, $value );
				while ( true ) {
					try {
						$result->props['value'] = Promise::await( $result->props['value'] );
						break;
					} catch ( \Throwable $error ) {
						// The generator can catch the error of a promise that it yields.
						$result = Gen::throw( $this->generator, Rt::caught( $error ) );
					}
				}
				$promise->resolve( $result );
			} catch ( \Throwable $error ) {
				$promise->reject( Rt::caught( $error ) );
			}
		}
		$this->running = false;
	}

	public static function next( AsyncGen $self, mixed $value = null ): Promise {
		return $self->step( 'next', $value );
	}

	public static function return( AsyncGen $self, mixed $value = null ): Promise {
		return $self->step( 'return', $value );
	}

	public static function throw( AsyncGen $self, mixed $value = null ): Promise {
		return $self->step( 'throw', $value );
	}

	/** Returns the values for `for await`. */
	public static function iterate( mixed $value ): \Generator {
		$method = $value instanceof Obj ? $value->get( Sym::wellKnown( 'asyncIterator' )->key ) : null;
		if ( ! $method instanceof Func ) {
			foreach ( Rt::iterate( $value ) as $item ) {
				yield Promise::await( $item );
			}
			return;
		}
		$iterator = ( $method->call )( $value );
		$done     = false;
		try {
			while ( true ) {
				$done   = true;
				$result = Promise::await( Rt::invoke( $iterator, 'next' ) );
				if ( Rt::truthy( Rt::get( $result, 'done' ) ) ) {
					return;
				}
				$done = false;
				yield Rt::get( $result, 'value' );
			}
		} finally {
			if ( ! $done && Rt::get( $iterator, 'return' ) instanceof Func ) {
				Promise::await( Rt::invoke( $iterator, 'return' ) );
			}
		}
	}

	/** Returns the values for `yield*`. */
	public static function delegate( mixed $value ): \Generator {
		$method   = Rt::getMethod( $value, Sym::wellKnown( 'asyncIterator' )->key );
		$iterator = $method ? Rt::call( $method, $value ) : Rt::iterator( $value );
		if ( ! $iterator instanceof Obj ) {
			Rt::fail( 'TypeError', 'Result of the Symbol.asyncIterator method is not an object' );
		}
		return Gen::forward( $iterator, $iterator->get( 'next' ), Promise::await( ... ) );
	}
}
