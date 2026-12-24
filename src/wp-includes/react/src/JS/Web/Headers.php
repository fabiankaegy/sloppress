<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Obj, Realm, Rt};

use function count, implode, preg_match, trim;

/** A `Headers`. */
final class Headers extends Obj {
	/** Whether code can change them. */
	public bool $is_fixed = false;

	/** @param list<array{0: string, 1: string}> $entries The names in lower case, and the values. */
	public function __construct( public array $entries = array(), ?Obj $proto = null ) {
		parent::__construct( array(), $proto ?? Realm::prototype( 'Headers' ) );
	}

	public function className(): string {
		return 'Headers';
	}

	public static function name( mixed $name ): string {
		$name = Rt::str( $name );
		return preg_match( '/^[!#$%&\'*+\-.^_`|~\da-z]+$/iD', $name ) ? strtolower( $name ) : Rt::fail( 'TypeError', "'$name' is not a name for a header" );
	}

	/** Every character is one byte. */
	public static function value( mixed $value ): string {
		$value = trim( Rt::str( $value ), "\t\n\r " );
		return preg_match( '/^[^\0\r\n\x{100}-\x{10FFFF}]*$/uD', $value ) ? $value : Rt::fail( 'TypeError', 'The value of a header has a character that is not possible there' );
	}

	/** Adds the entries of another object, a list or an object with names. */
	public function fill( mixed $source ): void {
		if ( ! $source instanceof Obj ) {
			Rt::fail( 'TypeError', 'The headers have to be an object or a list' );
		}
		foreach ( SearchParamsProto::pairs( $source, self::bytes( ... ) ) as [ $name, $value ] ) {
			$this->append( self::name( $name ), self::value( $value ) );
		}
	}

	/** Returns text whose characters are bytes. */
	private static function bytes( mixed $value ): string {
		$text = Rt::str( $value );
		return preg_match( '/^[\x{0}-\x{FF}]*$/uD', $text ) ? $text : Rt::fail( 'TypeError', 'A header has a character that is not possible there' );
	}

	public function append( string $name, string $value ): void {
		$this->entries[] = array( $name, $value );
	}

	public function find( string $name ): ?string {
		$values = array_column( array_filter( $this->entries, static fn ( array $entry ): bool => $entry[0] === $name ), 1 );
		return $values ? implode( ', ', $values ) : null;
	}

	/** Changes the first value with this name, and removes the others. */
	public function put( string $name, string $value ): void {
		$index         = array_find_key( $this->entries, static fn ( array $entry ): bool => $entry[0] === $name ) ?? count( $this->entries );
		$entries       = array_filter( $this->entries, static fn ( array $entry ): bool => $entry[0] !== $name );
		$entries[ $index ] = array( $name, $value );
		ksort( $entries );
		$this->entries = array_values( $entries );
	}

	public function remove( string $name ): void {
		$this->entries = array_values( array_filter( $this->entries, static fn ( array $entry ): bool => $entry[0] !== $name ) );
	}

	/** @return list<array{0: string, 1: string}> What loops get: one entry for each name, in order. */
	public function sorted(): array {
		$result = array();
		foreach ( $this->entries as [ $name, $value ] ) {
			if ( 'set-cookie' === $name || ! isset( $result[ $name ] ) ) {
				$result[ $name ][] = array( $name, $value );
			} else {
				$result[ $name ][0][1] .= ", $value";
			}
		}
		ksort( $result, SORT_STRING );
		return array_merge( ...array_values( $result ) );
	}
}
