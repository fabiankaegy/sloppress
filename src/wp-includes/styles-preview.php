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
 * @return string The URL.
 */
function wp_get_styles_preview_url() {
	return add_query_arg(
		array(
			'wp-styles-preview' => '1',
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
			'wp_theme_preview'  => isset( $_GET['wp_theme_preview'] ) ? rawurlencode( get_stylesheet() ) : false,
		),
		home_url( '/' )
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
}
add_action( 'after_setup_theme', 'wp_prepare_styles_preview', PHP_INT_MAX );
