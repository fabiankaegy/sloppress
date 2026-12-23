<?php
use WordPress\React\JS\Interop;
use function WordPress\React\{client, h};

return Interop::toJs(
	array(
		'client'  => client( 'test/blocks/client', 'Button' ),
		// Renders the same HTML as the block of WordPress.
		'details' => static fn ( $props ) => h( 'details', $props['blockProps'] + ( $props['attributes']['showContent'] ? array( 'open' => true ) : array() ), h( 'summary', array( 'dangerouslySetInnerHTML' => array( '__html' => $props['attributes']['summary'] ) ) ), $props['children'] ),
		'outer'   => static fn ( $props ) => h( 'main', array(), $props['children'] ),
		'props'   => static function ( $props ) {
			$props['title'] = get_the_title();
			unset( $props['children'] );
			return h( 'pre', array(), wp_json_encode( $props ) );
		},
	)
);
