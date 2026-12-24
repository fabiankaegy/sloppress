<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** A `Set`. */
final class SetObj extends Obj {
	/** The values are the keys. */
	public readonly MapObj $map;

	public function __construct( ?Obj $proto = null ) {
		$this->props = array();
		$this->proto = $proto ?? Realm::$set ??= Realm::prototype( 'Set' );
		$this->map   = new MapObj();
	}

	public function className(): string {
		return 'Set';
	}

	public static function of( iterable $values ): self {
		$set = new self();
		foreach ( $values as $value ) {
			$set->put( $value );
		}
		return $set;
	}

	public function put( mixed $value ): void {
		$this->map->put( $value, null );
	}

	/** @return \Generator<mixed> The values, including those that are added meanwhile. */
	public function entries(): \Generator {
		foreach ( $this->map->each() as [ $value ] ) {
			yield $value;
		}
	}
}
