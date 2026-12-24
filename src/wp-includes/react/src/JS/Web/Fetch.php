<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\Api\Http;
use WordPress\React\JS\{Err, Loop, Obj, Promise, Rt};

use function explode, in_array, is_string, preg_match, str_starts_with, strlen, strtr, substr, trim;

/** `fetch()`. Requests run at the same time as other requests, while other components render. */
final class Fetch {
	public const REDIRECTS = array( 301, 302, 303, 307, 308 );

	private const MAX_REDIRECTS = 20;

	/** What only the server that the request was for may see. */
	private const PRIVATE = array( 'authorization', 'cookie', 'host', 'proxy-authorization' );

	private ?\CurlHandle $handle = null;
	private ?Incoming $incoming  = null;
	private Address $address;
	private string $method;
	private ?string $body  = null;
	private int $redirects = 0;

	/** What the filters of WordPress made of the options. */
	private ?array $args = null;

	/** @var list<array{0: string, 1: string}> */
	private array $headers;

	private function __construct( private readonly Request $request, private readonly Promise $promise ) {
		$this->address = $request->address;
		$this->method  = $request->method;
		$this->headers = $request->headers->entries;
	}

	/** Returns what relative URLs belong to. */
	public static function base(): ?Address {
		return self::$base ? Address::parse( self::$base ) : ( Http::isActive() ? Address::parse( Http::base() ) : null );
	}

	/** The URL that relative URLs belong to, if it is not the site. */
	public static ?string $base = null;

	public static function fetch( mixed $input = null, mixed $options = null ): Promise {
		return Promise::sync(
			static function () use ( $input, $options ): Promise|Response {
				$request = RequestProto::create( $input, $options instanceof Obj ? $options : Obj::bare() );
				if ( $request->signal->is_aborted ) {
					throw Rt::throwable( $request->signal->reason );
				}
				if ( 'data' === $request->address->scheme ) {
					return self::data( $request );
				}
				if ( ! in_array( $request->address->scheme, array( 'http', 'https' ), true ) ) {
					Rt::fail( 'TypeError', "fetch failed: The protocol '{$request->address->scheme}' is not supported" );
				}
				$promise = new Promise();
				$self    = new self( $request, $promise );
				$clear   = $request->signal->whenAborted( $self->abort( ... ) );
				$promise->subscribe( static fn () => null, $clear );
				if ( ! $request->body ) {
					$self->start();
				} else {
					$request->body->read()->subscribe(
						static function ( string $body ) use ( $self ): void {
							$self->body = $body;
							$self->start();
						},
						$promise->reject( ... )
					);
				}
				return $promise;
			}
		);
	}

	/** Returns the content of a URL such as `data:text/plain,Hello`. */
	private static function data( Request $request ): Response {
		$parts = explode( ',', substr( $request->address->href( false ), 5 ), 2 );
		$bytes = isset( $parts[1] ) ? rawurldecode( $parts[1] ) : null;
		$type  = trim( $parts[0] );
		if ( null !== $bytes && preg_match( '/;\x20*base64$/iD', $type, $match ) ) {
			$type  = substr( $type, 0, -strlen( $match[0] ) );
			$bytes = base64_decode( $bytes, true );
		}
		if ( ! is_string( $bytes ) ) {
			Rt::fail( 'TypeError', 'fetch failed: The URL is not valid' );
		}
		$response                    = new Response( 200, 'OK' );
		$response->type              = 'basic';
		$response->url               = $request->address->href( false );
		$response->headers->entries  = array( array( 'content-type', (string) ( Mime::parse( str_starts_with( $type, ';' ) ? "text/plain$type" : $type ) ?? 'text/plain;charset=US-ASCII' ) ) );
		$response->headers->is_fixed = true;
		$response->body              = new Body( 'HEAD' === $request->method ? '' : $bytes );
		return $response;
	}

	private function abort( mixed $reason ): void {
		$this->stop();
		$this->promise->reject( $reason );
		$this->incoming?->fail( $reason );
	}

	/** Ends the transfer, for example because nothing needs the rest. */
	private function stop(): void {
		if ( $this->handle ) {
			Loop::cancel( $this->handle );
			$this->handle = null;
		}
	}

	private function fail( string $message ): void {
		$this->promise->reject( Err::create( 'TypeError', "fetch failed: $message" ) );
	}

