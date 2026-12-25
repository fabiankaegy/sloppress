<?php
/**
 * Admin app: the directories of plugins and themes.
 *
 * @see gutenberg/routes/admin-screen/directory/
 *
 * @package WordPress
 * @subpackage Administration
 */

use Dom\Element;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The names of the DOM.

/**
 * Reads the plugins that `plugin-install.php` prints, and removes from the page what the app draws.
 *
 * The cards have what the filters of plugins changed, such as other links. The numbers are from
 * the directory, because a card only has them as text.
 *
 * @global WP_Plugin_Install_List_Table $wp_list_table The list.
 * @global string                       $tab           The current tab.
 *
 * @param Element $body What the file printed.
 * @return array|null {
 *     The directory, or null for a tab that a plugin prints on its own.
 *
 *     @type string      $itemType   'plugin'.
 *     @type array[]     $items      The plugins. See `Plugin` in gutenberg/routes/admin-screen/directory/types.ts.
 *     @type int         $totalItems How many plugins there are.
 *     @type int         $totalPages How many pages they have.
 *     @type int         $page       The current page.
 *     @type string      $tab        The current tab.
 *     @type string      $search     What the user searches for.
 *     @type string      $searchType What the search looks at: `term`, `author` or `tag`.
 *     @type string|null $problem    Why the directory did not answer.
 *     @type array|null  $upload     The form for a file. See wp_admin_app_read_plugin_upload().
 *     @type array|null  $favorites  The form for the favorites of a user, with the `user` and a `nonce`.
 *     @type string      $intro      The markup above the plugins.
 * }
 */
