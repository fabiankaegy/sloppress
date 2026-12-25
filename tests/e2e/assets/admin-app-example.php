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

add_action(
	'admin_init',
	static function () {
		// Being on the screen proves nothing: anyone can send the request.
		$can_change = static fn() => current_user_can( 'manage_options' );
		wp_register_admin_app_function(
			'example/add-note',
			array(
				'callback'            => 'example_add_note',
				'permission_callback' => $can_change,
			)
		);
		wp_register_admin_app_function(
			'example/remove-note',
			array(
				'callback'            => 'example_remove_note',
				'permission_callback' => $can_change,
			)
		);
	}
);

function example_add_note( $text ) {
	$note = array(
		'id'   => wp_generate_uuid4(),
		'text' => sanitize_text_field( $text ),
	);
	update_option( 'example_notes', array_merge( example_get_notes(), array( $note ) ) );
}

function example_remove_note( $id ) {
	$note = current( wp_list_filter( example_get_notes(), array( 'id' => $id ) ) );
	if ( ! $note || 'locked' === $id ) {
		return new WP_Error( 'locked', 'The note can not be removed.' );
	}
	update_option( 'example_notes', array_values( wp_list_filter( example_get_notes(), array( 'id' => $id ), 'NOT' ) ) );
}
