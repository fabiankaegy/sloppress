<?php
/**
 * Plugin Name: Meta boxes of exhibits
 *
 * An example of a plugin for the classic screen of a post: boxes with their own nonce, inline
 * scripts, an editor and a file, and output on the hooks of the screen.
 */

add_action(
	'init',
	static function () {
		register_post_type(
			'e2e_exhibit',
			array(
				'labels'       => array(
					'name'          => 'Exhibits',
					'singular_name' => 'Exhibit',
					'add_new_item'  => 'Add Exhibit',
					'edit_item'     => 'Edit Exhibit',
				),
				'public'       => true,
				'show_in_rest' => true,
				'menu_icon'    => 'dashicons-art',
				'supports'     => array( 'title', 'author', 'custom-fields' ),
			)
		);
		register_post_meta(
			'e2e_exhibit',
			'artist',
			array(
				'label'        => 'Artist',
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
			)
		);
	}
);

/**
 * A box with its own nonce, and rows that an inline script adds.
 *
 * @param WP_Post $post The post.
 */
$print_loan_box = static function ( $post ) {
	wp_nonce_field( 'e2e-loan', 'e2e_loan_nonce' );
	$lenders = (array) get_post_meta( $post->ID, '_lenders', true );
	?>
	<div id="lenders">
		<?php foreach ( array_filter( $lenders ) as $lender ) : ?>
			<p><input type="text" class="widefat" name="lenders[]" aria-label="Lender" value="<?php echo esc_attr( $lender ); ?>"></p>
		<?php endforeach; ?>
	</div>
	<button type="button" class="button" id="add-lender">Add lender</button>
	<script>
		// It stops the form, asks the server, and clicks the button again.
		let isChecked = false;
		jQuery( document ).on( 'submit', 'form#post', ( event ) => {
			if ( isChecked || ! jQuery( '#room' ).val() ) {
				return;
			}
			event.preventDefault();
			const button = event.originalEvent.submitter;
			setTimeout( () => {
				isChecked = jQuery( '#room' ).val() < 100;
				jQuery( '#room-problem' ).toggle( ! isChecked );
				jQuery( '#room' ).attr( 'aria-invalid', ! isChecked );
				if ( isChecked ) {
					jQuery( button ).trigger( 'click' );
				}
			}, 50 );
		} );
		document.getElementById( 'add-lender' ).addEventListener( 'click', () => {
			const row = document.createElement( 'p' );
			row.innerHTML = '<input type="text" class="widefat" name="lenders[]" aria-label="Lender">';
			document.getElementById( 'lenders' ).append( row );
			row.firstChild.focus();
		} );
	</script>
	<?php
};

/**
 * A box with the classic editor, and an element that nobody closes.
 *
 * @param WP_Post $post The post.
 */
$print_label_box = static function ( $post ) {
	echo '<div class="label-editor">';
	wp_editor( (string) get_post_meta( $post->ID, '_wall_label', true ), 'wall_label', array( 'textarea_rows' => 5 ) );
};

/**
 * A box next to the settings.
 *
 * @param WP_Post $post The post.
 */
$print_room_box = static function ( $post ) {
	printf(
		'<p><label for="room">Number</label> <input type="number" id="room" name="room" class="small-text" value="%s"></p>
		<p id="room-problem" style="display: none">There are only 99 rooms.</p>
		<p><label for="plan">Floor plan</label> <input type="file" id="plan" name="plan"></p>
		<p id="plan-name">%s</p>',
		esc_attr( get_post_meta( $post->ID, '_room', true ) ?: '' ), // phpcs:ignore Universal.Operators.DisallowShortTernary
		esc_html( get_post_meta( $post->ID, '_plan', true ) )
	);
};

/**
 * A box that does not work.
 *
 * @throws Error Always.
 */
$print_broken_box = static function () {
	echo '<div class="insurance">';
	throw new Error( 'No insurance.' );
};

add_action(
	'add_meta_boxes_e2e_exhibit',
	static function () use ( $print_loan_box, $print_label_box, $print_room_box, $print_broken_box ) {
		add_meta_box( 'exhibit-loan', 'Loan', $print_loan_box );
		add_meta_box( 'exhibit-label', 'Text on the wall', $print_label_box );
		add_meta_box( 'exhibit-broken', 'Insurance', $print_broken_box, null, 'side', 'low' );
		add_meta_box( 'exhibit-room', 'Room', $print_room_box, null, 'side' );
	}
);

add_action(
	'edit_form_after_title',
	static function ( $post ) {
		if ( 'e2e_exhibit' === $post->post_type ) {
			printf( '<p><label>Subtitle <input type="text" name="exhibit_subtitle" value="%s"></label></p>', esc_attr( get_post_meta( $post->ID, '_exhibit_subtitle', true ) ) );
		}
	}
);

add_action(
	'post_submitbox_misc_actions',
	static function ( $post ) {
		if ( 'e2e_exhibit' === $post->post_type ) {
			printf( '<div class="misc-pub-section"><label><input type="checkbox" name="is_on_display" value="1" %s> On display</label></div>', checked( get_post_meta( $post->ID, '_is_on_display', true ), '1', false ) );
		}
	}
);

add_action(
	'save_post_e2e_exhibit',
	static function ( $post_id ) {
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- An example of how plugins do it.
		if ( ! isset( $_POST['e2e_loan_nonce'] ) || ! wp_verify_nonce( $_POST['e2e_loan_nonce'], 'e2e-loan' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( in_array( 'Nobody', $_POST['lenders'] ?? array(), true ) ) {
			wp_die( 'Nobody can not lend anything.' );
		}
		update_post_meta( $post_id, '_lenders', array_map( 'sanitize_text_field', $_POST['lenders'] ?? array() ) );
		update_post_meta( $post_id, '_wall_label', wp_kses_post( $_POST['wall_label'] ) );
		update_post_meta( $post_id, '_room', absint( $_POST['room'] ) );
		update_post_meta( $post_id, '_exhibit_subtitle', sanitize_text_field( $_POST['exhibit_subtitle'] ) );
		update_post_meta( $post_id, '_is_on_display', isset( $_POST['is_on_display'] ) ? '1' : '' );
		if ( ! empty( $_FILES['plan']['name'] ) ) {
			update_post_meta( $post_id, '_plan', sanitize_file_name( $_FILES['plan']['name'] ) );
		}
		// phpcs:enable
	}
);
