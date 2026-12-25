<?php
/**
 * REST API: WP_REST_Notifications_Controller class
 *
 * @package WordPress
 * @subpackage REST_API
 */

/**
 * What waits for the current user. See `wp-includes/notifications.php`.
 *
 * Everyone who is logged in can ask, and only gets what they can finish. To finish something, there are the routes
 * of the thing itself, with their own checks.
 */
class WP_REST_Notifications_Controller extends WP_REST_Controller {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = 'wp/v2';
		$this->rest_base = 'notifications';
	}

	/**
	 * Registers the routes.
	 */
	public function register_routes() {
		$ids = array(
			'type'     => 'array',
			'items'    => array( 'type' => 'string' ),
			'maxItems' => 200,
		);
		register_rest_route(
			$this->namespace,
			"/$this->rest_base",
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'get_items_permissions_check' ),
					'args'                => array(
						'kinds'    => array(
							'description' => __( 'Limit the result to these kinds.' ),
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'default'     => array(),
						),
						'per_page' => array(
							'description' => __( 'Maximum number of items to be returned in result set.' ),
							'type'        => 'integer',
							'default'     => 20,
							'minimum'     => 1,
							'maximum'     => 50,
						),
						'before'   => array(
							'description' => __( 'Limit the result to those up to this time, as a timestamp.' ),
							'type'        => 'integer',
						),
						'exclude'  => array( 'description' => __( 'Ensure result set excludes specific IDs.' ) ) + $ids,
						'include'  => array( 'description' => __( 'Limit result set to specific IDs.' ) ) + $ids,
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
		register_rest_route(
			$this->namespace,
			"/$this->rest_base/later",
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'postpone_item' ),
				'permission_callback' => array( $this, 'get_items_permissions_check' ),
				'args'                => array(
					'id'      => array(
						'description' => __( 'The ID of the notification. Without it, all of them come back.' ),
						'type'        => 'string',
						'default'     => '',
						'maxLength'   => 200,
					),
					'isLater' => array(
						'description' => __( 'Whether it comes back tomorrow. Otherwise, it comes back now.' ),
						'type'        => 'boolean',
						'default'     => true,
					),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			"/$this->rest_base/done",
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'finish_comment' ),
				'permission_callback' => array( $this, 'get_items_permissions_check' ),
				'args'                => array(
					'comment' => array(
						'description' => __( 'The comment that waits for the user.' ),
						'type'        => 'integer',
						'required'    => true,
					),
					'isDone'  => array(
						'description' => __( 'Whether the user is done with it. Otherwise, it waits again.' ),
						'type'        => 'boolean',
						'default'     => true,
					),
				),
			)
		);
	}

	/**
	 * Checks whether the user can have notifications.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error Whether the user can.
	 */
	public function get_items_permissions_check( $request ) {
		return is_user_logged_in() ? true : new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Returns the notifications, with the kinds and how many there are of each.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response The response.
	 */
	public function get_items( $request ) {
		$items = array();
		foreach ( wp_get_notifications(
			array(
				'kinds'   => $request['kinds'],
				'number'  => $request['per_page'],
				'before'  => $request['before'],
				'exclude' => $request['exclude'] ?? array(),
				'include' => $request['include'],
			)
		) as $item ) {
			$items[] = $this->prepare_response_for_collection( $this->prepare_item_for_response( $item, $request ) );
		}

		$counts = wp_get_notification_counts();
		// Someone can have finished some of them in the meantime.
		$later = array_keys( wp_get_postponed_notifications() );
		$kinds = array();
		foreach ( wp_get_notification_kinds() as $name => $kind ) {
			if ( isset( $counts[ $name ] ) || in_array( $name, array_column( $items, 'kind' ), true ) ) {
				$kinds[] = array(
					'name'     => $name,
					'label'    => $kind['label'],
					'plural'   => $kind['plural'],
					'icon'     => $kind['icon'] ? wp_get_icon( $kind['icon'] ) : '',
					'isBroken' => $kind['isBroken'],
					'count'    => $counts[ $name ] ?? 0,
				);
			}
		}
		return rest_ensure_response(
			array(
				'items' => $items,
				'kinds' => $kinds,
				'later' => $later ? count(
					wp_get_notifications(
						array(
							'include' => $later,
							'number'  => count( $later ),
						)
					)
				) : 0,
				'next'  => count( $items ) < $request['per_page'] ? null : $this->get_next_page( $items, $request ),
			)
		);
	}

	/**
	 * Returns the parameters for the notifications after these ones.
	 *
	 * There are no numbers of pages, because someone finishes notifications while they read them.
	 *
	 * @param array[]         $items   The notifications.
	 * @param WP_REST_Request $request The request.
	 * @return array The parameters.
	 */
	private function get_next_page( $items, $request ) {
		$last    = end( $items );
		$exclude = $request['exclude'] ?? array();
		if ( $last['isBroken'] || null === $last['date'] ) {
			return array( 'exclude' => array_merge( $exclude, array_column( $items, 'id' ) ) );
		}
		// Several can have the same time as the last one.
		$same = array_filter( $items, static fn( $item ) => $item['date'] === $last['date'] );
		return array(
			'before'  => $last['date'],
			'exclude' => array_merge( $request['before'] === $last['date'] ? $exclude : array(), array_column( $same, 'id' ) ),
		);
	}

	/**
	 * Hides a notification until tomorrow, or brings it back.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response The response.
	 */
	public function postpone_item( $request ) {
		return rest_ensure_response( array( 'time' => wp_postpone_notification( $request['id'], $request['isLater'] ) ) );
	}

	/**
	 * Says that the user is done with a comment, or not anymore.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response.
	 */
	public function finish_comment( $request ) {
		// The same answer for a comment that does not exist, so that nobody learns about one.
		return wp_finish_comment_notification( $request['comment'], $request['isDone'] )
			? rest_ensure_response( array( 'isDone' => $request['isDone'] ) )
			: new WP_Error( 'rest_comment_invalid_id', __( 'Invalid comment ID.' ), array( 'status' => 404 ) );
	}

	/**
	 * Prepares a notification for the response.
	 *
	 * @param array           $item    The notification.
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response The response.
	 */
	public function prepare_item_for_response( $item, $request ) {
		$item['actions'] = array_map( '_wp_prepare_notification_action', $item['actions'] );
		return rest_ensure_response( array_intersect_key( $item, $this->get_item_schema()['properties'] ) );
	}

	/**
	 * Returns the schema of a notification.
	 *
	 * @return array The schema.
	 */
	public function get_item_schema() {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'notification',
			'type'       => 'object',
			'properties' => array(
				'id'        => array(
					'description' => __( 'Unique identifier for the notification.' ),
					'type'        => 'string',
				),
				'kind'      => array(
					'description' => __( 'The name of its kind.' ),
					'type'        => 'string',
				),
				'title'     => array(
					'description' => __( 'What happened, as plain text.' ),
					'type'        => 'string',
				),
				'longTitle' => array(
					'description' => __( 'The title with the whole names.' ),
					'type'        => 'string',
				),
				'line'      => array(
					'description' => __( 'What helps to decide, in a few words.' ),
					'type'        => 'string',
				),
				'text'      => array(
					'description' => __( 'All of it, as plain text.' ),
					'type'        => 'string',
				),
				'isQuote'   => array(
					'description' => __( 'Whether a person wrote the text.' ),
					'type'        => 'boolean',
				),
				'person'    => array(
					'description' => __( 'The name of the person who waits.' ),
					'type'        => 'string',
				),
				'date'      => array(
					'description' => __( 'When it happened, as a timestamp.' ),
					'type'        => array( 'integer', 'null' ),
				),
				'isBroken'  => array(
					'description' => __( 'Whether something does not work.' ),
					'type'        => 'boolean',
				),
				'facts'     => array(
					'description' => __( 'Details, each with a label and a value.' ),
					'type'        => 'array',
					'items'       => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
				),
				'actions'   => array(
					'description' => __( 'What the user can do, with the most important one first.' ),
					'type'        => 'array',
					'items'       => array( 'type' => 'object' ),
				),
			),
		);
	}
}
