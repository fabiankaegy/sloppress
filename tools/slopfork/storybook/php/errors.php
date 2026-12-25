<?php
/**
 * Shows errors that stop PHP, such as a missing function in a pattern, so that a person can read them.
 *
 * WordPress would only say that there has been a critical error.
 */

namespace WP_Storybook;

/** Prints a message, the place, and the lines of the code around it. */
function show_fatal_error( string $message, string $file, int $line, string $root ): void {
	while ( ob_get_level() ) {
		ob_end_clean();
	}
	if ( ! headers_sent() ) {
		http_response_code( 500 );
		header( 'Content-Type: text/html; charset=utf-8' );
	}
	// The message has the way to the error, which is mostly inside of WordPress.
	$message = preg_replace( array( '/^Uncaught (Error: )?/', '/ in \S+:\d+\nStack trace:.*$/s' ), '', $message );
	$place   = str_starts_with( $file, "$root/" ) ? substr( $file, strlen( $root ) + 1 ) : $file;
	$code    = array();
	foreach ( is_readable( $file ) ? array_slice( file( $file ), max( 0, $line - 3 ), 5, true ) : array() as $index => $text ) {
		$code[] = sprintf( '%s %4d | %s', $index + 1 === $line ? '>' : ' ', $index + 1, rtrim( $text ) );
	}
	echo '<!DOCTYPE html><meta charset="utf-8"><pre id="story-error" style="margin:0;padding:24px;white-space:pre-wrap;font:14px/1.6 ui-monospace,monospace;color:#8a2424">' . htmlspecialchars( "$message\n\n$place:$line\n\n" . implode( "\n", $code ) ) . '</pre>';
}

/** Starts to watch. This has to be before WordPress, because its files can have the error. */
function watch_errors( string $root ): void {
	// WordPress has a handler of its own, which would come first.
	define( 'WP_SANDBOX_SCRAPING', true );
	register_shutdown_function(
		static function () use ( $root ): void {
			$error = error_get_last();
			if ( $error && ( $error['type'] & ( E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR ) ) ) {
				show_fatal_error( $error['message'], $error['file'], $error['line'], $root );
			}
		}
	);
}
