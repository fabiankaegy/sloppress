<?php
/**
 * Administration API: The homepage and the posts page in the list of pages
 *
 * They are the first rows of the list, also when the homepage shows the latest posts
 * and there is no page behind it.
 *
 * @package WordPress
 * @subpackage Administration
 * @since 7.1.0
 */

/**
 * Returns the pages that WordPress shows as the homepage and with the latest posts.
 *
 * @return int[] The IDs of the `homepage` and the `posts` page. They are 0 when there is
 *               none, and then the homepage shows the latest posts.
 */
function wp_admin_app_get_site_pages() {
	$is_static = 'page' === get_option( 'show_on_front' );
	return array(
		'homepage' => $is_static ? (int) get_option( 'page_on_front' ) : 0,
		'posts'    => $is_static ? (int) get_option( 'page_for_posts' ) : 0,
	);
}

/**
 * Checks whether a view of the list starts with the homepage and the posts page.
 *
 * A search or a filter is for something else, so only the list of all pages and the one of
 * the published pages have them.
 *
 * @param string $post_type The post type.
 * @param array  $view      The view.
 * @return bool Whether the list starts with them.
 */
function wp_admin_app_has_site_pages( $post_type, $view ) {
	if ( 'page' !== $post_type || ! empty( $view['search'] ) ) {
		return false;
	}
	// The list of what uses a pattern or a file. It is in the URL, and not a filter of the view.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
	if ( ! empty( $_GET['uses'] ) ) {
		return false;
	}
	foreach ( $view['filters'] ?? array() as $filter ) {
		$is_empty = ! isset( $filter['value'] ) || array() === $filter['value'];
		if ( ! $is_empty && ( 'status' !== $filter['field'] || ! in_array( 'publish', (array) $filter['value'], true ) ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Sorts the homepage and the posts page before all other pages in the main query.
 *
 * It is part of the order, so the number of pages and what is on each of them stay right.
 *
 * @param string   $orderby The order.
 * @param WP_Query $query   The query.
 * @return string The order.
 */
function wp_admin_app_order_site_pages( $orderby, $query ) {
	global $wpdb;

	if ( ! $query->is_main_query() ) {
		return $orderby;
	}
	$first = array();
	foreach ( array_filter( wp_admin_app_get_site_pages() ) as $id ) {
		$first[] = $wpdb->prepare( "($wpdb->posts.ID = %d) DESC", $id );
	}
	return implode( ', ', array_filter( array( ...$first, $orderby ) ) );
}

/**
 * Returns what is special about a page in the list.
 *
 * In a block theme, the posts page opens in the Site Editor, because its own content is not
 * on the site.
 *
 * @param WP_Post $post The post.
 * @return array Which page it is in `sitePage`, and its `editUrl` when that is not the usual one.
 */
function wp_admin_app_get_site_page_props( $post ) {
	$name = 'page' === $post->post_type ? array_search( $post->ID, wp_admin_app_get_site_pages(), true ) : false;
	return array(
		'sitePage' => $name ? $name : null,
		'editUrl'  => 'posts' === $name ? wp_admin_app_get_site_editor_url( "/page/$post->ID" ) : null,
	);
}

/**
 * Returns the URL that opens a page of the site in the Site Editor.
 *
 * @param string $path The path in the Site Editor.
 * @return string|null The URL, relative to the admin, or null when the user or the theme can not use it.
 */
function wp_admin_app_get_site_editor_url( $path ) {
	return wp_is_block_theme() && current_user_can( 'edit_theme_options' )
		? 'site-editor.php?' . http_build_query(
			array(
				'p'      => $path,
				'canvas' => 'edit',
			)
		)
		: null;
}

/**
 * Returns the row of a homepage that shows the latest posts, which is not a page.
 *
 * @return array The row, as wp_admin_app_get_post_rows() returns the others.
 */
function wp_admin_app_get_latest_posts_row() {
	$edit_url = wp_admin_app_get_site_editor_url( '/' );
	return array(
		'id'          => 0,
		'title'       => __( 'Homepage' ),
		'level'       => 0,
		'status'      => 'publish',
		'statusLabel' => get_post_status_object( 'publish' )->label,
		'states'      => array( __( 'Latest posts' ) ),
		'actions'     => array_keys(
			array_filter(
				array(
					'edit'              => $edit_url,
					'view-post'         => true,
					'homepage-settings' => current_user_can( 'manage_options' ),
				)
			)
		),
		'link'        => home_url( '/' ),
		'revisions'   => null,
		'order'       => 0,
		'cells'       => array(),
		'rowActions'  => array(),
		'record'      => null,
		'sitePage'    => 'homepage',
		'editUrl'     => $edit_url,
	);
}

/**
 * Checks a call of the functions for the homepage settings.
 *
 * @param string $nonce The nonce of the list of pages.
 * @throws RuntimeException When the user can not do this.
 */
function wp_admin_app_check_homepage_request( $nonce ) {
	wp_admin_app_check_post_list_request( 'page', $nonce );
	if ( ! current_user_can( 'manage_options' ) ) {
		throw new RuntimeException( 'The user is not allowed to change the homepage.' );
	}
}

/**
 * Returns what the form of the homepage settings shows.
 *
 * @param string $nonce The nonce of the list of pages.
 * @return array The current `homepage` and `posts` page, the first `pages`, and whether the
 *               user can create one.
 */
function wp_admin_app_get_homepage_settings( $nonce ) {
	wp_admin_app_check_homepage_request( $nonce );

	$current = array();
	foreach ( wp_admin_app_get_site_pages() as $name => $id ) {
		$current[ $name ] = $id ? wp_admin_app_get_page_option( get_post( $id ) ) : null;
	}
	return $current + array(
		'pages'     => wp_admin_app_find_pages( $nonce, '' ),
		'canCreate' => current_user_can( 'publish_pages' ),
	);
}

/**
 * Finds published pages by their title.
 *
 * @param string $nonce  The nonce of the list of pages.
 * @param string $search A part of the title.
 * @return array[] The `value` and `label` of 20 pages at most.
 */
function wp_admin_app_find_pages( $nonce, $search ) {
	wp_admin_app_check_homepage_request( $nonce );

	$query = new WP_Query(
		array(
			'post_type'              => 'page',
			'post_status'            => 'publish',
			's'                      => is_string( $search ) ? wp_slash( $search ) : '',
			'search_columns'         => array( 'post_title' ),
			'posts_per_page'         => 20,
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);
	return array_map( 'wp_admin_app_get_page_option', $query->posts );
}

/**
 * Returns a page as an option of a control.
 *
 * @param WP_Post|null $post The page, or null when it does not exist anymore.
 * @return array|null The `value` and the `label`.
 */
function wp_admin_app_get_page_option( $post ) {
	return $post ? array(
		'value' => (string) $post->ID,
		'label' => html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' ),
	) : null;
}

/**
 * Saves the homepage and the posts page.
 *
 * @param string     $nonce    The nonce of the list of pages.
 * @param array|null $homepage The homepage, or null for one with the latest posts. It has the `id`
 *                             of a page, or the `title` of one to create.
 * @param array|null $posts    The page with the latest posts, or null for none.
 * @return array The messages in `errors`.
 */
function wp_admin_app_save_homepage_settings( $nonce, $homepage, $posts ) {
	wp_admin_app_check_homepage_request( $nonce );

	if ( ! $homepage ) {
		update_option( 'show_on_front', 'posts' );
		// The settings do this too. Plugins often look at the page alone.
		update_option( 'page_on_front', 0 );
		update_option( 'page_for_posts', 0 );
		return array( 'errors' => array() );
	}
	if ( ! empty( $homepage['id'] ) && ! empty( $posts['id'] ) && absint( $homepage['id'] ) === absint( $posts['id'] ) ) {
		return array( 'errors' => array( __( 'The homepage and the posts page have to be different pages.' ) ) );
	}

	$ids = array();
	// Checks both before it creates one.
	foreach ( array_filter( array( $homepage, $posts ) ) as $page ) {
		$post = empty( $page['id'] ) ? null : get_post( (int) $page['id'] );
		if ( $post ? 'page' !== $post->post_type || 'publish' !== $post->post_status : '' === trim( (string) ( $page['title'] ?? '' ) ) ) {
			return array( 'errors' => array( __( 'This page does not exist anymore. Choose another one.' ) ) );
		}
		if ( ! $post && ! current_user_can( 'publish_pages' ) ) {
			return array( 'errors' => array( __( 'Sorry, you are not allowed to create pages.' ) ) );
		}
	}
	foreach ( array( $homepage, $posts ) as $page ) {
		$id = $page ? (int) ( $page['id'] ?? 0 ) : 0;
		if ( $page && ! $id ) {
			$id = wp_insert_post(
				wp_slash(
					array(
						'post_type'   => 'page',
						'post_status' => 'publish',
						'post_title'  => trim( (string) $page['title'] ),
					)
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				return array( 'errors' => array( $id->get_error_message() ) );
			}
		}
		$ids[] = $id;
	}
	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', $ids[0] );
	update_option( 'page_for_posts', $ids[1] );
	return array( 'errors' => array() );
}
