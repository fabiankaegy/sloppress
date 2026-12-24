<?php
use WordPress\React\JS\Interop;
use function WordPress\React\h;

return Interop::toJs(
	array(
		'Counter' => static fn ( $props ) => isset( $props['html'] )
			? array_map( static fn ( $html ) => h( 'div', array( 'dangerouslySetInnerHTML' => array( '__html' => $html ) ) ), $props['html'] )
			: h( 'button', array(), "{$props['count']} times" ),
	)
);
