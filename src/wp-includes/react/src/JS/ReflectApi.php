<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `Reflect` */
final class ReflectApi {
	public const METHODS = array(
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

	public static function apply( mixed $self, mixed $function = null, mixed $this_arg = null, mixed $arguments = null ): mixed {
		if ( ! Rt::callable( $function ) ) {
			Rt::fail( 'TypeError', Rt::describe( $function ) . ' is not a function' );
		}
		return Rt::call( $function, $this_arg, ...Rt::arrayLike( $arguments ) );
	}

	public static function construct( mixed $self, mixed $constructor = null, mixed $arguments = null, mixed ...$target ): mixed {
		$target = $target ? $target[0] : $constructor;
		if ( ! Rt::isConstructor( $constructor ) || ! Rt::isConstructor( $target ) ) {
			Rt::fail( 'TypeError', Rt::describe( Rt::isConstructor( $constructor ) ? $target : $constructor ) . ' is not a constructor' );
		}
		return Rt::construct( $constructor, Rt::arrayLike( $arguments ), $target );
	}

	public static function defineProperty( mixed $self, mixed $object = null, mixed $key = null, mixed $descriptor = null ): bool {
		$object = self::object( $object );
		$key    = Rt::key( $key );
		return $object->defineOwn( $key, ObjectApi::toDescriptor( $descriptor ) );
	}

	public static function deleteProperty( mixed $self, mixed $object = null, mixed $key = null ): bool {
		try {
			$object = self::object( $object );
			return $object->delete( Rt::key( $key ) );
		} catch ( Refused ) {
			return false;
		}
	}

	public static function get( mixed $self, mixed $object = null, mixed $key = null, mixed ...$receiver ): mixed {
		$object = self::object( $object );
		return $object->get( Rt::key( $key ), $receiver ? $receiver[0] : $object );
	}

	public static function getOwnPropertyDescriptor( mixed $self, mixed $object = null, mixed $key = null ): ?Obj {
		return ObjectApi::getOwnPropertyDescriptor( null, self::object( $object ), $key );
	}

	public static function getPrototypeOf( mixed $self, mixed $object = null ): Obj|Nil {
		return self::object( $object )->parent() ?? Nil::Null;
	}

	public static function has( mixed $self, mixed $object = null, mixed $key = null ): bool {
		$object = self::object( $object );
		return $object->has( Rt::key( $key ) );
	}

	public static function isExtensible( mixed $self, mixed $object = null ): bool {
		return self::object( $object )->isExtensible();
	}

	public static function ownKeys( mixed $self, mixed $object = null ): Arr {
		return new Arr( self::object( $object )->ownKeys() );
	}

	public static function preventExtensions( mixed $self, mixed $object = null ): bool {
		return self::object( $object )->preventExtensions();
	}

	public static function set( mixed $self, mixed $object = null, mixed $key = null, mixed $value = null, mixed ...$receiver ): bool {
		$object = self::object( $object );
		$key    = Rt::key( $key );
		try {
			// `undefined` is a receiver too, but not one that can have properties.
			$receiver && null === $receiver[0] ? $object->set( $key, $value, Nil::Null ) : $object->set( $key, $value, $receiver ? $receiver[0] : $object );
			return true;
		} catch ( Refused ) {
			return false;
		}
	}

	public static function setPrototypeOf( mixed $self, mixed $object = null, mixed $proto = null ): bool {
		$object = self::object( $object );
		if ( Nil::Null !== $proto && ! $proto instanceof Obj ) {
			Rt::fail( 'TypeError', 'Object prototype may only be an Object or null: ' . Rt::display( $proto ) );
		}
		return $object->setParent( $proto instanceof Obj ? $proto : null );
	}
}
