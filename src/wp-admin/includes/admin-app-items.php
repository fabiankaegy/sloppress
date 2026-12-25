<?php
/**
 * Admin app: the header of a screen for one item, such as "Categories / Design".
 *
 * The title is the name of the item, and the link before it leads back to the list. A screen that adds an
 * item has the same link. The form of a post does this on its own, see `wp_admin_app_get_post_form_screen()`.
 *
 * @see gutenberg/routes/admin-app/page-title.tsx
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Returns the name of the item of a screen, and the list that it belongs to.
 *
 * @param string $file The name of the file, such as `term.php` or `network/site-info.php`.
 * @return array|null {
 *     The item, or null when the screen is not about one, or the user can not open the list.
 *
 *     @type string|null $title  The name of the item. Null for a screen that adds one.
 *     @type array       $parent The list, with a `label` and a `url`.
 * }
 */
function wp_admin_app_get_item( $file ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The file has checked what the user can open.
	$title = null;
	switch ( $file ) {
		case 'term.php':
			$term = get_term( absint( $_GET['tag_ID'] ?? 0 ) );
			if ( ! $term instanceof WP_Term ) {
				return null;
			}
			$taxonomy  = get_taxonomy( $term->taxonomy );
			$title     = $term->name;
			$label     = $taxonomy->labels->name;
			$can_open  = current_user_can( $taxonomy->cap->manage_terms );
			$post_type = get_current_screen()->post_type;
			$url       = add_query_arg(
				array_filter(
					array(
						'taxonomy'  => $term->taxonomy,
						'post_type' => 'post' === $post_type ? '' : $post_type,
					)
				),
				admin_url( 'edit-tags.php' )
			);
			break;
		case 'user-edit.php':
		case 'network/user-edit.php':
			$user = get_userdata( absint( $_GET['user_id'] ?? 0 ) );
			if ( ! $user ) {
				return null;
			}
			$title = $user->display_name;
			// The list is the same as for a new one.
		case 'user-new.php':
		case 'network/user-new.php':
			$label    = __( 'Users' );
			$url      = self_admin_url( 'users.php' );
			$can_open = current_user_can( is_network_admin() ? 'manage_network_users' : 'list_users' );
			break;
		case 'comment.php':
			$comment = get_comment( absint( $_GET['c'] ?? 0 ) );
			if ( ! $comment ) {
				return null;
			}
			$title    = get_comment_author( $comment );
			$label    = __( 'Comments' );
			$url      = admin_url( 'edit-comments.php' );
			$can_open = current_user_can( 'edit_posts' );
			break;
		case 'link.php':
			$link = get_bookmark( absint( $_GET['link_id'] ?? 0 ) );
			if ( ! $link ) {
				return null;
			}
			$title = $link->link_name;
			// The list is the same as for a new one.
		case 'link-add.php':
			$label    = __( 'Links' );
			$url      = admin_url( 'link-manager.php' );
			$can_open = current_user_can( 'manage_links' );
			break;
		case 'post.php':
			// The app only has it for files.
			$title = get_the_title( absint( $_GET['post'] ?? 0 ) );
			// The list is the same as for a new one.
		case 'media-new.php':
			$label    = wp_admin_app_get_label( __( 'Media Library' ) );
			$url      = admin_url( 'upload.php' );
			$can_open = current_user_can( 'upload_files' );
			break;
		case 'network/site-info.php':
		case 'network/site-users.php':
		case 'network/site-themes.php':
		case 'network/site-settings.php':
			$site = get_site( absint( $_REQUEST['id'] ?? 0 ) );
			if ( ! $site ) {
				return null;
			}
			$title = $site->blogname;
			// The list is the same as for a new one.
		case 'network/site-new.php':
			$label    = __( 'Sites' );
			$url      = network_admin_url( 'sites.php' );
			$can_open = current_user_can( 'manage_sites' );
			break;
		default:
			return null;
	}
	// phpcs:enable

	if ( ! $can_open ) {
		return null;
	}
	if ( null !== $title ) {
		$title = trim( html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES, 'UTF-8' ) );
		$title = '' === $title ? __( '(no title)' ) : $title;
	}
	return array(
		'title'  => $title,
		'parent' => array(
			'label' => $label,
			'url'   => $url,
		),
	);
}
