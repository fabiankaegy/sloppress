<?php
/**
 * REST API: WP_REST_Notices_Controller class
 *
 * @package WordPress
 * @subpackage REST_API
 */

/**
 * The notices that stay until they are solved. See wp_create_notice().
 *
 * Someone who can manage options creates them for everyone with a capability. Others only create them for themselves.
 */
class WP_REST_Notices_Controller extends WP_REST_Controller {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = 'wp/v2';
		$this->rest_base = 'notices';
	}

	/**
	 * Registers the routes.
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			"/$this->rest_base",
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'get_items_permissions_check' ),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
		register_rest_route(
			$this->namespace,
			"/$this->rest_base/(?P<id>[\w.-]+/[\w./-]+)",
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'update_item_permissions_check' ),
					'args'                => $this->get_endpoint_args_for_item_schema( WP_REST_Server::CREATABLE ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'update_item_permissions_check' ),
					'args'                => array(
						'personal' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Checks whether the user can read notices. Each one also has a capability of its own.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error Whether the user can.
	 */
	public function get_items_permissions_check( $request ) {
		return is_user_logged_in() ? true : new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Returns the notices that the user sees.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response The response.
	 */
	public function get_items( $request ) {
		$items = array();
		foreach ( wp_get_notices() as $notice ) {
			$items[] = $this->prepare_response_for_collection( $this->prepare_item_for_response( $notice, $request ) );
		}
		return rest_ensure_response( $items );
	}

	/**
	 * Checks whether the user can create, change or remove a notice.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error Whether the user can.
	 */
	public function update_item_permissions_check( $request ) {
		$can_read = $this->get_items_permissions_check( $request );
		if ( true !== $can_read || $request['personal'] || current_user_can( 'manage_options' ) ) {
			return $can_read;
		}
		return new WP_Error( 'rest_cannot_edit', __( 'Sorry, you are only allowed to create notices for yourself.' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Creates a notice, or updates the one with the same ID.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response.
	 */
	public function update_item( $request ) {
		$options = array_filter(
			array_intersect_key( $request->get_params(), array_flip( array( 'id', 'details', 'actions', 'isDismissible', 'capability', 'kind', 'person', 'line' ) ) ),
			static fn( $value ) => null !== $value
		);
		// Only code on the server can add a button that sends a request. Others could let someone with more
		// permissions do something with one click.
		foreach ( $options['actions'] ?? array() as $index => $action ) {
			$options['actions'][ $index ] = array_intersect_key( $action, array_flip( array( 'label', 'url' ) ) );
		}
		$user = $request['personal'] ? get_current_user_id() : 0;
		wp_create_notice( $request['status'], $request['content'], $options + ( $user ? array( 'user' => $user ) : array() ) );

		$notice = _wp_get_stored_notices( $user )[ $request['id'] ] ?? null;
		return $notice
			? rest_ensure_response( $this->prepare_item_for_response( $notice, $request ) )
			: new WP_Error( 'rest_invalid_param', __( 'The notice could not be created.' ), array( 'status' => 400 ) );
	}

	/**
	 * Removes a notice.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response The response.
	 */
	public function delete_item( $request ) {
		return rest_ensure_response( array( 'deleted' => wp_remove_notice( $request['id'], $request['personal'] ? get_current_user_id() : 0 ) ) );
	}

	/**
	 * Prepares a notice for the response.
	 *
	 * @param array           $item    The notice.
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response The response.
	 */
	public function prepare_item_for_response( $item, $request ) {
		$item['personal'] = ! isset( $item['capability'] );
		$item['date']     = gmdate( 'Y-m-d\TH:i:s', $item['date'] );
		return rest_ensure_response( array_intersect_key( $item, $this->get_item_schema()['properties'] ) );
	}

	/**
	 * Returns the schema of a notice.
	 *
	 * @return array The schema.
	 */
	public function get_item_schema() {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'notice',
			'type'       => 'object',
			'properties' => array(
				'id'            => array(
					'description' => __( 'A name with a prefix, such as "my-plugin/key".' ),
					'type'        => 'string',
				),
				'status'        => array(
					'description' => __( 'How important it is.' ),
					'type'        => 'string',
					'enum'        => array( 'error', 'warning', 'info', 'success' ),
					'default'     => 'info',
				),
				'content'       => array(
					'description' => __( 'What happened, as plain text.' ),
					'type'        => 'string',
					'required'    => true,
				),
				'details'       => array(
					'description' => __( 'What it means, as plain text.' ),
					'type'        => 'string',
				),
				'actions'       => array(
					'description' => __( 'What the user can do.' ),
					'type'        => 'array',
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'label' => array(
								'type'     => 'string',
								'required' => true,
							),
							'url'   => array(
								'type'     => 'string',
								'required' => true,
							),
						),
					),
				),
				'kind'          => array(
					'description' => __( 'The kind of notification, when it waits for someone.' ),
					'type'        => 'string',
				),
				'person'        => array(
					'description' => __( 'The name of the person who waits.' ),
					'type'        => 'string',
				),
				'line'          => array(
					'description' => __( 'What helps to decide, in a few words.' ),
					'type'        => 'string',
				),
				'isDismissible' => array(
					'description' => __( 'Whether the user can close it.' ),
					'type'        => 'boolean',
				),
				'capability'    => array(
					'description' => __( 'The capability that someone needs to see it.' ),
					'type'        => array( 'string', 'array' ),
					'items'       => array( 'type' => array( 'string', 'integer' ) ),
				),
				'personal'      => array(
					'description' => __( 'Whether only the current user sees it.' ),
					'type'        => 'boolean',
					'default'     => false,
				),
				'date'          => array(
					'description' => __( 'When it was created or changed, as GMT.' ),
					'type'        => 'string',
					'format'      => 'date-time',
					'readonly'    => true,
				),
			),
		);
	}
}
