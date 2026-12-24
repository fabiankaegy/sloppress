<?php
/**
 * Admin app: the media library, the screen for uploads, and the screen of one file.
 *
 * @see gutenberg/routes/admin-media/
 *
 * @package WordPress
 * @subpackage Administration
 */

use Dom\Element;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The names of the DOM.

/**
 * Lets the media library print its list table, also for users who have the grid. The
 * app shows both of them from it, and the list has the hooks of plugins.
 */
function wp_admin_app_prepare_media_library() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Picks what to show, like `upload.php` does.
	if ( isset( $_GET['mode'] ) && in_array( $_GET['mode'], array( 'grid', 'list' ), true ) ) {
		update_user_option( get_current_user_id(), 'media_library_mode', $_GET['mode'] );
	}
	// The classic grid opens the image editor for the current file with this one.
	if ( 'edit' !== ( $_GET['mode'] ?? '' ) ) {
		unset( $_GET['mode'] );
	}
	unset( $_REQUEST['mode'] );

	// The type of the files is a filter in the app, and not a view. So it also works in the other views.
	$filter = $_GET['attachment-filter'] ?? '';
	if ( is_string( $filter ) && str_starts_with( $filter, 'post_mime_type:' ) ) {
		$type                       = substr( $filter, strlen( 'post_mime_type:' ) );
		$_GET['post_mime_type']     = $type;
		$_REQUEST['post_mime_type'] = $type;
		unset( $_GET['attachment-filter'], $_REQUEST['attachment-filter'] );
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	add_filter( 'get_user_option_media_library_mode', 'wp_admin_app_use_media_list' );
	add_filter( 'get_user_option_upload_per_page', 'wp_admin_app_get_media_per_page' );
	add_filter( 'wp_list_table_class_name', 'wp_admin_app_use_list_table', PHP_INT_MAX );
}

/**
 * Returns the mode of the media library that prints a list table.
 *
 * @return string The mode.
 */
function wp_admin_app_use_media_list() {
	return 'list';
}

/**
 * Returns the layout of the media library that the user chose.
 *
 * @return string Either 'grid' or 'list'.
 */
function wp_admin_app_get_media_mode() {
	$mode = get_user_meta( get_current_user_id(), $GLOBALS['wpdb']->get_blog_prefix() . 'media_library_mode', true );
	return 'list' === $mode ? 'list' : 'grid';
}

/** How many files a page of the media library has, by its layout. A grid has room for more. */
const WP_ADMIN_APP_MEDIA_PER_PAGE = array(
	'grid' => 48,
	'list' => 20,
);

/**
 * Returns how many files a page of the media library has.
 *
 * @param mixed $per_page The choice of the user, if any.
 * @return mixed The number of files.
 */
function wp_admin_app_get_media_per_page( $per_page ) {
	return $per_page ? $per_page : WP_ADMIN_APP_MEDIA_PER_PAGE[ wp_admin_app_get_media_mode() ];
}

/**
 * Adds the post type to the links to the screens of files. The app has a screen for
 * them, but not for the other posts, and it has to know from the URL.
 *
 * @param string $link    The link.
 * @param int    $post_id The ID of the post.
 * @param string $context What the link is for. Ampersands are encoded for `display`.
 * @return string The link.
 */
function wp_admin_app_filter_attachment_link( $link, $post_id, $context ) {
	if ( ! $link || ! is_admin() || 'attachment' !== get_post_type( $post_id ) ) {
		return $link;
	}
	return $link . ( 'display' === $context ? '&amp;' : '&' ) . 'post_type=attachment';
}
add_filter( 'get_edit_post_link', 'wp_admin_app_filter_attachment_link', 1, 3 );

/**
 * Returns the fields of a file that the media grid shows before someone opens it.
 *
 * @param WP_Post     $post     The attachment.
 * @param string|null $edit_url Optional. The address of the screen that edits it, if known. Empty when the user can not.
 * @return array The summary of the file.
 */
