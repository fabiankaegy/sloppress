<?php
/**
 * Plugin Name: Wares
 *
 * An example of a plugin whose meta boxes depend on how the classic screen of a post saves: a
 * stock that compares the last value, rows that get their ID on the server, a list that a script
 * makes longer, a required field, values in revisions, a number that a script counts, a default
 * term, and its own box for the excerpt. A test does the same on the classic screen and in the
 * form, and compares the rows in the database, which `/e2e/v1/post-rows/<ID>` returns.
 */

add_action(
	'init',
	static function () {
		register_taxonomy( 'e2e_shelf', 'e2e_ware', array( 'show_in_rest' => true ) );
		register_post_type(
			'e2e_ware',
			array(
				'label'        => 'Wares',
				'public'       => true,
				'show_in_rest' => true,
				'taxonomies'   => array( 'e2e_shelf' ),
				'supports'     => array( 'title', 'editor', 'excerpt', 'comments', 'custom-fields', 'revisions' ),
			)
		);
	}
);
add_filter( 'use_block_editor_for_post_type', static fn( $use_block_editor, $type ) => $use_block_editor && 'e2e_ware' !== $type, 10, 2 );

// phpcs:disable WordPress.Security, WordPress.DB -- An example of how plugins do it, and only for a test.

add_action(
	'add_meta_boxes_e2e_ware',
	static function () {
		remove_meta_box( 'postexcerpt', 'e2e_ware', 'normal' );
		remove_meta_box( 'commentstatusdiv', 'e2e_ware', 'normal' );
		add_meta_box(
			'ware-data',
			'Ware',
			static function ( $post ) {
				$stock = (int) get_post_meta( $post->ID, '_stock', true );
				wp_nonce_field( 'e2e-ware', 'e2e_ware_nonce' );
				?>
				<input type="hidden" id="wares-changed" name="_wares_changed" value="0">
				<input type="hidden" id="ware-score" name="ware_score" value="<?php echo (int) get_post_meta( $post->ID, '_score', true ); ?>">
				<input type="hidden" name="original_stock" value="<?php echo $stock; ?>">
				<p><label>Code <input name="ware_code" value="<?php echo esc_attr( get_post_meta( $post->ID, '_code', true ) ); ?>"></label> <span id="ware-problem" hidden>A ware needs a code.</span></p>
				<p><label>Stock <input name="ware_stock" value="<?php echo $stock; ?>"></label></p>
				<p>In the shop: <span id="ware-in-shop"><?php echo $stock; ?></span></p>
				<p><label><input type="checkbox" name="comment_status" value="open" <?php checked( $post->comment_status, 'open' ); ?>> Reviews</label></p>
				<p><label>Summary <textarea name="excerpt"><?php echo esc_textarea( $post->post_excerpt ); ?></textarea></label></p>
				<div id="ware-colors">
					<?php foreach ( (array) get_post_meta( $post->ID, '_colors', true ) as $color ) : ?>
						<?php if ( $color ) : ?>
							<p><input name="ware_colors[]" aria-label="Color" value="<?php echo esc_attr( $color ); ?>"></p>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
				<button type="button" class="button" id="add-color">Add color</button>
				<div id="ware-parts">
					<?php foreach ( get_post_meta( $post->ID, '_part' ) as $part ) : ?>
						<p><input name="ware_parts[<?php echo esc_attr( $part['id'] ); ?>]" aria-label="Part" value="<?php echo esc_attr( $part['name'] ); ?>"></p>
					<?php endforeach; ?>
				</div>
				<button type="button" class="button" id="add-part">Add part</button>
				<?php
			}
		);
	}
);

add_action(
	'admin_footer',
	static function () {
		if ( 'e2e_ware' !== get_current_screen()->id ) {
			return;
		}
		?>
		<script>
			jQuery( ( $ ) => {
				const add = ( list, name, label ) => $( '<p>' ).append( $( '<input>', { name, 'aria-label': label } ) ).appendTo( list ).find( 'input' ).trigger( 'focus' );
				let count = 0;
				$( '#add-color' ).on( 'click', () => add( '#ware-colors', 'ware_colors[]', 'Color' ) );
				$( '#add-part' ).on( 'click', () => add( '#ware-parts', `ware_parts[new-${ ++count }]`, 'Part' ) );
				$( document ).on( 'change', '#ware-data :input', () => $( '#wares-changed' ).val( 1 ) );
				// The server does not store a negative one.
				$( '#ware-score' ).val( -5 );
				$( document ).on( 'submit', 'form#post', ( event ) => {
					const isMissing = ! $( '[name=ware_code]' ).val();
					$( '#ware-problem' ).prop( 'hidden', ! isMissing );
					if ( isMissing ) {
						event.preventDefault();
						// The script of the classic screen has disabled it.
						$( '#publish' ).removeClass( 'disabled' );
					}
				} );
			} );
		</script>
		<?php
	}
);

