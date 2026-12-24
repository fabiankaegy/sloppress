<?php
/**
 * Plugin Name: Example: a list of posts with a table of its own
 *
 * The post type is not in the REST API, and the table has a name and a price instead of a
 * title. Quick edit has the price, too. It knows nothing about the app.
 */

add_action(
	'init',
	static function () {
		register_post_type(
			'acme_tea',
			array(
				'labels'   => array(
					'name'          => 'Teas',
					'singular_name' => 'Tea',
					'search_items'  => 'Search teas',
				),
				'show_ui'  => true,
				'supports' => array( 'title' ),
			)
		);
	}
);

add_filter(
	'manage_acme_tea_posts_columns',
	static function () {
		return array(
			'cb'    => '<input type="checkbox">',
			'name'  => 'Name',
			'price' => 'Price',
		);
	}
);

add_filter(
	'list_table_primary_column',
	static function ( $column, $screen ) {
		return 'edit-acme_tea' === $screen ? 'name' : $column;
	},
	10,
	2
);

add_action(
	'manage_acme_tea_posts_custom_column',
	static function ( $column, $id ) {
		if ( 'name' === $column ) {
			printf( '<strong><a class="row-title" href="%s">%s</a>', esc_url( get_edit_post_link( $id ) ), esc_html( get_the_title( $id ) ) );
			_post_states( get_post( $id ) );
			echo '</strong>';
			get_inline_data( get_post( $id ) );
		} else {
			printf( '<span class="acme-price" data-price="%1$s">%1$s €</span>', esc_attr( get_post_meta( $id, 'price', true ) ) );
		}
	},
	10,
	2
);

add_action(
	'quick_edit_custom_box',
	static function ( $column, $post_type ) {
		if ( 'acme_tea' === $post_type && 'price' === $column ) {
			echo '<fieldset class="inline-edit-col-left"><div class="inline-edit-col"><label><span class="title">Price</span>',
				'<span class="input-text-wrap"><input type="text" name="acme_price"></span></label></div></fieldset>';
		}
	},
	10,
	2
);

// What most plugins do to fill their field.
add_action(
	'admin_enqueue_scripts',
	static function () {
		$script = <<<'JS'
		{
			const { edit } = window.inlineEditPost;
			window.inlineEditPost.edit = function ( id ) {
				edit.apply( this, arguments );
				const row = jQuery( '#post-' + ( typeof id === 'object' ? this.getId( id ) : id ) );
				jQuery( '.inline-editor [name="acme_price"]' ).val( row.find( '.acme-price' ).data( 'price' ) );
			};
		}
		JS;
		wp_add_inline_script( 'inline-edit-post', $script );
	}
);

add_action(
	'save_post_acme_tea',
	static function ( $id ) {
		if ( isset( $_POST['acme_price'] ) && check_ajax_referer( 'inlineeditnonce', '_inline_edit', false ) ) {
			update_post_meta( $id, 'price', sanitize_text_field( wp_unslash( $_POST['acme_price'] ) ) );
		}
	}
);

add_action(
	'admin_init',
	static function () {
		foreach ( array( 'Oolong' => 'publish', 'Sencha' => 'draft', 'Assam' => 'publish' ) as $name => $status ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$id = post_exists( $name, '', '', 'acme_tea' );
			// Each test starts at the dashboard. One that failed can leave a post in the Trash.
			if ( $id && ! ( 'trash' === get_post_status( $id ) && 'index.php' === $GLOBALS['pagenow'] ) ) {
				continue;
			}
			if ( $id ) {
				wp_delete_post( $id, true );
			}
			wp_insert_post(
				array(
					'post_type'   => 'acme_tea',
					'post_title'  => $name,
					'post_status' => $status,
					'meta_input'  => array( 'price' => '12' ),
				)
			);
		}
	}
);