function wp_admin_app_get_file_summary( $post, $edit_url = null ) {
	$filename = wp_basename( (string) get_attached_file( $post->ID ) );
	$metadata = wp_get_attachment_metadata( $post->ID );
	// The cover of an album, or of a video.
	$image_id = get_post_thumbnail_id( $post );
	$image_id = $image_id ? $image_id : $post->ID;
	if ( null === $edit_url ) {
		$edit_url = 'trash' !== $post->post_status && current_user_can( 'edit_post', $post->ID ) ? (string) get_edit_post_link( $post->ID, 'raw' ) : '';
	}
	$size = array( $metadata['width'] ?? 0, $metadata['height'] ?? 0 );

	return array(
		'id'          => (string) $post->ID,
		'title'       => $post->post_title,
		'type'        => (string) strtok( (string) $post->post_mime_type, '/' ),
		'format'      => strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ),
		'filename'    => $filename,
		'image'       => (string) wp_get_attachment_image_url( $image_id, 'medium' ),
		// So that the preview panel has room for the picture before its details load.
		'previewSize' => $size[0] && $size[1] ? array_map( 'intval', $size ) : null,
		'url'         => (string) wp_get_attachment_url( $post->ID ),
		'editUrl'     => $edit_url,
	);
}

/**
 * Returns the full details of one file for the details panel of the media library.
 */
function wp_ajax_admin_app_get_file() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request checked with `read_post`, like `wp_ajax_get_attachment()`.
	$id = absint( $_REQUEST['id'] ?? 0 );
	if ( ! $id ) {
		wp_send_json_error();
	}
	$post = get_post( $id );
	if ( ! $post || 'attachment' !== $post->post_type || ! current_user_can( 'read_post', $post->ID ) ) {
		wp_send_json_error( null, 403 );
	}
	wp_send_json_success( wp_admin_app_get_file( $post ) );
}
add_action( 'wp_ajax_admin-app-get-file', 'wp_ajax_admin_app_get_file' );

/**
 * Returns what the app shows of a file.
 *
 * @param WP_Post     $post     The attachment.
 * @param string|null $edit_url Optional. The address of the screen that edits it, if known. Empty when the user can not.
 * @return array The file. See `FileData` in gutenberg/routes/admin-media/types.ts.
 */
function wp_admin_app_get_file( $post, $edit_url = null ) {
	$filename = wp_basename( (string) get_attached_file( $post->ID ) );
	$metadata = wp_get_attachment_metadata( $post->ID );
	$url      = (string) wp_get_attachment_url( $post->ID );
	// The cover of an album, or of a video.
	$image_id = get_post_thumbnail_id( $post );
	$image_id = $image_id ? $image_id : $post->ID;
	if ( null === $edit_url ) {
		$edit_url = 'trash' !== $post->post_status && current_user_can( 'edit_post', $post->ID ) ? (string) get_edit_post_link( $post->ID, 'raw' ) : '';
	}
	$can_edit = '' !== $edit_url;
	$preview  = wp_get_attachment_image_src( $image_id, 'large' );
	// A video without a cover.
	$size = $preview ? array( $preview[1], $preview[2] ) : array( $metadata['width'] ?? 0, $metadata['height'] ?? 0 );

	return array(
		'id'          => (string) $post->ID,
		'title'       => $post->post_title,
		'alt'         => (string) get_post_meta( $post->ID, '_wp_attachment_image_alt', true ),
		'caption'     => $post->post_excerpt,
		'description' => $post->post_content,
		'type'        => (string) strtok( (string) $post->post_mime_type, '/' ),
		'format'      => strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ),
		'filename'    => $filename,
		'image'       => (string) wp_get_attachment_image_url( $image_id, 'medium' ),
		'preview'     => $preview ? $preview[0] : '',
		// So that there is room for it before it loads.
		'previewSize' => $size[0] && $size[1] ? array_map( 'intval', $size ) : null,
		'url'         => $url,
		'link'        => get_option( 'wp_attachment_pages_enabled' ) ? (string) get_permalink( $post ) : $url,
		// Without it, the size is only known from the disk.
		'size'        => isset( $metadata['filesize'] ) ? (string) size_format( $metadata['filesize'] ) : '',
		/* translators: 1: A number of pixels wide, 2: A number of pixels tall. */
		'dimensions'  => isset( $metadata['width'], $metadata['height'] ) ? sprintf( __( '%1$s × %2$s px' ), $metadata['width'], $metadata['height'] ) : '',
		'date'        => (string) get_the_date( '', $post ),
		'author'      => (string) get_the_author_meta( 'display_name', (int) $post->post_author ),
		'editUrl'     => $edit_url,
		'nonce'       => $can_edit ? wp_create_nonce( "update-post_{$post->ID}" ) : '',
		'imageEditor' => $can_edit ? wp_admin_app_get_image_editor( $post, $filename ) : null,
	);
}

