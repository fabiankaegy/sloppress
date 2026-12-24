<?php
/**
 * Admin app: what the screens of plugins and themes show that is not in the markup.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Returns what the app needs to know about the items of a list.
 *
 * @param string $file The name of the file.
 * @return array[] The items, keyed by what identifies them in the markup.
 */
function wp_admin_app_get_items( $file ) {
	switch ( $file ) {
		case 'plugins.php':
			return wp_admin_app_get_plugin_items();
		case 'site-themes.php':
			return wp_admin_app_get_network_theme_items();
		case 'sites.php':
			return wp_admin_app_get_site_items();
		case 'themes.php':
			return is_network_admin() ? wp_admin_app_get_network_theme_items() : wp_admin_app_get_theme_items();
		case 'tools.php':
			return wp_admin_app_get_tool_items();
		case 'upload.php':
			return wp_admin_app_get_media_items();
		case 'users.php':
			return is_network_admin() ? wp_admin_app_get_network_user_items() : array();
	}
	return array();
}

/**
 * Returns a text without its markup.
 *
 * @param mixed $text The text.
 * @return string The text, for a place that does not show HTML.
 */
function wp_admin_app_get_plain_text( $text ) {
	return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) );
}

/**
 * Returns the plugins of the current list table.
 *
 * @global WP_Plugins_List_Table $wp_list_table The list table.
 *
 * @return array[] {
 *     The plugins, keyed by their file.
 *
 *     @type string $version   The version.
 *     @type string $author    The name of the author.
 *     @type string $authorUrl The website of the author.
 *     @type string $icon      The URL of the icon, or an empty string.
 * }
 */
function wp_admin_app_get_plugin_items() {
	global $wp_list_table;

	$items = array();
	foreach ( $wp_list_table->items ?? array() as $file => $plugin ) {
		$items[ $file ] = array(
			'version'   => (string) ( $plugin['Version'] ?? '' ),
			'author'    => wp_admin_app_get_plain_text( $plugin['Author'] ?? '' ),
			'authorUrl' => sanitize_url( (string) ( $plugin['AuthorURI'] ?? '' ) ),
			'icon'      => wp_admin_app_get_plugin_icon( $file, $plugin ),
		);
	}
	return $items;
}

/**
 * Returns the icon of a plugin.
 *
 * The plugin directory has it, and the check for updates knows its URL. Other plugins
 * can have one in their `assets` folder, with the same name as in the directory.
 *
 * @param string $file   The file of the plugin.
 * @param array  $plugin The data of the plugin.
 * @return string The URL, or an empty string.
 */
function wp_admin_app_get_plugin_icon( $file, $plugin ) {
	$icons = (array) ( $plugin['icons'] ?? array() );
	$icon  = $icons['svg'] ?? $icons['2x'] ?? $icons['1x'] ?? $icons['default'] ?? '';
	if ( $icon ) {
		return sanitize_url( $icon );
	}

	$folder = dirname( $file );
	if ( '.' !== $folder ) {
		foreach ( array( 'icon.svg', 'icon-256x256.png', 'icon-128x128.png' ) as $name ) {
			if ( file_exists( WP_PLUGIN_DIR . "/$folder/assets/$name" ) ) {
				return plugins_url( "$folder/assets/$name" );
			}
		}
	}
	return '';
}

/**
 * Returns the installed themes, with what the user can do with each.
 *
 * `themes.php` prepares them for its script, with the filters of plugins.
 *
 * @see wp_prepare_themes_for_js()
 *
 * @global array[] $themes The themes.
 *
 * @return array[] The themes, keyed by the name of their folder.
 */