function wp_admin_app_read_plugin_directory( $body ) {
	global $wp_list_table, $tab;

	$wrap  = $body->querySelector( '.wrap' );
	$list  = $wrap?->querySelector( '#plugin-filter' );
	$nonce = $wrap?->querySelector( 'form #wporg-username-nonce' );
	if ( ! $list && ! $nonce ) {
		return null;
	}

	$items = array();
	foreach ( $list ? (array) $wp_list_table->items : array() as $plugin ) {
		$plugin = (array) $plugin;
		$card   = $list->querySelector( '.plugin-card-' . sanitize_html_class( $plugin['slug'] ) );
		if ( $card ) {
			$items[] = wp_admin_app_read_plugin_card( $card, $plugin );
		}
	}

	$get_text = array( 'WP_Admin_App_Screen', 'get_text' );
	$upload   = wp_admin_app_read_plugin_upload( $body );
	$problem  = $list?->querySelector( '#the-list > .error p' );
	$parts    = array( '.upload-plugin-wrap', 'p:has(+ .wp-filter)', '.wp-filter', 'br', '.spinner', '.screen-reader-text' );
	if ( $nonce ) {
		$form    = $nonce->closest( 'form' );
		$user    = $form->querySelector( '[name="user"]' )->getAttribute( 'value' );
		$parts[] = 'p:has(+ form #wporg-username-nonce)';
		$parts[] = 'form:has(#wporg-username-nonce)';
	}
	$data = array(
		'itemType'   => 'plugin',
		'items'      => $items,
		'totalItems' => $items ? (int) $wp_list_table->get_pagination_arg( 'total_items' ) : 0,
		'totalPages' => $items ? (int) $wp_list_table->get_pagination_arg( 'total_pages' ) : 0,
		'page'       => $wp_list_table->get_pagenum(),
		'tab'        => $tab,
		'search'     => 'search' === $tab ? wp_unslash( $_REQUEST['s'] ?? '' ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
		'searchType' => wp_unslash( $_REQUEST['type'] ?? 'term' ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
		'problem'    => $problem ? $get_text( $problem ) : null,
		'upload'     => $upload,
		'favorites'  => $nonce ? array(
			'user'  => $user,
			'nonce' => $nonce->getAttribute( 'value' ),
		) : null,
	);

	// What plugins print above the list stays there.
	$controls = $list?->querySelector( '.tablenav.top .actions' );
	if ( $controls && '' !== trim( $controls->innerHTML ) ) {
		$list->before( $controls );
	}
	$list?->remove();
	foreach ( $parts as $part ) {
		foreach ( iterator_to_array( $wrap->querySelectorAll( $part ) ) as $element ) {
			if ( $element->parentNode === $wrap ) {
				$element->remove();
			}
		}
	}
	$data['intro'] = trim( $wrap->innerHTML );
	$wrap->remove();
	return $data;
}

/**
 * Reads the card of a plugin.
 *
 * @param Element $card   The card.
 * @param array   $plugin What the directory knows about the plugin.
 * @return array The plugin. See `Plugin` in gutenberg/routes/admin-screen/directory/types.ts.
 */
function wp_admin_app_read_plugin_card( $card, $plugin ) {
	$get_text = array( 'WP_Admin_App_Screen', 'get_text' );
	$action   = null;
	$links    = array();
	foreach ( $card->querySelectorAll( '.plugin-action-buttons > li' ) as $item ) {
		$control = $item->querySelector( '.button' );
		if ( ! $action && $control ) {
			$action = array(
				'type'     => array_find( array( 'install', 'update', 'activate' ), static fn( $type ) => $control->matches( ".$type-now" ) ),
				'label'    => $get_text( $control ),
				'name'     => $control->getAttribute( 'aria-label' ),
				'url'      => $control->getAttribute( 'href' ),
				'plugin'   => $control->getAttribute( 'data-plugin' ),
				'isActive' => ! $control->hasAttribute( 'href' ) && _x( 'Active', 'plugin' ) === $get_text( $control ),
			);
		} elseif ( ! $item->querySelector( '.open-plugin-details-modal' ) && '' !== trim( $item->innerHTML ) ) {
			// The app opens the details with the name.
			$links[] = trim( $item->innerHTML );
		}
	}

	$updated = strtotime( (string) ( $plugin['last_updated'] ?? '' ) );
	return array(
		'slug'        => $plugin['slug'],
		'name'        => $get_text( $card->querySelector( '.name' ) ),
		'icon'        => $card->querySelector( '.plugin-icon' )?->getAttribute( 'src' ),
		'author'      => $get_text( $card->querySelector( '.authors' ) ),
		'description' => $get_text( $card->querySelector( '.desc p' ) ),
		// Why it does not work here, or which other plugins it needs.
		'notes'       => array_map(
			static function ( $note ) {
				return array(
					'isError' => $note->matches( '.notice-error' ),
					'html'    => trim( $note->innerHTML ),
				);
			},
			iterator_to_array( $card->querySelectorAll( '.notice' ) )
		),
		'action'      => $action,
		'links'       => $links,
		'rating'      => (float) ( $plugin['rating'] ?? 0 ),
		'ratingCount' => (int) ( $plugin['num_ratings'] ?? 0 ),
		'installs'    => $get_text( $card->querySelector( '.column-downloaded' ) ),
		/* translators: %s: Human-readable time difference. */
		'updated'     => $updated ? sprintf( __( 'Updated %s ago' ), human_time_diff( $updated ) ) : '',
		'untested'    => $get_text( $card->querySelector( '.compatibility-untested' ) ),
	);
}

/**
 * Reads the form that uploads a plugin or a theme.
 *
 * @param Element $body What the file printed.
 * @return array|null {
 *     The form, or null when the user can not upload one.
 *
 *     @type string $url   Where the file goes.
 *     @type string $nonce The nonce.
 *     @type string $field The name of the field.
 *     @type string $label The label of the field.
 *     @type string $help  What it is for.
 * }
 */
function wp_admin_app_read_plugin_upload( $body ) {
	$form = $body->querySelector( '.wp-upload-form' );
	$file = $form?->querySelector( 'input[type="file"]' );
	if ( ! $file ) {
		return null;
	}
	return array(
		'url'   => $form->getAttribute( 'action' ),
		'nonce' => $form->querySelector( '[name="_wpnonce"]' )->getAttribute( 'value' ),
		'field' => $file->getAttribute( 'name' ),
		'label' => trim( $form->querySelector( 'label' )->textContent ),
		'help'  => WP_Admin_App_Screen::get_text( $body->querySelector( '.install-help' ) ),
	);
}

/**
 * Returns the themes that the user can install, and removes from the page what the app draws.
 *
 * The classic screen gets them with a request of its script. This asks the directory in the same
 * way, so what plugins change in the request counts here too.
 *
 * @global array $theme_field_defaults The fields that WordPress asks for.
 *
 * @param Element $body What the file printed.
 * @return array|null {
 *     The directory, like the one of wp_admin_app_read_plugin_directory(), or null when a plugin replaced the screen.
 *
 *     @type string     $itemType 'theme'.
 *     @type array[]    $items    The themes. See wp_admin_app_get_directory_theme().
 *     @type array|null $theme    The theme whose details are open, when it is not one of the items.
 *     @type array[]    $tabs     The lists, like those of WP_Admin_App_Screen::get_data().
 *     @type array[]    $groups   The features to filter by, with a `label` and the `features` of each group.
 *     @type string[]   $features The features that the user has picked.
 *     @type bool       $isNetwork Whether themes get enabled for all sites, and not activated.
 * }
 */
function wp_admin_app_read_theme_directory( $body ) {
	global $theme_field_defaults;

	$wrap   = $body->querySelector( '.wrap' );
	$filter = $wrap?->querySelector( '.wp-filter' );
	$nonce  = $filter?->querySelector( '#wporg-username-nonce' );
	if ( ! $nonce ) {
		return null;
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only reads.
	$get    = static fn( $name ) => is_string( $_GET[ $name ] ?? null ) ? trim( wp_unslash( $_GET[ $name ] ) ) : '';
	$search = $get( 'search' );
	$type   = in_array( $get( 'type' ), array( 'author', 'tag' ), true ) ? $get( 'type' ) : 'term';
	$page   = max( 1, (int) $get( 'paged' ) );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	// The classic screen has this in the search.
	if ( preg_match( '/^(author|tag):\s*(.+)$/', $search, $matches ) ) {
		list( , $type, $search ) = $matches;
	}

	$groups = array();
	$known  = array();
	foreach ( $filter->querySelectorAll( '.filter-group' ) as $group ) {
		$features = array();
		foreach ( $group->querySelectorAll( 'input[type="checkbox"]' ) as $input ) {
			$features[] = array(
				'id'    => $input->getAttribute( 'value' ),
				'label' => WP_Admin_App_Screen::get_text( $filter->querySelector( "label[for=\"{$input->id}\"]" ) ),
			);
		}
		$known    = array( ...$known, ...array_column( $features, 'id' ) );
		$groups[] = array(
			'label'    => WP_Admin_App_Screen::get_text( $group->querySelector( 'legend' ) ),
			'features' => $features,
		);
	}
	$features = array_values( array_intersect( explode( ',', $get( 'features' ) ), $known ) );

	$tabs    = array();
	$browse  = $get( 'browse' );
	$browses = array();
	foreach ( $filter->querySelectorAll( '.filter-links a[data-sort]' ) as $link ) {
		$browses[ $link->getAttribute( 'data-sort' ) ] = WP_Admin_App_Screen::get_text( $link );
	}
	$browse = isset( $browses[ $browse ] ) ? $browse : (string) array_key_first( $browses );
	foreach ( $browses as $id => $label ) {
		$tabs[] = array(
			'label'     => $label,
			'href'      => "theme-install.php?browse=$id" . ( $features ? '&features=' . implode( ',', $features ) : '' ),
			'count'     => null,
			'isCurrent' => '' === $search && $id === $browse,
		);
	}

	$user = (string) $filter->querySelector( '#wporg-username-input' )?->getAttribute( 'value' );
	$args = array(
		'page'     => $page,
		'per_page' => 24,
		'fields'   => array(
			'active_installs' => true,
			'reviews_url'     => true,
			'parent'          => true,
		) + (array) $theme_field_defaults,
	);
	if ( '' !== $search ) {
		$args[ 'term' === $type ? 'search' : $type ] = $search;
	} else {
		$args['browse'] = $browse;
	}
	if ( $features ) {
		$args['tag'] = array( ...(array) ( $args['tag'] ?? array() ), ...$features );
	}
	$is_favorites = 'favorites' === ( $args['browse'] ?? '' );
	if ( $is_favorites ) {
		$args['user'] = $user;
	}

	$result = null;
	if ( ! $is_favorites || '' !== $user ) {
		/** This filter is documented in wp-admin/includes/class-wp-theme-install-list-table.php */
		$args   = apply_filters( 'install_themes_table_api_args_' . ( $args['browse'] ?? 'search' ), $args );
		$result = themes_api( 'query_themes', $args );
	}
	$problem = is_wp_error( $result ) ? wp_admin_app_get_plain_text( $result->get_error_message() ) : null;
	$items   = array_map( 'wp_admin_app_get_directory_theme', $problem || ! $result ? array() : array_values( (array) $result->themes ) );

	$slug = sanitize_title( $get( 'theme' ) );
	$open = null;
	if ( '' !== $slug && ! in_array( $slug, array_column( $items, 'slug' ), true ) ) {
		$theme = themes_api(
			'theme_information',
			array(
				'slug'   => $slug,
				'fields' => $args['fields'],
			)
		);
		$open  = is_wp_error( $theme ) || empty( $theme->slug ) ? null : wp_admin_app_get_directory_theme( $theme );
	}

	$data = array(
		'itemType'   => 'theme',
		'isNetwork'  => is_multisite(),
		'items'      => $items,
		'theme'      => $open,
		'totalItems' => (int) ( $result->info['results'] ?? 0 ),
		'totalPages' => (int) ( $result->info['pages'] ?? 0 ),
		'page'       => $page,
		'tab'        => '' !== $search ? 'search' : $browse,
		'tabs'       => $tabs,
		'search'     => $search,
		'searchType' => $type,
		'groups'     => $groups,
		'features'   => $features,
		'problem'    => $problem,
		'upload'     => $wrap->querySelector( '.upload-view-toggle' ) ? wp_admin_app_read_plugin_upload( $body ) : null,
		'favorites'  => $is_favorites ? array(
			'user'  => $user,
			'nonce' => $nonce->getAttribute( 'value' ),
		) : null,
	);

	foreach ( iterator_to_array( $body->querySelectorAll( '.upload-view-toggle, .upload-theme, .wp-upload-form, .hide-if-js, .wp-filter, .wrap > .screen-reader-text, .theme-browser, .theme-install-overlay, .no-themes, .wrap > .spinner, script[id^="tmpl-theme"]' ) ) as $element ) {
		$element->remove();
	}
	// What plugins print for a tab of theirs.
	$data['intro'] = trim( $wrap->innerHTML );
	$wrap->remove();
	return $data;
}

/**
 * Prepares a theme of the directory for the app.
 *
 * @param object $theme What the directory knows about the theme.
 * @return array The theme. See `Theme` in gutenberg/routes/admin-screen/directory/types.ts.
 */
function wp_admin_app_get_directory_theme( $theme ) {
	$slug      = $theme->slug;
	$name      = wp_admin_app_get_plain_text( $theme->name );
	$installed = wp_get_theme( $slug );
	$author    = is_array( $theme->author ) ? ( $theme->author['display_name'] ?? '' ) : $theme->author;
	$updated   = strtotime( (string) ( $theme->last_updated ?? '' ) );
	$installs  = (int) ( $theme->active_installs ?? 0 );
	$works_wp  = is_wp_version_compatible( $theme->requires ?? '' );
	$works_php = is_php_version_compatible( $theme->requires_php ?? '' );
	$problem   = null;
	if ( ! $works_wp && ! $works_php ) {
		$problem = __( 'This theme does not work with your versions of WordPress and PHP.' );
	} elseif ( ! $works_wp ) {
		$problem = __( 'This theme does not work with your version of WordPress.' );
	} elseif ( ! $works_php ) {
		$problem = __( 'This theme does not work with your version of PHP.' );
	}

	$action = wp_admin_app_get_directory_theme_action( $slug, $name, $installed );
	return array(
		'slug'        => $slug,
		'name'        => $name,
		'author'      => wp_admin_app_get_plain_text( $author ),
		'description' => wp_admin_app_get_plain_text( $theme->description ?? $theme->sections['description'] ?? '' ),
		'screenshot'  => (string) ( $theme->screenshot_url ?? '' ),
		'version'     => (string) ( $theme->version ?? '' ),
		'rating'      => (float) ( $theme->rating ?? 0 ),
		'ratingCount' => (int) ( $theme->num_ratings ?? 0 ),
		/* translators: %s: Number of installations. */
		'installs'    => $installs ? sprintf( __( '%s+' ), number_format_i18n( $installs ) ) : '',
		/* translators: %s: Human-readable time difference. */
		'updated'     => $updated ? sprintf( __( '%s ago' ), human_time_diff( $updated ) ) : '',
		'requires'    => (string) ( $theme->requires ?? '' ),
		'requiresPhp' => (string) ( $theme->requires_php ?? '' ),
		'parent'      => (string) ( $theme->parent['name'] ?? '' ),
		'tags'        => (object) (array) ( $theme->tags ?? array() ),
		'url'         => (string) ( $theme->homepage ?? '' ),
		'previewUrl'  => (string) ( $theme->preview_url ?? '' ),
		'problem'     => $problem,
		'isInstalled' => $installed->exists(),
		'action'      => $problem && empty( $action['isActive'] ) ? null : $action,
		'livePreview' => wp_admin_app_get_theme_live_preview( $installed ),
	);
}

/**
 * Returns what the user can do with a theme of the directory.
 *
 * @param string   $slug      The slug.
 * @param string   $name      The name.
 * @param WP_Theme $installed The theme with this slug on the site, which may not exist.
 * @return array|null The action. See `ItemAction` in gutenberg/routes/admin-screen/directory/types.ts.
 */
function wp_admin_app_get_directory_theme_action( $slug, $name, $installed ) {
	$action = array(
		'plugin'   => null,
		'isActive' => false,
	);
	if ( ! $installed->exists() ) {
		return array(
			'type'  => 'install',
			'label' => _x( 'Install', 'theme' ),
			/* translators: %s: Theme name. */
			'name'  => sprintf( _x( 'Install %s', 'theme' ), $name ),
			'url'   => add_query_arg( '_wpnonce', wp_create_nonce( "install-theme_$slug" ), self_admin_url( "update.php?action=install-theme&theme=$slug" ) ),
		) + $action;
	}
	$is_network = is_multisite();
	if ( $is_network ? $installed->is_allowed( 'network' ) : get_stylesheet() === $slug ) {
		return array(
			'type'     => null,
			'label'    => $is_network ? _x( 'Network Enabled', 'theme' ) : _x( 'Active', 'theme' ),
			'name'     => null,
			'url'      => null,
			'isActive' => true,
		) + $action;
	}
	if ( ! current_user_can( $is_network ? 'manage_network_themes' : 'switch_themes' ) ) {
		return null;
	}
	return array(
		'type'  => 'activate',
		'label' => $is_network ? __( 'Network Enable' ) : __( 'Activate' ),
		/* translators: %s: Theme name. */
		'name'  => sprintf( $is_network ? _x( 'Network Enable %s', 'theme' ) : _x( 'Activate %s', 'theme' ), $name ),
		'url'   => $is_network
			? add_query_arg( '_wpnonce', wp_create_nonce( "enable-theme_$slug" ), network_admin_url( "themes.php?action=enable&theme=$slug" ) )
			: add_query_arg( '_wpnonce', wp_create_nonce( "switch-theme_$slug" ), admin_url( "themes.php?action=activate&stylesheet=$slug" ) ),
	) + $action;
}

/**
 * Returns the URL that shows an installed theme with the content of the site.
 *
 * @param WP_Theme $theme The theme.
 * @return string|null The URL, or null when there is no such preview.
 */
function wp_admin_app_get_theme_live_preview( $theme ) {
	if ( is_multisite() || ! $theme->exists() || get_stylesheet() === $theme->get_stylesheet() || ! current_user_can( 'edit_theme_options' ) || ! current_user_can( 'customize' ) ) {
		return null;
	}
	return $theme->is_block_theme()
		? add_query_arg( 'wp_theme_preview', $theme->get_stylesheet(), admin_url( 'site-editor.php' ) )
		: add_query_arg( 'return', rawurlencode( admin_url( 'theme-install.php', 'relative' ) ), wp_customize_url( $theme->get_stylesheet() ) );
}

/**
 * Opens the details of a plugin in the directory, for a link that leads to the page that WordPress
 * shows in a frame.
 */
function wp_admin_app_open_plugin_details() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- It only leads to another address.
	$slug = $_GET['plugin'] ?? '';
	if ( ! is_string( $slug ) || '' === $slug || 'document' !== ( $_SERVER['HTTP_SEC_FETCH_DEST'] ?? '' ) || ! wp_is_admin_app_screen( 'plugin-install.php' ) ) {
		return;
	}
	$args = array( 'plugin' => $slug );
	if ( isset( $_GET['section'] ) && is_string( $_GET['section'] ) ) {
		$args['section'] = $_GET['section'];
	}
	// phpcs:enable
	wp_safe_redirect( self_admin_url( 'plugin-install.php?' . http_build_query( wp_unslash( $args ) ) ) );
	exit;
}
add_action( 'install_plugins_pre_plugin-information', 'wp_admin_app_open_plugin_details', 0 );
