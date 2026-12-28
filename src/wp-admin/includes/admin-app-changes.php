<?php
/**
 * Admin app: the screen Dashboard → Changes, with what apps and AI want to change, and what they have changed.
 *
 * What waits for a person is first. A proposal opens in the editor, which shows the page with the changes marked. This
 * screen only shows the markup, for people who ask for it, and for posts without the block editor. After that comes what
 * was done, with a way to take it back.
 *
 * The proposals are in `wp-includes/proposals.php`, what was done is in `wp-includes/changes.php`, and the component is in
 * `gutenberg/routes/admin-screen/changes/`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Adds the screen to the menu, when there is something in it. Otherwise it only opens from a link.
 */
function wp_admin_app_add_changes_page() {
	$hook = wp_register_admin_app_page(
		'changes',
		array(
			'parent'     => 'index.php',
			'title'      => __( 'Changes' ),
			'capability' => 'read',
			'data'       => 'wp_admin_app_get_changes_screen',
			'script'     => 'wp-admin-app-changes',
		)
	);
	if ( $hook ) {
		// Before the app starts.
		add_action( "load-$hook", 'wp_admin_app_open_proposal', 0 );
		add_action( "load-$hook", 'wp_admin_app_add_proposal_notice', 0 );
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only says which screen is open.
	if ( ! get_user_option( 'has_changes' ) && ! _wp_get_proposal_ids_to_decide() && 'changes' !== ( $_GET['page'] ?? '' ) ) {
		remove_submenu_page( 'index.php', 'changes' );
	}
}
add_action( 'admin_menu', 'wp_admin_app_add_changes_page' );

/**
 * Returns the proposal in the address, when the user can decide about it.
 *
 * @access private
 *
 * @return WP_Post|null The proposal.
 */
function wp_admin_app_get_requested_proposal() {
	$id = wp_admin_app_get_requested_proposal_id();
	return isset( _wp_get_proposal_ids_to_decide()[ $id ] ) ? wp_get_proposal( $id ) : null;
}

/**
 * Returns the ID of the proposal in the address.
 *
 * @access private
 *
 * @return int The ID, or 0.
 */
function wp_admin_app_get_requested_proposal_id() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks what is open.
	return isset( $_GET['proposal'] ) && is_scalar( $_GET['proposal'] ) ? absint( $_GET['proposal'] ) : 0;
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
				esc_html( trim( sprintf( $text, wp_strip_all_tags( get_the_title( $post ) ) ) . ' ' . _wp_describe_other_proposals( $post->ID, 0, true ) ) ),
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
function wp_admin_app_register_changes_functions() {
	foreach ( array( 'publish', 'decline' ) as $action ) {
		wp_register_admin_app_function(
			"changes/$action",
			array(
				'callback'            => "wp_admin_app_{$action}_proposal",
				// The functions check it for the proposal.
				'permission_callback' => static fn() => current_user_can( 'read' ),
			)
		);
	}
	wp_register_admin_app_function(
		'changes/undo',
		array(
			'callback'            => 'wp_admin_app_undo_changes',
			// Everybody only has their own ones, and each thing has its own check.
			'permission_callback' => static fn() => current_user_can( 'read' ),
		)
	);
}
add_action( 'admin_init', 'wp_admin_app_register_changes_functions' );

/**
 * Returns the data of the screen.
 *
 * @return array The data. See `ChangesData` in `gutenberg/routes/admin-screen/changes/types.ts`.
 */
function wp_admin_app_get_changes_screen() {
	// Those for the same page are next to each other. The page with the newest one is first.
	$open  = wp_admin_app_get_requested_proposal();
	$all   = _wp_get_proposals_to_decide() + ( $open ? array( $open->ID => $open ) : array() );
	$pages = array();
	foreach ( $all as $proposal ) {
		$pages[ $proposal->post_parent ][] = wp_admin_app_describe_proposal( $proposal );
	}
	$waiting = array_merge( ...array_values( $pages ) );
	$done    = wp_admin_app_get_done_changes();
	$id      = wp_admin_app_get_requested_proposal_id();
	$asked   = wp_get_proposal( $id );
	$gone    = $asked && 'trash' === get_post_status( $asked->post_parent ) && wp_can_decide_proposal( $asked ) ? _wp_get_proposal_in_trash_error() : _wp_get_proposal_gone_error( $id );
	if ( ! $done && get_user_option( 'has_changes' ) ) {
		// They are gone after 30 days.
		delete_user_option( get_current_user_id(), 'has_changes' );
	}
	return array(
		'changes'   => array_merge( $waiting, $done ),
		// Only for the first page of the list. The screen asks for the others.
		'summaries' => (object) wp_admin_app_get_change_summaries( array_slice( array_column( $waiting, 'proposal' ), 0, WP_ADMIN_APP_CHANGES_PER_PAGE ) ),
		'perPage'   => WP_ADMIN_APP_CHANGES_PER_PAGE,
		'open'      => $open ? wp_admin_app_get_open_proposal( $open ) : null,
		// Somebody has decided, or the user can not.
		'gone'      => $id && ! $open ? $gone->get_error_message() : '',
		'total'     => count( _wp_get_proposal_ids_to_decide() ),
	);
}

/**
 * Returns what the list has about something, whatever it is.
 *
 * @access private
 *
 * @param array $row What is different.
 * @return array A row. See `Change` in `gutenberg/routes/admin-screen/changes/types.ts`.
 */
function wp_admin_app_get_change_row( $row ) {
	return $row + array(
		'proposal'   => 0,
		'isWaiting'  => false,
		'title'      => '',
		'from'       => '',
		'reason'     => '',
		'state'      => '',
		'time'       => 0,
		/* translators: %s: Time, such as "5 minutes". */
		'timeAgo'    => sprintf( __( '%s ago' ), human_time_diff( $row['time'] ) ),
		'warning'    => '',
		'obstacle'   => '',
		'isOutdated' => false,
		'url'        => '',
		'undo'       => array(),
	);
}

/**
 * Describes a proposal for the list.
 *
 * @access private
 *
 * @param WP_Post $proposal The proposal.
 * @return array A row.
 */
function wp_admin_app_describe_proposal( $proposal ) {
	$changes  = wp_get_proposal_changes( $proposal );
	$decision = wp_get_proposal_decision( $proposal );
	$warning  = $decision ? '' : wp_get_proposal_warning( $proposal );
	$obstacle = $decision ? '' : wp_get_proposal_obstacle( $proposal );
	$title    = html_entity_decode( wp_strip_all_tags( get_the_title( $proposal->post_parent ) ), ENT_QUOTES );
	$app      = '' === $changes['app'] ? __( 'AI' ) : $changes['app'];
	$person   = html_entity_decode( (string) get_the_author_meta( 'display_name', (int) $proposal->post_author ), ENT_QUOTES );
	$notes    = array_filter(
		array(
			$obstacle ? __( 'Only an administrator can publish it' ) : '',
			$warning ? __( 'Has more than the page shows' ) : '',
			! $decision && $changes['is_outdated'] ? __( 'Page has changed' ) : '',
		)
	);
	return wp_admin_app_get_change_row(
		array(
			'id'         => "proposal:$proposal->ID",
			'proposal'   => $proposal->ID,
			'isWaiting'  => ! $decision,
			'title'      => '' === $title ? __( '(no title)' ) : $title,
			/* translators: 1: Name of an app. 2: Name of the person that it works for. */
			'from'       => '' === $person ? $app : sprintf( __( '%1$s for %2$s' ), $app, $person ),
			/* translators: %s: Why an app wants to change something, in its own words. */
			'reason'     => '' === $changes['reason'] ? '' : sprintf( __( '“%s”' ), $changes['reason'] ),
			'state'      => $decision ? _wp_describe_proposal_decision( $decision ) : implode( ' · ', $notes ),
			'time'       => $decision ? $decision['time'] : (int) get_post_timestamp( $proposal ),
			'warning'    => $warning,
			'obstacle'   => $obstacle,
			'isOutdated' => ! $decision && $changes['is_outdated'],
			'url'        => $decision ? (string) get_edit_post_link( $proposal->post_parent, 'raw' ) : wp_get_proposal_editor_url( $proposal ),
		)
	);
}

/**
 * Returns what apps and AI have done: what the user can take back, and what somebody has decided.
 *
 * @access private
 *
 * @return array[] The rows, with the newest first.
 */
function wp_admin_app_get_done_changes() {
	$rows = array();
	foreach ( _wp_get_decided_proposals() as $id => $proposal ) {
		$rows[ "proposal-$id" ] = wp_admin_app_describe_proposal( $proposal );
	}

	$last = null;
	foreach ( wp_get_changes() as $change ) {
		$undo = $change['is_undone'] ? array() : array( $change['id'] );
		if ( isset( $rows[ $change['id'] ] ) ) {
			// The user has published this proposal.
			$rows[ $change['id'] ]['undo']   = $undo;
			$rows[ $change['id'] ]['state'] .= $change['is_undone'] ? ' · ' . __( 'Undone' ) : '';
			continue;
		}
		$notes = implode( ' ', $change['cannot_undo'] );
		if ( ! $change['count'] ) {
			if ( ! $notes ) {
				continue;
			}
			// There is nothing to take back, also when somebody has tried it.
			$undo = array();
		}
		$time = (int) strtotime( $change['date'] );
		$from = '' === $change['title'] ? __( 'An app or AI' ) : $change['title'];
		// An app needs several calls for what a person asked for, and does not say which ones belong together.
		if ( $last && $undo && $rows[ $last ]['undo'] && $rows[ $last ]['from'] === $from && $rows[ $last ]['first'] - $time < 10 * MINUTE_IN_SECONDS ) {
			$rows[ $last ]['undo'][] = $change['id'];
			$rows[ $last ]['items']  = array_merge( $rows[ $last ]['items'], $change['items'] );
			$rows[ $last ]['count'] += $change['count'];
			$rows[ $last ]['first']  = $time;
			$rows[ $last ]['state']  = implode( ' ', array_unique( array_filter( array( $rows[ $last ]['state'], $notes ) ) ) );
			continue;
		}
		$last                  = $change['count'] ? $change['id'] : $last;
		$rows[ $change['id'] ] = wp_admin_app_get_change_row(
			array(
				'id'    => 'change:' . $change['id'],
				'from'  => $from,
				'state' => $change['is_undone'] && $change['count'] ? implode( ' · ', array_filter( array( __( 'Undone' ), $notes ) ) ) : $notes,
				'time'  => $time,
				'undo'  => $undo,
				'items' => $change['items'],
				'count' => $change['count'],
				'first' => $time,
			)
		);
	}
	foreach ( $rows as &$row ) {
		if ( isset( $row['items'] ) ) {
			$row = wp_admin_app_name_changed_items( $row );
		}
	}
	unset( $row );
	usort( $rows, static fn( $a, $b ) => $b['time'] <=> $a['time'] );
	return $rows;
}

/**
 * Names the things that a change is about.
 *
 * @access private
 *
 * @param array $row A row with its `items` and their `count`.
 * @return array The row, with a `title` and a `url`.
 */
function wp_admin_app_name_changed_items( $row ) {
	$items = array();
	foreach ( $row['items'] as $item ) {
		$items[ implode( ':', array( $item['type'], $item['id'], $item['site'] ?? '' ) ) ] = $item;
	}
	$titles = array_slice( array_map( static fn( $item ) => '' !== (string) $item['title'] ? (string) $item['title'] : ( '' === $item['type'] ? __( '(deleted)' ) : __( '(no title)' ) ), array_values( $items ) ), 0, 3 );
	// Without the ones that are there several times. WordPress only names the first ones of a large change.
	$more = count( $items ) + $row['count'] - count( $row['items'] ) - count( $titles );
	$text = implode( ', ', $titles );
	if ( $more > 0 ) {
		/* translators: 1: Titles, such as "About us, Prices". 2: Number. */
		$text = sprintf( _n( '%1$s and %2$s more', '%1$s and %2$s more', $more ), $text, number_format_i18n( $more ) );
	}
	$row['title'] = '' === $text ? __( 'Something that can not be undone' ) : $text;
	$first        = reset( $items );
	if ( 1 === count( $items ) && is_numeric( $first['id'] ?? null ) && empty( $first['site'] ) && post_type_exists( $first['type'] ?? '' ) ) {
		$row['url'] = (string) get_edit_post_link( (int) $first['id'], 'raw' );
	}
	unset( $row['items'], $row['count'], $row['first'] );
	return $row;
}

/**
 * Takes changes back.
 *
 * @param mixed $ids          The IDs of wp_get_changes().
 * @param mixed $is_confirmed Whether the person has agreed that this publishes something.
 * @return array `question` when somebody has to agree first, or the `message`, and whether it `isDone`.
 */
function wp_admin_app_undo_changes( $ids, $is_confirmed = false ) {
	$ids    = array_slice( array_filter( (array) $ids, 'is_string' ), 0, 200 );
	$answer = array(
		'question' => '',
		'message'  => '',
		'isDone'   => true,
	);
	$names  = static function ( $titles ) {
		$titles = array_map( static fn( $title ) => '“' . ( '' === (string) $title ? __( '(no title)' ) : html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES ) ) . '”', array_values( array_unique( $titles ) ) );
		return implode( ', ', array_slice( $titles, 0, 5 ) ) . ( count( $titles ) > 5 ? ', …' : '' );
	};
	$posts  = true === $is_confirmed ? array() : WP_Change_Log::get_posts_to_publish( $ids );
	if ( $posts ) {
		/* translators: %s: Titles of posts. */
		$answer['question'] = sprintf( __( 'Visitors can see this again then: %s.' ), $names( array_column( $posts, 'post_title' ) ) );
		return $answer;
	}

	$result = wp_undo_change( $ids );
	if ( is_wp_error( $result ) ) {
		$answer['message'] = $result->get_error_message();
		return $answer;
	}
	$sentences = array( $result['items'] ? __( 'Undone.' ) : __( 'Nothing was undone.' ) );
	if ( $result['others'] ) {
		$reasons     = array_unique( array_filter( array_column( $result['others'], 'reason' ), 'is_string' ) );
		$sentences[] = trim(
			sprintf(
				/* translators: 1: Titles. 2: Why, as a sentence. */
				__( 'This stays as it is: %1$s. %2$s' ),
				$names( array_column( $result['others'], 'title' ) ),
				implode( ' ', array_slice( $reasons, 0, 2 ) )
			)
		);
	}
	$answer['message'] = implode( ' ', array_merge( $sentences, array_slice( $result['cannot_undo'], 0, 3 ) ) );
	$answer['isDone']  = $result['is_done'];
	return $answer;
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
			// The table ignores spaces, so without this, nobody would know that they change.
			$has_spaces = wp_admin_app_has_changed_spaces( $field[ $from ], $field[ $to ] );
			if ( $diff || $has_spaces ) {
				$fields[] = array(
					'id'        => $name,
					'name'      => $label,
					'diff'      => (string) $diff,
					'hasSpaces' => $has_spaces,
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
		'others'   => _wp_describe_other_proposals( $post->ID, $proposal->ID ),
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
