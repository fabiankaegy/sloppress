<?php
/**
 * Plugin Name: Worst case
 * Description: What large plugins add to the admin, with the longest texts that are real. `seed.php` installs it.
 *
 * Only for test sites.
 */

const WORST_CASE_WORD  = 'Datenschutz-Folgenabschätzungsverordnung';
const WORST_CASE_EMAIL = 'bartholomew.fitzgerald+rechnungen@northwind-industries-holdings.example.com';
const WORST_CASE_URL   = 'https://example.com/workspaces/acme/projects/q3-launch/docs/9f8e7d6c5b4a?tab=comments&filter=unresolved&sort=recently-updated';

/** The post types: one with long labels and many columns, and ones with 0, 1 and 5,000 items. */
add_action(
	'init',
	static function () {
		$type = static function ( $name, $plural, $singular, $args = array() ) {
			register_post_type(
				$name,
				$args + array(
					'labels'       => array(
						'name'               => $plural,
						'singular_name'      => $singular,
						'add_new'            => "Neue $singular hinzufügen",
						'add_new_item'       => "Neue $singular hinzufügen",
						'edit_item'          => "$singular bearbeiten",
						'all_items'          => "Alle $plural",
						'search_items'       => "$plural durchsuchen",
						'not_found'          => "Es wurden keine $plural gefunden.",
						'not_found_in_trash' => "Es wurden keine $plural im Papierkorb gefunden.",
					),
					'public'       => true,
					'show_in_rest' => true,
					'supports'     => array( 'title', 'editor', 'author', 'thumbnail', 'excerpt', 'comments', 'revisions', 'custom-fields', 'page-attributes' ),
				)
			);
		};
		$type( 'worst_long', 'Datenschutz-Folgenabschätzungen', 'Datenschutz-Folgenabschätzung', array( 'hierarchical' => true ) );
		$type( 'worst_empty', 'Aufsichtsbehörden', 'Aufsichtsbehörde' );
		$type( 'worst_one', 'Auftragsverarbeitungsverträge', 'Auftragsverarbeitungsvertrag' );
		$type( 'worst_many', 'Tickets', 'Ticket' );
		$type( 'worst_form', 'Verarbeitungstätigkeiten', 'Verarbeitungstätigkeit', array( 'supports' => array( 'title', 'thumbnail', 'custom-fields' ) ) );

		register_taxonomy(
			'worst_topic',
			array( 'worst_long', 'worst_many' ),
			array(
				'labels'            => array(
					'name'          => 'Veröffentlichungszuständigkeiten',
					'singular_name' => 'Veröffentlichungszuständigkeit',
				),
				'hierarchical'      => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
			)
		);
		register_post_status(
			'worst_legal',
			array(
				'label'       => 'Wartet auf Freigabe durch die Rechtsabteilung',
				/* translators: %s: Number of posts. */
				'label_count' => _n_noop( 'Wartet auf Freigabe durch die Rechtsabteilung <span class="count">(%s)</span>', 'Warten auf Freigabe durch die Rechtsabteilung <span class="count">(%s)</span>', 'default' ),
				'protected'   => true,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				'post_types'  => array( 'post', 'worst_long' ),
			)
		);
		foreach ( array(
			'worst_owner'  => array( 'label' => 'Verantwortliche Stelle im Sinne der Datenschutz-Grundverordnung' ),
			'worst_email'  => array( 'label' => 'E-Mail-Adresse der oder des Datenschutzbeauftragten', 'show_in_rest' => array( 'schema' => array( 'format' => 'email' ) ) ),
			'worst_amount' => array( 'label' => 'Bußgeldrahmen', 'type' => 'number' ),
			'worst_state'  => array(
				'label'        => 'Bearbeitungsstand',
				'show_in_rest' => array( 'schema' => array( 'enum' => array( 'neu', 'Wartet auf Rückmeldung der Aufsichtsbehörde', 'abgeschlossen' ) ) ),
			),
			'worst_done'   => array( 'label' => 'Die Betroffenen wurden über die Verarbeitung ihrer personenbezogenen Daten informiert', 'type' => 'boolean' ),
		) as $key => $args ) {
			register_post_meta( 'worst_form', $key, $args + array( 'type' => 'string', 'single' => true, 'show_in_rest' => true, 'description' => 'Angaben nach Artikel 30 Absatz 1 der Verordnung (EU) 2016/679. Mehr dazu unter ' . WORST_CASE_URL ) );
		}
	}
);

