<?php
/**
 * Plugin Name: Tickets
 *
 * An example of a plugin that adds to what WordPress has on the classic screen of a post: its own
 * messages, a setting in the box for the featured image, and one in the box for the attributes.
 */

add_action(
	'init',
	static function () {
		register_post_type(
			'e2e_ticket',
			array(
				'labels'       => array(
					'name'          => 'Tickets',
					'singular_name' => 'Ticket',
					'edit_item'     => 'Edit ticket',
					'add_new_item'  => 'Add ticket',
				),
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor', 'thumbnail', 'comments', 'trackbacks', 'custom-fields', 'revisions', 'page-attributes' ),
			)
		);
		register_post_meta(
			'e2e_ticket',
			'seat',
			array(
				'label'        => 'Seat',
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
			)
		);
	}
);
add_filter( 'use_block_editor_for_post_type', static fn( $use_block_editor, $type ) => $use_block_editor && 'e2e_ticket' !== $type, 10, 2 );

add_filter(
	'post_updated_messages',
	static function ( $messages ) {
		$link                   = sprintf( ' <a href="%s">Open the ticket</a>', esc_url( get_permalink() ) );
		$messages['e2e_ticket'] = array(
			1  => 'The ticket is up to date.' . $link,
			6  => 'The ticket is on sale.' . $link,
			10 => 'The ticket waits for you.',
		);
		return $messages;
	}
);

// The editor looks like a box on the classic screen, with space around it.
add_action(
	'admin_head',
	static function () {
		echo '<style>
			.wp-admin.wp-core-ui #postdivrich.postarea { margin: 20px 4px 0; }
			#postdivrich.postarea .wp-editor-wrap { margin: 6px 12px 0; }
			#postdivrich.postarea #post-status-info { margin: 0 12px 12px; width: calc(100% - 24px); }
		</style>';
	}
);

// phpcs:disable WordPress.Security -- WordPress checks the nonce before it saves the post.

add_filter(
	'admin_post_thumbnail_html',
	static function ( $html, $id ) {
		return 'e2e_ticket' === get_post_type( $id )
			? $html . '<p><label><input type="checkbox" name="ticket_small" value="1" ' . checked( get_post_meta( $id, '_small', true ), '1', false ) . '> Small image</label></p>'
			: $html;
	},
	10,
	2
);
add_action(
	'page_attributes_misc_attributes',
	static function ( $post ) {
		if ( 'e2e_ticket' === $post->post_type ) {
			echo '<p><label>Row <input type="text" name="ticket_row" value="' . esc_attr( get_post_meta( $post->ID, '_row', true ) ) . '"></label></p>';
		}
	}
);
add_action(
	'save_post_e2e_ticket',
	static function ( $id ) {
		if ( isset( $_POST['ticket_row'] ) ) {
			update_post_meta( $id, '_row', $_POST['ticket_row'] );
			update_post_meta( $id, '_small', $_POST['ticket_small'] ?? '' );
			// It is not protected, so it is a custom field for WordPress.
			update_post_meta( $id, 'ticket_number', 'T-' . $id );
		}
	}
);
