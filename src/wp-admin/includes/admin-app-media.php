<?php
/**
 * Admin app: the media library.
 *
 * @see gutenberg/routes/admin-media/
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Lets the media library print its list table, also for users who have the grid. The
 * app shows both of them from it, and the list has the hooks of plugins.
 */
function wp_admin_app_prepare_media_library() {
	unset( $_GET['mode'], $_REQUEST['mode'] );
	add_filter( 'get_user_option_media_library_mode', 'wp_admin_app_use_media_list' );
	add_filter( 'get_user_option_upload_per_page', 'wp_admin_app_get_media_per_page' );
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
 * Returns how many files a page of the media library has. A grid has room for more than
 * the 20 of a list.
 *
 * @param mixed $per_page The choice of the user, if any.
 * @return mixed The number of files.
 */
function wp_admin_app_get_media_per_page( $per_page ) {
	return $per_page ? $per_page : 48;
}

/**
 * Returns the files of the current list table.
 *
 * @global WP_Query $wp_query The query of the list table.
 *
 * @return array[] {
 *     The files, keyed by the ID of their attachment.
 *
 *     @type string $type     The first part of the MIME type, such as `image`.
 *     @type string $format   The extension of the file, such as `pdf`.
 *     @type string $filename The name of the file.
 *     @type string $image    The URL of a small image of the file, or an empty string.
 *     @type string $size     The size of the file, such as `2 MB`, when WordPress knows it.
 *     @type string $url      The URL of the file.
 * }
 */
function wp_admin_app_get_media_items() {
	global $wp_query;

	$items = array();
	foreach ( $wp_query->posts as $attachment ) {
		$filename = wp_basename( (string) get_attached_file( $attachment->ID ) );
		$metadata = wp_get_attachment_metadata( $attachment->ID );
		// The cover of an album, or of a video.
		$image_id                 = get_post_thumbnail_id( $attachment );
		$items[ $attachment->ID ] = array(
			'type'     => strtok( (string) $attachment->post_mime_type, '/' ),
			'format'   => strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ),
			'filename' => $filename,
			'image'    => (string) wp_get_attachment_image_url( $image_id ? $image_id : $attachment->ID, 'medium' ),
			// Without it, the size is only known from the disk.
			'size'     => isset( $metadata['filesize'] ) ? (string) size_format( $metadata['filesize'] ) : '',
			'url'      => (string) wp_get_attachment_url( $attachment->ID ),
		);
	}
	return $items;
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
