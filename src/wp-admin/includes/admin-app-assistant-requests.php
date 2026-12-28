<?php
/**
 * Admin app: the page with everything that somebody has asked the assistant.
 *
 * It is the large size of the panel, see `assistant.php`. It also works when no AI is connected anymore, because people
 * can still read, download and delete their own words then. It is in no menu: the panel and the command palette lead to it.
 *
 * The component is in `gutenberg/routes/admin-screen/assistant-requests/`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Adds the page, and the command that opens it.
 */
function wp_admin_app_add_assistant_requests_page() {
	wp_register_admin_app_page(
		'assistant',
		array(
			'parent'     => 'admin.php',
			'title'      => __( 'Requests' ),
			'capability' => 'read',
			'script'     => 'wp-admin-app-assistant-requests',
			'data'       => 'wp_admin_app_get_assistant_requests_screen',
		)
	);
	wp_register_command(
		'core/assistant-requests',
		array(
			'label'      => __( 'Requests to the assistant' ),
			'url'        => admin_url( 'admin.php?page=assistant' ),
			'capability' => 'read',
			'keywords'   => array( __( 'AI' ), __( 'conversations' ), __( 'chat' ), __( 'history' ) ),
		)
	);
}
add_action( 'admin_menu', 'wp_admin_app_add_assistant_requests_page' );

/**
 * Returns the data of the page. Only the person who is logged in gets their own requests.
 *
 * @return array {
 *     The data.
 *
 *     @type array[] $requests The newest requests. See WP_Conversation::get_list().
 *     @type bool    $canAsk   Whether an AI is connected, and the user can use it.
 * }
 */
function wp_admin_app_get_assistant_requests_screen() {
	return array(
		// More than anybody reads, and still one query.
		'requests' => WP_Conversation::get_list( 1000 ),
		'canAsk'   => wp_can_ask_assistant(),
	);
}