/** Columns: 25 on the type with long labels, and a few long values on posts, pages, media, users and terms. */
function worst_case_cell( $index, $id = 0 ) {
	$values = array(
		esc_html( WORST_CASE_EMAIL ),
		'<a href="#">' . esc_html( WORST_CASE_URL ) . '</a>',
		'—',
		'128,403',
		'<span aria-hidden="true" style="display:inline-block;width:12px;height:12px;border-radius:50%;background:#dc3232"></span><span class="screen-reader-text">Needs improvement</span>',
		esc_html( WORST_CASE_WORD ),
		'',
		'<select><option>Wartet auf Rückmeldung der Aufsichtsbehörde</option></select>',
		'9f8e7d6c-5b4a-4c3d-8e2f-1a0b9c8d7e6f',
		'<ul><li>One</li><li>Two</li><li>Three</li><li>Four</li><li>Five</li></ul>',
	);
	return $values[ ( $index + (int) $id ) % count( $values ) ];
}
add_action(
	'admin_init',
	static function () {
		$lists = array(
			'worst_long' => 25,
			'post'       => 3,
			'page'       => 2,
		);
		foreach ( $lists as $type => $count ) {
			add_filter(
				"manage_{$type}_posts_columns",
				static function ( $columns ) use ( $count ) {
					for ( $i = 1; $i <= $count; $i++ ) {
						$columns[ "worst_$i" ] = $i % 5 ? "Kennzahl $i" : 'Suchmaschinenoptimierung und Lesbarkeit';
					}
					return $columns;
				}
			);
			add_action(
				"manage_{$type}_posts_custom_column",
				static function ( $column, $id ) {
					if ( str_starts_with( $column, 'worst_' ) ) {
						echo worst_case_cell( (int) substr( $column, 6 ), $id );
					}
				},
				10,
				2
			);
		}
		add_filter( 'manage_media_columns', static fn( $columns ) => $columns + array( 'worst_1' => 'Bildnachweis und Lizenz' ) );
		add_action( 'manage_media_custom_column', static function ( $column, $id ) {
			if ( 'worst_1' === $column ) {
				echo worst_case_cell( 1, $id );
			}
		}, 10, 2 );
		add_filter( 'manage_users_columns', static fn( $columns ) => $columns + array( 'worst_1' => 'Letzte Anmeldung' ) );
		add_filter( 'manage_users_custom_column', static fn( $value, $column, $id ) => 'worst_1' === $column ? worst_case_cell( 0, $id ) : $value, 10, 3 );
		add_filter( 'manage_edit-category_columns', static fn( $columns ) => $columns + array( 'worst_1' => 'Zuständigkeit' ) );
		add_filter( 'manage_category_custom_column', static fn( $value, $column, $id ) => 'worst_1' === $column ? worst_case_cell( 0, $id ) : $value, 10, 3 );
	}
);
foreach ( array( 'post_row_actions', 'page_row_actions', 'user_row_actions', 'media_row_actions', 'tag_row_actions', 'comment_row_actions' ) as $hook ) {
	add_filter( $hook, static fn( $actions ) => $actions + array( 'worst' => '<a href="#">Als Vorlage für eine neue Datenschutz-Folgenabschätzung verwenden</a>' ) );
}
foreach ( array( 'edit-post', 'edit-worst_long', 'users', 'upload', 'edit-comments', 'plugins' ) as $screen ) {
	add_filter( "bulk_actions-$screen", static fn( $actions ) => $actions + array( 'worst' => 'An die Rechtsabteilung zur Freigabe weiterleiten' ) );
}

/** The menu: 40 items, some with long names and badges. */
add_action(
	'admin_menu',
	static function () {
		$names = array( 'Suchmaschinenoptimierung', 'Benachrichtigungseinstellungen', 'Advanced Custom Fields: Extended Pro', 'SEO', 'WooCommerce Subscriptions & Memberships', 'مراجعة المحتوى', '予約管理システム', 'Forms <em>&</em> Surveys' );
		$badge = static fn( $number ) => ' <span class="update-plugins count-' . $number . '"><span class="plugin-count">' . number_format_i18n( $number ) . '</span></span>';
		$page  = static function () {
			echo '<div class="wrap"><h1>' . esc_html( get_admin_page_title() ) . '</h1><p>' . esc_html( WORST_CASE_URL ) . '</p><table class="widefat striped"><tbody><tr>';
			for ( $i = 0; $i < 12; $i++ ) {
				echo '<td>' . worst_case_cell( $i ) . '</td>';
			}
			echo '</tr></tbody></table></div>';
		};
		for ( $i = 1; $i <= 40; $i++ ) {
			$name  = $names[ $i % count( $names ) ] . ( $i > 8 ? " $i" : '' );
			$count = array( 0, 1, 12, 128403 )[ $i % 4 ];
			$icon  = array( 'dashicons-chart-area', '', 'https://example.test/missing.png', 'none' )[ intdiv( $i, 4 ) % 4 ];
			add_menu_page( $name, $name . ( $count ? $badge( $count ) : '' ), 'manage_options', "worst-$i", $page, $icon, 0 === $i % 7 ? 30 + $i / 100 : null );
			for ( $j = 1; $j <= ( 1 === $i ? 30 : $i % 4 ); $j++ ) {
				add_submenu_page( "worst-$i", "$name $j", $j % 2 ? "Einstellungen $j" : 'Automatische Benachrichtigungen über Sicherheitslücken' . $badge( 7 ), 'manage_options', "worst-$i-$j", $page );
			}
		}
		add_options_page( WORST_CASE_WORD, WORST_CASE_WORD, 'manage_options', 'worst-settings', static function () {
			echo '<div class="wrap"><h1>' . esc_html( WORST_CASE_WORD ) . '</h1><form action="options.php" method="post">';
			settings_fields( 'worst-settings' );
			do_settings_sections( 'worst-settings' );
			submit_button( 'Datenschutz-Folgenabschätzung verbindlich speichern' );
			echo '</form></div>';
		} );
	}
);
add_action(
	'admin_bar_menu',
	static function ( $bar ) {
		foreach ( array( 'Caches der Datenschutzseiten leeren', 'SEO', 'WooCommerce Subscriptions & Memberships', WORST_CASE_WORD ) as $i => $title ) {
			$bar->add_node( array( 'id' => "worst-$i", 'title' => $title, 'href' => '#' ) );
			$bar->add_node( array( 'id' => "worst-$i-1", 'parent' => "worst-$i", 'title' => 'Automatische Benachrichtigungen über Sicherheitslücken', 'href' => '#' ) );
		}
	},
	100
);

