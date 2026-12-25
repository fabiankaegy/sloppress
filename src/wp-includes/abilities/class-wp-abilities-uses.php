<?php
/**
 * Abilities API: WP_Abilities_Uses class.
 *
 * @package WordPress
 * @subpackage Abilities API
 * @since 7.3.0
 */

declare( strict_types = 1 );

/**
 * Core class used to register the `core/uses-get` ability.
 *
 * With it, an agent knows how far a change reaches before it makes one.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Abilities_Uses {

	/**
	 * How many places the ability can return at once.
	 *
	 * @since 7.3.0
	 * @var int
	 */
	private const MAX_PER_PAGE = 100;

	/**
	 * Registers the ability.
	 *
	 * Must run on the `wp_abilities_api_init` hook.
	 *
	 * @since 7.3.0
	 */
	public function register(): void {
		$id    = array( 'type' => array( 'integer', 'string', 'null' ) );
		$place = array(
			'type'  => array( 'type' => 'string' ),
			'id'    => $id,
			'title' => array( 'type' => array( 'string', 'null' ) ),
			'url'   => array( 'type' => array( 'string', 'null' ) ),
		);

		wp_register_ability(
			'core/uses-get',
			array(
				'label'               => __( 'Get Uses' ),
				'description'         => __( 'Tells where a template, template part, pattern, menu, image, or site fact is used. Call this before you change or delete one of them, because the change shows up in all of these places. `total` has every use, but `items` only has the names that you can read.' ),
				'category'            => 'content',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'type', 'id' ),
					'properties'           => array(
						'type'     => array(
							'type'        => 'string',
							'enum'        => array( 'wp_template', 'wp_template_part', 'wp_block', 'wp_navigation', 'nav_menu', 'attachment', 'site_fact' ),
							'description' => __( '`wp_block` is a pattern, `nav_menu` a classic menu, `attachment` an image or another file, and `site_fact` a value from the settings that texts repeat, such as a phone number.' ),
						),
						'id'       => array(
							'type'        => array( 'integer', 'string' ),
							'description' => __( 'The ID. Templates and template parts have one like `theme//slug`, patterns from a file have their slug, and site facts their key.' ),
						),
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => self::MAX_PER_PAGE,
							'default' => 20,
						),
					),
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'state'    => array(
							'type'        => 'string',
							'enum'        => array( 'used', 'maybe', 'none', 'counting' ),
							'description' => __( 'With `maybe`, look at the places in `maybe` first. With `none`, only the code or the options of a plugin can still use it. With `counting`, ask again later.' ),
						),
						'message'  => array( 'type' => 'string' ),
						'where'    => array( 'type' => 'string' ),
						'total'    => array( 'type' => 'integer' ),
						'counts'   => array(
							'type'                 => 'object',
							'additionalProperties' => array( 'type' => 'integer' ),
						),
						'rule'     => array(
							'type'        => array( 'string', 'null' ),
							'description' => __( 'What a template is for that WordPress chooses on its own.' ),
						),
						'items'    => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => $place,
							),
						),
						'maybe'    => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => $place + array( 'reason' => array( 'type' => 'string' ) ),
							),
						),
						'complete' => array( 'type' => 'boolean' ),
					),
				),
				'execute_callback'    => static function ( $input ) {
					$uses = wp_get_uses( $input['type'], $input['id'], $input );
					if ( is_wp_error( $uses ) ) {
						return $uses;
					}
					$uses['counts'] = (object) $uses['counts'];
					return $uses;
				},
				'permission_callback' => static fn( $input ): bool => _wp_current_user_can_get_uses( $input['type'] ?? '', $input['id'] ?? 0 ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'      => true,
					'essential'   => true,
				),
			)
		);
	}
}
