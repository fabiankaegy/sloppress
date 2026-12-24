<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** A `Promise`. */
final class Promise extends Obj {
	public const PENDING   = 'pending';
	public const FULFILLED = 'fulfilled';
	public const REJECTED  = 'rejected';

	public private(set) string $state = self::PENDING;

	/** The result, or the reason why there is none. */
	public private(set) mixed $value = null;

	/** The render of server components that the code belongs to, also after it waited for something. */
	public static ?\WordPress\React\Flight\Request $context = null;

	private bool $resolved = false;

	/** @var list<array{0: \Closure, 1: \Closure}> */
	private array $reactions = array();

	/** @var ?\WeakMap<Obj, self> */
	private static ?\WeakMap $adopted = null;

	private static ?bool $is_webassembly = null;

	/** @var ?\WeakMap<\Fiber, true> */
	private static ?\WeakMap $fibers = null;

	public function __construct( ?Obj $proto = null ) {
		parent::__construct( array(), $proto ?? Realm::$promise ??= Realm::prototype( 'Promise' ) );
	}

	public function className(): string {
		return 'Promise';
	}

	public static function of( mixed $value ): self {
		if ( $value instanceof self && $value->get( 'constructor' ) === Realm::intrinsic( 'Promise' ) ) {
			return $value;
		}
		$promise = new self();
		$promise->resolve( $value );
		return $promise;
	}

	/** The promise for something with a `then()` method, which is the same one every time. */
	public static function adopt( Obj $thenable ): self {
		if ( $thenable instanceof self ) {
			return $thenable;
		}
		self::$adopted ??= new \WeakMap();
		if ( ! isset( self::$adopted[ $thenable ] ) ) {
			$then                       = $thenable->get( 'then' );
			$is_thenable                = Rt::callable( $then );
			self::$adopted[ $thenable ] = $is_thenable ? new self() : self::of( $thenable );
			if ( $is_thenable ) {
				// It can call back at once.
				self::$adopted[ $thenable ]->follow( $thenable, $then );
			}
		}
		return self::$adopted[ $thenable ];
	}

	public static function rejected( mixed $reason ): self {
		$promise = new self();
		$promise->reject( $reason );
		return $promise;
	}

	public function resolve( mixed $value ): void {
		if ( $this->resolved ) {
			return;
		}
		$this->resolved = true;
		if ( $value === $this ) {
			$this->settle( self::REJECTED, Err::create( 'TypeError', 'Chaining cycle detected for promise #<Promise>' ) );
			return;
		}
		if ( $value instanceof Obj ) {
			try {
				$then = $value->get( 'then' );
			} catch ( \Throwable $error ) {
				$this->settle( self::REJECTED, Rt::caught( $error ) );
				return;
			}
			if ( $value instanceof self && Realm::$promise?->get( 'then' ) === $then && Realm::intrinsic( 'Promise' ) === $value->get( 'constructor' ) ) {
				// The same as below, without functions and promises that nothing can see.
				Loop::enqueue(
					fn () => $value->subscribe(
						fn ( mixed $result ) => $this->settle( self::FULFILLED, $result ),
						fn ( mixed $reason ) => $this->settle( self::REJECTED, $reason )
					)
				);
				return;
			}
			if ( Rt::callable( $then ) ) {
				Loop::enqueue( fn () => $this->follow( $value, $then ) );
				return;
			}
		}
		$this->settle( self::FULFILLED, $value );
	}

	/** Follows an object with a `then()` method. */
	private function follow( Obj $value, mixed $then ): void {
		$this->resolved             = false;
		[ $on_resolve, $on_reject ] = $this->resolvers();
		try {
			Rt::call( $then, $value, $on_resolve, $on_reject );
		} catch ( \Throwable $error ) {
			Rt::call( $on_reject, null, Rt::caught( $error ) );
		}
	}

	/** @return array{0: Func, 1: Func} The functions that `new Promise()` passes to its callback. */
	public function resolvers(): array {
		$is_done = false;
		$once    = static fn ( \Closure $settle ): Func => new Func(
			static function ( mixed $self, mixed $value = null ) use ( &$is_done, $settle ): void {
				if ( ! $is_done ) {
					$is_done = true;
					$settle( $value );
				}
			},
			'',
			1,
			is_arrow: true
		);
		return array( $once( $this->resolve( ... ) ), $once( $this->reject( ... ) ) );
	}

	/** Settles it with exactly this value, even if that is another promise. */
	public function fulfill( mixed $value ): void {
		if ( ! $this->resolved ) {
			$this->resolved = true;
			$this->settle( self::FULFILLED, $value );
		}
	}

