<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function array_slice, implode, in_array, is_nan, is_string, preg_match, preg_replace, sprintf, str_replace, strlen, strtr;

/** The global functions, and the parts of the web platform that also make sense on a server. */
final class Web {
	private const URI_RESERVED = array(
		'%3B' => ';',
		'%2F' => '/',
		'%3F' => '?',
		'%3A' => ':',
		'%40' => '@',
		'%26' => '&',
		'%3D' => '=',
		'%2B' => '+',
		'%24' => '$',
		'%2C' => ',',
		'%23' => '#',
	);
	private const URI_UNESCAPED = array(
		'%21' => '!',
		'%27' => "'",
		'%28' => '(',
		'%29' => ')',
		'%2A' => '*',
	);

	public static function encodeComponent( string $value ): string {
		if ( ! mb_check_encoding( $value, 'UTF-8' ) ) {
			Rt::fail( 'URIError', 'URI malformed' );
		}
		return strtr( rawurlencode( $value ), self::URI_UNESCAPED );
	}

	private static function decode( string $value, string $keep = '' ): string {
		if ( preg_match( '/%(?![\da-f]{2})/i', $value ) ) {
			Rt::fail( 'URIError', 'URI malformed' );
		}
		if ( '' !== $keep ) {
			$value = preg_replace( "/%(?=$keep)/i", '%25', $value );
		}
		$value = rawurldecode( $value );
		return mb_check_encoding( $value, 'UTF-8' ) ? $value : Rt::fail( 'URIError', 'URI malformed' );
	}

	/** @var array<string, class-string<Builtin>> */
	private const CLASSES = array(
		'AbortController' => Web\AbortControllerProto::class,
		'AbortSignal'     => Web\AbortSignalProto::class,
		'Blob'            => BlobProto::class,
		'CustomEvent'     => Web\CustomEventProto::class,
		'DOMException'    => Web\DomExceptionProto::class,
		'Event'           => Web\EventProto::class,
		'EventTarget'     => Web\EventTargetProto::class,
		'File'            => FileProto::class,
		'FormData'        => FormDataProto::class,
		'Headers'         => Web\HeadersProto::class,
		'MessageChannel'  => Web\MessageChannelProto::class,
		'MessageEvent'    => Web\MessageEventProto::class,
		'MessagePort'     => Web\MessagePortProto::class,
		'Request'         => Web\RequestProto::class,
		'Response'        => Web\ResponseProto::class,
		'TextDecoder'     => TextDecoderProto::class,
		'TextEncoder'     => TextEncoderProto::class,
		'URL'             => Web\UrlProto::class,
		'URLSearchParams' => Web\SearchParamsProto::class,
	);

	private const NAMES = array( 'atob', 'btoa', 'clearInterval', 'clearTimeout', 'console', 'crypto', 'decodeURI', 'decodeURIComponent', 'encodeURI', 'encodeURIComponent', 'fetch', 'isFinite', 'isNaN', 'parseFloat', 'parseInt', 'performance', 'queueMicrotask', 'reportError', 'setInterval', 'setTimeout', 'structuredClone' );

	/** @return class-string<Builtin>|null */
	public static function classOf( string $name ): ?string {
		return self::CLASSES[ $name ] ?? null;
	}

	public static function has( string $name ): bool {
		return isset( self::CLASSES[ $name ] ) || in_array( $name, self::NAMES, true ) || in_array( $name, Web\Streams::NAMES, true );
	}

	/** @return list<string> */
	public static function names(): array {
		return array( ...array_keys( self::CLASSES ), ...self::NAMES, ...Web\Streams::NAMES );
	}

	public static function create( string $name ): mixed {
		$function = static fn ( \Closure $call, int $length = 1 ): Func => new Func( static fn ( mixed $self, mixed ...$arguments ): mixed => $call( ...$arguments ), $name, $length, is_arrow: true );

		return match ( $name ) {
			'parseInt' => new Func( NumberProto::parseInt( ... ), $name, 2, is_arrow: true ),
			'parseFloat' => new Func( NumberProto::parseFloat( ... ), $name, 1, is_arrow: true ),
			'isNaN' => $function( static fn ( mixed $value = null ): bool => is_nan( (float) Rt::num( $value ) ) ),
			'isFinite' => $function( static fn ( mixed $value = null ): bool => is_finite( (float) Rt::num( $value ) ) ),
			'encodeURIComponent' => $function( static fn ( mixed $value = null ): string => self::encodeComponent( Rt::str( $value ) ) ),
			'encodeURI' => $function( static fn ( mixed $value = null ): string => strtr( self::encodeComponent( Rt::str( $value ) ), self::URI_RESERVED ) ),
			'decodeURIComponent' => $function( static fn ( mixed $value = null ): string => self::decode( Rt::str( $value ) ) ),
			'decodeURI' => $function( static fn ( mixed $value = null ): string => self::decode( Rt::str( $value ), '3B|2F|3F|3A|40|26|3D|2B|24|2C|23' ) ),
			'queueMicrotask' => $function(
				static function ( mixed $callback = null ): void {
					Loop::enqueue( static fn () => Rt::call( $callback ) );
				}
			),
			'setTimeout', 'setInterval' => $function( static fn ( mixed $callback = null, mixed $delay = null, mixed ...$arguments ): int => Loop::timer( static fn () => Rt::call( $callback, null, ...$arguments ), (float) Rt::int( $delay ), 'setInterval' === $name ), 2 ),
			'clearTimeout', 'clearInterval' => $function( static fn ( mixed $timer = null ) => Loop::clear( Rt::int( $timer ) ) ),
			'btoa' => $function( self::btoa( ... ) ),
			'atob' => $function( self::atob( ... ) ),
			'structuredClone' => $function( static fn ( mixed $value = null, mixed $options = null ): mixed => Web\Copy::message( $value, Web\Copy::transfer( $options ) )[0] ),
			'console' => self::console(),
			'performance' => Web\Performance::create(),
			'crypto' => Web\Crypto::create(),
			'reportError' => $function( static fn ( mixed $error = null ) => self::report( Rt::throwable( $error ) ) ),
			'fetch' => $function( Web\Fetch::fetch( ... ) ),
			default => in_array( $name, Web\Streams::NAMES, true ) ? Web\Streams::get( $name ) : null,
		};
	}

