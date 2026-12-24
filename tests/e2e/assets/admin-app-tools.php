<?php
/**
 * Plugin Name: Example: everything that a plugin can add to the tools
 *
 * It uses what WordPress always had for these screens, and knows nothing about the app.
 */

// Tools.

add_action(
	'admin_menu',
	static function () {
		add_management_page( 'Acme Cleaner', 'Acme Cleaner <span class="update-plugins">2</span>', 'manage_options', 'acme-cleaner', '__return_null' );
	}
);

add_action(
	'tool_box',
	static function () {
		?>
		<div class="card">
			<h2 class="title">Acme Card</h2>
			<p>Says hello. <button type="button" class="button" id="acme-hello">Hello</button></p>
		</div>
		<script>
			jQuery( '#acme-hello' ).on( 'click', function () {
				jQuery( this ).text( 'Hello to you' );
			} );
		</script>
		<?php
	}
);

// Import.

add_action(
	'admin_init',
	static function () {
		if ( ! function_exists( 'register_importer' ) ) {
			require_once ABSPATH . 'wp-admin/includes/import.php';
		}
		register_importer(
			'acme',
			'Acme <em>Platform</em>',
			'Imports everything from Acme.',
			static function () {
				echo '<div class="wrap"><h1>Import from Acme</h1></div>';
			}
		);
	}
);

add_action(
	'import_filters',
	static function () {
		echo '<p>Acme can import from a <a href="#acme-url">URL</a>, too.</p>';
	}
);

// Export.

add_action(
	'export_filters',
	static function () {
		?>
		<p><label><input type="radio" name="content" value="acme"> Acme orders</label></p>
		<p><label for="acme-year">Year</label> <input type="number" name="acme_year" id="acme-year" value="2026"></p>
		<?php
	}
);

add_filter(
	'export_args',
	static function ( $args ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( 'acme' === ( $_GET['content'] ?? '' ) ) {
			$args['content'] = 'post';
			header( 'X-Acme-Year: ' . (int) $_GET['acme_year'] );
		}
		// phpcs:enable
		return $args;
	}
);

// Site Health.

add_filter(
	'site_status_tests',
	static function ( $tests ) {
		$tests['direct'] = array(
			'acme_direct' => array(
				'label' => 'Acme direct',
				'test'  => static fn() => array(
					'label'       => 'Acme has a critical problem',
					'status'      => 'critical',
					'badge'       => array(
						'label' => 'Acme',
						'color' => 'purple',
					),
					'description' => '<p>Turn it off and on.</p>',
					'actions'     => '<p><a href="https://example.org/">Fix it</a></p>',
					'test'        => 'acme_direct',
				),
			),
			'acme_broken' => array(
				'label' => 'Acme broken',
				'test'  => static fn() => array( 'status' => 'unknown' ),
			),
		);
		$tests['async']  = array(
			'acme_async' => array(
				'label' => 'Acme async',
				'test'  => 'acme_async',
			),
			'acme_rest'  => array(
				'label'    => 'Acme REST',
				'test'     => rest_url( 'acme/v1/health' ),
				'has_rest' => true,
			),
		);
		return $tests;
	}
);

add_action(
	'wp_ajax_health-check-acme-async',
	static function () {
		check_ajax_referer( 'health-check-site-status' );
		wp_send_json_success(
			array(
				'label'       => 'Acme is fast',
				'status'      => 'good',
				'badge'       => array(
					'label' => 'Performance',
					'color' => 'blue',
				),
				'description' => '<p>It took a moment.</p>',
				'actions'     => '',
				'test'        => 'acme_async',
			)
		);
	}
);

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'acme/v1',
			'/health',
			array(
				'callback'            => static fn() => new WP_Error( 'acme_error', 'Acme <b>sleeps</b>.', array( 'status' => 500 ) ),
				'permission_callback' => static fn() => current_user_can( 'view_site_health_checks' ),
			)
		);
	}
);

add_filter(
	'debug_information',
	static function ( $info ) {
		$info['acme'] = array(
			'label'       => 'Acme Engine',
			'description' => 'What <strong>Acme</strong> knows.',
			'show_count'  => true,
			'fields'      => array(
				'color' => array(
					'label' => 'Color',
					'value' => 'Ultramarine',
				),
				'gears' => array(
					'label' => 'Gears',
					'value' => array(
						'first'  => 'Small',
						'second' => 'Large',
					),
				),
			),
		);
		return $info;
	}
);

add_filter(
	'site_health_navigation_tabs',
	static function ( $tabs ) {
		$tabs['acme'] = 'Acme Tab';
		return $tabs;
	}
);

add_action(
	'site_health_tab_content',
	static function ( $tab ) {
		if ( 'acme' !== $tab ) {
			return;
		}
		?>
		<div class="health-check-body">
			<h2>Acme Report</h2>
			<div class="health-check-accordion">
				<h3 class="health-check-accordion-heading">
					<button type="button" class="health-check-accordion-trigger" aria-expanded="false" aria-controls="acme-panel"><span class="title">Acme Section</span></button>
				</h3>
				<div id="acme-panel" class="health-check-accordion-panel" hidden="hidden"><p>Acme Details</p></div>
			</div>
		</div>
		<?php
	}
);

// Personal data.

add_filter(
	'wp_privacy_personal_data_exporters',
	static fn() => array(
		'acme' => array(
			'exporter_friendly_name' => 'Acme',
			'callback'               => static fn( $email, $page ) => array(
				'data' => array(
					array(
						'group_id'    => 'acme',
						'group_label' => 'Acme',
						'item_id'     => "acme-$page",
						'data'        => array(
							array(
								'name'  => 'Email',
								'value' => $email,
							),
						),
					),
				),
				'done' => 2 === $page,
			),
		),
	)
);

add_filter(
	'wp_privacy_personal_data_erasers',
	static fn() => array(
		'acme' => array(
			'eraser_friendly_name' => 'Acme',
			'callback'             => static fn( $email, $page ) => array(
				'items_removed'  => 1 === $page,
				'items_retained' => 2 === $page,
				'messages'       => 2 === $page ? array( 'Acme keeps the invoices.' ) : array(),
				'done'           => 2 === $page,
			),
		),
	)
);

foreach ( array( 'export', 'erase' ) as $acme_type ) {
	add_filter(
		"manage_$acme_type-personal-data_columns",
		static function ( $columns ) {
			$columns['acme'] = 'Acme Plan';
			return $columns;
		}
	);
	add_action(
		"manage_$acme_type-personal-data_custom_column",
		static function ( $column, $item ) {
			if ( 'acme' === $column ) {
				echo '<em>Gold for ' . esc_html( $item->email ) . '</em>';
			}
		},
		10,
		2
	);
}

add_action(
	'admin_init',
	static function () {
		wp_add_privacy_policy_content( 'Acme Privacy', '<p class="privacy-policy-tutorial">Only a note.</p><p>Acme stores <strong>nothing</strong>.</p>' );
	}
);

// The tests send no emails.
add_filter( 'pre_wp_mail', '__return_true' );
