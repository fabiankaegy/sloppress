<?php
/**
 * Admin app: the page about one request, such as what somebody asked an agent for.
 *
 * It is in no menu. The link comes from a notification, the command palette, or a revision in the editor, and works for
 * good. What it shows is in `wp-includes/runs/class-wp-run-record.php`, and the component is in
 * `gutenberg/routes/admin-screen/request/`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Adds the page.
 */
function wp_admin_app_add_request_page() {
	wp_register_admin_app_page(
		'request',
		array(
			'parent'     => 'admin.php',
			'title'      => __( 'Request' ),
			'capability' => 'read',
			'script'     => 'wp-admin-app-request',
			'data'       => 'wp_admin_app_get_request_screen',
		)
	);
}
add_action( 'admin_menu', 'wp_admin_app_add_request_page' );

/**
 * Registers what the page can ask for and change. A request checks itself who can see and undo it.
 */
function wp_admin_app_register_request_functions() {
	wp_register_admin_app_function(
		'request/get',
		array(
			'callback'            => 'wp_admin_app_get_request',
			'permission_callback' => static fn() => current_user_can( 'read' ),
			'is_readonly'         => true,
		)
	);
	wp_register_admin_app_function(
		'request/undo',
		array(
			'callback'            => 'wp_admin_app_undo_request',
			'permission_callback' => static fn() => current_user_can( 'read' ),
		)
	);
}
add_action( 'admin_init', 'wp_admin_app_register_request_functions' );

/**
 * Returns the data of the page.
 *
 * @return array The data, with the `request`, or null when there is none for this user.
 */
function wp_admin_app_get_request_screen() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks what is shown.
	$id = isset( $_GET['id'] ) && is_string( $_GET['id'] ) ? wp_unslash( $_GET['id'] ) : '';
	return array( 'request' => wp_admin_app_get_request( $id ) );
}

/**
 * Returns a request for the page, with its dates as texts.
 *
 * @param mixed $id ID of the request.
 * @return array|null The request. See wp_get_request().
 */
function wp_admin_app_get_request( $id ) {
	$request = is_string( $id ) ? wp_get_request( $id ) : null;
	if ( ! $request ) {
		return null;
	}

	$format = static fn( $time ) => $time ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) : '';
	foreach ( $request['decisions'] as $index => $decision ) {
		$request['decisions'][ $index ]['time'] = $format( $decision['time'] );
	}
	$request['created'] = $format( $request['created'] );
	$request['ended']   = $format( $request['ended'] );
	// Without any, this must not be a list in JSON.
	$request['questions'] = (object) $request['questions'];
	return $request;
}

/**
 * Takes back everything that a request of the current user changed.
 *
 * @param mixed $id ID of the request.
 * @return array|WP_Error What did not go back: `others`, each with a `title` and a `reason`, and whether it `is_done`.
 */
function wp_admin_app_undo_request( $id ) {
	$request = is_string( $id ) ? wp_get_request( $id ) : null;
	if ( empty( $request['undo']['can_undo'] ) ) {
		return new WP_Error( 'request_no_undo', __( 'There is nothing to take back anymore.' ) );
	}
	$run    = wp_get_run( $id );
	$result = $run ? wp_undo_change( $run->get_change_id() ) : new WP_Error( 'request_no_undo', __( 'There is nothing to take back anymore.' ) );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	return array(
		'is_done' => $result['is_done'],
		'others'  => array_map(
			static fn( $item ) => array(
				'title'  => $item['title'],
				'reason' => $item['reason'],
			),
			$result['others']
		),
	);
}
