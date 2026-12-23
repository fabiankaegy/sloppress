<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** A symbol. Objects store its properties under `$key`, which no string of JavaScript code can be. */
final class Sym {
	private static int $next = 0;

	/** @var array<string, self> */
	private static array $all = array();

	/** @var array<string, self> */
	private static array $registry = array();

	public readonly string $key;

	public function __construct( public readonly ?string $description = null, ?string $well_known = null, public readonly bool $registered = false ) {
		$this->key               = "\0@" . ( $well_known ?? ++self::$next );
		self::$all[ $this->key ] = $this;
	}

	public static function for( string $name ): self {
		return self::$registry[ $name ] ??= new self( $name, 'for:' . $name, true );
	}

	public static function fromKey( string $key ): ?self {
		return self::$all[ $key ] ?? null;
	}

	public static function wellKnown( string $name ): self {
		return self::$all[ "\0@" . $name ] ?? new self( 'Symbol.' . $name, $name );
	}

	public function __toString(): string {
		return 'Symbol(' . $this->description . ')';
	}
}
