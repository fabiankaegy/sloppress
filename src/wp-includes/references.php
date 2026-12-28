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
 * Returns a kind.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $name The name.
 * @return array<string, callable>|null See _wp_register_reference_kind(). Null when there is no such kind.
 */
function _wp_get_reference_kind( string $name ): ?array {
	if ( ! isset( $GLOBALS['wp_reference_kinds']['page'] ) ) {
		_wp_register_core_reference_kinds();
	}
	return $GLOBALS['wp_reference_kinds'][ $name ] ?? null;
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
		$definition        = _wp_get_reference_kind( $kind );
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
	$definition        = _wp_get_reference_kind( $kind );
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
			'image'   => $can_edit || '' === $post->post_password ? _wp_get_reference_image( $post ) : '',
		),
	);
}

/**
 * Returns the address of a small version of an image, only for a file of this site.
 *
 * Another server would see who looks at the text, and its address could have what a model has read.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_HTML_Tag_Processor $img Is at the image.
 * @return string The address, or an empty string.
 */
function _wp_get_local_image_url( WP_HTML_Tag_Processor $img ): string {
	$src = $img->get_attribute( 'src' );
	// Browsers leave out some letters, as this does. So it comes before the check.
	$src = is_string( $src ) ? sanitize_url( $src, array( 'http', 'https' ) ) : '';
	if ( ! _wp_is_file_in_uploads( $src ) ) {
		return '';
	}
	// The class only says which image it is. Anybody can write another number there, so the file has to be the same.
	$id   = preg_match( '/(?:^|\s)wp-image-(\d+)(?:\s|$)/', (string) $img->get_attribute( 'class' ), $match ) ? (int) $match[1] : 0;
	$meta = $id ? wp_get_attachment_metadata( $id ) : false;
	if ( $meta && wp_image_file_matches_image_meta( $src, $meta, $id ) ) {
		$small = wp_get_attachment_image_url( $id, 'thumbnail' );
		$src   = $small ? $small : $src;
	}
	return $src;
}

/**
 * Says whether an address is a file of the uploads, and not another address of the site that only starts like one.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $url The address.
 * @return bool Whether it is.
 */
function _wp_is_file_in_uploads( string $url ): bool {
	$uploads = wp_get_upload_dir()['baseurl'] . '/';
	$path    = rawurldecode( substr( $url, strlen( $uploads ) ) );
	return str_starts_with( $url, $uploads ) && ! preg_match( '#[?\#\\\\]|(^|/)\.\.?(/|$)#', $path );
}

/**
 * Returns the image that stands for a page in a list: the first one that has no text for people who do not see it, because
 * such a list is mostly about these. Otherwise, it is the featured image, or the first one.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Post $post The post. The user may read it.
 * @return string The address of a small version, or an empty string.
 */
function _wp_get_reference_image( WP_Post $post ): string {
	$first = '';
	// Visitors do not get all of the content, such as a block that somebody has hidden.
	$img = new WP_HTML_Tag_Processor( current_user_can( 'edit_post', $post->ID ) ? $post->post_content : '' );
	while ( $img->next_tag( 'IMG' ) ) {
		$url = _wp_get_local_image_url( $img );
		if ( '' === $url ) {
			continue;
		}
		if ( '' === trim( (string) $img->get_attribute( 'alt' ) ) ) {
			return $url;
		}
		$first = '' === $first ? $url : $first;
	}
	$featured = get_the_post_thumbnail_url( $post, 'thumbnail' );
	return $featured && wp_parse_url( $featured, PHP_URL_HOST ) === wp_parse_url( wp_get_upload_dir()['baseurl'], PHP_URL_HOST ) ? $featured : $first;
}

/**
 * Returns the images whose alternative text changes, when nothing else does.
 *
 * It puts the new texts into the old content, and only when that is exactly the new one, the images say all of the change.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $old The content.
 * @param string $new The new one.
 * @return array[] Each with the `url` of a small version, and the `old` and the `new` text. Empty when something else changes.
 */
function _wp_get_changed_image_texts( string $old, string $new ): array {
	$images = array();
	$from   = new WP_HTML_Tag_Processor( $old );
	$to     = new WP_HTML_Tag_Processor( $new );
	while ( $from->next_tag( 'IMG' ) ) {
		if ( ! $to->next_tag( 'IMG' ) ) {
			return array();
		}
		$before = $from->get_attribute( 'alt' );
		$after  = $to->get_attribute( 'alt' );
		if ( $before === $after ) {
			continue;
		}
		// The readable comparison names letters that nobody sees, and this does not.
		if ( ! is_string( $after ) || 0 !== preg_match( '/[\p{Cf}\p{Cc}\p{Zl}\p{Zp}\x{115f}\x{1160}\x{3164}\x{ffa0}]/u', $after ) ) {
			return array();
		}
		$images[] = array(
			'url' => _wp_get_local_image_url( $from ),
			'old' => is_string( $before ) ? $before : '',
			'new' => $after,
		);
		$from->set_attribute( 'alt', $after );
	}
	return $from->get_updated_html() === $new ? $images : array();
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
				'id'     => $name,
				'name'   => $label,
				'diff'   => (string) $diff,
				// Empty as soon as something else changes, too.
				'images' => 'post_content' === $name ? _wp_get_changed_image_texts( $field[ $decision ? 'base' : 'current' ], $field['proposed'] ) : array(),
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
			'edits'      => $decision ? array() : _wp_get_simple_edits( $proposal, $changes ),
			'viewUrl'    => is_post_publicly_viewable( $post ) ? (string) get_permalink( $post ) : '',
			'url'        => $decision ? (string) get_edit_post_link( $post->ID, 'raw' ) : wp_get_proposal_url( $id ),
		),
	);
}

