<?php
/**
 * Tests how WordPress finds out who an app is, and what it asks people.
 *
 * @package WordPress
 * @subpackage OAuth
 *
 * @group oauth
 *
 * @covers WP_OAuth_Clients
 * @covers ::wp_validate_oauth_consent
 * @covers ::wp_get_oauth_server_metadata
 */
class Tests_OAuth_Clients extends WP_UnitTestCase {

	const URL = 'https://app.example.com/client.json';

	/**
	 * The requests that would have left the site.
	 *
	 * @var array[]
	 */
	private $requests = array();

	/**
	 * What the host of the app answers.
	 *
	 * @var array
	 */
	private $answer;

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . WPINC . '/oauth-consent.php';
	}

	public function set_up() {
		parent::set_up();
		update_option( 'home', 'https://example.org' );
		update_option( 'connected_apps_enabled', 1 );
		$this->set_permalink_structure( '/%postname%/' );
		unset( $GLOBALS['wp_protected_resources'] );
		$GLOBALS['wp_rest_server'] = null;

		$this->answer = array(
			'client_id'     => self::URL,
			'client_name'   => 'App',
			'redirect_uris' => array( 'https://app.example.com/callback', 'http://127.0.0.1/callback' ),
		);
	}

	public function tear_down() {
		unset( $GLOBALS['wp_protected_resources'] );
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	/**
	 * Runs a private method.
	 */
	private function call( $name, ...$args ) {
		$method = new ReflectionMethod( 'WP_OAuth_Clients', $name );
		return $method->invoke( null, ...$args );
	}

	private function register( $metadata ) {
		$request = new WP_REST_Request( 'POST', '/wp-oauth/v1/register' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $metadata ) );
		return rest_do_request( $request );
	}

	/**
	 * Returns an app from its document. The host is one with a public address.
	 */
	private function get_client( $status = 200, $headers = array(), $url = null ) {
		$url      = $url ?? 'https://example.com/client.json';
		$response = static fn( $body ) => array(
			'headers'  => $headers,
			'body'     => $body,
			'response' => array(
				'code'    => $status,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
		$filter   = function ( $result, $args, $requested ) use ( $response, $url ) {
			$this->requests[] = compact( 'args', 'requested' );
			$body             = is_array( $this->answer ) ? wp_json_encode( array_filter( array( 'client_id' => self::URL === ( $this->answer['client_id'] ?? '' ) ? $url : ( $this->answer['client_id'] ?? '' ) ) + $this->answer ) ) : $this->answer;
			return $response( $body );
		};
		add_filter( 'pre_http_request', $filter, 10, 3 );
		$client = WP_OAuth_Clients::get( $url );
		remove_filter( 'pre_http_request', $filter );
		return $client;
	}

	private function skip_without_dns() {
		if ( ! gethostbynamel( 'example.com' ) ) {
			$this->markTestSkipped( 'This needs a DNS.' );
		}
	}

	public function test_document_says_who_the_app_is() {
		$this->skip_without_dns();
		$client = $this->get_client();
		$this->assertSame( 'App', $client['name'] );
		$this->assertSame( 'example.com', $client['host'] );

		$args = $this->requests[0]['args'];
		$this->assertSame( 0, $args['redirection'] );
		$this->assertSame( 5, $args['timeout'] );
		$this->assertSame( WP_OAuth_Clients::MAX_DOCUMENT_SIZE + 1, $args['limit_response_size'] );
		$this->assertTrue( $args['reject_unsafe_urls'] );
		$this->assertStringNotContainsString( 'example.org', wp_json_encode( $args ), 'The host does not learn which site it is.' );

		$this->get_client();
		$this->assertCount( 1, $this->requests, 'The second time, it comes from the cache.' );
	}

	/**
	 * @dataProvider data_cache_headers
	 */
	public function test_document_is_kept_as_long_as_its_host_says( $header, $requests, $seconds ) {
		$this->skip_without_dns();
		$this->assertSame( $seconds, $this->call( 'get_cache_time', $header ) );
		$headers = '' === $header ? array() : array( 'cache-control' => $header );
		$this->get_client( 200, $headers );
		$this->assertIsArray( $this->get_client( 200, $headers ) );
		$this->assertCount( $requests, $this->requests );
	}

	public function data_cache_headers() {
		return array(
			'nothing'         => array( '', 1, HOUR_IN_SECONDS ),
			'max-age'         => array( 'public, max-age=60', 1, 60 ),
			'very long'       => array( 'max-age=99999999999999999999', 1, DAY_IN_SECONDS ),
			's-maxage'        => array( 's-maxage=5', 1, HOUR_IN_SECONDS ),
			'no-store'        => array( 'no-store', 2, 0 ),
			'no-store, later' => array( 'max-age=600, No-Store', 2, 0 ),
			'no-cache'        => array( 'no-cache', 2, 0 ),
			'max-age=0'       => array( 'max-age=0, must-revalidate', 2, 0 ),
		);
	}

	public function test_one_person_can_not_make_the_site_send_requests_all_the_time() {
		global $wpdb;
		$this->skip_without_dns();
		wp_set_current_user( 1 );
		$headers = array( 'cache-control' => 'no-store' );
		for ( $i = 0; $i < WP_OAuth_Clients::MAX_REQUESTS; $i++ ) {
			$this->assertIsArray( $this->get_client( 200, $headers, "https://example.com/client.json?$i" ) );
		}
		$this->assertSame( 'temporarily_unavailable', $this->get_client( 200, $headers )->get_error_code() );
		$this->assertCount( WP_OAuth_Clients::MAX_REQUESTS, $this->requests );
		if ( ! wp_using_ext_object_cache() ) {
			// The value and its timeout, no matter how many addresses.
			$this->assertSame( '2', $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->options WHERE option_name LIKE '%oauth_client_requests_%'" ) );
		}

		// Everybody else still can.
		wp_set_current_user( self::factory()->user->create() );
		$this->assertIsArray( $this->get_client( 200, $headers ) );
		wp_set_current_user( 1 );

		// The limit ends, also when the requests go on.
		$key               = 'oauth_client_requests_1';
		$requests          = get_transient( $key );
		$requests['until'] = time() - 1;
		set_transient( $key, $requests, 60 );
		$this->assertIsArray( $this->get_client( 200, $headers ) );
	}

	/**
	 * @dataProvider data_wrong_documents
	 */
	public function test_document_that_is_wrong_is_refused_and_not_cached( $answer, $status = 200 ) {
		$this->skip_without_dns();
		$this->answer = is_array( $answer ) ? $answer + $this->answer : $answer;
		$this->assertWPError( $this->get_client( $status ) );
		$this->get_client( $status );
		$this->assertCount( 2, $this->requests );
	}

	public function data_wrong_documents() {
		return array(
			'other ID'           => array( array( 'client_id' => 'https://other.example.com/client.json' ) ),
			'ID in upper case'   => array( array( 'client_id' => 'https://EXAMPLE.com/client.json' ) ),
			'redirect'           => array( array(), 302 ),
			'created'            => array( array(), 201 ),
			'not found'          => array( array(), 404 ),
			'no JSON'            => array( '<html>' ),
			'too large'          => array( array( 'x' => str_repeat( 'x', 5 * KB_IN_BYTES ) ) ),
			'no name'            => array( array( 'client_name' => ' ' ) ),
			'name is a list'     => array( array( 'client_name' => array( 'App' ) ) ),
			'no addresses'       => array( array( 'redirect_uris' => array() ) ),
			'only bad addresses' => array( array( 'redirect_uris' => array( 'javascript:alert(1)' ) ) ),
			'needs a key'        => array( array( 'token_endpoint_auth_method' => 'private_key_jwt' ) ),
			'needs a key, list'  => array( array( 'token_endpoint_auth_methods_supported' => array( 'private_key_jwt' ) ) ),
			'other grant'        => array( array( 'grant_types' => array( 'client_credentials' ) ) ),
		);
	}

	public function test_document_with_a_key_and_without_one_is_fine() {
		$this->skip_without_dns();
		$this->answer += array(
			'token_endpoint_auth_method'            => 'private_key_jwt',
			'token_endpoint_auth_methods_supported' => array( 'private_key_jwt', 'none' ),
		);
		$this->assertIsArray( $this->get_client() );
	}

	/**
	 * @dataProvider data_wrong_ids
	 */
	public function test_wrong_id_sends_no_request( $id ) {
		$this->assertWPError( $this->get_client( 200, array(), $id ) );
		$this->assertSame( array(), $this->requests );
	}

	public function data_wrong_ids() {
		return array(
			'http'               => array( 'http://example.com/client.json' ),
			'IP address'         => array( 'https://127.0.0.1/client.json' ),
			'IPv6 address'       => array( 'https://[::1]/client.json' ),
			'IP as a number'     => array( 'https://2130706433/client.json' ),
			'short IP'           => array( 'https://127.1/client.json' ),
			'hexadecimal IP'     => array( 'https://0x7f.0.0.1/client.json' ),
			'localhost'          => array( 'https://localhost/client.json' ),
			'dot at the end'     => array( 'https://example.com./client.json' ),
			'other port'         => array( 'https://example.com:8443/client.json' ),
			'user'               => array( 'https://user@example.com/client.json' ),
			'other host as user' => array( 'https://example.com:x@localhost/client.json' ),
			'fragment'           => array( 'https://example.com/client.json#x' ),
			'empty fragment'     => array( 'https://example.com/client.json#' ),
			'no path'            => array( 'https://example.com' ),
			'only a slash'       => array( 'https://example.com/' ),
			'dots'               => array( 'https://example.com/a/../client.json' ),
			'encoded dots'       => array( 'https://example.com/a/%2e%2E/client.json' ),
			'line break'         => array( "https://example.com/client.json\n" ),
			'space'              => array( 'https://example.com/a b' ),
			'host without DNS'   => array( 'https://does-not-exist.invalid/client.json' ),
			'nothing'            => array( '' ),
			'any text'           => array( 'app' ),
		);
	}

	/**
	 * @dataProvider data_ipv6
	 */
	public function test_only_public_ipv6_addresses( $address, $expected ) {
		$this->assertSame( $expected, $this->call( 'is_public_ipv6', $address ) );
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
		$this->assertSame( array(), $this->call( 'get_public_addresses', 'localhost' ) );
	}

	public function test_registration_creates_no_row() {
		// A site without keys in its configuration creates them the first time.
		wp_salt( 'auth' );
		$queries = array();
		$filter  = static function ( $query ) use ( &$queries ) {
			if ( ! str_starts_with( ltrim( $query ), 'SELECT' ) ) {
				$queries[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $filter );
		$response = $this->register( $this->answer );
		remove_filter( 'query', $filter );

		$this->assertSame( array(), $queries );
		$this->assertSame( 201, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 'none', $data['token_endpoint_auth_method'] );
		$this->assertArrayNotHasKey( 'client_secret', $data );

		$client = WP_OAuth_Clients::get( $data['client_id'] );
		$this->assertSame( 'App', $client['name'] );
		$this->assertSame( '', $client['host'] );
		$this->assertSame( $this->answer['redirect_uris'], $client['redirect_uris'] );
	}

	public function test_registration_can_not_be_changed_or_moved() {
		$id    = $this->register( $this->answer )->get_data()['client_id'];
		$parts = explode( '.', $id );
		$evil  = rtrim( strtr( base64_encode( '{"n":"App","r":["https://evil.example.com/"],"t":1}' ), '+/', '-_' ), '=' );
		$this->assertWPError( WP_OAuth_Clients::get( "wp.$evil.{$parts[2]}" ) );
		$this->assertWPError( WP_OAuth_Clients::get( "$id." ) );
		$this->assertWPError( WP_OAuth_Clients::get( substr( $id, 0, -1 ) ) );

		update_option( 'home', 'https://other.example.org' );
		$this->assertWPError( WP_OAuth_Clients::get( $id ) );
	}

	public function test_registration_keeps_only_safe_addresses() {
		$this->answer['redirect_uris'] = array( 'cursor://callback', 'https://app.example.com/callback', 'http://example.com/' );
		$this->assertSame( array( 'https://app.example.com/callback' ), $this->register( $this->answer )->get_data()['redirect_uris'] );
	}

	public function test_registration_that_is_wrong() {
		$this->assertSame( 'invalid_redirect_uri', $this->register( array( 'client_name' => 'App' ) )->get_data()['error'] );
		$this->assertSame( 'invalid_client_metadata', $this->register( array( 'redirect_uris' => array( 'https://example.com/' ) ) )->get_data()['error'] );
		$this->assertSame( 'invalid_client_metadata', $this->register( 'text' )->get_data()['error'] );

		$this->answer['redirect_uris'] = array_map( static fn( $i ) => "https://example.com/$i/" . str_repeat( 'x', 400 ), range( 1, 9 ) );
		$this->assertSame( 'invalid_client_metadata', $this->register( $this->answer )->get_data()['error'] );
	}

	/**
	 * @dataProvider data_redirect_uris
	 */
	public function test_redirect_uri_has_to_match( $registered, $requested, $expected ) {
		$this->assertSame( $expected, WP_OAuth_Clients::is_redirect_uri_of( array( 'redirect_uris' => array( $registered ) ), $requested ) );
	}

	public function data_redirect_uris() {
		$https = 'https://app.example.com/callback';
		return array(
			'same'                   => array( $https, $https, true ),
			'slash at the end'       => array( $https, "$https/", false ),
			'query'                  => array( $https, "$https?x=1", false ),
			'upper case'             => array( $https, 'https://app.example.com/Callback', false ),
			'port'                   => array( $https, 'https://app.example.com:8443/callback', false ),
			'other host'             => array( $https, 'https://app.example.com.evil.com/callback', false ),
			'nothing'                => array( $https, '', false ),
			'loopback, other port'   => array( 'http://127.0.0.1/callback', 'http://127.0.0.1:51234/callback', true ),
			'loopback, two ports'    => array( 'http://localhost:3000/callback', 'http://localhost:51234/callback', true ),
			'loopback, IPv6'         => array( 'http://[::1]/callback', 'http://[::1]:5/callback', true ),
			'loopback, other path'   => array( 'http://127.0.0.1/callback', 'http://127.0.0.1:51234/other', false ),
			'loopback, other name'   => array( 'http://127.0.0.1/callback', 'http://localhost/callback', false ),
			'loopback, host as user' => array( 'http://127.0.0.1/callback', 'http://127.0.0.1:80@evil.com/callback', false ),
			'loopback, longer host'  => array( 'http://localhost/callback', 'http://localhost.evil.com/callback', false ),
			'loopback for https'     => array( 'https://localhost/callback', 'https://localhost:5/callback', false ),
			'app with a domain'      => array( 'com.example.app:/done', 'com.example.app:/done', true ),
			'app without a domain'   => array( 'example://done', 'example://done', false ),
			'script'                 => array( 'javascript:alert(1)', 'javascript:alert(1)', false ),
			'data'                   => array( 'data:text/html,x', 'data:text/html,x', false ),
			'http'                   => array( 'http://example.com/', 'http://example.com/', false ),
			'user'                   => array( 'https://a@example.com/', 'https://a@example.com/', false ),
			'fragment'               => array( 'https://example.com/#x', 'https://example.com/#x', false ),
			'line break'             => array( "https://example.com/\n", "https://example.com/\n", false ),
			'backslash'              => array( 'https://example.com\\@evil.com/', 'https://example.com\\@evil.com/', false ),
		);
	}

	/**
	 * @dataProvider data_names
	 */
	public function test_name_can_not_pretend_to_be_something_else( $name, $expected ) {
		$this->assertSame( $expected, $this->call( 'clean_name', $name ) );
	}

	public function data_names() {
		return array(
			'markup'         => array( '<b>App</b><script>x</script>', 'App' ),
			'lines'          => array( "App\n\nFrom wordpress.org", 'App From wordpress.org' ),
			'direction'      => array( "App \u{202E}gro.sserpdrow", 'App gro.sserpdrow' ),
			'no width'       => array( "A\u{200B}p\u{FEFF}p", 'App' ),
			'only invisible' => array( "\u{200B}\u{2028}", '' ),
			'long'           => array( str_repeat( 'ä', 100 ), str_repeat( 'ä', 60 ) ),
			'broken'         => array( "App\xFF", '' ),
		);
	}

	private function get_params( $params = array() ) {
		return wp_get_oauth_consent_params(
			$params + array(
				'response_type'         => 'code',
				'client_id'             => $this->register( $this->answer )->get_data()['client_id'],
				'redirect_uri'          => 'https://app.example.com/callback',
				'code_challenge'        => 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
				'code_challenge_method' => 'S256',
				'scope'                 => 'read write manage openid',
				'state'                 => 'a&b=c',
				'resource'              => 'https://example.org/wp-json/',
			)
		);
	}

	/**
	 * @dataProvider data_roles
	 */
	public function test_question_only_has_what_the_user_can_allow( $role, $scope, $expected ) {
		$user    = self::factory()->user->create_and_get( array( 'role' => $role ) );
		$request = wp_validate_oauth_consent( $this->get_params( array( 'scope' => $scope ) ), $user );
		$this->assertSame( $expected, $request['scopes'] );
	}

	public function data_roles() {
		return array(
			'administrator'                  => array( 'administrator', 'read write manage', array( 'read', 'write', 'manage' ) ),
			'editor'                         => array( 'editor', 'read write manage', array( 'read', 'write' ) ),
			'subscriber'                     => array( 'subscriber', 'read write manage', array( 'read' ) ),
			'app that only reads'            => array( 'administrator', 'read', array( 'read' ) ),
			'app that says nothing'          => array( 'administrator', '', array( 'read' ) ),
			'app that needs nothing we know' => array( 'administrator', 'openid admin', array( 'read' ) ),
		);
	}

	/**
	 * @dataProvider data_wrong_requests
	 */
	public function test_error_has_a_link_only_when_the_address_is_right( $params, $code, $has_link ) {
		$user  = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$error = wp_validate_oauth_consent( $this->get_params( $params ), $user );
		$this->assertWPError( $error );
		$this->assertSame( $code, $error->get_error_code() );
		if ( ! $has_link ) {
			$this->assertNull( $error->get_error_data() );
			return;
		}
		$this->assertSame(
			"https://app.example.com/callback?error=$code&state=a%26b%3Dc&iss=https%3A%2F%2Fexample.org%2Fwp-json%2Fwp-oauth%2Fv1",
			$error->get_error_data()['url']
		);
	}

	public function data_wrong_requests() {
		return array(
			'unknown app'     => array( array( 'client_id' => 'x' ), 'invalid_client', false ),
			'no app'          => array( array( 'client_id' => '' ), 'invalid_client', false ),
			'other address'   => array( array( 'redirect_uri' => 'https://evil.example.com/' ), 'invalid_request', false ),
			'no address'      => array( array( 'redirect_uri' => '' ), 'invalid_request', false ),
			'other type'      => array( array( 'response_type' => 'token' ), 'unsupported_response_type', true ),
			'no challenge'    => array( array( 'code_challenge' => '' ), 'invalid_request', true ),
			'plain challenge' => array( array( 'code_challenge_method' => 'plain' ), 'invalid_request', true ),
			'no method'       => array( array( 'code_challenge_method' => '' ), 'invalid_request', true ),
			'no resource'     => array( array( 'resource' => '' ), 'invalid_target', true ),
			'other resource'  => array( array( 'resource' => 'https://example.com/wp-json/' ), 'invalid_target', true ),
		);
	}

	public function test_resource_with_another_server_can_not_be_allowed_here() {
		add_filter( 'wp_protected_resource_authorization_servers', static fn() => array( 'https://login.example.com' ) );
		$user = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$this->assertSame( 'invalid_target', wp_validate_oauth_consent( $this->get_params(), $user )->get_error_code() );
	}

	public function test_site_can_refuse_an_app() {
		add_filter( 'wp_oauth_client', static fn() => new WP_Error( 'invalid_client', 'Ask Ana first.' ) );
		$user = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$this->assertSame( 'Ask Ana first.', wp_validate_oauth_consent( $this->get_params(), $user )->get_error_message() );
	}

	public function test_nonce_is_only_for_this_request() {
		$one = wp_get_oauth_consent_nonce_action( $this->get_params( array( 'client_id' => 'a' ) ) );
		foreach ( array( 'client_id', 'redirect_uri', 'code_challenge', 'scope', 'state', 'resource' ) as $name ) {
			$this->assertNotSame( $one, wp_get_oauth_consent_nonce_action( $this->get_params( array( $name => 'b' ) + array( 'client_id' => 'a' ) ) ) );
		}
	}

	public function test_iss_is_the_issuer_of_the_metadata() {
		$metadata = wp_get_oauth_server_metadata();
		parse_str( wp_parse_url( wp_get_oauth_answer_url( 'https://app.example.com/callback?x=1', array( 'code' => 'c' ), '' ), PHP_URL_QUERY ), $query );
		$this->assertSame(
			array(
				'x'    => '1',
				'code' => 'c',
				'iss'  => $metadata['issuer'],
			),
			$query
		);
		$this->assertTrue( $metadata['authorization_response_iss_parameter_supported'] );
	}

	public function test_metadata_is_at_the_address_of_the_issuer() {
		$metadata = wp_get_oauth_server_metadata();
		$this->assertSame( 'https://example.org/wp-json/wp-oauth/v1', $metadata['issuer'] );
		$this->assertSame( array( 'S256' ), $metadata['code_challenge_methods_supported'] );
		$openid = rest_do_request( '/wp-oauth/v1/.well-known/openid-configuration' )->get_data();
		$this->assertSame( $metadata, array_intersect_key( $openid, $metadata ) );
		$this->assertSame( 'https://example.org/wp-json/wp-oauth/v1/keys', $openid['jwks_uri'] );
		$this->assertSame( array( 'keys' => array() ), rest_do_request( '/wp-oauth/v1/keys' )->get_data() );
		$this->assertSame( $metadata, _wp_get_oauth_well_known( 'oauth-authorization-server', '/wp-json/wp-oauth/v1' ) );
		$this->assertNull( _wp_get_oauth_well_known( 'oauth-authorization-server', '/other' ) );
	}

	/**
	 * @group ms-required
	 */
	public function test_user_of_another_site_can_not_connect_an_app() {
		$user = self::factory()->user->create_and_get();
		remove_user_from_blog( $user->ID, get_current_blog_id() );
		$this->assertSame( 'access_denied', wp_validate_oauth_consent( $this->get_params(), $user )->get_error_code() );
	}
}
