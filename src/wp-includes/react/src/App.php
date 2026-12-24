<?php

declare( strict_types = 1 );

namespace WordPress\React;

use WordPress\React\Api\React;
use WordPress\React\Flight\{Request as FlightRequest, Response};
use WordPress\React\JS\{Arr, Json, Loop, Nil, Obj, Promise, Rt};
use WordPress\React\Server\{RenderError, Request};

use function is_array, is_string, str_ends_with, strlen, strpos, strtr, strval, substr;

/**
 * Renders server components to HTML, together with the data that lets the browser continue.
 *
 * The rows of the server components go to two places at once. PHP makes the HTML from them, and the
 * browser gets them to hydrate the client components in it. Server components run only once.
 */
final class App {
	/** The variable in which `runtime.js` expects the rows. */
	private const ROWS = '__wpReactRows';

	private const END = '</body></html>';

	private readonly FlightRequest $flight;
	private readonly Request $html;
	private string $rows   = '';
	private bool $is_ended = false;

	/**
	 * @param mixed $node    What to render.
	 * @param array $options The options of `Server\Request`. Its `formState` comes from `Flight\Reply::form_state()`.
	 */
	private function __construct( mixed $node, array $options ) {
		$form_state   = $options['formState'] ?? null;
		$prefix       = $options['identifierPrefix'] ?? '';
		$on_error     = $options['onError'] ?? null;
		$response     = new Response();
		$model        = array(
			'tree'      => $node,
			'formState' => $form_state ? new Arr( $form_state ) : Nil::Null,
		);
		$this->flight = new FlightRequest(
			new Obj( $model ),
			array(
				'identifierPrefix' => $prefix,
				'onError'          => static fn ( \Throwable $error ): ?string => self::digest( $error ) ?? self::log( $error, '', $on_error ) ?? '',
			)
		);
		$this->html   = new Request(
			// The key keeps the states of forms apart when an app is on a page twice.
			new Element( static fn (): mixed => React::use( null, $response->root() )->get( 'tree' ), array(), $prefix ),
			array(
				'onError' => static fn ( \Throwable $error, string $stack ): ?string => self::digest( $error ) ?? self::log( $error, $stack, $on_error ),
			) + $options
		);

		$response->hints = $this->html->resources;
		$this->flight->start();
		$this->html->start();
		$this->flight->flow(
			function ( string $rows ) use ( $response ): void {
				$this->rows .= $rows;
				$response->write( $rows );
				if ( $this->flight->is_complete() ) {
					$response->close();
				}
			}
		);
	}

	/** Returns the digest of an error that a server component had. Those are known already. */
	private static function digest( \Throwable $error ): ?string {
		$value  = Rt::caught( $error );
		$digest = $value instanceof Obj ? $value->get( 'digest' ) : null;
		return is_string( $digest ) ? $digest : null;
	}

	private static function log( \Throwable $error, string $stack, ?\Closure $on_error ): ?string {
		if ( $on_error ) {
			return $on_error( $error, $stack );
		}
		error_log( rtrim( "$error\n$stack" ) );
		return null;
	}

	/**
	 * Runs the server components in a tree, and returns what is left: HTML elements, client components, and what they need.
	 *
	 * @param mixed                $node
	 * @param array                $options `identifierPrefix`, and `cache`, which several trees can share.
	 * @param list<\Closure(Hints): void> $hints Gets what components want the browser to load early.
	 * @throws \Throwable If something throws outside of a `<Suspense>`.
	 */
	public static function evaluate( mixed $node, array $options, array &$hints ): mixed {
		$local    = new \ArrayObject();
		$response = new Response( $local );
		$first    = null;
		$request  = new FlightRequest(
			$node,
			array(
				'local'   => $local,
				'onError' => static function ( \Throwable $error ) use ( &$first ): string {
					$first ??= $error;
					return self::digest( $error ) ?? self::log( $error, '', null ) ?? '';
				},
			) + $options
		);

		$response->hints = new HintList( $hints );
		$request->start();
		$request->flow( $response->write( ... ) );
		if ( ! Loop::run( $request->is_closed( ... ) ) ) {
			$request->abort( new RenderError( 'A component waits for a promise that can never settle.' ) );
			Loop::run( $request->is_closed( ... ) );
		}
		$response->close();
		$promise = $response->root();
		return Promise::FULFILLED === $promise->state ? $promise->value : throw $first ?? Rt::throwable( $promise->value );
	}

	private function run( \Closure $until, float $deadline ): void {
		if ( ! Loop::run( $until, $deadline ) ) {
			$error = new RenderError( microtime( true ) < $deadline ? 'A component waits for a promise that can never settle.' : 'The render took too long.' );
			$this->flight->abort( $error );
			Loop::run( fn (): bool => $this->flight->is_closed() );
			$this->html->abort( $error );
			Loop::run( $until );
		}
	}

	private static function deadline( array $options ): float {
		return isset( $options['timeout'] ) ? microtime( true ) + $options['timeout'] : INF;
	}

