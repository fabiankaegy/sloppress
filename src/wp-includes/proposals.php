<?php
/**
 * Proposals: changes to something published that wait for a person.
 *
 * A proposal is a revision with the status `pending`. WordPress only lists revisions with the status `inherit`, so a
 * proposal does not count as one: it is not in the list, does not get cleaned up, and the next save does not compare
 * with it. It goes away with its post.
 *
 * It holds the title, the content and the excerpt, and what these were when it was made. So the person who decides sees
 * when the post has changed since then.
 *
 * @package WordPress
 * @subpackage Abilities API
 * @since 7.3.0
 */

/**
 * The key for what a proposal changes.
 *
 * @since 7.3.0
 * @access private
 */
const WP_PROPOSAL_KEY = '_wp_proposal';

/**
 * How many proposals for one post can wait at the same time, for one person. An app can come back with a new ID.
 *
 * @since 7.3.0
 * @access private
 */
const WP_PROPOSALS_PER_PERSON = 10;

/**
 * Stores a proposal in place of a change.
 *
 * Each app of a person has one for each post. The next one of the same app takes its place, and keeps its address. It is
 * about the post as it is now, so it does not have the changes of the one before. When nobody knows which app it is, the
 * first one stays.
 *
 * @since 7.3.0
 *
 * @param int    $post_id The post.
 * @param array  $changes The new `post_title`, `post_content` and `post_excerpt`, without slashes. Only those that change.
 * @param string $app     Optional. The name of the app that made it.
 * @param string $reason  Optional. Why, as the app says it.
 * @return int|WP_Error The ID of the proposal, or an error when nothing was stored.
 */
function wp_create_proposal( int $post_id, array $changes, string $app = '', string $reason = '' ) {
	$post = get_post( $post_id );
	if ( ! $post || ! current_user_can( 'edit_post', $post_id ) ) {
		return new WP_Error( 'proposal_not_allowed', __( 'You can not change this.' ), array( 'status' => 403 ) );
	}
	$changes = array_intersect_key( $changes, array_flip( array( 'post_title', 'post_content', 'post_excerpt' ) ) );
	$base    = array_intersect_key( $post->to_array(), $changes );
	if ( $changes === $base ) {
		return new WP_Error( 'proposal_empty', __( 'This changes nothing.' ), array( 'status' => 400 ) );
	}
	$source = _wp_get_proposal_source( wp_get_ability_callers() );
	$open   = wp_get_proposals(
		array(
			'post_parent' => $post_id,
			'author'      => get_current_user_id(),
		)
	);
	$before = null;
	foreach ( $open as $other ) {
		if ( _wp_get_proposal_meta( $other )['source'] === $source ) {
			$before = $other;
		}
	}
	if ( $before && '' === $source ) {
		// Nobody knows if it is from the same app, so it must not take the place of the first one.
		return new WP_Error(
			'proposal_exists',
			sprintf(
				/* translators: %s: URL. */
				__( 'There is already a proposal for this that waits for a person, and a second one would not have its changes. A person has to publish or decline it first: %s Then send all changes in one call.' ),
				wp_get_proposal_url( $before->ID )
			),
			array( 'status' => 409 )
		);
	}
	if ( ! $before && count( $open ) >= WP_PROPOSALS_PER_PERSON ) {
		return new WP_Error( 'too_many_proposals', __( 'Too many proposals for this wait for a person. Somebody has to decide about them first.' ), array( 'status' => 429 ) );
	}

	// The page as it is now, if it has no revision yet. Otherwise nobody could see what changed after the proposal.
	wp_save_post_revision( $post_id );

	$now = current_time( 'mysql' );
	$id  = wp_insert_post(
		wp_slash(
			array(
				'ID'             => $before ? $before->ID : 0,
				'post_type'      => 'revision',
				'post_status'    => 'pending',
				'post_parent'    => $post_id,
				'post_author'    => get_current_user_id(),
				'post_name'      => "$post_id-proposal",
				'post_date'      => $now,
				'post_date_gmt'  => get_gmt_from_date( $now ),
				'post_title'     => $changes['post_title'] ?? $post->post_title,
				'post_content'   => $changes['post_content'] ?? $post->post_content,
				'post_excerpt'   => $changes['post_excerpt'] ?? $post->post_excerpt,
				'post_mime_type' => $post->post_mime_type,
				'post_password'  => $post->post_password,
			)
		),
		true
	);
	if ( ! is_wp_error( $id ) ) {
		// Not `update_post_meta()`, which would add it to the post.
		update_metadata(
			'post',
			$id,
			WP_PROPOSAL_KEY,
			wp_slash(
				array(
					'base'   => $base,
					'app'    => $app,
					'reason' => _wp_get_reason_of_app( $reason ),
					'source' => $source,
				)
			)
		);
	}
	return $id;
}

