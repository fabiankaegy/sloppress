<?php
/**
 * Plugin Name: Example: sorts the terms of a taxonomy by dragging
 *
 * It does what plugins for this have always done, and knows nothing about the app: jQuery UI
 * Sortable on the rows of the classic table, and a request with the new order.
 */

add_action(
	'init',
	static function () {
		register_taxonomy(
			'acme_shelf',
			'post',
			array(
				'labels'       => array(
					'name'         => 'Shelves',
					'add_new_item' => 'Add Shelf',
				),
				'hierarchical' => true,
				'show_ui'      => true,
			)
		);
		// The script has to be a file.
		file_put_contents(
			WP_CONTENT_DIR . '/uploads/e2e-sorted-terms.js',
			<<<'JS'
			jQuery( function ( $ ) {
				$( 'table.tags #the-list' ).sortable( {
					items: 'tr',
					axis: 'y',
					update: function ( event, ui ) {
						$.post( window.ajaxurl, {
							action: 'acme_sort',
							nonce: window.acmeSort.nonce,
							moved: ui.item.attr( 'id' ),
							order: $( '#the-list' ).sortable( 'serialize' ),
						} );
					},
				} );
			} );
			JS
		);
	}
);

add_action(
	'admin_enqueue_scripts',
	static function () {
		if ( 'edit-acme_shelf' === get_current_screen()->id && ! isset( $_GET['orderby'] ) ) {
			wp_enqueue_script( 'acme-sort', content_url( 'uploads/e2e-sorted-terms.js' ), array( 'jquery-ui-sortable' ), '1', true );
			wp_localize_script( 'acme-sort', 'acmeSort', array( 'nonce' => wp_create_nonce( 'acme-sort' ) ) );
		}
	}
);

add_action(
	'wp_ajax_acme_sort',
	static function () {
		check_ajax_referer( 'acme-sort', 'nonce' );
		parse_str( wp_unslash( $_POST['order'] ), $order );
		foreach ( $order['tag'] as $place => $id ) {
			update_term_meta( (int) $id, 'acme_place', $place );
		}
		wp_send_json_success();
	}
);

add_filter(
	'get_terms',
	static function ( $terms, $taxonomies, $args ) {
		if ( array( 'acme_shelf' ) === $taxonomies && 'all' === $args['fields'] && empty( $args['orderby_set'] ) && 'name' === $args['orderby'] ) {
			usort( $terms, static fn( $a, $b ) => (int) get_term_meta( $a->term_id, 'acme_place', true ) <=> (int) get_term_meta( $b->term_id, 'acme_place', true ) );
		}
		return $terms;
	},
	10,
	3
);

// For the test: five shelves in their first order.
add_action(
	'wp_ajax_e2e_shelves',
	static function () {
		foreach ( get_terms( array( 'taxonomy' => 'acme_shelf', 'hide_empty' => false, 'fields' => 'ids' ) ) as $id ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			wp_delete_term( $id, 'acme_shelf' );
		}
		$ids = array();
		foreach ( array( 'Tea' => '', 'Green' => 'Tea', 'Black' => 'Tea', 'Teaware' => '', 'Other' => '' ) as $name => $parent ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$ids[ $name ] = wp_insert_term( "Shelf $name", 'acme_shelf', array( 'parent' => $ids[ $parent ] ?? 0 ) )['term_id'];
			update_term_meta( $ids[ $name ], 'acme_place', count( $ids ) );
		}
		wp_send_json( $ids );
	}
);
