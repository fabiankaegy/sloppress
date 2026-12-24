<?php

declare( strict_types = 1 );

namespace WordPress\React\Flight;

use WordPress\React\JS\Obj;

/** A place in a row for a value from another row. */
final class Reference {
	/**
	 * @param Handler                   $handler
	 * @param Obj|null                  $parent The object with the place, or null for the row itself.
	 * @param string                    $key
	 * @param \Closure(mixed): mixed    $map
	 * @param list<string>              $path   The names of the properties that lead to the value.
	 */
	public function __construct(
		public readonly Handler $handler,
		public readonly ?Obj $parent,
		public readonly string $key,
		public readonly \Closure $map,
		public array $path,
	) {}
}