/**
 * Returns what a proposal is from: the app, and what works for it. People see its name and not this.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array[] $callers See wp_get_ability_callers().
 * @return string The source. An empty string when one of them does not say which one it is.
 */
function _wp_get_proposal_source( array $callers ): string {
	$ids = array();
	foreach ( $callers as $caller ) {
		if ( ! is_scalar( $caller['id'] ?? null ) || '' === (string) $caller['id'] ) {
			return '';
		}
		$ids[] = array( (string) $caller['type'], (string) $caller['id'] );
	}
	return $ids ? md5( (string) wp_json_encode( $ids ) ) : '';
}

/**
 * Returns what is stored about a proposal, next to the text.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Post $proposal The proposal.
 * @return array{ base: array, app: string, reason: string, source: string } What is stored.
 */
function _wp_get_proposal_meta( WP_Post $proposal ): array {
	$meta = get_metadata( 'post', $proposal->ID, WP_PROPOSAL_KEY, true );
	$meta = is_array( $meta ) ? $meta : array();
	return array(
		'base'   => (array) ( $meta['base'] ?? array() ),
		'app'    => (string) ( $meta['app'] ?? '' ),
		'reason' => (string) ( $meta['reason'] ?? '' ),
		'source' => (string) ( $meta['source'] ?? '' ),
	);
}

/**
 * Returns the proposals that wait, with the newest first.
 *
 * It does not check what the user can do. See wp_can_decide_proposal().
 *
 * @since 7.3.0
 *
 * @param array $args Optional. More arguments for get_posts().
 * @return WP_Post[] The proposals.
 */
function wp_get_proposals( array $args = array() ): array {
	return get_posts(
		array(
			'post_type'        => 'revision',
			'post_status'      => 'pending',
			'orderby'          => 'ID',
			'suppress_filters' => true,
		) + $args + array( 'numberposts' => 100 )
	);
}

/**
 * Returns a proposal.
 *
 * @since 7.3.0
 *
 * @param int $id The ID.
 * @return WP_Post|null The proposal, or null when there is none, for example because somebody has decided.
 */
function wp_get_proposal( int $id ): ?WP_Post {
	$proposal = $id > 0 ? get_post( $id ) : null;
	return $proposal && 'revision' === $proposal->post_type && 'pending' === $proposal->post_status && get_post( $proposal->post_parent ) ? $proposal : null;
}

/**
 * Says whether the current user can publish or decline a proposal. Never an app or an AI, whoever it works for.
 *
 * @since 7.3.0
 *
 * @param WP_Post $proposal The proposal.
 * @return bool Whether the user can.
 */
function wp_can_decide_proposal( WP_Post $proposal ): bool {
	return ! wp_get_ability_callers()
		&& current_user_can( 'edit_post', $proposal->post_parent )
		&& current_user_can( 'publish_post', $proposal->post_parent );
}

/**
 * Returns the address where a person decides about a proposal.
 *
 * @since 7.3.0
 *
 * @param int $id The proposal.
 * @return string The URL.
 */
function wp_get_proposal_url( int $id ): string {
	return admin_url( "index.php?page=proposals&proposal=$id" );
}

/**
 * Returns the address of a proposal in the editor, where the page shows with the changes marked.
 *
 * @since 7.3.0
 *
 * @param WP_Post $proposal The proposal.
 * @return string The URL. An empty string when the post does not have the block editor.
 */
