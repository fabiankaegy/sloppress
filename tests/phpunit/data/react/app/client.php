<?php
use WordPress\React\JS\Interop;
use function WordPress\React\h;

return Interop::toJs( array( 'Counter' => static fn ( $props ) => h( 'button', array(), "{$props['count']} times" ) ) );
