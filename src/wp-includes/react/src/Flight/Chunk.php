<?php

declare( strict_types = 1 );

namespace WordPress\React\Flight;

use WordPress\React\JS\Promise;

/** A row of a response, which exists as soon as something refers to it. */
final class Chunk {
	public const PENDING   = 0;
	/** It is there, but refers to rows that are not. */
	public const BLOCKED   = 1;
	public const FULFILLED = 2;
	public const REJECTED  = 3;

	public int $status = self::PENDING;

	/** The value, or the reason why there is none. */
	public mixed $value = null;

	/** What the browser would get as a promise. */
	public readonly Promise $promise;

	/** @var list<Reference> The places that need the value. */
	public array $references = array();

	/** @var array{chunks: list<Chunk>, received: int, closed: bool}|null The items if it is an async iterable. */
	public ?array $items = null;

	public function __construct() {
		$this->promise = new Promise();
	}
}
