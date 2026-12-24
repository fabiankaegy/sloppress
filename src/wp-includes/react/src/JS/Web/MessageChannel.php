<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\Obj;

/** A `MessageChannel`. */
final class MessageChannel extends Obj {
	public readonly MessagePort $port1;
	public readonly MessagePort $port2;

	public function __construct( Obj $proto ) {
		parent::__construct( array(), $proto );
		$this->port1        = new MessagePort();
		$this->port2        = new MessagePort();
		$this->port1->other = $this->port2;
		$this->port2->other = $this->port1;
	}

	public function className(): string {
		return 'MessageChannel';
	}
}
