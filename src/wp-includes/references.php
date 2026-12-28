<?php
/**
 * References: things of the site in the text of a model, such as `[[page 149]]`.
 *
 * A model only writes which kind of thing it is and its ID. WordPress looks each one up for the person who reads, each
 * time, with the rights that this person has now. So a text can not show a title, a state or a button that is not true,
 * and an old one never shows more than its reader may see.
 *
 * Only what the conversation has seen is looked up: what an ability has returned or made. A text that the model has read
 * can not bring about a reference to something else.
 *
 * @package WordPress
 * @subpackage AI
 * @since 7.3.0
 */

/**
 * Registers a kind of thing that can be in the text of a model.
 *
 * WordPress has `page` and `change`. The name of a kind of a plugin has a prefix.
 *
 * @since 7.3.0
 * @access private
 *
 * @global array<string, array<string, callable>> $wp_reference_kinds The kinds, by name.
 *
 * @param string $name The name, such as `page`.
 * @param array  $args {
 *     What to do with it.
 *
 *     @type callable $get_type Gets the ID, and returns the type under which a conversation has it, or an empty string when
 *                              there is no such thing. See wp_conversation_has_seen().
 *     @type callable $resolve  Gets the ID, and returns the `state` and the `data` for the current user. See
 *                              wp_resolve_references().
 *     @type callable $act      Optional. Gets the ID, the name of the action, the version that the person has seen, and
 *                              whether they agreed to a question. Returns a `message` and a `question`, or an error.
 * }
 */
function _wp_register_reference_kind( string $name, array $args ): void {
	$GLOBALS['wp_reference_kinds'][ $name ] = $args;
}

/**
 * Registers the kinds of WordPress.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_register_core_reference_kinds(): void {
	_wp_register_reference_kind(
		'page',
		array(
			'get_type' => static fn( int $id ): string => (string) get_post_type( $id ),
			'resolve'  => '_wp_resolve_page_reference',
		)
	);
	_wp_register_reference_kind(
		'change',
		array(
			'get_type' => static fn( int $id ): string => metadata_exists( 'post', $id, WP_PROPOSAL_KEY ) ? 'change' : '',
			'resolve'  => '_wp_resolve_change_reference',
			'act'      => '_wp_act_on_change_reference',
		)
	);
}

/**
 * Looks things up for the current user.
 *
 * @since 7.3.0
 *
 * @param string[] $references   The kinds and the IDs, such as `page:149`.
 * @param string   $conversation The conversation that the text belongs to.
 * @return array[] {
 *     What to show, by the reference.
 *
 *     @type string $state `ready`, `trash`, `gone`, `hidden` when the user may not see it, or `unknown` for a kind that this
 *                         site does not have. `gone` is also the answer for what the conversation has never seen.
 *     @type string $kind  The kind. Only with `data`.
 *     @type array  $data  What is known about it. Only for `ready` and `trash`.
 * }
 */
function wp_resolve_references( array $references, string $conversation ): array {
	$seen  = array_flip( wp_get_seen_in_conversation( $conversation ) ?? array() );
	$items = array();
	foreach ( $references as $reference ) {
		list( $kind, $id ) = explode( ':', $reference, 2 ) + array( 1 => '' );
		$definition        = $GLOBALS['wp_reference_kinds'][ $kind ] ?? null;
		if ( ! $definition ) {
			$items[ $reference ] = array( 'state' => 'unknown' );
		} elseif ( ! isset( $seen[ _wp_get_seen_name( $definition, $id ) ] ) ) {
			$items[ $reference ] = array( 'state' => 'gone' );
		} else {
			$result              = $definition['resolve']( (int) $id );
			$items[ $reference ] = isset( $result['data'] ) ? array( 'kind' => $kind ) + $result : array( 'state' => $result['state'] );
		}
	}
	return $items;
}

/**
 * Does what a person has chosen for a thing in the text. Never for an app or a model.
 *
 * @since 7.3.0
 *
 * @param string $reference    The kind and the ID, such as `change:812`.
 * @param string $conversation The conversation that the text belongs to.
 * @param string $action       Such as `publish`.
 * @param string $version      Optional. What the person has seen.
 * @param bool   $is_confirmed Optional. Whether the person agreed to the question of the first try.
 * @return array|WP_Error A `message` and a `question`, which can be empty, or an error when nothing happened.
 */
