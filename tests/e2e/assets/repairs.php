<?php
/**
 * Plugin Name: Repairs
 *
 * An example of a plugin that saves its posts with its own buttons. For repairs, it removes the box with the
 * publish button, and has a box with its own statuses. For estimates, it replaces that box.
 */

add_action(
	'init',
	static function () {
		foreach ( array(
			'e2e-waiting' => 'Waiting',
			'e2e-ready'   => 'Ready',
		) as $status => $label ) {
			register_post_status(
				$status,
				array(
					'label'                     => $label,
					'public'                    => false,
					'show_in_admin_all_list'    => true,
					'show_in_admin_status_list' => true,
				)
			);
		}
		register_post_type(
			'e2e_repair',
			array(
				'labels'   => array(
					'name'          => 'Repairs',
					'singular_name' => 'Repair',
					'add_new_item'  => 'Add repair',
					'edit_item'     => 'Edit repair',
					'item_updated'  => 'Repair saved.',
				),
				'show_ui'  => true,
				'supports' => array( 'title', 'custom-fields' ),
			)
		);
		register_post_meta(
			'e2e_repair',
			'item',
			array(
				'label'        => 'Item',
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
			)
		);
		register_post_type(
			'e2e_estimate',
			array(
				'labels'       => array(
					'name'           => 'Estimates',
					'singular_name'  => 'Estimate',
					'add_new_item'   => 'Add estimate',
					'edit_item'      => 'Edit estimate',
					'item_published' => 'Estimate sent.',
				),
				'public'       => true,
				'rewrite'      => false,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor' ),
			)
		);
	}
);
add_filter( 'use_block_editor_for_post_type', static fn( $use_block_editor, $type ) => $use_block_editor && 'e2e_estimate' !== $type, 10, 2 );

// phpcs:disable WordPress.Security -- WordPress checks the nonce before it saves the post.

add_action(
	'add_meta_boxes_e2e_repair',
	static function () {
		remove_meta_box( 'submitdiv', 'e2e_repair', 'side' );
		add_meta_box(
			'repair-actions',
			'Repair',
			static function ( $post ) {
				$is_new = 'auto-draft' === $post->post_status;
				?>
				<p><label>Progress <select name="post_status">
					<option value="e2e-waiting" <?php selected( $post->post_status, 'e2e-waiting' ); ?>>Waiting</option>
					<option value="e2e-ready" <?php selected( $post->post_status, 'e2e-ready' ); ?>>Ready</option>
				</select></label></p>
				<p><label>Parts <input type="text" name="repair_parts" value="<?php echo esc_attr( get_post_meta( $post->ID, '_parts', true ) ); ?>"></label></p>
				<p><button class="button" name="repair_call" value="1">Save and call</button>
				<button type="submit" class="button button-primary" name="save" value="1"><?php echo $is_new ? 'Create' : 'Update'; ?></button></p>
				<p>Calls: <span id="repair-calls"><?php echo (int) get_post_meta( $post->ID, '_calls', true ); ?></span></p>
				<?php
			},
			null,
			'side',
			'high'
		);
	}
);
add_action(
	'save_post_e2e_repair',
	static function ( $id ) {
		if ( ! isset( $_POST['repair_parts'] ) ) {
			return;
		}
		update_post_meta( $id, '_parts', $_POST['repair_parts'] );
		if ( isset( $_POST['repair_call'] ) ) {
			update_post_meta( $id, '_calls', 1 + (int) get_post_meta( $id, '_calls', true ) );
		}
	}
);

add_action(
	'add_meta_boxes_e2e_estimate',
	static function () {
		remove_meta_box( 'submitdiv', 'e2e_estimate', 'side' );
		add_meta_box(
			'submitdiv',
			'Send',
			static function ( $post ) {
				$is_sent = 'publish' === $post->post_status;
				?>
				<div class="submitbox" id="submitpost">
					<div id="misc-publishing-actions">
						<div class="misc-pub-section">Status: <strong id="estimate-status"><?php echo $is_sent ? 'Sent' : 'Not sent'; ?></strong></div>
					</div>
					<div id="major-publishing-actions">
						<div id="delete-action"><a class="submitdelete deletion" href="<?php echo esc_url( get_delete_post_link( $post ) ); ?>">Withdraw</a></div>
						<div id="publishing-action">
							<span class="spinner"></span>
							<input type="hidden" name="wp-preview" id="wp-preview" value="">
							<a class="preview button" href="<?php echo esc_url( get_preview_post_link( $post ) ); ?>" target="wp-preview-<?php echo (int) $post->ID; ?>" id="post-preview">Look at it</a>
							<?php if ( ! $is_sent ) : ?>
								<input type="submit" name="save" id="save-post" value="Keep" class="button">
							<?php endif; ?>
							<input type="submit" name="<?php echo $is_sent ? 'save' : 'publish'; ?>" id="publish" value="<?php echo $is_sent ? 'Update' : 'Send'; ?>" class="button button-primary">
						</div>
						<div class="clear"></div>
					</div>
				</div>
				<?php
			},
			null,
			'side',
			'high'
		);
	}
);
