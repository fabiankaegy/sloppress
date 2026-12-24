<?php
/**
 * REST API: WP_REST_Site_Drafts_Controller class
 *
 * @package WordPress
 * @subpackage REST_API
 * @since 7.3.0
 */

/**
 * Creates, publishes, and undoes site drafts.
 *
 * To change something in a site draft, use its own endpoint with the parameter `site-draft`, such as
 * `/wp/v2/posts/12?site-draft=<ID>-<key>`. The link of the site draft has this value.
 *
 * @since 7.3.0
 *
 * @see WP_REST_Controller
 */
class WP_REST_Site_Drafts_Controller extends WP_REST_Controller {

	/**
	 * Constructor.
	 *
	 * @since 7.3.0
	 */
	public function __construct() {
		$this->namespace = 'wp/v2';
		$this->rest_base = 'site-drafts';
	}

	/**
	 * Registers the routes.
	 *
	 * @since 7.3.0
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			"/$this->rest_base",
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_item' ),
				'permission_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
				'args'                => array(
					'title' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			"/$this->rest_base/clean-cache",
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => static function ( $request ): array {
					array_map( 'clean_post_cache', wp_parse_id_list( $request['ids'] ) );
					return array( 'cleaned' => true );
				},
				// Only WordPress itself sends this, from a request that does not use the shared object cache.
				'permission_callback' => static fn( $request ): bool => hash_equals( wp_hash( 'site-draft-cache-' . $request['ids'] ), $request['hash'] ),
				'args'                => array(
					'ids'  => array(
						'type'     => 'string',
						'required' => true,
					),
					'hash' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			"/$this->rest_base/(?P<id>\d+)",
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => fn( $request ) => $this->prepare( new WP_Site_Draft( $request['id'] ) ),
					'permission_callback' => static fn( $request ): bool => wp_can_use_site_draft( new WP_Site_Draft( $request['id'] ), 'read' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => static fn( $request ): bool => wp_can_use_site_draft( new WP_Site_Draft( $request['id'] ), 'read' ),
				),
				'args' => array(
					'id' => array( 'type' => 'integer' ),
				),
			)
		);
		foreach ( array( 'publish', 'schedule', 'undo' ) as $action ) {
			register_rest_route(
				$this->namespace,
				"/$this->rest_base/(?P<id>\d+)/$action",
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, "{$action}_item" ),
					'permission_callback' => static fn( $request ): bool => wp_can_use_site_draft( new WP_Site_Draft( $request['id'] ), 'publish' ),
					'args'                => array(
						'id'   => array( 'type' => 'integer' ),
						'date' => array(
							'type'     => 'string',
							'format'   => 'date-time',
							'required' => 'schedule' === $action,
						),
					),
				)
			);
		}
	}

	/**
	 * Creates a site draft.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error Site draft.
	 */
	public function create_item( $request ) {
		$draft = WP_Site_Draft::create( $request['title'] );
		return is_wp_error( $draft ) ? $draft : $this->prepare( $draft );
	}

	/**
	 * Publishes a site draft.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error Site draft.
	 */
	public function publish_item( $request ) {
		$draft  = new WP_Site_Draft( $request['id'] );
		$result = $draft->publish();
		return is_wp_error( $result ) ? $result : $this->prepare( $draft );
	}

	/**
	 * Schedules a site draft.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error Site draft.
	 */
	public function schedule_item( $request ) {
		$draft  = new WP_Site_Draft( $request['id'] );
		$result = $draft->schedule( (int) rest_parse_date( $request['date'] ) );
		return is_wp_error( $result ) ? $result : $this->prepare( $draft );
	}

	/**
	 * Undoes a published site draft.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error The site draft that has the opposite changes.
	 */
	public function undo_item( $request ) {
		$draft = new WP_Site_Draft( $request['id'] );
		if ( 'publish' !== get_post_status( $draft->id ) ) {
			return new WP_Error( 'site_draft_not_published', __( 'Only a published site draft can be undone.' ), array( 'status' => 409 ) );
		}
		$result = $draft->undo();
		return is_wp_error( $result ) ? $result : $this->prepare( $result );
	}

	/**
	 * Deletes a site draft.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array What was deleted.
	 */
	public function delete_item( $request ) {
		$draft    = new WP_Site_Draft( $request['id'] );
		$previous = $this->prepare( $draft );
		$draft->delete();
		return array(
			'deleted'  => true,
			'previous' => $previous,
		);
	}

	/**
	 * Returns a site draft for the response.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Site_Draft $draft Site draft.
	 * @return array Site draft.
	 */
	private function prepare( WP_Site_Draft $draft ): array {
		$post    = get_post( $draft->id );
		$is_open = in_array( $post->post_status, WP_Site_Draft::OPEN, true );
		return array(
			'id'        => $draft->id,
			'title'     => $post->post_title,
			'status'    => $post->post_status,
			'link'      => $is_open ? $draft->get_link() : null,
			'items'     => wp_describe_site_draft( $draft ),
			'conflicts' => $is_open ? $draft->get_conflicts() : array(),
		);
	}
}
