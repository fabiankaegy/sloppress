<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** A `Proxy`. */
final class Proxy extends Exotic {
	public function __construct( public readonly Obj $target, private readonly Obj $handler ) {
		$this->props = array();
		$this->proto = $target->proto;
	}

	public function className(): string {
		return $this->target->className();
	}

	private function trap( string $name ): ?\Closure {
		$trap = $this->handler->get( $name );
		return $trap instanceof Func ? fn ( mixed ...$arguments ): mixed => ( $trap->call )( $this->handler, $this->target, ...$arguments ) : null;
	}

	private static function name( int|string $key ): mixed {
		return is_string( $key ) && str_starts_with( $key, "\0@" ) ? Sym::fromKey( $key ) : (string) $key;
	}

	public function get( int|string $key, mixed $receiver = null ): mixed {
		$trap = $this->trap( 'get' );
		return $trap ? $trap( self::name( $key ), $receiver ?? $this ) : $this->target->get( $key, $receiver ?? $this );
	}

	public function set( int|string $key, mixed $value, mixed $receiver = null ): void {
		$trap = $this->trap( 'set' );
		if ( ! $trap ) {
			$this->target->set( $key, $value );
		} elseif ( ! Rt::truthy( $trap( self::name( $key ), $value, $receiver ?? $this ) ) ) {
			Rt::fail( 'TypeError', "'set' on proxy: trap returned falsish for property '" . Rt::keyName( $key ) . "'" );
		}
	}

	public function has( int|string $key ): bool {
		$trap = $this->trap( 'has' );
		return $trap ? Rt::truthy( $trap( self::name( $key ) ) ) : $this->target->has( $key );
	}

	public function hasOwn( int|string $key ): bool {
		return null !== $this->getOwn( $key );
	}

	public function delete( int|string $key ): bool {
		$trap = $this->trap( 'deleteProperty' );
		return $trap ? Rt::truthy( $trap( self::name( $key ) ) ) : $this->target->delete( $key );
	}

	public function define( int|string $key, mixed $value, int $attributes = 0 ): void {
		$trap = $this->trap( 'defineProperty' );
		$trap ? $trap( self::name( $key ), ObjectApi::fromAttributes( $value, $attributes ) ) : $this->target->define( $key, $value, $attributes );
	}

	public function getOwn( int|string $key ): ?array {
		$trap = $this->trap( 'getOwnPropertyDescriptor' );
		if ( ! $trap ) {
			return $this->target->getOwn( $key );
		}
		$descriptor = $trap( self::name( $key ) );
		return $descriptor instanceof Obj ? ObjectApi::toAttributes( $descriptor ) : null;
	}

	public function keys( bool $only_enumerable = true ): array {
		$trap = $this->trap( 'ownKeys' );
		if ( ! $trap ) {
			return $this->target->keys( $only_enumerable );
		}
		$keys = array_values( array_filter( Rt::list( $trap() ), is_string( ... ) ) );
		return $only_enumerable
			? array_values( array_filter( $keys, fn ( string $key ): bool => ! ( ( $this->getOwn( $key )[1] ?? self::NOT_ENUMERABLE ) & self::NOT_ENUMERABLE ) ) )
			: $keys;
	}

	public function symbols(): array {
		return $this->target->symbols();
	}

	public function call( mixed $self, array $arguments ): mixed {
		$trap = $this->trap( 'apply' );
		return $trap ? $trap( $self, new Arr( $arguments ) ) : Rt::call( $this->target, $self, ...$arguments );
	}

	public function construct( array $arguments, Obj $target ): mixed {
		$trap = $this->trap( 'construct' );
		return $trap ? $trap( new Arr( $arguments ), $target ) : Rt::construct( $this->target, $arguments, $target === $this ? null : $target );
	}
}
