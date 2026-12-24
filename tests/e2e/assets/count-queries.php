<?php
/**
 * Prints how many queries a screen needs, for the test of the budget. It asks with a header.
 *
 * @package WordPress
 */

if ( isset( $_SERVER['HTTP_X_E2E_COUNT_QUERIES'] ) ) {
	add_action( 'shutdown', static fn() => printf( '<!-- queries: %d -->', get_num_queries() ), PHP_INT_MIN );
}
