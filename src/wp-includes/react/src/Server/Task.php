<?php

declare( strict_types = 1 );

namespace WordPress\React\Server;

/** Something to render, and everything about where it is. */
final class Task {
	/** @var list<\WordPress\React\JS\Promise>|null The promises that the component used until it was interrupted. */
	public ?array $thenables = null;

	/**
	 * @param array{0: mixed, 1: ?array}|null $stack    The types of the elements around it.
	 * @param array{0: ?array, 1: ?string, 2: string|int}|null $key_path
	 */
	public function __construct(
		public mixed $node,
		public int $child_index,
		public ?Boundary $boundary,
		public Segment $segment,
		public ?Preamble $preamble,
		public ?Hoistables $hoistables,
		/** The boundary in whose fallback it is. */
		public readonly ?Boundary $fallback_of,
		public ?array $key_path,
		public FormatContext $format,
		public ?Snapshot $context,
		public TreeContext $tree,
		public ?array $stack,
	) {}
}