/** Fields of plugins on the general settings, on a page of their own, on profiles and on terms. */
add_action(
	'admin_init',
	static function () {
		foreach ( array( 'general', 'reading', 'worst-settings' ) as $page ) {
			register_setting( $page, 'worst_case_field' );
			add_settings_section( 'worst', WORST_CASE_WORD . ' und Aufbewahrungsfristen', static fn() => print( '<p>' . esc_html( str_repeat( 'Diese Einstellungen gelten für alle Personen, die auf dieser Website etwas bestellen. ', 4 ) . WORST_CASE_URL ) . '</p>' ), $page );
			add_settings_field( 'worst_text', 'Empfängerinnen und Empfänger der Benachrichtigungen über Sicherheitslücken', static fn() => print( '<input name="worst_case_field" class="regular-text" value="' . esc_attr( WORST_CASE_EMAIL ) . '"><p class="description">Example: <code>' . esc_html( WORST_CASE_URL ) . '</code></p>' ), $page, 'worst' );
			add_settings_field( 'worst_select', 'Aufbewahrungsfrist', static fn() => print( '<select><option>Zehn Jahre nach dem Ende des Kalenderjahres, in dem die letzte Buchung vorgenommen wurde, sofern keine längere Frist gilt</option></select> <button type="button" class="button">Datenschutzbeauftragte benachrichtigen</button>' ), $page, 'worst' );
			add_settings_field( 'worst_table', 'Zuständigkeiten', static fn() => print( '<table class="widefat"><tr>' . str_repeat( '<td>' . esc_html( WORST_CASE_EMAIL ) . '</td>', 4 ) . '</tr></table>' ), $page, 'worst' );
			add_settings_field( 'worst_empty', '', static fn() => print( '<label><input type="checkbox"> ' . esc_html( str_repeat( 'Ich habe verstanden, dass diese Daten gelöscht werden. ', 3 ) ) . '</label>' ), $page, 'worst' );
		}
	}
);
foreach ( array( 'show_user_profile', 'edit_user_profile' ) as $hook ) {
	add_action( $hook, static fn() => print( '<h2>' . esc_html( WORST_CASE_WORD ) . '</h2><table class="form-table"><tr><th><label for="worst">Umsatzsteuer-Identifikationsnummer</label></th><td><input id="worst" class="regular-text" value="' . esc_attr( WORST_CASE_URL ) . '"></td></tr></table>' ) );
}
add_action( 'category_edit_form_fields', static fn() => print( '<tr class="form-field"><th><label for="worst">Suchmaschinenoptimierung</label></th><td><input id="worst" value="' . esc_attr( WORST_CASE_URL ) . '"></td></tr>' ) );
add_action( 'category_add_form_fields', static fn() => print( '<div class="form-field"><label for="worst">Suchmaschinenoptimierung und Lesbarkeit</label><input id="worst"></div>' ) );

