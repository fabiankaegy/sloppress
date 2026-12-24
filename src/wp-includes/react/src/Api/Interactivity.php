<?php

declare( strict_types = 1 );

namespace WordPress\React\Api;

use WordPress\React\Element;
use WordPress\React\Flight\ClientReference;
use WordPress\React\JS\{Obj, Rt, Sym};

/**
 * Client components around HTML with directives of the Interactivity API. `Html` adds them.
 *
 * In the browser, they are in `tools/slopfork/react/interactivity.js`, and tell the Interactivity API
 * when React adds, changes and removes such HTML. Here, they only render it.
 */
final class Interactivity {
	public const MODULE = '@wordpress/react-server/blocks';

	public const METHODS = array(
		'Boundary'    => 1,
		'Interactive' => 1,
		'Slot'        => 1,
	);

	public static function constants(): array {
		return array();
	}

	/** Creates the element for one with directives. */
	public static function wrap( Element $element, string $version ): Element {
		$props = $element->props;
		unset( $props['children'] );
		return new Element(
			new ClientReference( self::MODULE, 'Interactive' ),
			array(
				'tag'      => $element->type,
				'props'    => new Obj( $props ),
				'version'  => $version,
				'children' => $element->props['children'] ?? null,
			),
			$element->key
		);
	}

	/** Marks a component in an element with directives, whose HTML only React changes. */
	public static function wrap_component( Element $element ): Element {
		return new Element( new ClientReference( self::MODULE, 'Slot' ), array( 'children' => $element ), $element->key );
	}

	/**
	 * Separates a block from the component around it, so that an error in the browser only stops this block.
	 *
	 * @param string $name Unique on the page.
	 */
	public static function wrap_block( mixed $node, string $name ): Element {
		return new Element(
			new ClientReference( self::MODULE, 'Boundary' ),
			array(
				'name'     => $name,
				'children' => $node,
			)
		);
	}

	public static function Boundary( mixed $self, mixed $props = null ): Element { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName -- This is the name of a component.
		return new Element(
			Sym::for( 'wp.marked' ),
			array(
				'mark'     => 'react-block:' . Rt::get( $props, 'name' ),
				'children' => new Element(
					Sym::for( 'react.suspense' ),
					array(
						'children' => Rt::get( $props, 'children' ),
						'wpDigest' => '', // The browser renders the block then, which is not a problem to report there.
					)
				),
			)
		);
	}

	public static function Interactive( mixed $self, mixed $props = null ): Element { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName -- This is the name of a component.
		$children = Rt::get( $props, 'children' );
		return new Element( Rt::get( $props, 'tag' ), Rt::get( $props, 'props' )->props + ( null === $children ? array() : array( 'children' => $children ) ) );
	}

	public static function Slot( mixed $self, mixed $props = null ): mixed { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName -- This is the name of a component.
		return Rt::get( $props, 'children' );
	}
}