	private static ?int $start = null;

	private static function btoa( mixed $value = null ): string {
		$text = Rt::str( $value );
		return preg_match( '/^[\x{0}-\x{FF}]*$/uD', $text ) ? base64_encode( mb_convert_encoding( $text, 'ISO-8859-1', 'UTF-8' ) ) : Rt::fail( 'InvalidCharacterError', 'Invalid character' );
	}

	private static function atob( mixed $value = null ): string {
		$text = str_replace( array( "\t", "\n", "\f", "\r", ' ' ), '', Rt::str( $value ) );
		$text = 0 === strlen( $text ) % 4 ? preg_replace( '/={1,2}$/D', '', $text ) : $text;
		if ( 1 === strlen( $text ) % 4 || preg_match( '~[^\w+/]|_~', $text ) ) {
			Rt::fail( 'InvalidCharacterError', 'The string to be decoded is not correctly encoded.' );
		}
		return mb_convert_encoding( base64_decode( $text ), 'UTF-8', 'ISO-8859-1' );
	}

	/** Returns the milliseconds since the first call. */
	public static function now(): float {
		return ( hrtime( true ) - ( self::$start ??= hrtime( true ) ) ) / 1e6;
	}

	/** When `now()` was 0. */
	public static function timeOrigin(): float {
		return microtime( true ) * 1000 - self::now();
	}

	/** Logs an error that no code can catch. */
	public static function report( \Throwable $error ): void {
		$value = Rt::caught( $error );
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- That is what browsers do.
		error_log( 'Uncaught ' . self::inspect( $value ) );
	}

	private static function console(): Obj {
		$console = new Obj();
		$log     = static function ( string $method, array $values ): void {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- That is what this is for.
			error_log( "[$method] " . implode( ' ', array_map( self::inspect( ... ), $values ) ) );
		};
		$counts  = array();
		$timers  = array();
		$label   = static fn ( array $values ): string => Rt::str( $values[0] ?? 'default' );
		$methods = array_fill_keys( array( 'log', 'info', 'debug', 'warn', 'error', 'trace', 'dir', 'dirxml', 'table', 'group', 'groupCollapsed' ), $log ) + array(
			'groupEnd'   => static fn () => null,
			'timeStamp'  => static fn () => null,
			'assert'     => static function ( string $method, array $values ) use ( $log ): void {
				if ( ! Rt::truthy( $values[0] ?? null ) ) {
					$log( 'error', array( 'Assertion failed', ...array_slice( $values, 1 ) ) );
				}
			},
			'count'      => static function ( string $method, array $values ) use ( $log, $label, &$counts ): void {
				$name            = $label( $values );
				$counts[ $name ] = ( $counts[ $name ] ?? 0 ) + 1;
				$log( $method, array( "$name: $counts[$name]" ) );
			},
			'countReset' => static function ( string $method, array $values ) use ( $label, &$counts ): void {
				unset( $counts[ $label( $values ) ] );
			},
			'time'       => static function ( string $method, array $values ) use ( $label, &$timers ): void {
				$timers[ $label( $values ) ] ??= self::now();
			},
		);

		$methods['timeLog'] = static function ( string $method, array $values ) use ( $log, $label, &$timers ): void {
			$name = $label( $values );
			if ( isset( $timers[ $name ] ) ) {
				$log( $method, array( sprintf( '%s: %.3f ms', $name, self::now() - $timers[ $name ] ), ...array_slice( $values, 1 ) ) );
			}
		};
		$methods['timeEnd'] = static function ( string $method, array $values ) use ( $label, &$methods, &$timers ): void {
			$methods['timeLog']( $method, $values );
			unset( $timers[ $label( $values ) ] );
		};
		foreach ( $methods as $name => $method ) {
			$console->props[ $name ] = new Func( static fn ( mixed $self, mixed ...$values ) => $method( $name, $values ), $name );
		}
		return $console;
	}

	private static function inspect( mixed $value ): string {
		if ( is_string( $value ) ) {
			return $value;
		}
		if ( $value instanceof Err ) {
			return Rt::str( $value );
		}
		try {
			return Json::stringify( null, $value ) ?? Rt::describe( $value );
		} catch ( JsThrow ) {
			return Rt::describe( $value );
		}
	}
}
