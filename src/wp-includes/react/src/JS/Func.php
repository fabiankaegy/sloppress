<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function array_key_exists;

/**
 * A function or a class.
 *
 * `$call` gets `this` and then the arguments. `$construct`, which classes and native constructors
 * have, gets `new.target` and then the arguments, and returns the new object. Arrow functions, methods
 * and most native functions cannot be constructors, which is what `$is_arrow` says.
 */
class Func extends Obj {
	/** The object that has the method, for `super`. */
	public ?Obj $home = null;

	/** What a bound function calls. */
	public ?Obj $bound_target = null;

	/** What the `prototype` inherits from, if it is for the objects that a generator function returns. */
	public ?Obj $result_prototype = null;

	/** Whether it is the `next()` of an iterator that PHP code implements. */
	public bool $is_native_next = false;

	/** Whether `name` and `length` are still the ones from the constructor, and not in `$props`. */
	private bool $has_meta = true;

	public ?\Closure $construct = null;

	public bool $is_class = false;

	/** @var \Closure */
	public $call;

	/** @var string */
	public $name;

	/** @var int */
	public $length;

	/** @var bool */
	public $is_arrow;

	/**
	 * A page creates tens of thousands of functions, so this leaves out the types that PHP would check. That
	 * makes it 40 % faster.
	 *
	 * @param \Closure $call
	 * @param string   $name
	 * @param int      $length
	 * @param bool     $is_arrow
	 */
	public function __construct( $call, $name = '', $length = 0, $is_arrow = false ) {
		$this->proto    = Realm::$function ??= Realm::function();
		$this->call     = $call;
		$this->name     = $name;
		$this->length   = $length;
		$this->is_arrow = $is_arrow;
	}

	/** Creates a function that works with `new`. */
	public static function constructor( \Closure $call, string $name, int $length, \Closure $construct ): self {
		$function            = new self( $call, $name, $length );
		$function->construct = $construct;
		return $function;
	}

	public function className(): string {
		return 'Function';
	}

	/** Creates what the function has only when something asks for it. */
	private function materialize( int|string $key ): void {
		if ( 'prototype' === $key && $this->result_prototype ) {
			$this->props['prototype']      = new Obj( array(), $this->result_prototype );
			$this->attributes['prototype'] = self::NOT_ENUMERABLE | self::NOT_CONFIGURABLE;
			$this->result_prototype        = null;
			return;
		}
		if ( 'prototype' === $key && ! $this->is_arrow && ( ! $this->construct || $this->is_class ) && ! array_key_exists( 'prototype', $this->props ) ) {
			$prototype = new Obj( array( 'constructor' => $this ) );

			$prototype->attributes['constructor'] = self::NOT_ENUMERABLE;

			$this->props['prototype']      = $prototype;
			$this->attributes['prototype'] = self::NOT_ENUMERABLE | self::NOT_CONFIGURABLE;
		} elseif ( $this->has_meta && ( 'name' === $key || 'length' === $key ) ) {
			$this->has_meta = false;
			$this->props   += array(
				'length' => $this->length,
				'name'   => $this->name,
			);
			// Classes can have their own.
			$this->attributes += array_fill_keys( array( 'length', 'name' ), self::NOT_ENUMERABLE | self::NOT_WRITABLE );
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
		if ( $this->has_meta && ( 'name' === $key || 'length' === $key ) ) {
			return $this->$key;
		}
		$this->materialize( $key );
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

	public function keys( bool $only_enumerable = true ): array {
		if ( $only_enumerable ) {
			return parent::keys();
		}
		$this->materialize( 'name' );
		$this->materialize( 'prototype' );
		$keys = parent::keys( false );
		return array_values( array_unique( array( ...array_intersect( array( 'length', 'name', 'prototype' ), $keys ), ...$keys ) ) );
	}
}
