<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function array_key_exists, in_array, is_string, max;

/** `Object` and `Object.prototype` */
final class ObjectApi extends Builtin {
	public const LENGTH         = 1;
	public const METHODS         = array(
		'__defineGetter__'     => 2,
		'__defineSetter__'     => 2,
		'__lookupGetter__'     => 1,
		'__lookupSetter__'     => 1,
		'hasOwnProperty'       => 1,
		'isPrototypeOf'        => 1,
		'propertyIsEnumerable' => 1,
		'toLocaleString'       => 0,
		'toString'             => 0,
		'valueOf'              => 0,
	);
	public const STATIC_METHODS  = array(
		'assign'                    => 2,
		'create'                    => 2,
		'defineProperties'          => 2,
		'defineProperty'            => 3,
		'entries'                   => 1,
		'freeze'                    => 1,
		'fromEntries'               => 1,
		'getOwnPropertyDescriptor'  => 2,
		'getOwnPropertyDescriptors' => 1,
		'getOwnPropertyNames'       => 1,
		'getOwnPropertySymbols'     => 1,
		'getPrototypeOf'            => 1,
		'groupBy'                   => 2,
		'hasOwn'                    => 2,
		'is'                        => 2,
		'isExtensible'              => 1,
		'isFrozen'                  => 1,
		'isSealed'                  => 1,
		'keys'                      => 1,
		'preventExtensions'         => 1,
		'seal'                      => 1,
		'setPrototypeOf'            => 2,
		'values'                    => 1,
	);

	public static function make( Obj $target, mixed $value = null ): Obj {
		return Realm::intrinsic( 'Object' ) === $target ? self::convert( null, $value ) : new Obj( array(), Rt::targetPrototype( $target ) );
	}

	public static function convert( mixed $self, mixed $value = null ): Obj {
		return null === $value || Nil::Null === $value ? new Obj() : Rt::object( $value );
	}

	public static function setUp( Obj $proto ): void {
		$proto->define(
			'__proto__',
			new Accessor(
				new Func( static fn ( mixed $self ): mixed => self::getPrototypeOf( null, $self ), 'get __proto__', is_arrow: true ),
				new Func(
					static function ( mixed $self, mixed $proto = null ): void {
						if ( null === $self || Nil::Null === $self ) {
							Rt::fail( 'TypeError', 'Object.prototype.__proto__ called on null or undefined' );
						}
						if ( $proto instanceof Obj || Nil::Null === $proto ) {
							self::setPrototypeOf( null, $self, $proto );
						}
					},
					'set __proto__',
					1,
					is_arrow: true
				)
			),
			Obj::NOT_ENUMERABLE
		);
	}

	private static function object( mixed $value ): Obj {
		return $value instanceof Obj ? $value : Rt::fail( 'TypeError', Rt::describe( $value ) . ' is not an object' );
	}

	// Prototype methods.

	public static function hasOwnProperty( mixed $self, mixed $key = null ): bool {
		$key = Rt::key( $key );
		return Rt::object( $self )->hasOwn( $key );
	}

	public static function isPrototypeOf( mixed $self, mixed $value = null ): bool {
		if ( ! $value instanceof Obj ) {
			return false;
		}
		$self = Rt::object( $self );
		for ( $object = $value->parent(); $object; $object = $object->parent() ) {
			if ( $object === $self ) {
				return true;
			}
		}
		return false;
	}

	public static function propertyIsEnumerable( mixed $self, mixed $key = null ): bool {
		$key = Rt::key( $key );
		$own = Rt::object( $self )->getOwn( $key );
		return $own && ! ( $own[1] & Obj::NOT_ENUMERABLE );
	}

	private static function accessor( mixed $self, mixed $key, mixed $function, string $kind ): void {
		$self = Rt::object( $self );
		if ( ! Rt::callable( $function ) ) {
			Rt::fail( 'TypeError', Rt::describe( $function ) . ' is not a function' );
		}
		self::demand( $self, Rt::key( $key ), array(
			$kind          => $function,
			'enumerable'   => true,
			'configurable' => true,
		) );
	}

	public static function __defineGetter__( mixed $self, mixed $key = null, mixed $function = null ): void {
		self::accessor( $self, $key, $function, 'get' );
	}

	public static function __defineSetter__( mixed $self, mixed $key = null, mixed $function = null ): void {
		self::accessor( $self, $key, $function, 'set' );
	}

