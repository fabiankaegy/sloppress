<?php
/**
 * Plugin Name: Example: classic widgets on the dashboard
 *
 * It uses what WordPress always had for the dashboard, and knows nothing about the app.
 */

add_action(
	'wp_dashboard_setup',
	static function () {
		wp_add_dashboard_widget(
			'acme_greeting',
			'Acme Greeting',
			static function () {
				printf( '<p>Hello, <strong>%s</strong>.</p>', esc_html( get_user_option( 'acme_greeting' ) ? get_user_option( 'acme_greeting' ) : 'world' ) );
				echo '<p><button type="button" class="button" id="acme-count">Clicked 0 times</button></p>';
				echo '<p><label for="acme-note">Note</label> <input type="text" id="acme-note"></p>';
				echo '<iframe title="Acme" height="40" srcdoc="<input>"></iframe>';
			},
			static function () {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WordPress checks it.
				if ( isset( $_POST['acme_greeting'] ) ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Missing
					update_user_option( get_current_user_id(), 'acme_greeting', sanitize_text_field( wp_unslash( $_POST['acme_greeting'] ) ) );
				}
				printf(
					'<p><label for="acme-name">Name to greet</label> <input type="text" id="acme-name" name="acme_greeting" value="%s"></p>',
					esc_attr( get_user_option( 'acme_greeting' ) ? get_user_option( 'acme_greeting' ) : 'world' )
				);
			}
		);
		wp_add_dashboard_widget(
			'acme_side',
			'Acme Side',
			static function () {
				echo '<p>At the top of the second column.</p>';
			},
			null,
			null,
			'side',
			'high'
		);
		wp_add_dashboard_widget(
			'acme_slow',
			'Acme Slow',
			static function () {
				usleep( 600000 );
				echo '<p id="acme-slow">Here it is.</p>';
			}
		);
		wp_add_dashboard_widget(
			'acme_broken',
			'Acme Broken',
			static function () {
				throw new Error( 'Acme is broken.' );
			},
			null,
			null,
			// The last one, because nothing comes after it on the classic screen.
			'column4',
			'low'
		);
	}
);

add_action(
	'admin_footer-index.php',
	static function () {
		?>
		<script>
			jQuery( function ( $ ) {
				let clicks = 0;
				$( '#acme-count' ).on( 'click', function () {
					$( this ).text( `Clicked ${ ++clicks } times` );
				} );
				$( window ).on( 'resize', () => ( window.acmeResizes = ( window.acmeResizes || 0 ) + 1 ) );
			} );
		</script>
		<?php
	}
);

add_filter(
	'dashboard_glance_items',
	static function ( $items ) {
		$items[] = '<a class="acme-count" href="edit.php">3 Acmes</a>';
		return $items;
	}
);

add_action(
	'rightnow_end',
	static function () {
		echo '<p>At the end of At a Glance.</p>';
	}
);

add_action(
	'activity_box_end',
	static function () {
		echo '<p>At the end of Activity.</p>';
	}
);

add_filter(
	'comment_row_actions',
	static function ( $actions ) {
		$actions['acme_history'] = '<a href="edit-comments.php">History</a>';
		return $actions;
	}
);