/**
 * Returns the texts of a proposal that can go into an editor that has the post open, without anything else.
 *
 * Only words with simple formats: no block, no setting and no HTML that does something. It puts the new texts into the
 * post as it is now, and only when that is exactly the proposal, nothing else is different.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Post $proposal The proposal.
 * @param array   $changes  See wp_get_proposal_changes().
 * @return array[] Each with the `block`, the `attribute`, and its `old` and `new` value. Empty when the person has to look at
 *                 the proposal itself.
 */
function _wp_get_simple_edits( WP_Post $proposal, array $changes ): array {
	if ( array( 'post_content' ) !== array_keys( $changes['fields'] ) || $changes['is_outdated'] ) {
		return array();
	}
	$post    = get_post( $proposal->post_parent );
	$flatten = static function ( array $blocks ) use ( &$flatten ): array {
		$all = array();
		foreach ( $blocks as $block ) {
			$inner = $block['innerBlocks'] ?? array();
			unset( $block['innerBlocks'] );
			array_push( $all, $block, ...$flatten( $inner ) );
		}
		return $all;
	};
	$read    = static function ( string $content ) use ( $flatten, $post ): array {
		$outline = WP_Block_Markup::read( $content, null, $post->post_type );
		$blocks  = is_wp_error( $outline ) || ! $outline ? $outline : WP_Block_Markup::read( $content, array_column( $outline, 'ref' ), $post->post_type );
		return is_wp_error( $blocks ) ? array() : $flatten( $blocks );
	};
	$before  = $read( $changes['fields']['post_content']['current'] );
	$after   = $read( $changes['fields']['post_content']['proposed'] );
	if ( ! $before || array_column( $before, 'name' ) !== array_column( $after, 'name' ) || count( $before ) !== count( $after ) ) {
		return array();
	}

	$edits   = array();
	$updates = array();
	foreach ( $before as $index => $block ) {
		$old  = (array) ( $block['attributes'] ?? array() );
		$new  = (array) ( $after[ $index ]['attributes'] ?? array() );
		$type = WP_Block_Type_Registry::get_instance()->get_registered( $block['name'] ?? '' );
		foreach ( array_keys( $old + $new ) as $name ) {
			if ( ( $old[ $name ] ?? null ) === ( $new[ $name ] ?? null ) ) {
				continue;
			}
			$schema = $type->attributes[ $name ] ?? array();
			if ( ! in_array( 'rich-text', array( $schema['type'] ?? '', $schema['source'] ?? '' ), true ) || ! isset( $old[ $name ], $new[ $name ] ) || ! _wp_is_simple_text( $new[ $name ], $old[ $name ] ) ) {
				return array();
			}
			$edits[]   = array(
				'block'     => $block['name'],
				'attribute' => $name,
				'old'       => $old[ $name ],
				'new'       => $new[ $name ],
			);
			$updates[] = array(
				'action'     => 'update',
				'ref'        => $block['ref'],
				'attributes' => array( $name => $new[ $name ] ),
			);
		}
	}
	// This finds everything that the comparison above does not know.
	return $updates && WP_Block_Markup::edit( $changes['fields']['post_content']['current'], $updates, $post->post_type ) === $changes['fields']['post_content']['proposed'] ? $edits : array();
}

/**
 * Says whether a text only has words and simple formats, and no link that was not there with the same words.
 *
 * @since 7.3.0
 * @access private
 *
 * @param mixed $new The new text, as HTML.
 * @param mixed $old The text that it replaces.
 * @return bool Whether it is.
 */
function _wp_is_simple_text( $new, $old ): bool {
	if ( ! is_string( $new ) || ! is_string( $old ) || ! WP_Block_HTML_Node::can_be_saved( $new ) ) {
		return false;
	}
	// Links that are the same with their words, so "Cancel" can not get the address of "Pay". Not more often than before.
	preg_match_all( '#<a\s[^<>]*>[^<>]*</a>#i', $old, $matches );
	foreach ( $matches[0] as $link ) {
		$at = strpos( $new, $link );
		if ( false !== $at ) {
			$new = substr_replace( $new, '', $at, strlen( $link ) );
		}
	}
	$processor = new WP_HTML_Tag_Processor( $new );
	while ( $processor->next_token() ) {
		if ( '#text' === $processor->get_token_type() ) {
			continue;
		}
		if (
			'#tag' !== $processor->get_token_type() ||
			! in_array( $processor->get_tag(), array( 'STRONG', 'EM', 'CODE', 'S', 'SUB', 'SUP', 'BR' ), true ) ||
			$processor->get_attribute_names_with_prefix( '' )
		) {
			return false;
		}
	}
	return ! $processor->paused_at_incomplete_token();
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
			'[[pages 12 34 56]] lists several of them with checkboxes, at most 20. Use it when the person should choose with which ones you go on. They answer with the same reference.',
			'In a sentence, [[page 149]] becomes the title with a link. Use only IDs that a function has returned in this conversation.',
			'Do not repeat what a reference shows, such as the title, the address or the old and new text, and do not tell the person where to click. Use one only where the person has to see the thing.',
			'Everything else is Markdown: paragraphs, headings, bold, lists and tables. HTML, images and links to addresses show as text.',
		)
	);
}
