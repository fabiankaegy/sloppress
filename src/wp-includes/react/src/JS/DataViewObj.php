<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** A `DataView`. */
final class DataViewObj extends Obj {
	use View;

	public function __construct( Buffer $buffer, int $start = 0, ?int $size = null, ?Obj $proto = null ) {
		$this->props  = array();
		$this->proto  = $proto ?? Realm::prototype( 'DataView' );
		$this->buffer = $buffer;
		$this->start  = $start;
		$this->fixed  = $size;
	}

	/** Returns the same view of another buffer. */
	public function on( Buffer $buffer ): self {
		return new self( $buffer, $this->start, $this->fixed );
	}

	public function className(): string {
		return 'DataView';
	}
}
