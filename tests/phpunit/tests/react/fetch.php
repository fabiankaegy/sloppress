<?php

use WordPress\React\JS\Interop;
use WordPress\React\JS\JsThrow;
use WordPress\React\JS\Promise;
use WordPress\React\JS\Web\Fetch;
use WordPress\React\JS\Web\Response;
use WordPress\React\JS\Web\ResponseProto;

use function WordPress\React\await;
use function WordPress\React\fetch;

/**
 * Tests that the HTTP API of WordPress has a say in `fetch()`. `tests/react/fetch/` compares the rest with Node.js.
 *
 * @package WordPress
 * @subpackage React
 *
 * @group react
 * @group http
 * @requires extension curl
 *
 * @covers WordPress\React\Api\Http
 */
class Tests_React_Fetch extends WP_UnitTestCase {
	/** @var resource */
	private static $server;

	/** @var resource The server runs until this closes. */
	private static $input;

	private static string $url;

	public static function wpSetUpBeforeClass() {
		$host         = self::get_free_host();
		self::$url    = "http://$host";
		self::$server = proc_open( array( PHP_BINARY, DIR_TESTDATA . '/react/server.php', $host ), array( array( 'pipe', 'r' ) ), $pipes );
		self::$input  = $pipes[0];
		self::wait_for_server( $host, true );
	}

	public static function wpTearDownAfterClass() {
		fclose( self::$input );
		proc_close( self::$server );
	}

	private static function get_free_host(): string {
		$socket = stream_socket_server( 'tcp://127.0.0.1:0' );
		$host   = stream_socket_get_name( $socket, false );
		fclose( $socket );
		return $host;
	}

	/** Waits until a server runs or is gone, and returns whether that happened. */
	private static function wait_for_server( string $host, bool $runs ): bool {
		$end = microtime( true ) + 10;
		do {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Without a server, this is a warning.
			$connection = @stream_socket_client( "tcp://$host" );
			if ( $connection ) {
				fclose( $connection );
			}
			if ( (bool) $connection === $runs ) {
				return true;
			}
			usleep( 20000 );
		} while ( microtime( true ) < $end );
		return false;
	}

	/** Requests to the server of this test are not external. All others are blocked as usual. */
	public function block_external_http_request( $response, array $args, string $url ) {
		return '127.0.0.1' === wp_parse_url( $url, PHP_URL_HOST ) ? $response : parent::block_external_http_request( $response, $args, $url );
	}

	private function fetch( string $path, array $options = array() ): Response {
		return Promise::await( Fetch::fetch( str_starts_with( $path, '/' ) ? self::$url . $path : $path, Interop::toJs( $options ) ) );
	}

	private function json( Response $response ): array {
		return json_decode( Promise::await( ResponseProto::text( $response ) ), true );
	}

	private function assertFails( string $message, string $path, array $options = array() ): void {
		try {
			$this->fetch( $path, $options );
		} catch ( JsThrow $error ) {
			$this->assertStringContainsString( $message, $error->getMessage() );
			return;
		}
		$this->fail( "The request did not fail with: $message" );
	}

	public function test_sends_what_wordpress_sends() {
		$data = $this->json( $this->fetch( '/' ) );
		$this->assertStringStartsWith( 'WordPress/', $data['agent'] );

		add_filter( 'http_headers_useragent', static fn () => 'Custom' );
		$this->assertSame( 'Custom', $this->json( $this->fetch( '/' ) )['agent'] );
		$this->assertSame( 'Own', $this->json( $this->fetch( '/', array( 'headers' => array( 'User-Agent' => 'Own' ) ) ) )['agent'] );
	}

	public function test_plugins_change_a_request() {
		add_filter(
			'http_request_args',
			static function ( array $args, string $url ): array {
				if ( str_ends_with( $url, '/changed' ) ) {
					$args['method']            = 'PUT';
					$args['headers']['X-Test'] = 'plugin';
					$args['body']              = array( 'a' => 'b c' );
				}
				return $args;
			},
			10,
			2
		);
		$data = $this->json( $this->fetch( '/changed' ) );
		$this->assertSame( array( 'PUT', 'plugin', 'a=b+c' ), array( $data['method'], $data['test'], $data['content'] ) );
	}

	public function test_redirects_keep_what_plugins_changed() {
		add_filter(
			'http_request_args',
			static fn ( array $args ): array => array(
				'method'  => 'PUT',
				'body'    => 'changed',
				'headers' => array( 'X-Test' => 'plugin' ),
			) + $args
		);
		$data = $this->json( $this->fetch( '/redirect?status=307&to=/' ) );
		$this->assertSame( array( '/', 'PUT', 'plugin', 'changed' ), array( $data['path'], $data['method'], $data['test'], $data['content'] ) );
	}