function wp_get_proposal_editor_url( WP_Post $proposal ): string {
	$url = use_block_editor_for_post( $proposal->post_parent ) ? get_edit_post_link( $proposal->post_parent, 'raw' ) : '';
	return $url ? add_query_arg( 'proposal', $proposal->ID, $url ) : '';
}

/**
 * Returns the address of the newest revision of a post in the editor, which marks its changes on the page.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int $post_id The post.
 * @return string The URL. An empty string when there are no revisions to compare.
 */
function _wp_get_newest_revision_url( int $post_id ): string {
	$revisions = wp_get_latest_revision_id_and_total_count( $post_id );
	return is_wp_error( $revisions ) || $revisions['count'] < 2 || ! wp_revisions_enabled( get_post( $post_id ) )
		? ''
		: add_query_arg( 'revision', $revisions['latest_id'], (string) get_edit_post_link( $post_id, 'raw' ) );
}

/**
 * Adds the proposal in the address to the settings of the editor.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array                   $settings The settings.
 * @param WP_Block_Editor_Context $context  The editor.
 * @return array The settings. `proposal` is false when it is gone, or the user can not decide.
 */
function wp_add_proposal_editor_setting( $settings, $context ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks what shows.
	$id = isset( $_GET['proposal'] ) && is_scalar( $_GET['proposal'] ) ? absint( $_GET['proposal'] ) : 0;
	if ( ! $id || empty( $context->post ) ) {
		return $settings;
	}
	$proposal = wp_get_proposal( $id );
	if ( ! $proposal || $proposal->post_parent !== $context->post->ID || ! wp_can_decide_proposal( $proposal ) ) {
		$settings['proposal'] = false;
		return $settings;
	}
	$changes = wp_get_proposal_changes( $proposal );
	$warning = wp_get_proposal_warning( $proposal );
	$get     = static fn( string $name ): string => $changes['fields'][ $name ]['proposed'] ?? get_post( $proposal->post_parent )->$name;

	$settings['proposal'] = array(
		'id'         => $id,
		'version'    => $changes['version'],
		'title'      => $get( 'post_title' ),
		'content'    => $get( 'post_content' ),
		'excerpt'    => $get( 'post_excerpt' ),
		'date'       => mysql_to_rfc3339( $proposal->post_date ),
		'app'        => '' === $changes['app'] ? __( 'AI' ) : $changes['app'],
		'person'     => html_entity_decode( (string) get_the_author_meta( 'display_name', (int) $proposal->post_author ), ENT_QUOTES ),
		'reason'     => $changes['reason'],
		'warning'    => $warning['text'],
		'isRemoved'  => $warning['is_removed'],
		'isOutdated' => $changes['is_outdated'],
		'newerUrl'   => $changes['is_outdated'] ? _wp_get_newest_revision_url( $proposal->post_parent ) : '',
		'markupUrl'  => add_query_arg( 'view', 'markup', wp_get_proposal_url( $id ) ),
	);
	return $settings;
}

/**
 * Registers the routes with which the editor publishes and declines a proposal.
 *
 * An app gets an error there too: wp_can_decide_proposal() is only true for a person.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_register_proposal_routes(): void {
	register_rest_route(
		'wp-block-editor/v1',
		'/proposals/(?P<id>\d+)/(?P<action>publish|decline)',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'args'                => array(
				'version' => array(
					'type'    => 'string',
					'default' => '',
				),
			),
			'permission_callback' => static function ( $request ) {
				$proposal = wp_get_proposal( (int) $request['id'] );
				return $proposal ? wp_can_decide_proposal( $proposal ) : current_user_can( 'edit_posts' );
			},
			'callback'            => static function ( $request ) {
				$proposal = wp_get_proposal( (int) $request['id'] );
				$post     = $proposal ? $proposal->post_parent : 0;
				$result   = 'publish' === $request['action']
					? wp_publish_proposal( (int) $request['id'], $request['version'] )
					: wp_decline_proposal( (int) $request['id'], $request['version'] );
				return is_wp_error( $result ) ? $result : array(
					'url' => add_query_arg(
						array(
							'decided' => $request['action'],
							'post'    => $post,
						),
						admin_url( 'index.php?page=proposals' )
					),
				);
			},
		)
	);
}

/**
 * Returns what a proposal changes, and what has changed since it was made.
 *
 * @since 7.3.0
 *
 * @param WP_Post $proposal The proposal.
 * @return array {
 *     What it changes.
 *
 *     @type array[] $fields      By the name of the field in the post: `base`, `current` and `proposed`.
 *     @type bool    $is_outdated Whether one of these fields has changed since the proposal was made.
 *     @type string  $version     Stands for the fields as they are now, and for the proposal, which its app can replace.
 *                                Publishing needs it.
 *     @type string  $app         The name of the app that made it.
 *     @type string  $reason      Why, as the app says it. It is plain text, and nobody has checked it.
 * }
 */
