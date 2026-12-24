<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Intl;

use WordPress\React\JS\Obj;

/** An `Intl.Locale`. */
final class LocaleObj extends Obj {
	public function __construct( public readonly Tag $tag, Obj $proto ) {
		parent::__construct( array(), $proto );
	}
}
