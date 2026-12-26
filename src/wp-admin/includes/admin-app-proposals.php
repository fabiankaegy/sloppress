<?php
/**
 * Admin app: the screen Dashboard → Proposals, with what agents want to change.
 *
 * It is the list. A proposal opens in the editor, which shows the page with the changes marked. This screen only shows
 * the markup, for people who ask for it, and for posts without the block editor.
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
	$hook = wp_register_admin_app_page(
		'proposals',
		array(
			'parent'     => 'index.php',
			'title'      => __( 'Proposals' ),
			'capability' => 'read',
			'data'       => 'wp_admin_app_get_proposals_screen',
		)
	);
	if ( $hook ) {
		// Before the app starts.
		add_action( "load-$hook", 'wp_admin_app_open_proposal', 0 );
		add_action( "load-$hook", 'wp_admin_app_add_proposal_notice', 0 );
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only says which screen is open.
	if ( ! _wp_get_proposals_to_decide() && 'proposals' !== ( $_GET['page'] ?? '' ) ) {
		remove_submenu_page( 'index.php', 'proposals' );
	}
}
add_action( 'admin_menu', 'wp_admin_app_add_proposals_page' );

/**
 * Returns the proposal in the address, when the user can decide about it.
 *
 * @access private
 *
 * @return WP_Post|null The proposal.
 */
function wp_admin_app_get_requested_proposal() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks what is open.
	$id = isset( $_GET['proposal'] ) && is_scalar( $_GET['proposal'] ) ? absint( $_GET['proposal'] ) : 0;
	return _wp_get_proposals_to_decide()[ $id ] ?? null;
}

/**
 * Leads from the address of a proposal to the editor. Agents and notifications only know this address, so it also works
 * for posts without the block editor, and when the proposal is gone.
 *
 * @access private
 */
function wp_admin_app_open_proposal() {
	$proposal = wp_admin_app_get_requested_proposal();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks what shows.
	$url = $proposal && 'markup' !== ( $_GET['view'] ?? '' ) && 'GET' === $_SERVER['REQUEST_METHOD'] ? wp_get_proposal_editor_url( $proposal ) : '';
	if ( $url ) {
		wp_safe_redirect( $url );
		exit;
	}
}

/**
 * Says what happened, after somebody decided in the editor.
 *
 * @access private
 */
function wp_admin_app_add_proposal_notice() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- It only says something.
	$post    = isset( $_GET['post'] ) && is_scalar( $_GET['post'] ) ? get_post( absint( $_GET['post'] ) ) : null;
	$decided = $_GET['decided'] ?? '';
	// phpcs:enable
	if ( ! $post || ! current_user_can( 'edit_post', $post->ID ) || ! in_array( $decided, array( 'publish', 'decline' ), true ) ) {
		return;
	}
	add_action(
		'admin_notices',
		static function () use ( $post, $decided ) {
			$text = 'publish' === $decided
				/* translators: %s: Title of a post. */
				? __( 'The change to “%s” is published.' )
				/* translators: %s: Title of a post. */
				: __( 'Proposal declined. “%s” stays as it is.' );
			wp_admin_notice(
				esc_html( sprintf( $text, wp_strip_all_tags( get_the_title( $post ) ) ) ),
				array(
					'type'        => 'success',
					'dismissible' => true,
				)
			);
		}
	);
	add_filter( 'removable_query_args', static fn( $args ) => array_merge( $args, array( 'decided', 'post' ) ) );
}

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
	$proposals = _wp_get_proposals_to_decide();
	$open      = wp_admin_app_get_requested_proposal();
	$rows      = array();
	foreach ( $proposals as $id => $proposal ) {
		$changes = wp_get_proposal_changes( $proposal );
		$warning = wp_get_proposal_warning( $proposal );
		$post    = get_post( $proposal->post_parent );
		$title   = html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES );
		$rows[]  = array(
			'id'         => $id,
			'title'      => '' === $title ? __( '(no title)' ) : $title,
			'app'        => '' === $changes['app'] ? __( 'AI' ) : $changes['app'],
			'person'     => html_entity_decode( (string) get_the_author_meta( 'display_name', (int) $proposal->post_author ), ENT_QUOTES ),
			/* translators: %s: Time, such as "5 minutes". */
			'timeAgo'    => sprintf( __( '%s ago' ), human_time_diff( (int) get_post_timestamp( $proposal ) ) ),
			/* translators: 1: Name of an app. 2: Why it wants to change something, in its own words. */
			'reason'     => '' === $changes['reason'] ? '' : sprintf( __( '%1$s: “%2$s”' ), '' === $changes['app'] ? __( 'AI' ) : $changes['app'], $changes['reason'] ),
			'warning'    => $warning['text'],
			'note'       => $warning['short'],
			'isRemoved'  => $warning['is_removed'],
			'isOutdated' => $changes['is_outdated'],
			'editorUrl'  => wp_get_proposal_editor_url( $proposal ),
		);
	}
	return array(
		'proposals' => $rows,
		'open'      => $open ? wp_admin_app_get_open_proposal( $open ) : null,
		// Somebody has decided, or the user can not.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only says that it is gone.
		'isMissing' => ! $open && ! empty( $_GET['proposal'] ),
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
			$diff  = wp_text_diff( $field[ $from ], $field[ $to ], array( 'show_split_view' => true ) );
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
 * @param mixed $id      The proposal.
 * @param mixed $version Optional. What the person has seen. In the list, that is nothing.
 * @return array The `error`, or an empty string.
 */
function wp_admin_app_decline_proposal( $id, $version = '' ) {
	$result = wp_decline_proposal( (int) $id, is_string( $version ) ? $version : '' );
	return array( 'error' => is_wp_error( $result ) ? $result->get_error_message() : '' );
}