	/** Sends the request, or the next one after a redirect. */
	private function start(): void {
		$sent = array(
			'url'     => $this->address->href( false ),
			'method'  => $this->method,
			'headers' => $this->headers,
			'body'    => $this->body,
			'options' => array(),
		);
		if ( Http::isActive() ) {
			$sent = Http::prepare( $sent, $this->args );
			if ( isset( $sent['error'] ) ) {
				$this->fail( $sent['error'] );
				return;
			}
			if ( isset( $sent['response'] ) ) {
				$this->incoming = new Incoming();
				$this->receive( ...$sent['response'] );
				$this->incoming->push( $sent['content'] );
				$this->incoming->end();
				return;
			}
			// A redirect continues with what the filters changed.
			[ 'args' => $this->args, 'method' => $this->method, 'headers' => $this->headers, 'body' => $this->body ] = $sent;
		}
		if ( ! function_exists( 'curl_multi_init' ) ) {
			$this->fail( 'PHP has no curl extension' );
			return;
		}

		$incoming       = new Incoming( $this->stop( ... ) );
		$handle         = curl_init( $sent['url'] );
		$this->incoming = $incoming;
		$this->handle   = $handle;
		$status         = 0;
		$reason         = '';
		$headers        = array();
		$is_body        = false;
		// Nothing here may run code of components, because curl is not ready for the next request then.
		$on_header = function ( \CurlHandle $_, string $line ) use ( $incoming, &$status, &$reason, &$headers, &$is_body ): int {
			$text = rtrim( $line, "\r\n" );
			if ( $is_body ) {
				return strlen( $line );
			}
			if ( preg_match( '~^HTTP/[\d.]+ (\d+) ?(.*)$~sD', $text, $match ) ) {
				$status  = (int) $match[1];
				$reason  = mb_convert_encoding( $match[2], 'UTF-8', 'ISO-8859-1' );
				$headers = array();
			} elseif ( '' !== $text ) {
				$parts = explode( ':', $text, 2 );
				if ( isset( $parts[1] ) ) {
					$headers[] = array( strtolower( trim( $parts[0] ) ), mb_convert_encoding( trim( $parts[1] ), 'UTF-8', 'ISO-8859-1' ) );
				}
			} elseif ( $status >= 200 ) {
				$is_body = true;
				Loop::enqueue(
					function () use ( $incoming, $status, $reason, $headers ): void {
						if ( $incoming === $this->incoming && $this->handle ) {
							$this->receive( $status, $reason, $headers );
						}
					}
				);
			}
			return strlen( $line );
		};
		$names = array_column( $sent['headers'], 0 );
		$lines = array_map( static fn ( array $header ): string => "$header[0]: " . mb_convert_encoding( $header[1], 'ISO-8859-1', 'UTF-8' ), $sent['headers'] );
		// Curl would add the first two itself.
		$lines = array( ...$lines, 'expect:', ...( in_array( 'content-type', $names, true ) ? array() : array( 'content-type:' ) ), ...( in_array( 'accept', $names, true ) ? array() : array( 'accept: */*' ) ) );
		curl_setopt_array(
			$handle,
			$sent['options'] + array(
				CURLOPT_PROTOCOLS_STR           => 'http,https',
				CURLOPT_CONNECTTIMEOUT          => 10,
				// A response can take as long as it wants, but not without sending something.
				CURLOPT_LOW_SPEED_LIMIT         => 1,
				CURLOPT_LOW_SPEED_TIME          => 30,
				CURLOPT_SUPPRESS_CONNECT_HEADERS => true,
				CURLOPT_ENCODING                => '',
				CURLOPT_HTTPHEADER              => $lines,
				CURLOPT_CUSTOMREQUEST           => $sent['method'],
				CURLOPT_NOBODY                  => 'HEAD' === $sent['method'],
				CURLOPT_HEADERFUNCTION          => $on_header,
				CURLOPT_WRITEFUNCTION           => static function ( \CurlHandle $_, string $bytes ) use ( $incoming ): int {
					$incoming->push( $bytes );
					return strlen( $bytes );
				},
			)
		);
		if ( null !== $sent['body'] || in_array( $sent['method'], array( 'POST', 'PUT', 'PATCH' ), true ) ) {
			curl_setopt( $handle, CURLOPT_POSTFIELDS, (string) $sent['body'] );
		}
		if ( isset( $sent['configure'] ) ) {
			$sent['configure']( $handle );
		}
		Loop::transfer( $handle )->subscribe(
			static fn () => $incoming->end(),
			function ( mixed $error ) use ( $incoming ): void {
				if ( $this->args && Promise::PENDING === $this->promise->state ) {
					Http::fail( $this->address->href( false ), $this->args, (string) $error->get( 'message' ) );
				}
				$this->promise->reject( $error );
				$terminated = Err::create( 'TypeError', 'terminated' );
				$terminated->define( 'cause', $error, Obj::NOT_ENUMERABLE );
				$incoming->fail( $terminated );
			}
		);
	}

