<?php

/**
 * Tests asking other services with connectors.
 *
 * @group connectors
 */
class Connectors_Services_Test extends WP_UnitTestCase {

	/** What the service answers, by path: an array for JSON, a number for a status, or an error. */
	private $service;

	/** The requests that the service got. */
	private $requests;

	public function set_up() {
		parent::set_up();
		$this->requests = array();
		$this->service  = array(
			'me'     => array( 'name' => 'Ana' ),
			'search' => array(
				'items' => array(
					array(
						'id'    => 'd1',
						'title' => 'Summer',
						'url'   => 'https://acme.example/d1',
					),
				),
			),
			'doc'    => array(
				'id'      => 'd1',
				'title'   => 'Summer',
				'url'     => 'https://acme.example/d1',
				'content' => '<p>Hello</p>',
			),
		);
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
		$this->register( 'acme' );
		wp_register_connector_use(
			'test/drafts',
			array(
				'label' => 'Drafts',
				'needs' => array( 'core/document-query', 'core/document-get' ),
			)
		);
	}

	public function tear_down() {
		foreach ( array( 'acme', 'harbor' ) as $id ) {
			if ( wp_is_connector_registered( $id ) ) {
				WP_Connector_Registry::get_instance()->unregister( $id );
			}
		}
		wp_unregister_connector_use( 'test/drafts' );
		parent::tear_down();
	}

	private function register( $id, $args = array(), $auth = array() ) {
		return WP_Connector_Registry::get_instance()->register(
			$id,
			$args + array(
				'name'           => ucfirst( $id ),
				'type'           => 'service',
				'api'            => "https://api.$id.example/v1/",
				'authentication' => $auth + array( 'method' => 'api_key' ),
				'test'           => static function ( $id ) {
					$me = wp_connector_request( $id, 'me' );
					return is_wp_error( $me ) ? $me : $me['name'];
				},
				'provides'       => array(
					'core/document-query' => static fn( $input, $id ) => wp_connector_request( $id, 'search', array( 'query' => array( 'q' => $input['search'] ?? '' ) ) ),
					'core/document-get'   => static fn( $input, $id ) => wp_connector_request( $id, 'doc' ),
				),
			)
		);
	}

