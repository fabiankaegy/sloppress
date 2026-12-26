<?php
/**
 * Abilities API: WP_Abilities_Component_Versions class.
 *
 * @package WordPress
 * @subpackage Abilities API
 * @since 7.3.0
 */

declare( strict_types = 1 );

/**
 * Core class used to register the `core/component-check` ability.
 *
 * An agent builds a component, and finds out with it if one of its versions is broken.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Abilities_Component_Versions {

	/**
	 * Registers the ability.
	 *
	 * Must run on the `wp_abilities_api_init` hook.
	 *
	 * @since 7.3.0
	 */
	public function register(): void {
		wp_register_ability(
			'core/component-check',
			array(
				'label'               => __( 'Check Component' ),
				'description'         => __( 'Lists all versions of a synced pattern (each screen size of the theme, each state of its blocks, each choice of its options), and finds what is broken in them: text that is cut, scrolling to the side, too little contrast, targets that are hard to tap, and states that only have another color. Call this after you create or change a synced pattern. When `checked` is false, this server has no browser: open `check_url` in yours within ten minutes, and read the JSON in the element `#wp-component-check-result`.' ),
				'category'            => 'content',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'name' ),
					'properties'           => array(
						'name' => array(
							'type'        => 'string',
							'description' => __( 'The name of the pattern, such as `my-theme/card`. For one that a user created, it is `core/block/<ID>`.' ),
						),
					),
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'checked'   => array( 'type' => 'boolean' ),
						'check_url' => array( 'type' => 'string' ),
						'versions'  => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'group' => array( 'type' => 'string' ),
									'label' => array( 'type' => 'string' ),
									'width' => array( 'type' => 'integer' ),
								),
							),
						),
						'problems'  => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'type'     => array( 'type' => 'string' ),
									'message'  => array( 'type' => 'string' ),
									'block'    => array( 'type' => 'string' ),
									'name'     => array( 'type' => 'string' ),
									'versions' => array(
										'type'  => 'array',
										'items' => array( 'type' => 'string' ),
									),
								),
							),
						),
					),
				),
				'execute_callback'    => static function ( $input ) {
					$versions = wp_get_component_versions( $input['name'] );
					if ( is_wp_error( $versions ) ) {
						return $versions;
					}
					$result     = wp_check_component( $input['name'] );
					$is_checked = ! is_wp_error( $result );
					return array(
						'checked'   => $is_checked,
						'check_url' => wp_get_component_check_url( $input['name'] ),
						'versions'  => array_map( static fn( $version ) => array_intersect_key( $version, array_flip( array( 'group', 'label', 'width' ) ) ), $versions ),
						'problems'  => $is_checked ? $result['problems'] : array(),
					);
				},
				'permission_callback' => static function ( $input ): bool {
					$name = $input['name'] ?? '';
					if ( ! current_user_can( get_post_type_object( 'wp_block' )->cap->edit_posts ) ) {
						return false;
					}
					$pattern = is_string( $name ) ? _wp_get_component_pattern( $name ) : null;
					return ! $pattern || ! $pattern->ID || current_user_can( 'read_post', $pattern->ID );
				},
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'      => true,
				),
			)
		);
	}
}