	public function test_plugins_answer_a_request() {
		add_filter(
			'pre_http_request',
			static fn ( $response, $args, $url ) => str_contains( $url, 'example.org' ) ? array(
				'headers'  => array( 'X-From' => 'plugin' ),
				'body'     => 'Hello',
				'response' => array(
					'code'    => 201,
					'message' => 'Created',
				),
				'cookies'  => array(),
			) : new WP_Error( 'no', 'Not today' ),
			10,
			3
		);
		$response = $this->fetch( 'https://example.org/' );
		$this->assertSame( array( 201, 'Created', 'plugin' ), array( $response->status, $response->reason, $response->headers->find( 'x-from' ) ) );
		$this->assertSame( 'Hello', Promise::await( ResponseProto::text( $response ) ) );
		$this->assertFails( 'Not today', '/' );
	}

	public function test_plugins_change_a_response() {
		$seen = array();
		add_action(
			'http_api_debug',
			static function ( $response, $context, $transport, $args, $url ) use ( &$seen ): void {
				$seen[] = array( $url, is_wp_error( $response ) ? 'error' : wp_remote_retrieve_cookie_value( $response, 'b' ) );
			},
			10,
			5
		);
		add_filter(
			'http_response',
			static function ( array $response ): array {
				$response['body']              = strtoupper( wp_remote_retrieve_body( $response ) );
				$response['headers']['x-more'] = 'yes';
				return $response;
			}
		);
		$response = $this->fetch( '/hello' );
		$this->assertSame( 'yes', $response->headers->find( 'x-more' ) );
		$this->assertStringContainsString( '\/HELLO', Promise::await( ResponseProto::text( $response ) ) );
		$this->assertFails( 'fetch failed', 'http://127.0.0.1:1/' );
		$this->assertSame( array( array( self::$url . '/hello', '2' ), array( 'http://127.0.0.1:1/', 'error' ) ), $seen );
	}

	public function test_unsafe_urls_are_checked_after_redirects_too() {
		add_filter( 'http_request_reject_unsafe_urls', '__return_true' );
		$this->assertFails( 'A valid URL was not provided.', '/' );

		// Only the first URL is safe.
		add_filter( 'http_request_host_is_external', '__return_true' );
		add_filter( 'http_allowed_safe_ports', static fn () => array( (int) wp_parse_url( self::$url, PHP_URL_PORT ) ) );
		$this->assertSame( '/', $this->json( $this->fetch( '/' ) )['path'] );
		add_filter( 'http_request_host_is_external', static fn ( $is_external, $host, $url ) => ! str_contains( $url, '/secret' ), 20, 3 );
		$this->assertFails( 'A valid URL was not provided.', '/redirect?to=/secret' );
	}

	public function test_requests_at_the_same_time_keep_their_arguments() {
		add_filter( 'http_request_args', static fn ( array $args, string $url ): array => array( 'user-agent' => $url ) + $args, 10, 2 );
		$start    = microtime( true );
		$promises = array(
			Fetch::fetch( self::$url . '/redirect?to=/slow' ),
			Fetch::fetch( self::$url . '/slow' ),
			Fetch::fetch( self::$url . '/slow?2' ),
		);
		$agents   = array_map( fn ( Promise $promise ): string => $this->json( Promise::await( $promise ) )['agent'], $promises );
		$this->assertSame( array( self::$url . '/redirect?to=/slow', self::$url . '/slow', self::$url . '/slow?2' ), $agents );
		$this->assertLessThan( 0.8, microtime( true ) - $start );
	}

	/**
	 * @covers WordPress\React\fetch
	 */
	public function test_code_in_php_gets_an_array() {
		$response = await( fetch( self::$url . '/redirect?to=/php', array( 'headers' => array( 'x-test' => 'php' ) ) ) );
		$this->assertSame( array( true, 200, 'OK', self::$url . '/php', true ), array( $response['ok'], $response['status'], $response['statusText'], $response['url'], $response['redirected'] ) );
		$this->assertSame( 'a=1, b=2', $response['headers']['set-cookie'] );
		$this->assertSame( 'php', await( $response['json']() )['test'] );
	}

	public function test_relative_urls_belong_to_the_site() {
		add_filter( 'pre_http_request', static fn ( $response, $args, $url ) => new WP_Error( 'url', $url ), 10, 3 );
		$this->assertFails( home_url( '/wp-json/wp/v2/posts' ), 'wp-json/wp/v2/posts' );
	}

	public function test_server_stops_when_the_tests_crash() {
		$host  = self::get_free_host();
		$code  = '$server = proc_open( array( PHP_BINARY, $argv[1], $argv[2] ), array( array( "pipe", "r" ) ), $pipes ); sleep( 60 );';
		$tests = proc_open( array( PHP_BINARY, '-r', $code, DIR_TESTDATA . '/react/server.php', $host ), array(), $pipes );
		$this->assertTrue( self::wait_for_server( $host, true ), 'The server did not start.' );

		proc_terminate( $tests, 9 );
		proc_close( $tests );
		$this->assertTrue( self::wait_for_server( $host, false ), 'The server still runs.' );
	}
}
