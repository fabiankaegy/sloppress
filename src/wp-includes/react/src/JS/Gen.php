<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** The object that a generator function returns, and the iterators of native objects. */
final class Gen extends Obj {
	public const METHODS = array(
		'next'   => 1,
		'return' => 1,
		'throw'  => 1,
	);

	private bool $started = false;
	private bool $running = false;

	/** Becomes `null` when it is done, so that PHP can free what it uses. */
	private ?\Generator $generator;

	/**
	 * @param string   $tag    The kind of iterator, or an empty string for a generator from JavaScript code.
	 * @param Obj|null $source The iterator that a helper such as `iterator.map()` uses.
	 */
	private function __construct( \Generator $generator, private readonly string $tag, Obj $proto, private readonly ?Obj $source = null ) {
		$this->props     = array();
		$this->proto     = $proto;
		$this->generator = $generator;
	}

	public function className(): string {
		return '' === $this->tag ? 'Generator' : $this->tag;
	}

	public static function from( \Generator $generator, ?Obj $proto = null ): self {
		return new self( $generator, '', $proto ?? Realm::$generator ??= Realm::generator() );
	}

	/** Creates an iterator that native code has, such as an "Array Iterator". */
	public static function native( string $tag, \Closure $generator, ?Obj $source = null ): self {
		return new self( $generator(), $tag, Realm::iterator( $tag ), $source );
	}

	public static function result( mixed $value, bool $done ): Obj {
		return new Obj(
			array(
				'value' => $value,
				'done'  => $done,
			)
		);
	}

	/** Runs the generator to its next value. */
	private function step( \Closure $run ): Obj {
		if ( $this->running ) {
			Rt::fail( 'TypeError', 'Generator is already running' );
		}
		$this->running = true;
		$generator     = $this->generator;
		try {
			$run( $generator );
			if ( $generator->valid() ) {
				return self::result( $generator->current(), false );
			}
			$this->generator = null;
			return self::result( $generator->getReturn(), true );
		} catch ( GeneratorReturn $return ) {
			$this->generator = null;
			return self::result( $return->value, true );
		} catch ( \Throwable $error ) {
			$this->generator = null;
			throw $error;
		} finally {
			$this->running = false;
		}
	}

	/** Checks what a method was called on. Every kind of iterator has its own `next()`. */
	private static function self( mixed $self, string $tag = '' ): self {
		return $self instanceof self && $self->tag === $tag ? $self : Rt::fail( 'TypeError', 'Iterator method called on incompatible receiver ' . Rt::describe( $self ) );
	}

	public static function next( mixed $self, mixed $value = null ): Obj {
		return self::advance( self::self( $self ), $value );
	}

	public static function advance( self $self, mixed $value = null ): Obj {
		if ( ! $self->generator ) {
			return self::result( null, true );
		}
		if ( ! $self->started ) {
			$self->started = true;
			return $self->step( static fn ( \Generator $generator ) => $generator->rewind() );
		}
		return $self->step( static fn ( \Generator $generator ) => $generator->send( $value ) );
	}

	public static function return( mixed $self, mixed $value = null ): Obj {
		$self = self::self( $self );
		return self::end( $self, new GeneratorReturn( $value ) );
	}

	public static function throw( mixed $self, mixed $error = null ): Obj {
		$self = self::self( $self );
		return self::end( $self, Rt::throwable( $error ) );
	}

	/** Continues the generator with an exception. */
	private static function end( self $self, \Throwable $reason ): Obj {
		if ( $self->running ) {
			Rt::fail( 'TypeError', 'Generator is already running' );
		}
		if ( ! $self->generator || ! $self->started ) {
			$self->generator = null;
			return $reason instanceof GeneratorReturn ? self::result( $reason->value, true ) : throw $reason;
		}
		return $self->step( static fn ( \Generator $generator ) => $generator->throw( $reason ) );
	}

	/** The `next()` of native iterators. */
	public static function nextNative( string $tag, mixed $self ): Obj {
		return self::advance( self::self( $self, $tag ) );
	}

	/** The `return()` of iterator helpers. */
	public static function returnNative( string $tag, mixed $self ): Obj {
		$self = self::self( $self, $tag );
		if ( $self->generator && ! $self->started && ! $self->running ) {
			$self->generator = null;
			if ( $self->source ) {
				Rt::close( $self->source );
			}
			return self::result( null, true );
		}
		self::end( $self, new GeneratorReturn( null ) );
		return self::result( null, true );
	}

	/** Whether code did not change how iterating over it works. */
	public function isOrdinary(): bool {
		$next = $this->get( 'next' );
		return $next instanceof Func && $next->is_native_next && $this->get( Realm::$iterator ??= Sym::wellKnown( 'iterator' )->key ) === Realm::iteratorIdentity();
	}

	/** Returns the PHP generator, for `foreach` and `yield from`. */
	public function iterate(): \Generator {
		if ( $this->started || $this->running || ! $this->generator ) {
			return Rt::iterateObject( $this );
		}
		// It ends when the loop drops it, which runs its `finally` blocks.
		$generator       = $this->generator;
		$this->generator = null;
		return $generator;
	}

	/** Returns a generator for `yield*`. */
	public static function delegate( mixed $value ): \Generator {
		if ( $value instanceof self && $value->isOrdinary() && ! $value->started && $value->generator ) {
			return $value->iterate();
		}
		$iterator = Rt::iterator( $value );
		return self::forward( $iterator, $iterator->get( 'next' ) );
	}

	/** Passes everything on to another iterator. Async generators wait for what it returns. */
	public static function forward( Obj $iterator, mixed $next, ?\Closure $wait = null ): \Generator {
		$method   = $next;
		$argument = null;
		$is_end   = false;
		while ( true ) {
			$result = Rt::call( $method, $iterator, $argument );
			$result = $wait ? $wait( $result ) : $result;
			if ( ! $result instanceof Obj ) {
				Rt::fail( 'TypeError', 'Iterator result ' . Rt::display( $result ) . ' is not an object' );
			}
			if ( Rt::truthy( $result->get( 'done' ) ) ) {
				$value = $result->get( 'value' );
				return $is_end ? throw new GeneratorReturn( $value ) : $value;
			}
			$method = $next;
			$is_end = false;
			try {
				$argument = yield $result->get( 'value' );
			} catch ( GeneratorReturn $return ) {
				$method = Rt::getMethod( $iterator, 'return' ) ?? throw $return;
				$is_end = true;

				$argument = $return->value;
			} catch ( \Throwable $error ) {
				$method = Rt::getMethod( $iterator, 'throw' );
				if ( ! $method ) {
					$return = $wait ? Rt::getMethod( $iterator, 'return' ) : null;
					$return ? $wait( Rt::call( $return, $iterator ) ) : Rt::close( $iterator );
					Rt::fail( 'TypeError', 'The iterator does not provide a throw method' );
				}
				$argument = Rt::caught( $error );
			}
		}
	}
}
