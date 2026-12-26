<?php
/**
 * MCP: WP_REST_MCP_Controller class
 *
 * @package WordPress
 * @subpackage MCP
 * @since 7.3.0
 */

/**
 * The route of the MCP server: Streamable HTTP, with one JSON answer for each request.
 *
 * It keeps no sessions and opens no streams, so a request never holds a worker of PHP longer than its work takes.
 *
 * @since 7.3.0
 * @access private
 */
class WP_REST_MCP_Controller extends WP_REST_Controller {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = 'wp/v2';
		$this->rest_base = 'mcp';
	}

	/**
	 * Registers the route.
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			"/$this->rest_base",
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'handle' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => 'GET, DELETE',
					'callback'            => array( $this, 'refuse_method' ),
					'permission_callback' => '__return_true',
				),
			)
		);
		add_filter( 'rest_request_after_callbacks', array( $this, 'explain_invalid_json' ), 10, 3 );
	}

	/**
	 * Only people with an account can use the server. What they can do is up to each ability.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error Whether the request can go on.
	 */
	public function check_permission( $request ) {
		// A page in a browser could reach a server on the same computer or network. Its address gives that away.
		$origin = $request->get_header( 'origin' );
		if ( null !== $origin && ! self::is_own_origin( $origin ) && ! is_allowed_http_origin( $origin ) ) {
			return new WP_Error( 'mcp_forbidden_origin', __( 'Requests from this website are not allowed.' ), array( 'status' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'mcp_not_logged_in', __( 'You are not logged in. Connect with the account of a person on this site.' ), array( 'status' => 401 ) );
		}
		return true;
	}

	/**
	 * Whether a request comes from a page of this site. The list of allowed origins has no ports.
	 *
	 * @param string $origin The origin.
	 * @return bool Whether it does.
	 */
	private static function is_own_origin( $origin ) {
		return 0 === strpos( home_url( '/' ), $origin . '/' ) || 0 === strpos( site_url( '/' ), $origin . '/' );
	}

	/**
	 * Says which scope a token needs for a request.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return string 'read' or 'write'.
	 */
	public static function get_scope( $request ) {
		$message = $request->get_json_params();
		return is_array( $message ) && WP_MCP_Server::is_change( $message ) ? 'write' : 'read';
	}

	/**
	 * Answers a request.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response The answer.
	 */
	public function handle( $request ) {
		$headers = array();
		foreach ( array(
			'version' => 'mcp_protocol_version',
			'method'  => 'mcp_method',
			'name'    => 'mcp_name',
			'session' => 'mcp_session_id',
		) as $key => $name ) {
			$value           = $request->get_header( $name );
			$headers[ $key ] = null === $value ? null : trim( $value );
		}
		$server                  = new WP_MCP_Server( $headers, 'all' === $request->get_param( 'tools' ) );
		list( $status, $answer ) = $server->handle( $request->get_json_params() );
		$response                = new WP_REST_Response( $answer, $status );
		$response->header( 'Cache-Control', 'no-store' );
		$session_id = $server->get_session_id();
		if ( $session_id ) {
			$response->header( 'Mcp-Session-Id', $session_id );
		}
		return $response;
	}

	/**
	 * Refuses the methods that only servers with sessions or streams have.
	 *
	 * @return WP_REST_Response The answer.
	 */
	public function refuse_method() {
		return new WP_REST_Response(
			array(
				'code'    => 'mcp_method_not_allowed',
				'message' => __( 'This is an address for AI apps. They only send POST requests.' ),
				'data'    => array( 'status' => 405 ),
			),
			405,
			array( 'Allow' => 'POST' )
		);
	}

	/**
	 * Answers a body that is not JSON in the format of the protocol. The REST API refuses it before the callback runs.
	 *
	 * @param WP_REST_Response|WP_Error|mixed $response The answer.
	 * @param array                           $handler  The handler of the route.
	 * @param WP_REST_Request                 $request  The request.
	 * @return WP_REST_Response|WP_Error|mixed The answer.
	 */
	public function explain_invalid_json( $response, $handler, $request ) {
		if ( is_wp_error( $response ) && 'rest_invalid_json' === $response->get_error_code() && "/$this->namespace/$this->rest_base" === $request->get_route() ) {
			return new WP_REST_Response( WP_MCP_Server::get_error_message( null, -32700, 'Parse error' ), 400 );
		}
		return $response;
	}
}
