<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Builtin, Nil, Obj, Rt, StringProto};

use function count, implode, in_array;

/** What the classes of the web platform have in common, https://webidl.spec.whatwg.org. */
abstract class Type extends Builtin {
	public const IS_WEB = true;

	protected static function need( array $arguments, int $count ): void {
		if ( count( $arguments ) < $count ) {
			Rt::fail( 'TypeError', "$count argument" . ( 1 === $count ? '' : 's' ) . ' required, but only ' . count( $arguments ) . ' present.' );
		}
	}

	/**
	 * Changes the first entry with a name, or adds one, and removes the others.
	 *
	 * @param list<array{0: string, 1: mixed}> $entries
	 * @return list<array{0: string, 1: mixed}>
	 */
	public static function replaced( array $entries, string $name, mixed $value ): array {
		$index  = array_find_key( $entries, static fn ( array $entry ): bool => $entry[0] === $name ) ?? count( $entries );
		$result = array_filter( $entries, static fn ( array $entry ): bool => $entry[0] !== $name );

		$result[ $index ] = array( $name, $value );
		ksort( $result );
		return array_values( $result );
	}

	public static function isMissing( mixed $value ): bool {
		return null === $value || Nil::Null === $value;
	}

	/** Returns the options of a call. */
	protected static function options( mixed $value ): Obj {
		return match ( true ) {
			self::isMissing( $value ) => Obj::bare(),
			$value instanceof Obj => $value,
			default => Rt::fail( 'TypeError', 'The options have to be an object' ),
		};
	}

	protected static function flag( Obj $options, string $name ): bool {
		return Rt::truthy( $options->get( $name ) );
	}

	/** Returns text without parts of characters. */
	public static function wellFormed( mixed $value ): string {
		return StringProto::toWellFormed( Rt::str( $value ) );
	}

	/** Returns an option that has to be one of a few words. */
	protected static function choice( Obj $options, string $name, array $values, string $default ): string {
		$value = $options->get( $name );
		if ( null === $value ) {
			return $default;
		}
		$value = Rt::str( $value );
		return in_array( $value, $values, true ) ? $value : Rt::fail( 'TypeError', "The value '$value' of '$name' is not one of: " . implode( ', ', $values ) );
	}
}
