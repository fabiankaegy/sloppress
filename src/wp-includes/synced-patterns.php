<?php
/**
 * Synced patterns that a theme or a plugin ships as a file.
 *
 * An instance is a `core/block` block whose `ref` is the slug of a registered
 * pattern instead of the ID of a `wp_block` post. The file is the source until
 * someone edits the pattern. The changes are then stored in a `wp_block` post,
 * called a copy here, which holds the slug in its `_wp_pattern_slug` meta. Its
 * `_wp_pattern_base` meta holds what was in the file when the changes were made,
 * to notice when the file changes later.
 *
 * Only these functions write that meta. It is protected and not in the REST API,
 * because a copy changes the pattern everywhere it is used.
 *
 * @package WordPress
 */

/**
 * Retrieves the `wp_block` post that stores the changes to a registered pattern.
 *
 * @param string $slug   Pattern slug.
 * @param string $status Optional. `publish` for the copy that is in use, or `trash` for
 *                       the changes that a reset removed last. Default `publish`.
 * @return WP_Post|null The copy, or null if there is none.
 */
function wp_get_synced_pattern_copy( $slug, $status = 'publish' ) {
	$posts = get_posts(
		array(
			'post_type'   => 'wp_block',
			'post_status' => $status,
			'numberposts' => 1,
			'orderby'     => 'trash' === $status ? 'modified' : 'ID',
			'order'       => 'trash' === $status ? 'DESC' : 'ASC',
			'meta_key'    => '_wp_pattern_slug',
			'meta_value'  => $slug,
		)
	);

	return $posts[0] ?? null;
}

/**
 * Retrieves the copies of all patterns.
 *
 * @access private
 *
 * @return WP_Post[] The copies, including the ones that only stand in for a file.
 */
function _wp_get_synced_pattern_copies() {
	return get_posts(
		array(
			'post_type'   => 'wp_block',
			'post_status' => 'any',
			'numberposts' => -1,
			'meta_key'    => '_wp_pattern_slug',
		)
	);
}

/**
 * Retrieves the pattern that a slug refers to.
 *
 * A pattern does not have to be registered as synced. Otherwise, instances would
 * disappear when that property is removed.
 *
 * @param string $slug      Pattern slug.
 * @param bool   $from_file Optional. Whether to ignore the copy. Default false.
 * @return WP_Post|null The copy if there is one, a post without an ID that holds
 *                      the registered pattern, or null if the slug is unknown.
 */
function wp_get_synced_pattern( $slug, $from_file = false ) {
	$copy       = $from_file ? null : wp_get_synced_pattern_copy( $slug );
	$registered = WP_Block_Patterns_Registry::get_instance()->get_registered( $slug );

	// A copy that only stands in for a missing file gives way when the file is back.
	if ( $copy && ( ! $registered || ! get_post_meta( $copy->ID, '_wp_pattern_is_stand_in', true ) ) ) {
		return $copy;
	}

	if ( ! $registered ) {
		return null;
	}

	return new WP_Post(
		(object) array(
			'ID'           => 0,
			'post_type'    => 'wp_block',
			'post_status'  => 'publish',
			'post_name'    => $slug,
			'post_title'   => $registered['title'],
			'post_excerpt' => $registered['description'] ?? '',
			'post_content' => $registered['content'],
			'filter'       => 'raw',
		)
	);
}

/**
 * Retrieves what the file of a registered pattern has right now.
 *
 * A file can translate its text into the language of the current user, so the content only
 * compares to one in the same language.
 *
 * @param string $slug Pattern slug.
 * @return array|null {
 *     The content of the file, or null if the slug is unknown.
 *
 *     @type string $content Block markup. Patterns inside this one are resolved.
 *     @type string $locale  The language that it is in.
 * }
 */
function wp_get_synced_pattern_file( $slug ) {
	$registered = WP_Block_Patterns_Registry::get_instance()->get_registered( $slug );

	return $registered ? array(
		'content' => serialize_blocks( resolve_pattern_blocks( parse_blocks( $registered['content'] ) ) ),
		'locale'  => determine_locale(),
	) : null;
}

/**
 * Retrieves how the file of a pattern changed since the site made its own changes.
 *
 * @param WP_Post|null $copy The copy that has the changes of the site.
 * @return array|null {
 *     The update, or null if there is none.
 *
 *     @type string $version  Identifies the update. Someone who is done with it saves the
 *                            pattern with this as `update_version`.
 *     @type string $previous What the file had when the site made its changes, or when it
 *                            took the last update.
 *     @type string $content  What the file has now.
 * }
 */
function wp_get_synced_pattern_update( $copy ) {
	$base = $copy ? get_post_meta( $copy->ID, '_wp_pattern_base', true ) : null;
	$file = $base ? wp_get_synced_pattern_file( get_post_meta( $copy->ID, '_wp_pattern_slug', true ) ) : null;
	if ( ! $file || $file['locale'] !== $base['locale'] || $file['content'] === $base['content'] ) {
		return null;
	}

	return array(
		'version'  => md5( $file['content'] ),
		'previous' => $base['content'],
		'content'  => $file['content'],
	);
}

