<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** An object with methods that are static methods of a PHP class. Creates them when they are used. */
final class Native extends Exotic {
	/** @var array<string, string> The names of methods by the key of a symbol. */
	private array $symbols = array();

	/**
	 * @param class-string          $class_name  Its methods get `this` and then the arguments.
	 * @param array<string, int>    $methods     The number of arguments, by name.
	 * @param string|null           $constructor The class whose prototype it is.
	 * @param list<string>          $getters     Their names, which are also the names of the PHP methods.
	 * @param array<string, string> $symbols     The names of methods, by the name of a well-known symbol.
	 * @param array<string, mixed>  $constants   Properties that nothing can change.
	 * @param bool                  $is_module   Whether these are the exports of a module, which code can list and copy.
	 * @param list<string>          $setters     The getters that also have a setter.
	 * @param bool                  $is_web      Whether code can list the members.
	 */
	public function __construct( private readonly string $class_name, private array $methods, array $props = array(), ?Obj $proto = null, private ?string $constructor = null, array $getters = array(), array $symbols = array(), ?string $tag = null, array $constants = array(), private readonly bool $is_module = false, array $setters = array(), private readonly bool $is_web = false ) {
		$this->props      = $props;
		$this->attributes = $is_module ? array() : array_fill_keys( array_keys( $props ), self::NOT_ENUMERABLE );
		$this->proto      = $proto;
		foreach ( $symbols as $symbol => $method ) {
			$this->symbols[ Sym::wellKnown( $symbol )->key ] = $method;
		}
		// These exist from the start, because a write has to find them.
		foreach ( $getters as $name ) {
			$setter                    = in_array( $name, $setters, true ) ? 'set' . ucfirst( $name ) : null;
			$this->props[ $name ]      = new Accessor( new Func( $class_name::$name( ... ), "get $name", is_arrow: true ), $setter ? new Func( $class_name::$setter( ... ), "set $name", 1, is_arrow: true ) : null );
			$this->attributes[ $name ] = $is_web ? 0 : self::NOT_ENUMERABLE;
		}
		foreach ( $constants as $name => $value ) {
			$this->props[ $name ]      = $value;
			$this->attributes[ $name ] = ( $is_web ? 0 : self::NOT_ENUMERABLE ) | self::NOT_WRITABLE | self::NOT_CONFIGURABLE;
		}
		if ( null !== $tag ) {
			$key                      = Sym::wellKnown( 'toStringTag' )->key;
			$this->props[ $key ]      = $tag;
			$this->attributes[ $key ] = self::NOT_ENUMERABLE | self::NOT_WRITABLE;
		}
	}

	private function materialize( int|string $key ): void {
		if ( isset( $this->methods[ $key ] ) ) {
			$value = new Func( ( $this->class_name )::$key( ... ), $key, $this->methods[ $key ], is_arrow: true );
			unset( $this->methods[ $key ] );
		} elseif ( isset( $this->symbols[ $key ] ) ) {
			$value = $this->get( $this->symbols[ $key ] );
			unset( $this->symbols[ $key ] );
		} elseif ( 'constructor' === $key && $this->constructor ) {
			$value             = Realm::intrinsic( $this->constructor );
			$this->constructor = null;
		} else {
			return;
		}
		$this->props[ $key ] = $value;
		if ( ! $this->is_module && ( ! $this->is_web || 'constructor' === $key || "\0" === $key[0] ) ) {
			$this->attributes[ $key ] = self::NOT_ENUMERABLE;
		}
	}

	public function get( int|string $key, mixed $receiver = null ): mixed {
		$value = $this->props[ $key ] ?? null;
		if ( $value instanceof Func ) {
			return $value;
		}
		if ( null === $value ) {
			$this->materialize( $key );
		}
		return parent::get( $key, $receiver );
	}

	public function set( int|string $key, mixed $value, mixed $receiver = null ): void {
		$this->materialize( $key );
		parent::set( $key, $value, $receiver );
	}

	public function define( int|string $key, mixed $value, int $attributes = 0 ): void {
		$this->materialize( $key );
		parent::define( $key, $value, $attributes );
	}

	public function delete( int|string $key ): bool {
		$this->materialize( $key );
		return parent::delete( $key );
	}

	public function hasOwn( int|string $key ): bool {
		$this->materialize( $key );
		return parent::hasOwn( $key );
	}

	public function getOwn( int|string $key ): ?array {
		$this->materialize( $key );
		return parent::getOwn( $key );
	}

	private function materializeAll(): void {
		foreach ( array( ...array_keys( $this->methods ), ...array_keys( $this->symbols ), 'constructor' ) as $key ) {
			$this->materialize( $key );
		}
	}

	public function keys( bool $only_enumerable = true ): array {
		if ( ! $only_enumerable || $this->is_module || $this->is_web ) {
			$this->materializeAll();
		}
		return parent::keys( $only_enumerable );
	}

	public function symbols(): array {
		$this->materializeAll();
		return parent::symbols();
	}
}
