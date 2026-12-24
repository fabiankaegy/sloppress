<?php
use WordPress\React\Api\{React, ReactServer};
use WordPress\React\Flight\ServerReference;
use WordPress\React\JS\{Func, Interop, Promise};
use function WordPress\React\{client, h};

// Like a primitive, this only knows its block from what is around it.
$text = static fn () => h( 'b', array(), ReactServer::attributes()->get( 'text' ) );
$slow = static function ( $props ) {
	React::$dispatcher->use( Promise::async( static fn () => Promise::await( null ) ) );
	return $props['children'];
};

return Interop::toJs(
	array(
		'client'  => client( 'test/blocks/client', 'Button' ),
		// Renders the same HTML as the block of WordPress.
		'details' => static fn ( $props ) => h( 'details', $props['blockProps'] + ( $props['attributes']['showContent'] ? array( 'open' => true ) : array() ), h( 'summary', array( 'dangerouslySetInnerHTML' => array( '__html' => $props['attributes']['summary'] ) ) ), $props['children'] ),
		'text'    => static fn ( $props ) => isset( $props['attributes']['isSlow'] )
			? h( $slow, array(), isset( $props['children'][0] ) ? $props['children'] : h( $text ) )
			: h( 'div', array(), h( $slow, array(), h( $text ) ), h( 'p', array(), $props['children'] ), h( $text ) ),
		'list'    => static function ( $props ) use ( $text ) {
			if ( $props['fails'] ?? false ) {
				throw new Exception( 'Secret' );
			}
			return h( 'ul', array( 'title' => get_the_title() ), $props['children'] ?? null, isset( $props['text'] ) ? h( $text ) : null );
		},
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
		// What `Query`, `DateTime` and `Icon` do.
		'query'   => static fn ( $props ) => ReactServer::forPosts(
			null,
			$props['attributes']['query'],
			new Func(
				static fn ( $self, $post, $blocks ) => h(
					'li',
					array( 'title' => $post->get( 'title' ) ),
					h( 'time', array(), ReactServer::formatDate( null, $post->get( 'date' ), $props['attributes']['format'] ?? null ) ),
					h( 'i', array( 'dangerouslySetInnerHTML' => array( '__html' => ReactServer::icon( null, $props['attributes']['icon'] ?? null ) ) ) ),
					$blocks
				)
			)
		),
		// What `Query` and `Pagination` do.
		'pages'   => static function ( $props ) {
			$query = $props['attributes']['query'];
			$pages = ReactServer::getPages( null, $query, $props['attributes']['clientNavigation'] ?? null );
			$link  = static fn ( $name ) => h( 'a', (array) Interop::toPhp( $pages->get( $name )->get( 'link' ) ), $pages->get( $name )->get( 'text' ) );
			return h(
				'div',
				array(),
				h( 'ul', array(), ReactServer::forPosts( null, $query, new Func( static fn ( $self, $post ) => h( 'li', array(), $post->get( 'title' ) ) ) ) ),
				$props['children'],
				h( 'nav', array( 'title' => $pages->get( 'total' ), 'data-wp-router-region' => $pages->get( 'region' ) ), $link( 'previous' ), h( 'b', array( 'dangerouslySetInnerHTML' => array( '__html' => ( $pages->get( 'numbers' )->call )( null, 1 ) ) ) ), $link( 'next' ) ),
			);
		},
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
