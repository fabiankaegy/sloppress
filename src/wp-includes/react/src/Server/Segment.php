<?php

declare( strict_types = 1 );

namespace WordPress\React\Server;

use function substr;

/** A piece of HTML that is rendered on its own. Other segments go into it at their `$index`. */
final class Segment {
	public const PENDING   = 0;
	public const COMPLETED = 1;
	public const FLUSHED   = 2;
	public const ABORTED   = 3;
	public const ERRORED   = 4;

	public int $status         = self::PENDING;
	public bool $parent_flushed = false;
	public int $id             = -1;
	public string $html        = '';

	/** @var list<Segment> */
	public array $children = array();

	/** @var list<Segment> The content of `<head>`. */
	public array $preamble = array();

	public function __construct(
		public readonly int $index,
		public ?Boundary $boundary,
		public readonly FormatContext $context,
		public bool $last_pushed_text = false,
		public bool $text_embedded = false,
	) {}

	public function complete(): void {
		if ( $this->last_pushed_text && $this->text_embedded ) {
			$this->html .= '<!-- -->';
		}
		$this->status = self::COMPLETED;
	}

	/** Removes what was rendered after a point in time. */
	public function reset( int $length, int $children ): void {
		$this->html = substr( $this->html, 0, $length );
		array_splice( $this->children, $children );
	}
}