/** Notices, on the screens where plugins print them most. `?worst_notices=1` prints them on any screen. */
add_action(
	'admin_notices',
	static function () {
		if ( ! isset( $_GET['worst_notices'] ) && ! in_array( get_current_screen()->id, array( 'dashboard', 'plugins', 'options-general' ), true ) ) {
			return;
		}
		$word = esc_html( WORST_CASE_WORD );
		$url  = esc_html( WORST_CASE_URL );
		echo "<div class='notice notice-error'><p><strong>$word:</strong> Could not connect to $url (cURL error 28: Operation timed out after 10001 milliseconds with 0 bytes received).</p></div>";
		echo "<div class='notice notice-warning is-dismissible'><p>Your license for <strong>Advanced Custom Fields: Extended Pro</strong> expired 12 days ago. Renew it to get updates and support.</p><p><a class='button button-primary' href='#'>Lizenz jetzt kostenpflichtig verlängern</a> <a class='button' href='#'>Später erinnern</a> <a href='#'>Nicht mehr anzeigen</a></p></div>";
		echo "<div class='notice notice-info is-dismissible'><h3>Help us make $word better</h3><form><p><label>E-mail <input type='email' class='regular-text' value='" . esc_attr( WORST_CASE_EMAIL ) . "'></label> <select><option>Wartet auf Rückmeldung der Aufsichtsbehörde</option></select> <button class='button'>Anmelden</button></p></form></div>";
		echo "<div class='updated'><p>Done.</p></div>";
		echo "<div class='notice notice-success'><p>The database was updated. Tables:</p><ul>" . str_repeat( '<li><code>wp_woocommerce_order_product_customer_lookup_archive_2026</code></li>', 6 ) . '</ul></div>';
	}
);

/** Widgets of the dashboard. */
add_action(
	'wp_dashboard_setup',
	static function () {
		wp_add_dashboard_widget( 'worst_table', 'Suchmaschinenoptimierung und Lesbarkeit aller Datenschutz-Folgenabschätzungen', static fn() => print( '<table class="widefat"><tr>' . str_repeat( '<td>' . esc_html( WORST_CASE_EMAIL ) . '</td>', 4 ) . '</tr></table><p>' . esc_html( WORST_CASE_URL ) . '</p>' ) );
		wp_add_dashboard_widget( 'worst_empty', 'Leer', '__return_null' );
		wp_add_dashboard_widget( 'worst_image', 'Bild', static fn() => print( '<img src="https://example.test/missing.png" width="900" height="300" alt="A chart that did not load"><iframe width="800" height="120" title="Statistics" srcdoc="Statistics"></iframe>' ) );
	}
);
add_filter( 'dashboard_glance_items', static fn( $items ) => array( ...$items, '<a href="#">128,403 Datenschutz-Folgenabschätzungen</a>' ) );

/** Tests of Site Health. */
add_filter(
	'site_status_tests',
	static function ( $tests ) {
		$tests['direct']['worst'] = array(
			'label' => 'Worst case',
			'test'  => static fn() => array(
				'label'       => 'The scheduled event action_scheduler_run_queue_for_datenschutzfolgenabschaetzung_notifications has failed',
				'status'      => 'critical',
				'badge'       => array( 'label' => 'Suchmaschinenoptimierung', 'color' => 'red' ),
				'description' => '<p>' . esc_html( str_repeat( 'This can slow down your site. ', 12 ) . WORST_CASE_URL ) . '</p>',
				'actions'     => '<a href="#">Alle fehlgeschlagenen Ereignisse anzeigen und erneut ausführen</a>',
				'test'        => 'worst',
			),
		);
		return $tests;
	}
);

/** Pictures of people: one that is missing, and one with another shape. */
add_filter(
	'pre_get_avatar_data',
	static function ( $args, $who ) {
		$id          = is_numeric( $who ) ? (int) $who : ( $who->ID ?? $who->user_id ?? 0 );
		$args['url'] = $id % 3 ? ( $id % 2 ? home_url( '/missing-avatar.png' ) : get_option( 'worst_case_wide' ) ) : includes_url( 'images/blank.gif' );
		return $args;
	},
	10,
	2
);

/** Updates with long notes. */
add_filter(
	'site_transient_update_plugins',
	static function ( $value ) {
		$value = is_object( $value ) ? $value : new stdClass();
		foreach ( array( 'worst-case-long', 'worst-case-broken' ) as $slug ) {
			$value->response[ "$slug/$slug.php" ] = (object) array(
				'id'             => $slug,
				'slug'           => $slug,
				'plugin'         => "$slug/$slug.php",
				'new_version'    => '2026.12.24-beta.3+build.20261224183022',
				'url'            => 'https://example.com/',
				'package'        => 'https://example.test/missing.zip',
				'requires_php'   => 'worst-case-broken' === $slug ? '9.9' : '8.1',
				'tested'         => '6.4',
				'upgrade_notice' => str_repeat( 'This version changes the database. Make a backup before you update. ', 6 ),
			);
		}
		return $value;
	}
);
add_action( 'in_plugin_update_message-worst-case-long/worst-case-long.php', static fn() => print( '<br>' . esc_html( str_repeat( 'Diese Version ändert die Datenbank. Bitte vorher eine Sicherungskopie anlegen. ', 5 ) . WORST_CASE_URL ) ) );