	/**
	 * Returns the complete HTML, and the data for the browser.
	 *
	 * @param mixed $node
	 * @param array $options The options of `Server\Request`, and `timeout`, a number of seconds.
	 * @return array{html: string, head: ?string, rows: ?string, clients: list<string>} `head` is only separate with the option `separateHead`.
	 *                       `clients` are the modules of the client components. Without them there are no rows, because the browser has nothing to do.
	 * @throws \Throwable If something throws outside of a `<Suspense>`.
	 */
	public static function render( mixed $node, array $options = array() ): array {
		$app  = new self( $node, array( 'progressiveChunkSize' => INF ) + $options );
		$html = '';
		$app->run( static fn (): bool => null !== $app->html->error() || $app->html->is_complete() && $app->flight->is_closed(), self::deadline( $options ) );
		if ( $app->html->error() ) {
			throw $app->html->error();
		}
		$app->html->flow(
			static function ( string $part ) use ( &$html ): void {
				$html .= $part;
			}
		);
		Loop::run( static fn (): bool => $app->html->is_closed() );
		$clients = $app->flight->clients();
		return array(
			'html'    => $html,
			'head'    => $app->html->separate_head,
			'rows'    => $clients ? $app->rows : null,
			'clients' => $clients,
		);
	}

	/**
	 * Returns only the data for the browser, for when nobody uses the HTML.
	 *
	 * @param mixed $node
	 * @param array $options `identifierPrefix`, and `timeout`, a number of seconds.
	 * @return array{html: string, head: null, rows: ?string, clients: list<string>} Like `render()`.
	 * @throws \Throwable If something throws.
	 */
	public static function rows( mixed $node, array $options = array() ): array {
		$error  = null;
		$rows   = '';
		$model  = array(
			'tree'      => $node,
			'formState' => Nil::Null,
		);
		$flight = new FlightRequest(
			new Obj( $model ),
			array(
				'identifierPrefix' => $options['identifierPrefix'] ?? '',
				'onError'          => static function ( \Throwable $thrown ) use ( &$error ): string {
					$error ??= $thrown;
					return '';
				},
			)
		);
		$flight->start();
		$flight->flow(
			static function ( string $part ) use ( &$rows ): void {
				$rows .= $part;
			}
		);
		if ( ! Loop::run( static fn (): bool => null !== $error || $flight->is_closed(), self::deadline( $options ) ) ) {
			$error = new RenderError( 'A component did not finish.' );
		}
		if ( $error ) {
			throw $error;
		}
		$clients = $flight->clients();
		return array(
			'html'    => '',
			'head'    => null,
			'rows'    => $clients ? $rows : null,
			'clients' => $clients,
		);
	}

	/**
	 * Writes a whole page. The first part has everything outside of `<Suspense>`.
	 *
	 * @param mixed                  $node    An element for `<html>`.
	 * @param \Closure(string): void $write
	 * @param array                  $options The options of `Server\Request`, `timeout`, a number of seconds, `wait`, whether
	 *                                        to write everything at once, for browsers without JavaScript, and functions
	 *                                        that return more HTML: `head` for the end of `<head>`, `scripts` for after the
	 *                                        first part, which let the browser continue, and `footer` for the end of `<body>`.
	 * @throws \Throwable If something throws outside of a `<Suspense>`, before anything is written.
	 */
	public static function stream( mixed $node, \Closure $write, array $options = array() ): void {
		$wait     = $options['wait'] ?? false;
		$app      = new self( $node, $wait ? array( 'progressiveChunkSize' => INF ) + $options : $options );
		$deadline = self::deadline( $options );
		$app->run( static fn (): bool => null !== $app->html->error() || ( $wait ? $app->html->is_complete() && $app->flight->is_closed() : $app->html->has_shell() ), $deadline );
		if ( $app->html->error() ) {
			throw $app->html->error();
		}
		$first = true;
		$app->html->flow(
			static function ( string $html ) use ( $app, $write, $options, &$first ): void {
				$is_end = str_ends_with( $html, self::END );
				if ( $is_end ) {
					$html = substr( $html, 0, -strlen( self::END ) );
				}
				if ( $first && isset( $options['head'] ) ) {
					$html = substr_replace( $html, $options['head'](), (int) strpos( $html, '</head>' ), 0 );
				}
				$html .= $app->data();
				if ( $first && isset( $options['scripts'] ) ) {
					$html .= $options['scripts']();
				}
				$first = false;
				$write( $is_end ? $html . ( $options['footer'] ?? strval( ... ) )( '' ) . self::END : $html );
			}
		);
		$app->run( static fn (): bool => $app->html->is_closed() || null !== $app->html->error(), $deadline );
	}

	/** Returns the script with the rows that are new. */
	private function data(): string {
		$code = '';
		if ( '' !== $this->rows ) {
			$rows       = self::portable( $this->rows );
			$code       = '(self.' . self::ROWS . '||=[]).push(' . ( is_array( $rows ) ? "[\"$rows[0]\"]" : self::literal( $rows ) ) . ');';
			$this->rows = '';
		}
		if ( ! $this->is_ended && $this->flight->is_closed() ) {
			$this->is_ended = true;
			$code          .= '(self.' . self::ROWS . '||=[]).push(0);';
		}
		return '' === $code ? '' : $this->html->resources->script . ">$code</script>";
	}

	/**
	 * Prepares rows for a page, which can only have text. Rows with typed arrays become an array with Base64.
	 *
	 * @return string|array{0: string}
	 */
	public static function portable( string $rows ): string|array {
		return mb_check_encoding( $rows, 'UTF-8' ) ? $rows : array( base64_encode( $rows ) );
	}

	/** Writes text as JavaScript or JSON that can be inside of a `<script>`. */
	public static function literal( string $text ): string {
		return strtr(
			Json::quote( $text ),
			array(
				'<' => '\u003c',
				'>' => '\u003e',
			)
		);
	}
}