function wp_get_proposal_changes( WP_Post $proposal ): array {
	$post   = get_post( $proposal->post_parent );
	$meta   = _wp_get_proposal_meta( $proposal );
	$fields = array();
	foreach ( $meta['base'] as $name => $base ) {
		$fields[ $name ] = array(
			'base'     => $base,
			'current'  => $post->$name,
			'proposed' => $proposal->$name,
		);
	}
	return array(
		'fields'      => $fields,
		// Somebody can have made the same change by hand.
		'is_outdated' => (bool) array_filter( $fields, static fn( $field ) => $field['current'] !== $field['base'] && $field['current'] !== $field['proposed'] ),
		'version'     => md5( (string) wp_json_encode( array_column( $fields, 'current' ) ) ) . '-' . md5( (string) wp_json_encode( array( array_map( static fn( $field ) => $field['proposed'], $fields ), $meta ) ) ),
		'app'         => $meta['app'],
		'reason'      => $meta['reason'],
	);
}

/**
 * Returns what WordPress removes from a text for somebody without the capability `unfiltered_html`.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $html    The HTML.
 * @param string $context The context for wp_kses().
 * @param string $place   Where it is, for people.
 * @return string[] What is removed, such as "<script> in Custom HTML".
 */
function _wp_get_removed_html( string $html, string $context, string $place ): array {
	$names = WP_Removed_Html::find( $html, wp_kses( $html, $context ) ) ?? array( __( 'markup that WordPress can not compare' ) );
	// The start of a tag says it already.
	$names = array_filter( $names, static fn( $name ) => ! str_starts_with( $name, '</' ) );
	/* translators: 1: HTML, such as "<script>" or "onclick". 2: Name of a block, such as "Custom HTML". */
	return array_map( static fn( $name ) => sprintf( __( '%1$s in %2$s' ), $name, $place ), array_values( $names ) );
}

/**
 * Returns the HTML in the blocks of some content that only people with the capability `unfiltered_html` can save.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $content The content.
 * @param string $before  The content before. A block that is there in the same way does not count.
 * @return string[] What was found, such as "<script> in Custom HTML".
 */
function _wp_find_unfiltered_html( string $content, string $before ): array {
	$read  = static function ( array $blocks ) use ( &$read ): array {
		$all = array();
		foreach ( $blocks as $block ) {
			$type  = $block['blockName'] ? WP_Block_Type_Registry::get_instance()->get_registered( $block['blockName'] ) : null;
			$inner = $block['innerBlocks'];
			// Only its own markup.
			$block['innerBlocks']  = array();
			$block['innerContent'] = array( $block['innerHTML'] );
			$all[]                 = array(
				'html'  => serialize_block( $block ),
				'title' => $type && $type->title ? $type->title : ( $block['blockName'] ?? __( 'Classic' ) ),
			);
			array_push( $all, ...$read( $inner ) );
		}
		return $all;
	};
	$known = array_count_values( array_column( $read( parse_blocks( $before ) ), 'html' ) );
	$found = array();
	foreach ( $read( parse_blocks( $content ) ) as $block ) {
		if ( ! empty( $known[ $block['html'] ] ) ) {
			--$known[ $block['html'] ];
			continue;
		}
		array_push( $found, ..._wp_get_removed_html( $block['html'], 'post', $block['title'] ) );
	}
	return $found;
}