/**
 * Returns what the app needs to edit an image.
 *
 * @param WP_Post $post     The attachment.
 * @param string  $filename The name of its file.
 * @return array|null The `nonce`, and `canRestore` when there is an original to go back to. Null when it is not an
 *                    image, or the server can not change it.
 */
function wp_admin_app_get_image_editor( $post, $filename ) {
	static $supported = array();

	$type = $post->post_mime_type;
	if ( ! wp_attachment_is_image( $post ) ) {
		return null;
	}
	// The library asks for each file.
	$supported[ $type ] ??= wp_image_editor_supports( array( 'mime_type' => $type ) );
	if ( ! $supported[ $type ] ) {
		return null;
	}
	$backups = get_post_meta( $post->ID, '_wp_attachment_backup_sizes', true );
	return array(
		'nonce'      => wp_create_nonce( "image_editor-{$post->ID}" ),
		'canRestore' => isset( $backups['full-orig']['file'] ) && $filename !== $backups['full-orig']['file'],
	);
}

/**
 * Adds a file to its row.
 *
 * @param array $row  The row.
 * @param array $file The file. See wp_admin_app_get_file().
 * @return array The row.
 */
function wp_admin_app_add_file_to_row( $row, $file ) {
	$row['id']     = $file['id'];
	$row['file']   = $file;
	$row['title']  = '' !== $file['title'] ? $file['title'] : __( '(no title)' );
	$row['detail'] = $file['filename'];
	// Everyone can see the details, also of what they can not edit.
	$row['href'] ??= "upload.php?item={$file['id']}";
	if ( isset( $file['size'] ) ) {
		$row['cells']['size'] = esc_html( $file['size'] );
	}
	return $row;
}

/**
 * Prepares the row of a file. The links to attach and to detach it are next to the post.
 *
 * @param array   $row     The row.
 * @param Element $element The table row.
 * @return array The row.
 */
function wp_admin_app_prepare_media_row( $row, $element ) {
	$post = get_post( (int) $row['id'] ? (int) $row['id'] : (int) preg_replace( '/\D/', '', $element->id ) );
	// The title links to the screen when the user can edit the file. Plugins make that check slow, and the table did it.
	$file = wp_admin_app_get_file( $post, (string) $row['href'] );

	$row = wp_admin_app_add_file_to_row( $row, $file );

	$parent = $element->querySelector( '.column-parent' );
	$links  = array(
		'detach' => $parent?->querySelector( '.detach-from-parent' ),
		'attach' => $parent?->querySelector( '[onclick*="findPosts"]' ),
	);
	foreach ( array_filter( $links ) as $name => $link ) {
		$row['actions'][ $name ] = array(
			'label' => WP_Admin_App_Screen::get_text( $link ),
			'href'  => 'detach' === $name ? $link->getAttribute( 'href' ) : null,
			'html'  => '',
		);
		$link->remove();
	}
	if ( $parent ) {
		$parent->querySelector( 'br' )?->remove();
		$row['cells']['parent'] = trim( $parent->innerHTML );
	}
	return $row;
}

/**
 * Reads what is special about the screens for files, before the app reads the rest.
 *
 * @param string  $file The name of the file, such as `upload.php`.
 * @param Element $body The content of the screen.
 * @return array|null What the screen has, or null when it is not one for files. See `Media` in
 *                    gutenberg/routes/admin-media/types.ts.
 */
