<?php
/**
 * MCP: WP_MCP_Server class
 *
 * @package WordPress
 * @subpackage MCP
 * @since 7.3.0
 */

/**
 * Speaks the Model Context Protocol: takes one message, and returns one answer.
 *
 * Version 2026-07-28 has no sessions: each request says its version and what the client can do. The versions before that
 * start with `initialize`. They work here without a session too, because nothing depends on one.
 *
 * What a tool, a resource and a prompt is comes from WP_MCP_Abilities.
 *
 * @since 7.3.0
 * @access private
 */
class WP_MCP_Server {

	/**
	 * The extensions that change what a client gets.
	 */
	const CLIENT_EXTENSIONS = array( WP_MCP_Skills::EXTENSION, WP_MCP_Views::EXTENSION );

	const VERSION         = '2026-07-28';
	const LEGACY_VERSIONS = array( '2025-11-25', '2025-06-18' );

	const PARSE_ERROR         = -32700;
	const INVALID_REQUEST     = -32600;
	const METHOD_NOT_FOUND    = -32601;
	const INVALID_PARAMS      = -32602;
	const INTERNAL_ERROR      = -32603;
	const HEADER_MISMATCH     = -32020;
	const MISSING_CAPABILITY  = -32021;
	const UNSUPPORTED_VERSION = -32022;

	/**
	 * The parameter that the header `Mcp-Name` repeats, for each method that has one.
	 */
	const NAMED_METHODS = array(
		'tools/call'     => 'name',
		'prompts/get'    => 'name',
		'resources/read' => 'uri',
		'tasks/get'      => 'taskId',
		'tasks/update'   => 'taskId',
		'tasks/cancel'   => 'taskId',
	);

	/**
	 * How long an answer of a person counts, in seconds.
	 */
	const ANSWER_LIFETIME = HOUR_IN_SECONDS;

	/**
	 * The headers `version`, `method`, `name` and `session` of the request, or null for each.
	 *
	 * @var array
	 */
	private $headers;

	/**
	 * The tools, resources and prompts.
	 *
	 * @var WP_MCP_Abilities
	 */
	private $abilities;

	/**
	 * The skills.
	 *
	 * @var WP_MCP_Skills
	 */
	private $skills;

	/**
	 * Whether the request has the version without sessions.
	 *
	 * @var bool
	 */
	private $is_modern = false;

	/**
	 * Whether this request started a session.
	 *
	 * @var bool
	 */
	private $has_session = false;

	/**
	 * What the client can do, as it says in the request.
	 *
	 * @var array
	 */
	private $client_capabilities = array();

	/**
	 * Constructor.
	 *
	 * @param array $headers        The headers of the request: `version`, `method`, `name` and `session`, or null for each.
	 * @param bool  $lists_all_tools Whether the list has all tools, for clients that search in it on their own.
	 */
	public function __construct( $headers = array(), $lists_all_tools = false ) {
		$this->headers   = $headers + array(
			'version' => null,
			'method'  => null,
			'name'    => null,
			'session' => null,
		);
		$this->abilities = new WP_MCP_Abilities( $lists_all_tools );
		$this->skills    = new WP_MCP_Skills();
	}