/**
 * Creates or refreshes the copy of a registered pattern from its file.
 *
 * @param string $slug        Pattern slug.
 * @param bool   $is_stand_in Whether the copy only stands in for a file that is
 *                            going away, instead of storing someone's changes.
 * @return int|WP_Error The ID of the copy, or an error.
 */
function wp_save_synced_pattern_copy( $slug, $is_stand_in = false ) {
	$registered = WP_Block_Patterns_Registry::get_instance()->get_registered( $slug );
	if ( ! $registered ) {
		return new WP_Error( 'pattern_not_found', __( 'The pattern is not registered.' ), array( 'status' => 404 ) );
	}

	$copy = wp_get_synced_pattern_copy( $slug );
	$file = wp_get_synced_pattern_file( $slug );

	// The content comes from a file, so what the current user may write does not matter.
	kses_remove_filters();
	$post_id = wp_insert_post(
		wp_slash(
			array(
				'ID'           => $copy ? $copy->ID : 0,
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_title'   => $registered['title'],
				'post_excerpt' => $registered['description'] ?? '',
				// Patterns inside this one may go away with it.
				'post_content' => $file['content'],
				'meta_input'   => array(
					'_wp_pattern_slug' => $slug,
					'_wp_pattern_base' => $file,
				),
			)
		),
		true
	);
	kses_init();

	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}

	if ( $is_stand_in ) {
		update_post_meta( $post_id, '_wp_pattern_is_stand_in', true );
	} else {
		delete_post_meta( $post_id, '_wp_pattern_is_stand_in' );
	}

	return $post_id;
}

/**
 * Retrieves the markup of an instance of a synced pattern.
 *
 * @param string $slug Pattern slug.
 * @return string Block markup.
 */
function wp_get_synced_pattern_instance( $slug ) {
	return get_comment_delimited_block_content( 'core/block', array( 'ref' => $slug ), '' );
}

/**
 * Tells people who can edit posts that a pattern is missing. Visitors see nothing.
 *
 * @param string $slug Pattern slug.
 * @return string The notice, or an empty string.
 */
function wp_get_missing_synced_pattern_notice( $slug ) {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return '';
	}

	return sprintf(
		'<div role="note" style="box-sizing:border-box;padding:16px;border-left:4px solid #dba617;background:#fcf9e8;color:#1e1e1e;font:13px/1.5 system-ui,sans-serif">%s</div>',
		sprintf(
			/* translators: %s: Pattern slug. */
			esc_html__( 'The pattern %s is missing, so visitors see nothing here. Its theme or plugin may have removed it. The content entered here is still saved in the editor.' ),
			'<code>' . esc_html( $slug ) . '</code>'
		)
	);
}

/**
 * Keeps the synced patterns of the previous theme that are in use.
 *
 * Their files go away with the theme, and the content that uses them would go
 * away too. The registry still holds them during the request that switches themes.
 *
 * @access private
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 *
 * @param string   $new_name  Name of the new theme.
 * @param WP_Theme $new_theme The new theme.
 * @param WP_Theme $old_theme The previous theme.
 */
function _wp_keep_synced_patterns_on_theme_switch( $new_name, $new_theme = null, $old_theme = null ) {
	global $wpdb;

	if ( ! $new_theme || ! $old_theme ) {
		return;
	}

	$get_slugs = static function ( $theme ) {
		$patterns = array();
		foreach ( array_filter( array( $theme, $theme->parent() ) ) as $source ) {
			array_push( $patterns, ...array_values( $source->get_block_patterns() ) );
			// Switching themes clears this cache, and reading the patterns fills it again.
			$source->delete_pattern_cache();
		}
		return array_unique( wp_list_pluck( wp_list_filter( $patterns, array( 'synced' => true ) ), 'slug' ) );
	};

	$slugs = array_diff( $get_slugs( $old_theme ), $get_slugs( $new_theme ) );

	// A kept pattern can use other patterns, so look again after each round.
	do {
		$kept = false;
		foreach ( $slugs as $index => $slug ) {
			$ref     = trim( serialize_block_attributes( array( 'ref' => $slug ) ), '{}' );
			$is_used = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT ID FROM $wpdb->posts WHERE post_type <> 'revision' AND post_content LIKE %s LIMIT 1",
					'%' . $wpdb->esc_like( $ref ) . '%'
				)
			);
			if ( ! $is_used ) {
				continue;
			}

			$copy = wp_get_synced_pattern_copy( $slug );
			if ( ! $copy || get_post_meta( $copy->ID, '_wp_pattern_is_stand_in', true ) ) {
				wp_save_synced_pattern_copy( $slug, true );
			}
			unset( $slugs[ $index ] );
			$kept = true;
		}
	} while ( $kept );
}
add_action( 'switch_theme', '_wp_keep_synced_patterns_on_theme_switch', 10, 3 );