	private static function lookup( mixed $self, mixed $key, string $kind ): ?Obj {
		$self = Rt::object( $self );
		$key  = Rt::key( $key );
		for ( $object = $self; $object; $object = $object->parent() ) {
			$own = $object->getOwn( $key );
			if ( $own ) {
				return $own[0] instanceof Accessor ? $own[0]->$kind : null;
			}
		}
		return null;
	}

	public static function __lookupGetter__( mixed $self, mixed $key = null ): ?Obj {
		return self::lookup( $self, $key, 'get' );
	}

	public static function __lookupSetter__( mixed $self, mixed $key = null ): ?Obj {
		return self::lookup( $self, $key, 'set' );
	}

	public static function toString( mixed $self ): string {
		if ( null === $self || Nil::Null === $self ) {
			return null === $self ? '[object Undefined]' : '[object Null]';
		}
		$object = Rt::object( $self );
		$name   = ArrayProto::isArray( null, $object ) ? 'Array' : $object->className();
		$tag    = $object->get( Sym::wellKnown( 'toStringTag' )->key );
		return '[object ' . ( is_string( $tag ) ? $tag : ( in_array( $name, array( 'Array', 'Function', 'Error', 'Boolean', 'Number', 'String', 'Date', 'RegExp', 'Arguments' ), true ) ? $name : 'Object' ) ) . ']';
	}

	public static function toLocaleString( mixed $self ): mixed {
		return Rt::invoke( $self, 'toString' );
	}

	public static function valueOf( mixed $self ): mixed {
		return Rt::object( $self );
	}

	// Descriptors.

	public static function fromAttributes( mixed $value, int $attributes ): Obj {
		$descriptor = $value instanceof Accessor
			? array(
				'get' => $value->get,
				'set' => $value->set,
			)
			: array(
				'value'    => $value,
				'writable' => ! ( $attributes & Obj::NOT_WRITABLE ),
			);

		$descriptor['enumerable']   = ! ( $attributes & Obj::NOT_ENUMERABLE );
		$descriptor['configurable'] = ! ( $attributes & Obj::NOT_CONFIGURABLE );
		return new Obj( $descriptor );
	}

	/** Reads a descriptor object, for `Obj::defineOwn()`. */
	public static function toDescriptor( mixed $object ): array {
		$object     = self::object( $object );
		$descriptor = array();
		foreach ( array( 'enumerable', 'configurable', 'value', 'writable', 'get', 'set' ) as $name ) {
			if ( ! $object->has( $name ) ) {
				continue;
			}
			$value = $object->get( $name );
			if ( 'value' === $name ) {
				$descriptor['value'] = $value;
			} elseif ( 'get' === $name || 'set' === $name ) {
				if ( null !== $value && ! Rt::callable( $value ) ) {
					Rt::fail( 'TypeError', ( 'get' === $name ? 'Getter' : 'Setter' ) . ' must be a function: ' . Rt::describe( $value ) );
				}
				$descriptor[ $name ] = $value;
			} else {
				$descriptor[ $name ] = Rt::truthy( $value );
			}
		}
		if ( ( array_key_exists( 'get', $descriptor ) || array_key_exists( 'set', $descriptor ) ) && ( array_key_exists( 'value', $descriptor ) || isset( $descriptor['writable'] ) ) ) {
			Rt::fail( 'TypeError', 'Invalid property descriptor. Cannot both specify accessors and a value or writable attribute' );
		}
		return $descriptor;
	}

	/** The reverse of `toDescriptor()`. */
	public static function fromDescriptor( array $descriptor ): Obj {
		$object = new Obj();
		foreach ( array( 'value', 'writable', 'get', 'set', 'enumerable', 'configurable' ) as $name ) {
			if ( array_key_exists( $name, $descriptor ) ) {
				$object->props[ $name ] = $descriptor[ $name ];
			}
		}
		return $object;
	}

	/** Defines a property, or throws. */
	public static function demand( Obj $object, int|string $key, array $descriptor ): void {
		if ( ! $object->defineOwn( $key, $descriptor ) ) {
			throw new Refused( $object->hasOwn( $key ) ? 'Cannot redefine property: ' . Rt::keyName( $key ) : 'Cannot define property ' . Rt::keyName( $key ) . ', object is not extensible' );
		}
	}

	// Static methods.

