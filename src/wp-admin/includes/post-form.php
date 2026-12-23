<?php
/**
 * The screen that edits a post in a form instead of an editor.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Checks whether a post is edited in a form.
 *
 * Only posts without content to write are, and only if nothing on the classic
 * screen would go missing: with a meta box or any other output added to that
 * screen, the post keeps it.
 *
 * @param WP_Post $post The post.
 * @return bool Whether the post is edited in a form.
 */
function wp_use_post_form( $post ) {
	$use_form = wp_post_type_uses_form( $post->post_type )
		&& '' !== rest_get_route_for_post_type_items( $post->post_type )
		&& function_exists( 'wp_post_form_wp_admin_render_page' )
		&& ! wp_has_custom_post_screen_output( $post );

	/**
	 * Filters whether a post without content is edited in a form.
	 *
	 * @param bool    $use_form Whether the post is edited in a form.
	 * @param WP_Post $post     The post.
	 */
	return (bool) apply_filters( 'use_post_form', $use_form, $post );
}

/**
 * Checks, from another screen, whether a new post of a type is edited in a form.
 *
 * @global WP_Screen $current_screen WordPress current screen object.
 *
 * @param string $post_type The post type.
 * @return bool Whether the post is edited in a form.
 */
function wp_is_new_post_form( $post_type ) {
	global $current_screen;

	if ( ! wp_post_type_uses_form( $post_type ) ) {
		return false;
	}

	// Plugins add their meta boxes to the screen of the post.
	$previous_screen = $current_screen;
	$current_screen  = WP_Screen::get( $post_type );
	$is_form         = wp_use_post_form( get_default_post_to_edit( $post_type ) );
	$current_screen  = $previous_screen;

	return $is_form;
}

/**
 * Checks whether a theme or plugin adds something to the classic screen of a post.
 *
 * @param WP_Post $post The post.
 * @return bool Whether the classic screen has meta boxes or output that core did not add.
 */
function wp_has_custom_post_screen_output( $post ) {
	global $wp_filter, $wp_meta_boxes;

	$actions = array(
		'post_edit_form_tag',
		'edit_form_top',
		'edit_form_before_permalink',
		'edit_form_after_title',
		'edit_form_after_editor',
		'submitpage_box',
		'submitpost_box',
		'edit_page_form',
		'edit_form_advanced',
		'dbx_post_sidebar',
		'post_submitbox_minor_actions',
		'post_submitbox_misc_actions',
		'post_submitbox_start',
	);
	// What core adds to these is for the content editor.
	$core_actions = array(
		'_disable_content_editor_for_navigation_post_type',
		'_enable_content_editor_for_navigation_post_type',
		array( $GLOBALS['wp_embed'], 'maybe_run_ajax_cache' ),
	);
	foreach ( $actions as $action ) {
		foreach ( $wp_filter[ $action ]->callbacks ?? array() as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( ! in_array( $callback['function'], $core_actions, true ) ) {
					return true;
				}
			}
		}
	}

	// The boxes that the form replaces.
	$core_callbacks = array(
		'page_attributes_meta_box',
		'post_author_meta_box',
		'post_categories_meta_box',
		'post_comment_meta_box',
		'post_comment_status_meta_box',
		'post_custom_meta_box',
		'post_excerpt_meta_box',
		'post_format_meta_box',
		'post_revisions_meta_box',
		'post_slug_meta_box',
		'post_submit_meta_box',
		'post_tags_meta_box',
		'post_thumbnail_meta_box',
		'post_trackback_meta_box',
	);

	require_once ABSPATH . 'wp-admin/includes/meta-boxes.php';

	// The classic screen registers its boxes itself, so leave no trace here.
	$previous_boxes = $wp_meta_boxes;
	register_and_do_post_meta_boxes( $post );
	$boxes         = $wp_meta_boxes[ get_current_screen()->id ] ?? array();
	$wp_meta_boxes = $previous_boxes;

	foreach ( $boxes as $priorities ) {
		foreach ( $priorities as $context_boxes ) {
			foreach ( $context_boxes as $box ) {
				// A removed box is false.
				if ( $box && ! in_array( $box['callback'], $core_callbacks, true ) ) {
					return true;
				}
			}
		}
	}

	return false;
}

/**
 * Renders the form in place of the editor.
 *
 * @param bool    $replace Whether something replaces the editor already.
 * @param WP_Post $post    The post.
 * @return bool Whether the editor is replaced.
 */
