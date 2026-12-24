<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function array_key_exists, in_array, is_int, is_string, max, ord, str_contains, strlen, strval, substr;

/** A typed array, such as a `Uint8Array`. Its items are in the buffer, and other properties in `$props`. */
final class TypedArray extends Exotic {
	use View;

	/** The number of bytes of an item. */
	public readonly int $unit;

	/**
	 * @param string   $type  Such as "Uint8".
	 * @param int      $start In bytes.
	 * @param int|null $size  In bytes, or `null` if it always goes to the end of the buffer.
	 */
	public function __construct( public readonly string $type, Buffer $buffer, int $start = 0, ?int $size = null, ?Obj $proto = null ) {
		$this->props  = array();
		$this->proto  = $proto ?? Realm::prototype( "{$type}Array" );
		$this->unit   = Binary::SIZES[ $type ];
		$this->buffer = $buffer;
		$this->start  = $start;
		$this->fixed  = $size;
	}

	/** Creates one that has its own buffer. */
	public static function of( string $type, string $bytes, ?Obj $proto = null ): self {
		return new self( $type, new Buffer( $bytes ), 0, strlen( $bytes ), $proto );
	}

	/** Returns the same view of another buffer. */
	public function on( Buffer $buffer ): self {
		return new self( $this->type, $buffer, $this->start, $this->fixed );
	}

	public function className(): string {
		return "{$this->type}Array";
	}

	/** The number of items, which is 0 when the buffer became too small. */
	public function length(): int {
		$available = strlen( $this->buffer->bytes ) - $this->start;
		$size      = $this->fixed ?? max( 0, $available );
		return $size <= $available ? intdiv( $size, $this->unit ) : 0;
	}

	/** The number of bytes that its items use. */
	public function size(): int {
		return $this->length() * $this->unit;
	}

	/** Returns the bytes of some items. */
	public function bytes( int $from = 0, ?int $count = null ): string {
		return substr( $this->buffer->bytes, $this->offset() + $from * $this->unit, ( $count ?? $this->length() ) * $this->unit );
	}

	/** @return list<int|float|BigInt> */
	public function items(): array {
		return Binary::decodeAll( $this->type, $this->bytes() );
	}

	/** Replaces items, as many as fit. */
	public function write( int $index, string $bytes ): void {
		$this->buffer->write( $this->offset() + $index * $this->unit, substr( $bytes, 0, max( 0, $this->length() - $index ) * $this->unit ) );
	}

	/** Returns the index for a key, -1 for a number that is no index of it, or `null` for other names. */
	private function index( int|string $key ): ?int {
		if ( is_string( $key ) ) {
			if ( ! isset( $key[0] ) || ! str_contains( '-0123456789IN', $key[0] ) ) {
				return null;
			}
			if ( '-0' === $key ) {
				return -1;
			}
			$number = Rt::num( $key );
			if ( Rt::str( $number ) !== $key ) {
				return null;
			}
			$key = is_int( $number ) ? $number : -1;
		}
		return $key >= 0 && $key < $this->length() ? $key : -1;
	}

	/** Sets an item. Items that do not exist are ignored, but the value is converted anyway. */
	private function put( int|string $key, mixed $value ): void {
		$value = Binary::number( $this->type, $value );
		$index = $this->index( $key );
		if ( $index >= 0 ) {
			$this->buffer->write( $this->start + $index * $this->unit, Binary::encode( $this->type, $value ) );
		}
	}

	public function get( int|string $key, mixed $receiver = null ): mixed {
		$index = is_int( $key ) && $key >= 0 && $key < $this->length() ? $key : $this->index( $key );
		if ( null === $index ) {
			return parent::get( $key, $receiver );
		}
		if ( $index < 0 ) {
			return null;
		}
		return 'Uint8' === $this->type ? ord( $this->buffer->bytes[ $this->start + $index ] ) : Binary::decode( $this->type, $this->buffer->bytes, $this->start + $index * $this->unit );
	}

	public function set( int|string $key, mixed $value, mixed $receiver = null ): void {
		$index = $this->index( $key );
		if ( null === $index ) {
			parent::set( $key, $value, $receiver );
		} elseif ( null === $receiver || $receiver === $this ) {
			$this->put( $key, $value );
		} elseif ( $index >= 0 ) {
			$this->setOn( $index, $value, $receiver );
		}
	}

	public function hasOwn( int|string $key ): bool {
		$index = $this->index( $key );
		return null === $index ? parent::hasOwn( $key ) : $index >= 0;
	}

	public function has( int|string $key ): bool {
		$index = $this->index( $key );
		return null === $index ? parent::has( $key ) : $index >= 0;
	}

	public function getOwn( int|string $key ): ?array {
		$index = $this->index( $key );
		if ( null === $index ) {
			return parent::getOwn( $key );
		}
		return $index < 0 ? null : array( $this->get( $index ), 0 );
	}

	public function delete( int|string $key ): bool {
		$index = $this->index( $key );
		if ( null === $index ) {
			return parent::delete( $key );
		}
		return $index < 0 ? true : throw new Refused( "Cannot delete property '$key' of " . Rt::describe( $this ) );
	}

	public function define( int|string $key, mixed $value, int $attributes = 0 ): void {
		$index = $this->index( $key );
		if ( null === $index ) {
			parent::define( $key, $value, $attributes );
		} elseif ( $index < 0 || $attributes || $value instanceof Accessor ) {
			throw new Refused( 'Cannot redefine property: ' . $key );
		} else {
			$this->put( $key, $value );
		}
	}

	public function defineOwn( int|string $key, array $descriptor ): bool {
		$index = $this->index( $key );
		if ( null === $index ) {
			return parent::defineOwn( $key, $descriptor );
		}
		if ( $index < 0 || array_key_exists( 'get', $descriptor ) || array_key_exists( 'set', $descriptor ) || in_array( false, array( $descriptor['writable'] ?? true, $descriptor['enumerable'] ?? true, $descriptor['configurable'] ?? true ), true ) ) {
			return false;
		}
		if ( array_key_exists( 'value', $descriptor ) ) {
			$this->put( $key, $descriptor['value'] );
		}
		return true;
	}

	public function keys( bool $only_enumerable = true ): array {
		$length = $this->length();
		return array( ...( $length ? array_map( strval( ... ), range( 0, $length - 1 ) ) : array() ), ...parent::keys( $only_enumerable ) );
	}

	public function preventExtensions(): bool {
		return ! $this->isTracking() && null === $this->buffer->max && parent::preventExtensions();
	}
}
