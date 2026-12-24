<?php

declare( strict_types = 1 );

namespace WordPress\React\Server;

use WordPress\React\JS\Nil;

/** Where in the document something is. */
final class FormatContext {
	// What can be there.
	public const ROOT      = 0;
	public const HTML_ROOT = 1;
	public const HTML      = 2;
	public const HEAD      = 3;
	public const SVG       = 4;
	public const MATHML    = 5;
	public const TABLE     = 6;
	public const TBODY     = 7;
	public const TR        = 8;
	public const COLGROUP  = 9;

	// What it is in.
	public const NOSCRIPT         = 1;
	public const PICTURE          = 2;
	public const FALLBACK         = 4;
	public const EXIT             = 8;
	public const ENTER            = 16;
	public const UPDATE           = 32;
	public const APPEARING        = 64;
	private const DIRECT_CHILDREN = self::EXIT | self::ENTER;

	/** @var array<string, int> The mode in tags that always have the same. */
	private const MODES = array(
		'noscript'      => self::HTML,
		'svg'           => self::SVG,
		'picture'       => self::HTML,
		'math'          => self::MATHML,
		'foreignObject' => self::HTML,
		'table'         => self::TABLE,
		'thead'         => self::TBODY,
		'tbody'         => self::TBODY,
		'tfoot'         => self::TBODY,
		'colgroup'      => self::COLGROUP,
		'tr'            => self::TR,
	);

	public function __construct(
		public readonly int $mode,
		public readonly mixed $selected = null,
		public readonly int $scope = 0,
		public readonly ?ViewTransition $transition = null,
	) {}

	/** Returns the context for the children of an element. */
	public function child( string $tag, array $props ): self {
		$scope = $this->scope & ~self::DIRECT_CHILDREN;
		if ( isset( self::MODES[ $tag ] ) ) {
			return new self( self::MODES[ $tag ], null, $scope | ( 'noscript' === $tag ? self::NOSCRIPT : ( 'picture' === $tag ? self::PICTURE : 0 ) ) );
		}
		if ( 'select' === $tag ) {
			$value = $props['value'] ?? null;
			$value = null === $value || Nil::Null === $value ? $props['defaultValue'] ?? null : $value;
			return new self( self::HTML, Nil::Null === $value ? null : $value, $scope );
		}
		if ( 'head' === $tag && $this->mode < self::HTML ) {
			return new self( self::HEAD, null, $scope );
		}
		if ( 'html' === $tag && self::ROOT === $this->mode ) {
			return new self( self::HTML_ROOT, null, $scope );
		}
		if ( $this->mode >= self::TABLE || $this->mode < self::HTML ) {
			return new self( self::HTML, null, $scope );
		}
		return $this->transition || $scope !== $this->scope ? new self( $this->mode, $this->selected, $scope ) : $this;
	}

	public function fallback( Request $request ): self {
		if ( $this->scope & self::UPDATE ) {
			$request->instructions |= Request::NEED_VIEW_TRANSITIONS;
		}
		return new self( $this->mode, $this->selected, $this->scope | self::FALLBACK | self::EXIT, $this->transition?->suspense() );
	}

	public function content(): self {
		$transition = $this->transition?->suspense();
		return new self(
			$this->mode,
			$this->selected,
			$this->scope | self::ENTER | ( $transition && 'none' !== $transition->share ? self::APPEARING : 0 ),
			$transition
		);
	}
}