/**
 * Makes a copy permanent when someone edits it.
 *
 * @access private
 *
 * @param int     $post_id     Post ID.
 * @param WP_Post $post_after  The post after the update.
 * @param WP_Post $post_before The post before the update.
 */
function _wp_claim_edited_synced_pattern_copy( $post_id, $post_after = null, $post_before = null ) {
	if (
		$post_after &&
		$post_before &&
		'wp_block' === $post_after->post_type &&
		( $post_after->post_content !== $post_before->post_content || $post_after->post_title !== $post_before->post_title )
	) {
		delete_post_meta( $post_id, '_wp_pattern_is_stand_in' );
	}
}
add_action( 'post_updated', '_wp_claim_edited_synced_pattern_copy', 10, 3 );

/**
 * Keeps the state of the file with each revision of a copy.
 *
 * Someone who restores a revision from before an update can then take the update again.
 *
 * @access private
 *
 * @param string[] $meta_keys Meta keys to keep.
 * @param string   $post_type Post type.
 * @return string[] Meta keys to keep.
 */
function _wp_revision_synced_pattern_base( $meta_keys, $post_type ) {
	if ( 'wp_block' === $post_type ) {
		$meta_keys[] = '_wp_pattern_base';
	}
	return $meta_keys;
}
add_filter( 'wp_post_revision_meta_keys', '_wp_revision_synced_pattern_base', 10, 2 );

/**
 * Restores a copy from the trash as it was, instead of as a draft.
 *
 * If the pattern was changed again in the meantime, the old changes become a pattern of
 * their own, so neither of the two is lost.
 *
 * @access private
 *
 * @param string $new_status The status that the post gets.
 * @param int    $post_id    Post ID.
 * @return string The status that the post gets.
 */
function _wp_untrash_synced_pattern_copy( $new_status, $post_id ) {
	$slug = get_post_meta( $post_id, '_wp_pattern_slug', true );
	if ( ! $slug ) {
		return $new_status;
	}

	if ( wp_get_synced_pattern_copy( $slug ) ) {
		delete_post_meta( $post_id, '_wp_pattern_slug' );
		delete_post_meta( $post_id, '_wp_pattern_base' );
	}
	return 'publish';
}
add_filter( 'wp_untrash_post_status', '_wp_untrash_synced_pattern_copy', 10, 2 );

/**
 * Leaves copies of registered patterns out of the list of patterns.
 *
 * The registered pattern already represents them. A copy is only listed when
 * its pattern is no longer registered.
 *
 * @access private
 *
 * @param array $args Query arguments.
 * @return array Query arguments.
 */
function _wp_exclude_synced_pattern_copies( $args ) {
	$registry = WP_Block_Patterns_Registry::get_instance();

	foreach ( _wp_get_synced_pattern_copies() as $copy ) {
		if ( $registry->is_registered( get_post_meta( $copy->ID, '_wp_pattern_slug', true ) ) ) {
			$args['post__not_in'][] = $copy->ID;
		}
	}

	return $args;
}
add_filter( 'rest_wp_block_query', '_wp_exclude_synced_pattern_copies' );

/**
 * Registers the REST API routes for synced patterns that are referenced by slug.
 *
 * @access private
 */
function _wp_register_synced_pattern_routes() {
	$controller = new WP_REST_Synced_Patterns_Controller( 'wp_block' );
	$controller->register_routes();
}
add_action( 'rest_api_init', '_wp_register_synced_pattern_routes' );

/**
 * Preloads the synced patterns of the post that the editor opens.
 *
 * The editor only knows about a pattern inside another one when it has the outer one, so
 * without this, it waits for a request for each level.
 *
 * @access private
 *
 * @param array                   $paths   REST API paths to preload.
 * @param WP_Block_Editor_Context $context The editor.
 * @return array REST API paths to preload.
 */
function _wp_preload_synced_patterns( $paths, $context ) {
	$blocks = empty( $context->post ) ? array() : parse_blocks( $context->post->post_content );
	$refs   = array();

	while ( $blocks ) {
		$block = array_pop( $blocks );
		array_push( $blocks, ...$block['innerBlocks'] );

		$ref = 'core/block' === $block['blockName'] ? $block['attrs']['ref'] ?? null : null;
		if ( ! $ref || ! ( is_string( $ref ) || is_int( $ref ) ) || isset( $refs[ $ref ] ) ) {
			continue;
		}

		$refs[ $ref ] = true;
		$pattern      = is_numeric( $ref ) ? get_post( (int) $ref ) : wp_get_synced_pattern( $ref );
		if ( $pattern && 'wp_block' === $pattern->post_type ) {
			// The same request as in the `edit.tsx` of `core/block`.
			$paths[] = "/wp/v2/blocks/$ref?context=view";
			array_push( $blocks, ...resolve_pattern_blocks( parse_blocks( $pattern->post_content ) ) );
		}
	}

	return $paths;
}
add_filter( 'block_editor_rest_api_preload_paths', '_wp_preload_synced_patterns', 10, 2 );
