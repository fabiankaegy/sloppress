<?php
/**
 * The media library in a dialog, for the editor and for forms.
 *
 * It is `MediaUploadModal` in `gutenberg/packages/media-utils/`. Code that calls `wp.media()`
 * itself still gets the dialog from before, whose files are only there when a page needs them.
 *
 * @package WordPress
 * @subpackage Media
 * @since 7.3.0
 */

/**
 * Determines whether the editor and forms choose files in the new dialog.
 *
 * @since 7.3.0
 *
 * @return bool Whether they do.
 */
function wp_use_media_picker(): bool {
	/**
	 * Filters whether the editor and forms choose files in the new dialog of the media library.
	 *
	 * By default, they do when no plugin on the page changes the dialog from before, for
	 * example to add folders.
	 *
	 * @since 7.3.0
	 *
	 * @param bool $use Whether they do.
	 */
	return (bool) apply_filters( 'use_media_picker', 'extended' !== _wp_get_media_frames_usage() );
}

/**
 * Returns the code that turns the new dialog on in a page.
 *
 * @since 7.3.0
 * @access private
 *
 * @return string The code.
 */
function _wp_get_media_picker_script(): string {
	// The dialog only asks for what the filter returns when something uses it.
	return 'window.__experimentalDataViewsMediaModal = true;' . ( has_filter( 'wp_prepare_attachment_for_js' ) ? 'window._wpHasPreparedMedia = true;' : '' );
}

/**
 * Prepares the dialogs that a page of the admin needs, once all of its scripts are known.
 *
 * @since 7.3.0
 * @access private
 *
 * @global bool|array $_wp_media_frames_args       The arguments for wp_enqueue_media(), for the editors.
 * @global bool|null  $_wp_is_image_chooser_needed Whether a form on the page has to choose an image.
 */
