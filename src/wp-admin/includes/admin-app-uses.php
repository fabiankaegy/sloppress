<?php
/**
 * Admin app: where patterns, templates and template parts are used, for their lists.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Registers the function that the lists call. See `gutenberg/routes/admin-screen/used-by.tsx`.
 */
function wp_admin_app_register_uses_function() {
	wp_register_admin_app_function(
		'uses/get',
		array(
			'callback'            => 'wp_admin_app_get_uses',
			'permission_callback' => static fn( $type ) => in_array( $type, array( 'wp_block', 'wp_template', 'wp_template_part' ), true )
				&& current_user_can( get_post_type_object( $type )->cap->edit_posts ),
			'is_readonly'         => true,
		)
	);
}
add_action( 'admin_init', 'wp_admin_app_register_uses_function' );

/**
 * Returns where the items of a list are used. The list does not wait for it, because each item needs a query.
 *
 * @param string   $type The post type: `wp_block`, `wp_template` or `wp_template_part`.
 * @param string[] $ids  The IDs, as {@see wp_get_uses()} takes them.
 * @return array[] The `id` of each, and in `usedBy` what {@see _wp_get_uses_summary()} returns, or null for one that
 *                 the user can not see.
 */
function wp_admin_app_get_uses( $type, $ids ) {
	$uses   = array();
	$unused = array();
	foreach ( array_filter( (array) $ids, 'is_string' ) as $id ) {
		$uses[ $id ] = _wp_current_user_can_get_uses( $type, $id ) ? _wp_get_uses_summary( $type, $id ) : null;
		if ( is_numeric( $id ) && 'none' === ( $uses[ $id ]['state'] ?? '' ) ) {
			$unused[] = (int) $id;
		}
	}
	foreach ( _wp_find_ids_in_custom_fields( $unused, $type ) as $id ) {
		$uses[ $id ]['state'] = 'maybe';
	}

	return array_map(
		static fn( $id, $used_by ) => array(
			'id'     => (string) $id,
			'usedBy' => $used_by,
		),
		array_keys( $uses ),
		$uses
	);
}
