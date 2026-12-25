<?php
/**
 * Tests for requests that must not get into the network of the site.
 *
 * @package WordPress
 * @subpackage HTTP
 *
 * @covers WP_Public_Request
 *
 * @group http
 */
class Tests_HTTP_WpPublicRequest extends WP_UnitTestCase {

	/**
	 * What other servers answer, by address: a status and a header `location`.
	 *
	 * @var array<string, array>
	 */
	private $answers = array();

	/**
	 * The requests, with their arguments.
	 *
	 * @var array<string, array>
	 */
	private $requests = array();

	public function set_up() {
		parent::set_up();
		add_filter(
			'pre_http_request',
			function ( $response, $args, $url ) {
				$this->requests[ $url ]  = $args;
				list( $code, $location ) = $this->answers[ $url ] ?? array( 200, '' );
				return array(
					'headers'  => array_filter( array( 'location' => $location ) ),
					'body'     => 'Answer',
					'response' => array(
						'code'    => $code,
						'message' => '',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			10,
			3
		);
	}

	private static function call( $name, ...$args ) {
		return ( new ReflectionMethod( 'WP_Public_Request', $name ) )->invoke( null, ...$args );
	}

	private function skip_without_dns() {
		if ( ! gethostbynamel( 'example.com' ) ) {
			$this->markTestSkipped( 'This needs a DNS.' );
		}
	}

	/**
	 * @dataProvider data_addresses_that_are_refused
	 */
	public function test_sends_no_request( $url ) {
		$this->assertWPError( WP_Public_Request::get( $url ) );
		$this->assertSame( array(), $this->requests );
	}

	public function data_addresses_that_are_refused() {
		$urls = array(
			'http://127.0.0.1/',
			'http://2130706433/',
			'http://0x7f000001/',
			'http://localhost/',
			'http://[::1]/',
			'http://169.254.169.254/',
			'http://example.com:22/',
			// cURL has another name for these hosts, and would look them up again.
			'http://example.com./',
			'http://münchen.de/',
			'https://user:pass@example.com/',
			'ftp://example.com/',
			'file:///etc/hosts',
			'//example.com/',
			'http://does-not-exist.invalid/',
			// The site itself.
			'http://example.org/',
		);
		return array_combine( $urls, array_map( static fn( $url ) => array( $url ), $urls ) );
	}

	public function test_checks_each_redirect() {
		$this->skip_without_dns();
		$this->answers = array(
			'https://example.com/a' => array( 301, '/b' ),
			'https://example.com/b' => array( 302, 'http://127.0.0.1/' ),
			'https://example.com/c' => array( 307, 'https://example.com/d' ),
		);

		$this->assertWPError( WP_Public_Request::get( 'https://example.com/a', array( 'redirection' => 3 ) ) );
		$this->assertSame( array( 'https://example.com/a', 'https://example.com/b' ), array_keys( $this->requests ) );
		$this->assertSame( 'Answer', WP_Public_Request::get( 'https://example.com/c', array( 'redirection' => 1 ) )['body'] );
		$this->assertWPError( WP_Public_Request::get( 'https://example.com/a', array( 'redirection' => 1 ) ), 'Too many.' );
		$this->assertSame( 301, wp_remote_retrieve_response_code( WP_Public_Request::get( 'https://example.com/a' ) ), 'None by default.' );
		foreach ( $this->requests as $args ) {
			$this->assertSame( 0, $args['redirection'], 'cURL must not follow one on its own.' );
			$this->assertTrue( $args['reject_unsafe_urls'] );
			$this->assertStringNotContainsString( 'example.org', wp_json_encode( $args ), 'The other server does not learn which site it is.' );
		}
	}

	/**
	 * @dataProvider data_ipv6
	 */
	public function test_only_public_ipv6_addresses( $address, $expected ) {
		$this->assertSame( $expected, self::call( 'is_public_ipv6', $address ) );
	}

	public function data_ipv6() {
		return array(
			array( '2606:4700::6810:85e5', true ),
			array( '2a00:1450:4001:82a::200e', true ),
			array( '::1', false ),
			array( '::', false ),
			array( '::ffff:127.0.0.1', false ),
			array( '64:ff9b::7f00:1', false ),
			array( 'fe80::1', false ),
			array( 'fd00::1', false ),
			array( 'ff02::1', false ),
			array( '2001::1', false ),
			array( '2001:db8::1', false ),
			array( '2002:7f00:1::', false ),
			array( '3fff::1', false ),
			array( '127.0.0.1', false ),
			array( 'x', false ),
		);
	}

	public function test_host_in_the_own_network_gets_no_request() {
		// This name always leads to the computer itself.
		$this->assertSame( array(), self::call( 'get_public_addresses', 'localhost' ) );
	}
}
