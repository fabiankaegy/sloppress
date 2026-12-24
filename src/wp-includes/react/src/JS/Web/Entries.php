<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Arr, Gen, Obj, Rt};

/**
 * Loops over an object with names and values, such as `FormData`.
 *
 * A class has `current()`, which returns the list of names and values, and fails for other objects. A loop asks for it again each time, because code can change the list meanwhile.
 */
trait Entries {
	public static function forEach( Obj $self, mixed ...$arguments ): void {
		self::current( $self );
		self::need( $arguments, 1 );
		if ( ! Rt::callable( $arguments[0] ) ) {
			Rt::fail( 'TypeError', 'The callback has to be a function' );
		}
		for ( $index = 0; $entry = self::current( $self )[ $index ] ?? null; $index++ ) {
			Rt::call( $arguments[0], $arguments[1] ?? null, $entry[1], $entry[0], $self );
		}
	}

	/** @param \Closure(array{0: string, 1: mixed}): mixed $pick */
	private static function iterator( Obj $self, \Closure $pick ): Gen {
		self::current( $self );
		return Gen::native(
			self::TAG . ' Iterator',
			static function () use ( $self, $pick ): \Generator {
				for ( $index = 0; $entry = self::current( $self )[ $index ] ?? null; $index++ ) {
					yield $pick( $entry );
				}
			}
		);
	}

	public static function entries( Obj $self ): Gen {
		return self::iterator( $self, static fn ( array $entry ): Arr => new Arr( $entry ) );
	}

	public static function keys( Obj $self ): Gen {
		return self::iterator( $self, static fn ( array $entry ): string => $entry[0] );
	}

	public static function values( Obj $self ): Gen {
		return self::iterator( $self, static fn ( array $entry ): mixed => $entry[1] );
	}
}
