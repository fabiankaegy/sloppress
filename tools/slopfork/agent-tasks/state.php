<?php
/**
 * Prints everything on the test site that a request can change, and what is wrong with the blocks.
 */

$_SERVER['HTTP_HOST'] = '127.0.0.1:' . getenv( 'PORT' );
require getenv( 'AGENT_TASKS_FOLDER' ) . '/site/wp-load.php';
wp_set_current_user( 1 );

$posts = array();
foreach ( $wpdb->get_results( "SELECT * FROM {$wpdb->posts} WHERE post_type NOT IN ( 'revision', 'wp_change' ) AND post_status <> 'auto-draft' ORDER BY ID" ) as $item ) {
	$has_blocks = ! in_array( $item->post_type, array( 'attachment', 'wp_global_styles' ), true );

	$posts[ $item->ID ] = array(
		'id'        => (int) $item->ID,
		'type'      => $item->post_type,
		'title'     => $item->post_title,
		'slug'      => $item->post_name,
		'status'    => $item->post_status,
		'date'      => $item->post_date,
		'excerpt'   => $item->post_excerpt,
		'content'   => $item->post_content,
		'thumbnail' => (int) get_post_thumbnail_id( $item->ID ),
		'alt'       => (string) get_post_meta( $item->ID, '_wp_attachment_image_alt', true ),
		// Without the position, because a new block before an old problem moves it. The editor updates outdated markup on its own.
		'problems'  => array_values(
			array_map(
				static fn( $problem ) => "{$problem['code']}: {$problem['message']}",
				array_filter( $has_blocks ? WP_Block_Markup::validate( $item->post_content, $item->post_type ) : array(), static fn( $problem ) => 'outdated_markup' !== $problem['code'] )
			)
		),
	);
}

$categories = get_terms(
	array(
		'taxonomy'   => 'category',
		'hide_empty' => false,
	)
);

echo wp_json_encode(
	array(
		'posts'      => $posts,
		'categories' => array_map( static fn( $category ) => array( $category->name, $category->slug, $category->parent, $category->count ), $categories ),
		'tagline'    => get_option( 'blogdescription' ),
		'css'        => wp_get_global_stylesheet(),
	)
);
