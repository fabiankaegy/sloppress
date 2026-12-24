<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** An object with methods that are static methods of a PHP class. Creates them when they are used. */
final class Native extends Exotic {
	/**
	 * @param class-string       $class_name Its methods get `this` and then the arguments.
	 * @param array<string, int> $methods    The number of arguments, by name.
	 * @param string|null        $constructor The global function that sets the `constructor` property.
	 */
	public function __construct( private readonly string $class_name, private array $methods, array $props = array(), ?Obj $proto = null, private ?string $constructor = null ) {
		$this->props      = $props;
		$this->attributes = array_fill_keys( array_keys( $props ), self::NOT_ENUMERABLE );
		$this->proto      = $proto;
	}

	private function materialize( int|string $key ): void {
		if ( 'constructor' === $key && $this->constructor ) {
			$name              = $this->constructor;
			$this->constructor = null;
			Realm::global( $name );
		}
		if ( isset( $this->methods[ $key ] ) ) {
			$this->props[ $key ]      = new Func( ( $this->class_name )::$key( ... ), $key, $this->methods[ $key ] );
			$this->attributes[ $key ] = self::NOT_ENUMERABLE;
			unset( $this->methods[ $key ] );
		}
	}

	public function get( int|string $key, mixed $receiver = null ): mixed {
		if ( ! isset( $this->props[ $key ] ) ) {
			$this->materialize( $key );
		}
		return parent::get( $key, $receiver );
	}

	public function set( int|string $key, mixed $value, mixed $receiver = null ): void {
		$this->materialize( $key );
		parent::set( $key, $value, $receiver );
	}

	public function define( int|string $key, mixed $value, int $attributes = 0 ): void {
		if ( 'constructor' === $key ) {
			$this->constructor = null;
		}
		$this->materialize( $key );
		parent::define( $key, $value, $attributes );
	}

	public function delete( int|string $key ): bool {
		unset( $this->methods[ $key ] );
		return parent::delete( $key );
	}

	public function hasOwn( int|string $key ): bool {
		return isset( $this->methods[ $key ] ) || ( 'constructor' === $key && $this->constructor ) || parent::hasOwn( $key );
	}

	public function getOwn( int|string $key ): ?array {
		$this->materialize( $key );
		return parent::getOwn( $key );
	}

	public function keys( bool $only_enumerable = true ): array {
		return $only_enumerable ? parent::keys() : array( ...array_keys( $this->methods ), ...parent::keys( false ) );
	}
}
