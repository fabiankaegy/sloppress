<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `globalThis` */
final class GlobalObj extends Exotic {
	public function __construct() {
		$this->props = array();
		$this->proto = Realm::$object ??= Realm::object();
	}

	public function get( int|string $key, mixed $receiver = null ): mixed {
		return 'globalThis' === $key ? $this : ( Realm::has( (string) $key ) ? Realm::global( (string) $key ) : parent::get( $key, $receiver ) );
	}

	public function set( int|string $key, mixed $value, mixed $receiver = null ): void {
		Realm::define( (string) $key, $value );
	}

	public function define( int|string $key, mixed $value, int $attributes = 0 ): void {
		Realm::define( (string) $key, $value );
	}

	public function hasOwn( int|string $key ): bool {
		return Realm::has( (string) $key );
	}
}
