<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `Object`, `Object.prototype` and `Reflect` */
final class ObjectApi {
	public const METHODS         = array(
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
	public const REFLECT_METHODS = array(
		'apply'                    => 3,
		'construct'                => 2,
		'defineProperty'           => 3,
		'deleteProperty'           => 2,
		'get'                      => 2,
		'getOwnPropertyDescriptor' => 2,
		'getPrototypeOf'           => 1,
		'has'                      => 2,
		'isExtensible'             => 1,
		'ownKeys'                  => 1,
		'preventExtensions'        => 1,
		'set'                      => 3,
		'setPrototypeOf'           => 2,
	);

	private static function object( mixed $value ): Obj {
		return $value instanceof Obj ? $value : Rt::fail( 'TypeError', Rt::describe( $value ) . ' is not an object' );
	}

	private static function coerce( mixed $value ): Obj {
		if ( null === $value || Nil::Null === $value ) {
			Rt::fail( 'TypeError', 'Cannot convert undefined or null to object' );
		}
		return $value instanceof Obj ? $value : ( is_scalar( $value ) ? new Boxed( $value ) : new Obj() );
	}

	// Prototype methods.

	public static function hasOwnProperty( mixed $self, mixed $key = null ): bool {
		return self::coerce( $self )->hasOwn( Rt::key( $key ) );
	}

	public static function isPrototypeOf( mixed $self, mixed $value = null ): bool {
		for ( $object = $value instanceof Obj ? $value->proto : null; $object; $object = $object->proto ) {
			if ( $object === $self ) {
				return true;
			}
		}
		return false;
	}

	public static function propertyIsEnumerable( mixed $self, mixed $key = null ): bool {
		$own = self::coerce( $self )->getOwn( Rt::key( $key ) );
		return $own && ! ( $own[1] & Obj::NOT_ENUMERABLE );
	}

	public static function toString( mixed $self ): string {
		$tag = is_object( $self ) && ! $self instanceof Nil ? Rt::get( $self, Sym::wellKnown( 'toStringTag' ) ) : null;
		return '[object ' . match ( true ) {
			is_string( $tag ) => $tag,
			null === $self => 'Undefined',
			Nil::Null === $self => 'Null',
			$self instanceof Obj => $self->className(),
			default => ucfirst( Rt::typeof( $self ) ),
		} . ']';
	}

	public static function toLocaleString( mixed $self ): string {
		return Rt::str( $self );
	}

	public static function valueOf( mixed $self ): mixed {
		return $self instanceof Boxed ? $self->value : $self;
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

	/** @return array{0: mixed, 1: int} */
	public static function toAttributes( Obj $descriptor, ?array $current = null ): array {
		$attributes = 0;
		foreach (
			array(
				'enumerable'   => Obj::NOT_ENUMERABLE,
				'writable'     => Obj::NOT_WRITABLE,
				'configurable' => Obj::NOT_CONFIGURABLE,
			) as $name => $flag
		) {
			if ( $descriptor->has( $name ) ? ! Rt::truthy( $descriptor->get( $name ) ) : ! $current || $current[1] & $flag ) {
				$attributes |= $flag;
			}
		}
		if ( $descriptor->has( 'get' ) || $descriptor->has( 'set' ) ) {
			$get = $descriptor->get( 'get' );
			$set = $descriptor->get( 'set' );
			return array( new Accessor( $get instanceof Func ? $get : null, $set instanceof Func ? $set : null ), $attributes & ~Obj::NOT_WRITABLE );
		}
		return array( $descriptor->has( 'value' ) ? $descriptor->get( 'value' ) : $current[0] ?? null, $attributes );
	}

	// Static methods.

	public static function assign( mixed $self, mixed $target = null, mixed ...$sources ): mixed {
		$target = self::coerce( $target );
		foreach ( $sources as $source ) {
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
		$object->define( $key, ...self::toAttributes( self::object( $descriptor ), $object->getOwn( $key ) ) );
		return $object;
	}

	public static function defineProperties( mixed $self, mixed $object = null, mixed $properties = null ): Obj {
		foreach ( self::object( $properties )->keys() as $key ) {
			self::defineProperty( null, $object, $key, $properties->get( $key ) );
		}
		return $object;
	}

	public static function keys( mixed $self, mixed $object = null ): Arr {
		return new Arr( self::coerce( $object )->keys() );
	}

	public static function values( mixed $self, mixed $object = null ): Arr {
		$object = self::coerce( $object );
		return new Arr( array_map( static fn ( string $key ): mixed => $object->get( $key ), $object->keys() ) );
	}

	public static function entries( mixed $self, mixed $object = null ): Arr {
		$object = self::coerce( $object );
		return new Arr( array_map( static fn ( string $key ): Arr => new Arr( array( $key, $object->get( $key ) ) ), $object->keys() ) );
	}

	public static function fromEntries( mixed $self, mixed $entries = null ): Obj {
		$props = array();
		foreach ( Rt::iterate( $entries ) as $entry ) {
			$props[ Rt::key( Rt::get( $entry, 0 ) ) ] = Rt::get( $entry, 1 );
		}
		return new Obj( $props );
	}

	public static function groupBy( mixed $self, mixed $items = null, mixed $callback = null ): Obj {
		$groups = array();
		$index  = 0;
		foreach ( Rt::iterate( $items ) as $item ) {
			$groups[ Rt::key( Rt::call( $callback, null, $item, $index++ ) ) ][] = $item;
		}
		return Obj::bare( array_map( static fn ( array $group ): Arr => new Arr( $group ), $groups ) );
	}

	private static function restrict( mixed $object, int $integrity ): mixed {
		if ( $object instanceof Obj ) {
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
		return self::restrict( $object, Obj::NOT_EXTENSIBLE );
	}

	public static function isFrozen( mixed $self, mixed $object = null ): bool {
		return ! $object instanceof Obj || Obj::FROZEN === $object->integrity || ( $object->integrity && ! $object->keys( false ) );
	}

	public static function isSealed( mixed $self, mixed $object = null ): bool {
		return ! $object instanceof Obj || $object->integrity >= Obj::SEALED;
	}

	public static function isExtensible( mixed $self, mixed $object = null ): bool {
		return $object instanceof Obj && ! $object->integrity;
	}

	public static function getOwnPropertyDescriptor( mixed $self, mixed $object = null, mixed $key = null ): ?Obj {
		$own = self::coerce( $object )->getOwn( Rt::key( $key ) );
		return $own ? self::fromAttributes( ...$own ) : null;
	}

	public static function getOwnPropertyDescriptors( mixed $self, mixed $object = null ): Obj {
		$props = array();
		foreach ( self::ownKeys( null, self::coerce( $object ) )->list as $key ) {
			$props[ Rt::key( $key ) ] = self::getOwnPropertyDescriptor( null, $object, $key );
		}
		return new Obj( $props );
	}

	public static function getOwnPropertyNames( mixed $self, mixed $object = null ): Arr {
		return new Arr( self::coerce( $object )->keys( false ) );
	}

	public static function getOwnPropertySymbols( mixed $self, mixed $object = null ): Arr {
		return new Arr( self::coerce( $object )->symbols() );
	}

	public static function getPrototypeOf( mixed $self, mixed $object = null ): mixed {
		return ( $object instanceof Obj ? $object->proto : Rt::prototypeOf( $object ) ) ?? Nil::Null;
	}

	public static function setPrototypeOf( mixed $self, mixed $object = null, mixed $proto = null ): mixed {
		if ( $object instanceof Obj ) {
			$object->proto = $proto instanceof Obj ? $proto : null;
		}
		return $object;
	}

	public static function hasOwn( mixed $self, mixed $object = null, mixed $key = null ): bool {
		return self::coerce( $object )->hasOwn( Rt::key( $key ) );
	}

	public static function is( mixed $self, mixed $a = null, mixed $b = null ): bool {
		return Rt::is( $a, $b );
	}

	// `Reflect`

	public static function apply( mixed $self, mixed $function = null, mixed $this_arg = null, mixed $arguments = null ): mixed {
		return Rt::call( $function, $this_arg, ...Rt::list( $arguments ) );
	}

	public static function construct( mixed $self, mixed $constructor = null, mixed $arguments = null, mixed $target = null ): mixed {
		return Rt::construct( $constructor, Rt::list( $arguments ), $target );
	}

	public static function deleteProperty( mixed $self, mixed $object = null, mixed $key = null ): bool {
		return self::attempt( static fn () => self::object( $object )->delete( Rt::key( $key ) ) );
	}

	public static function get( mixed $self, mixed $object = null, mixed $key = null, mixed $receiver = null ): mixed {
		return self::object( $object )->get( Rt::key( $key ), $receiver );
	}

	public static function set( mixed $self, mixed $object = null, mixed $key = null, mixed $value = null, mixed $receiver = null ): bool {
		return self::attempt( static fn () => self::object( $receiver instanceof Obj && ! $receiver instanceof Proxy ? $receiver : $object )->set( Rt::key( $key ), $value ) );
	}

	public static function has( mixed $self, mixed $object = null, mixed $key = null ): bool {
		return self::object( $object )->has( Rt::key( $key ) );
	}

	public static function ownKeys( mixed $self, mixed $object = null ): Arr {
		$object = self::object( $object );
		return new Arr( array( ...$object->keys( false ), ...$object->symbols() ) );
	}

	private static function attempt( \Closure $change ): bool {
		try {
			$change();
			return true;
		} catch ( JsThrow ) {
			return false;
		}
	}
}
