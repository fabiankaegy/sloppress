<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function max, min;

/**
 * Runs promise callbacks, timers and transfers.
 *
 * Nothing runs in parallel. But while one component waits for a response, others can continue, and
 * all requests are in flight at the same time.
 */
final class Loop {
	/** @var array<int, \Closure> */
	private static array $jobs = array();

	private static int $next_job = 0;

	/** @var list<\Closure> */
	private static array $immediates = array();

	/** @var array<int, array{0: float, 1: \Closure, 2: ?float}> */
	private static array $timers = array();

	private static int $next_timer = 0;

	private static ?\CurlMultiHandle $curl = null;

	/** @var array<int, array{0: \CurlHandle, 1: Promise}> */
	private static array $transfers = array();

	/** Runs a function after the current code, before anything that waits for time to pass. */
	public static function enqueue( \Closure $job ): void {
		self::$jobs[] = $job;
	}

	/** Runs a function after everything from `enqueue()`. */
	public static function immediate( \Closure $callback ): void {
		self::$immediates[] = $callback;
	}

	/** Runs what `enqueue()` added. One of the functions can call this, to wait for the others. */
	public static function drain(): void {
		while ( isset( self::$jobs[ self::$next_job ] ) ) {
			$job = self::$jobs[ self::$next_job ];
			unset( self::$jobs[ self::$next_job++ ] );
			$job();
		}
		self::$jobs     = array();
		self::$next_job = 0;
	}

	public static function timer( \Closure $callback, float $delay, bool $repeat = false ): int {
		$delay                              = max( 0.0, $delay ) / 1000;
		self::$timers[ ++self::$next_timer ] = array( microtime( true ) + $delay, $callback, $repeat ? $delay : null );
		return self::$next_timer;
	}

	public static function clear( int $timer ): void {
		unset( self::$timers[ $timer ] );
	}

	/** Starts a request, and returns a promise for the handle when it is complete. */
	public static function transfer( \CurlHandle $handle ): Promise {
		self::$curl ??= curl_multi_init();
		$promise      = new Promise();
		curl_multi_add_handle( self::$curl, $handle );
		curl_multi_exec( self::$curl, $running );
		self::$transfers[ spl_object_id( $handle ) ] = array( $handle, $promise );
		return $promise;
	}

	/** Ends a request. Its promise never settles. */
	public static function cancel( \CurlHandle $handle ): void {
		if ( isset( self::$transfers[ spl_object_id( $handle ) ] ) ) {
			unset( self::$transfers[ spl_object_id( $handle ) ] );
			curl_multi_remove_handle( self::$curl, $handle );
		}
	}

	/**
	 * Runs until the condition is true or there is nothing left to do.
	 *
	 * @return bool Whether the condition is true.
	 */
	public static function run( ?\Closure $until = null, float $deadline = INF ): bool {
		while ( true ) {
			self::drain();
			if ( $until && $until() ) {
				return true;
			}
			if ( self::$immediates ) {
				( array_shift( self::$immediates ) )();
				continue;
			}
			if ( ! self::$timers && ! self::$transfers || microtime( true ) >= $deadline ) {
				return ! $until;
			}

			$next = self::$timers ? min( array_column( self::$timers, 0 ) ) : INF;
			$wait = max( 0.0, min( $next - microtime( true ), $deadline - microtime( true ), 1.0 ) );
			if ( self::$transfers ) {
				self::poll( $wait );
			} elseif ( $wait > 0 ) {
				usleep( (int) ceil( $wait * 1e6 ) );
			}
			self::run_timers( microtime( true ) );
		}
	}

	/** Runs all timers that are due, the oldest first. */
	private static function run_timers( float $now ): void {
		$due = array_filter( self::$timers, static fn ( array $timer ): bool => $timer[0] <= $now );
		uasort( $due, static fn ( array $a, array $b ): int => $a[0] <=> $b[0] );
		foreach ( $due as $id => [ , $callback, $repeat ] ) {
			if ( ! isset( self::$timers[ $id ] ) ) {
				continue;
			}
			if ( null === $repeat ) {
				unset( self::$timers[ $id ] );
			} else {
				self::$timers[ $id ][0] = microtime( true ) + $repeat;
			}
			$callback();
			self::drain();
		}
	}

	private static function poll( float $wait ): void {
		curl_multi_exec( self::$curl, $running );
		if ( $running && $wait > 0 ) {
			curl_multi_select( self::$curl, $wait );
			curl_multi_exec( self::$curl, $running );
		}
		while ( $message = curl_multi_info_read( self::$curl ) ) {
			$handle               = $message['handle'];
			[ , $promise ]        = self::$transfers[ spl_object_id( $handle ) ];
			unset( self::$transfers[ spl_object_id( $handle ) ] );
			if ( CURLE_OK === $message['result'] ) {
				$promise->resolve( $handle );
			} else {
				$promise->reject( Err::create( 'TypeError', 'fetch failed: ' . curl_error( $handle ) ) );
			}
			curl_multi_remove_handle( self::$curl, $handle );
		}
	}

	/** Forgets everything, for tests and for servers that handle several requests in one process. */
	public static function reset(): void {
		foreach ( self::$transfers as [ $handle ] ) {
			curl_multi_remove_handle( self::$curl, $handle );
		}
		self::$jobs       = array();
		self::$next_job   = 0;
		self::$immediates = array();
		self::$timers     = array();
		self::$transfers  = array();
	}
}
