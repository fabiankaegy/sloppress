<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function count, is_string, str_starts_with;

/** A `Proxy`. */
final class Proxy extends Exotic {
	public function __construct( public private(set) ?Obj $target, private ?Obj $handler ) {
		$this->props = array();
		$this->proto = null;
	}

	/** Makes it unusable, for `Proxy.revocable()`. */
	public function revoke(): void {
		$this->target  = null;
		$this->handler = null;
	}

	public function className(): string {
		return $this->target instanceof Func || $this->target instanceof self ? $this->target->className() : 'Object';
	}

	public function isCallable(): bool {
		return Rt::callable( $this->target );
	}

	/** Returns the target, if the proxy still has one. */
	private function target( string $trap ): Obj {
		return $this->target ?? Rt::fail( 'TypeError', "Cannot perform '$trap' on a proxy that has been revoked" );
	}

	private function trap( string $name ): ?\Closure {
		$target  = $this->target( $name );
		$handler = $this->handler;
		$trap    = $handler->get( $name );
		if ( null === $trap || Nil::Null === $trap ) {
			return null;
		}
		if ( ! Rt::callable( $trap ) ) {
			Rt::fail( 'TypeError', Rt::describe( $trap ) . " returned for property '$name' of object '#<Object>' is not a function" );
		}
		return static fn ( mixed ...$arguments ): mixed => Rt::call( $trap, $handler, $target, ...$arguments );
	}

	private static function name( int|string $key ): string|Sym {
		return is_string( $key ) && str_starts_with( $key, "\0@" ) ? Sym::fromKey( $key ) : (string) $key;
	}

	/** Fails when a trap says something that cannot be true for the target. */
	private static function check( bool $is_valid, string $trap, int|string $key = '' ): void {
		if ( ! $is_valid ) {
			Rt::fail( 'TypeError', "'$trap' on proxy: the result of the trap" . ( '' === $key ? '' : " for property '" . Rt::keyName( $key ) . "'" ) . ' does not fit the proxy target' );
		}
	}

	private static function isFixed( ?array $own ): bool {
		return $own && $own[1] & self::NOT_CONFIGURABLE;
	}

	public function get( int|string $key, mixed $receiver = null ): mixed {
		$trap = $this->trap( 'get' );
		if ( ! $trap ) {
			return $this->target->get( $key, $receiver ?? $this );
		}
		$target = $this->target;
		$value  = $trap( self::name( $key ), $receiver ?? $this );
		$own    = $target->getOwn( $key );
		if ( self::isFixed( $own ) ) {
			self::check( $own[0] instanceof Accessor ? $own[0]->get || null === $value : ! ( $own[1] & self::NOT_WRITABLE ) || Rt::is( $value, $own[0] ), 'get', $key );
		}
		return $value;
	}

	public function set( int|string $key, mixed $value, mixed $receiver = null ): void {
		$trap = $this->trap( 'set' );
		if ( ! $trap ) {
			$this->target->set( $key, $value, $receiver ?? $this );
			return;
		}
		$target = $this->target;
		if ( ! Rt::truthy( $trap( self::name( $key ), $value, $receiver ?? $this ) ) ) {
			throw new Refused( "'set' on proxy: trap returned falsish for property '" . Rt::keyName( $key ) . "'" );
		}
		$own = $target->getOwn( $key );
		if ( self::isFixed( $own ) ) {
			self::check( $own[0] instanceof Accessor ? (bool) $own[0]->set : ! ( $own[1] & self::NOT_WRITABLE ) || Rt::is( $value, $own[0] ), 'set', $key );
		}
	}

	public function has( int|string $key ): bool {
		$trap = $this->trap( 'has' );
		if ( ! $trap ) {
			return $this->target->has( $key );
		}
		$target = $this->target;
		$result = Rt::truthy( $trap( self::name( $key ) ) );
		if ( ! $result ) {
			$own = $target->getOwn( $key );
			self::check( ! $own || ( ! self::isFixed( $own ) && $target->isExtensible() ), 'has', $key );
		}
		return $result;
	}

	public function hasOwn( int|string $key ): bool {
		return null !== $this->getOwn( $key );
	}

	public function delete( int|string $key ): bool {
		$trap = $this->trap( 'deleteProperty' );
		if ( ! $trap ) {
			return $this->target->delete( $key );
		}
		$target = $this->target;
		if ( ! Rt::truthy( $trap( self::name( $key ) ) ) ) {
			throw new Refused( "'deleteProperty' on proxy: trap returned falsish for property '" . Rt::keyName( $key ) . "'" );
		}
		$own = $target->getOwn( $key );
		self::check( ! $own || ( ! self::isFixed( $own ) && $target->isExtensible() ), 'deleteProperty', $key );
		return true;
	}

	public function define( int|string $key, mixed $value, int $attributes = 0 ): void {
		ObjectApi::demand( $this, $key, ObjectApi::toDescriptor( ObjectApi::fromAttributes( $value, $attributes ) ) );
	}

	public function defineOwn( int|string $key, array $descriptor ): bool {
		$trap = $this->trap( 'defineProperty' );
		if ( ! $trap ) {
			return $this->target->defineOwn( $key, $descriptor );
		}
		$target = $this->target;
		if ( ! Rt::truthy( $trap( self::name( $key ), ObjectApi::fromDescriptor( $descriptor ) ) ) ) {
			return false;
		}
		$own      = $target->getOwn( $key );
		$is_fixed = isset( $descriptor['configurable'] ) && ! $descriptor['configurable'];
		if ( ! $own ) {
			self::check( $target->isExtensible() && ! $is_fixed, 'defineProperty', $key );
		} else {
			self::check( self::isCompatible( $descriptor, $own ) && ! ( $is_fixed && ! self::isFixed( $own ) ), 'defineProperty', $key );
			if ( self::isFixed( $own ) && ! $own[0] instanceof Accessor && ! ( $own[1] & self::NOT_WRITABLE ) ) {
				self::check( ! isset( $descriptor['writable'] ) || $descriptor['writable'], 'defineProperty', $key );
			}
		}
		return true;
	}

