<?php
/**
 * Opens a template or template part in the block editor.
 *
 * Most templates are files of the theme, so they are opened by their ID, such as
 * `twentytwentyfive//home`, and not by the number of a post.
 *
 * @package WordPress
 * @subpackage Administration
 */

// Don't load directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @global string            $typenow               The post type of the current screen.
 * @global string            $post_type             Global post type.
 * @global WP_Post_Type      $post_type_object      Global post type object.
 * @global WP_Post           $post                  Global post object.
 * @global WP_Block_Template $edited_block_template The template that the editor opens.
 */
global $typenow, $post_type, $post_type_object, $post, $edited_block_template;

if ( ! in_array( $typenow, array( 'wp_template', 'wp_template_part' ), true ) || ! is_string( $_GET['template'] ) ) {
	wp_die( __( 'Invalid post type.' ), 400 );
}

$post_type        = $typenow;
$post_type_object = get_post_type_object( $post_type );

if ( ! current_user_can( $post_type_object->cap->edit_posts ) ) {
	wp_die(
		'<h1>' . __( 'You need a higher level of permission.' ) . '</h1>' .
		'<p>' . __( 'Sorry, you are not allowed to edit this item.' ) . '</p>',
		403
	);
}

$edited_block_template = get_block_template( wp_unslash( $_GET['template'] ), $post_type );

if ( ! $edited_block_template ) {
	wp_die( __( 'You attempted to edit an item that does not exist. Perhaps it was deleted?' ), 404 );
}

if ( $edited_block_template->wp_id ) {
	$post = get_post( $edited_block_template->wp_id );
} else {
	// A template that nobody changed has no post. Hooks still get one with its type, name and content.
	$post = new WP_Post(
		(object) array(
			'ID'           => 0,
			'post_type'    => $post_type,
			'post_name'    => $edited_block_template->slug,
			'post_title'   => $edited_block_template->title,
			'post_excerpt' => $edited_block_template->description,
			'post_content' => $edited_block_template->content,
			'post_status'  => 'publish',
			'filter'       => 'raw',
		)
	);
}

// The Site Editor was the screen for templates, so this runs its hook. What core did there also runs on `load-post.php`.
remove_action( 'load-site-editor.php', 'wp_set_up_cross_origin_isolation' );
do_action_deprecated( 'load-site-editor.php', array(), '7.3.0', 'load-post.php' );

// Plugins can depend on the script of the Site Editor. `wp-edit-post` has what they use of it.
wp_deregister_script( 'wp-edit-site' );
wp_register_script( 'wp-edit-site', false, array( 'wp-edit-post' ), false, array( 'in_footer' => true ) );

$title        = $post_type_object->labels->edit_item;
$parent_file  = 'themes.php';
$submenu_file = 'site-editor.php';

require ABSPATH . 'wp-admin/edit-form-blocks.php';
