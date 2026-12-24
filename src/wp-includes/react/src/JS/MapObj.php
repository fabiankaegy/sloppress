<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function is_bool, is_float, is_int, is_string;

/** A `Map`. */
final class MapObj extends Obj {
	/** @var array<int|string, array{0: mixed, 1: mixed, 2: int}> The entries in the order in which they were added, which their last value also says. */
	public private(set) array $entries = array();

	private static int $next = 0;

	public function __construct( ?Obj $proto = null ) {
		$this->props = array();
		$this->proto = $proto ?? Realm::$map ??= Realm::prototype( 'Map' );
	}

	public function className(): string {
		return 'Map';
	}

	/** Returns a key for a PHP array that is the same for values that are the same to a `Map`. */
	public static function hash( mixed $key ): int|string {
		if ( is_string( $key ) ) {
			return 's' . $key;
		}
		if ( is_float( $key ) ) {
			$key = 0.0 === $key ? 0 : Rt::norm( $key );
			return is_int( $key ) ? $key : 'f' . var_export( $key, true );
		}
		return match ( true ) {
			is_int( $key ) => $key,
			is_bool( $key ) => $key ? 'true' : 'false',
			null === $key => 'undefined',
			$key instanceof BigInt => 'n' . $key->digits,
			default => 'o' . spl_object_id( $key ),
		};
	}

	public function put( mixed $key, mixed $value ): void {
		$hash                   = self::hash( $key );
		$this->entries[ $hash ] = array( is_float( $key ) && 0.0 === $key ? 0 : $key, $value, $this->entries[ $hash ][2] ?? ++self::$next );
	}

	public function remove( mixed $key ): bool {
		$hash  = self::hash( $key );
		$found = isset( $this->entries[ $hash ] );
		unset( $this->entries[ $hash ] );
		return $found;
	}

	public function clear(): void {
		$this->entries = array();
	}

	/**
	 * Goes through the entries, including those that are added meanwhile.
	 *
	 * @return \Generator<array{0: mixed, 1: mixed, 2: int}>
	 */
	public function each(): \Generator {
		$last = 0;
		do {
			$found = false;
			foreach ( $this->entries as $hash => $entry ) {
				$current = $this->entries[ $hash ] ?? null;
				if ( $entry[2] > $last && $current && $current[2] === $entry[2] ) {
					$found = true;
					$last  = $entry[2];
					yield $current;
				}
			}
		} while ( $found );
	}

	/** @return \Generator<Arr> */
	public function entries(): \Generator {
		foreach ( $this->each() as [ $key, $value ] ) {
			yield new Arr( array( $key, $value ) );
		}
	}
}
