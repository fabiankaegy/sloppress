<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** Makes a generator run its `finally` blocks and stop, for `generator.return()`. */
final class GeneratorReturn extends \Exception {
	public function __construct( public readonly mixed $value ) {
		parent::__construct();
	}
}
