<?php
/**
 * Plugin Name: Example: everything that a plugin can add to the links
 *
 * It uses what WordPress always had for these screens, and knows nothing about the app.
 */

add_filter( 'pre_option_link_manager_enabled', '__return_true' );

// The list.

add_filter( 'manage_link-manager_columns', static fn( $columns ) => $columns + array( 'acme_icon' => 'Icon' ) );
add_action(
	'manage_link_custom_column',
	static function ( $column, $link_id ) {
		if ( 'acme_icon' === $column ) {
			$icon = get_option( "acme_link_icon_$link_id" );
			echo esc_html( $icon ? $icon : 'None' );
		}
	},
	10,
	2
);
add_filter( 'bulk_actions-link-manager', static fn( $actions ) => $actions + array( 'acme_check' => 'Check with Acme' ) );
add_filter(
	'handle_bulk_actions-link-manager',
	static fn( $url, $action, $ids ) => 'acme_check' === $action ? add_query_arg( 'acme_checked', count( $ids ), $url ) : $url,
	10,
	3
);
add_action(
	'admin_notices',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows it.
		$count = (int) ( $_GET['acme_checked'] ?? 0 );
		if ( $count ) {
			echo '<div class="notice notice-success"><p>Acme checked ', $count, ' links.</p></div>';
		}
	}
);

// The form.

add_action(
	'add_meta_boxes_link',
	static function () {
		add_meta_box(
			'acme-icon',
			'Acme Icon',
			static function ( $link ) {
				$icon = get_option( 'acme_link_icon_' . (int) ( $link->link_id ?? 0 ), '' );
				echo '<label for="acme-icon-field">Icon</label> <input type="text" id="acme-icon-field" name="acme_icon" value="', esc_attr( $icon ), '">';
			},
			null,
			'side'
		);
		add_meta_box(
			'acme-preview',
			'Acme Preview',
			static function () {
				?>
				<p>The link is <output id="acme-preview-name"></output>.</p>
				<script>
					jQuery( function ( $ ) {
						const show = () => $( '#acme-preview-name' ).text( $( '#link_name' ).val() || 'new' );
						$( '#link_name' ).on( 'input', show );
						show();
					} );
				</script>
				<?php
			},
			null,
			'normal',
			'high'
		);
	}
);
add_action(
	'submitlink_box',
	static function () {
		echo '<p class="acme-status">Acme has checked it.</p>';
	}
);
foreach ( array( 'add_link', 'edit_link' ) as $hook ) {
	add_action(
		$hook,
		static function ( $link_id ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WordPress has checked it.
			update_option( "acme_link_icon_$link_id", sanitize_text_field( wp_unslash( $_POST['acme_icon'] ?? '' ) ) );
		}
	);
}

// For the test: links to start with.

add_action(
	'wp_ajax_e2e_links',
	static function () {
		require_once ABSPATH . 'wp-admin/includes/bookmark.php';
		foreach ( get_bookmarks( array( 'hide_invisible' => 0 ) ) as $link ) {
			wp_delete_link( $link->link_id );
		}
		foreach ( get_terms(
			array(
				'taxonomy'   => 'link_category',
				'hide_empty' => false,
			)
		) as $term ) {
			wp_delete_term( $term->term_id, 'link_category' );
		}
		$friends = wp_insert_term( 'Friends', 'link_category' )['term_id'];
		$reading = wp_insert_term( 'Reading', 'link_category' )['term_id'];
		$ids     = array();
		foreach ( array(
			'Bus Map'       => $friends,
			'Depot Diaries' => $reading,
			'Timetables'    => $reading,
		) as $name => $category ) {
			$ids[ $name ] = wp_insert_link(
				array(
					'link_name'     => $name,
					'link_url'      => 'https://' . sanitize_title( $name ) . '.example/',
					'link_category' => array( $category ),
					'link_visible'  => 'Y',
				)
			);
		}
		delete_user_meta( get_current_user_id(), 'closedpostboxes_link' );
		wp_send_json( $ids );
	}
);