	/** Whether an object with this property could change it to this. */
	private static function isCompatible( array $descriptor, array $own ): bool {
		$object = new Obj();
		$object->store( 'a', ...$own );
		return $object->defineOwn( 'a', $descriptor );
	}

	public function getOwn( int|string $key ): ?array {
		$trap = $this->trap( 'getOwnPropertyDescriptor' );
		if ( ! $trap ) {
			return $this->target->getOwn( $key );
		}
		$target = $this->target;
		$result = $trap( self::name( $key ) );
		$own    = $target->getOwn( $key );
		if ( ! $result instanceof Obj ) {
			self::check( null === $result && ( ! $own || ( ! self::isFixed( $own ) && $target->isExtensible() ) ), 'getOwnPropertyDescriptor', $key );
			return null;
		}
		$descriptor = ObjectApi::toDescriptor( $result );
		$object     = new Obj();
		$object->defineOwn( 'a', $descriptor );
		$found   = $object->getOwn( 'a' );
		$setting = ObjectApi::toDescriptor( ObjectApi::fromAttributes( ...$found ) );
		self::check( $own ? self::isCompatible( $setting, $own ) : $target->isExtensible(), 'getOwnPropertyDescriptor', $key );
		if ( self::isFixed( $found ) ) {
			self::check( self::isFixed( $own ) && ! ( isset( $descriptor['writable'] ) && ! $descriptor['writable'] && ! ( $own[1] & self::NOT_WRITABLE ) ), 'getOwnPropertyDescriptor', $key );
		}
		return $found;
	}

	public function ownKeys(): array {
		$trap = $this->trap( 'ownKeys' );
		if ( ! $trap ) {
			return $this->target->ownKeys();
		}
		$target = $this->target;
		$result = $trap();
		if ( ! $result instanceof Obj ) {
			Rt::fail( 'TypeError', 'CreateListFromArrayLike called on non-object' );
		}
		$keys = Rt::arrayLike( $result );
		$seen = array();
		foreach ( $keys as $key ) {
			self::check( ( is_string( $key ) || $key instanceof Sym ) && ! isset( $seen[ Rt::key( $key ) ] ), 'ownKeys' );
			$seen[ Rt::key( $key ) ] = true;
		}
		$is_extensible = $target->isExtensible();
		$count         = 0;
		foreach ( $target->ownKeys() as $key ) {
			$key = Rt::key( $key );
			self::check( isset( $seen[ $key ] ) || ( $is_extensible && ! self::isFixed( $target->getOwn( $key ) ) ), 'ownKeys', $key );
			++$count;
		}
		self::check( $is_extensible || count( $seen ) === $count, 'ownKeys' );
		return $keys;
	}

	public function keys( bool $only_enumerable = true ): array {
		$keys = array_filter( $this->ownKeys(), is_string( ... ) );
		return array_values( $only_enumerable ? array_filter( $keys, fn ( string $key ): bool => ! ( ( $this->getOwn( $key )[1] ?? self::NOT_ENUMERABLE ) & self::NOT_ENUMERABLE ) ) : $keys );
	}

	public function symbols(): array {
		return array_values( array_filter( $this->ownKeys(), static fn ( mixed $key ): bool => $key instanceof Sym ) );
	}

	public function parent(): ?Obj {
		$trap = $this->trap( 'getPrototypeOf' );
		if ( ! $trap ) {
			return $this->target->parent();
		}
		$target = $this->target;
		$proto  = $trap();
		self::check( $proto instanceof Obj || Nil::Null === $proto, 'getPrototypeOf' );
		$proto = $proto instanceof Obj ? $proto : null;
		self::check( $target->isExtensible() || $target->parent() === $proto, 'getPrototypeOf' );
		return $proto;
	}

	public function setParent( ?Obj $proto ): bool {
		$trap = $this->trap( 'setPrototypeOf' );
		if ( ! $trap ) {
			return $this->target->setParent( $proto );
		}
		$target = $this->target;
		if ( ! Rt::truthy( $trap( $proto ?? Nil::Null ) ) ) {
			return false;
		}
		self::check( $target->isExtensible() || $target->parent() === $proto, 'setPrototypeOf' );
		return true;
	}

	public function isExtensible(): bool {
		$trap = $this->trap( 'isExtensible' );
		if ( ! $trap ) {
			return $this->target->isExtensible();
		}
		$target = $this->target;
		$result = Rt::truthy( $trap() );
		self::check( $target->isExtensible() === $result, 'isExtensible' );
		return $result;
	}

	public function preventExtensions(): bool {
		$trap = $this->trap( 'preventExtensions' );
		if ( ! $trap ) {
			return $this->target->preventExtensions();
		}
		$target = $this->target;
		$result = Rt::truthy( $trap() );
		self::check( ! $result || ! $target->isExtensible(), 'preventExtensions' );
		return $result;
	}

	public function call( mixed $self, array $arguments ): mixed {
		$trap = $this->trap( 'apply' );
		return $trap ? $trap( $self, new Arr( $arguments ) ) : Rt::call( $this->target, $self, ...$arguments );
	}

	public function construct( array $arguments, Obj $target ): mixed {
		$trap = $this->trap( 'construct' );
		if ( ! $trap ) {
			return Rt::construct( $this->target, $arguments, $target );
		}
		$result = $trap( new Arr( $arguments ), $target );
		self::check( $result instanceof Obj, 'construct' );
		return $result;
	}
}
