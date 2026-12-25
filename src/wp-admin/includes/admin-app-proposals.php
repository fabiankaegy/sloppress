<?php
/**
 * Admin app: the screen Dashboard → Proposals, where a person decides about what an agent wants to change.
 *
 * The proposals are in `wp-includes/proposals.php`, and the component is in
 * `gutenberg/routes/admin-screen/proposals/`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Adds the screen to the menu, when something waits. Otherwise it only opens from a link.
 */
function wp_admin_app_add_proposals_page() {
	wp_register_admin_app_page(
		'proposals',
		array(
			'parent'     => 'index.php',
			'title'      => __( 'Proposals' ),
			'capability' => 'read',
			'data'       => 'wp_admin_app_get_proposals_screen',
		)
	);
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only says which screen is open.
	if ( ! _wp_get_proposals_to_decide() && 'proposals' !== ( $_GET['page'] ?? '' ) ) {
		remove_submenu_page( 'index.php', 'proposals' );
	}
}
add_action( 'admin_menu', 'wp_admin_app_add_proposals_page' );

/**
 * Registers what the screen can do.
 */
function wp_admin_app_register_proposals_functions() {
	foreach ( array( 'publish', 'decline' ) as $action ) {
		wp_register_admin_app_function(
			"proposals/$action",
			array(
				'callback'            => "wp_admin_app_{$action}_proposal",
				// The functions check it for the proposal.
				'permission_callback' => static fn() => current_user_can( 'read' ),
			)
		);
	}
}
add_action( 'admin_init', 'wp_admin_app_register_proposals_functions' );

/**
 * Returns the data of the screen.
 *
 * @return array The data. See `ProposalsData` in `gutenberg/routes/admin-screen/proposals/types.ts`.
 */
function wp_admin_app_get_proposals_screen() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks what is open.
	$requested = isset( $_GET['proposal'] ) && is_scalar( $_GET['proposal'] ) ? absint( $_GET['proposal'] ) : 0;
	$proposals = _wp_get_proposals_to_decide();
	$open      = $proposals[ $requested ] ?? null;
	$rows      = array();
	foreach ( $proposals as $id => $proposal ) {
		$changes = wp_get_proposal_changes( $proposal );
		$post    = get_post( $proposal->post_parent );
		$title   = html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES );
		$rows[]  = array(
			'id'         => $id,
			'title'      => '' === $title ? __( '(no title)' ) : $title,
			'app'        => '' === $changes['app'] ? __( 'AI' ) : $changes['app'],
			'person'     => html_entity_decode( (string) get_the_author_meta( 'display_name', (int) $proposal->post_author ), ENT_QUOTES ),
			/* translators: %s: Time, such as "5 minutes". */
			'timeAgo'    => sprintf( __( '%s ago' ), human_time_diff( (int) get_post_timestamp( $proposal ) ) ),
			'isOutdated' => $changes['is_outdated'],
		);
	}
	if ( ! $open && $proposals && ! $requested ) {
		$open = reset( $proposals );
	}
	return array(
		'proposals' => $rows,
		'open'      => $open ? wp_admin_app_get_open_proposal( $open ) : null,
		// Somebody has decided, or the user can not.
		'isMissing' => $requested && ! $open,
	);
}

/**
 * Returns the differences of a proposal.
 *
 * @access private
 *
 * @param WP_Post $proposal The proposal.
 * @return array The data. See `OpenProposal` in `gutenberg/routes/admin-screen/proposals/types.ts`.
 */
function wp_admin_app_get_open_proposal( $proposal ) {
	$changes = wp_get_proposal_changes( $proposal );
	$labels  = array(
		'post_title'   => __( 'Title' ),
		'post_content' => __( 'Content' ),
		'post_excerpt' => __( 'Excerpt' ),
	);
	$get     = static function ( $from, $to ) use ( $changes, $labels ) {
		$fields = array();
		foreach ( array_intersect_key( $labels, $changes['fields'] ) as $name => $label ) {
			$field = $changes['fields'][ $name ];
			$diff = wp_text_diff( $field[ $from ], $field[ $to ], array( 'show_split_view' => true ) );
			if ( $diff ) {
				$fields[] = array(
					'id'   => $name,
					'name' => $label,
					'diff' => $diff,
				);
			}
		}
		return $fields;
	};
	$post    = get_post( $proposal->post_parent );
	$editor  = wp_check_post_lock( $post->ID );
	return array(
		'id'       => $proposal->ID,
		'version'  => $changes['version'],
		'changes'  => $get( 'current', 'proposed' ),
		'since'    => $changes['is_outdated'] ? $get( 'base', 'current' ) : array(),
		'viewUrl'  => is_post_publicly_viewable( $post ) ? get_permalink( $post ) : '',
		'editUrl'  => (string) get_edit_post_link( $post, 'raw' ),
		'lockedBy' => $editor ? html_entity_decode( (string) get_the_author_meta( 'display_name', $editor ), ENT_QUOTES ) : '',
	);
}

/**
 * Publishes a proposal.
 *
 * @param mixed $id      The proposal.
 * @param mixed $version What the person has seen.
 * @return array The `error`, or an empty string.
 */
function wp_admin_app_publish_proposal( $id, $version ) {
	$proposal = wp_get_proposal( (int) $id );
	$editor   = $proposal && wp_can_decide_proposal( $proposal ) ? wp_check_post_lock( $proposal->post_parent ) : false;
	if ( $editor ) {
		return array(
			/* translators: %s: Name of a person. */
			'error' => sprintf( __( '%s has this open in the editor, and would overwrite the change with the next save. Nothing was published.' ), html_entity_decode( (string) get_the_author_meta( 'display_name', $editor ), ENT_QUOTES ) ),
		);
	}
	$result = wp_publish_proposal( (int) $id, is_string( $version ) ? $version : '' );
	return array( 'error' => is_wp_error( $result ) ? $result->get_error_message() : '' );
}

/**
 * Declines a proposal.
 *
 * @param mixed $id The proposal.
 * @return array The `error`, or an empty string.
 */
function wp_admin_app_decline_proposal( $id ) {
	$result = wp_decline_proposal( (int) $id );
	return array( 'error' => is_wp_error( $result ) ? $result->get_error_message() : '' );
}