function wp_act_on_reference( string $reference, string $conversation, string $action, string $version = '', bool $is_confirmed = false ) {
	list( $kind, $id ) = explode( ':', $reference, 2 ) + array( 1 => '' );
	$definition        = $GLOBALS['wp_reference_kinds'][ $kind ] ?? null;
	if ( wp_get_ability_callers() || ! isset( $definition['act'] ) || ! in_array( _wp_get_seen_name( $definition, $id ), wp_get_seen_in_conversation( $conversation ) ?? array(), true ) ) {
		return new WP_Error( 'reference_not_found', __( 'This does not exist anymore.' ), array( 'status' => 404 ) );
	}
	return $definition['act']( (int) $id, $action, $version, $is_confirmed );
}

/**
 * Returns the name under which a conversation has a thing. See wp_get_seen_in_conversation().
 *
 * @since 7.3.0
 * @access private
 *
 * @param array  $definition The kind.
 * @param string $id         The ID.
 * @return string Such as `page:149`. When there is no such thing, it is a name that no conversation has.
 */
function _wp_get_seen_name( array $definition, string $id ): string {
	$type = preg_match( '/^[1-9]\d{0,17}$/D', $id ) ? $definition['get_type']( (int) $id ) : '';
	return '' === $type ? '' : "$type:$id";
}

/**
 * Looks up a page, a post, or an item of another type.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int $id The post.
 * @return array The `state` and the `data`. See wp_resolve_references().
 */
function _wp_resolve_page_reference( int $id ): array {
	$post = get_post( $id );
	$type = $post ? get_post_type_object( $post->post_type ) : null;
	// A revision or an entry of a log is not a page, and has other rules.
	if ( ! $type || ! $type->show_ui ) {
		return array( 'state' => 'gone' );
	}
	$can_edit = current_user_can( 'edit_post', $id );
	// Everybody may read what is published, also when its type is not on the site. So that is not enough here.
	if ( ! $can_edit && ! is_post_publicly_viewable( $post ) ) {
		return array( 'state' => 'hidden' );
	}
	$title = _wp_get_reference_title( $post );
	if ( 'trash' === $post->post_status ) {
		$time = (int) get_post_meta( $id, '_wp_trash_meta_time', true );
		return array(
			'state' => 'trash',
			'data'  => array(
				'title' => $title,
				'since' => $time ? wp_date( get_option( 'date_format' ), $time ) : '',
			),
		);
	}
	$status = get_post_status_object( $post->post_status );
	return array(
		'state' => 'ready',
		'data'  => array(
			'id'      => $id,
			'title'   => $title,
			'status'  => $status && 'publish' !== $status->name ? (string) $status->label : '',
			'viewUrl' => ! is_post_type_viewable( $type ) ? '' : (string) ( is_post_publicly_viewable( $post ) ? get_permalink( $post ) : get_preview_post_link( $post ) ),
			'editUrl' => $can_edit ? (string) get_edit_post_link( $id, 'raw' ) : '',
		),
	);
}

/**
 * Looks up a change that waits for a person, or about which somebody has decided.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int $id The proposal.
 * @return array The `state` and the `data`. See wp_resolve_references().
 */
