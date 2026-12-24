<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** A `TextDecoder`. */
final class TextDecoderObj extends Obj {
	/** The end of the last part, if a character continues in the next one. */
	public string $rest = '';

	/** Whether it still can get the mark that some texts start with. */
	public bool $is_new = true;

	/** @param array<string, string>|string $encoding The name in PHP, or the characters that bytes stand for. */
	public function __construct( public readonly string $label, public readonly array|string $encoding, public readonly bool $fatal, public readonly bool $keeps_mark, Obj $proto ) {
		parent::__construct( array(), $proto );
	}
}