function _wp_prepare_media_dialogs() {
	global $_wp_media_frames_args, $_wp_is_image_chooser_needed;

	$use = ( $_wp_is_image_chooser_needed || wp_script_is( 'wp-media-utils' ) || wp_script_is( 'wp-media-utils', 'done' ) ) && wp_use_media_picker();
	if ( $use ) {
		// Not with the script, because a plugin can load that in the head.
		wp_print_inline_script_tag( _wp_get_media_picker_script() );
	}
	if ( null === $_wp_media_frames_args ) {
		return;
	}
	$is_used = ! $use || '' !== _wp_get_media_frames_usage();
	if ( $is_used ) {
		wp_enqueue_media( $_wp_media_frames_args );
	}
	if ( ! $is_used || ( $use && $_wp_is_image_chooser_needed ) ) {
		wp_enqueue_script( 'media-frames' );
		$settings = array(
			'post'         => (int) ( $_wp_media_frames_args['post'] ?? 0 ),
			// Blocks read it, as in the settings of wp.media().
			'defaultProps' => array( 'link' => get_option( 'image_default_link_type' ) ),
			'error'        => __( 'The media library could not be loaded. Please try again.' ),
		);
		wp_add_inline_script( 'media-frames', 'window._wpMediaFrames = ' . wp_json_encode( $settings, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ';', 'before' );
	}
}
// Before the scripts and templates in the footer.
add_action( 'admin_footer', '_wp_prepare_media_dialogs', 1 );

/**
 * Loads `wp.media()` for a page when something on it needs that.
 *
 * @since 7.3.0
 *
 * @global bool|array $_wp_media_frames_args
 *
 * @param array $args Optional. The arguments for wp_enqueue_media(). Default empty array.
 */
function wp_enqueue_media_when_used( array $args = array() ) {
	$GLOBALS['_wp_media_frames_args'] = $args;
}

/**
 * Prepares `wp.chooseImage()`, with which a form opens the media library to choose an image.
 *
 * The files of the dialog only load when someone opens it. `wp.chooseImage()` does not exist
 * when a plugin changes the dialog from before. Then `wp.media()` is there, so a form needs both.
 *
 * @since 7.3.0
 *
 * @global bool|null $_wp_is_image_chooser_needed
 */
function wp_enqueue_image_chooser() {
	$GLOBALS['_wp_is_image_chooser_needed'] = true;
	wp_enqueue_media_when_used();
}

/**
 * Finds out what the plugins on a page do with the dialog from before.
 *
 * @since 7.3.0
 * @access private
 *
 * @global array $wp_meta_boxes
 * @global array $wp_filter
 *
 * @return string 'extended' when they change it for everyone, such as with folders. 'used' when
 *                they open it. An empty string when they do nothing with it.
 */
function _wp_get_media_frames_usage(): string {
	global $wp_meta_boxes, $wp_filter;

	foreach ( $wp_filter['media_upload_tabs']->callbacks ?? array() as $callbacks ) {
		if ( array_diff( array_column( $callbacks, 'function' ), array( 'update_gallery_tab' ) ) ) {
			return 'extended';
		}
	}

	$scripts = clone wp_scripts();
	$scripts->all_deps( $scripts->queue );
	$usages = array();
	foreach ( array_merge( $scripts->to_do, $scripts->done ) as $handle ) {
		$script = $scripts->registered[ $handle ] ?? null;
		if ( ! $script ) {
			continue;
		}
		$path     = _wp_get_plugin_script_path( (string) $script->src );
		$usages[] = $path ? _wp_get_media_frames_usage_of_file( $path ) : '';
		foreach ( array( 'before', 'after' ) as $position ) {
			$usages[] = _wp_find_media_frames_usage( implode( "\n", array_filter( (array) $scripts->get_data( $handle, $position ), 'is_string' ) ) );
		}
	}
	if ( in_array( 'extended', $usages, true ) ) {
		return 'extended';
	}

	$screen = get_current_screen();
	foreach ( $wp_meta_boxes[ $screen->id ?? '' ] ?? array() as $priorities ) {
		foreach ( array_merge( ...array_values( array_map( 'array_filter', $priorities ) ) ) as $box ) {
			if ( empty( $box['args']['__back_compat_meta_box'] ) && 'postcustom' !== $box['id'] ) {
				// Its scripts can be in its HTML.
				return 'used';
			}
		}
	}
	return in_array( 'used', $usages, true ) ? 'used' : '';
}

/**
 * Finds the usage in the code of a script.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $code The code.
 * @return string See _wp_get_media_frames_usage().
 */
function _wp_find_media_frames_usage( string $code ): string {
	if ( ! str_contains( $code, '.media' ) ) {
		return '';
	}
	// Folders and filters need another browser. Other views are for the dialogs of the plugin itself.
	if ( preg_match( '/\bmedia\.view\.AttachmentsBrowser\b/', $code ) ) {
		return 'extended';
	}
	return preg_match( '/\bwp\.media(Utils)?\b|\bmedia\.(view|controller|model|frame|editor|attachment)\b/', $code ) ? 'used' : '';
}

/**
 * Finds the usage in the file of a script. It reads each version of a file only once.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $path The path.
 * @return string See _wp_get_media_frames_usage().
 */
function _wp_get_media_frames_usage_of_file( string $path ): string {
	$known = get_site_transient( 'media_frames_usage' );
	$known = is_array( $known ) ? $known : array();
	$key   = md5( $path . filemtime( $path ) );
	if ( ! isset( $known[ $key ] ) ) {
		// Old versions of files are not needed anymore.
		$known         = array_slice( $known, -300, null, true );
		$known[ $key ] = _wp_find_media_frames_usage( (string) file_get_contents( $path ) );
		set_site_transient( 'media_frames_usage', $known, MONTH_IN_SECONDS );
	}
	return $known[ $key ];
}

/**
 * Returns the file of a script that is not part of WordPress.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $src The address of the script.
 * @return string|null The path, or null when it is from WordPress or from another server.
 */
function _wp_get_plugin_script_path( string $src ): ?string {
	$src = strtok( $src, '?#' );
	foreach (
		array(
			plugins_url()   => WP_PLUGIN_DIR,
			WPMU_PLUGIN_URL => WPMU_PLUGIN_DIR,
			content_url()   => WP_CONTENT_DIR,
		) as $url => $directory
	) {
		foreach ( array( $url, wp_make_link_relative( $url ) ) as $prefix ) {
			if ( $src && $prefix && str_starts_with( set_url_scheme( $src ), set_url_scheme( trailingslashit( $prefix ) ) ) ) {
				$path = trailingslashit( $directory ) . rawurldecode( substr( set_url_scheme( $src ), strlen( set_url_scheme( trailingslashit( $prefix ) ) ) ) );
				return 0 === validate_file( $path ) && is_file( $path ) ? $path : null;
			}
		}
	}
	return null;
}

/**
 * Sends the files of a dialog, for a page that needs them later. See `media-frames.js`.
 *
 * With `dialog=library`, these are the ones of the new dialog, for `wp.chooseImage()`. Without
 * it, they are the ones of `wp.media()` with its templates, such as for the Classic block.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_send_media_frames() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
	$post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
	if ( ! current_user_can( 'upload_files' ) || ( $post_id && ! current_user_can( 'edit_post', $post_id ) ) ) {
		wp_die( -1, 403 );
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
	$is_library = 'library' === ( $_GET['dialog'] ?? '' );
	if ( $is_library ) {
		wp_enqueue_script( 'wp-media-utils' );
		wp_enqueue_style( 'wp-media-utils' );
	} else {
		wp_enqueue_media( array( 'post' => $post_id ? $post_id : null ) );
	}
	wp_styles()->do_items();
	wp_scripts()->do_items();
	if ( ! $is_library ) {
		wp_print_media_templates();
	}
	exit;
}
add_action( 'wp_ajax_media-frames', '_wp_send_media_frames' );

/**
 * Determines whether a request is for the files that someone can choose from.
 *
 * @since 7.3.0
 *
 * @param WP_REST_Request $request The request.
 * @return bool Whether it is.
 */
function wp_is_media_picker_request( WP_REST_Request $request ): bool {
	return rest_sanitize_boolean( $request['media_picker'] ?? false );
}

/**
 * Finds the same files for the dialog as the media library always did.
 *
 * Plugins decide with `ajax_query_attachments_args` what people see there, for example only
 * their own files.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array           $args    The arguments of the query.
 * @param WP_REST_Request $request The request.
 * @return array The arguments.
 */
function _wp_filter_media_picker_query( array $args, WP_REST_Request $request ): array {
	if ( ! wp_is_media_picker_request( $request ) ) {
		return $args;
	}
	/** This filter is documented in wp-admin/includes/ajax-actions.php */
	$args = (array) apply_filters( 'ajax_query_attachments_args', $args );
	if ( 'date' === ( $args['orderby'] ?? 'date' ) ) {
		// Files from the same second would otherwise be on two pages, or on none.
		$order           = $args['order'] ?? 'DESC';
		$args['orderby'] = array(
			'date' => $order,
			'ID'   => $order,
		);
	}
	return $args;
}
add_filter( 'rest_attachment_query', '_wp_filter_media_picker_query', 10, 2 );
