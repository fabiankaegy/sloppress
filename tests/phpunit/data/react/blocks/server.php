<?php
use WordPress\React\Api\{React, ReactServer};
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
			? h( $slow, array(), isset( $props['children'][0] ) ? $props['children'][0]->get( 'props' )->get( 'children' )->list[0] : h( $text ) )
			: h( 'div', array(), h( $slow, array(), h( $text ) ), h( 'p', array(), $props['children'] ), h( $text ) ),
		'list'    => static function ( $props ) use ( $text ) {
			if ( $props['fails'] ?? false ) {
				throw new Exception( 'Secret' );
			}
			return h( 'ul', array( 'title' => get_the_title() ), $props['children'] ?? null, isset( $props['text'] ) ? h( $text ) : null );
		},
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
		'broken'  => static fn () => throw new Exception( 'Secret' ),
		'outer'   => static fn ( $props ) => h( 'main', array(), $props['children'] ),
		'props'   => static function ( $props ) {
			$props['title'] = get_the_title();
			unset( $props['children'] );
			return h( 'pre', array(), wp_json_encode( $props ) );
		},
	)
);
