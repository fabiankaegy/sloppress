<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** A `Map`. */
final class MapObj extends Obj {
	/** @var array<int|string, array{0: mixed, 1: mixed}> The entries in the order in which they were added. */
	public array $entries = array();

	public function __construct( ?Obj $proto = null ) {
		$this->props = array();
		$this->proto = $proto ?? Realm::$map ??= Realm::map();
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

	/**
	 * Goes through entries, including those that are added meanwhile.
	 *
	 * @param array<int|string, mixed> $entries
	 */
	public static function each( array &$entries ): \Generator {
		$seen = array();
		do {
			$found = false;
			foreach ( array_keys( $entries ) as $hash ) {
				if ( ! isset( $seen[ $hash ] ) && isset( $entries[ $hash ] ) ) {
					$found         = true;
					$seen[ $hash ] = true;
					yield $entries[ $hash ];
				}
			}
		} while ( $found );
	}

	public function entries(): \Generator {
		foreach ( self::each( $this->entries ) as $entry ) {
			yield new Arr( $entry );
		}
	}
}