	/**
	 * Continues when the headers of a response are there.
	 *
	 * @param list<array{0: string, 1: string}> $headers
	 */
	private function receive( int $status, string $reason, array $headers ): void {
		$response                   = new Response( $status, $reason );
		$response->headers->entries = $headers;
		$location                   = $response->headers->find( 'location' );
		$mode                       = $this->request->settings['redirect'];
		if ( null !== $location && 'manual' !== $mode && in_array( $status, self::REDIRECTS, true ) ) {
			$this->stop();
			if ( 'error' === $mode ) {
				$this->fail( 'unexpected redirect' );
				return;
			}
			$this->redirect( $status, $location );
			return;
		}
		$response->type              = 'basic';
		$response->url               = $this->address->href( false );
		$response->is_redirected     = $this->redirects > 0;
		$response->headers->is_fixed = true;
		if ( 'HEAD' !== $this->method && ! in_array( $status, array( 204, 205, 304 ), true ) ) {
			$response->body = new Body( $this->incoming );
		}
		$needs_filter = null !== $this->args && Http::needsAll();
		if ( '' === $this->request->settings['integrity'] && ! $needs_filter ) {
			$this->promise->resolve( $response );
			return;
		}
		$this->incoming->all()->subscribe(
			function ( string $bytes ) use ( $response, $needs_filter ): void {
				if ( $needs_filter ) {
					$result = Http::finish( $response->url, $this->args, array( $response->status, $response->reason, $response->headers->entries ), $bytes );
					if ( isset( $result['error'] ) ) {
						$this->fail( $result['error'] );
						return;
					}
					[ $response->status, $response->reason, $response->headers->entries ] = $result['response'];
					$bytes = $result['content'];
				}
				if ( ! self::matches( $bytes, $this->request->settings['integrity'] ) ) {
					$this->fail( 'integrity mismatch' );
					return;
				}
				$response->body = $response->body ? new Body( $bytes ) : null;
				$this->promise->resolve( $response );
			},
			$this->promise->reject( ... )
		);
	}

	private function redirect( int $status, string $location ): void {
		$address = Address::parse( $location, $this->address );
		if ( ! $address || ! in_array( $address->scheme, array( 'http', 'https' ), true ) ) {
			$this->fail( 'The redirect has no valid URL' );
			return;
		}
		if ( ++$this->redirects > self::MAX_REDIRECTS ) {
			$this->fail( 'redirect count exceeded' );
			return;
		}
		$address->fragment ??= $this->address->fragment;
		$remove              = array();
		if ( ( $status <= 302 && 'POST' === $this->method ) || ( 303 === $status && ! in_array( $this->method, array( 'GET', 'HEAD' ), true ) ) ) {
			$this->method = 'GET';
			$this->body   = null;
			$remove       = array( 'content-encoding', 'content-language', 'content-length', 'content-location', 'content-type' );
		}
		if ( $address->origin() !== $this->address->origin() ) {
			$remove = array( ...$remove, ...self::PRIVATE );
		}
		$this->headers = array_values( array_filter( $this->headers, static fn ( array $header ): bool => ! in_array( $header[0], $remove, true ) ) );
		$this->address = $address;
		$this->start();
	}

	/** Checks the option `integrity`, of which the strongest hash counts. */
	private static function matches( string $bytes, string $integrity ): bool {
		preg_match_all( '~(?:^|\s)(sha256|sha384|sha512)-([\w+/-]+=*)~i', $integrity, $matches );
		if ( ! $matches[1] ) {
			return true;
		}
		$hashes = array();
		foreach ( $matches[1] as $index => $algorithm ) {
			$hashes[ strtolower( $algorithm ) ][] = strtr( $matches[2][ $index ], '-_', '+/' );
		}
		ksort( $hashes );
		return in_array( base64_encode( hash( array_key_last( $hashes ), $bytes, true ) ), end( $hashes ), true );
	}
}