function wp_replace_editor_with_post_form( $replace, $post ) {
	// WP_Screen applies the filter too, before there is a current screen, only to ask.
	if ( $replace || ! get_current_screen() || ! wp_use_post_form( $post ) ) {
		return $replace;
	}

	$post_type = $post->post_type;
	$data      = array(
		'postType'         => $post_type,
		'postId'           => $post->ID,
		'editUrl'          => get_edit_post_link( $post->ID, 'raw' ),
		'listUrl'          => admin_url( "edit.php?post_type=$post_type" ),
		/** This filter is documented in wp-admin/edit-form-advanced.php */
		'titlePlaceholder' => apply_filters( 'enter_title_here', __( 'Add title' ), $post ),
		// In a block theme, the field looks up the templates itself.
		'templates'        => wp_is_block_theme() ? null : (object) wp_get_theme()->get_page_templates( $post, $post_type ),
		'postLock'         => wp_get_post_form_lock( $post ),
		'postLockUtils'    => array(
			'nonce'       => wp_create_nonce( 'lock-post_' . $post->ID ),
			'unlockNonce' => wp_create_nonce( 'update-post_' . $post->ID ),
			'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
		),
	);

	$post_paths = array(
		add_query_arg( 'context', 'edit', rest_get_route_for_post( $post ) ),
		'/wp/v2/taxonomies?context=edit',
		'/wp/v2/statuses?context=edit',
		"/wp/v2/view-config?kind=postType&name=$post_type&_fields=form",
		'/wp/v2/taxonomies?context=view',
		'/wp/v2/themes?context=edit&status=active',
		'/wp/v2/types?context=view',
		'/wp/v2/users/me',
		array( '/wp/v2/media', 'OPTIONS' ),
	);
	if ( wp_is_block_theme() && is_post_type_viewable( $post_type ) ) {
		// The name of the template, which takes one request after the other otherwise.
		$slug         = 'page' === $post_type ? 'page' : "single-$post_type";
		$slug        .= $post->post_name ? "-$post->post_name" : '';
		$post_paths[] = '/wp/v2/templates/lookup?slug=front-page';
		$post_paths[] = "/wp/v2/templates/lookup?slug=$slug";
	}

	// The admin app opens the form over the list, and asks this screen for its data.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the format.
	if ( 'form' === ( $_GET['admin_app'] ?? '' ) ) {
		$data['preload'] = array_reduce( $post_paths, 'rest_preload_api_request', array() );
		wp_send_json( $data );
	}

	add_filter( 'post-form-wp-admin_is_current_page', '__return_true' );
	add_filter(
		'script_module_data_post-form-wp-admin',
		static function () use ( $data ) {
			return $data;
		}
	);
	add_filter(
		'wp_post_form_wp_admin_preload_paths',
		static function ( $paths ) use ( $post_paths, $post_type ) {
			$paths[] = "/wp/v2/types/$post_type?context=edit";
			$paths[] = "/wp/v2/entity-fields?kind=postType&name=$post_type";
			return array_merge( $paths, $post_paths );
		}
	);

	// The post lock is refreshed through the heartbeat.
	wp_enqueue_script( 'heartbeat' );
	wp_enqueue_style( 'wp-editor' );
	wp_enqueue_media( array( 'post' => $post->ID ) );
	// The formats of fields with rich text.
	wp_enqueue_script( 'wp-format-library' );

	require_once ABSPATH . 'wp-admin/admin-header.php';
	wp_post_form_wp_admin_render_page();

	return true;
}
add_filter( 'replace_editor', 'wp_replace_editor_with_post_form', 20, 2 );

/**
 * Locks a post for the current user, or returns who is editing it.
 *
 * @param WP_Post $post The post.
 * @return array The lock, in the format that the editor store expects.
 */
function wp_get_post_form_lock( $post ) {
	$user_id = wp_check_post_lock( $post->ID );

	if ( ! $user_id ) {
		$lock = wp_set_post_lock( $post->ID );
		return array(
			'isLocked'       => false,
			'activePostLock' => $lock ? implode( ':', $lock ) : '',
		);
	}

	/** This filter is documented in wp-admin/includes/post.php */
	if ( ! apply_filters( 'show_post_locked_dialog', true, $post, $user_id ) ) {
		return array( 'isLocked' => false );
	}

	return array(
		'isLocked' => true,
		'user'     => array(
			'name'   => get_userdata( $user_id )->display_name,
			'avatar' => get_option( 'show_avatars' ) ? get_avatar_url( $user_id, array( 'size' => 128 ) ) : '',
		),
	);
}
