<?php
/**
 * Plugin Name: Slow decisions
 *
 * Waits right before a decision about a suggestion is saved, so that two of them always overlap.
 */
add_filter(
	'query',
	static function ( $query ) {
		if ( str_starts_with( $query, 'UPDATE' ) && preg_match( '/SET `post_content_filtered` = .*"state/s', stripslashes( $query ) ) ) {
			usleep( 40000 );
		}
		return $query;
	}
);