function wp_admin_app_get_theme_items() {
	global $themes;

	$updates = get_site_transient( 'update_themes' )->response ?? array();
	$items   = array();
	foreach ( is_array( $themes ) ? $themes : array() as $theme ) {
		$id      = $theme['id'];
		$problem = '';
		if ( ! $theme['compatibleWP'] || ! $theme['compatiblePHP'] ) {
			$problem = __( 'This theme does not work with your versions of WordPress and PHP.' );
		} elseif ( $theme['hasUpdate'] && in_array( false, $theme['updateResponse'], true ) ) {
			$problem = __( 'There is a new version of this theme, but it does not work with your versions of WordPress and PHP.' );
		}

		$actions = array_filter( $theme['actions'] );
		if ( $theme['active'] ) {
			unset( $actions['activate'], $actions['delete'] );
		}
		if ( empty( $theme['autoupdate']['supported'] ) || null !== $theme['autoupdate']['forced'] ) {
			unset( $actions['autoupdate'] );
		}
		if ( ! $theme['compatibleWP'] || ! $theme['compatiblePHP'] ) {
			unset( $actions['activate'], $actions['customize'] );
		}

		$items[ $id ] = array(
			'id'            => $id,
			'name'          => wp_admin_app_get_plain_text( $theme['name'] ),
			'description'   => wp_admin_app_get_plain_text( $theme['description'] ),
			'version'       => (string) $theme['version'],
			'author'        => wp_admin_app_get_plain_text( $theme['author'] ),
			'authorUrl'     => sanitize_url( (string) wp_get_theme( $id )->get( 'AuthorURI' ) ),
			'tags'          => wp_admin_app_get_plain_text( $theme['tags'] ),
			'screenshot'    => sanitize_url( (string) ( $theme['screenshot'][0] ?? '' ) ),
			'parent'        => wp_admin_app_get_plain_text( $theme['parent'] ),
			'isActive'      => $theme['active'],
			'isAutoUpdated' => $theme['autoupdate']['enabled'],
			'newVersion'    => $theme['hasUpdate'] ? (string) ( $updates[ $id ]['new_version'] ?? '' ) : '',
			'canUpdate'     => $theme['hasPackage'] && ! in_array( false, $theme['updateResponse'], true ),
			'problem'       => $problem,
			'actions'       => (object) array_map(
				static function ( $url ) {
					// The URLs are escaped for an attribute.
					return html_entity_decode( $url, ENT_QUOTES, 'UTF-8' );
				},
				$actions
			),
		);
	}
	return $items;
}

/**
 * Returns the themes of the current list table, which only the network admin has.
 *
 * @global WP_MS_Themes_List_Table $wp_list_table The list table.
 *
 * @return array[] The themes, with the same data as wp_admin_app_get_plugin_items(), keyed by
 *                 the name of their folder. The icon is the screenshot.
 */
function wp_admin_app_get_network_theme_items() {
	global $wp_list_table;

	$items = array();
	foreach ( $wp_list_table->items ?? array() as $theme ) {
		$items[ $theme->get_stylesheet() ] = array(
			'version'   => (string) $theme->get( 'Version' ),
			'author'    => wp_admin_app_get_plain_text( $theme->get( 'Author' ) ),
			'authorUrl' => sanitize_url( (string) $theme->get( 'AuthorURI' ) ),
			'icon'      => sanitize_url( (string) $theme->get_screenshot() ),
		);
	}
	return $items;
}

/**
 * Returns the sites of the current list table.
 *
 * @global WP_MS_Sites_List_Table $wp_list_table The list table.
 *
 * @return array[] {
 *     The sites, keyed by their ID.
 *
 *     @type string $name       The title.
 *     @type string $registered The date when the site was added, or an empty string.
 *     @type string $updated    The date of the last change, or an empty string.
 * }
 */
function wp_admin_app_get_site_items() {
	global $wp_list_table;

	$format = get_option( 'date_format' );
	$items  = array();
	foreach ( $wp_list_table->items ?? array() as $site ) {
		$items[ $site->blog_id ] = array(
			'name'       => wp_admin_app_get_plain_text( get_blog_option( $site->blog_id, 'blogname' ) ),
			'registered' => wp_admin_app_get_site_date( $site->registered, $format ),
			'updated'    => wp_admin_app_get_site_date( $site->last_updated, $format ),
		);
	}
	return $items;
}

/**
 * Returns the users of the current list table in the network admin.
 *
 * @global WP_MS_Users_List_Table $wp_list_table The list table.
 *
 * @return array[] The users, keyed by their username. Each has the date when the user `registered`.
 */
function wp_admin_app_get_network_user_items() {
	global $wp_list_table;

	$format = get_option( 'date_format' );
	$items  = array();
	foreach ( $wp_list_table->items ?? array() as $user ) {
		$items[ $user->user_login ] = array( 'registered' => mysql2date( $format, $user->user_registered ) );
	}
	return $items;
}

/**
 * Returns a date of a site.
 *
 * @param string $date   The date in the database.
 * @param string $format The format.
 * @return string The date, or an empty string when there is none.
 */
function wp_admin_app_get_site_date( $date, $format ) {
	return '0000-00-00 00:00:00' === $date ? '' : mysql2date( $format, $date );
}