add_action(
	'save_post_e2e_ware',
	static function ( $id ) {
		if ( ! wp_verify_nonce( $_POST['e2e_ware_nonce'] ?? '', 'e2e-ware' ) || wp_is_post_revision( $id ) ) {
			return;
		}
		update_post_meta( $id, '_code', $_POST['ware_code'] );
		update_post_meta( $id, '_score', max( 0, (int) $_POST['ware_score'] ) );
		update_post_meta( $id, '_colors', array_filter( $_POST['ware_colors'] ?? array() ) );
		if ( (int) get_post_meta( $id, '_stock', true ) === (int) $_POST['original_stock'] ) {
			update_post_meta( $id, '_stock', (int) $_POST['ware_stock'] );
		} else {
			update_option( 'e2e_ware_problem', 'The stock has changed since you opened this ware.' );
		}
		delete_post_meta( $id, '_part' );
		foreach ( array_filter( $_POST['ware_parts'] ?? array() ) as $key => $name ) {
			if ( str_starts_with( $key, 'new-' ) ) {
				$key = (int) get_post_meta( $id, '_last_part', true ) + 1;
				update_post_meta( $id, '_last_part', $key );
			}
			add_post_meta(
				$id,
				'_part',
				array(
					'id'   => (int) $key,
					'name' => $name,
				)
			);
		}
	}
);

add_action(
	'admin_notices',
	static function () {
		$problem = get_option( 'e2e_ware_problem' );
		if ( $problem ) {
			delete_option( 'e2e_ware_problem' );
			wp_admin_notice( $problem, array( 'type' => 'error' ) );
		}
	}
);

// The code is in revisions, which the plugin does itself.
add_filter(
	'wp_save_post_revision_post_has_changed',
	static function ( $has_changed, $last_revision, $post ) {
		if ( 'e2e_ware' !== $post->post_type ) {
			return $has_changed;
		}
		if ( isset( $_GET['meta-box-loader'] ) ) {
			// The block editor has made the revision before it sends the boxes.
			update_metadata( 'post', $last_revision->ID, '_code', wp_slash( get_post_meta( $post->ID, '_code', true ) ) );
			return $has_changed;
		}
		return $has_changed || ! empty( $_POST['_wares_changed'] );
	},
	10,
	3
);
add_action(
	'_wp_put_post_revision',
	static function ( $revision_id, $post_id ) {
		if ( 'e2e_ware' === get_post_type( $post_id ) && isset( $_POST['ware_code'] ) ) {
			update_metadata( 'post', $revision_id, '_code', wp_slash( get_post_meta( $post_id, '_code', true ) ) );
		}
	},
	10,
	2
);

// A default category.
add_action(
	'set_object_terms',
	static function ( $id, $terms, $tt_ids, $taxonomy, $append ) {
		if ( 'e2e_shelf' === $taxonomy && ! $tt_ids && ! $append ) {
			wp_set_object_terms( $id, 'Unsorted', $taxonomy, true );
		}
	},
	10,
	5
);

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'e2e/v1',
			'/post-rows/(?P<id>\d+)',
			array(
				'permission_callback' => static fn() => current_user_can( 'manage_options' ),
				'callback'            => static function ( $request ) {
					global $wpdb;
					$get_rows = static function ( $id ) use ( $wpdb ) {
						return array(
							// WordPress does not count line breaks as a change either.
							'post' => str_replace( "\r\n", "\n", $wpdb->get_row( $wpdb->prepare( "SELECT post_title, post_content, post_excerpt, post_status, comment_status, ping_status, post_password, post_parent = 0 AS is_top, menu_order, post_type FROM $wpdb->posts WHERE ID = %d", $id ), ARRAY_A ) ),
							// These have the time, or the user, or go away when cron has run.
							'meta' => $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM $wpdb->postmeta WHERE post_id = %d AND meta_key NOT IN ( '_edit_lock', '_edit_last', '_encloseme', '_pingme' ) ORDER BY meta_key, meta_value", $id ) ),
						);
					};
					$rows              = $get_rows( $request['id'] );
					$rows['terms']     = wp_list_pluck( wp_get_object_terms( $request['id'], get_post_taxonomies( $request['id'] ) ), 'name' );
					$rows['is_sticky'] = is_sticky( $request['id'] );
					$rows['revisions'] = array_map( $get_rows, $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type = 'revision' AND post_parent = %d AND post_name NOT LIKE '%%autosave%%' ORDER BY ID", $request['id'] ) ) );
					return $rows;
				},
			)
		);
	}
);
