<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function array_key_exists, is_int, is_string, max, str_starts_with, strval;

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
	public array $props = array();
	public ?Obj $proto  = null;
	public int $integrity = self::EXTENSIBLE;

	/** @var array<int|string, int> The attributes of properties that are not plain ones. */
	public array $attributes = array();

	/**
	 * Without types that PHP would check, for the same reason as in `Func`.
	 *
	 * @param array<int|string, mixed> $props
	 * @param Obj|null                 $proto
	 */
	public function __construct( $props = array(), $proto = null ) {
		$this->props = $props;
		$this->proto = $proto ?? ( Realm::$object ??= Realm::prototype( 'Object' ) );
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
					? ( $value->get ? Rt::call( $value->get, $receiver ?? $this ) : null )
					: $value;
			}
			if ( array_key_exists( $key, $object->props ) ) {
				return null;
			}
			$object = $object->proto;
			if ( $object instanceof Exotic && ( ! $object instanceof Native || isset( $object->pending[ $key ] ) ) ) {
				return $object->get( $key, $receiver ?? $this );
			}
		} while ( $object );
		return null;
	}

	public function set( int|string $key, mixed $value, mixed $receiver = null ): void {
		if ( null !== $receiver && $receiver !== $this ) {
			$this->setOn( $key, $value, $receiver );
			return;
		}
		$own = $this->props[ $key ] ?? null;
		if ( null === $own || $own instanceof Accessor ) {
			$object = $this;
			while ( $object ) {
				if ( $object !== $this && ( $object instanceof Proxy || $object instanceof TypedArray ) ) {
					$object->set( $key, $value, $this );
					return;
				}
				$found = $object->props[ $key ] ?? null;
				if ( $found instanceof Accessor ) {
					self::callSetter( $found, $key, $value, $this );
					return;
				}
				if ( null !== $found || array_key_exists( $key, $object->props ) ) {
					if ( $object !== $this && ( ( $object->attributes[ $key ] ?? 0 ) & self::NOT_WRITABLE || self::FROZEN === $object->integrity ) ) {
						throw new Refused( "Cannot assign to read only property '" . Rt::keyName( $key ) . "' of object" );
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

	private static function callSetter( Accessor $accessor, int|string $key, mixed $value, mixed $receiver ): void {
		if ( ! $accessor->set ) {
			throw new Refused( 'Cannot set property ' . Rt::keyName( $key ) . ' of ' . Rt::describe( $receiver ) . ' which has only a getter' );
		}
		Rt::call( $accessor->set, $receiver, $value );
	}

	/** Sets a property of another object, which inherits from this one or uses it with `super` or `Reflect`. */
	protected function setOn( int|string $key, mixed $value, mixed $receiver ): void {
		$own = $this->getOwn( $key );
		if ( ! $own ) {
			$parent = $this->parent();
			if ( $parent ) {
				$parent->set( $key, $value, $receiver );
				return;
			}
			$own = array( null, 0 );
		}
		if ( $own[0] instanceof Accessor ) {
			self::callSetter( $own[0], $key, $value, $receiver );
			return;
		}
		$current = $receiver instanceof Obj && ! ( $own[1] & self::NOT_WRITABLE ) ? $receiver->getOwn( $key ) : null;
		if ( ! $receiver instanceof Obj || $own[1] & self::NOT_WRITABLE || ( $current && ( $current[0] instanceof Accessor || $current[1] & self::NOT_WRITABLE ) ) ) {
			throw new Refused( "Cannot assign to read only property '" . Rt::keyName( $key ) . "' of object" );
		}
		$descriptor = array( 'value' => $value ) + ( $current ? array() : array(
			'writable'     => true,
			'enumerable'   => true,
			'configurable' => true,
		) );
		if ( ! $receiver->defineOwn( $key, $descriptor ) ) {
			throw new Refused( 'Cannot add property ' . Rt::keyName( $key ) . ', object is not extensible' );
		}
	}

	protected function guardWrite( int|string $key ): void {
		if ( self::FROZEN === $this->integrity && $this->hasOwn( $key ) || ( ( $this->attributes[ $key ] ?? 0 ) & self::NOT_WRITABLE ) ) {
			throw new Refused( "Cannot assign to read only property '" . Rt::keyName( $key ) . "' of object" );
		}
		if ( $this->integrity && ! $this->hasOwn( $key ) ) {
			throw new Refused( 'Cannot add property ' . Rt::keyName( $key ) . ', object is not extensible' );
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
			throw new Refused( "Cannot delete property '" . Rt::keyName( $key ) . "' of " . Rt::describe( $this ) );
		}
		unset( $this->props[ $key ], $this->attributes[ $key ] );
		return true;
	}

	/** Defines a property without calling setters. */
	public function define( int|string $key, mixed $value, int $attributes = 0 ): void {
		if ( $this->integrity || isset( $this->attributes[ $key ] ) ) {
			$descriptor = array(
				'enumerable'   => ! ( $attributes & self::NOT_ENUMERABLE ),
				'configurable' => ! ( $attributes & self::NOT_CONFIGURABLE ),
			) + ( $value instanceof Accessor ? array(
				'get' => $value->get,
				'set' => $value->set,
			) : array(
				'value'    => $value,
				'writable' => ! ( $attributes & self::NOT_WRITABLE ),
			) );
			if ( ! $this->defineOwn( $key, $descriptor ) ) {
				throw new Refused( 'Cannot redefine property: ' . Rt::keyName( $key ) );
			}
			return;
		}
		$this->store( $key, $value, $attributes );
	}

	/** Changes a property without asking whether that is allowed. */
	protected function store( int|string $key, mixed $value, int $attributes ): void {
		$this->props[ $key ] = $value;
		if ( $attributes ) {
			$this->attributes[ $key ] = $attributes;
		} else {
			unset( $this->attributes[ $key ] );
		}
	}

	/**
	 * Defines or changes a property like `Object.defineProperty()`.
	 *
	 * @param array{value?: mixed, get?: ?Obj, set?: ?Obj, writable?: bool, enumerable?: bool, configurable?: bool} $descriptor
	 * @return bool Whether the object allowed it.
	 */
	public function defineOwn( int|string $key, array $descriptor ): bool {
		$is_accessor = array_key_exists( 'get', $descriptor ) || array_key_exists( 'set', $descriptor );
		$is_data     = array_key_exists( 'value', $descriptor ) || isset( $descriptor['writable'] );
		$current     = $this->getOwn( $key );
		if ( ! $current ) {
			if ( ! $this->isExtensible() ) {
				return false;
			}
			$current = array( null, self::NOT_ENUMERABLE | self::NOT_WRITABLE | self::NOT_CONFIGURABLE );
		} else {
			$was_accessor = $current[0] instanceof Accessor;
			if ( $current[1] & self::NOT_CONFIGURABLE ) {
				if ( ! empty( $descriptor['configurable'] ) || ( isset( $descriptor['enumerable'] ) && $descriptor['enumerable'] === (bool) ( $current[1] & self::NOT_ENUMERABLE ) ) ) {
					return false;
				}
				if ( ( $is_accessor && ! $was_accessor ) || ( $is_data && $was_accessor ) ) {
					return false;
				}
				if ( $was_accessor ) {
					if ( array_key_exists( 'get', $descriptor ) && $descriptor['get'] !== $current[0]->get || array_key_exists( 'set', $descriptor ) && $descriptor['set'] !== $current[0]->set ) {
						return false;
					}
				} elseif ( $current[1] & self::NOT_WRITABLE && ( ! empty( $descriptor['writable'] ) || ( array_key_exists( 'value', $descriptor ) && ! Rt::is( $descriptor['value'], $current[0] ) ) ) ) {
					return false;
				}
			}
			if ( $was_accessor && $is_data ) {
				$current = array( null, $current[1] | self::NOT_WRITABLE );
			}
		}
		$attributes = $current[1];
		foreach ( array(
			'enumerable'   => self::NOT_ENUMERABLE,
			'writable'     => self::NOT_WRITABLE,
			'configurable' => self::NOT_CONFIGURABLE,
		) as $name => $flag ) {
			if ( isset( $descriptor[ $name ] ) ) {
				$attributes = $descriptor[ $name ] ? $attributes & ~$flag : $attributes | $flag;
			}
		}
		$value = $current[0];
		if ( $is_accessor ) {
			$old         = $value instanceof Accessor ? $value : new Accessor();
			$value       = new Accessor( array_key_exists( 'get', $descriptor ) ? $descriptor['get'] : $old->get, array_key_exists( 'set', $descriptor ) ? $descriptor['set'] : $old->set );
			$attributes &= ~self::NOT_WRITABLE;
		} elseif ( array_key_exists( 'value', $descriptor ) ) {
			$value = $descriptor['value'];
		}
		$this->store( $key, $value, $attributes );
		return true;
	}

	/** The prototype, which a proxy can change. */
	public function parent(): ?Obj {
		return $this->proto;
	}

	public function setParent( ?Obj $proto ): bool {
		if ( $proto === $this->proto ) {
			return true;
		}
		if ( $this->integrity || $this === Realm::$object ) {
			return false;
		}
		for ( $object = $proto; $object && ! $object instanceof Proxy; $object = $object->proto ) {
			if ( $object === $this ) {
				return false;
			}
		}
		$this->proto = $proto;
		return true;
	}

	public function isExtensible(): bool {
		return self::EXTENSIBLE === $this->integrity;
	}

	public function preventExtensions(): bool {
		$this->integrity = max( $this->integrity, self::NOT_EXTENSIBLE );
		return true;
	}

	/** @return list<string|Sym> The names of all properties. */
	public function ownKeys(): array {
		return array( ...$this->keys( false ), ...$this->symbols() );
	}

	/** @return array{0: mixed, 1: int}|null The value, or accessor, and the attributes. */
	public function getOwn( int|string $key ): ?array {
		if ( ! array_key_exists( $key, $this->props ) ) {
			return null;
		}
		$attributes = $this->attributes[ $key ] ?? 0;
		if ( $this->integrity >= self::SEALED ) {
			$attributes |= self::NOT_CONFIGURABLE | ( self::FROZEN === $this->integrity && ! $this->props[ $key ] instanceof Accessor ? self::NOT_WRITABLE : 0 );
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
