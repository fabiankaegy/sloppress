<?php
use WordPress\React\JS\Interop;
use function WordPress\React\{client, h};

return Interop::toJs(
	array(
		'default' => static function ( $props ) {
			$content = h( 'p', array(), $props['text'] );
			if ( isset( $props['count'] ) ) {
				$content = array( $content, h( client( 'test/app/counter', 'Counter' ), array_intersect_key( $props, array( 'count' => 1, 'html' => 1 ) ) ) );
			}
			return isset( $props['page'] ) ? h( 'html', array(), h( 'body', array(), $content ) ) : h( 'section', array(), $content );
		},
	)
);