function wp_admin_app_read_media( $file, $body ) {
	switch ( $file ) {
		case 'upload.php':
			return wp_admin_app_read_media_library( $body );
		case 'media-new.php':
			return wp_admin_app_read_upload_form( $body );
		case 'post.php':
			return wp_admin_app_read_file_form( $body );
	}
	return null;
}

/**
 * Reads the media library.
 *
 * The classic one has a filter for the type of files, whether they are attached, and who
 * they belong to. The app has a filter for the type, and tabs for the rest, like the other
 * lists.
 *
 * @param Element $body The content of the screen.
 * @return array The library.
 */
function wp_admin_app_read_media_library( $body ) {
	// Otherwise, each action would choose the table for the user.
	$body->querySelector( '#posts-filter input[name="mode"]' )?->remove();

	$select = $body->querySelector( '#attachment-filter' );
	if ( $select ) {
		$counts  = wp_admin_app_count_media();
		$tabs    = array(
			'mine'     => '',
			'detached' => '',
		);
		$current = null;
		foreach ( iterator_to_array( $select->querySelectorAll( 'option' ) ) as $option ) {
			$value = (string) $option->getAttribute( 'value' );
			if ( str_starts_with( $value, 'post_mime_type:' ) ) {
				$option->setAttribute( 'value', substr( $value, strlen( 'post_mime_type:' ) ) );
				continue;
			}
			if ( '' === $value ) {
				continue;
			}
			$current        = $option->hasAttribute( 'selected' ) ? $value : $current;
			$tabs[ $value ] = sprintf(
				'<li><a href="%s"%s>%s <span class="count">(%s)</span></a></li>',
				esc_url( add_query_arg( 'attachment-filter', $value, 'upload.php' ) ),
				$current === $value ? ' class="current"' : '',
				esc_html( WP_Admin_App_Screen::get_text( $option ) ),
				number_format_i18n( $counts[ $value ] ?? 0 )
			);
			$option->remove();
		}
		$select->setAttribute( 'name', 'post_mime_type' );

		$list = $body->ownerDocument->createElement( 'ul' );
		$list->setAttribute( 'class', 'subsubsub' );
		$list->innerHTML = sprintf(
			'<li><a href="upload.php"%s>%s <span class="count">(%s)</span></a></li>%s',
			$current ? '' : ' class="current"',
			esc_html__( 'All media' ),
			number_format_i18n( $counts['all'] ),
			implode( '', $tabs )
		);
		// The views of plugins.
		$list->append( ...iterator_to_array( $body->querySelectorAll( '.wp-filter .filter-links > li' ) ) );
		$body->querySelector( '.wp-filter' )->before( $list );
	}

	// The labels are for screen readers there.
	$labels = array(
		'attachment-filter' => __( 'Type' ),
		'filter-by-date'    => __( 'Date' ),
		'filter-by-uses'    => __( 'Uses' ),
	);
	foreach ( $labels as $id => $text ) {
		$label = $body->querySelector( "label[for=\"$id\"]" );
		if ( $label ) {
			$label->textContent = $text;
		}
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Picks what to show.
	$item = empty( $_GET['item'] ) ? null : get_post( absint( $_GET['item'] ) );
	$item = $item && 'attachment' === $item->post_type && current_user_can( 'read_post', $item->ID ) ? $item : null;

	remove_filter( 'get_user_option_upload_per_page', 'wp_admin_app_get_media_per_page' );
	$has_per_page = get_user_option( 'upload_per_page' );
	add_filter( 'get_user_option_upload_per_page', 'wp_admin_app_get_media_per_page' );

	return array(
		'kind'       => 'library',
		'mode'       => wp_admin_app_get_media_mode(),
		// The other layout has another number of files, unless the user chose one.
		'perPages'   => $has_per_page ? null : WP_ADMIN_APP_MEDIA_PER_PAGE,
		// The open file can be on another page of the list.
		'item'       => $item ? wp_admin_app_get_file( $item ) : null,
		// Without a file, the details are empty. They only show then for someone who opened them on purpose.
		'hasDetails' => 'show' === get_user_setting( 'mediadetails' ),
		'upload'     => wp_admin_app_get_upload_settings(),
		'findNonce'  => (string) $body->querySelector( '#find-posts [name="_ajax_nonce"]' )?->getAttribute( 'value' ),
		'emptyTrash' => (bool) $body->querySelector( '#delete_all' ),
		// Otherwise, there is no need to ask for the fields of plugins.
		'hasFields'  => has_filter( 'attachment_fields_to_edit' ) || get_object_taxonomies( 'attachment' ),
	);
}

/**
 * Counts the files in the views of the library.
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 *
 * @return int[] The numbers, keyed by the value of the filter of the classic library.
 */
function wp_admin_app_count_media() {
	global $wpdb;

	$user_id = get_current_user_id();
	$key     = "admin_app_media_$user_id";
	$salt    = wp_cache_get_last_changed( 'posts' );
	$counts  = wp_cache_get_salted( $key, 'counts', $salt );
	if ( false === $counts ) {
		$counts = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS `all`, SUM( post_author = %d ) AS mine, SUM( post_parent = 0 ) AS detached,
					( SELECT COUNT(*) FROM $wpdb->posts WHERE post_type = 'attachment' AND post_status = 'trash' ) AS trash
				FROM $wpdb->posts WHERE post_type = 'attachment' AND post_status IN ( 'inherit', 'private' )",
				$user_id
			),
			ARRAY_A
		);
		$counts = array_map( 'intval', $counts );
		wp_cache_set_salted( $key, $counts, 'counts', $salt );
	}
	return $counts;
}