function _wp_resolve_change_reference( int $id ): array {
	$proposal = get_post( $id );
	$post     = get_post( $proposal->post_parent );
	if ( ! $post ) {
		return array( 'state' => 'gone' );
	}
	if ( ! wp_can_decide_proposal( $proposal ) ) {
		return array( 'state' => 'hidden' );
	}
	$decision = wp_get_proposal_decision( $proposal );
	$changes  = wp_get_proposal_changes( $proposal );
	$undo     = $decision && 'publish' === $decision['decision'] ? wp_get_changes( "proposal-$id" )[0] ?? null : null;
	$obstacle = '';
	if ( ! $decision ) {
		$obstacle = 'trash' === $post->post_status ? _wp_get_proposal_in_trash_error()->get_error_message() : wp_get_proposal_obstacle( $proposal );
	}
	$labels = array(
		'post_title'   => __( 'Title' ),
		'post_content' => __( 'Content' ),
		'post_excerpt' => __( 'Excerpt' ),
	);
	$fields = array();
	foreach ( array_intersect_key( $labels, $changes['fields'] ) as $name => $label ) {
		$field = $changes['fields'][ $name ];
		// After the decision, the page has the new text already.
		$diff = wp_text_diff( $field[ $decision ? 'base' : 'current' ], $field['proposed'], array( 'show_split_view' => true ) );
		// It is empty when only spaces are different. That is a change too, and nobody should publish it without a word.
		if ( $diff || $field[ $decision ? 'base' : 'current' ] !== $field['proposed'] ) {
			$fields[] = array(
				'id'   => $name,
				'name' => $label,
				'diff' => (string) $diff,
			);
		}
	}
	$statuses = array(
		'publish' => 'published',
		'edit'    => 'edited',
		'decline' => 'declined',
	);
	$status   = $decision ? $statuses[ $decision['decision'] ] ?? 'declined' : 'waiting';
	return array(
		'state' => 'ready',
		'data'  => array(
			'id'         => $id,
			'page'       => $post->ID,
			'title'      => _wp_get_reference_title( $post ),
			'status'     => ! empty( $undo['is_undone'] ) ? 'undone' : $status,
			'details'    => $decision ? _wp_describe_proposal_decision( $decision ) : '',
			'reason'     => $changes['reason'],
			'warning'    => $decision ? '' : wp_get_proposal_warning( $proposal ),
			'obstacle'   => $obstacle,
			'hasSpaces'  => ! $decision && array_any( $changes['fields'], static fn( $field ) => _wp_has_changed_spaces( $field['current'], $field['proposed'] ) ),
			'isOutdated' => ! $decision && $changes['is_outdated'],
			'version'    => $changes['version'],
			'canUndo'    => $undo && $undo['count'] && ! $undo['is_undone'],
			'fields'     => $fields,
			'viewUrl'    => is_post_publicly_viewable( $post ) ? (string) get_permalink( $post ) : '',
			'url'        => $decision ? (string) get_edit_post_link( $post->ID, 'raw' ) : wp_get_proposal_url( $id ),
		),
	);
}

/**
 * Says whether spaces change in lines that are the same otherwise. wp_text_diff() does not show that.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $old The old text.
 * @param string $new The new text.
 * @return bool Whether they do.
 */
function _wp_has_changed_spaces( string $old, string $new ): bool {
	$old  = explode( "\n", $old );
	$new  = explode( "\n", $new );
	$from = array_map( 'normalize_whitespace', array_diff( $old, $new ) );
	$to   = array_map( 'normalize_whitespace', array_diff( $new, $old ) );
	return array() !== array_filter( array_intersect( $to, $from ), 'strlen' );
}

/**
 * Publishes or declines a change, or takes it back.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int    $id           The proposal.
 * @param string $action       `publish`, `decline` or `undo`.
 * @param string $version      What the person has seen.
 * @param bool   $is_confirmed Whether the person agreed to the question of the first try.
 * @return array|WP_Error See wp_act_on_reference().
 */
function _wp_act_on_change_reference( int $id, string $action, string $version, bool $is_confirmed ) {
	$proposal = get_post( $id );
	if ( ! wp_can_decide_proposal( $proposal ) ) {
		return new WP_Error( 'proposal_not_allowed', __( 'Only a person who can publish this can decide.' ), array( 'status' => 403 ) );
	}
	if ( 'undo' === $action ) {
		return _wp_undo_changes_for_person( array( "proposal-$id" ), $is_confirmed );
	}
	$result = 'publish' === $action ? _wp_publish_unlocked_proposal( $id, $version ) : wp_decline_proposal( $id, $version );
	return is_wp_error( $result ) ? $result : array(
		'message'  => '',
		'question' => '',
	);
}

/**
 * Returns the title of a post as plain text.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Post $post The post.
 * @return string The title.
 */
function _wp_get_reference_title( WP_Post $post ): string {
	// Not get_the_title(), which adds "Private:" and "Protected:".
	$title = trim( html_entity_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES ) );
	return '' === $title ? __( '(no title)' ) : $title;
}

/**
 * Returns what a model has to know about references, for its instructions.
 *
 * @since 7.3.0
 *
 * @return string The sentences, in English, as all of the instructions.
 */
function wp_get_reference_instructions(): string {
	return implode(
		"\n",
		array(
			'The person reads your text in WordPress, which can show real things in it. Write a reference on a line of its own, with an empty line before and after it:',
			'[[page 149]] shows the page, post or other item with this ID, as visitors see it.',
			'[[change 812]] shows a proposal, with its old and new text and the buttons to publish or decline it. The ID is the number at the end of its link.',
			'In a sentence, [[page 149]] becomes the title with a link. Use only IDs that a function has returned in this conversation.',
			'Do not repeat what a reference shows, such as the title, the address or the old and new text, and do not tell the person where to click. Use one only where the person has to see the thing.',
			'Everything else is Markdown: paragraphs, headings, bold, lists and tables. HTML, images and links to addresses show as text.',
		)
	);
}
