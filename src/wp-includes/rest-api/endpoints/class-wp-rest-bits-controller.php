<?php
/**
 * REST API: WP_REST_Bits_Controller class
 *
 * @package WordPress
 * @subpackage REST_API
 * @since 7.3.0
 */

/**
 * Controller which gets the current value of a bit, and the site facts, for the block editor.
 *
 * The editor asks for values that it cannot read itself.
 *
 * @since 7.3.0
 *
 * @see WP_REST_Controller
 */
class WP_REST_Bits_Controller extends WP_REST_Controller {

	/**
	 * Constructs the controller.
	 *
	 * @since 7.3.0
	 */
	public function __construct() {
		$this->namespace = 'wp-block-editor/v1';
		$this->rest_base = 'bit';
	}

	/**
	 * Registers the route.
	 *
	 * @since 7.3.0
	 *
	 * @see register_rest_route()
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'get_item_permissions_check' ),
					'args'                => array(
						'name'          => array(
							'description' => __( 'The name of the block bindings source.' ),
							'type'        => 'string',
							'required'    => true,
						),
						'attributes'    => array(
							'description'          => __( 'The saved attributes of the bit, without the data- prefix.' ),
							'type'                 => 'object',
							'additionalProperties' => array( 'type' => 'string' ),
							'default'              => array(),
						),
						'block_context' => array(
							'description'          => __( 'The context of the block that holds the bit.' ),
							'type'                 => 'object',
							'properties'           => array(
								'postId'   => array( 'type' => 'integer' ),
								'postType' => array( 'type' => 'string' ),
								'termId'   => array( 'type' => 'integer' ),
								'taxonomy' => array( 'type' => 'string' ),
							),
							'additionalProperties' => false,
							'default'              => array(),
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/site-facts',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_site_facts' ),
					'permission_callback' => array( $this, 'get_site_facts_permissions_check' ),
				),
			)
		);
	}

	/**
	 * Checks if a given request has access to the site facts.
	 *
	 * Unlike the setting, everyone who writes can read them.
	 *
	 * @since 7.3.0
	 *
	 * @return true|WP_Error True if the request has access, WP_Error object otherwise.
	 */
	public function get_site_facts_permissions_check() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return new WP_Error(
				'rest_cannot_read_site_facts',
				__( 'Sorry, you are not allowed to read the site facts.' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		return true;
	}

	/**
	 * Gets all site facts, for an editor that is open while they change.
	 *
	 * @since 7.3.0
	 *
	 * @return WP_REST_Response Response object. A list of facts, each with a `key`, `label`, `type` and `value`, and
	 *                          whether it was `removed`.
	 */
	public function get_site_facts() {
		$facts = array();
		foreach ( wp_get_site_facts( true ) as $key => $fact ) {
			$facts[] = array(
				'key'     => (string) $key,
				'label'   => $fact['label'],
				'type'    => $fact['type'],
				'value'   => wp_get_site_fact_value( $key ),
				'removed' => ! empty( $fact['removed'] ),
			);
		}
		return rest_ensure_response( $facts );
	}

	/**
	 * Checks if a given request has access to the value.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return true|WP_Error True if the request has access, WP_Error object otherwise.
	 */
	public function get_item_permissions_check( $request ) {
		$context = $request['block_context'];

		if ( ! current_user_can( 'edit_posts' ) || ( isset( $context['postId'] ) && ! current_user_can( 'read_post', $context['postId'] ) ) ) {
			return new WP_Error(
				'rest_cannot_read_bit',
				__( 'Sorry, you are not allowed to read this value.' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		return true;
	}

	/**
	 * Gets the current value.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_REST_Response Response object.
	 */
	public function get_item( $request ) {
		$context = $request['block_context'];

		// As in a template, so that a source can use functions such as get_the_ID().
		if ( isset( $context['postId'] ) ) {
			$GLOBALS['post'] = get_post( $context['postId'] );
			setup_postdata( $GLOBALS['post'] );
		}

		$block = new WP_Block( parse_blocks( '<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->' )[0], $context );
		$value = _wp_get_bit_html(
			array(
				'name'       => $request['name'],
				'attributes' => $request['attributes'],
				'is_linked'  => false,
			),
			$block
		);

		return rest_ensure_response( array( 'value' => $value ) );
	}

	/**
	 * Retrieves the schema, conforming to JSON Schema.
	 *
	 * @since 7.3.0
	 *
	 * @return array Item schema data.
	 */
	public function get_item_schema() {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'bit',
			'type'       => 'object',
			'properties' => array(
				'value' => array(
					'description' => __( 'The value as safe HTML, or null when the saved text shows.' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
			),
		);
	}
}
