<?php

declare( strict_types = 1 );

namespace WordPress\React\Flight;

/** Counts what a row, or an element in it, still waits for. */
final class Handler {
	public int $missing = 0;
	public ?Chunk $chunk = null;

	/** The row or the element, in which some values are missing. */
	public mixed $value = null;

	public bool $failed   = false;
	public mixed $reason = null;
}
