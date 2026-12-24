<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function array_key_exists, is_string, str_starts_with;

/** `globalThis` */
final class GlobalObj extends Exotic {
	public function __construct() {
		$this->props = array();
		$this->proto = Realm::$object ??= Realm::prototype( 'Object' );
	}

	/** Copies a global variable to the properties, where everything can find it. */
	private function sync( int|string $key ): void {
		if ( is_string( $key ) && Realm::has( $key ) ) {
			$this->props[ $key ]        = Realm::global( $key );
			$this->attributes[ $key ] ??= Realm::isConstant( $key ) ? self::NOT_ENUMERABLE | self::NOT_WRITABLE | self::NOT_CONFIGURABLE : self::NOT_ENUMERABLE;
		}
	}

	public function get( int|string $key, mixed $receiver = null ): mixed {
		$this->sync( $key );
		return parent::get( $key, $receiver );
	}

	public function set( int|string $key, mixed $value, mixed $receiver = null ): void {
		$this->sync( $key );
		parent::set( $key, $value, $receiver );
		$this->publish( $key );
	}

	protected function store( int|string $key, mixed $value, int $attributes ): void {
		parent::store( $key, $value, $attributes );
		$this->publish( $key );
	}

	private function publish( int|string $key ): void {
		if ( array_key_exists( $key, $this->props ) && ! $this->props[ $key ] instanceof Accessor && ! str_starts_with( (string) $key, "\0" ) ) {
			Realm::define( (string) $key, $this->props[ $key ] );
		}
	}

	public function getOwn( int|string $key ): ?array {
		$this->sync( $key );
		return parent::getOwn( $key );
	}

	public function hasOwn( int|string $key ): bool {
		$this->sync( $key );
		return parent::hasOwn( $key );
	}

	public function delete( int|string $key ): bool {
		$this->sync( $key );
		$done = parent::delete( $key );
		Realm::delete( (string) $key );
		return $done;
	}

	public function keys( bool $only_enumerable = true ): array {
		array_map( $this->sync( ... ), Realm::names() );
		return parent::keys( $only_enumerable );
	}
}
