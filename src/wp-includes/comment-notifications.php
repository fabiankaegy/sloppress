<?php
/**
 * The notifications about comments that are for one person: a note that mentions them, and a comment on their post.
 *
 * While one waits for someone, the comment has an empty row in its meta, with the person in the key. Only keys have an
 * index in the database, so the number for the toolbar needs no comments. The row goes away when it is finished.
 *
 * @package WordPress
 */

/** How many can wait for one person, of each kind. The oldest ones go first. */
const _WP_MAX_WAITING_COMMENTS = 100;

/**
 * Registers the kinds.
 *
 * @access private
 */
function _wp_register_comment_notification_kinds() {
	foreach ( array(
		'core/mention'     => array(
			'label'  => __( 'Mention' ),
			'plural' => __( 'Mentions' ),
			'icon'   => 'core/at-symbol',
		),
		'core/own-comment' => array(
			'label'  => __( 'On your post' ),
			'plural' => __( 'On your posts' ),
			'icon'   => 'core/comment',
		),
	) as $name => $kind ) {
		wp_register_notification_kind(
			$name,
			$kind + array(
				'count_callback' => static fn( $later ) => count( array_diff( _wp_get_waiting_comments( $name ), $later ) ),
				'items_callback' => static fn( $args ) => _wp_get_waiting_comment_notifications( $name, $args ),
			)
		);
	}
}

/**
 * Returns the key of the meta that says that a comment waits for someone.
 *
 * @access private
 *
 * @param string $kind    The name of the kind.
 * @param int    $user_id The person.
 * @return string The key.
 */
function _wp_get_waiting_comment_key( $kind, $user_id ) {
	return "_waits:$kind:$user_id";
}

/**
 * Returns the comments that wait for the current user.
 *
 * @access private
 *
 * @global wpdb $wpdb The database.
 *
 * @param string $kind The name of the kind.
 * @return int[] The IDs, with the newest first.
 */
function _wp_get_waiting_comments( $kind ) {
	global $wpdb;

	$user_id = get_current_user_id();
	if ( ! $user_id ) {
		return array();
	}
	$ids = wp_cache_get( $user_id, 'waiting_comments' );
	if ( ! is_array( $ids ) ) {
		// Both kinds at once, because every screen has the number of both.
		$ids  = array();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, comment_id FROM $wpdb->commentmeta WHERE meta_key IN ( %s, %s ) ORDER BY comment_id DESC", _wp_get_waiting_comment_key( 'core/mention', $user_id ), _wp_get_waiting_comment_key( 'core/own-comment', $user_id ) ) );
		foreach ( $rows as $row ) {
			$ids[ $row->meta_key ][] = (int) $row->comment_id;
		}
		wp_cache_set( $user_id, $ids, 'waiting_comments' );
	}
	return $ids[ _wp_get_waiting_comment_key( $kind, $user_id ) ] ?? array();
}

/**
 * Forgets the numbers of a person when a comment starts or stops to wait for them.
 *
 * @access private
 *
 * @param int|int[] $meta_ids   The rows.
 * @param int       $comment_id The comment.
 * @param string    $meta_key   The key.
 */
function _wp_clean_waiting_comments_cache( $meta_ids, $comment_id = 0, $meta_key = '' ) {
	if ( str_starts_with( $meta_key, '_waits:' ) ) {
		wp_cache_delete( (int) substr( $meta_key, strrpos( $meta_key, ':' ) + 1 ), 'waiting_comments' );
	}
}

/**
 * Returns whom a comment is for.
 *
 * @access private
 *
 * @param WP_Comment $comment The comment.
 * @return string[] The name of the kind, by the ID of the user.
 */
function _wp_get_people_of_comment( $comment ) {
	$people = array();
	if ( 'note' === $comment->comment_type ) {
		$people = array_fill_keys( wp_get_note_mentioned_user_ids( $comment->comment_content ), 'core/mention' );
	} elseif ( 'comment' === $comment->comment_type && '1' === $comment->comment_approved ) {
		$people = array( (int) get_post_field( 'post_author', $comment->comment_post_ID ) => 'core/own-comment' );
	}
	unset( $people[ (int) $comment->user_id ] );
	// Notes are only for people who can edit the post, and so is finishing something.
	return array_filter( $people, static fn( $user_id ) => $user_id && user_can( $user_id, 'edit_comment', $comment->comment_ID ), ARRAY_FILTER_USE_KEY );
}

/**
 * Lets a comment wait for someone.
 *
 * @access private
 *
 * @global wpdb $wpdb The database.
 *
 * @param int    $comment_id The comment.
 * @param string $kind       The name of the kind.
 * @param int    $user_id    The person.
 */
