<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** An ordinary object. */
class Obj {
	public const EXTENSIBLE     = 0;
	public const NOT_EXTENSIBLE = 1;
	public const SEALED         = 2;
	public const FROZEN         = 3;

	public const NOT_ENUMERABLE   = 1;
	public const NOT_WRITABLE     = 2;
	public const NOT_CONFIGURABLE = 4;

	/** @var array<int|string, mixed> */
	public array $props;
	public ?Obj $proto;
	public int $integrity = self::EXTENSIBLE;

	/** @var array<int|string, int> The attributes of properties that are not plain ones. */
	public array $attributes = array();

	/**
	 * @param array<int|string, mixed> $props
	 */
	public function __construct( array $props = array(), ?Obj $proto = null ) {
		$this->props = $props;
		$this->proto = $proto ?? ( Realm::$object ??= Realm::object() );
	}

	public static function bare( array $props = array() ): self {
		$object        = new self( $props );
		$object->proto = null;
		return $object;
	}

	/** What `Object.prototype.toString` calls this kind of object. */
	public function className(): string {
		return 'Object';
	}

	public function get( int|string $key, mixed $receiver = null ): mixed {
		$object = $this;
		do {
			$value = $object->props[ $key ] ?? null;
			if ( null !== $value ) {
				return $value instanceof Accessor
					? ( $value->get ? ( $value->get->call )( $receiver ?? $this ) : null )
					: $value;
			}
			if ( array_key_exists( $key, $object->props ) ) {
				return null;
			}
			$object = $object->proto;
			if ( $object instanceof Exotic ) {
				return $object->get( $key, $receiver ?? $this );
			}
		} while ( $object );
		return null;
	}

	public function set( int|string $key, mixed $value, mixed $receiver = null ): void {
		$own = $this->props[ $key ] ?? null;
		if ( null === $own || $own instanceof Accessor ) {
			$object = $this;
			while ( $object ) {
				$found = $object->props[ $key ] ?? null;
				if ( $found instanceof Accessor ) {
					if ( ! $found->set ) {
						Rt::fail( 'TypeError', 'Cannot set property ' . Rt::keyName( $key ) . ' of ' . Rt::describe( $this ) . ' which has only a getter' );
					}
					( $found->set->call )( $receiver ?? $this, $value );
					return;
				}
				if ( null !== $found || array_key_exists( $key, $object->props ) ) {
					if ( $object !== $this && ( ( $object->attributes[ $key ] ?? 0 ) & self::NOT_WRITABLE ) ) {
						Rt::fail( 'TypeError', "Cannot assign to read only property '" . Rt::keyName( $key ) . "' of object" );
					}
					break;
				}
				$object = $object->proto;
			}
		}
		if ( $this->integrity || isset( $this->attributes[ $key ] ) ) {
			$this->guardWrite( $key );
		}
		$this->props[ $key ] = $value;
	}

	protected function guardWrite( int|string $key ): void {
		if ( self::FROZEN === $this->integrity && $this->hasOwn( $key ) || ( ( $this->attributes[ $key ] ?? 0 ) & self::NOT_WRITABLE ) ) {
			Rt::fail( 'TypeError', "Cannot assign to read only property '" . Rt::keyName( $key ) . "' of object" );
		}
		if ( $this->integrity && ! $this->hasOwn( $key ) ) {
			Rt::fail( 'TypeError', 'Cannot add property ' . Rt::keyName( $key ) . ', object is not extensible' );
		}
	}

	public function hasOwn( int|string $key ): bool {
		return array_key_exists( $key, $this->props );
	}

	public function has( int|string $key ): bool {
		return $this->hasOwn( $key ) || ( $this->proto && $this->proto->has( $key ) );
	}

	public function delete( int|string $key ): bool {
		if ( $this->hasOwn( $key ) && ( $this->integrity >= self::SEALED || ( ( $this->attributes[ $key ] ?? 0 ) & self::NOT_CONFIGURABLE ) ) ) {
			Rt::fail( 'TypeError', "Cannot delete property '" . Rt::keyName( $key ) . "' of " . Rt::describe( $this ) );
		}
		unset( $this->props[ $key ], $this->attributes[ $key ] );
		return true;
	}

	/** Defines a property without calling setters. */
	public function define( int|string $key, mixed $value, int $attributes = 0 ): void {
		if ( $this->integrity || ( ( $this->attributes[ $key ] ?? 0 ) & self::NOT_CONFIGURABLE ) ) {
			if ( ! $this->hasOwn( $key ) ) {
				Rt::fail( 'TypeError', 'Cannot define property ' . Rt::keyName( $key ) . ', object is not extensible' );
			}
			if ( $this->integrity >= self::SEALED || ( ( $this->attributes[ $key ] ?? 0 ) & self::NOT_WRITABLE ) ) {
				Rt::fail( 'TypeError', 'Cannot redefine property: ' . Rt::keyName( $key ) );
			}
		}
		$this->props[ $key ] = $value;
		if ( $attributes ) {
			$this->attributes[ $key ] = $attributes;
		} else {
			unset( $this->attributes[ $key ] );
		}
	}

	/** @return array{0: mixed, 1: int}|null The value, or accessor, and the attributes. */
	public function getOwn( int|string $key ): ?array {
		if ( ! array_key_exists( $key, $this->props ) ) {
			return null;
		}
		$attributes = $this->attributes[ $key ] ?? 0;
		if ( $this->integrity >= self::SEALED ) {
			$attributes |= self::NOT_CONFIGURABLE | ( self::FROZEN === $this->integrity ? self::NOT_WRITABLE : 0 );
		}
		return array( $this->props[ $key ], $attributes );
	}

	/**
	 * Returns the names of its own properties. Array indexes come first, as in JavaScript.
	 *
	 * @return list<string>
	 */
	public function keys( bool $only_enumerable = true ): array {
		$indexes = array();
		$names   = array();
		foreach ( $this->props as $key => $_ ) {
			if ( $only_enumerable && ( ( $this->attributes[ $key ] ?? 0 ) & self::NOT_ENUMERABLE ) ) {
				continue;
			}
			if ( is_int( $key ) && $key >= 0 ) {
				$indexes[] = $key;
			} elseif ( ! isset( $key[0] ) || "\0" !== $key[0] ) {
				$names[] = (string) $key;
			}
		}
		if ( $indexes ) {
			sort( $indexes );
			return array( ...array_map( strval( ... ), $indexes ), ...$names );
		}
		return $names;
	}

	/** @return list<Sym> */
	public function symbols(): array {
		$symbols = array();
		foreach ( $this->props as $key => $_ ) {
			if ( is_string( $key ) && str_starts_with( $key, "\0@" ) ) {
				$symbols[] = Sym::fromKey( $key );
			}
		}
		return $symbols;
	}
}
