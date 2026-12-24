<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** The object that a generator function returns, and the iterators of native objects. */
final class Gen extends Obj {
	public const METHODS       = array(
		'next'   => 1,
		'return' => 1,
		'throw'  => 1,
	);
	public const ITERATOR_METHODS = array(
		'drop'    => 1,
		'every'   => 1,
		'filter'  => 1,
		'find'    => 1,
		'flatMap' => 1,
		'forEach' => 1,
		'map'     => 1,
		'reduce'  => 1,
		'some'    => 1,
		'take'    => 1,
		'toArray' => 0,
	);

	private bool $started = false;
	private bool $done    = false;

	private function __construct( private readonly \Generator $generator ) {
		$this->props = array();
		$this->proto = Realm::$generator ??= Realm::generator();
	}

	public function className(): string {
		return 'Generator';
	}

	public static function from( \Generator $generator ): self {
		return new self( $generator );
	}

	private static function result( mixed $value, bool $done ): Obj {
		return new Obj(
			array(
				'value' => $value,
				'done'  => $done,
			)
		);
	}

	/** Runs the generator to its next value. */
	private function step( \Closure $run ): Obj {
		try {
			$run();
			$valid = $this->generator->valid();
		} catch ( GeneratorReturn $return ) {
			$this->done = true;
			return self::result( $return->value, true );
		} catch ( \Throwable $error ) {
			$this->done = true;
			throw $error;
		}
		if ( $valid ) {
			return self::result( $this->generator->current(), false );
		}
		$this->done = true;
		return self::result( $this->generator->getReturn(), true );
	}

	public static function next( Gen $self, mixed $value = null ): Obj {
		if ( $self->done ) {
			return self::result( null, true );
		}
		if ( ! $self->started ) {
			$self->started = true;
			return $self->step( static fn () => $self->generator->rewind() );
		}
		return $self->step( static fn () => $self->generator->send( $value ) );
	}

	public static function return( Gen $self, mixed $value = null ): Obj {
		if ( $self->done || ! $self->started ) {
			$self->done = true;
			return self::result( $value, true );
		}
		return $self->step( static fn () => $self->generator->throw( new GeneratorReturn( $value ) ) );
	}

	public static function throw( Gen $self, mixed $error = null ): Obj {
		if ( $self->done || ! $self->started ) {
			$self->done = true;
			throw Rt::throwable( $error );
		}
		return $self->step( static fn () => $self->generator->throw( Rt::throwable( $error ) ) );
	}

	/** Returns the PHP generator, for `foreach` and `yield from`. */
	public function iterate(): \Generator {
		if ( $this->started || $this->done ) {
			return $this->rest();
		}
		$this->started = true;
		$this->done    = true;
		return $this->generator;
	}

	private function rest(): \Generator {
		while ( ! $this->done ) {
			$result = self::next( $this );
			if ( $result->props['done'] ) {
				return $result->props['value'];
			}
			yield $result->props['value'];
		}
	}

	/** Returns a generator for `yield*`. */
	public static function delegate( mixed $value ): iterable {
		return $value instanceof self ? $value->iterate() : ( static function () use ( $value ) {
			foreach ( Rt::iterate( $value ) as $item ) {
				yield $item;
			}
		} )();
	}

	// The methods that all iterators have.

	public static function toArray( mixed $self ): Arr {
		return new Arr( Rt::list( $self ) );
	}

	public static function map( mixed $self, mixed $callback = null ): self {
		return new self(
			( static function () use ( $self, $callback ) {
				$index = 0;
				foreach ( Rt::iterate( $self ) as $value ) {
					yield Rt::call( $callback, null, $value, $index++ );
				}
			} )()
		);
	}

	public static function filter( mixed $self, mixed $callback = null ): self {
		return new self(
			( static function () use ( $self, $callback ) {
				$index = 0;
				foreach ( Rt::iterate( $self ) as $value ) {
					if ( Rt::truthy( Rt::call( $callback, null, $value, $index++ ) ) ) {
						yield $value;
					}
				}
			} )()
		);
	}

	public static function flatMap( mixed $self, mixed $callback = null ): self {
		return new self(
			( static function () use ( $self, $callback ) {
				$index = 0;
				foreach ( Rt::iterate( $self ) as $value ) {
					foreach ( Rt::iterate( Rt::call( $callback, null, $value, $index++ ) ) as $item ) {
						yield $item;
					}
				}
			} )()
		);
	}

	public static function take( mixed $self, mixed $limit = null ): self {
		return new self(
			( static function () use ( $self, $limit ) {
				$left = Rt::int( $limit );
				if ( $left > 0 ) {
					foreach ( Rt::iterate( $self ) as $value ) {
						yield $value;
						if ( 0 === --$left ) {
							return;
						}
					}
				}
			} )()
		);
	}

	public static function drop( mixed $self, mixed $limit = null ): self {
		return new self(
			( static function () use ( $self, $limit ) {
				$left = Rt::int( $limit );
				foreach ( Rt::iterate( $self ) as $value ) {
					if ( $left-- <= 0 ) {
						yield $value;
					}
				}
			} )()
		);
	}

	public static function forEach( mixed $self, mixed $callback = null ): void {
		$index = 0;
		foreach ( Rt::iterate( $self ) as $value ) {
			Rt::call( $callback, null, $value, $index++ );
		}
	}

	public static function reduce( mixed $self, mixed $callback = null, mixed ...$initial ): mixed {
		return ArrayProto::reduce( self::toArray( $self ), $callback, ...$initial );
	}

	public static function some( mixed $self, mixed $callback = null ): bool {
		$index = 0;
		foreach ( Rt::iterate( $self ) as $value ) {
			if ( Rt::truthy( Rt::call( $callback, null, $value, $index++ ) ) ) {
				return true;
			}
		}
		return false;
	}

	public static function every( mixed $self, mixed $callback = null ): bool {
		$index = 0;
		foreach ( Rt::iterate( $self ) as $value ) {
			if ( ! Rt::truthy( Rt::call( $callback, null, $value, $index++ ) ) ) {
				return false;
			}
		}
		return true;
	}

	public static function find( mixed $self, mixed $callback = null ): mixed {
		$index = 0;
		foreach ( Rt::iterate( $self ) as $value ) {
			if ( Rt::truthy( Rt::call( $callback, null, $value, $index++ ) ) ) {
				return $value;
			}
		}
		return null;
	}
}
