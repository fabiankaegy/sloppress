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
	 * How many things that are as before an answer names.
	 *
	 * @since 7.3.0
	 */
	private const MAX_ITEMS = 20;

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
				'description'         => __( 'Lists what apps and agents changed for the current user in the last 30 days, the newest first. What the person asked for can be several of them, one for each call. `core/change-undo` takes them back together.' ),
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
				'label'               => __( 'Undo Changes' ),
				'description'         => __( 'Takes back everything that a request changed: posts, templates, patterns, styles, terms, and settings. When you needed several calls for what the person asked for, send the IDs of all of them. Only what is still as the request left it goes back, block by block, so newer requests and changes of people stay. What stays is in `others` with the reason, and with the names of the `blocks` and a `url` where the person can compare. Tell the person about these, and about `cannot_undo`. If `is_done` is false, call it again with the same `ids`. The answer has a `change` of its own, so this can be undone too.' ),
				'category'            => 'site',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'ids' ),
					'properties'           => array(
						'ids' => array(
							'type'        => 'array',
							'minItems'    => 1,
							'maxItems'    => 100,
							'items'       => array( 'type' => 'string' ),
							'description' => __( 'The `id` of each change, from the answer of your call or from `core/changes-query`.' ),
						),
					),
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'is_done', 'change', 'count', 'items', 'others', 'cannot_undo' ),
					'properties'           => array(
						'is_done'     => array( 'type' => 'boolean' ),
						'change'      => array( 'type' => 'string' ),
						'count'       => array(
							'type'        => 'integer',
							'description' => __( 'How many things are as before. `items` has only the first ones.' ),
						),
						'items'       => $items,
						'others'      => $items,
						'cannot_undo' => $notes,
					),
				),
				'execute_callback'    => static fn( $input ) => self::undo( rest_sanitize_object( $input )['ids'] ),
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

	/**
	 * Takes changes back. A person has to agree before that publishes something.
	 *
	 * @since 7.3.0
	 *
	 * @param string[] $ids IDs of the changes.
	 * @return array|WP_Error Result.
	 */
	private static function undo( array $ids ) {
		$posts = WP_Change_Log::get_posts_to_publish( $ids );
		if ( $posts ) {
			$titles = array_map( static fn( array $post ): string => '“' . ( '' === $post['post_title'] ? __( '(no title)' ) : wp_specialchars_decode( wp_strip_all_tags( $post['post_title'] ), ENT_QUOTES ) ) . '”', array_slice( array_values( $posts ), 0, 5 ) );
			$count  = count( $posts );
			$answer = wp_ask_person(
				array(
					// When there is not enough time for all of them, the next question is about the others.
					'key'     => 'change-undo-' . md5( (string) wp_json_encode( array( $ids, $posts ) ) ),
					'message' => 1 === $count
						/* translators: %s: Title of a post. */
						? sprintf( __( 'Undo this, and publish %s again? Visitors can see it then.' ), $titles[0] )
						/* translators: 1: Number of posts. 2: Titles, at most five of them. */
						: sprintf( __( 'Undo this, and publish %1$s items again? Visitors can see them then. They are %2$s.' ), number_format_i18n( $count ), implode( ', ', $titles ) . ( $count > 5 ? ', …' : '' ) ),
					'hint'    => __( 'Without that, you can only undo the changes that do not publish anything.' ),
				)
			);
			if ( is_wp_error( $answer ) ) {
				return $answer;
			}
		}
		$result = wp_undo_change( $ids );
		if ( ! is_wp_error( $result ) ) {
			// An agent does not need the names of hundreds of posts that are as before. What stays is always complete.
			$result = array( 'count' => count( $result['items'] ) ) + array( 'items' => array_slice( $result['items'], 0, self::MAX_ITEMS ) ) + $result;
		}
		return $result;
	}
}
