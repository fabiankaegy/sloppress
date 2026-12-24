<?php
use WordPress\React\Flight\ServerReference;
use WordPress\React\JS\{Func, Interop};
use function WordPress\React\{client, h};

return Interop::toJs(
	array(
		'client'  => client( 'test/blocks/client', 'Button' ),
		// Renders the same HTML as the block of WordPress.
		'details' => static fn ( $props ) => h( 'details', $props['blockProps'] + ( $props['attributes']['showContent'] ? array( 'open' => true ) : array() ), h( 'summary', array( 'dangerouslySetInnerHTML' => array( '__html' => $props['attributes']['summary'] ) ) ), $props['children'] ),
		// Has everything that HTML cannot have.
		'card'    => static function ( $props ) {
			$button = client( 'test/blocks/client', 'Button' );
			$item   = static fn ( $name ) => h( 'li', array( 'key' => $name ), $name, h( $button, array( 'blockProps' => array(), 'data' => array( 1 ) ), $name ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			return h(
				'section',
				$props['blockProps'],
				h( 'h2', array(), 'Hello ', 'World' ),
				h( 'form', array( 'action' => ServerReference::register( 'test/blocks/actions#save', new Func( static fn () => null ) )->bind( array( 7 ) ) ), h( 'input', array( 'name' => 'text', 'defaultValue' => 'a' ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				h( 'table', array(), h( 'tbody', array(), h( $button, array( 'blockProps' => array( 'id' => 'row' ) ), h( 'tr', array(), h( 'td', array(), 'Cell' ) ) ) ) ),
				h( 'ul', array(), array( $item( 'a' ), $item( 'b' ) ) ),
				h( $button, array( 'blockProps' => array( 'className' => 'main', 'style' => array( 'marginTop' => 5 ), 'onlyReact' => true ) ), $props['children'] ) // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			);
		},
		// Has something for `<head>`, and elements that are different in an SVG.
		'head'    => static fn () => h( 'p', array(), h( 'style', array( 'href' => 'test', 'precedence' => 'low' ), 'p{color:red}' ), h( 'svg', array(), h( 'title', array(), 'Picture' ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		'outer'   => static fn ( $props ) => h( 'main', array(), $props['children'] ),
		'props'   => static function ( $props ) {
			$props['title'] = get_the_title();
			unset( $props['children'] );
			return h( 'pre', array(), wp_json_encode( $props ) );
		},
		// Goes around other blocks.
		'frame'   => static fn ( $props ) => h( 'figure', array( 'title' => $props['name'] . ' ' . wp_json_encode( $props['attributes'] ) ), $props['children'] ),
		'broken'  => static fn () => throw new Exception( 'Broken' ),
		'nested'  => static fn () => h( 'div', array(), h( static fn () => throw new Exception( 'Inside' ) ) ),
		'window'  => client( 'test/blocks/client', 'Window' ),
		'shadow'  => static fn ( $props ) => h( 'aside', array(), $props['children'] ),
	)
);
