<?php
/**
 * REST API: WP_REST_Conversations_Controller class
 *
 * @package WordPress
 * @subpackage REST_API
 * @since 7.3.0
 */

/**
 * The conversations of a person with an assistant.
 *
 * Only a person who is logged in with a browser has them. For everybody else, also for an administrator and for an app of
 * the same person, a conversation does not exist. Answers to questions, live events and stopping are the ones of the run
 * of a turn, see WP_REST_Runs_Controller.
 *
 * @since 7.3.0
 *
 * @see WP_REST_Controller
 */
class WP_REST_Conversations_Controller extends WP_REST_Controller {

	/**
	 * Constructor.
	 *
	 * @since 7.3.0
	 */
	public function __construct() {
		$this->namespace = 'wp/v2';
		$this->rest_base = 'conversations';
	}

	/**
	 * Registers the routes.
	 *
	 * @since 7.3.0
	 */
	public function register_routes() {
		$message = array(
			'text'    => array(
				'description' => __( 'What the person says.' ),
				'type'        => 'string',
				'default'     => '',
			),
			'context' => array(
				'description'          => __( 'Where the person is.' ),
				'type'                 => 'object',
				'properties'           => array(
					'screen' => array( 'type' => 'string' ),
					'type'   => array( 'type' => 'string' ),
					'id'     => array( 'type' => array( 'integer', 'string' ) ),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'key'     => array(
				'description' => __( 'The same key again does nothing twice.' ),
				'type'        => 'string',
				'maxLength'   => 200,
				'required'    => true,
			),
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'check_person' ),
					'args'                => array(
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 50,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'check_person' ),
					'args'                => $message + array(
						'type' => array(
							'description' => __( 'Name of the run type.' ),
							'type'        => 'string',
							'default'     => 'core/assistant',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/export',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'export_items' ),
				'permission_callback' => array( $this, 'check_person' ),
				'args'                => array(
					'page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[0-9a-f-]{36})',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'check_person' ),
					'args'                => array(
						'before' => array(
							'description' => __( 'Only turns before the one with this ID.' ),
							'type'        => 'string',
							'format'      => 'uuid',
						),
					),
				),
				array(
					// Not PATCH: the same request changes nothing twice only because of its key.
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'check_person' ),
					'args'                => $message + array(
						'go_on' => array(
							'description' => __( 'Whether the last turn should go on after it was stopped or failed.' ),
							'type'        => 'boolean',
							'default'     => false,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'check_person' ),
				),
			)
		);
	}

	/**
	 * Checks if a person sent this with a browser.
	 *
	 * @since 7.3.0
	 *
	 * @return true|WP_Error Whether the request may go on.
	 */
	public function check_person() {
		return is_user_logged_in() && WP_Run_Owner::is_person()
			? true
			: new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Returns the conversations of the current user.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response The conversations, the newest first.
	 */
	public function get_items( $request ) {
		return $this->respond( WP_Conversation::get_list( $request['per_page'], ( $request['page'] - 1 ) * $request['per_page'] ) );
	}

	/**
	 * Returns conversations as a text, for a file that the person downloads.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response The `text` of this page, and whether there is `more`.
	 */
	public function export_items( $request ) {
		return $this->respond( WP_Conversation::export( $request['page'] ) );
	}

	/**
	 * Returns a conversation.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The conversation.
	 */
	public function get_item( $request ) {
		$conversation = WP_Conversation::get( $request['id'], $request['before'] );
		return $conversation ? $this->respond( $conversation ) : WP_Conversation::get_unknown_error();
	}

	/**
	 * Says something, in a new conversation or in the one of the address.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error What became of it.
	 */
	public function create_item( $request ) {
		$args = array(
			'context' => $request['context'],
			'key'     => $request['key'],
			// The browser that sent it opens the stream next.
			'watched' => true,
		);
		if ( isset( $request['id'] ) ) {
			$args += array(
				'conversation' => $request['id'],
				'go_on'        => $request['go_on'],
			);
		} else {
			$type = WP_Run_Types_Registry::get_instance()->get( $request['type'] );
			if ( ! $type || ! $type['show_in_rest'] ) {
				return new WP_Error( 'conversation_unknown_type', __( 'There is no such assistant.' ), array( 'status' => 400 ) );
			}
			$args['type'] = $request['type'];
		}

		$said = wp_say_in_conversation( $request['text'], $args );
		if ( is_wp_error( $said ) ) {
			return $said;
		}
		return $this->respond(
			array(
				'conversation' => $said['run']->conversation,
				'turn'         => $said['run']->id,
				'is_new'       => $said['is_new'],
				'state'        => WP_Conversation::get_state( $said['run']->state ),
			),
			$said['is_new'] ? 201 : 200
		);
	}

	/**
	 * Deletes a conversation for good.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error Whether it is gone.
	 */
	public function delete_item( $request ) {
		$deleted = WP_Conversation::delete( $request['id'] );
		return is_wp_error( $deleted ) ? $deleted : $this->respond( array( 'deleted' => true ) );
	}

	/**
	 * Returns an answer that nobody stores on the way.
	 *
	 * @since 7.3.0
	 *
	 * @param array<mixed> $data   The data.
	 * @param int          $status Optional. The status. Default 200.
	 */
	private function respond( array $data, int $status = 200 ): WP_REST_Response {
		$response = new WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
