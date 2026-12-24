<?php
use WordPress\React\JS\Interop;
use function WordPress\React\h;

return Interop::toJs( array( 'Button' => static fn ( $props ) => h( 'button', $props['blockProps'] ?? array(), $props['children'] ) ) );