/**
 * Returns what the browser needs to upload files.
 *
 * @param array|null $params Optional. More arguments of the request. Default those of the classic grid.
 * @return array|null The settings, or null when the user can not upload anything here.
 */
function wp_admin_app_get_upload_settings( $params = null ) {
	if ( ! current_user_can( 'upload_files' ) || ! _device_can_upload() || ( is_multisite() && ! is_upload_space_available() ) ) {
		return null;
	}
	if ( null === $params ) {
		/** This filter is documented in wp-includes/media.php */
		$params = apply_filters( 'plupload_default_params', array() );
	}

	/** This filter is documented in wp-includes/rest-api/endpoints/class-wp-rest-attachments-controller.php */
	$prevents    = apply_filters( 'wp_prevent_unsupported_mime_type_uploads', true, null );
	$unsupported = array_filter(
		$prevents ? array( 'image/webp', 'image/avif', 'image/heic' ) : array(),
		static function ( $type ) {
			return ! wp_image_editor_supports( array( 'mime_type' => $type ) );
		}
	);

	return array(
		'url'         => admin_url( 'async-upload.php' ),
		'params'      => (object) ( array(
			'action'   => 'upload-attachment',
			'_wpnonce' => wp_create_nonce( 'media-form' ),
		) + array_filter( $params, 'is_scalar' ) ),
		'maxSize'     => (int) wp_max_upload_size(),
		'maxSizeText' => (string) size_format( wp_max_upload_size() ),
		'unsupported' => array_values( $unsupported ),
	);
}

/**
 * Reads the screen for uploads. What plugins print around the classic uploader stays.
 *
 * @param Element $body The content of the screen.
 * @return array|null The screen, or null when the user can not upload anything here.
 */