function _wp_let_comment_wait( $comment_id, $kind, $user_id ) {
	global $wpdb;

	$key = _wp_get_waiting_comment_key( $kind, $user_id );
	if ( metadata_exists( 'comment', $comment_id, $key ) ) {
		return;
	}
	add_comment_meta( $comment_id, $key, '', true );
	// A busy site has more than anyone reads, and the number has to stay fast.
	$old = $wpdb->get_col( $wpdb->prepare( "SELECT meta_id FROM $wpdb->commentmeta WHERE meta_key = %s ORDER BY comment_id DESC LIMIT %d, 100", $key, _WP_MAX_WAITING_COMMENTS ) );
	foreach ( $old as $meta_id ) {
		delete_metadata_by_mid( 'comment', (int) $meta_id );
	}
}

/**
 * Stops comments from waiting.
 *
 * @access private
 *
 * @param int[]    $comment_ids The comments.
 * @param int|null $user_id     Optional. Only for this person. Default everyone.
 */
function _wp_stop_comments_waiting( $comment_ids, $user_id = null ) {
	foreach ( $comment_ids as $comment_id ) {
		foreach ( array_keys( (array) get_comment_meta( $comment_id ) ) as $key ) {
			if ( str_starts_with( $key, '_waits:' ) && ( null === $user_id || str_ends_with( $key, ":$user_id" ) ) ) {
				delete_comment_meta( $comment_id, $key );
			}
		}
	}
}

/**
 * Returns the notes of the thread that a note is in.
 *
 * @access private
 *
 * @param WP_Comment $note The note.
 * @return int[] The IDs.
 */
function _wp_get_notes_of_thread( $note ) {
	$first = (int) $note->comment_parent ? (int) $note->comment_parent : (int) $note->comment_ID;
	return array_merge(
		array( $first ),
		array_map(
			'intval',
			get_comments(
				array(
					'parent' => $first,
					'type'   => 'note',
					'status' => 'any',
					'fields' => 'ids',
				)
			)
		)
	);
}

/**
 * Tells the people that a new comment is for, and finishes what it answers.
 *
 * It runs where WordPress sends its emails, so an import tells nobody.
 *
 * @access private
 *
 * @param int|WP_Comment $comment     The comment.
 * @param mixed          $request     Optional. Not used.
 * @param bool           $is_creating Optional. Whether it is new. Default true.
 */
function _wp_add_comment_notifications( $comment, $request = null, $is_creating = true ) {
	$comment = get_comment( $comment );
	if ( ! $comment || ! $is_creating ) {
		return;
	}
	$parent  = (int) $comment->comment_parent;
	$user_id = (int) $comment->user_id;
	if ( $parent && $user_id ) {
		_wp_stop_comments_waiting( 'note' === $comment->comment_type ? _wp_get_notes_of_thread( $comment ) : array( $parent ), $user_id );
	}
	foreach ( _wp_get_people_of_comment( $comment ) as $person => $kind ) {
		_wp_let_comment_wait( (int) $comment->comment_ID, $kind, $person );
	}
}

/**
 * Follows a comment that is approved or goes away, and a note that is resolved.
 *
 * @access private
 *
 * @param string     $new_status The new status.
 * @param string     $old_status The old status.
 * @param WP_Comment $comment    The comment.
 */
function _wp_update_comment_notifications( $new_status, $old_status = '', $comment = null ) {
	if ( ! $comment ) {
		return;
	}
	if ( 'note' === $comment->comment_type ) {
		// An open note is not approved. Approving the first one resolves the thread.
		if ( 'unapproved' !== $new_status ) {
			_wp_stop_comments_waiting( (int) $comment->comment_parent ? array( (int) $comment->comment_ID ) : _wp_get_notes_of_thread( $comment ) );
		}
	} elseif ( 'approved' !== $new_status ) {
		_wp_stop_comments_waiting( array( (int) $comment->comment_ID ) );
	} elseif ( 'unapproved' === $old_status ) {
		// The one who approved it has read it.
		foreach ( array_diff_key( _wp_get_people_of_comment( $comment ), array( get_current_user_id() => true ) ) as $person => $kind ) {
			_wp_let_comment_wait( (int) $comment->comment_ID, $kind, $person );
		}
	}
}

/**
 * Says whether the current user is done with a comment.
 *
 * @param int  $comment_id The comment.
 * @param bool $is_done    Optional. Whether it is done. Otherwise, it waits again. Default true.
 * @return bool Whether the comment is for this user.
 */
