<?php

declare( strict_types = 1 );

namespace WordPress\React\Server;

use WordPress\React\Context;

/** The value of a context, and those around it. Tasks switch between them. */
final class Snapshot {
	/** The one whose values the contexts have now. */
	public static ?self $active = null;

	private readonly int $depth;
	private readonly mixed $parent_value;

	private function __construct( private readonly ?self $parent, private readonly Context $context, private readonly mixed $value ) {
		$this->depth        = $parent ? $parent->depth + 1 : 0;
		$this->parent_value = $context->value;
	}

	public static function push( Context $context, mixed $value ): self {
		self::$active   = new self( self::$active, $context, $value );
		$context->value = $value;
		return self::$active;
	}

	public static function pop(): ?self {
		$snapshot                  = self::$active;
		$snapshot->context->value = $snapshot->parent_value;
		return self::$active = $snapshot->parent;
	}

	public static function switch( ?self $next ): void {
		if ( self::$active === $next ) {
			return;
		}
		$enter = array();
		for ( $node = $next; $node && ( ! self::$active || $node->depth > self::$active->depth ); $node = $node->parent ) {
			$enter[] = $node;
		}
		while ( self::$active !== $node ) {
			if ( $node && self::$active->depth === $node->depth ) {
				$enter[] = $node;
				$node    = $node->parent;
			}
			self::pop();
		}
		foreach ( array_reverse( $enter ) as $node ) {
			$node->context->value = $node->value;
		}
		self::$active = $next;
	}
}
