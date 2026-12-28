<?php
/**
 * Admin app: one sentence for each change that waits, for the list of "Changes".
 *
 * It is plain text, with the old and the new words on their own. The browser shows it as text, too. When there is no
 * sentence that says it, there are words such as "2 images" or "4 places".
 *
 * @package WordPress
 * @subpackage Administration
 */

/** How many changes the list shows at once. */
const WP_ADMIN_APP_CHANGES_PER_PAGE = 20;

/** How much of a text is compared, in bytes. It counts from the first difference to the last one. */
const WP_ADMIN_APP_MAX_COMPARED_TEXT = 50 * KB_IN_BYTES;

/**
 * Registers the function that gets the sentences of the next page of the list.
 */
function wp_admin_app_register_change_summaries() {
	wp_register_admin_app_function(
		'changes/summarize',
		array(
			'callback'            => 'wp_admin_app_get_change_summaries',
			// The function checks each proposal.
			'permission_callback' => static fn() => current_user_can( 'read' ),
		)
	);
}
add_action( 'admin_init', 'wp_admin_app_register_change_summaries' );

/**
 * Returns a summary for each of these proposals that the current user can decide about.
 *
 * @param mixed $ids The IDs of the proposals. Only the first page of them counts.
 * @return array[] The summaries, by the ID. See wp_admin_app_summarize_change().
 */
function wp_admin_app_get_change_summaries( $ids ) {
	$ids = array_unique( array_map( 'intval', array_filter( (array) $ids, 'is_scalar' ) ) );
	// The same check as for opening one.
	$parents = array_intersect_key( _wp_get_proposal_ids_to_decide(), array_flip( array_slice( $ids, 0, WP_ADMIN_APP_CHANGES_PER_PAGE ) ) );
	// One query for all of them.
	_prime_post_caches( array_merge( array_keys( $parents ), array_values( $parents ) ), false );
	$summaries = array();
	foreach ( array_keys( $parents ) as $id ) {
		$proposal = wp_get_proposal( $id );
		if ( $proposal ) {
			$summaries[ $id ] = wp_admin_app_summarize_change( wp_get_proposal_changes( $proposal )['fields'] );
		}
	}
	return $summaries;
}

/**
 * Says in one sentence what is different.
 *
 * @param array[] $fields By the name of the field: the `current` and the `proposed` text.
 * @return array{ sentence: array|null, words: string } The `sentence` has `before`, `old`, `new` and `after`. Without one,
 *                                                      there are `words`.
 */
function wp_admin_app_summarize_change( $fields ) {
	$old    = array();
	$new    = array();
	$images = 0;
	$others = 0;
	foreach ( $fields as $name => $field ) {
		if ( $field['current'] === $field['proposed'] ) {
			continue;
		}
		$lines = _wp_admin_app_get_changed_lines( $field['current'], $field['proposed'] );
		if ( null === $lines ) {
			return array(
				'sentence' => null,
				'words'    => __( 'A large change' ),
			);
		}
		$from    = _wp_admin_app_get_texts( $lines[0] );
		$to      = _wp_admin_app_get_texts( $lines[1] );
		$is_text = $from !== $to;
		$old     = $is_text ? array_merge( $old, array_values( array_diff( $from, $to ) ) ) : $old;
		$new     = $is_text ? array_merge( $new, array_values( array_diff( $to, $from ) ) ) : $new;
		$count   = max( substr_count( implode( $lines[0] ), '<img' ), substr_count( implode( $lines[1] ), '<img' ) );
		$images += $count;
		// Tags in the same line, such as the address of a link next to a word that changes.
		$is_other = ! $is_text || ( count( $from ) === count( $to ) && _wp_admin_app_get_tags( $lines[0] ) !== _wp_admin_app_get_tags( $lines[1] ) );
		$others  += $is_other && ! $count ? 1 : 0;
	}

	$places = max( count( $old ), count( $new ) );
	$words  = '';
	if ( 1 === $places && ! $images && ! $others ) {
		$sentence = _wp_admin_app_get_changed_sentence( $old[0] ?? '', $new[0] ?? '' );
		if ( $sentence ) {
			return array(
				'sentence' => $sentence,
				'words'    => '',
			);
		}
	}
	if ( $images && ! $places && ! $others ) {
		/* translators: %s: Number of images. */
		$words = sprintf( _n( '%s image', '%s images', $images ), number_format_i18n( $images ) );
	} elseif ( $places ) {
		$places += $images + $others;
		/* translators: %s: Number of places in a text that change. */
		$words = sprintf( _n( '%s place', '%s places', $places ), number_format_i18n( $places ) );
	} else {
		// Such as the address of a link, or the settings of a block.
		$words = __( 'Something that is not in the text' );
	}
	return array(
		'sentence' => null,
		'words'    => $words,
	);
}

