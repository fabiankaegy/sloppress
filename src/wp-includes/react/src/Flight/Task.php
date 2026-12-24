<?php

declare( strict_types = 1 );

namespace WordPress\React\Flight;

use WordPress\React\JS\{Obj, Promise};

/** A part of the tree that becomes a row of its own. */
final class Task {
	public const PENDING   = 0;
	public const RENDERING = 1;
	public const COMPLETED = 2;
	public const ABORTED   = 3;
	public const ERRORED   = 4;

	public int $status = self::PENDING;

	/** @var list<Promise>|null What the interrupted component used. */
	public ?array $thenables = null;

	/**
	 * @param int         $id
	 * @param mixed       $model         What it renders. This changes while it goes down the tree.
	 * @param string|null $key_path      The keys of the components around it, for their result.
	 * @param bool        $implicit_slot Whether a component without a key is around it.
	 * @param int         $format        `Request::NOSCRIPT` and `Request::PICTURE`.
	 * @param ?Obj        $attributes    `Hooks::$attributes`
	 */
	public function __construct(
		public readonly int $id,
		public mixed $model,
		public ?string $key_path,
		public bool $implicit_slot,
		public readonly int $format,
		public ?Obj $attributes,
	) {}
}