function wp_admin_app_read_upload_form( $body ) {
	$form = $body->querySelector( '#file-form' );
	if ( ! $form || ! $form->querySelector( '#drag-drop-area' ) ) {
		return null;
	}

	// The filters for these settings have run already.
	$params = array();
	foreach ( iterator_to_array( $form->querySelectorAll( 'script' ) ) as $script ) {
		if ( preg_match( '/Object\.assign\( window, (.*) \);/s', $script->textContent, $matches ) ) {
			$params = json_decode( $matches[1], true )['wpUploaderInit']['multipart_params'] ?? array();
			$script->remove();
		} elseif ( str_contains( $script->textContent, 'shortform' ) ) {
			$script->remove();
		}
	}
	// These are for the answer of the classic uploader, which is HTML. Without a post, WordPress expects no ID.
	unset( $params['short'], $params['type'], $params['tab'] );
	if ( empty( $params['post_id'] ) ) {
		unset( $params['post_id'] );
	}

	foreach ( iterator_to_array( $form->querySelectorAll( '#drag-drop-area, #html-upload-ui, .max-upload-size, .upload-flash-bypass, .upload-html-bypass, #media-items, input[type="hidden"]' ) ) as $element ) {
		$element->remove();
	}
	if ( '' === WP_Admin_App_Screen::get_text( $form ) && ! $form->querySelector( 'img, iframe, input, button' ) ) {
		$form->closest( '.wrap' )->remove();
	}
	return array(
		'kind'   => 'upload',
		'upload' => wp_admin_app_get_upload_settings( $params ),
	);
}

/**
 * Reads the form of a file.
 *
 * The app has its own controls for the fields of WordPress. A hidden field in the form has
 * the value of each, so the form sends the same as before, and scripts find it. What
 * plugins print stays in the form.
 *
 * @param Element $body The content of the screen.
 * @return array|null The form, or null when it is not there.
 */
function wp_admin_app_read_file_form( $body ) {
	$post = get_post();
	$form = $body->querySelector( '#post' );
	if ( ! $form || ! $post || 'attachment' !== $post->post_type ) {
		return null;
	}
	// The app has to know that the answer is one of its screens.
	$form->setAttribute( 'action', 'post.php?post_type=attachment' );

	$controls = array(
		array( '#title', 'text', __( 'Title' ) ),
		array( '#attachment_alt', 'textarea', __( 'Alternative text' ) ),
		array( '#attachment_caption', 'textarea', __( 'Caption' ) ),
		array( '#attachment_content', 'textarea', __( 'Description' ) ),
	);
	foreach ( iterator_to_array( $form->querySelectorAll( '#attachment-id3 .inside label' ) ) as $label ) {
		$input = $label->parentElement->querySelector( 'input[type="text"][name^="id3_"]' );
		if ( $input ) {
			$controls[] = array( "#{$input->id}", 'text', WP_Admin_App_Screen::get_text( $label ) );
		}
	}
	array_push(
		$controls,
		array( '#post_name', 'text', __( 'Slug' ) ),
		array( '#post_author_override', 'select', __( 'Author' ) ),
		array( '#comment_status', 'checkbox', __( 'Allow comments' ) ),
		array( '#ping_status', 'checkbox', __( 'Allow pingbacks and trackbacks' ) )
	);

	$fields = array();
	foreach ( $controls as list( $selector, $type, $label ) ) {
		$control = $form->querySelector( $selector );
		if ( ! $control ) {
			continue;
		}
		$name  = $control->getAttribute( 'name' );
		$field = array(
			'id'    => $name,
			'label' => $label,
			'type'  => $type,
			'value' => (string) $control->getAttribute( 'value' ),
		);
		if ( 'textarea' === $type ) {
			$field['value'] = $control->textContent;
		} elseif ( 'select' === $type ) {
			$field['elements'] = wp_admin_app_read_options( $control );
			$field['value']    = (string) $control->querySelector( 'option[selected]' )?->getAttribute( 'value' );
		} elseif ( 'checkbox' === $type && ! $control->hasAttribute( 'checked' ) ) {
			$field['value'] = '';
		}
		$fields[] = $field;

		$input = $body->ownerDocument->createElement( 'input' );
		$input->setAttribute( 'type', 'hidden' );
		$input->setAttribute( 'name', $name );
		$input->setAttribute( 'value', $field['value'] );
		$input->setAttribute( 'data-admin-app-field', $name );
		// A hidden field does not know what it had before a change.
		$input->setAttribute( 'data-admin-app-value', $field['value'] );
		if ( 'checkbox' === $type && '' === $field['value'] ) {
			$input->setAttribute( 'disabled', '' );
		}
		( $control->closest( 'label' ) ?? $control )->remove();
		if ( 'post_title' === $name ) {
			// Plugins look for the title.
			$input->id = 'title';
		}
		$form->prepend( $input );
	}

	$facts = array();
	foreach ( iterator_to_array( $form->querySelectorAll( '#submitdiv .misc-pub-section' ) ) as $section ) {
		$value = $section->querySelector( 'strong, b' );
		if ( $section->matches( '.misc-pub-attachment, .misc-pub-download' ) ) {
			$section->remove();
		} elseif ( $value ) {
			$text = WP_Admin_App_Screen::get_text( $value );
			$href = $value->closest( 'a' )?->getAttribute( 'href' );
			$value->remove();
			$facts[] = array(
				'label' => rtrim( WP_Admin_App_Screen::get_text( $section ), ': ' ),
				'value' => $text,
				'url'   => $href,
			);
			$section->remove();
		}
	}

	$comments = get_comments_number( $post );
	if ( $comments ) {
		$facts[] = array(
			'label' => __( 'Comments' ),
			'value' => number_format_i18n( $comments ),
			'url'   => "edit-comments.php?p={$post->ID}",
		);
	}

	$delete = $form->querySelector( '#submitdiv a.submitdelete' );
	$delete = $delete ? array(
		'label' => WP_Admin_App_Screen::get_text( $delete ),
		'url'   => $delete->getAttribute( 'href' ),
	) : null;
	$file   = wp_admin_app_get_file( $post );
	if ( ! $form->querySelector( '[id^="imgedit-open-btn"]' ) ) {
		$file['imageEditor'] = null;
	}

	wp_admin_app_remove_file_controls( $form );
	return array(
		'kind'    => 'file',
		'file'    => $file,
		'fields'  => $fields,
		'facts'   => $facts,
		'delete'  => $delete,
		'hasMore' => (bool) $form->querySelector( '.compat-attachment-fields, .postbox:not(.hide-if-js), #post-body-content :is(input:not([type="hidden"]), select, textarea, p, a, img)' ),
	);
}

