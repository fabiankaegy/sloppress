<?php

/**
 * Sets a custom slug when creating auto-draft template parts.
 *
 * This is only needed for auto-drafts created by the regular WP editor.
 * If this page is to be removed, this will not be necessary.
 *
 * @since 5.9.0
 *
 * @param int $post_id Post ID.
 */
function wp_set_unique_slug_on_create_template_part( $post_id ) {
	$post = get_post( $post_id );
	if ( 'auto-draft' !== $post->post_status ) {
		return;
	}

	if ( ! $post->post_name ) {
		wp_update_post(
			array(
				'ID'        => $post_id,
				'post_name' => 'custom_slug_' . uniqid(),
			)
		);
	}

	$terms = get_the_terms( $post_id, 'wp_theme' );
	if ( ! is_array( $terms ) || ! count( $terms ) ) {
		wp_set_post_terms( $post_id, get_stylesheet(), 'wp_theme' );
	}
}

/**
 * Generates a unique slug for templates.
 *
 * @access private
 * @since 5.8.0
 *
 * @param string $override_slug The filtered value of the slug (starts as `null` from apply_filter).
 * @param string $slug          The original/un-filtered slug (post_name).
 * @param int    $post_id       Post ID.
 * @param string $post_status   No uniqueness checks are made if the post is still draft or pending.
 * @param string $post_type     Post type.
 * @return string The original, desired slug.
 */
function wp_filter_wp_template_unique_post_slug( $override_slug, $slug, $post_id, $post_status, $post_type ) {
	if ( 'wp_template' !== $post_type && 'wp_template_part' !== $post_type ) {
		return $override_slug;
	}

	if ( ! $override_slug ) {
		$override_slug = $slug;
	}

	/*
	 * Template slugs must be unique within the same theme.
	 * TODO - Figure out how to update this to work for a multi-theme environment.
	 * Unfortunately using `get_the_terms()` for the 'wp-theme' term does not work
	 * in the case of new entities since is too early in the process to have been saved
	 * to the entity. So for now we use the currently activated theme for creation.
	 */
	$theme = get_stylesheet();
	$terms = get_the_terms( $post_id, 'wp_theme' );
	if ( $terms && ! is_wp_error( $terms ) ) {
		$theme = $terms[0]->name;
	}

	$check_query_args = array(
		'post_name__in'  => array( $override_slug ),
		'post_type'      => $post_type,
		'posts_per_page' => 1,
		'no_found_rows'  => true,
		'post__not_in'   => array( $post_id ),
		'tax_query'      => array(
			array(
				'taxonomy' => 'wp_theme',
				'field'    => 'name',
				'terms'    => $theme,
			),
		),
	);
	$check_query      = new WP_Query( $check_query_args );
	$posts            = $check_query->posts;

	if ( count( $posts ) > 0 ) {
		$suffix = 2;
		do {
			$query_args                  = $check_query_args;
			$alt_post_name               = wp_truncate_slug( $override_slug, 200 - ( strlen( $suffix ) + 1 ) ) . "-$suffix";
			$query_args['post_name__in'] = array( $alt_post_name );
			$query                       = new WP_Query( $query_args );
			++$suffix;
		} while ( count( $query->posts ) > 0 );
		$override_slug = $alt_post_name;
	}

	return $override_slug;
}

/**
 * Enqueues the skip-link styles.
 *
 * @access private
 * @since 6.4.0
 * @since 7.0.0 A script is no longer printed in favor of being added via {@see _block_template_add_skip_link()}.
 *
 * @global string $_wp_current_template_content
 */
function wp_enqueue_block_template_skip_link() {
	global $_wp_current_template_content;

	// Back-compat for plugins that disable functionality by unhooking this action.
	if ( ! has_action( 'wp_footer', 'the_block_template_skip_link' ) ) {
		return;
	}
	remove_action( 'wp_footer', 'the_block_template_skip_link' );

	// Early exit if not a block theme.
	if ( ! current_theme_supports( 'block-templates' ) ) {
		return;
	}

	// Early exit if not a block template.
	if ( ! $_wp_current_template_content ) {
		return;
	}

	wp_enqueue_style( 'wp-block-template-skip-link' );
}

/**
 * Enables the block templates (editor mode) for themes with theme.json by default.
 *
 * @access private
 * @since 5.8.0
 */
function wp_enable_block_templates() {
	if ( wp_is_block_theme() || wp_theme_has_theme_json() ) {
		add_theme_support( 'block-templates' );
	}
}

/**
 * Checks if a query looks for a template, template part or styles that nobody edited in this theme.
 *
 * Each page looks for its templates, its template parts and its styles in the database. As soon as somebody has opened
 * the editor or Styles once, the term of the theme exists, and each of these was a query, mostly for something that is
 * only a file. So this gets a short list of everything that belongs to the theme with one query.
 *
 * @since 7.3.0
 * @access private
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 *
 * @param WP_Query $query A query for one of the three post types, whose SQL no plugin has changed.
 * @return bool True only when no post can match. False also means that the database has to answer.
 */
function _wp_is_missing_in_theme( $query ) {
	global $wpdb;

	$vars    = $query->query_vars;
	$clauses = $query->tax_query->queries ?? array();
	if ( ! $clauses || 'AND' !== $query->tax_query->relation ) {
		return false;
	}

	// A query for one post ignores the theme or the list of names. Plugins can also set these after WordPress has decided what kind of query it is.
	if ( $query->is_singular || $vars['p'] || $vars['page_id'] || $vars['attachment_id'] || '' !== $vars['name'] . $vars['pagename'] . $vars['attachment'] ) {
		return false;
	}

	$clause = null;
	foreach ( $clauses as $candidate ) {
		if ( is_array( $candidate ) && 'wp_theme' === ( $candidate['taxonomy'] ?? '' ) && 'IN' === $candidate['operator'] ) {
			$clause = $candidate;
			break;
		}
	}
	if ( ! $clause ) {
		return false;
	}

	// The query has just looked for the same term, so this comes from the cache.
	$query->tax_query->transform_query( $clause, 'term_taxonomy_id' );
	if ( is_wp_error( $clause ) || ! $clause['terms'] ) {
		return false;
	}

	$ids          = implode( ',', array_map( 'absint', $clause['terms'] ) );
	$last_changed = array( wp_cache_get_last_changed( 'posts' ), wp_cache_get_last_changed( 'terms' ) );
	$edited       = wp_cache_get_salted( "theme-posts:$ids", 'post-queries', $last_changed );
	if ( ! is_array( $edited ) ) {
		$limit  = 500;
		$edited = $wpdb->get_results(
			"SELECT p.post_type, p.post_name FROM $wpdb->term_relationships AS tr INNER JOIN $wpdb->posts AS p ON p.ID = tr.object_id WHERE tr.term_taxonomy_id IN ( $ids ) LIMIT $limit",
			ARRAY_N
		);
		// Without a complete list, nothing is certain.
		$edited = $wpdb->last_error || count( $edited ) === $limit ? array( array( 'any', '' ) ) : $edited;
		wp_cache_set_salted( "theme-posts:$ids", $edited, 'post-queries', $last_changed );
	}

	$names = is_array( $vars['post_name__in'] ) ? $vars['post_name__in'] : array();
	foreach ( $edited as list( $type, $name ) ) {
		if (
			'any' === $type
			|| $type === $vars['post_type']
			// The database takes some other letters for the same, so only these names can be compared here.
			&& ( ! $names || preg_match( '/[^a-z0-9_-]/', $name . implode( '', $names ) ) || in_array( $name, $names, true ) )
		) {
			return false;
		}
	}
	return true;
}
