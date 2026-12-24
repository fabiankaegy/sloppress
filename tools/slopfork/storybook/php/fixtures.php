<?php
/**
 * Creates the site that stories run on. Everything in it is always the same, so that pictures of stories are, too.
 */

global $wp_rewrite;
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

add_filter( 'pre_wp_mail', '__return_true' );
wp_install( 'Storybook', 'admin', 'storybook@example.org', false, '', 'password' );
wp_update_user( array( 'ID' => 1, 'display_name' => 'Ana Lindqvist' ) );
update_option( 'timezone_string', 'UTC' );
update_option( 'uploads_use_yearmonth_folders', 0 );
update_option( 'blogdescription', 'A site for stories' );
$wp_rewrite->set_permalink_structure( '/%postname%/' );
$wp_rewrite->flush_rules( false );
foreach ( get_posts( array( 'post_type' => 'any', 'post_status' => 'any', 'numberposts' => -1 ) ) as $post ) {
	wp_delete_post( $post->ID, true );
}

/** Copies an image into the media library. */
$add_image = static function ( string $name, string $alt ): int {
	$file = wp_upload_dir()['path'] . "/$name";
	wp_mkdir_p( dirname( $file ) );
	copy( __DIR__ . "/images/$name", $file );
	$id = wp_insert_attachment(
		array(
			'post_title'     => $alt,
			'post_mime_type' => wp_check_filetype( $name )['type'],
			'post_date'      => '2026-01-05 09:00:00',
		),
		$file
	);
	update_post_meta( $id, '_wp_attachment_image_alt', $alt );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
	return $id;
};
$images = array(
	$add_image( 'ruins-image.webp', 'Ruins on a hill' ),
	$add_image( 'red-hibiscus-closeup.webp', 'A red flower' ),
	$add_image( 'man-in-hat.webp', 'A man with a hat' ),
);
$news   = wp_create_category( 'News' );
$guides = wp_create_category( 'Guides' );
$titles = array( 'How we choose the wood', 'Notes from the first week', 'Open house in March', 'A chair that lasts', 'What the river taught us', 'Seven small repairs' );
foreach ( $titles as $index => $title ) {
	$post = wp_insert_post(
		array(
			'post_title'    => $title,
			'post_excerpt'  => 'A short text that says what this is about, in one or two sentences.',
			'post_content'  => "<!-- wp:paragraph -->\n<p>The first paragraph of this post. It is long enough to fill more than one line on a phone, and short enough to read at once.</p>\n<!-- /wp:paragraph -->",
			'post_status'   => 'publish',
			'post_author'   => 1,
			'post_date'     => sprintf( '2026-0%d-1%d 09:00:00', 6 - $index, $index ),
			'post_category' => array( $index % 2 ? $guides : $news ),
			'tags_input'    => array( 'wood', 'tools' ),
		)
	);
	set_post_thumbnail( $post, $images[ $index % 3 ] );
}
// Every navigation without a menu of its own has this one. Otherwise WordPress would show a list of all pages.
wp_insert_post(
	array(
		'post_title'   => 'Navigation',
		'post_name'    => 'navigation',
		'post_type'    => 'wp_navigation',
		'post_status'  => 'publish',
		'post_date'    => '2026-01-05 09:00:00',
		'post_content' => implode( "\n\n", array_map( static fn ( $label ) => '<!-- wp:navigation-link ' . wp_json_encode( array( 'label' => $label, 'url' => '#', 'kind' => 'custom' ) ) . ' /-->', array( 'Our work', 'Journal', 'About us' ) ) ),
	)
);
// The page that has the content of the story.
update_option(
	'storybook_page',
	wp_insert_post(
		array(
			'post_title'   => 'A page with a story',
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_author'  => 1,
			'post_date'    => '2026-01-05 09:00:00',
			'post_excerpt' => 'A short text that says what this page is about.',
		)
	)
);
