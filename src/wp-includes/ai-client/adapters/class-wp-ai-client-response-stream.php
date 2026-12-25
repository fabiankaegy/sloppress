<?php
/**
 * WP AI Client: WP_AI_Client_Response_Stream class
 *
 * @package WordPress
 * @subpackage AI
 * @since 7.3.0
 */

use WordPress\AiClientDependencies\Psr\Http\Message\StreamInterface;

/**
 * The body of a response that is still arriving, inside of the HTTP API of WordPress.
 *
 * The HTTP API calls a hook with each piece of data, and returns at the end. The AI client wants to read, piece by
 * piece. So the request runs in a Fiber, which stops at each piece until somebody reads the next one. All filters,
 * proxy settings and checks of the HTTP API apply as always.
 *
 * Only cURL can do this. For anything else, start() returns the whole response.
 *
 * @since 7.3.0
 * @internal Intended only for WP_AI_Client_HTTP_Client.
 * @access private
 */
final class WP_AI_Client_Response_Stream implements StreamInterface {

	/**
	 * Called about once a second while the request waits, and with each piece. Stops the request by returning false.
	 *
	 * @since 7.3.0
	 * @var callable|null
	 */
	private static $on_wait = null;

	/**
	 * The request.
	 *
	 * @since 7.3.0
	 */
	private Fiber $fiber;

	/**
	 * Data that arrived and that nobody has read.
	 *
	 * @since 7.3.0
	 */
	private string $buffer = '';

	/**
	 * How much was read.
	 *
	 * @since 7.3.0
	 */
	private int $position = 0;

	/**
	 * The cURL handle, while the request runs.
	 *
	 * @since 7.3.0
	 */
	private ?CurlHandle $handle = null;

	/**
	 * Whether the request has to stop.
	 *
	 * @since 7.3.0
	 */
	private bool $is_stopped = false;

	/**
	 * Whether nothing arrived for too long.
	 *
	 * @since 7.3.0
	 */
	private bool $is_late = false;

	/**
	 * When something arrived the last time.
	 *
	 * @since 7.3.0
	 */
	private float $last_arrival;

	/**
	 * Seconds that the request can wait for the next piece.
	 *
	 * @since 7.3.0
	 */
	private float $timeout;

	/**
	 * Does something while a function runs whenever a streamed request waits.
	 *
	 * @since 7.3.0
	 *
	 * @param callable $on_wait  Returns false to stop the request.
	 * @param callable $callback The function.
	 * @return mixed What the function returns.
	 */
	public static function with_wait( callable $on_wait, callable $callback ) {
		$before        = self::$on_wait;
		self::$on_wait = $on_wait;
		try {
			return $callback();
		} finally {
			self::$on_wait = $before;
		}
	}

	/**
	 * Sends a request.
	 *
	 * @since 7.3.0
	 *
	 * @param string               $url  The URL.
	 * @param array<string, mixed> $args Arguments of wp_safe_remote_request(). The timeout is for each silence here, and
	 *                                   not for the whole answer.
	 * @return array<string, mixed>|WP_Error|self The stream when the first piece of a successful answer is there. For
	 *                                            everything else, the response or the error.
	 */
	public function start( string $url, array $args ) {
		$this->timeout           = (float) ( $args['timeout'] ?? 30 );
		$this->last_arrival      = microtime( true );
		$args['timeout']         = DAY_IN_SECONDS;
		$args['headers']         = array_change_key_case( $args['headers'] ?? array() );
		// When Requests can not decompress a response, it sends the request again, which costs money.
		$args['headers']['accept-encoding'] = 'identity';

		$on_request  = function ( &$request_url, &$headers, &$data, &$type, &$options ): void {
			if ( Fiber::getCurrent() === $this->fiber && empty( $options['wp_ai_client_stream'] ) ) {
				// A redirect comes here again, with the same hooks.
				$options['wp_ai_client_stream'] = true;
				$options['hooks']->register( 'curl.before_send', array( $this, 'prepare_handle' ) );
				$options['hooks']->register( 'request.progress', array( $this, 'receive' ) );
			}
		};
		$this->fiber = new Fiber( static fn() => wp_safe_remote_request( $url, $args ) );

		add_action( 'requests-requests.before_request', $on_request, 10, 5 );
		try {
			$this->fiber->start();
		} finally {
			remove_action( 'requests-requests.before_request', $on_request );
		}

		return $this->fiber->isTerminated() ? $this->fiber->getReturn() : $this;
	}

	/**
	 * Adds what stops a request. An exception in the hook with the data does not do it: cURL reads until the end.
	 *
	 * @since 7.3.0
	 *
	 * @param CurlHandle $handle The handle.
	 */
	public function prepare_handle( &$handle ): void {
		$this->handle = $handle;
		curl_setopt( $handle, CURLOPT_NOPROGRESS, false );
		curl_setopt(
			$handle,
			CURLOPT_XFERINFOFUNCTION,
			function (): int {
				if ( ! $this->is_stopped && self::$on_wait && false === ( self::$on_wait )() ) {
					$this->is_stopped = true;
				}
				if ( microtime( true ) - $this->last_arrival > $this->timeout ) {
					$this->is_late = true;
				}
				return $this->is_stopped || $this->is_late ? 1 : 0;
			}
		);
	}

