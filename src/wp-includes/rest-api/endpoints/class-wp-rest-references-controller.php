<?php
/**
 * REST API: WP_REST_References_Controller class
 *
 * @package WordPress
 * @subpackage REST_API
 * @since 7.3.0
 */

/**
 * Looks up the things that a model has put into its text, and does what a person chooses for them.
 * See `wp-includes/references.php`.
 *
 * Only for a person who is logged in with a browser. Apps have abilities.
 *
 * @since 7.3.0
 *
 * @see WP_REST_Controller
 */
class WP_REST_References_Controller extends WP_REST_Controller {

	/**
	 * Constructor.
	 *
	 * @since 7.3.0
	 */
	public function __construct() {
		$this->namespace = 'wp/v2';
		$this->rest_base = 'references';
	}

	/**
	 * Registers the routes.
	 *
	 * @since 7.3.0
	 */
	public function register_routes() {
		$conversation = array(
			'description' => __( 'The conversation that the text belongs to.' ),
			'type'        => 'string',
			'format'      => 'uuid',
			'required'    => true,
		);
		$reference    = array(
			'description' => __( 'The kind and the ID, such as page:149.' ),
			'type'        => 'string',
			'pattern'     => '^[a-z][a-z0-9/-]{0,60}:[A-Za-z0-9_-]{1,64}$',
		);

		register_rest_route(
			$this->namespace,
			"/$this->rest_base",
			array(
				// It changes nothing. There can be too many of them for an address.
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'get_items' ),
				'permission_callback' => array( $this, 'get_items_permissions_check' ),
				'args'                => array(
					'conversation' => $conversation,
					'references'   => array(
						'description' => __( 'What to look up.' ),
						'type'        => 'array',
						'items'       => $reference,
						'maxItems'    => 100,
						'required'    => true,
					),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			"/$this->rest_base/act",
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'act_on_item' ),
				'permission_callback' => array( $this, 'get_items_permissions_check' ),
				'args'                => array(
					'conversation' => $conversation,
					'reference'    => array( 'required' => true ) + $reference,
					'action'       => array(
						'description' => __( 'What to do.' ),
						'type'        => 'string',
						'enum'        => array( 'publish', 'decline', 'undo' ),
						'required'    => true,
					),
					'version'      => array(
						'description' => __( 'What the person has seen. When it is something else now, nothing happens.' ),
						'type'        => 'string',
						'default'     => '',
					),
					'is_confirmed' => array(
						'description' => __( 'Whether the person has agreed to the question of the first try.' ),
						'type'        => 'boolean',
						'default'     => false,
					),
				),
			)
		);
	}

	/**
	 * Checks whether a person asks.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error Whether it is one.
	 */
	public function get_items_permissions_check( $request ) {
		return is_user_logged_in() && ! wp_get_ability_callers()
			? true
			: new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Looks things up.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response The things, by their reference.
	 */
	public function get_items( $request ) {
		wp_load_assistant();
		return rest_ensure_response( (object) wp_resolve_references( array_unique( $request['references'] ), $request['conversation'] ) );
	}

	/**
	 * Does something, and returns how the thing is after that.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response.
	 */
	public function act_on_item( $request ) {
		wp_load_assistant();
		$result = wp_act_on_reference( $request['reference'], $request['conversation'], $request['action'], $request['version'], $request['is_confirmed'] );
		return is_wp_error( $result ) ? $result : rest_ensure_response(
			array(
				'reference' => wp_resolve_references( array( $request['reference'] ), $request['conversation'] )[ $request['reference'] ],
				'message'   => $result['message'],
				'question'  => $result['question'],
			)
		);
	}
}
