<?php

declare( strict_types = 1 );

namespace WordPress\React\Flight;

use WordPress\React\JS\Arr;

/** An element as rows have it: a marker, the type, the key and the props. */
final class Tuple extends Arr {
	/** What references call the items. */
	public const NAMES = array(
		'1' => 'type',
		'2' => 'key',
		'3' => 'props',
	);
}
