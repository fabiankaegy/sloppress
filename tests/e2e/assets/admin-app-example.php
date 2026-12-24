<?php
/**
 * Plugin Name: The example of the guide for new screens of the admin app
 *
 * See gutenberg/routes/admin-screen/README.md.
 */

add_action(
	'admin_menu',
	static function () {
		wp_register_admin_app_page(
			'admin-app-example',
			array(
				'parent'     => 'tools.php',
				'title'      => 'Notes',
				'capability' => 'manage_options',
				'data'       => static function () {
					return array(
						'notes' => example_get_notes(),
						'nonce' => wp_create_nonce( 'example-notes' ),
					);
				},
			)
		);
	}
);

function example_get_notes() {
	return get_option(
		'example_notes',
		array(
			array(
				'id'   => 'locked',
				'text' => 'Locked',
			),
		)
	);
}

/**
 * Being on the screen proves nothing: anyone can send the request for a server function.
 *
 * @param string $nonce The nonce of the screen.
 */
function example_check_request( $nonce ) {
	if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, 'example-notes' ) ) {
		throw new RuntimeException( 'The user is not allowed to change the notes.' );
	}
}

function example_add_note( $nonce, $text ) {
	example_check_request( $nonce );
	$note = array(
		'id'   => wp_generate_uuid4(),
		'text' => sanitize_text_field( $text ),
	);
	update_option( 'example_notes', array_merge( example_get_notes(), array( $note ) ) );
}

function example_remove_note( $nonce, $id ) {
	example_check_request( $nonce );
	$note = current( wp_list_filter( example_get_notes(), array( 'id' => $id ) ) );
	if ( ! $note || 'locked' === $id ) {
		throw new RuntimeException( 'The note can not be removed.' );
	}
	update_option( 'example_notes', array_values( wp_list_filter( example_get_notes(), array( 'id' => $id ), 'NOT' ) ) );
}