/**
 * Returns a warning about HTML in a proposal that the page does not show, such as a script.
 *
 * It can be there when the app works for somebody who may use it. The one who publishes has to know.
 *
 * @since 7.3.0
 *
 * @param WP_Post $proposal The proposal.
 * @return array {
 *     The warning.
 *
 *     @type string $text       What it is and in which block, as a sentence. An empty string when there is nothing.
 *     @type string $short      The same for a list.
 *     @type bool   $is_removed Whether WordPress removes it when the current user publishes the proposal. Then this is
 *                              about everything in the post, and not only about what the proposal adds.
 * }
 */
function wp_get_proposal_warning( WP_Post $proposal ): array {
	$is_removed = ! current_user_can( 'unfiltered_html' );
	$found      = array();
	foreach ( wp_get_proposal_changes( $proposal )['fields'] as $name => $field ) {
		if ( 'post_content' === $name ) {
			$pieces = _wp_find_unfiltered_html( $field['proposed'], $is_removed ? '' : $field['current'] );
		} else {
			$pieces = _wp_get_removed_html( $field['proposed'], 'post_title' === $name ? 'title_save_pre' : 'post', 'post_title' === $name ? __( 'Title' ) : __( 'Excerpt' ) );
		}
		array_push( $found, ...$pieces );
	}
	$found = array_values( array_unique( $found ) );
	if ( ! $found ) {
		return array(
			'text'       => '',
			'short'      => '',
			'is_removed' => $is_removed,
		);
	}
	$count = count( $found );
	if ( $count > 5 ) {
		$found = array_slice( $found, 0, 5 );
		/* translators: %s: Number. */
		$found[] = sprintf( __( '%s more' ), number_format_i18n( $count - 5 ) );
	}
	$text = $is_removed
		/* translators: %s: List of HTML, such as "<script> in Custom HTML, onclick in Button". */
		? __( 'Your account may not save this, so it is removed when you publish: %s.' )
		/* translators: %s: List of HTML, such as "<script> in Custom HTML, onclick in Button". */
		: __( 'This adds code that the page view does not show: %s. Look at the markup before you publish it.' );
	return array(
		'text'       => sprintf( $text, implode( ', ', $found ) ),
		'short'      => $is_removed ? __( 'Has code that is removed' ) : __( 'Adds code' ),
		'is_removed' => $is_removed,
	);
}

/**
 * Publishes a proposal.
 *
 * @since 7.3.0
 *
 * @param int    $id      The proposal.
 * @param string $version The `version` of wp_get_proposal_changes() that the person has seen. When the post is another one
 *                        now, nothing happens, because this would overwrite something that the person does not know.
 * @return int|WP_Error The ID of the post, or an error when nothing changed.
 */
function wp_publish_proposal( int $id, string $version ) {
	$proposal = wp_get_proposal( $id );
	if ( ! $proposal ) {
		return new WP_Error( 'proposal_not_found', __( 'Somebody has already decided about this proposal.' ), array( 'status' => 404 ) );
	}
	if ( ! wp_can_decide_proposal( $proposal ) ) {
		return new WP_Error( 'proposal_not_allowed', __( 'Only a person who can publish this can decide.' ), array( 'status' => 403 ) );
	}
	$changes = wp_get_proposal_changes( $proposal );
	if ( ! hash_equals( $changes['version'], $version ) ) {
		return new WP_Error( 'proposal_outdated', __( 'This has changed while you were looking at it. Nothing was published. Look at the changes again.' ), array( 'status' => 409 ) );
	}
	$result = wp_update_post( wp_slash( array( 'ID' => $proposal->post_parent ) + array_map( static fn( $field ) => $field['proposed'], $changes['fields'] ) ), true );
	if ( ! is_wp_error( $result ) ) {
		wp_delete_post_revision( $id );
	}
	return $result;
}

/**
 * Declines a proposal. The post stays as it is.
 *
 * @since 7.3.0
 *
 * @param int    $id      The proposal.
 * @param string $version Optional. The `version` of wp_get_proposal_changes() that the person has seen. When the app has
 *                        sent another proposal in its place since then, that one stays.
 * @return true|WP_Error True, or an error.
 */