	public function answer( $response, $args, $url ) {
		$this->requests[] = array( $url, $args );
		$path             = basename( wp_parse_url( $url, PHP_URL_PATH ) );
		$answer           = $this->service[ $path ] ?? 404;
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$status = is_int( $answer ) ? $answer : 200;
		if ( 'Bearer wrong' === $args['headers']['Authorization'] ) {
			$status = 401;
		}
		return array(
			'headers'  => array(
				'content-type' => 'application/json',
				'retry-after'  => '120',
			),
			'body'     => wp_json_encode( $answer ),
			'response' => array(
				'code'    => $status,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	private function get( $input = array( 'id' => 'd1' ) ) {
		return wp_ask_connector( 'test/drafts', 'core/document-get', $input );
	}

	public function test_an_ordinary_connector_does_not_change() {
		$registry  = WP_Connector_Registry::get_instance();
		$connector = $registry->register(
			'harbor',
			array(
				'name'           => 'Harbor',
				'type'           => 'mail',
				'authentication' => array( 'method' => 'api_key' ),
			)
		);

		$this->assertSame( array( 'name', 'description', 'type', 'authentication', 'plugin' ), array_keys( $connector ) );
		_wp_register_default_connector_settings();
		$this->assertArrayHasKey( 'connectors_mail_harbor_api_key', get_registered_settings() );
		$this->assertArrayNotHasKey( 'connectors_service_acme_api_key', get_registered_settings() );
		unregister_setting( 'connectors', 'connectors_mail_harbor_api_key' );
	}

	/**
	 * @dataProvider data_wrong_connectors
	 * @expectedIncorrectUsage WP_Connector_Registry::prepare_service
	 */
	public function test_a_wrong_connector_is_refused( $args, $auth = array() ) {
		$this->assertNull( $this->register( 'harbor', $args, $auth ) );
	}

	public static function data_wrong_connectors() {
		return array(
			'no test'                     => array( array( 'test' => null ) ),
			'not a callback'              => array( array( 'provides' => array( 'core/document-get' => 'nothing' ) ) ),
			'no address'                  => array( array( 'api' => array() ) ),
			'not encrypted'               => array( array( 'api' => 'http://api.harbor.example/' ) ),
			'a host that could go on'     => array( array( 'api' => 'https://api.harbor.example' ) ),
			'a user in the address'       => array( array( 'api' => 'https://api@harbor.example/' ) ),
			'a token that is no callback' => array( array(), array( 'token' => 'nothing' ) ),
		);
	}

	public function test_the_key_is_encrypted_and_in_no_setting() {
		$this->assertSame( 'none', wp_get_connector_state( 'acme' )['state'] );
		$this->assertTrue( wp_connect_connector( 'acme', ' a-secret-key ' ) );

		$this->assertStringNotContainsString( 'a-secret-key', serialize( get_option( 'wp_connector_acme' ) ) );
		$this->assertSame( 'Bearer a-secret-key', $this->requests[0][1]['headers']['Authorization'] );
		$state = wp_get_connector_state( 'acme' );
		$this->assertSame( array( 'connected', 'Ana', 'database' ), array( $state['state'], $state['account'], $state['source'] ) );
	}

	public function test_a_wrong_key_does_not_replace_a_good_one() {
		wp_connect_connector( 'acme', 'good' );
		$before = get_option( 'wp_connector_acme' );

		$this->assertWPError( wp_connect_connector( 'acme', 'wrong' ) );
		$this->assertSame( $before, get_option( 'wp_connector_acme' ) );
		$this->assertWPError( wp_connect_connector( 'acme', "good\r\nX-Other: 1" ) );
		$this->assertSame( $before, get_option( 'wp_connector_acme' ) );
	}

	public function test_a_key_that_can_not_be_stored_is_an_error() {
		$break  = static fn( $query ) => str_contains( $query, 'wp_connector_acme' ) && ! str_starts_with( $query, 'SELECT' ) ? 'SELECT 1 WHERE 1 = 0' : $query;
		add_filter( 'query', $break );
		$result = wp_connect_connector( 'acme', 'good' );
		remove_filter( 'query', $break );
		$this->assertSame( 'connector_not_stored', $result->get_error_code() );
		$this->assertSame( 'none', wp_get_connector_state( 'acme' )['state'] );
	}

	public function test_a_key_is_not_lost_when_the_service_is_down() {
		$this->service['me'] = new WP_Error( 'http_request_failed', 'Timeout' );

		$this->assertTrue( wp_connect_connector( 'acme', 'good' ) );
		$state = wp_get_connector_state( 'acme' );
		$this->assertSame( 'unchecked', $state['state'] );
		$this->assertStringContainsString( 'did not answer', $state['reason'] );

		$this->service['me'] = array( 'name' => 'Ana' );
		$this->assertTrue( wp_check_connector( 'acme' ) );
		$this->service['me'] = 500;
		$this->assertWPError( wp_check_connector( 'acme' ) );
		$this->assertSame( 'connected', wp_get_connector_state( 'acme' )['state'] );
	}

	public function test_new_secret_keys_of_the_site_do_not_lose_the_key() {
		wp_connect_connector( 'acme', 'good' );
		$salt = static fn( $salt, $scheme ) => "other-$scheme";
		add_filter( 'salt', $salt, 10, 2 );
		$this->assertSame( 'unreadable', wp_get_connector_state( 'acme' )['state'] );
		$this->requests = array();
		$this->assertSame( 'connector_not_connected', $this->get()->get_error_code() );
		$this->assertSame( array(), $this->requests );
		$this->assertArrayHasKey( 'core/connector/acme', _wp_get_stored_notices() );

		remove_filter( 'salt', $salt );
		$this->assertSame( 'connected', wp_get_connector_state( 'acme' )['state'] );
	}

	public function test_a_copy_of_the_site_does_not_use_the_connection() {
		wp_connect_connector( 'acme', 'good' );
		$this->requests = array();
		update_option( 'home', 'https://staging.example.org' );

		$this->assertSame( 'paused', wp_get_connector_state( 'acme' )['state'] );
		$this->assertSame( 'connector_not_connected', $this->get()->get_error_code() );
		$this->assertSame( array(), $this->requests );

		// Someone wants to use it here.
		wp_check_connector( 'acme' );
		$this->assertIsArray( $this->get() );
		// Encryption is no move.
		update_option( 'home', 'http://staging.example.org' );
		$this->assertSame( 'connected', wp_get_connector_state( 'acme' )['state'] );
	}

	public function test_a_refused_key_is_reported_once_and_not_used_again() {
		wp_connect_connector( 'acme', 'good' );
		$this->service['doc'] = 401;

		$this->assertSame( 'connector_refused', $this->get()->get_error_code() );
		$this->assertSame( 'refused', wp_get_connector_state( 'acme' )['state'] );
		$this->assertArrayHasKey( 'core/connector/acme', _wp_get_stored_notices() );
		$this->requests = array();
		$this->assertSame( 'connector_refused', $this->get()->get_error_code() );
		$this->assertSame( array(), $this->requests );

		$this->assertTrue( wp_connect_connector( 'acme', 'better' ) );
		$this->assertArrayNotHasKey( 'core/connector/acme', _wp_get_stored_notices() );
	}

	public function test_wordpress_never_picks_one_of_several_services() {
		$this->register( 'harbor' );
		$this->assertSame( 'none', wp_get_connector_of_use( 'test/drafts' )['problem'] );

		wp_connect_connector( 'acme', 'good' );
		$this->assertSame( 'acme', $this->get()['connector'] );

		wp_connect_connector( 'harbor', 'good' );
		$this->requests = array();
		$this->assertSame( 'connector_not_connected', $this->get()->get_error_code() );
		$this->assertSame( array(), $this->requests );

		$this->assertTrue( wp_choose_connector( 'test/drafts', 'harbor' ) );
		$this->assertSame( 'harbor', $this->get()['connector'] );

		// Nothing takes its place.
		wp_connect_connector( 'harbor', '' );
		$this->assertSame( 'gone', wp_get_connector_of_use( 'test/drafts' )['problem'] );
		$this->assertWPError( $this->get() );
		$this->assertFalse( wp_choose_connector( 'test/drafts', 'openai' ) );
	}

	public function test_the_key_only_goes_to_the_addresses_of_the_connector() {
		wp_connect_connector( 'acme', 'good' );
		$this->requests = array();
		$paths          = array( 'https://evil.example/', 'https://api.acme.example/v2/me', 'https://api.acme.example.evil.example/v1/', '../v2/me', 'a/%2e%2e/%2e%2e/me' );
		foreach ( $paths as $path ) {
			$this->setExpectedIncorrectUsage( 'wp_connector_request' );
			$this->assertWPError( wp_connector_request( 'acme', $path ), $path );
		}
		$this->assertSame( array(), $this->requests );

		wp_connector_request( 'acme', 'https://api.acme.example/v1/me' );
		$this->assertSame( 0, $this->requests[0][1]['redirection'] );
	}

	/**
	 * @expectedIncorrectUsage wp_connector_request
	 */
	public function test_a_connector_can_not_change_anything_with_other_methods() {
		wp_connect_connector( 'acme', 'good' );
		$this->requests = array();
		foreach ( array( 'PUT', 'PATCH', 'DELETE', 'post' ) as $method ) {
			$this->assertWPError( wp_connector_request( 'acme', 'me', array( 'method' => $method ) ) );
		}
		$this->assertSame( array(), $this->requests );
	}

	public function test_everyone_waits_when_the_service_says_so() {
		wp_connect_connector( 'acme', 'good' );
		$this->service['doc'] = 429;

		$error = $this->get();
		$this->assertSame( 'connector_try_later', $error->get_error_code() );
		$this->assertSame( 120, $error->get_error_data()['retry_after'] );
		$this->requests = array();
		$this->assertSame( 'connector_try_later', wp_ask_connector( 'test/drafts', 'core/document-query' )->get_error_code() );
		$this->assertSame( array(), $this->requests );
	}

	public function test_an_old_answer_is_better_than_none() {
		wp_connect_connector( 'acme', 'good' );
		$ask            = static fn( $args = array() ) => wp_ask_connector( 'test/drafts', 'core/document-query', array( 'search' => 'Sum' ), $args );
		$first          = $ask();
		$this->requests = array();
		$this->assertSame( $first, $ask() );
		$this->assertSame( array(), $this->requests );

		$ask( array( 'is_fresh' => true ) );
		$this->assertCount( 1, $this->requests );

		$this->service['search'] = 500;
		$this->assertSame( 'connector_failed', $ask( array( 'is_fresh' => true ) )->get_error_code() );
		$name           = _wp_get_connector_cache_key(
			'acme',
			'core/document-query',
			array(
				'search' => 'Sum',
				'limit'  => 20,
			)
		);
		$stored         = get_transient( $name );
		$stored['time'] = time() - HOUR_IN_SECONDS;
		set_transient( $name, $stored );
		$this->requests = array();
		$this->assertSame( 'Summer', $ask()['items'][0]['title'] );
		$this->assertCount( 1, $this->requests );

		// Another key can see other documents.
		wp_connect_connector( 'acme', 'other' );
		$this->assertWPError( $ask() );
	}

	public function test_a_wrong_answer_or_an_error_of_a_connector_is_an_error() {
		wp_connect_connector( 'acme', 'good' );
		$this->assertSame( 'connector_invalid', $this->get( array() )->get_error_code() );

		$this->service['doc'] = array( 'id' => 'd1' );
		$this->setExpectedIncorrectUsage( 'wp_ask_connector' );
		$this->assertSame( 'connector_failed', $this->get()->get_error_code() );

		WP_Connector_Registry::get_instance()->unregister( 'acme' );
		$this->register( 'acme', array( 'provides' => array_fill_keys( array( 'core/document-query', 'core/document-get' ), static fn() => throw new Exception( 'secret detail' ) ) ) );
		$log = array();
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- The text belongs there.
			static function ( $level, $text ) use ( &$log ) {
				$log[] = $text;
				return true;
			}
		);
		$error = $this->get();
		restore_error_handler();
		$this->assertSame( 'connector_failed', $error->get_error_code() );
		$this->assertStringNotContainsString( 'secret detail', $error->get_error_message() );
		$this->assertStringContainsString( 'secret detail', implode( $log ) );
	}

	/**
	 * @expectedIncorrectUsage wp_ask_connector
	 */
	public function test_a_use_can_only_ask_for_what_it_said() {
		wp_register_connector_use(
			'test/drafts',
			array(
				'label' => 'Drafts',
				'needs' => array( 'core/document-query' ),
			)
		);
		wp_connect_connector( 'acme', 'good' );
		$this->assertWPError( $this->get() );
	}

	public function test_a_token_is_made_from_the_key_once_and_again_when_it_ended() {
		$count = 0;
		$this->register(
			'harbor',
			array(),
			array(
				'is_file' => true,
				'token'   => static function ( $key ) use ( &$count ) {
					++$count;
					return "a\nfile" === $key
						? array(
							'token'      => "token-$count",
							'expires_in' => 3600,
						)
						: new WP_Error( 'connector_refused', 'No.' );
				},
			)
		);
		$this->assertWPError( wp_connect_connector( 'harbor', 'other' ) );
		$count = 0;
		$this->assertTrue( wp_connect_connector( 'harbor', "a\nfile" ) );
		wp_choose_connector( 'test/drafts', 'harbor' );
		$this->get();
		$this->assertSame( 1, $count );
		$this->assertSame( 'Bearer token-1', end( $this->requests )[1]['headers']['Authorization'] );

		$end = static fn( $response, $args ) => 'Bearer token-1' === $args['headers']['Authorization'] ? array( 'response' => array( 'code' => 401 ) ) + $response : $response;
		add_filter( 'pre_http_request', $end, 20, 2 );
		$this->assertIsArray( $this->get() );
		$this->assertSame( 2, $count );
		$this->assertSame( 'connected', wp_get_connector_state( 'harbor' )['state'] );
	}

	public function test_addresses_from_a_service_are_checked() {
		wp_connect_connector( 'acme', 'good' );
		$this->service['search']['items'][0]['url'] = 'javascript:alert(1)';
		$this->service['doc']['url']                = 'javascript:alert(1)';
		$this->service['doc']['files']              = array(
			array(
				'id'  => 'f1',
				'url' => 'file:///etc/passwd',
			),
		);

		$this->assertSame( '', wp_ask_connector( 'test/drafts', 'core/document-query' )['items'][0]['url'] );
		$document = $this->get();
		$this->assertSame( '', $document['url'] );
		$this->assertSame( '', $document['files'][0]['url'] );
	}

	/**
	 * @dataProvider data_html
	 */
	public function test_the_html_of_a_document_is_cleaned( $html, $expected ) {
		$this->assertSame( $expected, _wp_clean_connector_html( $html ) );
	}

	public static function data_html() {
		return array(
			'look'          => array( '<p class="a" style="color:red">A <span>b</span></p>', '<p>A b</p>' ),
			'scripts'       => array( '<p onclick="x()">A</p><script>alert(1)</script><style>p{}</style>', '<p>A</p>' ),
			'a script'      => array( '<a href="javascript:alert(1)">A</a>', '<a href="alert(1)">A</a>' ),
			'open elements' => array( '<ul><li><strong>A', '<ul><li><strong>A</strong></li></ul>' ),
			'an address'    => array( '<img src="https://a.example/b.png" data-file="b" alt="B">', '<img alt="B" data-file="b">' ),
			'a to-do'       => array( '<ul><li data-checked="true">A</li></ul>', '<ul><li data-checked="true">A</li></ul>' ),
			'an embed'      => array( '<figure data-embed="https://v.example/1"></figure>', '<figure data-embed="https://v.example/1"></figure>' ),
			'a wrong embed' => array( '<figure data-embed="javascript:x"></figure>', '<figure></figure>' ),
			'code'          => array( '<pre><code data-language="php">&lt;b&gt;</code></pre>', "<pre>\n" . '<code data-language="php">&lt;b&gt;</code></pre>' ),
			'cells'         => array( '<table><tbody><tr><td colspan="2" width="9">A</td></tr></tbody></table>', '<table><tbody><tr><td colspan="2">A</td></tr></tbody></table>' ),
			'a frame'       => array( '<iframe src="https://a.example"></iframe><p>A</p>', '<p>A</p>' ),
		);
	}

	public function test_agents_get_the_abilities_only_with_a_service_and_with_rights() {
		$names = array( 'core/document-query', 'core/document-get' );
		_wp_register_default_connector_uses();
		$this->register_abilities();
		$this->assertFalse( wp_has_ability( $names[0] ) );
		$this->assertFalse( wp_has_ability_category( 'services' ) );

		$this->service['doc']['files'] = array(
			array(
				'id'  => 'f1',
				'url' => 'https://files.acme.example/f1?signature=1',
			),
		);
		wp_connect_connector( 'acme', 'good' );
		$this->register_abilities();
		$ability = wp_get_ability( $names[1] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertWPError( $ability->execute( array( 'id' => 'd1' ) ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$answer = $ability->execute( array( 'id' => 'd1' ) );
		$this->assertSame( '<p>Hello</p>', $answer['content'] );
		$this->assertNull( $answer['files'][0]['url'] );
		// This service has no folders.
		$this->assertSame( 'connector_invalid', wp_ask_connector( 'core/agents-documents', 'core/document-folder-query' )->get_error_code() );
		// Code of the site has it.
		$this->assertStringContainsString( 'signature', $this->get()['files'][0]['url'] );

		array_map( 'wp_unregister_ability', $names );
		wp_unregister_ability_category( 'services' );
	}

	private function register_abilities() {
		global $wp_current_filter;
		wp_get_abilities();
		if ( ! wp_has_ability_category( 'services' ) ) {
			$wp_current_filter[] = 'wp_abilities_api_categories_init';
			_wp_register_connector_ability_category();
			array_pop( $wp_current_filter );
		}
		$wp_current_filter[] = 'wp_abilities_api_init';
		_wp_register_connector_abilities();
		array_pop( $wp_current_filter );
	}

	public function test_the_addresses_of_a_document_are_clean() {
		$document = _wp_clean_connector_document(
			array(
				'title'      => 'x',
				'url'        => 'https://x.example',
				'content'    => '',
				'missing'    => array(
					array(
						'what' => 'x',
						'url'  => 'javascript:x()',
					),
				),
				'properties' => array(
					array(
						'name'  => 'x',
						'type'  => 'url',
						'value' => 'javascript:x()',
					),
				),
			)
		);
		$this->assertStringNotContainsString( 'javascript:', wp_json_encode( $document ) );
	}
}