	/**
	 * Takes a piece of data, and waits until somebody wants more.
	 *
	 * @since 7.3.0
	 *
	 * @param string $data The data.
	 */
	public function receive( $data ): void {
		$this->last_arrival = microtime( true );
		$status             = $this->handle ? curl_getinfo( $this->handle, CURLINFO_RESPONSE_CODE ) : 0;
		if ( $status < 200 || $status > 299 || $this->is_stopped ) {
			// The page of a redirect, or an error, which has its reason in the body. The response has all of it at the end.
			return;
		}

		$this->buffer .= $data;
		Fiber::suspend();
	}

	/**
	 * Returns the status and the type of the response.
	 *
	 * @since 7.3.0
	 *
	 * @return array{ 0: int, 1: string } The two.
	 */
	public function get_head(): array {
		return array(
			(int) curl_getinfo( $this->handle, CURLINFO_RESPONSE_CODE ),
			(string) curl_getinfo( $this->handle, CURLINFO_CONTENT_TYPE ),
		);
	}

	/**
	 * Reads what has arrived. Waits when there is nothing.
	 *
	 * @since 7.3.0
	 *
	 * @param int $length Highest number of bytes.
	 * @return string The data. Empty at the end.
	 *
	 * @throws RuntimeException When the connection breaks, or when somebody stops the request.
	 */
	public function read( $length ): string {
		while ( '' === $this->buffer && ! $this->fiber->isTerminated() ) {
			$this->fiber->resume();
			if ( $this->fiber->isTerminated() ) {
				$response = $this->fiber->getReturn();
				if ( $this->is_late ) {
					/* translators: %s: Number of seconds. */
					throw new RuntimeException( esc_html( sprintf( __( 'Nothing arrived for %s seconds.' ), number_format_i18n( $this->timeout ) ) ) );
				}
				if ( is_wp_error( $response ) ) {
					throw new RuntimeException( esc_html( $response->get_error_message() ) );
				}
			}
		}

		$data            = substr( $this->buffer, 0, $length );
		$this->buffer    = substr( $this->buffer, strlen( $data ) );
		$this->position += strlen( $data );

		return $data;
	}

	/**
	 * Whether everything was read.
	 *
	 * @since 7.3.0
	 */
	public function eof(): bool {
		return '' === $this->buffer && $this->fiber->isTerminated();
	}

	/**
	 * Ends the request, also in the middle.
	 *
	 * @since 7.3.0
	 */
	public function close(): void {
		$this->is_stopped = true;
		$this->buffer     = '';
		while ( $this->fiber->isSuspended() ) {
			$this->fiber->resume();
		}
	}

	/**
	 * Returns everything that is left.
	 *
	 * @since 7.3.0
	 */
	public function getContents(): string {
		$contents = '';
		while ( ! $this->eof() ) {
			$contents .= $this->read( 8192 );
		}
		return $contents;
	}

	/**
	 * Returns everything that is left.
	 *
	 * @since 7.3.0
	 */
	public function __toString(): string {
		return $this->getContents();
	}

	/**
	 * There is no resource behind it.
	 *
	 * @since 7.3.0
	 *
	 * @return null
	 */
	public function detach() {
		$this->close();
		return null;
	}

	/**
	 * Nobody knows the size before the end.
	 *
	 * @since 7.3.0
	 */
	public function getSize(): ?int {
		return null;
	}

	/**
	 * Returns how much was read.
	 *
	 * @since 7.3.0
	 */
	public function tell(): int {
		return $this->position;
	}

	/**
	 * It only goes forward.
	 *
	 * @since 7.3.0
	 */
	public function isSeekable(): bool {
		return false;
	}

	/**
	 * It only goes forward.
	 *
	 * @since 7.3.0
	 *
	 * @param int $offset Not used.
	 * @param int $whence Not used.
	 *
	 * @throws RuntimeException Always.
	 */
	public function seek( $offset, $whence = SEEK_SET ): void {
		throw new RuntimeException( 'A response that is still arriving can only be read once.' );
	}

	/**
	 * It only goes forward.
	 *
	 * @since 7.3.0
	 */
	public function rewind(): void {
		$this->seek( 0 );
	}

	/**
	 * It can only be read.
	 *
	 * @since 7.3.0
	 */
	public function isWritable(): bool {
		return false;
	}

	/**
	 * It can only be read.
	 *
	 * @since 7.3.0
	 *
	 * @param string $data Not used.
	 *
	 * @throws RuntimeException Always.
	 */
	public function write( $data ): int {
		throw new RuntimeException( 'A response can only be read.' );
	}

	/**
	 * Whether it can be read.
	 *
	 * @since 7.3.0
	 */
	public function isReadable(): bool {
		return true;
	}

	/**
	 * Has no metadata.
	 *
	 * @since 7.3.0
	 *
	 * @param string|null $key Name of one value.
	 * @return array<never, never>|null Nothing.
	 */
	public function getMetadata( $key = null ) {
		return null === $key ? array() : null;
	}
}