	public static function assign( mixed $self, mixed $target = null, mixed ...$sources ): Obj {
		$target = Rt::object( $target );
		foreach ( $sources as $source ) {
			if ( null === $source || Nil::Null === $source ) {
				continue;
			}
			if ( $source instanceof Obj && Obj::class !== $source::class || $source instanceof Obj && $source->attributes ) {
				// Getters can change what comes after them.
				foreach ( $source->ownKeys() as $name ) {
					$key = Rt::key( $name );
					$own = $source->getOwn( $key );
					if ( $own && ! ( $own[1] & Obj::NOT_ENUMERABLE ) ) {
						$target->set( $key, $source->get( $key ) );
					}
				}
				continue;
			}
			$props = array();
			Rt::spread( $props, $source );
			foreach ( $props as $key => $value ) {
				$target->set( $key, $value );
			}
		}
		return $target;
	}

	public static function create( mixed $self, mixed $proto = null, mixed $properties = null ): Obj {
		$object        = new Obj();
		$object->proto = Nil::Null === $proto ? null : self::object( $proto );
		return null === $properties ? $object : self::defineProperties( null, $object, $properties );
	}

	public static function defineProperty( mixed $self, mixed $object = null, mixed $key = null, mixed $descriptor = null ): Obj {
		$object = self::object( $object );
		$key    = Rt::key( $key );
		self::demand( $object, $key, self::toDescriptor( $descriptor ) );
		return $object;
	}

	public static function defineProperties( mixed $self, mixed $object = null, mixed $properties = null ): Obj {
		$object      = self::object( $object );
		$properties  = Rt::object( $properties );
		$descriptors = array();
		foreach ( $properties->ownKeys() as $name ) {
			$key = Rt::key( $name );
			$own = $properties->getOwn( $key );
			if ( $own && ! ( $own[1] & Obj::NOT_ENUMERABLE ) ) {
				$descriptors[] = array( $key, self::toDescriptor( $properties->get( $key ) ) );
			}
		}
		foreach ( $descriptors as [ $key, $descriptor ] ) {
			self::demand( $object, $key, $descriptor );
		}
		return $object;
	}

	/** Reads all properties that are still there and enumerable when it is their turn. */
	private static function read( mixed $object, \Closure $each ): Arr {
		$object = Rt::object( $object );
		$list   = array();
		$plain  = Obj::class === $object::class && ! $object->attributes;
		foreach ( $object->keys( $plain ) as $key ) {
			if ( ! $plain ) {
				$own = $object->getOwn( $key );
				if ( ! $own || $own[1] & Obj::NOT_ENUMERABLE ) {
					continue;
				}
			}
			$list[] = $each( $key, $object->get( $key ) );
		}
		return new Arr( $list );
	}

	public static function keys( mixed $self, mixed $object = null ): Arr {
		return new Arr( Rt::object( $object )->keys() );
	}

	public static function values( mixed $self, mixed $object = null ): Arr {
		return self::read( $object, static fn ( string $key, mixed $value ): mixed => $value );
	}

	public static function entries( mixed $self, mixed $object = null ): Arr {
		return self::read( $object, static fn ( string $key, mixed $value ): Arr => new Arr( array( $key, $value ) ) );
	}

	public static function fromEntries( mixed $self, mixed $entries = null ): Obj {
		if ( null === $entries || Nil::Null === $entries ) {
			Rt::fail( 'TypeError', Rt::str( $entries ) . ' is not iterable' );
		}
		$props = array();
		foreach ( Rt::iterate( $entries ) as $entry ) {
			$value = Rt::get( self::object( $entry ), 0 );
			$item  = Rt::get( $entry, 1 );

			$props[ Rt::key( $value ) ] = $item;
		}
		return new Obj( $props );
	}

	public static function groupBy( mixed $self, mixed $items = null, mixed $callback = null ): Obj {
		$groups = array();
		foreach ( MapProto::group( $items, $callback ) as [ $key, $item ] ) {
			$groups[ Rt::key( $key ) ][] = $item;
		}
		return Obj::bare( array_map( static fn ( array $group ): Arr => new Arr( $group ), $groups ) );
	}

	/** Makes an object `Obj::SEALED` or `Obj::FROZEN`. */
	private static function restrict( mixed $object, int $integrity ): mixed {
		if ( $object instanceof Proxy ) {
			if ( ! $object->preventExtensions() ) {
				Rt::fail( 'TypeError', 'Cannot prevent extensions' );
			}
			foreach ( $object->ownKeys() as $name ) {
				$key = Rt::key( $name );
				$own = Obj::FROZEN === $integrity ? $object->getOwn( $key ) : array( null, 0 );
				if ( $own ) {
					self::demand( $object, $key, array( 'configurable' => false ) + ( Obj::FROZEN === $integrity && ! $own[0] instanceof Accessor ? array( 'writable' => false ) : array() ) );
				}
			}
		} elseif ( $object instanceof Obj ) {
			if ( $object instanceof TypedArray && Obj::FROZEN === $integrity && $object->length() ) {
				Rt::fail( 'TypeError', 'Cannot freeze array buffer views with elements' );
			}
			$object->integrity = max( $object->integrity, $integrity );
		}
		return $object;
	}

