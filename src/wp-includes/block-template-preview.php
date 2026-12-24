<?php
/**
 * Previews of block templates.
 *
 * A preview is a page of the site that shows one template with real content, such as the latest
 * post in the template for posts. Lists show it in a small frame, so they do not need the editor.
 *
 * @package WordPress
 */

/**
 * Returns the URL of the preview of a template or template part.
 *
 * @param WP_Block_Template $template The template.
 * @return string The URL.
 */
function wp_get_block_template_preview_url( $template ) {
	return add_query_arg(
		array(
			'wp-template-preview' => rawurlencode( $template->id ),
			'type'                => $template->type,
			// So that a preview that is open already changes together with its template.
			'version'             => $template->wp_id ? rawurlencode( (string) $template->modified ) : false,
		),
		home_url( '/' )
	);
}

/**
 * Prepares the page when the request is for a preview.
 *
 * @param array $query_vars The query variables of the request.
 * @return array The query variables for the content that the template is for.
 */
function wp_prepare_block_template_preview( $query_vars ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- It only reads.
	if ( ! isset( $_GET['wp-template-preview'], $_GET['type'] ) || is_admin() ) {
		return $query_vars;
	}
	$id   = wp_unslash( $_GET['wp-template-preview'] );
	$type = wp_unslash( $_GET['type'] );
	// phpcs:enable

	if ( ! current_user_can( 'edit_theme_options' ) ) {
		wp_die( __( 'Sorry, you are not allowed to preview templates.' ), '', array( 'response' => 403 ) );
	}
	$template = is_string( $id ) && in_array( $type, array( 'wp_template', 'wp_template_part' ), true ) ? get_block_template( $id, $type ) : null;
	if ( ! $template ) {
		wp_die( __( 'No templates exist with that id.' ), '', array( 'response' => 404 ) );
	}

	add_filter( 'show_admin_bar', '__return_false' );
	remove_action( 'template_redirect', 'redirect_canonical' );
	add_filter(
		'template_include',
		static function () use ( $template ) {
			global $_wp_current_template_content, $_wp_current_template_id;

			$is_part                      = 'wp_template_part' === $template->type;
			$_wp_current_template_id      = $template->id;
			$_wp_current_template_content = $is_part
				? get_comment_delimited_block_content(
					'core/template-part',
					array(
						'slug'  => $template->slug,
						'theme' => $template->theme,
					),
					''
				)
				: $template->content;
			if ( $is_part ) {
				// It has its own height, and is in the middle of the frame.
				wp_add_inline_style( 'wp-block-library', 'body { display: grid; align-content: safe center; min-height: 100vh; }' );
			}
			status_header( 200 );
			// The frame runs no scripts, and browsers log an error for each one that is there.
			ob_start(
				static function ( $html ) {
					return preg_replace( '#<script\b.*?</script\s*>|<link\s[^>]*\bmodulepreload\b[^>]*>#is', '', $html ) ?? $html;
				}
			);
			return ABSPATH . WPINC . '/template-canvas.php';
		},
		PHP_INT_MAX
	);
	return 'wp_template' === $template->type ? _wp_get_block_template_preview_query( $template ) : array();
}
add_filter( 'request', 'wp_prepare_block_template_preview', PHP_INT_MAX );

/**
 * Returns the query for content that a template shows.
 *
 * @access private
 *
 * @param WP_Block_Template $template The template.
 * @return array The query variables. They are empty for the front page.
 */
function _wp_get_block_template_preview_query( $template ) {
	list( $kind, $name ) = explode( '-', $template->slug, 2 ) + array( 1 => '' );

	$get_post  = static function ( $post_type, $slug = '' ) {
		$ids = get_posts(
			array(
				'post_type'   => $post_type,
				'name'        => $slug,
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		);
		if ( ! $ids ) {
			return array();
		}
		return 'page' === $post_type ? array( 'page_id' => $ids[0] ) : array(
			'p'         => $ids[0],
			'post_type' => $post_type,
		);
	};
	$get_terms = static function ( $taxonomy, $slug = '' ) {
		$terms = get_terms(
			array(
				'taxonomy' => $taxonomy,
				'slug'     => $slug,
				'orderby'  => 'count',
				'order'    => 'DESC',
				'number'   => 1,
			)
		);
		if ( ! $terms || is_wp_error( $terms ) ) {
			return array();
		}
		$query_var = get_taxonomy( $taxonomy )->query_var;
		return $query_var ? array( $query_var => $terms[0]->slug ) : array(
			'taxonomy' => $taxonomy,
			'term'     => $terms[0]->slug,
		);
	};

	// The names of post types and taxonomies can have hyphens too.
	$split = static function ( $names ) use ( $name ) {
		foreach ( $names as $candidate ) {
			if ( $name === $candidate || str_starts_with( $name, "$candidate-" ) ) {
				return array( $candidate, substr( $name, strlen( $candidate ) + 1 ) );
			}
		}
		return array( '', '' );
	};

	switch ( $kind ) {
		case '404':
			return array( 'error' => '404' );
		case 'search':
			// A word that the site most likely has.
			$post = get_posts( array( 'numberposts' => 1 ) );
			return array( 's' => $post ? strtok( $post[0]->post_title, ' ' ) : __( 'Search' ) );
		case 'home':
			$page = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_for_posts' ) : 0;
			return $page ? array( 'page_id' => $page ) : array();
		case 'single':
			list( $post_type, $slug ) = $split( get_post_types( array( 'public' => true ) ) );
			return $get_post( $post_type ? $post_type : 'post', $slug );
		case 'singular':
			return $get_post( 'post' );
		case 'page':
			// A custom template can have a name such as "page-wide", which is no page.
			$query = $template->is_custom ? array() : $get_post( 'page', $name );
			return $query ? $query : $get_post( 'page' );
		case 'category':
			return $get_terms( 'category', $name );
		case 'tag':
			return $get_terms( 'post_tag', $name );
		case 'taxonomy':
			list( $taxonomy, $slug ) = $split( get_taxonomies( array( 'publicly_queryable' => true ) ) );
			return $taxonomy ? $get_terms( $taxonomy, $slug ) : array();
		case 'archive':
			list( $post_type ) = $split( get_post_types( array( 'has_archive' => true ) ) );
			return $post_type ? array( 'post_type' => $post_type ) : $get_terms( 'category' );
		case 'author':
			$user = $name ? get_user_by( 'slug', $name ) : null;
			return array( 'author' => $user ? $user->ID : get_current_user_id() );
		case 'date':
			return array( 'year' => (int) get_the_date( 'Y', get_posts( array( 'numberposts' => 1 ) )[0] ?? null ) );
	}
	if ( $template->is_custom ) {
		return $get_post( $template->post_types[0] ?? 'page' );
	}
	return array();
}