function wp_decline_proposal( int $id, string $version = '' ) {
	$proposal = wp_get_proposal( $id );
	if ( ! $proposal ) {
		return new WP_Error( 'proposal_not_found', __( 'Somebody has already decided about this proposal.' ), array( 'status' => 404 ) );
	}
	if ( ! wp_can_decide_proposal( $proposal ) ) {
		return new WP_Error( 'proposal_not_allowed', __( 'Only a person who can publish this can decide.' ), array( 'status' => 403 ) );
	}
	// It does not matter if the post changed.
	if ( '' !== $version && ! hash_equals( (string) strstr( wp_get_proposal_changes( $proposal )['version'], '-' ), (string) strstr( $version, '-' ) ) ) {
		return new WP_Error( 'proposal_outdated', __( 'There is a newer proposal from the same app in its place. Nothing was declined. Look at the changes again.' ), array( 'status' => 409 ) );
	}
	wp_delete_post_revision( $id );
	return true;
}

/**
 * Runs an ability that changes a post, and stores the change as a proposal in place of saving it.
 *
 * The ability does everything as always, with all of its checks. WordPress asks a filter right before it saves a post,
 * and there this takes what would be saved, and stops it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param callable $execute What the ability does.
 * @param mixed    $input   The prepared input.
 * @return WP_Error Always an error, because the output of the ability would say that something is saved. The code
 *                  `proposal_saved` is the good one.
 */
function _wp_propose_with_ability( callable $execute, $input ): WP_Error {
	$saved = null;
	$stop  = static function ( $is_empty, $postarr ) use ( &$saved ) {
		// The post from before the change gets a revision, when it has none. That changes nothing.
		if ( 'revision' === ( $postarr['post_type'] ?? '' ) ) {
			return $is_empty;
		}
		// The limits of an access token. What the app may not save, it may not propose.
		if ( is_wp_error( $is_empty ) ) {
			return $is_empty;
		}
		$saved = $saved ?? $postarr;
		return true;
	};
	add_filter( 'wp_insert_post_empty_content', $stop, PHP_INT_MAX, 2 );
	try {
		$result = $execute( $input );
	} finally {
		remove_filter( 'wp_insert_post_empty_content', $stop, PHP_INT_MAX );
	}
	if ( ! $saved ) {
		// It has not come that far, for example because of a block that is not valid.
		return is_wp_error( $result ) ? $result : new WP_Error( 'proposal_empty', __( 'This changes nothing.' ), array( 'status' => 400 ) );
	}

	$saved = wp_unslash( $saved );
	$post  = get_post( $saved['ID'] ?? 0 );
	if ( empty( $saved['ID'] ) || ! $post ) {
		return new WP_Error( 'proposal_not_possible', __( 'Only a person can publish something new here. Nothing was saved. Save it with the status `pending`, and a person can publish it.' ), array( 'status' => 403 ) );
	}

	$changes = array();
	foreach ( array_diff_key( $post->to_array(), array_flip( array( 'ID', 'post_modified', 'post_modified_gmt', 'filter', 'ancestors', 'post_category', 'tags_input', 'page_template', 'comment_count' ) ) ) as $name => $value ) {
		if ( array_key_exists( $name, $saved ) && (string) $saved[ $name ] !== (string) $value ) {
			$changes[ $name ] = $saved[ $name ];
		}
	}
	$others = array_diff( array_keys( $changes ), array( 'post_title', 'post_content', 'post_excerpt' ) );
	if ( $others ) {
		$message = in_array( 'post_status', $others, true )
			? __( 'Only a person can change who sees this. Nothing was saved. For a draft, set the status `pending`, and a person can publish it.' )
			/* translators: %s: Names of fields, such as "slug, author". */
			: __( 'Only the title, the content and the excerpt of something published can be proposed. Nothing was saved. Leave this out: %s.' );
		return new WP_Error( 'proposal_not_possible', sprintf( $message, str_replace( 'post_', '', implode( ', ', $others ) ) ), array( 'status' => 403 ) );
	}

	$before = array_column( wp_get_proposals( array( 'post_parent' => $post->ID ) ), 'ID' );
	$id     = wp_create_proposal( $post->ID, $changes, _wp_get_ability_caller_name( wp_get_ability_callers()[0] ), (string) ( $input['reason'] ?? '' ) );
	if ( is_wp_error( $id ) ) {
		return $id;
	}
	$is_new = ! in_array( $id, $before, true );
	return new WP_Error(
		'proposal_saved',
		sprintf(
			$is_new
				/* translators: %s: URL. */
				? __( 'The change is saved as a proposal, and nothing has changed for visitors. A person has to look at it and publish it. Give them this link: %s Do not send the change again.' )
				/* translators: %s: URL. */
				: __( 'This took the place of your last proposal for this, which nobody had decided about. It only has the changes of this call. If something from the last one is missing, send all changes in one call. Nothing has changed for visitors. A person has to look at it and publish it, at the same link: %s' ),
			wp_get_proposal_url( $id )
		),
		array(
			'status'   => 202,
			'proposal' => $id,
			'replaced' => ! $is_new,
			'url'      => wp_get_proposal_url( $id ),
		)
	);
}

