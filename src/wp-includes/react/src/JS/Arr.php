<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function array_key_exists, array_slice, count, is_int, is_string, max, strval;

/**
 * An array.
 *
 * The items are in `$list`. An array that has holes, or items with a getter or special attributes, is rare.
 * It has its items in `$props` like every other object, and its length in `$size`.
 */
class Arr extends Obj {
	/** The largest number that is an index. */
	private const LAST = 4294967294;

	/** The length, if the items are in `$props`. */
	public private(set) ?int $size = null;

	/** Whether the length can change. */
	private bool $is_locked = false;

	/**
	 * @param list<mixed> $list
	 */
	public function __construct( public array $list = array() ) {
		$this->proto = Realm::$array ??= Realm::prototype( 'Array' );
	}

	/** Creates an array that consists of holes. */
	public static function ofLength( int $length ): self {
		$array = new self();
		if ( $length > 0 ) {
			$array->size = $length;
		}
		return $array;
	}

	/** @param array<int, mixed> $items The items by index, which are not all there. */
	public static function sparse( array $items, int $length ): self {
		$array        = self::ofLength( $length );
		$array->props = $items;
		return $array;
	}

	public function className(): string {
		return 'Array';
	}

	/** Whether nothing about it is special, so that methods can work on `$list`. */
	public function isPlain(): bool {
		return null === $this->size && ! $this->integrity && ! $this->is_locked;
	}

	public function length(): int {
		return $this->size ?? count( $this->list );
	}

	/** @return list<mixed> The items, where holes are `undefined`. */
	public function items(): array {
		if ( null === $this->size ) {
			return $this->list;
		}
		$items = array();
		for ( $index = 0; $index < $this->size; $index++ ) {
			$items[] = $this->get( $index );
		}
		return $items;
	}

	/** Returns the key as a number if it is an index. */
	private static function index( int|string $key ): ?int {
		if ( is_string( $key ) ) {
			if ( ! ctype_digit( $key ) || (string) (int) $key !== $key ) {
				return null;
			}
			$key = (int) $key;
		}
		return $key >= 0 && $key <= self::LAST ? $key : null;
	}

	/** Moves the items to `$props`. */
	private function loosen(): void {
		if ( null === $this->size ) {
			$this->size  = count( $this->list );
			$this->props = $this->list + $this->props;
			$this->list  = array();
		}
	}

	/** Moves the items back, when there are no holes any more. */
	private function tighten(): void {
		if ( count( $this->props ) < $this->size || $this->integrity ) {
			return;
		}
		$list = array();
		for ( $index = 0; $index < $this->size; $index++ ) {
			if ( ! array_key_exists( $index, $this->props ) || isset( $this->attributes[ $index ] ) || $this->props[ $index ] instanceof Accessor ) {
				return;
			}
			$list[] = $this->props[ $index ];
		}
		$this->props = array_diff_key( $this->props, $list );
		$this->list  = $list;
		$this->size  = null;
	}

	public function get( int|string $key, mixed $receiver = null ): mixed {
		if ( null === $this->size && ( is_int( $key ) || ctype_digit( $key ) ) ) {
			return $this->list[ $key ] ?? ( array_key_exists( $key, $this->list ) ? null : parent::get( $key, $receiver ) );
		}
		return 'length' === $key ? $this->size ?? count( $this->list ) : parent::get( $key, $receiver );
	}

	public function set( int|string $key, mixed $value, mixed $receiver = null ): void {
		if ( null !== $receiver && $receiver !== $this ) {
			$this->setOn( $key, $value, $receiver );
			return;
		}
		if ( 'length' === $key ) {
			$length = self::toLength( $value );
			if ( $this->is_locked || self::FROZEN === $this->integrity ) {
				throw new Refused( "Cannot assign to read only property 'length' of object" );
			}
			if ( ! $this->resize( $length ) ) {
				throw new Refused( "Cannot delete property '" . ( $this->length() - 1 ) . "' of [object Array]" );
			}
			return;
		}
		$index = self::index( $key );
		if ( null === $index ) {
			parent::set( $key, $value );
			return;
		}
		if ( null === $this->size ) {
			$length = count( $this->list );
			if ( $index < $length || ( $index === $length && ! $this->is_locked ) ) {
				if ( $this->integrity ) {
					$this->guardWrite( $index );
				}
				$this->list[ $index ] = $value;
				return;
			}
			$this->loosen();
		}
		if ( $index >= $this->size && $this->is_locked ) {
			throw new Refused( "Cannot add property $index, object is not extensible" );
		}
		parent::set( $index, $value );
		if ( array_key_exists( $index, $this->props ) ) {
			$this->size = max( $this->size, $index + 1 );
			$this->tighten();
		}
	}

	private static function toLength( mixed $value ): int {
		$length = Rt::i32( $value ) & 0xFFFFFFFF;
		return Rt::num( $value ) == $length ? $length : Rt::fail( 'RangeError', 'Invalid array length' );
	}