/**
 * Removes what the app has its own version of from the form of a file. Hidden fields, and
 * what plugins added to a box of WordPress, stay.
 *
 * @param Element $form The form.
 */
function wp_admin_app_remove_file_controls( $form ) {
	$known = array(
		'#titlewrap',
		'#commentsdiv',
		'#edit-slug-box',
		'.wp_attachment_holder',
		'.wp_attachment_details',
		'#submitdiv #minor-publishing > div:has(#save)',
		'#submitdiv #major-publishing-actions',
		'#authordiv .inside > label',
		'#slugdiv .inside > label',
		'#attachment-id3 .inside > p:not(:has(input))',
	);
	if ( ! $form->querySelector( '.compat-attachment-fields :is([required], .required)' ) ) {
		$known[] = '.media-types-required-info';
	}
	foreach ( iterator_to_array( $form->querySelectorAll( implode( ', ', $known ) ) ) as $element ) {
		$form->prepend( ...iterator_to_array( $element->querySelectorAll( 'input[type="hidden"]' ) ) );
		$element->remove();
	}
	foreach ( iterator_to_array( $form->querySelectorAll( '#submitdiv, #authordiv, #slugdiv, #commentstatusdiv, #attachment-id3' ) ) as $box ) {
		$content = $box->querySelector( '.inside' );
		if ( '' !== WP_Admin_App_Screen::get_text( $content ) || $content?->querySelector( 'input:not([type="hidden"]), select, textarea, button, img' ) ) {
			// It has the name of what is gone.
			$title = $box->querySelector( '.hndle' );
			if ( $title ) {
				$title->textContent = __( 'More settings' );
			}
			continue;
		}
		$form->prepend( ...iterator_to_array( $box->querySelectorAll( 'input[type="hidden"]' ) ) );
		$box->remove();
	}
}
