<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/**
 * A function or a class.
 *
 * `$call` gets `this` and then the arguments. `$construct`, which classes and native constructors
 * have, gets `new.target` and then the arguments, and returns the new object.
 */
class Func extends Obj {
	/** The object that has the method, for `super`. */
	public ?Obj $home = null;

	public function __construct(
		public \Closure $call,
		public string $name = '',
		public int $length = 0,
		public ?\Closure $construct = null,
		public bool $is_class = false,
		public bool $is_arrow = false,
	) {
		$this->props = array();
		$this->proto = Realm::$function ??= Realm::function();
	}

	public function className(): string {
		return 'Function';
	}

	/** Creates what the function has only when something asks for it. */
	private function materialize( int|string $key ): void {
		if ( 'prototype' === $key && ! $this->is_arrow && ! array_key_exists( 'prototype', $this->props ) ) {
			$prototype = new Obj( array( 'constructor' => $this ) );

			$prototype->attributes['constructor'] = self::NOT_ENUMERABLE;

			$this->props['prototype']      = $prototype;
			$this->attributes['prototype'] = self::NOT_ENUMERABLE | self::NOT_CONFIGURABLE;
		}
	}

	public function prototype(): Obj {
		$this->materialize( 'prototype' );
		$prototype = $this->props['prototype'] ?? null;
		return $prototype instanceof Obj ? $prototype : Realm::$object ??= Realm::object();
	}

	public function get( int|string $key, mixed $receiver = null ): mixed {
		if ( isset( $this->props[ $key ] ) ) {
			return parent::get( $key, $receiver );
		}
		if ( ( 'name' === $key || 'length' === $key ) && ! array_key_exists( $key, $this->props ) ) {
			return $this->$key;
		}
		$this->materialize( $key );
		return parent::get( $key, $receiver );
	}

	public function set( int|string $key, mixed $value, mixed $receiver = null ): void {
		if ( ( 'name' === $key || 'length' === $key ) && ! array_key_exists( $key, $this->props ) ) {
			Rt::fail( 'TypeError', "Cannot assign to read only property '$key' of function" );
		}
		parent::set( $key, $value, $receiver );
	}

	public function hasOwn( int|string $key ): bool {
		$this->materialize( $key );
		return 'name' === $key || 'length' === $key || parent::hasOwn( $key );
	}

	public function getOwn( int|string $key ): ?array {
		$this->materialize( $key );
		if ( ( 'name' === $key || 'length' === $key ) && ! array_key_exists( $key, $this->props ) ) {
			return array( $this->$key, self::NOT_ENUMERABLE | self::NOT_WRITABLE );
		}
		return parent::getOwn( $key );
	}

	public function keys( bool $only_enumerable = true ): array {
		return $only_enumerable ? parent::keys() : array( 'length', 'name', ...parent::keys( false ) );
	}
}
