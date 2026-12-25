<?php
/**
 * Plugin Name: Example: updates, and everything that a plugin can add to their screen
 *
 * It uses what WordPress always had for this screen, and knows nothing about the app. The
 * test replaces the names in capitals with the files of the plugin and the theme.
 */

// Whether the old version is installed.
$is_old = static fn( $file ) => file_exists( $file ) && ! str_contains( file_get_contents( $file ), 'Version: 2.0' );

// The files of the updates. The one of Hello Dolly does not work.
add_filter(
	'upgrader_pre_download',
	static function ( $reply, $package ) {
		$files = array(
			'e2e-plugin' => 'PLUGIN_ZIP',
			'e2e-theme'  => 'THEME_ZIP',
		);
		if ( 'e2e-broken' === $package ) {
			return new WP_Error( 'e2e', 'The license of this plugin has expired.' );
		}
		if ( 'e2e-translation' === $package ) {
			$file = wp_tempnam( "$package.zip" );
			$zip  = new ZipArchive();
			$zip->open( $file, ZipArchive::OVERWRITE );
			$zip->addFromString( 'e2e-test-plugin-de_DE.po', '' );
			$zip->addFromString( 'e2e-test-plugin-de_DE.mo', '' );
			$zip->close();
			return $file;
		}
		if ( ! isset( $files[ $package ] ) ) {
			return $reply;
		}
		$file = wp_tempnam( "$package.zip" );
		file_put_contents( $file, base64_decode( $files[ $package ] ) );
		return $file;
	},
	10,
	2
);

// The files of the tests can be in a Git repository, where WordPress does not update itself.
add_filter( 'automatic_updates_is_vcs_checkout', '__return_false' );

// WordPress would update the translations with each plugin.
add_filter( 'async_update_translation', '__return_false' );

// Takes back the update of the translation, and shows a hidden version of WordPress again.
add_action(
	'admin_init',
	static function () {
		if ( isset( $_GET['e2e-reset'] ) ) {
			array_map( 'wp_delete_file', glob( WP_LANG_DIR . '/plugins/e2e-test-plugin-de_DE*' ) );
			delete_site_option( 'dismissed_update_core' );
		}
	}
);

add_filter(
	'site_transient_update_plugins',
	static function ( $updates ) use ( $is_old ) {
		$updates               = is_object( $updates ) ? clone $updates : new stdClass();
		$updates->response     = array(
			'hello.php' => (object) array(
				'id'             => 'hello.php',
				'slug'           => 'hello-dolly',
				'plugin'         => 'hello.php',
				'new_version'    => '99.0',
				'package'        => 'e2e-broken',
				'url'            => '',
				'tested'         => '1.0',
				'upgrade_notice' => '<p>This version has a new song.</p>',
			),
		);
		$updates->translations = array();
		if ( ! file_exists( WP_LANG_DIR . '/plugins/e2e-test-plugin-de_DE.mo' ) ) {
			$updates->translations[] = array(
				'type'       => 'plugin',
				'slug'       => 'e2e-test-plugin',
				'language'   => 'de_DE',
				'version'    => '2.0',
				'updated'    => '2030-01-01 00:00:00',
				'package'    => 'e2e-translation',
				'autoupdate' => true,
			);
		}
		if ( $is_old( WP_PLUGIN_DIR . '/e2e-test-plugin/e2e-test-plugin.php' ) ) {
			$updates->response['e2e-test-plugin/e2e-test-plugin.php'] = (object) array(
				'id'          => 'e2e-test-plugin',
				'slug'        => 'e2e-test-plugin',
				'plugin'      => 'e2e-test-plugin/e2e-test-plugin.php',
				'new_version' => '2.0',
				'package'     => 'e2e-plugin',
				'url'         => '',
				'tested'      => '99.0',
			);
		}
		return $updates;
	}
);

add_filter(
	'site_transient_update_themes',
	static function ( $updates ) use ( $is_old ) {
		$updates               = is_object( $updates ) ? clone $updates : new stdClass();
		$updates->translations = array();
		$updates->response     = array(
			// It needs a version of PHP that does not exist.
			'twentytwentyone' => array(
				'theme'        => 'twentytwentyone',
				'new_version'  => '99.0',
				'package'      => 'e2e-broken',
				'url'          => 'https://example.org/',
				'requires_php' => '99.0',
			),
		);
		if ( $is_old( get_theme_root() . '/e2e-test-theme/style.css' ) ) {
			$updates->response['e2e-test-theme'] = array(
				'theme'       => 'e2e-test-theme',
				'new_version' => '2.0',
				'package'     => 'e2e-theme',
				'url'         => 'https://example.org/',
			);
		}
		return $updates;
	}
);

// WordPress itself, for a site where a plugin turns these updates on again.
add_filter(
	'site_transient_update_core',
	static function ( $updates ) {
		$updates                  = is_object( $updates ) ? clone $updates : new stdClass();
		$updates->version_checked = wp_get_wp_version();
		$updates->last_checked    = $updates->last_checked ?? time();
		$updates->updates         = array(
			(object) array(
				'response'        => 'upgrade',
				'current'         => '99.0',
				'version'         => '99.0',
				// Only versions in another language can be hidden.
				'locale'          => 'de_DE',
				'download'        => 'e2e-broken',
				'packages'        => (object) array(
					'full'        => 'e2e-broken',
					'no_content'  => '',
					'new_bundled' => '',
					'partial'     => '',
					'rollback'    => '',
				),
				'php_version'     => '7.4',
				'mysql_version'   => '5.0',
				'new_bundled'     => '',
				'partial_version' => '',
			),
		);
		$updates->translations    = array(
			array(
				'type'       => 'core',
				'slug'       => 'default',
				'language'   => 'de_DE',
				'version'    => '99.0',
				'updated'    => '2030-01-01 00:00:00',
				'package'    => 'e2e-broken',
				'autoupdate' => true,
			),
		);
		return $updates;
	}
);

// WordPress stores what the filters above return. Other tests must not find these updates.
foreach ( array( 'core', 'plugins', 'themes' ) as $type ) {
	add_filter(
		"pre_set_site_transient_update_$type",
		static function ( $updates ) use ( $type ) {
			if ( is_object( $updates ) ) {
				$updates               = clone $updates;
				$updates->translations = array();

				$updates->{ 'core' === $type ? 'updates' : 'response' } = array();
			}
			return $updates;
		}
	);
}

add_action(
	'in_plugin_update_message-hello.php',
	static function () {
		echo ' <a href="https://example.org/">Renew your license</a> to update.</p><p class="acme-message">Acme needs a new license.';
	}
);

add_action(
	'after_core_auto_updates_settings',
	static function () {
		echo '<p class="acme-auto-updates">Acme installs updates at night.</p>';
	}
);

add_action(
	'core_upgrade_preamble',
	static function () {
		?>
		<h2>Acme Add-ons</h2>
		<p>Acme has <strong>two add-ons</strong> to update.</p>
		<button type="button" class="button" id="acme-add-ons">Update add-ons</button>
		<script>
			jQuery( '#acme-add-ons' ).on( 'click', function () {
				jQuery( this ).text( 'The add-ons are up to date' );
			} );
		</script>
		<?php
	}
);
