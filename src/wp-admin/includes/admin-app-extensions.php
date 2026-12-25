<?php
/**
 * Admin app: the lists of plugins and themes.
 *
 * @package WordPress
 * @subpackage Administration
 */

use Dom\Element;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The names of the DOM.

/**
 * Prepares the row of a plugin.
 *
 * The version, the author and more links are in the cell with the description. What
 * WordPress and plugins say about the plugin, such as that there is an update, is in the
 * table rows after it.
 *
 * @param array   $row     The row.
 * @param Element $element The table row.
 * @param Element $current The table row in the list.
 * @return array The row.
 */
function wp_admin_app_prepare_plugin_row( $row, $element, $current ) {
	$file   = $element->getAttribute( 'data-plugin' ) ?? $row['id'];
	$plugin = $GLOBALS['wp_list_table']->items[ $file ] ?? array();
	$author = wp_admin_app_get_plain_text( $plugin['Author'] ?? '' );
	$url    = sanitize_url( (string) ( $plugin['AuthorURI'] ?? '' ) );

	$row['image']            = wp_admin_app_get_plugin_icon( $file, $plugin );
	$row['cells']['version'] = esc_html( (string) ( $plugin['Version'] ?? '' ) );
	$row['cells']['author']  = $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $author ) . '</a>' : esc_html( $author );
	return wp_admin_app_prepare_extension_row( $row, $element, $current );
}

/**
 * Prepares the row of a plugin or a theme, with what both have.
 *
 * @param array   $row     The row.
 * @param Element $element The table row.
 * @param Element $current The table row in the list.
 * @return array The row.
 */
function wp_admin_app_prepare_extension_row( $row, $element, $current ) {
	$row['slug']   = $element->getAttribute( 'data-slug' );
	$switch        = array_intersect( array( 'network-activate', 'network-deactivate', 'activate', 'deactivate', 'enable', 'disable' ), array_keys( $row['actions'] ) );
	$row['switch'] = array(
		'isOn'   => $element->matches( '.active' ),
		'action' => $switch ? reset( $switch ) : null,
	);

	$cell = $element->querySelector( '.column-description' );
	$meta = $cell?->querySelector( '.plugin-version-author-uri, .theme-version-author-uri' );
	// The first two are columns.
	foreach ( $meta ? $meta->querySelectorAll( 'a[href]' ) : array() as $link ) {
		$label = WP_Admin_App_Screen::get_text( $link );
		if ( '' !== $label && ! str_contains( $row['cells']['author'], esc_html( $label ) ) ) {
			$row['actions'][ "link-$label" ] = array(
				'label' => $label,
				'href'  => $link->getAttribute( 'href' ),
				'html'  => $link->ownerDocument->saveHtml( $link ),
			);
		}
	}
	$meta?->remove();

	$note = '';
	$next = $current;
	while ( ( $next = $next->nextElementSibling ) && ! WP_Admin_App_Screen::has_child( $next, '.check-column' ) ) {
		$update = $next->querySelector( '.update-link' );
		if ( $update ) {
			$row['actions']['update'] = array(
				'label' => __( 'Update' ),
				'href'  => $update->getAttribute( 'href' ),
				'html'  => $update->ownerDocument->saveHtml( $update ),
			);
			$update->setAttribute( 'data-admin-app-control', 'update' );
		}
		foreach ( WP_Admin_App_Screen::get_children( $next ) as $part ) {
			$note .= trim( $part->innerHTML );
		}
	}
	$row['cells']['description'] = ( $cell ? trim( $cell->innerHTML ) : '' ) . ( $note ? "<div class=\"admin-app__row-notes\">$note</div>" : '' );

	if ( isset( $row['cells']['auto-updates'] ) ) {
		$cell   = $element->querySelector( '.column-auto-updates' );
		$toggle = $cell->querySelector( 'a.toggle-auto-update' );
		if ( $toggle ) {
			$is_on = 'disable' === $toggle->getAttribute( 'data-wp-action' );
			$row['actions'][ $is_on ? 'disable-auto-update' : 'enable-auto-update' ] = array(
				'label' => $is_on ? __( 'Turn off automatic updates' ) : __( 'Turn on automatic updates' ),
				'href'  => $toggle->getAttribute( 'href' ),
				'html'  => $toggle->ownerDocument->saveHtml( $toggle ),
			);
			$row['cells']['auto-updates'] = $is_on ? esc_html_x( 'On', 'automatic updates' ) : esc_html_x( 'Off', 'automatic updates' );
		}
	}
	return $row;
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
 * @return array[] The themes. See `ThemeData` in gutenberg/routes/admin-screen/types.ts.
 */
function wp_admin_app_get_themes() {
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

		$items[] = array(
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