	public static function freeze( mixed $self, mixed $object = null ): mixed {
		return self::restrict( $object, Obj::FROZEN );
	}

	public static function seal( mixed $self, mixed $object = null ): mixed {
		return self::restrict( $object, Obj::SEALED );
	}

	public static function preventExtensions( mixed $self, mixed $object = null ): mixed {
		if ( $object instanceof Obj && ! $object->preventExtensions() ) {
			Rt::fail( 'TypeError', 'Cannot prevent extensions' );
		}
		return $object;
	}

	private static function isRestricted( mixed $object, int $integrity ): bool {
		if ( ! $object instanceof Obj ) {
			return true;
		}
		if ( ! $object instanceof Proxy && $object->integrity >= $integrity ) {
			return true;
		}
		if ( $object->isExtensible() ) {
			return false;
		}
		foreach ( $object->ownKeys() as $name ) {
			$own = $object->getOwn( Rt::key( $name ) );
			if ( $own && ( ! ( $own[1] & Obj::NOT_CONFIGURABLE ) || ( Obj::FROZEN === $integrity && ! $own[0] instanceof Accessor && ! ( $own[1] & Obj::NOT_WRITABLE ) ) ) ) {
				return false;
			}
		}
		return true;
	}

	public static function isFrozen( mixed $self, mixed $object = null ): bool {
		return self::isRestricted( $object, Obj::FROZEN );
	}

	public static function isSealed( mixed $self, mixed $object = null ): bool {
		return self::isRestricted( $object, Obj::SEALED );
	}

	public static function isExtensible( mixed $self, mixed $object = null ): bool {
		return $object instanceof Obj && $object->isExtensible();
	}

	public static function getOwnPropertyDescriptor( mixed $self, mixed $object = null, mixed $key = null ): ?Obj {
		$object = Rt::object( $object );
		$own    = $object->getOwn( Rt::key( $key ) );
		return $own ? self::fromAttributes( ...$own ) : null;
	}

	public static function getOwnPropertyDescriptors( mixed $self, mixed $object = null ): Obj {
		$object = Rt::object( $object );
		$props  = array();
		foreach ( $object->ownKeys() as $name ) {
			$key = Rt::key( $name );
			$own = $object->getOwn( $key );
			if ( $own ) {
				$props[ $key ] = self::fromAttributes( ...$own );
			}
		}
		return new Obj( $props );
	}

	public static function getOwnPropertyNames( mixed $self, mixed $object = null ): Arr {
		return new Arr( array_values( array_filter( Rt::object( $object )->ownKeys(), is_string( ... ) ) ) );
	}

	public static function getOwnPropertySymbols( mixed $self, mixed $object = null ): Arr {
		return new Arr( array_values( array_filter( Rt::object( $object )->ownKeys(), static fn ( mixed $key ): bool => $key instanceof Sym ) ) );
	}

	public static function getPrototypeOf( mixed $self, mixed $object = null ): Obj|Nil {
		return Rt::object( $object )->parent() ?? Nil::Null;
	}

	public static function setPrototypeOf( mixed $self, mixed $object = null, mixed $proto = null ): mixed {
		if ( null === $object || Nil::Null === $object ) {
			Rt::fail( 'TypeError', 'Object.setPrototypeOf called on null or undefined' );
		}
		if ( Nil::Null !== $proto && ! $proto instanceof Obj ) {
			Rt::fail( 'TypeError', 'Object prototype may only be an Object or null: ' . Rt::display( $proto ) );
		}
		if ( $object instanceof Obj && ! $object->setParent( $proto instanceof Obj ? $proto : null ) ) {
			Rt::fail( 'TypeError', 'Cannot set the prototype of ' . Rt::describe( $object ) );
		}
		return $object;
	}

	public static function hasOwn( mixed $self, mixed $object = null, mixed $key = null ): bool {
		$object = Rt::object( $object );
		return $object->hasOwn( Rt::key( $key ) );
	}

	public static function is( mixed $self, mixed $a = null, mixed $b = null ): bool {
		return Rt::is( $a, $b );
	}
}
