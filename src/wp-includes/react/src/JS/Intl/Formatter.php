<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Intl;

use WordPress\React\JS\{Func, Obj};

/** An object of one of the constructors of `Intl`. */
final class Formatter extends Obj {
	public ?Func $bound = null;

	/** What it needs to format, created for the first value. */
	public mixed $state = null;

	/** @param array<string, mixed> $options What it uses, in the order of `resolvedOptions()`. */
	public function __construct( public readonly string $tag, public array $options, Obj $proto ) {
		parent::__construct( array(), $proto );
	}
}