	/** @return bool Whether it could delete all items that are too many. */
	public function resize( int $length ): bool {
		if ( null === $this->size ) {
			$count = count( $this->list );
			if ( $length <= $count ) {
				if ( $length < $count && $this->integrity >= self::SEALED ) {
					return false;
				}
				$this->list = array_slice( $this->list, 0, $length );
				return true;
			}
			$this->loosen();
		}
		if ( $length < $this->size ) {
			$indexes = array_filter( array_keys( $this->props ), static fn ( int|string $key ): bool => is_int( $key ) && $key >= $length && $key <= self::LAST );
			rsort( $indexes );
			foreach ( $indexes as $index ) {
				if ( $this->integrity >= self::SEALED || ( ( $this->attributes[ $index ] ?? 0 ) & self::NOT_CONFIGURABLE ) ) {
					$this->size = $index + 1;
					return false;
				}
				unset( $this->props[ $index ], $this->attributes[ $index ] );
			}
		}
		$this->size = $length;
		$this->tighten();
		return true;
	}

	public function hasOwn( int|string $key ): bool {
		if ( null === $this->size && ( is_int( $key ) || ctype_digit( $key ) ) ) {
			return array_key_exists( $key, $this->list ) || parent::hasOwn( $key );
		}
		return 'length' === $key || parent::hasOwn( $key );
	}

	public function delete( int|string $key ): bool {
		if ( 'length' === $key ) {
			throw new Refused( "Cannot delete property 'length' of [object Array]" );
		}
		if ( null === $this->size && array_key_exists( $key, $this->list ) ) {
			if ( $this->integrity >= self::SEALED ) {
				throw new Refused( "Cannot delete property '$key' of [object Array]" );
			}
			$this->loosen();
		}
		return parent::delete( $key );
	}

	protected function store( int|string $key, mixed $value, int $attributes ): void {
		$index = self::index( $key );
		if ( null === $index ) {
			parent::store( $key, $value, $attributes );
			return;
		}
		if ( null === $this->size ) {
			if ( ! $attributes && ! $value instanceof Accessor && $index <= count( $this->list ) ) {
				$this->list[ $index ] = $value;
				return;
			}
			$this->loosen();
		}
		parent::store( $index, $value, $attributes );
		$this->size = max( $this->size, $index + 1 );
		if ( ! $attributes ) {
			$this->tighten();
		}
	}

	public function defineOwn( int|string $key, array $descriptor ): bool {
		if ( 'length' === $key ) {
			$length = array_key_exists( 'value', $descriptor ) ? self::toLength( $descriptor['value'] ) : $this->length();
			if ( ! empty( $descriptor['configurable'] ) || ! empty( $descriptor['enumerable'] ) || array_key_exists( 'get', $descriptor ) || array_key_exists( 'set', $descriptor ) ) {
				return false;
			}
			$is_locked = $this->is_locked || self::FROZEN === $this->integrity;
			if ( $is_locked && ( ! empty( $descriptor['writable'] ) || $length !== $this->length() ) ) {
				return false;
			}
			$done            = $length === $this->length() || $this->resize( $length );
			$this->is_locked = $is_locked || ( isset( $descriptor['writable'] ) && ! $descriptor['writable'] );
			return $done;
		}
		$index = self::index( $key );
		if ( null !== $index && $index >= $this->length() && $this->is_locked ) {
			return false;
		}
		return parent::defineOwn( $index ?? $key, $descriptor );
	}

	public function define( int|string $key, mixed $value, int $attributes = 0 ): void {
		if ( null === $this->size && ! $attributes && ! $this->integrity && count( $this->list ) === $key ) {
			$this->list[] = $value;
			return;
		}
		parent::define( $key, $value, $attributes );
	}

	public function getOwn( int|string $key ): ?array {
		if ( 'length' === $key ) {
			return array( $this->length(), self::NOT_ENUMERABLE | self::NOT_CONFIGURABLE | ( $this->is_locked || self::FROZEN === $this->integrity ? self::NOT_WRITABLE : 0 ) );
		}
		if ( null === $this->size && array_key_exists( $key, $this->list ) ) {
			return array( $this->list[ $key ], $this->integrity >= self::SEALED ? self::NOT_CONFIGURABLE | ( self::FROZEN === $this->integrity ? self::NOT_WRITABLE : 0 ) : 0 );
		}
		return parent::getOwn( $key );
	}

	public function keys( bool $only_enumerable = true ): array {
		$keys = array_map( strval( ... ), array_keys( $this->list ) );
		if ( $this->props ) {
			$keys = array( ...$keys, ...parent::keys( $only_enumerable ) );
		}
		if ( ! $only_enumerable ) {
			$indexes = count( array_filter( $keys, static fn ( string $key ): bool => null !== self::index( $key ) ) );
			array_splice( $keys, $indexes, 0, array( 'length' ) );
		}
		return $keys;
	}
}