	/**
	 * Answers a message.
	 *
	 * @param mixed $message The message.
	 * @return array The status of the HTTP response, and the answer or null.
	 */
	public function handle( $message ) {
		$id = is_array( $message ) ? $message['id'] ?? null : null;
		if ( ! is_array( $message ) || '2.0' !== ( $message['jsonrpc'] ?? null ) || ( null !== $id && ! is_string( $id ) && ! is_int( $id ) ) ) {
			return array( 400, self::get_error_message( null, self::INVALID_REQUEST, 'Invalid request: send one JSON-RPC 2.0 message.' ) );
		}
		if ( ! isset( $message['method'] ) && ( isset( $message['result'] ) || isset( $message['error'] ) ) ) {
			return array( 202, null );
		}
		if ( ! is_string( $message['method'] ?? null ) || ! is_array( $message['params'] ?? array() ) ) {
			return array( 400, self::get_error_message( $id, self::INVALID_REQUEST, 'Invalid request.' ) );
		}
		if ( null === $id ) {
			return array( 202, null );
		}

		$method = $message['method'];
		$params = $message['params'] ?? array();
		try {
			$this->check_version( $method, $params );
			if ( $this->client_has( WP_MCP_Views::EXTENSION ) ) {
				$this->abilities->add_views();
			}
			if ( $this->has_tasks() ) {
				$this->abilities->add_tasks();
			}
			$result = $this->get_result( $method, $params );
		} catch ( WP_MCP_Exception $e ) {
			return array( $this->is_modern || $e->status > 400 ? $e->status : 200, self::get_error_message( $id, $e->getCode(), $e->getMessage(), $e->data ) );
		}

		if ( $this->is_modern ) {
			$result += array( 'resultType' => 'complete' );
			$result['_meta']['io.modelcontextprotocol/serverInfo'] = $this->get_server_info();
		}
		return array(
			200,
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'result'  => $result ? $result : new stdClass(),
			),
		);
	}

	/**
	 * Returns an error in the format of JSON-RPC.
	 *
	 * @param string|int|null $id      The ID of the request.
	 * @param int             $code    The code.
	 * @param string          $message The message.
	 * @param array|null      $data    Optional. More about it.
	 * @return array The answer.
	 */
	public static function get_error_message( $id, $code, $message, $data = null ) {
		$error = array(
			'code'    => $code,
			'message' => $message,
		);
		if ( null !== $data ) {
			$error['data'] = $data;
		}
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => $error,
		);
	}

	/**
	 * Whether a message can change something, so that a token needs the scope for that.
	 *
	 * @param array $message The message.
	 * @return bool Whether it can.
	 */
	public static function is_change( $message ) {
		if ( in_array( $message['method'] ?? null, array( 'tasks/update', 'tasks/cancel' ), true ) ) {
			return true;
		}
		$abilities = new WP_MCP_Abilities();
		$abilities->add_views();
		return is_string( $message['method'] ?? null ) && ! $abilities->is_read_only( $message['method'], (array) ( $message['params'] ?? array() ) );
	}

	/**
	 * Finds out the version of a request, and checks what that version needs.
	 *
	 * @param string $method The method.
	 * @param array  $params The parameters.
	 * @throws WP_MCP_Exception When something is missing or wrong.
	 */
	private function check_version( $method, $params ) {
		$meta    = is_array( $params['_meta'] ?? null ) ? $params['_meta'] : array();
		$version = $meta['io.modelcontextprotocol/protocolVersion'] ?? null;
		$header  = $this->headers['version'];

		if ( null === $version && self::VERSION !== $header && 'server/discover' !== $method ) {
			if ( null !== $header && ! in_array( $header, self::LEGACY_VERSIONS, true ) && 'initialize' !== $method ) {
				throw $this->get_version_error( $header );
			}
			$this->client_capabilities = 'initialize' === $method ? (array) ( $params['capabilities'] ?? array() ) : $this->read_session();
			return;
		}

		$this->is_modern = true;
		if ( ! is_string( $version ) || ! is_array( $meta['io.modelcontextprotocol/clientCapabilities'] ?? null ) ) {
			throw new WP_MCP_Exception( 'Invalid params: _meta needs io.modelcontextprotocol/protocolVersion and io.modelcontextprotocol/clientCapabilities.', self::INVALID_PARAMS );
		}
		if ( $version !== $header ) {
			throw new WP_MCP_Exception( 'Header mismatch: MCP-Protocol-Version has to be the same as in _meta.', self::HEADER_MISMATCH );
		}
		if ( self::VERSION !== $version ) {
			throw $this->get_version_error( $version );
		}
		if ( $method !== $this->headers['method'] ) {
			throw new WP_MCP_Exception( 'Header mismatch: Mcp-Method has to be the method of the request.', self::HEADER_MISMATCH );
		}
		$name = self::NAMED_METHODS[ $method ] ?? null;
		if ( $name && self::decode_header( $this->headers['name'] ) !== ( $params[ $name ] ?? null ) ) {
			throw new WP_MCP_Exception( "Header mismatch: Mcp-Name has to be params.$name.", self::HEADER_MISMATCH );
		}
		$this->client_capabilities = $meta['io.modelcontextprotocol/clientCapabilities'];
	}

	/**
	 * Returns the error for a version that the server does not have.
	 *
	 * @param string $version The version.
	 * @return WP_MCP_Exception The error.
	 */
	private function get_version_error( $version ) {
		return new WP_MCP_Exception(
			'Unsupported protocol version.',
			self::UNSUPPORTED_VERSION,
			array(
				'supported' => array_merge( array( self::VERSION ), self::LEGACY_VERSIONS ),
				'requested' => $version,
			)
		);
	}

	/**
	 * Decodes a header. Values that a header can not have are sent as `=?base64?…?=`.
	 *
	 * @param string|null $value The header.
	 * @return string|null The value, or null when it is not there or can not be read.
	 */
	private static function decode_header( $value ) {
		if ( null !== $value && preg_match( '/^=\?base64\?(.*)\?=$/', $value, $matches ) ) {
			$decoded = base64_decode( $matches[1], true );
			return false === $decoded ? null : $decoded;
		}
		return $value;
	}

	/**
	 * Runs a method.
	 *
	 * @param string $method The method.
	 * @param array  $params The parameters.
	 * @return array The result.
	 * @throws WP_MCP_Exception When there is no such method, or it does not work.
	 */
	private function get_result( $method, $params ) {
		if ( ! $this->is_modern ) {
			switch ( $method ) {
				case 'initialize':
					return $this->initialize( $params );
				case 'ping':
					return array();
			}
		}
		switch ( $method ) {
			case 'server/discover':
				return $this->cacheable(
					array(
						'supportedVersions' => array_merge( array( self::VERSION ), self::LEGACY_VERSIONS ),
						'capabilities'      => $this->get_capabilities(),
						'instructions'      => $this->abilities->get_instructions(),
					)
				);
			case 'tools/list':
				return $this->get_page( 'tools', $this->get_tools(), $params );
			case 'tools/call':
				return $this->call_tool( $params );
			case 'resources/list':
				return $this->get_page( 'resources', array_merge( $this->skills->get_resources(), $this->abilities->get_resources() ), $params );
			case 'resources/templates/list':
				return $this->get_page( 'resourceTemplates', $this->abilities->get_resource_templates(), $params );
			case 'resources/read':
				return $this->read_resource( $params );
			case 'resources/directory/read':
				return $this->cacheable( array( 'resources' => $this->require_result( $this->skills->get_directory( $this->get_uri( $params ) ), $params ) ) );
			case 'skills/list':
				return $this->get_page( 'skills', $this->skills->get_all(), $params );
			case 'skills/get':
				return $this->cacheable( array( 'skill' => $this->require_result( $this->skills->get( $this->get_uri( $params ) ), $params ) ) );
			case 'prompts/list':
				return $this->get_page( 'prompts', $this->abilities->get_prompts(), $params );
			case 'prompts/get':
				return $this->get_prompt( $params );
			case 'tasks/get':
			case 'tasks/update':
			case 'tasks/cancel':
				return $this->handle_task( $method, $params );
			case 'completion/complete':
				return array( 'completion' => array( 'values' => $this->abilities->get_completions( (array) ( $params['ref'] ?? array() ), (array) ( $params['argument'] ?? array() ) ) ) );
		}
		throw new WP_MCP_Exception( "Method not found: $method", self::METHOD_NOT_FOUND, null, 404 );
	}

	/**
	 * Starts a conversation in the versions before 2026-07-28.
	 *
	 * @param array $params The parameters.
	 * @return array The result.
	 */
	private function initialize( $params ) {
		$version           = $params['protocolVersion'] ?? null;
		$this->has_session = true;
		return array(
			'protocolVersion' => in_array( $version, self::LEGACY_VERSIONS, true ) ? $version : self::LEGACY_VERSIONS[0],
			'capabilities'    => $this->get_capabilities(),
			'serverInfo'      => $this->get_server_info(),
			'instructions'    => $this->abilities->get_instructions(),
		);
	}

	/**
	 * Returns the ID of a session for the versions before 2026-07-28, after `initialize`.
	 *
	 * Only this first request says what the client can do. Nothing is stored for that: it is in the ID, which the client sends
	 * with each request.
	 *
	 * @return string|null The ID, or null when there is no session.
	 */
	public function get_session_id() {
		if ( $this->is_modern || ! $this->has_session ) {
			return null;
		}
		return implode( '', array_map( fn( $name ) => $this->client_has( $name ) ? '1' : '0', self::CLIENT_EXTENSIONS ) ) . '-' . wp_generate_uuid4();
	}

	/**
	 * Reads what the client can do from the ID of its session.
	 *
	 * @return array The capabilities.
	 */
	private function read_session() {
		$extensions = array();
		foreach ( self::CLIENT_EXTENSIONS as $index => $name ) {
			if ( '1' === ( $this->headers['session'][ $index ] ?? '' ) ) {
				$extensions[ $name ] = array();
			}
		}
		return array( 'extensions' => $extensions );
	}

	/**
	 * Returns what the server can do.
	 *
	 * @return array The capabilities.
	 */
	private function get_capabilities() {
		$extensions = array(
			WP_MCP_Skills::EXTENSION => array( 'directoryRead' => true ),
			WP_MCP_Views::EXTENSION  => new stdClass(),
		);
		if ( $this->is_modern ) {
			$extensions[ WP_MCP_Tasks::EXTENSION ] = new stdClass();
		}
		return array(
			'tools'       => new stdClass(),
			'resources'   => new stdClass(),
			'prompts'     => new stdClass(),
			'completions' => new stdClass(),
			'extensions'  => $extensions,
		);
	}

	/**
	 * Whether the client can wait for tasks. They need the version without sessions.
	 *
	 * @return bool Whether it can.
	 */
	private function has_tasks() {
		return $this->is_modern && $this->client_has( WP_MCP_Tasks::EXTENSION );
	}

	/**
	 * Returns the state of a task, or gives it answers, or stops it.
	 *
	 * @param string $method The method.
	 * @param array  $params The parameters.
	 * @return array The result.
	 * @throws WP_MCP_Exception When there is no such task, or the client does not know tasks.
	 */
	private function handle_task( $method, $params ) {
		if ( ! $this->is_modern ) {
			throw new WP_MCP_Exception( "Method not found: $method", self::METHOD_NOT_FOUND, null, 404 );
		}
		if ( ! $this->has_tasks() ) {
			throw new WP_MCP_Exception(
				'Missing required client capability: ' . WP_MCP_Tasks::EXTENSION,
				self::MISSING_CAPABILITY,
				array( 'requiredCapabilities' => array( 'extensions' => array( WP_MCP_Tasks::EXTENSION => new stdClass() ) ) )
			);
		}
		$run = WP_MCP_Tasks::get_run( $params );
		if ( 'tasks/cancel' === $method ) {
			// One that is over stays as it is.
			$run->cancel();
			return array();
		}
		if ( 'tasks/update' === $method ) {
			WP_MCP_Tasks::answer( $run, (array) ( $params['inputResponses'] ?? array() ) );
			return array();
		}

		if ( ! $run->is_over() ) {
			wp_work_on_run( $run, WP_MCP_Tasks::WORK_TIME );
		}
		$task = WP_MCP_Tasks::describe( $run );
		switch ( $task['status'] ) {
			case 'input_required':
				if ( isset( $this->client_capabilities['elicitation'] ) ) {
					return $task + array( 'inputRequests' => WP_MCP_Tasks::get_requests( $run ) );
				}
				$task['status']        = 'working';
				$task['statusMessage'] = 'It waits for an answer of the person, and this app can not ask them.';
				return $task;
			case 'completed':
				$result = $this->abilities->get_run_result( $run );
				return $task + array( 'result' => is_wp_error( $result ) ? $this->get_error_result( $result ) : $result );
			case 'failed':
				return $task + array(
					'error' => array(
						'code'    => self::INTERNAL_ERROR,
						'message' => implode( "\n", $run->result->get_error_messages() ),
					),
				);
		}
		return $task;
	}

	/**
	 * Returns an error of a tool, for the agent.
	 *
	 * @param WP_Error $error The error.
	 * @return array The result.
	 */
	private function get_error_result( $error ) {
		return array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => $this->abilities->get_error_text( $error ),
				),
			),
			'isError' => true,
		);
	}

	/**
	 * Returns a question for the person in the format of the protocol.
	 *
	 * @param array $question The `message`, the `fields` and which are `required`. See wp_ask_person().
	 * @return array The request.
	 */
	public static function get_question_request( $question ) {
		return array(
			'method' => 'elicitation/create',
			'params' => array(
				'mode'            => 'form',
				'message'         => $question['message'],
				'requestedSchema' => array(
					'type'       => 'object',
					'properties' => (object) $question['fields'],
				) + ( $question['required'] ? array( 'required' => $question['required'] ) : array() ),
			),
		);
	}

	/**
	 * Returns the name of the server: that of the site, so that people with several can tell them apart.
	 *
	 * @return array The information.
	 */
	private function get_server_info() {
		return array(
			'name'       => sanitize_title( (string) wp_parse_url( home_url(), PHP_URL_HOST ) . '-' . (string) wp_parse_url( home_url(), PHP_URL_PATH ), 'wordpress' ),
			'title'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'version'    => wp_get_wp_version(),
			'websiteUrl' => home_url( '/' ),
		);
	}

	/**
	 * Says how long a client can keep a result. It depends on the user, so nothing in between can share it.
	 *
	 * @param array $result  The result.
	 * @param int   $seconds Optional. How long. Default 5 minutes.
	 * @return array The result.
	 */
	private function cacheable( $result, $seconds = 5 * MINUTE_IN_SECONDS ) {
		return $this->is_modern ? $result + array(
			'ttlMs'      => $seconds * 1000,
			'cacheScope' => 'private',
		) : $result;
	}

	/**
	 * Returns a list. It is always complete, so there are no pages and no cursor is right.
	 *
	 * @param string $key    The name of the list in the result.
	 * @param array  $items  The items.
	 * @param array  $params The parameters.
	 * @return array The result.
	 * @throws WP_MCP_Exception When there is a cursor.
	 */
	private function get_page( $key, $items, $params ) {
		if ( isset( $params['cursor'] ) ) {
			throw new WP_MCP_Exception( 'Invalid cursor.', self::INVALID_PARAMS );
		}
		return $this->cacheable( array( $key => $items ) );
	}

	/**
	 * Whether the client says that it knows an extension.
	 *
	 * @param string $name The name of the extension.
	 * @return bool Whether it does.
	 */
	private function client_has( $name ) {
		return isset( $this->client_capabilities['extensions'][ $name ] );
	}

	/**
	 * Returns the list of tools.
	 *
	 * @return array[] The tools.
	 */
	private function get_tools() {
		$tools = $this->abilities->get_tools();
		$skill = $this->client_has( WP_MCP_Skills::EXTENSION ) ? null : $this->skills->get_tool();
		return $skill ? array_merge( array( $skill ), $tools ) : $tools;
	}

	/**
	 * Returns the address in the parameters.
	 *
	 * @param array $params The parameters.
	 * @return string The address.
	 * @throws WP_MCP_Exception When there is none.
	 */
	private function get_uri( $params ) {
		if ( ! is_string( $params['uri'] ?? null ) ) {
			throw new WP_MCP_Exception( 'Invalid params: uri has to be a string.', self::INVALID_PARAMS );
		}
		return $params['uri'];
	}

	/**
	 * Returns a result, when there is one.
	 *
	 * @param array|null $result The result.
	 * @param array      $params The parameters, with the address that it is for.
	 * @return array The result.
	 * @throws WP_MCP_Exception When there is none.
	 */
	private function require_result( $result, $params ) {
		if ( null === $result ) {
			throw new WP_MCP_Exception( 'Not found: ' . $params['uri'], self::INVALID_PARAMS, array( 'uri' => $params['uri'] ) );
		}
		return $result;
	}

	/**
	 * Runs a tool.
	 *
	 * @param array $params The parameters.
	 * @return array The result.
	 * @throws WP_MCP_Exception When there is no such tool.
	 */
	private function call_tool( $params ) {
		$name      = $params['name'] ?? null;
		$arguments = $params['arguments'] ?? array();
		if ( ! is_string( $name ) || ! is_array( $arguments ) ) {
			throw new WP_MCP_Exception( 'Invalid params: name has to be a string, and arguments an object.', self::INVALID_PARAMS );
		}
		if ( WP_MCP_Skills::TOOL !== $name && ! $this->abilities->has_tool( $name ) ) {
			throw new WP_MCP_Exception( "Unknown tool: $name", self::INVALID_PARAMS );
		}
		return $this->with_answers(
			$params,
			array( 'tools/call', $name, $arguments ),
			function () use ( $name, $arguments ) {
				return WP_MCP_Skills::TOOL === $name ? $this->abilities->get_text_result( $this->skills->run_tool( $arguments ) ) : $this->abilities->call_tool( $name, $arguments );
			},
			function ( $error ) {
				return $this->get_error_result( $error );
			}
		);
	}

	/**
	 * Reads a resource.
	 *
	 * @param array $params The parameters.
	 * @return array The result.
	 * @throws WP_MCP_Exception When there is no such resource.
	 */
	private function read_resource( $params ) {
		$uri   = $this->get_uri( $params );
		$skill = $this->skills->read( $uri );
		if ( $skill ) {
			return $this->cacheable( $skill );
		}
		$result = $this->with_answers(
			$params,
			array( 'resources/read', $uri ),
			function () use ( $uri ) {
				return $this->abilities->read_resource( $uri );
			},
			function ( $error ) use ( $uri ) {
				$is_missing = 'mcp_not_found' === $error->get_error_code();
				throw new WP_MCP_Exception( $is_missing ? 'Resource not found' : $error->get_error_message(), $is_missing && ! $this->is_modern ? -32002 : self::INVALID_PARAMS, array( 'uri' => $uri ) );
			}
		);
		return isset( $result['contents'] ) ? $this->cacheable( $result, 0 ) : $result;
	}

	/**
	 * Returns a prompt.
	 *
	 * @param array $params The parameters.
	 * @return array The result.
	 * @throws WP_MCP_Exception When there is no such prompt.
	 */
	private function get_prompt( $params ) {
		$name      = $params['name'] ?? null;
		$arguments = $params['arguments'] ?? array();
		if ( ! is_string( $name ) || ! is_array( $arguments ) ) {
			throw new WP_MCP_Exception( 'Invalid params: name has to be a string, and arguments an object.', self::INVALID_PARAMS );
		}
		return $this->with_answers(
			$params,
			array( 'prompts/get', $name, $arguments ),
			function () use ( $name, $arguments ) {
				return $this->abilities->get_prompt( $name, $arguments );
			},
			static function ( $error ) {
				throw new WP_MCP_Exception( $error->get_error_message(), self::INVALID_PARAMS );
			}
		);
	}

	/**
	 * Runs something that can ask the person, with the answers that are in the request.
	 *
	 * The server remembers nothing between the question and the answer. What it has to know is in `requestState`, which
	 * the client sends back. It is signed, and only counts once, for the same user, connection and call, for one hour.
	 *
	 * @param array    $params      The parameters of the request.
	 * @param array    $call        What the answers are for: the method, the name and the arguments.
	 * @param callable $callback    Returns the result or an error.
	 * @param callable $error_callback Makes the result of an error.
	 * @return array The result.
	 */
	private function with_answers( $params, $call, $callback, $error_callback ) {
		$answers = $this->is_modern ? $this->read_answers( $params, $call ) : array();
		$filter  = static function ( $answer, $question ) use ( $answers ) {
			return $answers[ $question['key'] ] ?? $answer;
		};
		add_filter( 'wp_ask_person_answer', $filter, 10, 2 );
		try {
			$result = $callback();
		} finally {
			// Also when a tool throws. Otherwise, the answers would count for what runs next.
			remove_filter( 'wp_ask_person_answer', $filter, 10 );
		}

		if ( ! is_wp_error( $result ) ) {
			return $result;
		}
		if ( 'person_needed' !== $result->get_error_code() ) {
			return $error_callback( $result );
		}

		$requests = array();
		foreach ( $result->get_all_error_data( 'person_needed' ) as $data ) {
			$question = $data['question'];
			if ( ! $this->is_modern || ! isset( $this->client_capabilities['elicitation'] ) ) {
				return $error_callback( $result );
			}
			$requests[ $question['key'] ] = self::get_question_request( $question );
		}
		return array(
			'resultType'    => 'input_required',
			'inputRequests' => $requests,
			'requestState'  => $this->sign(
				array(
					'user'    => get_current_user_id(),
					'app'     => $this->get_connection(),
					// Two questions of the same call are never the same state.
					'id'      => wp_generate_uuid4(),
					'until'   => time() + self::ANSWER_LIFETIME,
					'call'    => $this->get_digest( $call ),
					'asked'   => array_keys( $requests ),
					'answers' => $answers,
				)
			),
		);
	}

	/**
	 * Reads the answers of a request: the ones that it brings, and the earlier ones in its state.
	 *
	 * @param array $params The parameters.
	 * @param array $call   What the answers are for.
	 * @return array The answers by the key of the question.
	 * @throws WP_MCP_Exception When the state is not one that this server made for this call.
	 */
	private function read_answers( $params, $call ) {
		if ( ! isset( $params['requestState'] ) ) {
			// Without the state, nothing says that somebody was asked.
			return array();
		}
		$parts = is_string( $params['requestState'] ) ? explode( '.', $params['requestState'] ) : array();
		$state = 2 === count( $parts ) && hash_equals( $this->get_signature( $parts[0] ), $parts[1] ) ? json_decode( base64_decode( strtr( $parts[0], '-_', '+/' ) ), true ) : null;
		if ( ! $state || get_current_user_id() !== $state['user'] || $this->get_connection() !== $state['app'] || $this->get_digest( $call ) !== $state['call'] ) {
			throw new WP_MCP_Exception( 'Invalid requestState. Call again without it.', self::INVALID_PARAMS );
		}
		$used = 'mcp_state_' . md5( $state['id'] );
		if ( $state['until'] < time() || get_transient( $used ) ) {
			// The person has to agree again.
			return array();
		}
		set_transient( $used, 1, self::ANSWER_LIFETIME );
		$new = array_filter( (array) ( $params['inputResponses'] ?? array() ), 'is_array' );
		return array_intersect_key( $new, array_flip( $state['asked'] ) ) + $state['answers'];
	}

	/**
	 * Returns a text that only this server can make, with some data in it.
	 *
	 * @param array $data The data.
	 * @return string The text.
	 */
	private function sign( $data ) {
		$text = rtrim( strtr( base64_encode( wp_json_encode( $data ) ), '+/', '-_' ), '=' );
		return $text . '.' . $this->get_signature( $text );
	}

	/**
	 * Returns the signature of a text.
	 *
	 * @param string $text The text.
	 * @return string The signature.
	 */
	private function get_signature( $text ) {
		return wp_hash( "mcp|$text", 'nonce', 'sha256' );
	}

	/**
	 * Returns what the app of the request has logged in with, so that no other one can use the answers.
	 *
	 * @return string The connection, or the ID of the application password. Empty for someone in a browser.
	 */
	private function get_connection() {
		$token = wp_get_current_access_token();
		return $token ? hash( 'sha256', wp_json_encode( array( $token['issuer'] ?? '', $token['connection'] ?? '', $token['client'] ?? '' ) ) ) : (string) rest_get_authenticated_app_password();
	}

	/**
	 * Returns a short text that is only the same for the same call.
	 *
	 * @param array $call The method, the name and the arguments.
	 * @return string The digest.
	 */
	private function get_digest( $call ) {
		return hash( 'sha256', wp_json_encode( $call ) );
	}
}
