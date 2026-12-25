<?php
/**
 * Abilities API: WP_Abilities_Changes class
 *
 * @package WordPress
 * @subpackage Abilities_API
 * @since 7.3.0
 */

declare( strict_types = 1 );

/**
 * Registers the abilities that list changes and take them back, see `wp-includes/changes.php`.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Abilities_Changes {

	/**
	 * Registers the abilities.
	 *
	 * Must run on the `wp_abilities_api_init` hook.
	 *
	 * @since 7.3.0
	 */
	public function register(): void {
		$items  = array(
			'type'  => 'array',
			'items' => array( 'type' => 'object' ),
		);
		$notes  = array(
			'type'        => 'array',
			'items'       => array( 'type' => 'string' ),
			'description' => __( 'What can not go back, such as an email. Tell the person.' ),
		);
		$change = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'id'          => array( 'type' => 'string' ),
				'title'       => array( 'type' => 'string' ),
				'date'        => array( 'type' => 'string' ),
				'count'       => array( 'type' => 'integer' ),
				'items'       => $items,
				'cannot_undo' => $notes,
				'is_undone'   => array( 'type' => 'boolean' ),
			),
		);

		wp_register_ability(
			'core/changes-query',
			array(
				'label'               => __( 'Query Changes' ),
				'description'         => __( 'Lists what apps and agents changed for the current user in the last 30 days, the newest first. Everything that belongs to one request is one change, and `core/change-undo` takes all of it back.' ),
				'category'            => 'site',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'id' => array(
							'type'        => 'string',
							'description' => __( 'Only this change.' ),
						),
					),
					'default'              => array(),
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'items' ),
					'properties'           => array(
						'items' => array(
							'type'  => 'array',
							'items' => $change,
						),
					),
				),
				'execute_callback'    => static fn( $input = array() ): array => array( 'items' => wp_get_changes( (string) ( rest_sanitize_object( $input )['id'] ?? '' ) ) ),
				'permission_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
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

		wp_register_ability(
			'core/change-undo',
			array(
				'label'               => __( 'Undo a Change' ),
				'description'         => __( 'Takes back everything that one request changed: posts, templates, patterns, styles, terms, and settings. What somebody has changed since stays, and is in `others` with the reason. Tell the person about these, and about `cannot_undo`. If `is_done` is false, call it again with the same `id`. The answer has a `change` of its own, so this can be undone too.' ),
				'category'            => 'site',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'id' ),
					'properties'           => array(
						'id' => array(
							'type'        => 'string',
							'description' => __( 'The `id` of the change, from `core/changes-query`.' ),
						),
					),
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'is_done', 'change', 'items', 'others', 'cannot_undo' ),
					'properties'           => array(
						'is_done'     => array( 'type' => 'boolean' ),
						'change'      => array( 'type' => 'string' ),
						'items'       => $items,
						'others'      => $items,
						'cannot_undo' => $notes,
					),
				),
				'execute_callback'    => static fn( $input ) => wp_undo_change( rest_sanitize_object( $input )['id'] ),
				// Each item has its own check.
				'permission_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'      => true,
				),
			)
		);
	}
}
