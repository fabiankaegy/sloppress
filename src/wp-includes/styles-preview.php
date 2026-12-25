<?php
/**
 * The site as the preview of its styles.
 *
 * The screen "Styles" shows the site in a frame. The browser makes the CSS for the styles that
 * someone changes there, and puts it in the place of the one from PHP.
 *
 * @package WordPress
 */

/**
 * Returns the URL of the screen.
 *
 * This is here because plugins load files such as `wp-admin/includes/theme.php` on their own.
 *
 * @param string $stylesheet Optional. The directory of a theme to preview.
 * @return string The URL, relative to the admin.
 */
function wp_admin_app_get_styles_url( $stylesheet = '' ) {
	return 'themes.php?page=styles' . ( $stylesheet ? '&wp_theme_preview=' . rawurlencode( $stylesheet ) : '' );
}

/**
 * Returns the URL of the site as a preview of its styles.
 *
 * @param string $url Optional. The URL of a page of the site. Default the homepage.
 * @return string The URL.
 */
function wp_get_styles_preview_url( $url = '' ) {
	return add_query_arg(
		array(
			'wp-styles-preview' => '1',
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
			'wp_theme_preview'  => isset( $_GET['wp_theme_preview'] ) ? rawurlencode( get_stylesheet() ) : false,
		),
		$url ? $url : home_url( '/' )
	);
}

/**
 * Returns a few different pages of the site, to look at the styles on each of them.
 *
 * @return array[] {
 *     The pages. The first one is the homepage.
 *
 *     @type string $title The title.
 *     @type string $info  What it is, such as "Post". The homepage has none.
 *     @type string $url   The URL as a preview.
 * }
 */
function wp_get_styles_preview_pages() {
	$pages = array( array( __( 'Homepage' ), null, home_url( '/' ) ) );
	$fixed = array();
	if ( 'page' === get_option( 'show_on_front' ) ) {
		$blog  = (int) get_option( 'page_for_posts' );
		$fixed = array( (int) get_option( 'page_on_front' ), $blog );
		if ( $blog && 'publish' === get_post_status( $blog ) ) {
			$pages[] = array( get_the_title( $blog ), __( 'Latest posts' ), get_permalink( $blog ) );
		}
	}
	foreach ( array(
		'post' => __( 'Post' ),
		'page' => __( 'Page' ),
	) as $post_type => $label ) {
		$posts = get_posts(
			array(
				'post_type'    => $post_type,
				'numberposts'  => 1,
				'has_password' => false,
				'exclude'      => array_filter( $fixed ),
			)
		);
		foreach ( $posts as $post ) {
			$pages[] = array( get_the_title( $post ), $label, get_permalink( $post ) );
		}
	}
	$terms = get_terms(
		array(
			'taxonomy' => 'category',
			'orderby'  => 'count',
			'order'    => 'DESC',
			'number'   => 1,
		)
	);
	foreach ( is_array( $terms ) ? $terms : array() as $term ) {
		$pages[] = array( $term->name, __( 'Category' ), get_term_link( $term ) );
	}
	return array_map(
		static fn( $page ) => array(
			'title' => html_entity_decode( $page[0], ENT_QUOTES, 'UTF-8' ) ?: __( '(no title)' ), // phpcs:ignore Universal.Operators.DisallowShortTernary.Found
			'info'  => $page[1],
			'url'   => wp_get_styles_preview_url( $page[2] ),
		),
		$pages
	);
}

/**
 * Prints what the page in the preview is, for the screen around it.
 *
 * Someone can follow a link in the preview, so only the page itself knows that.
 *
 * @global string $_wp_current_template_id The ID of the template.
 */
function wp_print_styles_preview_page() {
	$id        = is_singular() ? get_queried_object_id() : 0;
	$edit_url  = $id ? get_edit_post_link( $id, 'raw' ) : null;
	$post_type = $id ? get_post_type( $id ) : '';
	$label     = array(
		'page' => __( 'Edit page' ),
		'post' => __( 'Edit post' ),
	)[ $post_type ] ?? __( 'Edit' );
	// The editor only has the templates of the active theme.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
	if ( ! $edit_url && ! empty( $GLOBALS['_wp_current_template_id'] ) && ! isset( $_GET['wp_theme_preview'] ) ) {
		$edit_url = admin_url( 'post.php?post_type=wp_template&template=' . $GLOBALS['_wp_current_template_id'] . '&action=edit' );
		$label    = __( 'Edit template' );
	}

	if ( is_front_page() ) {
		$title = __( 'Homepage' );
	} elseif ( $id || is_home() ) {
		$title = single_post_title( '', false );
	} elseif ( is_404() ) {
		$title = __( 'Page not found' );
	} elseif ( is_search() ) {
		$title = __( 'Search results' );
	} else {
		$title = is_category() || is_tag() || is_tax() ? single_term_title( '', false ) : get_the_archive_title();
	}

	wp_print_inline_script_tag(
		wp_json_encode(
			array(
				'title'     => html_entity_decode( wp_strip_all_tags( (string) $title ), ENT_QUOTES, 'UTF-8' ) ?: __( '(no title)' ), // phpcs:ignore Universal.Operators.DisallowShortTernary.Found
				'editUrl'   => $edit_url,
				'editLabel' => $label,
			),
			JSON_HEX_TAG | JSON_UNESCAPED_SLASHES
		),
		array(
			'type' => 'application/json',
			'id'   => 'wp-styles-preview-page',
		)
	);
}

/**
 * Prepares the site when the request is for a preview of the styles.
 */
function wp_prepare_styles_preview() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
	if ( empty( $_GET['wp-styles-preview'] ) || is_admin() || ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}
	add_filter( 'show_admin_bar', '__return_false' );
	// All styles are in one element then, so that the browser can replace them.
	add_filter( 'should_load_separate_core_block_assets', '__return_false', PHP_INT_MAX );
	add_filter( 'should_load_block_assets_on_demand', '__return_false', PHP_INT_MAX );
	// The other fonts of the theme, for when someone picks one of its variations.
	add_action( 'wp_head', 'wp_print_font_faces_from_style_variations', 51 );
	add_action( 'wp_footer', 'wp_print_styles_preview_page' );
}
add_action( 'after_setup_theme', 'wp_prepare_styles_preview', PHP_INT_MAX );
