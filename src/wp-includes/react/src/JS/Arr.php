<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** An array. Holes are `undefined`. */
class Arr extends Obj {
	/**
	 * @param list<mixed> $list
	 */
	public function __construct( public array $list = array() ) {
		$this->props = array();
		$this->proto = Realm::$array ??= Realm::array();
	}

	public function className(): string {
		return 'Array';
	}

	public function get( int|string $key, mixed $receiver = null ): mixed {
		if ( is_int( $key ) || ( is_numeric( $key ) && (string) (int) $key === $key ) ) {
			return $this->list[ $key ] ?? null;
		}
		return 'length' === $key ? count( $this->list ) : parent::get( $key, $receiver );
	}

	public function set( int|string $key, mixed $value, mixed $receiver = null ): void {
		if ( is_int( $key ) || ( is_numeric( $key ) && (string) (int) $key === $key ) ) {
			$key    = (int) $key;
			$length = count( $this->list );
			if ( $this->integrity ) {
				$this->guardWrite( $key );
			}
			if ( $key > $length ) {
				$this->list = array_pad( $this->list, $key, null );
			}
			if ( $key >= 0 ) {
				$this->list[ $key ] = $value;
				return;
			}
		}
		if ( 'length' === $key ) {
			$this->resize( (int) Rt::num( $value ) );
			return;
		}
		parent::set( $key, $value, $receiver );
	}

	public function resize( int $length ): void {
		if ( $this->integrity ) {
			$this->guardWrite( 'length' );
		}
		$this->list = $length < count( $this->list ) ? array_slice( $this->list, 0, $length ) : array_pad( $this->list, $length, null );
	}

	/** Throws when a method is about to change a frozen array. */
	public function touch(): void {
		if ( $this->integrity ) {
			Rt::fail( 'TypeError', 'Cannot add property ' . count( $this->list ) . ', object is not extensible' );
		}
	}

	public function hasOwn( int|string $key ): bool {
		return is_int( $key ) || ctype_digit( $key ) ? $key >= 0 && $key < count( $this->list ) : 'length' === $key || parent::hasOwn( $key );
	}

	public function delete( int|string $key ): bool {
		if ( is_int( $key ) || ctype_digit( $key ) ) {
			if ( $key < count( $this->list ) ) {
				$this->touch();
				$this->list[ (int) $key ] = null;
			}
			return true;
		}
		return parent::delete( $key );
	}

	public function define( int|string $key, mixed $value, int $attributes = 0 ): void {
		if ( is_int( $key ) || ctype_digit( $key ) ) {
			$this->set( $key, $value );
			return;
		}
		parent::define( $key, $value, $attributes );
	}

	public function getOwn( int|string $key ): ?array {
		if ( is_int( $key ) || ctype_digit( $key ) ) {
			return $this->hasOwn( $key )
				? array( $this->list[ (int) $key ], $this->integrity >= self::SEALED ? self::NOT_CONFIGURABLE | ( self::FROZEN === $this->integrity ? self::NOT_WRITABLE : 0 ) : 0 )
				: null;
		}
		return 'length' === $key ? array( count( $this->list ), self::NOT_ENUMERABLE | self::NOT_CONFIGURABLE ) : parent::getOwn( $key );
	}

	public function keys( bool $only_enumerable = true ): array {
		$keys = array_map( strval( ... ), array_keys( $this->list ) );
		if ( ! $only_enumerable ) {
			$keys[] = 'length';
		}
		return $this->props ? array( ...$keys, ...parent::keys( $only_enumerable ) ) : $keys;
	}
}
