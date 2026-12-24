<?php
/**
 * Plugin Name: Example: extend the screens of media files
 *
 * It uses the hooks of the classic screens.
 */

add_filter(
	'attachment_fields_to_edit',
	static function ( $fields, $post ) {
		$fields['photographer'] = array(
			'label' => 'Photographer',
			'value' => get_post_meta( $post->ID, 'photographer', true ),
		);
		return $fields;
	},
	10,
	2
);

add_filter(
	'attachment_fields_to_save',
	static function ( $post, $data ) {
		if ( isset( $data['photographer'] ) ) {
			update_post_meta( $post['ID'], 'photographer', sanitize_text_field( $data['photographer'] ) );
		}
		return $post;
	},
	10,
	2
);

add_action(
	'add_meta_boxes_attachment',
	static function () {
		add_meta_box(
			'acme-rights',
			'Usage rights',
			static function ( $post ) {
				wp_nonce_field( 'acme-rights', 'acme_rights_nonce' );
				printf(
					'<label>License <input type="text" name="acme_license" value="%s"></label>',
					esc_attr( get_post_meta( $post->ID, 'acme_license', true ) )
				);
			},
			null,
			'side'
		);
	}
);

add_action(
	'edit_attachment',
	static function ( $post_id ) {
		if (
			isset( $_POST['acme_license'], $_POST['acme_rights_nonce'] ) &&
			wp_verify_nonce( $_POST['acme_rights_nonce'], 'acme-rights' )
		) {
			update_post_meta( $post_id, 'acme_license', sanitize_text_field( wp_unslash( $_POST['acme_license'] ) ) );
		}
	}
);
