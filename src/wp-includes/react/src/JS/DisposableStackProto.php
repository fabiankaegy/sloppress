<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function array_key_exists;

/** `DisposableStack`, which cleans up what `using` cannot. */
class DisposableStackProto extends Builtin {
	public const METHODS = array(
		'adopt'   => 2,
		'defer'   => 1,
		'dispose' => 0,
		'move'    => 0,
		'use'     => 1,
	);
	public const GETTERS = array( 'disposed' );
	public const SYMBOLS = array( 'dispose' => 'dispose' );
	public const TAG     = 'DisposableStack';

	public static function make( Obj $target ): Obj {
		return new Obj( array( "\0" . static::TAG => array() ), Rt::targetPrototype( $target, static::TAG ) );
	}

	/** Returns the functions that clean up, or `null` when they already ran. */
	private static function tasks( mixed $self ): ?array {
		$key = "\0" . static::TAG;
		return $self instanceof Obj && array_key_exists( $key, $self->props ) ? $self->props[ $key ] : Rt::fail( 'TypeError', 'The receiver is not a ' . static::TAG );
	}

	private static function add( mixed $self, ?\Closure $task ): void {
		$self->props[ "\0" . static::TAG ][] = $task;
	}

	private static function open( mixed $self ): array {
		return self::tasks( $self ) ?? Rt::fail( 'ReferenceError', static::TAG . ' is already disposed' );
	}

	public static function disposed( mixed $self ): bool {
		return null === self::tasks( $self );
	}

	public static function use( mixed $self, mixed $value = null ): mixed {
		self::open( $self );
		if ( null === $value || Nil::Null === $value ) {
			self::add( $self, null );
			return $value;
		}
		if ( ! $value instanceof Obj ) {
			Rt::fail( 'TypeError', Rt::describe( $value ) . ' is not an object' );
		}
		self::add( $self, static::disposer( $value ) ?? Rt::fail( 'TypeError', 'The object cannot be disposed' ) );
		return $value;
	}

	/** Returns the function that disposes an object. */
	protected static function disposer( Obj $value ): ?\Closure {
		$method = Rt::getMethod( $value, Sym::wellKnown( 'dispose' )->key );
		return $method ? static fn (): mixed => Rt::call( $method, $value ) : null;
	}

	public static function adopt( mixed $self, mixed $value = null, mixed $dispose = null ): mixed {
		self::open( $self );
		self::add( $self, Rt::callable( $dispose ) ? static fn (): mixed => Rt::call( $dispose, null, $value ) : Rt::fail( 'TypeError', Rt::describe( $dispose ) . ' is not a function' ) );
		return $value;
	}

	public static function defer( mixed $self, mixed $dispose = null ): void {
		self::open( $self );
		self::add( $self, Rt::callable( $dispose ) ? static fn (): mixed => Rt::call( $dispose ) : Rt::fail( 'TypeError', Rt::describe( $dispose ) . ' is not a function' ) );
	}

	/** Gives everything to a new stack. */
	public static function move( mixed $self ): Obj {
		$tasks = self::open( $self );
		$stack = new Obj( array( "\0" . static::TAG => $tasks ), Realm::prototype( static::TAG ) );

		$self->props[ "\0" . static::TAG ] = null;
		return $stack;
	}

	public static function dispose( mixed $self ): void {
		self::run( $self );
	}

	/** Runs the functions, the last one first. An error does not stop the others. */
	protected static function run( mixed $self, ?\Closure $wait = null ): void {
		$tasks = self::tasks( $self );

		$self->props[ "\0" . static::TAG ] = null;

		$failed = null;
		foreach ( array_reverse( $tasks ?? array() ) as $task ) {
			try {
				$result = $task ? $task() : null;
				if ( $wait ) {
					$wait( $result );
				}
			} catch ( \Throwable $error ) {
				$failed = $failed
					? new JsThrow( ErrorProto::create( 'SuppressedError', Realm::intrinsic( 'SuppressedError' ), array( Rt::caught( $error ), Rt::caught( $failed ) ) ) )
					: $error;
			}
		}
		if ( $failed ) {
			throw $failed;
		}
	}
}