	public function reject( mixed $reason ): void {
		if ( ! $this->resolved ) {
			$this->resolved = true;
			$this->settle( self::REJECTED, $reason );
		}
	}

	private function settle( string $state, mixed $value ): void {
		$this->state     = $state;
		$this->value     = $value;
		$reactions       = $this->reactions;
		$this->reactions = array();
		foreach ( $reactions as $reaction ) {
			$this->react( $reaction );
		}
	}

	/** @param array{0: \Closure, 1: \Closure} $reaction */
	private function react( array $reaction ): void {
		$value    = $this->value;
		$callback = $reaction[ self::FULFILLED === $this->state ? 0 : 1 ];
		Loop::enqueue( static fn () => $callback( $value ) );
	}

	/** Calls one of the functions when there is a result, without creating another promise. */
	public function subscribe( \Closure $on_fulfilled, \Closure $on_rejected ): void {
		$reaction = array( $on_fulfilled, $on_rejected );
		if ( self::PENDING === $this->state ) {
			$this->reactions[] = $reaction;
		} else {
			$this->react( $reaction );
		}
	}

	/** Runs a function in the context that was active when the current code ran. */
	private static function within( ?object $context, \Closure $function ): void {
		$previous      = self::$context;
		self::$context = $context;
		try {
			$function();
		} finally {
			self::$context = $previous;
		}
	}

	/** With `$resolve` and `$reject`, these get the result instead of a new promise. */
	public function then( ?\Closure $on_fulfilled = null, ?\Closure $on_rejected = null, mixed $resolve = null, mixed $reject = null ): self {
		$next    = new self();
		$resolve = $resolve ? static fn ( mixed $value ) => Rt::call( $resolve, null, $value ) : $next->resolve( ... );
		$reject  = $reject ? static fn ( mixed $reason ) => Rt::call( $reject, null, $reason ) : $next->reject( ... );
		$context = self::$context;
		$run     = static function ( ?\Closure $callback, bool $failed ) use ( $resolve, $reject, $context ): \Closure {
			return static function ( mixed $value ) use ( $callback, $failed, $resolve, $reject, $context ): void {
				if ( ! $callback ) {
					$failed ? $reject( $value ) : $resolve( $value );
					return;
				}
				self::within(
					$context,
					static function () use ( $callback, $resolve, $reject, $value ): void {
						try {
							$result = $callback( $value );
						} catch ( \Throwable $error ) {
							$reject( Rt::caught( $error ) );
							return;
						}
						$resolve( $result );
					}
				);
			};
		};
		$this->subscribe( $run( $on_fulfilled, false ), $run( $on_rejected, true ) );
		return $next;
	}

	/** Runs a function that can wait for other promises. */
	public static function async( \Closure $body ): self {
		// Fibers crash PHP in WebAssembly, for example in WordPress Playground. There, `await()` runs other code itself, so async functions finish one after the other.
		if ( self::$is_webassembly ??= 'Emscripten' === php_uname( 's' ) ) {
			return self::sync( $body );
		}
		$promise = new self();
		$fiber   = new \Fiber(
			static function () use ( $body, $promise ): void {
				try {
					$promise->resolve( $body() );
				} catch ( \Throwable $error ) {
					$promise->reject( Rt::caught( $error ) );
				}
			}
		);

		self::$fibers         ??= new \WeakMap();
		self::$fibers[ $fiber ] = true;
		$fiber->start();
		return $promise;
	}

	/** Runs a function without `await`, whose errors reject the promise. */
	public static function sync( \Closure $body ): self {
		$promise = new self();
		try {
			$promise->resolve( $body() );
		} catch ( \Throwable $error ) {
			$promise->reject( Rt::caught( $error ) );
		}
		return $promise;
	}

	/** Waits for a value. In an async function, other code runs meanwhile. */
	public static function await( mixed $value ): mixed {
		$promise = self::of( $value );
		$fiber   = \Fiber::getCurrent();
		if ( $fiber && isset( self::$fibers[ $fiber ] ) ) {
			$context = self::$context;
			$resume  = static fn () => self::within( $context, $fiber->resume( ... ) );
			$promise->subscribe( $resume, $resume );
			\Fiber::suspend();
		} elseif ( ! Loop::run( static fn (): bool => self::PENDING !== $promise->state ) ) {
			throw new \LogicException( 'This promise can never settle, because nothing is left that could resolve it.' );
		}
		if ( self::REJECTED === $promise->state ) {
			throw Rt::throwable( $promise->value );
		}
		return $promise->value;
	}
}
