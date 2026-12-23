<?php
/**
 * Behavior specific to this fork.
 *
 * @package WordPress
 */

/**
 * Answers the core update check without contacting WordPress.org.
 *
 * WordPress.org would offer the official release as an update, which would
 * replace the fork.
 *
 * @param false|array|WP_Error $response    A preemptive return value of an HTTP request.
 * @param array                $parsed_args HTTP request arguments.
 * @param string               $url         The request URL.
 * @return false|array|WP_Error The response without updates, or the given value for other requests.
 */
function slopfork_block_core_updates( $response, $parsed_args, $url ) {
	if ( ! preg_match( '#^https?://api\.wordpress\.org/core/version-check/#', $url ) ) {
		return $response;
	}

	return array(
		'headers'  => array(),
		'body'     => '{"offers":[],"translations":[]}',
		'response' => array(
			'code'    => 200,
			'message' => 'OK',
		),
		'cookies'  => array(),
		'filename' => null,
	);
}
add_filter( 'pre_http_request', 'slopfork_block_core_updates', 10, 3 );
