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
 * The key for who decided about a proposal, and what.
 *
 * @since 7.3.0
 * @access private
 */
const WP_PROPOSAL_DECISION_KEY = '_wp_proposal_decision';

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
	_wp_save_with_code_of_post( $post, array(), static fn() => wp_save_post_revision( $post_id ) );

	$now = current_time( 'mysql' );
	$id  = _wp_save_with_code_of_post(
		$post,
		$changes,
		static fn() => wp_insert_post(
			wp_slash(
				array(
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
		)
	);
	if ( $before && ! is_wp_error( $id ) && _wp_replace_proposal( $before, get_post( $id ) ) ) {
		$id = $before->ID;
	}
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
 * Puts the text of a new proposal in place of the one before, which keeps its address.
 *
 * A person can decide about that one at the same moment. Then it stays as it was, and the new one is a proposal of its own.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Post $before   The proposal before.
 * @param WP_Post $proposal The new one, which goes away when this works.
 * @return bool Whether it worked.
 */
function _wp_replace_proposal( WP_Post $before, WP_Post $proposal ): bool {
	global $wpdb;

	$where  = array(
		'ID'          => $before->ID,
		'post_status' => 'pending',
	);
	$fields = array( 'post_title', 'post_content', 'post_excerpt', 'post_date', 'post_date_gmt', 'post_modified', 'post_modified_gmt', 'post_password' );
	$is_new = $wpdb->update( $wpdb->posts, array_intersect_key( $proposal->to_array(), array_flip( $fields ) ), $where );
	clean_post_cache( $before->ID );
	// MySQL does not count a row when it has all of these values already.
	if ( ! $is_new && ! wp_get_proposal( $before->ID ) ) {
		return false;
	}
	wp_delete_post( $proposal->ID, true );
	return true;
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
	return _wp_can_decide_about( $proposal->post_parent );
}

/**
 * Says whether the current user can decide about proposals for a post.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int $post_id The post.
 * @return bool Whether the user can.
 */
function _wp_can_decide_about( int $post_id ): bool {
	return ! wp_get_ability_callers() && current_user_can( 'edit_post', $post_id ) && current_user_can( 'publish_post', $post_id );
}

/**
 * Checks if a post is a proposal that the current user must not read, also after the decision.
 *
 * Who can edit a published page can read its revisions, but a proposal is only for people who can publish it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Post $post The post.
 * @return bool Whether it is.
 */
function _wp_is_secret_proposal( WP_Post $post ): bool {
	return 'revision' === $post->post_type && metadata_exists( 'post', $post->ID, WP_PROPOSAL_KEY ) && ! wp_can_decide_proposal( $post );
}

/**
 * Only people who can publish a proposal have rights for its revision.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string[] $caps    The primitive capabilities that are needed.
 * @param string   $cap     The capability that something asked for.
 * @param int      $user_id The ID of the user.
 * @param array    $args    What it is about, such as the ID of a post.
 * @return string[] The capabilities.
 */
function _wp_map_proposal_caps( $caps, $cap, $user_id, $args ) {
	if ( ! in_array( $cap, array( 'read_post', 'edit_post', 'delete_post' ), true ) || ! isset( $args[0] ) ) {
		return $caps;
	}
	$post = get_post( $args[0] );
	if ( ! $post || 'revision' !== $post->post_type || ! metadata_exists( 'post', $post->ID, WP_PROPOSAL_KEY ) ) {
		return $caps;
	}
	return array_values( array_unique( array_merge( $caps, map_meta_cap( 'publish_post', $user_id, $post->post_parent ) ) ) );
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
	return admin_url( "index.php?page=changes&proposal=$id" );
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
 * @return array The settings. `proposal` is a sentence when it is gone, or the user can not decide.
 */
function wp_add_proposal_editor_setting( $settings, $context ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks what shows.
	$id = isset( $_GET['proposal'] ) && is_scalar( $_GET['proposal'] ) ? absint( $_GET['proposal'] ) : 0;
	if ( ! $id || empty( $context->post ) ) {
		return $settings;
	}
	$proposal = wp_get_proposal( $id );
	if ( ! $proposal || $proposal->post_parent !== $context->post->ID || ! wp_can_decide_proposal( $proposal ) ) {
		$settings['proposal'] = _wp_get_proposal_gone_error( $proposal ? 0 : $id )->get_error_message();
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
		'warning'    => $warning,
		'obstacle'   => wp_get_proposal_obstacle( $proposal ),
		'others'     => _wp_describe_other_proposals( $proposal->post_parent, $id ),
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
		'/proposals/(?P<id>\d+)/(?P<action>publish|edit|decline)',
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
					: wp_decline_proposal( (int) $request['id'], $request['version'], 'edit' === $request['action'] );
				return is_wp_error( $result ) ? $result : array(
					'url' => add_query_arg(
						array(
							'decided' => $request['action'],
							'post'    => $post,
						),
						admin_url( 'index.php?page=changes' )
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
 * Returns what a person has to know about a proposal that the page does not show: code, shortcodes, and other sites from
 * which it loads something or to which it links. Only what is new counts.
 *
 * Abilities refuse code, so it is only there when a plugin has allowed it.
 *
 * @since 7.3.0
 *
 * @param WP_Post $proposal The proposal.
 * @return string Sentences, or an empty string.
 */
function wp_get_proposal_warning( WP_Post $proposal ): string {
	$data = array();
	foreach ( wp_get_proposal_changes( $proposal )['fields'] as $name => $field ) {
		$data[ substr( $name, 5 ) ] = $field['proposed'];
	}
	$input = array(
		'where' => array(
			'type' => get_post_type( $proposal->post_parent ),
			'id'   => $proposal->post_parent,
		),
		'data'  => $data,
	);
	add_filter( 'wp_allow_unsafe_html_in_ability', '__return_true' );
	try {
		$text = WP_Ability_Content_Check::get( 'core/content-update', $input )->describe();
	} finally {
		remove_filter( 'wp_allow_unsafe_html_in_ability', '__return_true' );
	}

	// The address behind a text can change, and the page looks the same.
	$links = array();
	foreach ( wp_get_proposal_changes( $proposal )['fields'] as $field ) {
		$links += WP_Ability_Content_Check::get_new_links( $field['proposed'], $field['current'] );
	}
	$links = array_filter( array_map( '_wp_quote_for_question', array_map( 'strval', array_keys( $links ) ) ), static fn( $link ) => ! str_contains( $text, $link ) );
	if ( $links ) {
		/* translators: %s: Names of servers, such as "example.org". */
		$text .= ' ' . sprintf( __( 'It has links to other sites that were not there before: %s.' ), implode( ', ', $links ) );
	}
	return trim( $text );
}

/**
 * Says why the current user can not publish a proposal, although they can publish the post.
 *
 * It is about code, such as a script, that somebody without the capability `unfiltered_html` can not save. A person can
 * hardly judge what it does, and it runs for everybody who visits the page. What the page has already does not count.
 *
 * @since 7.3.0
 *
 * @param WP_Post $proposal The proposal.
 * @return string A sentence, or an empty string when nothing is in the way.
 */
function wp_get_proposal_obstacle( WP_Post $proposal ): string {
	if ( current_user_can( 'unfiltered_html' ) ) {
		return '';
	}
	$found = array();
	foreach ( wp_get_proposal_changes( $proposal )['fields'] as $name => $field ) {
		array_push( $found, ..._wp_find_new_code( $name, $field['proposed'], $field['current'] ) );
	}
	return $found
		/* translators: %s: List of HTML, such as "<script>, onclick". */
		? sprintf( __( 'You can not publish this, because your account may not save this code: %s. An administrator can.' ), implode( ', ', array_slice( array_unique( $found ), 0, 5 ) ) )
		: '';
}

/**
 * Finds code that a field of a post does not have yet: what WordPress removes for somebody without `unfiltered_html`.
 *
 * Code that is there already can only stay as it is: in a block that is the same, and at the same place of the same
 * containers. When an element such as `<template>` is around it, the HTML from there on has to stay too.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $field   Name of the field, such as `post_content`.
 * @param string $text    The new text.
 * @param string $current The text that the post has.
 * @return string[] Names, such as `<script>`. Empty when there is none.
 */
function _wp_find_new_code( string $field, string $text, string $current ): array {
	if ( $text === $current ) {
		return array();
	}
	$filter = static fn( string $html ): string => wp_kses( $html, 'post_title' === $field ? 'title_save_pre' : 'post' );
	$broken = array( __( 'broken HTML' ) );
	$found  = WP_Removed_Html::find( $text, $filter( $text ) );
	if ( array() === $found || 'post_content' !== $field ) {
		return $found ?? $broken;
	}

	$find_blocks = static function ( string $content ) use ( $filter, $broken ): array {
		$with_code = array();
		// All HTML before the current place, because an element can open in one block and close in another one.
		$before = '';
		$add    = static function ( array $block, string $around ) use ( &$add, &$with_code, &$before, $filter, $broken ): void {
			$chunks = $block['innerContent'];
			$own    = serialize_block(
				array(
					'innerBlocks'  => array(),
					'innerContent' => array_values( array_filter( $chunks, 'is_string' ) ),
				) + $block
			);
			$names  = WP_Removed_Html::find( $own, $filter( $own ) ) ?? $broken;
			if ( $names ) {
				$with_code[] = array( WP_Removed_Html::get_context( $before ) . $around . $own, $names );
			}
			$type = WP_Block_Type_Registry::get_instance()->get_registered( (string) $block['blockName'] );
			if ( null !== $block['blockName'] && ( ! $type || $type->is_dynamic() ) ) {
				// PHP adds HTML here that nobody knows. A text does not change what is open.
				$before .= ' ' . md5( $own ) . ' ';
			}
			$start = '';
			$index = 0;
			foreach ( $chunks as $chunk ) {
				if ( is_string( $chunk ) ) {
					$before .= $chunk;
					$start  .= $chunk;
				} else {
					$add( $block['innerBlocks'][ $index++ ], $around . $own . preg_replace( '/\s+/', '', $start ) );
				}
			}
		};
		foreach ( parse_blocks( $content ) as $block ) {
			$add( $block, '' );
		}
		return $with_code;
	};

	$there = array_count_values( array_map( 'md5', array_column( $find_blocks( $current ), 0 ) ) );
	// All of the content too, because HTML in one block can change what the HTML in the next one means.
	$new = WP_Removed_Html::find_new( $text, $filter( $text ), $current, $filter( $current ) ) ?? $broken;
	foreach ( $find_blocks( $text ) as list( $source, $names ) ) {
		$key = md5( $source );
		if ( empty( $there[ $key ] ) ) {
			array_push( $new, ...$names );
		} else {
			--$there[ $key ];
		}
	}
	return array_values( array_unique( $new ) );
}

/**
 * Saves something for a post, and keeps the code that the post has already.
 *
 * WordPress filters all fields of each save by somebody without `unfiltered_html`. So a new text in one block would remove
 * the script that an administrator has put into another one. A text with new code goes through the filter as always.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Post  $post   The post, as it is now.
 * @param string[] $fields The new texts by the name of their field.
 * @param callable $save   Saves the post or its revisions.
 * @return mixed What the callback returns.
 */
function _wp_save_with_code_of_post( WP_Post $post, array $fields, callable $save ) {
	if ( false === has_filter( 'content_save_pre', 'wp_filter_post_kses' ) ) {
		return $save();
	}
	$post_id = $post->ID;
	$allowed = array();
	foreach ( array( 'post_title', 'post_content', 'post_excerpt' ) as $name ) {
		foreach ( array_unique( array( $post->$name, $fields[ $name ] ?? $post->$name ) ) as $text ) {
			if ( ! _wp_find_new_code( $name, $text, $post->$name ) && _wp_find_new_code( $name, $text, '' ) ) {
				$allowed[ $name ][] = $text;
			}
		}
	}
	$keep = static function ( $data, $postarr, $original ) use ( $post_id, $allowed ) {
		if ( (int) ( $original[ 'revision' === $data['post_type'] ? 'post_parent' : 'ID' ] ?? 0 ) !== $post_id ) {
			return $data;
		}
		foreach ( $allowed as $name => $texts ) {
			// Slashed, like all of this data.
			if ( in_array( wp_unslash( $original[ $name ] ?? '' ), $texts, true ) ) {
				$data[ $name ] = $original[ $name ];
			}
		}
		return $data;
	};
	add_filter( 'wp_insert_post_data', $keep, PHP_INT_MIN, 3 );
	try {
		return $save();
	} finally {
		remove_filter( 'wp_insert_post_data', $keep, PHP_INT_MIN );
	}
}

/**
 * Says what happens to the other proposals for the same post.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int  $post_id    The post.
 * @param int  $except     Optional. The proposal that this is not about.
 * @param bool $is_decided Optional. Whether somebody has decided about that one just now. Default false.
 * @return string A sentence, or an empty string when there are no others.
 */
function _wp_describe_other_proposals( int $post_id, int $except = 0, bool $is_decided = false ): string {
	$others = _wp_can_decide_about( $post_id ) ? array_filter( wp_get_proposals( array( 'post_parent' => $post_id ) ), static fn( $proposal ) => $proposal->ID !== $except ) : array();
	if ( ! $others ) {
		return '';
	}
	$apps = array_unique( array_map( static fn( $proposal ) => '' === _wp_get_proposal_meta( $proposal )['app'] ? __( 'AI' ) : _wp_get_proposal_meta( $proposal )['app'], $others ) );
	return sprintf(
		$is_decided
			/* translators: %s: Names of apps, such as "Writing app and Desktop assistant". */
			? __( 'A proposal by %s for the same page still waits. It shows what it would change now.' )
			/* translators: %s: Names of apps, such as "Writing app and Desktop assistant". */
			: __( 'There is also a proposal by %s for the same page. It keeps waiting, whatever you decide here.' ),
		wp_sprintf( '%l', array_values( $apps ) )
	);
}

/**
 * Closes a proposal: only one person can decide, also when two of them click at the same moment.
 *
 * It stays for as long as things in the trash do, so that others see who decided what. WordPress deletes it after that.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Post $proposal The proposal.
 * @param string  $decision 'publish', 'edit' when a person saved their own version of it, or 'decline'.
 * @return true|WP_Error True, or an error when somebody was faster.
 */
function _wp_close_proposal( WP_Post $proposal, string $decision ) {
	global $wpdb;

	$is_first = $wpdb->update(
		$wpdb->posts,
		array( 'post_status' => 'trash' ),
		array(
			'ID'          => $proposal->ID,
			'post_status' => 'pending',
		)
	);
	clean_post_cache( $proposal->ID );
	if ( ! $is_first ) {
		return _wp_get_proposal_gone_error( $proposal->ID );
	}
	update_metadata(
		'post',
		$proposal->ID,
		WP_PROPOSAL_DECISION_KEY,
		array(
			'decision' => $decision,
			'user'     => get_current_user_id(),
			'time'     => time(),
		)
	);
	update_metadata( 'post', $proposal->ID, '_wp_trash_meta_time', time() );
	return true;
}

/**
 * Opens a proposal again, because publishing it did not work.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Post $proposal The proposal.
 */
function _wp_reopen_proposal( WP_Post $proposal ): void {
	global $wpdb;

	delete_metadata( 'post', $proposal->ID, WP_PROPOSAL_DECISION_KEY );
	delete_metadata( 'post', $proposal->ID, '_wp_trash_meta_time' );
	$wpdb->update( $wpdb->posts, array( 'post_status' => 'pending' ), array( 'ID' => $proposal->ID ) );
	clean_post_cache( $proposal->ID );
}

/**
 * Returns what somebody has decided about a proposal.
 *
 * @since 7.3.0
 *
 * @param WP_Post $proposal The proposal.
 * @return array{ decision: string, user: int, time: int }|null The decision, or null when it waits.
 */
function wp_get_proposal_decision( WP_Post $proposal ): ?array {
	$decision = 'trash' === $proposal->post_status ? get_metadata( 'post', $proposal->ID, WP_PROPOSAL_DECISION_KEY, true ) : null;
	return is_array( $decision ) && isset( $decision['decision'], $decision['user'], $decision['time'] ) ? $decision : null;
}

/**
 * Says who decided about a proposal.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $decision See wp_get_proposal_decision().
 * @return string Such as "Published by Mara".
 */
function _wp_describe_proposal_decision( array $decision ): string {
	$user  = get_userdata( $decision['user'] );
	$texts = array(
		/* translators: %s: Name of a person. */
		'publish' => __( 'Published by %s' ),
		/* translators: %s: Name of a person. */
		'edit'    => __( 'Changed and published by %s' ),
		/* translators: %s: Name of a person. */
		'decline' => __( 'Declined by %s' ),
	);
	return sprintf( $texts[ $decision['decision'] ] ?? $texts['decline'], $user ? html_entity_decode( $user->display_name, ENT_QUOTES ) : __( 'Somebody' ) );
}

/**
 * Returns the error for a proposal that does not wait anymore. It says who decided, when the user could decide too.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int $id The proposal.
 * @return WP_Error The error.
 */
function _wp_get_proposal_gone_error( int $id ): WP_Error {
	$proposal = $id > 0 ? get_post( $id ) : null;
	$decision = $proposal && 'revision' === $proposal->post_type && get_post( $proposal->post_parent ) && wp_can_decide_proposal( $proposal ) ? wp_get_proposal_decision( $proposal ) : null;
	return new WP_Error(
		'proposal_not_found',
		$decision
			/* translators: 1: Who decided, such as "Published by Mara". 2: Time, such as "5 minutes". */
			? sprintf( __( 'Somebody has decided about this proposal already. %1$s, %2$s ago.' ), _wp_describe_proposal_decision( $decision ), human_time_diff( $decision['time'] ) )
			: __( 'This proposal is gone, or it is about something that you can not publish.' ),
		array( 'status' => 404 )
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
		return _wp_get_proposal_gone_error( $id );
	}
	if ( ! wp_can_decide_proposal( $proposal ) ) {
		return new WP_Error( 'proposal_not_allowed', __( 'Only a person who can publish this can decide.' ), array( 'status' => 403 ) );
	}
	if ( 'trash' === get_post_status( $proposal->post_parent ) ) {
		return _wp_get_proposal_in_trash_error();
	}
	$obstacle = wp_get_proposal_obstacle( $proposal );
	if ( '' !== $obstacle ) {
		return new WP_Error( 'proposal_needs_rights', $obstacle, array( 'status' => 403 ) );
	}
	$changes = wp_get_proposal_changes( $proposal );
	if ( ! hash_equals( $changes['version'], $version ) ) {
		return new WP_Error( 'proposal_outdated', __( 'This has changed while you were looking at it. Nothing was published. Look at the changes again.' ), array( 'status' => 409 ) );
	}
	$is_first = _wp_close_proposal( $proposal, 'publish' );
	if ( is_wp_error( $is_first ) ) {
		return $is_first;
	}
	$fields = array( 'ID' => $proposal->post_parent ) + array_map( static fn( $field ) => $field['proposed'], $changes['fields'] );
	try {
		// So that the person can take it back, together with everything that plugins do meanwhile.
		$result = wp_run_as_change( "proposal-$id", static fn() => _wp_save_with_code_of_post( get_post( $proposal->post_parent ), $fields, static fn() => wp_update_post( wp_slash( $fields ), true ) ), '' === $changes['app'] ? __( 'AI' ) : $changes['app'] );
	} catch ( Throwable $error ) {
		_wp_reopen_proposal( $proposal );
		throw $error;
	}
	if ( is_wp_error( $result ) ) {
		_wp_reopen_proposal( $proposal );
	}
	return $result;
}

/**
 * Publishes a proposal, unless somebody has its post open in the editor.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int    $id      The proposal.
 * @param string $version What the person has seen. See wp_publish_proposal().
 * @return int|WP_Error The ID of the post, or an error when nothing changed.
 */
function _wp_publish_unlocked_proposal( int $id, string $version ) {
	$proposal = wp_get_proposal( $id );
	// Also when it is the same person: their editor does not know the change either.
	$editor = $proposal && wp_can_decide_proposal( $proposal ) ? WP_Abilities_Content_Blocks::get_editor( get_post( $proposal->post_parent ) ) : null;
	if ( $editor ) {
		return new WP_Error(
			'proposal_locked',
			/* translators: %s: Name of a person. */
			sprintf( __( '%s has this open in the editor, and would overwrite the change with the next save. Nothing was published.' ), html_entity_decode( $editor, ENT_QUOTES ) ),
			array( 'status' => 409 )
		);
	}
	return wp_publish_proposal( $id, $version );
}

/**
 * Returns the error for a proposal whose post is in the trash. Publishing it would not show it to anybody.
 *
 * @since 7.3.0
 * @access private
 *
 * @return WP_Error The error.
 */
function _wp_get_proposal_in_trash_error(): WP_Error {
	return new WP_Error( 'proposal_in_trash', __( 'What this changes is in the trash. Restore it first, and then decide about the change.' ), array( 'status' => 409 ) );
}

/**
 * Declines a proposal. The post stays as it is.
 *
 * @since 7.3.0
 *
 * @param int    $id        The proposal.
 * @param string $version   Optional. The `version` of wp_get_proposal_changes() that the person has seen. When the app has
 *                        sent another proposal in its place since then, that one stays.
 * @param bool   $is_edited Optional. Whether the person has published an own version of it. Default false.
 * @return true|WP_Error True, or an error.
 */
function wp_decline_proposal( int $id, string $version = '', bool $is_edited = false ) {
	$proposal = wp_get_proposal( $id );
	if ( ! $proposal ) {
		return _wp_get_proposal_gone_error( $id );
	}
	if ( ! wp_can_decide_proposal( $proposal ) ) {
		return new WP_Error( 'proposal_not_allowed', __( 'Only a person who can publish this can decide.' ), array( 'status' => 403 ) );
	}
	// It does not matter if the post changed.
	if ( '' !== $version && ! hash_equals( (string) strstr( wp_get_proposal_changes( $proposal )['version'], '-' ), (string) strstr( $version, '-' ) ) ) {
		return new WP_Error( 'proposal_outdated', __( 'There is a newer proposal from the same app in its place. Nothing was declined. Look at the changes again.' ), array( 'status' => 409 ) );
	}
	return _wp_close_proposal( $proposal, $is_edited ? 'edit' : 'decline' );
}

/**
 * Says whether an ability runs for a proposal just now, so nothing of it is saved.
 *
 * @since 7.3.0
 * @access private
 *
 * @param bool|null $set Optional. The new value.
 * @return bool The value until now.
 */
function _wp_is_proposing( ?bool $set = null ): bool {
	static $is_proposing = false;

	$before       = $is_proposing;
	$is_proposing = $set ?? $is_proposing;
	return $before;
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
	$sent  = array();
	$stop  = static function ( $is_empty, $postarr, $original ) use ( &$saved, &$sent ) {
		// The post from before the change gets a revision, when it has none. That changes nothing.
		if ( 'revision' === ( $postarr['post_type'] ?? '' ) ) {
			return $is_empty;
		}
		// The limits of an access token. What the app may not save, it may not propose.
		if ( is_wp_error( $is_empty ) ) {
			return $is_empty;
		}
		$sent  = $saved ? $sent : $original;
		$saved = $saved ?? $postarr;
		return true;
	};
	add_filter( 'wp_insert_post_empty_content', $stop, PHP_INT_MAX, 3 );
	$before = _wp_is_proposing( true );
	try {
		$result = $execute( $input );
	} finally {
		_wp_is_proposing( $before );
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

	if ( false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' ) ) {
		// The filter has removed the code that the post has already.
		foreach ( array( 'post_title', 'post_content', 'post_excerpt' ) as $name ) {
			$text = wp_unslash( $sent[ $name ] ?? '' );
			if ( ! _wp_find_new_code( $name, $text, $post->$name ) && _wp_find_new_code( $name, $text, '' ) ) {
				$saved[ $name ] = $text;
				continue;
			}
			$error = WP_Abilities_Content_Blocks::check_html( array( $name => $text ) );
			if ( $error ) {
				return $error;
			}
		}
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
 * Returns which proposals the current user can decide about. Those for a post in the trash have to wait until it is back.
 *
 * @since 7.3.0
 * @access private
 *
 * @return int[] The IDs of the posts, by the ID of the proposal, with the newest proposal first.
 */
function _wp_get_proposal_ids_to_decide(): array {
	static $cache = array();

	if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'edit_theme_options' ) ) {
		return array();
	}
	// The notifications and the menu both need them on every screen of the admin.
	$key = get_current_blog_id() . ':' . get_current_user_id() . ':' . wp_cache_get_last_changed( 'posts' );
	if ( ! isset( $cache[ $key ] ) ) {
		$found = array_map(
			'intval',
			wp_get_proposals(
				array(
					'fields'      => 'id=>parent',
					'numberposts' => 1000,
				)
			)
		);
		// One query for all posts, because the check needs each of them.
		$posts = array_unique( $found );
		_prime_post_caches( $posts, false );
		$can   = array_filter( $posts, static fn( $id ) => _wp_can_decide_about( $id ) && 'trash' !== get_post_status( $id ) );
		$cache = array( $key => array_intersect( $found, $can ) );
	}
	return $cache[ $key ];
}

/**
 * Returns the newest proposals that the current user can decide about.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int $number Optional. How many. Default 100.
 * @return WP_Post[] The proposals, by ID, with the newest first.
 */
function _wp_get_proposals_to_decide( int $number = 100 ): array {
	$ids = array_slice( array_keys( _wp_get_proposal_ids_to_decide() ), 0, $number );
	_prime_post_caches( $ids, false );
	return array_filter( array_combine( $ids, array_map( 'get_post', $ids ) ) );
}

/**
 * Returns the proposals that somebody has decided about, and that the current user could have decided about.
 *
 * @since 7.3.0
 * @access private
 *
 * @return WP_Post[] The proposals, by ID, with the last decision first.
 */
function _wp_get_decided_proposals(): array {
	$proposals = get_posts(
		array(
			'post_type'        => 'revision',
			'post_status'      => 'trash',
			'meta_key'         => WP_PROPOSAL_DECISION_KEY,
			'numberposts'      => 100,
			'orderby'          => 'ID',
			'suppress_filters' => true,
		)
	);
	$proposals = array_filter( array_column( $proposals, null, 'ID' ), static fn( $proposal ) => wp_get_proposal_decision( $proposal ) && get_post( $proposal->post_parent ) && wp_can_decide_proposal( $proposal ) );
	uasort( $proposals, static fn( $a, $b ) => wp_get_proposal_decision( $b )['time'] <=> wp_get_proposal_decision( $a )['time'] );
	return $proposals;
}

/**
 * Remembers that a user has something on the screen, so that the menu does not have to look for it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int     $post_id The ID of the change.
 * @param WP_Post $post    The change.
 */
function _wp_note_change_for_menu( $post_id, $post ): void {
	if ( ! get_user_option( 'has_changes', (int) $post->post_author ) ) {
		update_user_option( (int) $post->post_author, 'has_changes', 1 );
	}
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
			'count_callback' => static fn( $later ) => count( array_diff_key( _wp_get_proposal_ids_to_decide(), array_flip( $later ) ) ),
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
	_wp_get_proposals_to_decide();
	foreach ( array_keys( _wp_get_proposal_ids_to_decide() ) as $id ) {
		$proposal = count( $items ) < $args['number'] ? get_post( $id ) : null;
		if ( ! $proposal ) {
			break;
		}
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
		$warning = wp_get_proposal_warning( $proposal );
		$app     = '' === $changes['app'] ? __( 'AI' ) : $changes['app'];
		$person  = html_entity_decode( (string) get_the_author_meta( 'display_name', (int) $proposal->post_author ), ENT_QUOTES );
		/* translators: 1: Name of an app. 2: Title of a post. */
		$sentence     = __( '%1$s proposes a change to “%2$s”' );
		$items[ $id ] = array(
			'title'     => sprintf( $sentence, $app, _wp_shorten_name( $title ) ),
			'longTitle' => sprintf( $sentence, $app, $title ),
			/* translators: %s: Name of a person. */
			'line'      => '' === $person ? '' : sprintf( __( 'For %s' ), $person ),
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
	return $items;
}
