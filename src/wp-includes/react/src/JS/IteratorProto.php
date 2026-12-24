<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function count, in_array, is_nan, is_string;

/** `Iterator`, with the methods that all iterators have. */
final class IteratorProto extends Builtin {
	public const METHODS        = array(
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
	public const STATIC_METHODS = array(
		'concat' => 0,
		'from'   => 1,
		'zip'    => 1,
	);

	private const HELPER = 'Iterator Helper';

	public static function setUp( Obj $proto ): void {
		foreach ( array(
			'iterator' => static fn ( mixed $self ): mixed => $self,
			'dispose'  => static function ( mixed $self ): void {
				$return = Rt::getMethod( $self, 'return' );
				if ( $return ) {
					Rt::call( $return, $self );
				}
			},
		) as $symbol => $function ) {
			$proto->define( Sym::wellKnown( $symbol )->key, new Func( $function, "[Symbol.$symbol]", is_arrow: true ), Obj::NOT_ENUMERABLE );
		}
		// These cannot be plain properties, because assigning them to an object that inherits them has to work.
		foreach ( array(
			'constructor'                       => static fn (): mixed => Realm::intrinsic( 'Iterator' ),
			Sym::wellKnown( 'toStringTag' )->key => static fn (): string => 'Iterator',
		) as $key => $get ) {
			$set  = static function ( mixed $self, mixed $value = null ) use ( $proto, $key ): void {
				if ( ! $self instanceof Obj || $self === $proto ) {
					Rt::fail( 'TypeError', 'Cannot assign to this property' );
				}
				$self->hasOwn( $key ) ? $self->set( $key, $value ) : $self->define( $key, $value );
			};
			$name = 'constructor' === $key ? $key : '[Symbol.toStringTag]';
			$proto->define( $key, new Accessor( new Func( $get, "get $name", is_arrow: true ), new Func( $set, "set $name", 1, is_arrow: true ) ), Obj::NOT_ENUMERABLE );
		}
	}

	public static function make( Obj $target ): Obj {
		return Realm::intrinsic( 'Iterator' ) === $target ? Rt::fail( 'TypeError', 'Abstract class Iterator not directly constructable' ) : new Obj( array(), Rt::targetPrototype( $target, 'Iterator' ) );
	}

	private static function self( mixed $self ): Obj {
		return $self instanceof Obj ? $self : Rt::fail( 'TypeError', 'Iterator.prototype method called on something that is not an object' );
	}

	/** Runs a check whose error also closes the iterator. */
	private static function check( Obj $self, \Closure $check ): mixed {
		try {
			return $check();
		} catch ( \Throwable $error ) {
			Rt::close( $self, true );
			throw $error;
		}
	}

	private static function callback( Obj $self, mixed $callback ): \Closure {
		return self::check( $self, static fn (): \Closure => ArrayProto::callback( $callback ) );
	}

	/** Goes through the values, and closes the iterator if the function throws. */
	private static function each( Obj $self, mixed $next, \Closure $function ): \Generator {
		$items = Rt::iterateObject( $self, $next );
		$index = 0;
		foreach ( $items as $value ) {
			try {
				yield from $function( $value, $index++ );
			} catch ( \Throwable $error ) {
				if ( $error instanceof GeneratorReturn ) {
					// Frees the generator, which closes the iterator. An error in there counts.
					unset( $items );
					throw $error;
				}
				Rt::abort( $items, $error );
			}
		}
	}

	private static function helper( Obj $self, \Closure $function ): Gen {
		$next = $self->get( 'next' );
		return Gen::native( self::HELPER, static fn (): \Generator => self::each( $self, $next, $function ), $self );
	}

	/** Finds the first value that a function returns something for. */
	private static function first( mixed $self, mixed $callback, \Closure $function ): mixed {
		$self  = self::self( $self );
		$call  = self::callback( $self, $callback );
		$items = Rt::iterateObject( $self, $self->get( 'next' ) );
		$index = 0;
		foreach ( $items as $value ) {
			try {
				$result = $function( $call( null, $value, $index++ ), $value );
			} catch ( \Throwable $error ) {
				Rt::abort( $items, $error );
			}
			if ( $result ) {
				return $result[0];
			}
		}
		return null;
	}

	public static function map( mixed $self, mixed $callback = null ): Gen {
		$self = self::self( $self );
		$call = self::callback( $self, $callback );
		return self::helper( $self, static fn ( mixed $value, int $index ): \Generator => yield $call( null, $value, $index ) );
	}

	public static function filter( mixed $self, mixed $callback = null ): Gen {
		$self = self::self( $self );
		$call = self::callback( $self, $callback );
		return self::helper(
			$self,
			static function ( mixed $value, int $index ) use ( $call ): \Generator {
				if ( Rt::truthy( $call( null, $value, $index ) ) ) {
					yield $value;
				}
			}
		);
	}

	public static function flatMap( mixed $self, mixed $callback = null ): Gen {
		$self = self::self( $self );
		$call = self::callback( $self, $callback );
		return self::helper(
			$self,
			static function ( mixed $value, int $index ) use ( $call ): \Generator {
				$inner = self::flattenable( $call( null, $value, $index ), false );
				foreach ( Rt::iterateObject( $inner, $inner->get( 'next' ) ) as $item ) {
					yield $item;
				}
			}
		);
	}

	/** Returns the iterator of a value, which can also be an iterator without `Symbol.iterator`. */
	private static function flattenable( mixed $value, bool $accept_strings ): Obj {
		if ( ! $value instanceof Obj && ! ( $accept_strings && is_string( $value ) ) ) {
			Rt::fail( 'TypeError', Rt::display( $value ) . ' is not an object' );
		}
		$method   = Rt::getMethod( $value, Sym::wellKnown( 'iterator' )->key );
		$iterator = $method ? Rt::call( $method, $value ) : $value;
		return $iterator instanceof Obj ? $iterator : Rt::fail( 'TypeError', Rt::display( $iterator ) . ' is not an object' );
	}

	private static function limit( Obj $self, mixed $limit ): int {
		return self::check(
			$self,
			static function () use ( $limit ): int {
				$number = Rt::num( $limit );
				if ( is_nan( (float) $number ) || $number <= -1 ) {
					Rt::fail( 'RangeError', Rt::display( $limit ) . ' must be positive' );
				}
				if ( is_finite( $number ) && $number > 9007199254740991 ) {
					Rt::fail( 'RangeError', Rt::display( $limit ) . ' is too large' );
				}
				return Rt::int( $number );
			}
		);
	}

	public static function take( mixed $self, mixed $limit = null ): Gen {
		$self = self::self( $self );
		$left = self::limit( $self, $limit );
		$next = $self->get( 'next' );
		return Gen::native(
			self::HELPER,
			static function () use ( $self, $left, $next ): \Generator {
				if ( 0 === $left ) {
					Rt::close( $self );
					return;
				}
				foreach ( Rt::iterateObject( $self, $next ) as $value ) {
					yield $value;
					if ( 0 === --$left ) {
						return;
					}
				}
			},
			$self
		);
	}

	public static function drop( mixed $self, mixed $limit = null ): Gen {
		$self = self::self( $self );
		$left = self::limit( $self, $limit );
		return self::helper(
			$self,
			static function ( mixed $value, int $index ) use ( $left ): \Generator {
				if ( $index >= $left ) {
					yield $value;
				}
			}
		);
	}

	public static function toArray( mixed $self ): Arr {
		$self = self::self( $self );
		return new Arr( iterator_to_array( Rt::iterateObject( $self, $self->get( 'next' ) ), false ) );
	}

	public static function forEach( mixed $self, mixed $callback = null ): void {
		self::first( $self, $callback, static fn (): array => array() );
	}

	public static function some( mixed $self, mixed $callback = null ): bool {
		return self::first( $self, $callback, static fn ( mixed $result ): array => Rt::truthy( $result ) ? array( true ) : array() ) ?? false;
	}

	public static function every( mixed $self, mixed $callback = null ): bool {
		return self::first( $self, $callback, static fn ( mixed $result ): array => Rt::truthy( $result ) ? array() : array( false ) ) ?? true;
	}

	public static function find( mixed $self, mixed $callback = null ): mixed {
		return self::first( $self, $callback, static fn ( mixed $result, mixed $value ): array => Rt::truthy( $result ) ? array( $value ) : array() );
	}

	public static function reduce( mixed $self, mixed $callback = null, mixed ...$initial ): mixed {
		$self   = self::self( $self );
		$call   = self::callback( $self, $callback );
		$items  = Rt::iterateObject( $self, $self->get( 'next' ) );
		$found  = (bool) $initial;
		$result = $initial[0] ?? null;
		$index  = 0;
		foreach ( $items as $value ) {
			try {
				$result = $found ? $call( null, $result, $value, $index ) : $value;
			} catch ( \Throwable $error ) {
				Rt::abort( $items, $error );
			}
			$found = true;
			++$index;
		}
		return $found ? $result : Rt::fail( 'TypeError', 'Reduce of a done iterator with no initial value' );
	}

	// `Iterator`

	public static function from( mixed $self, mixed $value = null ): Obj {
		$iterator = self::flattenable( $value, true );
		$next     = $iterator->get( 'next' );
		if ( Rt::hasInstance( Realm::intrinsic( 'Iterator' ), $iterator ) ) {
			return $iterator;
		}
		return new Obj(
			array(
				"\0iterator" => $iterator,
				"\0next"     => $next,
			),
			Realm::iterator( 'Wrap For Valid Iterator' )
		);
	}

	public static function concat( mixed $self, mixed ...$values ): Gen {
		$sources = array();
		foreach ( $values as $value ) {
			if ( ! $value instanceof Obj ) {
				Rt::fail( 'TypeError', Rt::display( $value ) . ' is not an object' );
			}
			$sources[] = array( $value, Rt::getMethod( $value, Sym::wellKnown( 'iterator' )->key ) ?? Rt::fail( 'TypeError', Rt::describe( $value ) . ' is not iterable' ) );
		}
		return Gen::native(
			self::HELPER,
			static function () use ( $sources ): \Generator {
				foreach ( $sources as [ $value, $method ] ) {
					$iterator = Rt::call( $method, $value );
					if ( ! $iterator instanceof Obj ) {
						Rt::fail( 'TypeError', Rt::display( $iterator ) . ' is not an object' );
					}
					foreach ( Rt::iterateObject( $iterator, $iterator->get( 'next' ) ) as $item ) {
						yield $item;
					}
				}
			}
		);
	}

	/** `Iterator.zip()`, for the usual case that all iterators have the same length or the shortest one decides. */
	public static function zip( mixed $self, mixed $iterables = null, mixed $options = null ): Gen {
		$mode      = $options instanceof Obj ? $options->get( 'mode' ) ?? 'shortest' : 'shortest';
		$iterators = array_map( static fn ( mixed $value ): Obj => self::flattenable( $value, false ), Rt::list( $iterables ) );
		if ( ! in_array( $mode, array( 'shortest', 'longest', 'strict' ), true ) ) {
			Rt::fail( 'TypeError', 'Invalid mode for Iterator.zip()' );
		}
		$padding = 'longest' === $mode ? Rt::nn( $options->get( 'padding' ) ) : null;
		$padding = null === $padding ? array() : Rt::list( $padding );
		return Gen::native(
			self::HELPER,
			static function () use ( $iterators, $mode, $padding ): \Generator {
				$sources = array_map( static fn ( Obj $iterator ): \Generator => Rt::iterateObject( $iterator ), $iterators );
				while ( $sources ) {
					$values = array();
					$done   = 0;
					foreach ( $sources as $index => $source ) {
						if ( $source->valid() ) {
							$values[] = $source->current();
							continue;
						}
						if ( 'shortest' === $mode ) {
							return;
						}
						++$done;
						$values[] = $padding[ $index ] ?? null;
					}
					if ( count( $sources ) === $done ) {
						return;
					}
					if ( $done && 'strict' === $mode ) {
						Rt::fail( 'TypeError', 'The iterators do not have the same length' );
					}
					yield new Arr( $values );
					foreach ( $sources as $source ) {
						$source->next();
					}
				}
			}
		);
	}
}