/**
 * Returns the proposals that the current user can decide about.
 *
 * @since 7.3.0
 *
 * @return WP_Post[] The proposals, by ID, with the newest first.
 */
function _wp_get_proposals_to_decide(): array {
	static $cache = array();

	if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'edit_theme_options' ) ) {
		return array();
	}
	// The notifications and the menu both need them on every screen of the admin.
	$key = get_current_blog_id() . ':' . get_current_user_id() . ':' . wp_cache_get_last_changed( 'posts' );
	if ( ! isset( $cache[ $key ] ) ) {
		$cache = array( $key => array_filter( array_column( wp_get_proposals(), null, 'ID' ), 'wp_can_decide_proposal' ) );
	}
	return $cache[ $key ];
}

/**
 * Registers the notifications for proposals.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_register_proposal_notifications(): void {
	wp_register_notification_kind(
		'core/proposal',
		array(
			'label'          => __( 'Proposal' ),
			'plural'         => __( 'Proposals' ),
			'icon'           => 'core-admin/page',
			'count_callback' => static fn( $later ) => count( array_diff_key( _wp_get_proposals_to_decide(), array_flip( $later ) ) ),
			'items_callback' => '_wp_get_proposal_notifications',
		)
	);
}

/**
 * Returns the proposals that wait for the current user, as notifications.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $args Which ones. See wp_register_notification_kind().
 * @return array[] The notifications, by ID.
 */
function _wp_get_proposal_notifications( $args ): array {
	$items = array();
	foreach ( _wp_get_proposals_to_decide() as $id => $proposal ) {
		$date = (int) get_post_timestamp( $proposal );
		if ( in_array( $id, array_map( 'intval', $args['exclude'] ), true )
			|| ( null !== $args['include'] && ! in_array( $id, array_map( 'intval', $args['include'] ), true ) )
			|| ( null !== $args['before'] && $date > $args['before'] )
		) {
			continue;
		}
		$post    = get_post( $proposal->post_parent );
		$title   = html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES );
		$title   = '' === $title ? __( '(no title)' ) : $title;
		$changes = wp_get_proposal_changes( $proposal );
		$warning = wp_get_proposal_warning( $proposal )['text'];
		$app     = '' === $changes['app'] ? __( 'AI' ) : $changes['app'];
		/* translators: 1: Name of an app. 2: Title of a post. */
		$sentence     = __( '%1$s proposes a change to “%2$s”' );
		$items[ $id ] = array(
			'title'     => sprintf( $sentence, $app, _wp_shorten_name( $title ) ),
			'longTitle' => sprintf( $sentence, $app, $title ),
			/* translators: %s: Name of a person. */
			'line'      => sprintf( __( 'For %s' ), html_entity_decode( (string) get_the_author_meta( 'display_name', (int) $proposal->post_author ), ENT_QUOTES ) ),
			/* translators: %s: Why an app wants to change something, in its own words. */
			'text'      => '' !== $warning || '' === $changes['reason'] ? $warning : sprintf( __( '“%s”' ), $changes['reason'] ),
			'date'      => $date,
			'actions'   => array(
				array(
					'label' => __( 'Look at it' ),
					'url'   => wp_get_proposal_url( $id ),
				),
			),
		);
	}
	return array_slice( $items, 0, $args['number'], true );
}
