<?php
/**
 * The assistant in the admin: a panel next to what is open.
 *
 * This only has the button in the toolbar, and the place for the panel. The panel itself is the package
 * `admin-app-assistant`, which loads when somebody opens it, so a screen does not get slower. What a conversation is on
 * the server is in `wp-includes/runs/class-wp-conversation.php`, and the things in its text are in
 * `wp-includes/references.php`.
 *
 * @package WordPress
 * @subpackage Administration
 */

wp_load_assistant();

/**
 * Says whether the current user can use the assistant on this screen.
 *
 * @return bool Whether the user can.
 */
function wp_has_assistant() {
	return wp_can_ask_assistant() && ! is_network_admin() && ! is_user_admin();
}

/**
 * Says whether the current user can ask the assistant something. Without that, they can still read what they have asked.
 *
 * @return bool Whether the user can.
 */
function wp_can_ask_assistant() {
	return wp_is_assistant_connected() && current_user_can( 'edit_posts' );
}

/**
 * Adds the button and the place for the panel to a screen.
 */
function wp_assistant_init() {
	if ( wp_has_assistant() ) {
		// Next to the notifications.
		add_action( 'admin_bar_menu', 'wp_admin_bar_assistant_item', 9992 );
	} elseif ( 'admin_page_assistant' !== get_current_screen()->id ) {
		return;
	}
	add_action( 'wp_after_admin_bar_render', 'wp_assistant_print_layout_script' );
	add_action( 'admin_print_footer_scripts', 'wp_assistant_print_config', 20 );

	$suffix = wp_scripts_get_suffix();
	wp_enqueue_script( 'assistant', "/wp-admin/js/assistant$suffix.js", array( 'wp-i18n' ), false, true );
	wp_set_script_translations( 'assistant' );
	wp_enqueue_style( 'assistant', "/wp-admin/css/assistant$suffix.css", array( 'admin-design' ) );
}
add_action( 'admin_enqueue_scripts', 'wp_assistant_init', 11 );

/**
 * Adds the button to the toolbar.
 *
 * @param WP_Admin_Bar $wp_admin_bar The toolbar.
 */
function wp_admin_bar_assistant_item( $wp_admin_bar ) {
	$wp_admin_bar->add_node(
		array(
			'id'     => 'assistant',
			'parent' => 'top-secondary',
			'title'  => _wp_admin_bar_icon( 'core-admin/text-cursor' ) . '<span class="wp-assistant-name">' . esc_html__( 'Assistant' ) . '</span>',
			// A link, so that it also works in the menu "More" of the toolbar on a phone.
			'href'   => '#wp-assistant',
		)
	);
}

/**
 * Leaves the room for a panel that is still open from the page before, so that nothing moves when it comes.
 */
function wp_assistant_print_layout_script() {
	wp_print_inline_script_tag(
		"try { document.documentElement.classList.toggle( 'has-assistant', document.body.classList.contains( 'admin_page_assistant' ) || 'open' === sessionStorage.getItem( 'wp-assistant-panel' ) ); } catch {}",
		array( 'id' => 'wp-admin-app-assistant-layout' )
	);
}

/**
 * Prints what the browser needs to load the panel.
 */
function wp_assistant_print_config() {
	$suffix = wp_scripts_get_suffix();
	wp_print_inline_script_tag(
		wp_json_encode(
			array(
				'scripts'     => wp_admin_app_resolve_bundle_entries( wp_scripts(), 'wp-admin-app-assistant' ),
				'canAsk'      => wp_can_ask_assistant(),
				'pageUrl'     => admin_url( 'admin.php?page=assistant' ),
				'suggestions' => wp_get_assistant_suggestions(),
				// It works in both directions, so there is no other version for right-to-left languages.
				'style'       => add_query_arg( 'ver', wp_styles()->default_version, includes_url( "css/dist/admin-app-assistant/style$suffix.css" ) ),
			),
			JSON_HEX_TAG | JSON_UNESCAPED_SLASHES
		),
		array(
			'type' => 'application/json',
			'id'   => 'wp-assistant-config',
		)
	);
}
