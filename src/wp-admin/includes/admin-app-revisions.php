<?php
/**
 * Admin app: the screen that compares the revisions of a post.
 *
 * `revision.php` checks what the user can see, and prepares the data for its script. The app
 * has that data, and asks for the other differences with the ajax action of the script.
 *
 * @see gutenberg/routes/admin-screen/revisions/
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Reads the revisions that `revision.php` gave to its script.
 *
 * @global WP_Post $post The post.
 *
 * @return array|null {
 *     The data for the component, or null when there is none.
 *
 *     @type int     $postId    The ID of the post.
 *     @type string  $editUrl   The URL of the editor.
 *     @type string  $lockedBy  The name of someone else who is editing the post, so that nobody can restore a revision.
 *     @type array[] $authors   The `name` and the markup of the `avatar` of each author.
 *     @type array[] $revisions The revisions, from old to new. The `author` of each is the index in `$authors`.
 *     @type int     $from      The ID of the revision to compare with. It is 0 for the first one.
 *     @type int     $to        The ID of the revision.
 *     @type bool    $isCompare Whether the user picks both.
 *     @type array[] $diffs     The differences that are already there, with an `id` such as `12:34`, and the `fields`.
 * }
 */
function wp_admin_app_read_revisions() {
	global $post;

	$script = (string) wp_scripts()->get_data( 'revisions', 'data' );
	if ( ! preg_match( '/var _wpRevisionsSettings = (.+);$/m', $script, $matches ) ) {
		return null;
	}
	$settings = json_decode( $matches[1], true );
	if ( ! $post || empty( $settings['revisionData'] ) ) {
		return null;
	}

	$authors   = array();
	$revisions = array();
	foreach ( $settings['revisionData'] as $revision ) {
		// One author can have hundreds of revisions.
		$author = array_search( $revision['author'], $authors, true );
		if ( false === $author ) {
			$author    = count( $authors );
			$authors[] = $revision['author'];
		}
		$revisions[] = array(
			'id'         => (int) $revision['id'],
			'author'     => $author,
			'date'       => $revision['date'],
			'timeAgo'    => $revision['timeAgo'],
			'isAutosave' => (bool) $revision['autosave'],
			'isCurrent'  => ! empty( $revision['current'] ),
			'restoreUrl' => $revision['restoreUrl'] ? $revision['restoreUrl'] : null,
		);
	}

	$lock = wp_check_post_lock( $post->ID );
	return array(
		'type'      => 'revisions',
		'postId'    => $post->ID,
		'editUrl'   => get_edit_post_link( $post->ID, 'url' ),
		'lockedBy'  => $lock ? get_the_author_meta( 'display_name', $lock ) : '',
		'authors'   => array_map(
			static function ( $author ) {
				return array(
					'name'   => (string) $author['name'],
					'avatar' => (string) $author['avatar'],
				);
			},
			$authors
		),
		'revisions' => $revisions,
		'from'      => (int) $settings['from'],
		'to'        => (int) $settings['to'],
		'isCompare' => (bool) $settings['compareTwoMode'],
		'diffs'     => $settings['diffData'],
	);
}