function wp_finish_comment_notification( $comment_id, $is_done = true ) {
	$user_id = get_current_user_id();
	$comment = get_comment( $comment_id );
	$kind    = $comment ? _wp_get_people_of_comment( $comment )[ $user_id ] ?? '' : '';
	if ( '' === $kind ) {
		return false;
	}
	if ( $is_done ) {
		_wp_stop_comments_waiting( array( (int) $comment->comment_ID ), $user_id );
	} else {
		_wp_let_comment_wait( (int) $comment->comment_ID, $kind, $user_id );
	}
	return true;
}

/**
 * Returns the comments that wait for the current user.
 *
 * @access private
 *
 * @param string $kind The name of the kind.
 * @param array  $args Which ones. See wp_register_notification_kind().
 * @return array[] The notifications, by ID.
 */
function _wp_get_waiting_comment_notifications( $kind, $args ) {
	$ids = _wp_get_waiting_comments( $kind );
	if ( null !== $args['include'] ) {
		$ids = array_intersect( $ids, $args['include'] );
	}
	$ids = array_diff( $ids, $args['exclude'] );
	if ( ! $ids ) {
		return array();
	}

	$is_note  = 'core/mention' === $kind;
	$comments = get_comments(
		array(
			'comment__in' => $ids,
			'type'        => $is_note ? 'note' : 'comment',
			'status'      => 'any',
		) + _wp_get_comment_notification_query( $args )
	);
	$items    = array();
	foreach ( $comments as $comment ) {
		$id = (int) $comment->comment_ID;
		if ( ! current_user_can( 'edit_comment', $id ) ) {
			// This person has another role now, or the post another author. The number should not have it either.
			_wp_stop_comments_waiting( array( $id ), get_current_user_id() );
			continue;
		}
		$post_id = (int) $comment->comment_post_ID;
		$parent  = (int) $comment->comment_parent;
		$before  = $parent ? get_comment( $parent ) : null;
		/* translators: 1: Name of a person, 2: Title of a post. */
		$title = $is_note ? __( '%1$s mentioned you on “%2$s”' ) : __( '%1$s commented on “%2$s”' );
		$reply = array(
			'post'   => $post_id,
			// All answers to a note are next to each other.
			'parent' => $is_note && $parent ? $parent : $id,
		);
		if ( $is_note ) {
			$reply += array(
				'type'   => 'note',
				'status' => 'hold',
			);
		}
		$items[ $id ] = _wp_get_comment_notification_texts( $comment, $title ) + array(
			/* translators: %s: The start of a comment. */
			'line'    => $before ? sprintf( __( 'Answer to “%s”' ), _wp_shorten_name( str_replace( "\n", ' ', _wp_get_notification_text( $before->comment_content ) ) ) ) : '',
			'actions' => array(
				array(
					'label'    => __( 'Reply' ),
					'field'    => array(
						'name'  => 'content',
						'label' => __( 'Your answer' ),
						'send'  => __( 'Reply' ),
					),
					'requests' => array(
						array(
							'path' => '/wp/v2/comments',
							'data' => $reply,
						),
					),
					'done'     => __( 'Your answer is there' ),
				),
				array(
					'label' => $is_note ? __( 'Open post' ) : __( 'View' ),
					'url'   => $is_note ? get_edit_post_link( $post_id, 'raw' ) : get_comment_link( $comment ),
				),
				array(
					'label'    => __( 'Done' ),
					'requests' => array(
						array(
							'path' => '/wp/v2/notifications/done',
							'data' => array( 'comment' => $id ),
						),
					),
					'undo'     => array(
						'path' => '/wp/v2/notifications/done',
						'data' => array(
							'comment' => $id,
							'isDone'  => false,
						),
					),
					'done'     => __( 'Done' ),
				),
			),
		);
	}
	return $items;
}

add_action( 'init', '_wp_register_comment_notification_kinds' );
add_action( 'comment_post', '_wp_add_comment_notifications', 10, 1 );
add_action( 'rest_insert_comment', '_wp_add_comment_notifications', 10, 3 );
add_action( 'transition_comment_status', '_wp_update_comment_notifications', 10, 3 );
add_action( 'added_comment_meta', '_wp_clean_waiting_comments_cache', 10, 3 );
add_action( 'deleted_comment_meta', '_wp_clean_waiting_comments_cache', 10, 3 );
// The people have other IDs on another site.
add_filter( 'wxr_export_skip_commentmeta', static fn( $skip, $key ) => $skip || str_starts_with( $key, '_waits:' ), 10, 2 );
