<?php

declare( strict_types = 1 );

namespace WordPress\React\Server;

/** A `<Suspense>`. */
final class Boundary {
	public const PENDING   = 0;
	public const COMPLETED = 1;
	public const CLIENT    = 4;

	public int $status          = self::PENDING;
	public int $root_segment_id = -1;
	public bool $parent_flushed  = false;
	public int $pending_tasks    = 0;
	public int $size             = 0;
	public ?string $digest       = null;

	/** @var list<Segment> */
	public array $completed_segments = array();

	/** @var array<int, Task> */
	public array $fallback_tasks = array();

	public readonly Hoistables $content;
	public readonly Hoistables $fallback;
	public readonly ?Preamble $content_preamble;
	public readonly ?Preamble $fallback_preamble;

	/** @param string|null $default_digest For errors without a digest. React does not report those with an empty one. */
	public function __construct( bool $in_root, public readonly ?string $default_digest = null ) {
		$this->content           = new Hoistables();
		$this->fallback          = new Hoistables();
		$this->content_preamble  = $in_root ? new Preamble() : null;
		$this->fallback_preamble = $in_root ? new Preamble() : null;
	}

	/** Returns whether it is worth it to send the content later, and the fallback first. */
	public function can_outline(): bool {
		return ! $this->content_preamble && ( $this->size > 500 || $this->content->stylesheets || $this->content->has_images );
	}
}
