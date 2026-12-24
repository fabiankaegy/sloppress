<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `fetch()`. Requests run at the same time as other requests, while other components render. */
final class Fetch {
	public static function fetch( mixed $url = null, mixed $options = null ): Promise {
		$options = $options instanceof Obj ? $options : new Obj();
		$handle  = curl_init( Rt::str( $url ) );
		$headers = array();
		$lines   = array();
		$source  = $options->get( 'headers' );
		if ( $source instanceof Obj ) {
			foreach ( $source instanceof Arr || $source instanceof MapObj ? Rt::iterate( $source ) : ObjectApi::entries( null, $source )->list as $entry ) {
				$lines[] = str_replace( array( "\r", "\n" ), '', Rt::str( $entry->get( 0 ) ) . ': ' . Rt::str( $entry->get( 1 ) ) );
			}
		}
		curl_setopt_array(
			$handle,
			array(
				CURLOPT_PROTOCOLS_STR  => 'http,https',
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_FOLLOWLOCATION => 'manual' !== $options->get( 'redirect' ),
				CURLOPT_MAXREDIRS      => 20,
				CURLOPT_TIMEOUT        => 30,
				CURLOPT_ENCODING       => '',
				CURLOPT_HTTPHEADER     => $lines,
				CURLOPT_CUSTOMREQUEST  => strtoupper( Rt::str( $options->get( 'method' ) ?? 'GET' ) ),
				CURLOPT_HEADERFUNCTION => static function ( \CurlHandle $_, string $line ) use ( &$headers ): int {
					if ( str_starts_with( $line, 'HTTP/' ) ) {
						$headers = array();
					} elseif ( str_contains( $line, ':' ) ) {
						[ $name, $value ] = explode( ':', $line, 2 );
						$name             = strtolower( trim( $name ) );
						$headers[ $name ] = isset( $headers[ $name ] ) ? $headers[ $name ] . ', ' . trim( $value ) : trim( $value );
					}
					return strlen( $line );
				},
			)
		);
		$body = $options->get( 'body' );
		if ( null !== $body && Nil::Null !== $body ) {
			curl_setopt( $handle, CURLOPT_POSTFIELDS, Rt::str( $body ) );
		}
		return Loop::transfer( $handle )->then( static fn ( \CurlHandle $handle ): Obj => self::response( $handle, $headers ) );
	}

	private static function response( \CurlHandle $handle, array $headers ): Obj {
		$status = curl_getinfo( $handle, CURLINFO_RESPONSE_CODE );
		$body   = (string) curl_multi_getcontent( $handle );
		$text   = static fn (): string => mb_scrub( $body, 'UTF-8' );
		return new Obj(
			array(
				'ok'      => $status >= 200 && $status < 300,
				'status'  => $status,
				'url'     => curl_getinfo( $handle, CURLINFO_EFFECTIVE_URL ),
				'headers' => new Obj(
					array(
						'get' => new Func( static fn ( mixed $self, mixed $name = null ): string|Nil => $headers[ strtolower( Rt::str( $name ) ) ] ?? Nil::Null, 'get', 1 ),
						'has' => new Func( static fn ( mixed $self, mixed $name = null ): bool => isset( $headers[ strtolower( Rt::str( $name ) ) ] ), 'has', 1 ),
					)
				),
				'text'    => new Func( static fn (): Promise => Promise::of( $text() ), 'text' ),
				'json'    => new Func( static fn (): Promise => Promise::sync( static fn (): mixed => Json::parse( null, $text() ) ), 'json' ),
			)
		);
	}
}
