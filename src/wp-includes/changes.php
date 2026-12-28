<?php
/**
 * Changes: everything that one request of a person to an app or an agent did, so that all of it can be undone.
 *
 * While something runs as a change, WordPress notes what each thing was before: the fields of a post, its terms, its
 * featured image, styles, settings. What can not go back, such as an email, is noted as a sentence. No ability and no
 * plugin has to do anything for this.
 *
 * What people do themselves in the admin is not noted. They have the undo and the revisions of the editor.
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * Runs something as part of a change, so that everything that it saves can be undone together.
 *
 *     wp_run_as_change( $run->id, static fn() => $ability->execute( $input ) );
 *
 * Several calls with the same ID add to the same change, also in other requests. Inside of a change, this only runs the
 * callback, so the ID is always the one of the outermost work.
 *
 * @since 7.3.0
 *
 * @param string   $id       ID of the change, such as the one of a run. Up to 64 letters, numbers, `-` and `_`.
 * @param callable $callback What to run.
 * @param string   $title    Optional. What the person asked for, in a few words.
 * @return mixed What the callback returns, or a WP_Error if the ID is not valid or the change of somebody else.
 */
function wp_run_as_change( string $id, callable $callback, string $title = '' ) {
	return WP_Change_Log::run( $id, $callback, $title );
}

/**
 * Returns the ID of the change that runs now.
 *
 * What an app does without an ID of its own is one change for each request.
 *
 * @since 7.3.0
 *
 * @return string ID, or an empty string if this is not part of a change.
 */
function wp_get_change_id(): string {
	return WP_Change_Log::get_id();
}

/**
 * Returns the changes that were made for the current user, the newest first.
 *
 * An app only gets the ones that it made itself.
 *
 * @since 7.3.0
 *
 * @param string $id Optional. Only the one with this ID.
 * @return array[] {
 *     List of changes. They are kept for 30 days.
 *
 *     @type string   $id          ID.
 *     @type string   $title       What the person asked for, or who made the change.
 *     @type string   $date        When it started, in GMT and ISO 8601 format.
 *     @type int      $count       How many things it changed.
 *     @type array[]  $items       The things, each with `type`, `id`, `title`, and `action` (`create`, `update`, `trash`, or
 *                                 `delete`), and `site` for another one of a network.
 *     @type string[] $cannot_undo Sentences about what can not go back.
 *     @type bool     $is_undone   Whether somebody took it back.
 * }
 */
function wp_get_changes( string $id = '' ): array {
	return WP_Change_Log::get_changes( $id );
}

/**
 * Takes changes back: everything goes back to what it was before.
 *
 * What somebody has changed since stays as it is, block by block in content, and key by key in global styles. Calling it again goes on where it stopped, and does nothing twice.
 * Undoing is a change with an ID of its own, so it can be undone too. Several changes go back together, the newest first,
 * because an app often needs more than one request for what a person asked for.
 *
 * This can publish a post, when the change was to unpublish it. The ability `core/change-undo` asks the person before that.
 *
 * @since 7.3.0
 *
 * @param string|string[] $ids     ID of the change, or several.
 * @param float           $seconds Optional. How long this can take. Default 20.
 * @return array|WP_Error {
 *     The result, or an error if the current user does not have one of these changes.
 *
 *     @type bool     $is_done     Whether there was time for all of it. Otherwise, call this again.
 *     @type string   $change      ID of the change that undoing it made.
 *     @type array[]  $items       What is as before now, each with `type`, `id`, and `title`.
 *     @type array[]  $others      What stays as it is, also with a `reason`. When only some blocks of a post stay, it has
 *                                 their names in `blocks`, and the `url` of the revision that shows the change.
 *     @type string[] $cannot_undo Sentences about what can not go back.
 * }
 */
function wp_undo_change( $ids, float $seconds = 20 ) {
	return WP_Change_Log::undo( array_map( 'strval', (array) $ids ), $seconds );
}

/**
 * Takes changes back for a person who has clicked "Undo", and says in sentences what happened.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string[] $ids          The IDs of wp_get_changes().
 * @param bool     $is_confirmed Whether the person has agreed that this publishes something.
 * @return array `question` when somebody has to agree first, or the `message`, and whether it `isDone`.
 */
function _wp_undo_changes_for_person( array $ids, bool $is_confirmed ): array {
	$answer = array(
		'question' => '',
		'message'  => '',
		'isDone'   => true,
	);
	$names  = static function ( $titles ) {
		$titles = array_map( static fn( $title ) => '“' . ( '' === (string) $title ? __( '(no title)' ) : html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES ) ) . '”', array_values( array_unique( $titles ) ) );
		return implode( ', ', array_slice( $titles, 0, 5 ) ) . ( count( $titles ) > 5 ? ', …' : '' );
	};
	$posts  = $is_confirmed ? array() : WP_Change_Log::get_posts_to_publish( $ids );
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