/**
 * Returns the lines that only one of two texts has.
 *
 * What is the same at the start and at the end does not count, which takes no time also for a long text.
 *
 * @access private
 *
 * @param string $old The old text.
 * @param string $new The new text.
 * @return array[]|null The old and the new lines, or null when there is too much to compare.
 */
function _wp_admin_app_get_changed_lines( $old, $new ) {
	$shorter = min( strlen( $old ), strlen( $new ) );
	$start   = strspn( $old ^ $new, "\0" );
	$start   = (int) strrpos( substr( "\n" . $old, 0, $start + 1 ), "\n" );
	$end     = min( strspn( strrev( $old ) ^ strrev( $new ), "\0" ), $shorter - $start );
	// To the end of the line.
	$next = $end ? strpos( substr( $old, -$end ) . "\n", "\n" ) : 0;
	$end  = max( 0, $end - $next );
	$from = substr( $old, $start, strlen( $old ) - $start - $end );
	$to   = substr( $new, $start, strlen( $new ) - $start - $end );
	if ( strlen( $from ) + strlen( $to ) > WP_ADMIN_APP_MAX_COMPARED_TEXT ) {
		return null;
	}
	$from = explode( "\n", $from );
	$to   = explode( "\n", $to );
	return array( array_diff( $from, $to ), array_diff( $to, $from ) );
}

/**
 * Says whether spaces change in lines that are the same otherwise. They count in code, for example.
 *
 * @param string $old The old text.
 * @param string $new The new text.
 * @return bool Whether they do.
 */
function wp_admin_app_has_changed_spaces( $old, $new ) {
	if ( $old === $new ) {
		return false;
	}
	if ( normalize_whitespace( $old ) === normalize_whitespace( $new ) ) {
		return true;
	}
	$old  = explode( "\n", $old );
	$new  = explode( "\n", $new );
	$from = array_map( 'normalize_whitespace', array_diff( $old, $new ) );
	$to   = array_map( 'normalize_whitespace', array_diff( $new, $old ) );
	return array() !== array_filter( array_intersect( $to, $from ), 'strlen' );
}

/**
 * Returns what people read of lines of markup.
 *
 * @access private
 *
 * @param string[] $lines The lines.
 * @return string[] The texts. Lines without one are not there.
 */
function _wp_admin_app_get_texts( $lines ) {
	$texts = array_map( static fn( $line ) => trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $line ), ENT_QUOTES ) ) ), $lines );
	return array_values( array_filter( $texts, 'strlen' ) );
}

/**
 * Returns the tags in lines of markup.
 *
 * @access private
 *
 * @param string[] $lines The lines.
 * @return string[] The tags, with their attributes.
 */
function _wp_admin_app_get_tags( $lines ) {
	preg_match_all( '/<[^>]+>/', implode( $lines ), $matches );
	return $matches[0];
}

/**
 * Splits two versions of a sentence into what is the same and what is not, and cuts it around the change.
 *
 * @access private
 *
 * @param string $old The old sentence. Can be empty.
 * @param string $new The new sentence. Can be empty.
 * @return array{ before: string, old: string, new: string, after: string }|null The pieces, or null for a text that is not UTF-8.
 */
function _wp_admin_app_get_changed_sentence( $old, $new ) {
	$from = preg_split( '/(?<=\s)/u', $old );
	$to   = preg_split( '/(?<=\s)/u', $new );
	if ( ! $from || ! $to ) {
		return null;
	}
	$start = 0;
	while ( isset( $from[ $start ], $to[ $start ] ) && $from[ $start ] === $to[ $start ] ) {
		++$start;
	}
	$end  = 0;
	$most = min( count( $from ), count( $to ) ) - $start;
	while ( $end < $most && $from[ count( $from ) - 1 - $end ] === $to[ count( $to ) - 1 - $end ] ) {
		++$end;
	}
	$before  = implode( array_slice( $from, 0, $start ) );
	$after   = $end ? implode( array_slice( $from, -$end ) ) : '';
	$removed = implode( array_slice( $from, $start, count( $from ) - $start - $end ) );
	$added   = implode( array_slice( $to, $start, count( $to ) - $start - $end ) );
	if ( $after && preg_match( '/\s$/u', '' === $added ? $removed : $added ) ) {
		$after = ' ' . $after;
	}
	$cut = static fn( $text, $length ) => mb_strlen( $text ) > $length ? rtrim( mb_substr( $text, 0, $length ) ) . '…' : $text;
	if ( mb_strlen( $before ) > 80 ) {
		// The end of it, from the start of a word.
		$before = '…' . preg_replace( '/^\S*\s/u', '', mb_substr( $before, -80 ) );
	}
	return array(
		'before' => $before,
		'old'    => $cut( rtrim( $removed ), 120 ),
		'new'    => $cut( rtrim( $added ), 160 ),
		'after'  => $cut( $after, 60 ),
	);
}
