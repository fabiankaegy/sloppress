<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function strlen;

/** The part of an `ArrayBuffer` that a typed array or a `DataView` shows. */
trait View {
	public readonly Buffer $buffer;

	/** Where it starts in the buffer, in bytes. */
	public private(set) int $start = 0;

	/** The number of bytes, or `null` if it always goes to the end of the buffer. */
	private ?int $fixed = null;

	/** Whether the buffer became too small, or has no bytes any more. */
	public function isOutside(): bool {
		return $this->buffer->is_detached || $this->start + ( $this->fixed ?? 0 ) > strlen( $this->buffer->bytes );
	}

	/** Whether the buffer can change the size. */
	public function isTracking(): bool {
		return null === $this->fixed;
	}

	/** Fails when it has no bytes because of a change to the buffer. */
	public function validate(): static {
		return $this->isOutside() ? Rt::fail( 'TypeError', 'Cannot perform the operation on a detached or too small ArrayBuffer' ) : $this;
	}

	public function offset(): int {
		return $this->isOutside() ? 0 : $this->start;
	}

	/** The number of bytes. */
	public function size(): int {
		return $this->isOutside() ? 0 : $this->fixed ?? strlen( $this->buffer->bytes ) - $this->start;
	}
}
