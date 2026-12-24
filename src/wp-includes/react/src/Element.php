<?php

declare( strict_types = 1 );

namespace WordPress\React;

use WordPress\React\JS\{Obj, Nil, Realm, Rt, Sym};

use function array_key_exists, in_array;

/**
 * A React element.
 *
 * Unlike in other objects, `$props` has the props of the element, and not the properties `type`,
 * `key` and `props` that JavaScript code sees.
 */
final class Element extends Obj {
	private ?Obj $object = null;

	/**
	 * @param mixed                    $type  The name of a tag, or a component.
	 * @param array<int|string, mixed> $props
	 * @param string|null              $key
	 */
	public function __construct( public readonly mixed $type, array $props = array(), public readonly ?string $key = null ) {
		$this->props = $props;
		$this->proto = Realm::$object ??= Realm::prototype( 'Object' );
	}

	/** `jsx()` for props that can have a `key`, because they come from a spread. */
	public static function jsx( mixed $type, array $props, ?string $key = null ): self {
		if ( array_key_exists( 'key', $props ) ) {
			$key = null === $props['key'] ? $key : Rt::str( $props['key'] );
			unset( $props['key'] );
		}
		return new self( $type, $props, $key );
	}

	/** Converts the third argument of `jsx()`. */
	public static function key( mixed $key ): ?string {
		return null === $key ? null : Rt::str( $key );
	}

	/** The props as an object, which is always the same one. */
	public function object(): Obj {
		return $this->object ??= new Obj( $this->props );
	}

	/** Sets the props of an element that a response had before its props. */
	public function fill( Obj $props ): void {
		$this->props  = $props->props;
		$this->object = $props;
	}

	public function get( int|string $key, mixed $receiver = null ): mixed {
		return match ( $key ) {
			'type' => $this->type,
			'props' => $this->object(),
			'key' => $this->key ?? Nil::Null,
			'ref' => $this->props['ref'] ?? Nil::Null,
			'$$typeof' => Sym::for( 'react.transitional.element' ),
			default => $this->proto->get( $key, $this ),
		};
	}

	public function set( int|string $key, mixed $value, mixed $receiver = null ): void {
		Rt::fail( 'TypeError', "Cannot assign to read only property '" . Rt::keyName( $key ) . "' of object" );
	}

	public function hasOwn( int|string $key ): bool {
		return in_array( $key, $this->keys(), true );
	}

	public function getOwn( int|string $key ): ?array {
		return $this->hasOwn( $key ) ? array( $this->get( $key ), self::NOT_WRITABLE | self::NOT_CONFIGURABLE ) : null;
	}

	public function keys( bool $only_enumerable = true ): array {
		return array( '$$typeof', 'type', 'key', 'ref', 'props' );
	}

	public function symbols(): array {
		return array();
	}
}
