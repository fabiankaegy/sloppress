<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/**
 * The value `null` of JavaScript.
 *
 * PHP's `null` is `undefined`, which is what a missing property or argument is in both languages.
 * This way the most frequent operation, reading a property, is `$props[ $key ] ?? null`.
 */
enum Nil {
	case Null;
}
