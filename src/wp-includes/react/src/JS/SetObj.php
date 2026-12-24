<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** A `Set`. */
final class SetObj extends Obj {
	/** @var array<int|string, array{0: mixed}> The values in the order in which they were added. */
	public array $entries = array();

	public function __construct( ?Obj $proto = null ) {
		$this->props = array();
		$this->proto = $proto ?? Realm::$set ??= Realm::set();
	}

	public function className(): string {
		return 'Set';
	}

	public static function of( iterable $values ): self {
		$set = new self();
		foreach ( $values as $value ) {
			$set->entries[ MapObj::hash( $value ) ] = array( $value );
		}
		return $set;
	}

	public function entries(): \Generator {
		foreach ( MapObj::each( $this->entries ) as [ $value ] ) {
			yield $value;
		}
	}
}
