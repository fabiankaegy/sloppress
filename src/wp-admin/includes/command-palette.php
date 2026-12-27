<?php
/**
 * Command palette: the index of everything in the admin that has an address.
 *
 * The screens come from the admin menu. The sections and settings come from the layouts of
 * the settings screens, and from what plugins register with the Settings API. So nothing is
 * listed a second time. What a plugin draws itself can be added with wp_register_command().
 *
 * The posts, files and users of the site are not in here, because they can be many.
 * WP_REST_Admin_Search_Controller searches them.
 *
 * @package WordPress
 * @subpackage Administration
 * @since 7.3.0
 */

/** The name of the option with the screens on which the settings of plugins show. */
const WP_SETTINGS_SCREENS_OPTION = 'wp_settings_screens';

/**
 * Adds something to the command palette that opens an address.
 *
 * Call it on `admin_menu` or `admin_init`. The screens in the admin menu, and the fields from
 * the Settings API, are in the palette already. For what runs JavaScript instead, there is
 * `useCommand()` in `@wordpress/commands`.
 *
 *     wp_register_command( 'my-plugin/export', array(
 *         'label' => __( 'Export orders' ),
 *         'url'   => admin_url( 'admin.php?page=my-plugin&tab=export' ),
 *     ) );
 *
 * @since 7.3.0
 *
 * @global array[] $wp_admin_commands The registered commands, keyed by name.
 *
 * @param string $name The name, with the prefix of the plugin. Registering it again replaces it.
 * @param array  $args {
 *     The command.
 *
 *     @type string   $label      What it opens.
 *     @type string   $url        The address. `#setting=name` at the end marks the control with this
 *                                name or ID on the screen.
 *     @type string   $path       Optional. Where it is, such as "My Plugin › Tools".
 *     @type string[] $keywords   Optional. Other words that people search for.
 *     @type string   $capability Optional. Who gets it. Default 'manage_options'.
 * }
 */
function wp_register_command( $name, $args ) {
	global $wp_admin_commands;

	if ( empty( $args['label'] ) || empty( $args['url'] ) ) {
		_doing_it_wrong( __FUNCTION__, __( 'A command needs a label and a URL.' ), '7.3.0' );
		return;
	}
	$wp_admin_commands[ $name ] = $args + array(
		'path'       => '',
		'keywords'   => array(),
		'capability' => 'manage_options',
	);
}

/**
 * Returns the screens in the admin menu that the current user can open.
 *
 * @since 7.3.0
 *
 * @global array $menu    The admin menu.
 * @global array $submenu The screens in each menu.
 *
 * @return array[] The screens, in the order of the menu. See wp_get_command_index().
 */
function wp_get_menu_screens() {
	global $menu, $submenu;

	/**
	 * Extracts root-level text nodes from HTML string.
	 *
	 * @ignore
	 * @param string $label HTML string to extract text from.
	 * @return string Extracted text content, trimmed.
	 */
	$extract_root_text = static function ( string $label ): string {
		if ( '' === $label ) {
			return '';
		}

		$processor  = new WP_HTML_Tag_Processor( $label );
		$text_parts = array();
		$depth      = 0;

		while ( $processor->next_token() ) {
			$token_type = $processor->get_token_type();

			if ( '#text' === $token_type ) {
				if ( 0 === $depth ) {
					$text_parts[] = $processor->get_modifiable_text();
				}
				continue;
			}

			if ( '#tag' !== $token_type ) {
				continue;
			}

			if ( $processor->is_tag_closer() ) {
				if ( $depth > 0 ) {
					--$depth;
				}
				continue;
			}

			$token_name = $processor->get_tag();
			if ( $token_name && ! WP_HTML_Processor::is_void( $token_name ) ) {
				++$depth;
			}
		}

		return trim( implode( '', $text_parts ) );
	};

	// Many screens need the same capability, and plugins filter each check.
	$allowed    = array();
	$is_allowed = static function ( $capability ) use ( &$allowed ) {
		return $allowed[ $capability ] ??= current_user_can( $capability );
	};

	$menu_commands = array();
	if ( $menu ) {
		foreach ( $menu as $menu_item ) {
			if ( empty( $menu_item[0] ) || ! is_string( $menu_item[0] ) || ! empty( $menu_item[1] ) && ! $is_allowed( $menu_item[1] ) ) {
				continue;
			}

			$menu_label = $extract_root_text( $menu_item[0] );
			$menu_url   = '';
			$menu_slug  = $menu_item[2];

			if ( preg_match( '/\.php($|\?)/', $menu_slug ) || wp_http_validate_url( $menu_slug ) ) {
				$menu_url = $menu_slug;
			} else {
				$menu_url = WP_HTML_Decoder::decode_attribute( menu_page_url( $menu_slug, false ) );
			}

			if ( $menu_url ) {
				$menu_commands[] = array(
					'label' => $menu_label,
					'url'   => $menu_url,
					'name'  => $menu_slug,
					'menu'  => $menu_slug,
				);
			}

			if ( array_key_exists( $menu_slug, $submenu ) ) {
				foreach ( $submenu[ $menu_slug ] as $submenu_item ) {
					if ( empty( $submenu_item[0] ) || ! empty( $submenu_item[1] ) && ! $is_allowed( $submenu_item[1] ) ) {
						continue;
					}

					$submenu_label = $extract_root_text( $submenu_item[0] );
					$submenu_url   = '';
					$submenu_slug  = wp_remove_customizer_return( $submenu_item[2] );

					if ( preg_match( '/\.php($|\?)/', $submenu_slug ) || wp_http_validate_url( $submenu_slug ) ) {
						$submenu_url = $submenu_slug;
					} else {
						$submenu_url = WP_HTML_Decoder::decode_attribute( menu_page_url( $submenu_slug, false ) );
					}
					if ( $submenu_url ) {
						$menu_commands[] = array(
							'label'  => sprintf(
								/* translators: 1: Menu label, 2: Submenu label. */
								__( '%1$s > %2$s' ),
								$menu_label,
								$submenu_label
							),
							'url'    => $submenu_url,
							'name'   => $menu_slug . '-' . $submenu_slug,
							'parent' => $menu_label,
							'menu'   => $menu_slug,
							// Some plugins have all of the label in an element, for example to give it a color.
							'title'  => '' !== $submenu_label ? $submenu_label : trim( wp_strip_all_tags( $submenu_item[0] ) ),
						);
					}
				}
			}
		}
	}
	return $menu_commands;
}

/**
 * Removes the current screen from the address of the Customizer in the admin menu.
 *
 * The index is the same on all screens. Without this, the Customizer leads back to where someone came from.
 *
 * @since 7.3.0
 *
 * @param string $url The address, or the slug of any other screen.
 * @return string The address.
 */
function wp_remove_customizer_return( $url ) {
	return str_starts_with( $url, 'customize.php' ) ? remove_query_arg( 'return', $url ) : $url;
}

/**
 * Sends the index of the command palette, with the icons of the menus.
 *
 * It is a request of its own, so that the screens do not have to wait for it. The browser keeps it
 * until its version is another one. Only a screen of the admin has the menu, so this is not in the
 * REST API.
 *
 * @since 7.3.0
 */
function wp_send_command_index() {
	wp_send_json(
		array(
			'commands' => wp_get_command_index( wp_get_menu_screens() ),
			'icons'    => (object) wp_get_menu_icons(),
		),
		200,
		JSON_UNESCAPED_SLASHES
	);
}

/**
 * Returns a short text that is another one when the index of the command palette is.
 *
 * It is on every screen, so it only looks at what the index is made from, which is much faster.
 *
 * @since 7.3.0
 *
 * @global array   $menu              The admin menu.
 * @global array   $submenu           The screens in each menu.
 * @global array[] $wp_admin_commands The registered commands.
 *
 * @return string The version.
 */
function wp_get_command_index_version() {
	global $menu, $submenu, $wp_admin_commands;

	$get_parts = static function ( $item ) {
		$label = (string) ( $item[0] ?? '' );
		// The number of new comments or updates is in an element after the text, and not in the index.
		$text = trim( strstr( "$label<", '<', true ) );
		return array( '' === $text ? $label : $text, wp_remove_customizer_return( $item[2] ?? '' ), $item[6] ?? '' );
	};
	$user      = wp_get_current_user();
	return md5(
		wp_json_encode(
			array(
				array_map( $get_parts, $menu ),
				array_map( static fn ( $items ) => array_map( $get_parts, $items ), $submenu ),
				self_admin_url(),
				$user->ID,
				$user->allcaps,
				get_user_locale(),
				wp_get_wp_version(),
				get_option( 'active_plugins' ),
				is_multisite() ? array( get_site_option( 'active_sitewide_plugins' ), is_super_admin(), wp_list_pluck( get_blogs_of_user( $user->ID ), 'blogname' ) ) : null,
				get_stylesheet(),
				get_option( WP_SETTINGS_SCREENS_OPTION ),
				get_option( 'connected_apps_enabled' ),
				$wp_admin_commands,
			)
		)
	);
}

/**
 * Returns what the command palette can open, for the current user.
 *
 * @since 7.3.0
 *
 * @param array[] $screens The screens of the admin menu. See wp_get_menu_screens().
 * @return array[] {
 *     The items, in the order of the admin menu.
 *
 *     @type string $name     A name that stays the same.
 *     @type string $label    What it is called.
 *     @type string $url      The address.
 *     @type string $type     Either `screen`, `section`, `setting` or `command`.
 *     @type string $path     Optional. Where it is.
 *     @type string $menu     Optional. The slug of its menu, for the icon. See wp_get_menu_icons().
 *     @type string $keywords Optional. Other words that find it.
 *     @type string $about    Optional. A sentence whose words find it, after everything else.
 * }
 */
function wp_get_command_index( $screens ) {
	// These menus have several screens that are equally important, so the first one keeps its own name.
	$own_names = is_network_admin() ? array() : array( 'themes.php', 'options-general.php' );
	$items     = array();
	foreach ( $screens as $screen ) {
		$is_child = isset( $screen['parent'] );
		$label    = $is_child ? $screen['title'] : $screen['label'];
		$other    = '';
		if ( '' === $label ) {
			continue;
		}
		$url = $screen['url'];
		if ( $is_child ) {
			// The first screen of a menu has the address of the menu itself. "Posts" says enough about "All Posts".
			if ( isset( $items[ $url ] ) && ! in_array( $screen['menu'], $own_names, true ) ) {
				$other = $label;
				$label = $screen['parent'];
			}
			unset( $items[ $url ] );
		}
		$items[ $url ] = array_filter(
			array(
				'name'  => $screen['name'],
				'label' => $label,
				'url'   => $url,
				'type'  => 'screen',
				'path'  => $is_child && $screen['parent'] !== $label ? $screen['parent'] : '',
				'menu'  => $screen['menu'],
				'other' => $other,
			)
		);
	}

	$index            = array();
	$screen_words     = wp_get_screen_words();
	$settings_screens = get_option( WP_SETTINGS_SCREENS_OPTION, array() );
	foreach ( $items as $url => $item ) {
		$file  = str_contains( $url, '?' ) ? '' : basename( $url );
		$slug  = $file ? $file : ( wp_parse_args( wp_parse_url( $url, PHP_URL_QUERY ) )['page'] ?? '' );
		$words = array_filter( array( $item['other'] ?? '', $screen_words[ $slug ? $slug : strtok( basename( $url ), '?' ) ] ?? '' ) );
		if ( 'connected-apps' === $slug ) {
			$words[] = wp_admin_app_get_words_of_apps();
			$words   = array_filter( $words );
		}
		unset( $item['other'] );
		$index[] = $item + ( $words ? array( 'keywords' => implode( ', ', $words ) ) : array() );
		if ( $slug ) {
			try {
				array_push( $index, ...wp_get_layout_commands( $file, $item ), ...wp_get_registered_setting_commands( $slug, $item, $settings_screens ) );
			} catch ( Throwable $error ) {
				// Most likely, the code of a plugin. The other results have to work without its settings.
				error_log( "The command palette can not read the settings of $slug. $error" );
			}
		}
	}

	if ( wp_is_block_theme() && 'site' === wp_get_command_scope() && current_user_can( 'edit_theme_options' ) ) {
		$index[] = array(
			'name'  => 'core/edit-site/open-template-parts',
			'label' => __( 'Template parts' ),
			'url'   => admin_url( 'themes.php?page=templates&type=wp_template_part' ),
			'type'  => 'command',
			'path'  => __( 'Templates' ),
			'menu'  => 'themes.php',
		);
	}
	array_push( $index, ...wp_get_site_commands() );
	foreach ( $GLOBALS['wp_admin_commands'] ?? array() as $name => $command ) {
		if ( current_user_can( $command['capability'] ) ) {
			$index[] = array_filter(
				array(
					'name'     => $name,
					'label'    => $command['label'],
					'url'      => $command['url'],
					'type'     => 'command',
					'path'     => $command['path'],
					'keywords' => implode( ', ', (array) $command['keywords'] ),
				)
			);
		}
	}
	return $index;
}

/**
 * Returns which admin this is, because each has its own content.
 *
 * @since 7.3.0
 *
 * @return string Either `site`, `network`, or `user` for the personal dashboard in a network, which has no content.
 */
function wp_get_command_scope() {
	return is_network_admin() ? 'network' : ( is_user_admin() ? 'user' : 'site' );
}

/**
 * Returns the ways from one admin of a network to the others: the sites of the user, and the network.
 *
 * @since 7.3.0
 *
 * @return array[] The items. See wp_get_command_index().
 */
function wp_get_site_commands() {
	if ( ! is_multisite() ) {
		return array();
	}
	$scope = wp_get_command_scope();
	$items = array();
	if ( 'network' !== $scope && current_user_can( 'manage_network' ) ) {
		$items[] = array(
			'name'  => 'core/network-admin',
			'label' => __( 'Network Admin' ),
			'url'   => network_admin_url(),
			'type'  => 'command',
		);
	}
	foreach ( get_blogs_of_user( get_current_user_id() ) as $site ) {
		if ( 'site' === $scope && get_current_blog_id() === $site->userblog_id ) {
			continue;
		}
		$name    = html_entity_decode( $site->blogname, ENT_QUOTES, 'UTF-8' );
		$items[] = array(
			'name'     => "core/site/$site->userblog_id",
			'label'    => '' === $name ? $site->domain . $site->path : $name,
			'url'      => get_admin_url( $site->userblog_id ),
			'type'     => 'command',
			'path'     => __( 'My Sites' ),
			'keywords' => $site->domain . $site->path,
		);
	}
	return $items;
}

/**
 * Returns what the user can add with a text that finds nothing.
 *
 * @since 7.3.0
 *
 * @return array[] The labels, such as "Add Page", and the addresses.
 */
function wp_get_create_commands() {
	$commands = array();
	foreach ( 'site' === wp_get_command_scope() ? array( 'page', 'post' ) : array() as $name ) {
		$type = get_post_type_object( $name );
		if ( $type && $type->show_ui && current_user_can( $type->cap->create_posts ) ) {
			$commands[] = array(
				'label' => $type->labels->add_new_item,
				'url'   => admin_url( 'post-new.php?post_type=' . $name ),
			);
		}
	}
	return $commands;
}

/**
 * Returns what the current screen edits, so that the command palette can offer it again.
 *
 * @since 7.3.0
 *
 * @global string $pagenow The file of the screen.
 *
 * @return array|null The item, or null for other screens. See WP_REST_Admin_Search_Controller::get_item_schema().
 */
function wp_get_current_command_item() {
	global $pagenow;

	// phpcs:disable WordPress.Security.NonceVerification -- It only reads which item is open.
	switch ( $pagenow ) {
		case 'post.php':
			$post = get_post();
			return $post && 'auto-draft' !== $post->post_status ? WP_REST_Admin_Search_Controller::prepare_post( $post ) : null;
		case 'term.php':
			$term = get_term( absint( $_REQUEST['tag_ID'] ?? 0 ) );
			return $term instanceof WP_Term ? WP_REST_Admin_Search_Controller::prepare_term( $term ) : null;
		case 'user-edit.php':
			$user = get_userdata( absint( $_REQUEST['user_id'] ?? 0 ) );
			return $user ? WP_REST_Admin_Search_Controller::prepare_user( $user ) : null;
		case 'site-info.php':
		case 'site-users.php':
		case 'site-themes.php':
		case 'site-settings.php':
			$site = get_site( absint( $_REQUEST['id'] ?? 0 ) );
			return $site ? WP_REST_Admin_Search_Controller::prepare_site( $site ) : null;
	}
	// phpcs:enable
	return null;
}

/**
 * Returns the sections and settings of a screen of WordPress, from the layout of its form.
 *
 * @since 7.3.0
 *
 * @see wp_get_admin_app_form_layout()
 *
 * @param string $file   The name of the file, such as `options-general.php`.
 * @param array  $screen The item of the screen. See wp_get_command_index().
 * @return array[] The items.
 */
function wp_get_layout_commands( $file, $screen ) {
	if ( 'profile.php' === $file ) {
		$layout = wp_admin_app_get_user_form_layout( true );
	} elseif ( 'settings.php' === $file || str_starts_with( $file, 'options-' ) ) {
		$layout = wp_get_admin_app_form_layout( wp_admin_app_get_file_path( $file ) );
	}
	if ( empty( $layout['sections'] ) ) {
		return array();
	}

	$items = array();
	$words = wp_get_setting_words();
	$path  = wp_get_command_path( $screen );
	foreach ( $layout['sections'] as $section ) {
		$fields = array();
		foreach ( wp_flatten_layout_fields( $section['fields'] ) as $name ) {
			$field = ( $words[ $name ] ?? array() ) + ( $layout['fields'][ $name ] ?? array() );
			if ( empty( $field['label'] ) || ! ( $field['is_available'] ?? true ) ) {
				continue;
			}
			$fields[] = array_filter(
				array(
					'name'     => "$file#$name",
					'label'    => $field['label'],
					'url'      => "$file#setting=$name",
					'type'     => 'setting',
					'path'     => $path,
					'keywords' => $field['keywords'] ?? '',
					'about'    => html_entity_decode( "{$section['title']}. " . ( $field['description'] ?? '' ), ENT_QUOTES, 'UTF-8' ),
				)
			);
		}
		// A section with the name of its only setting would be the same result twice.
		if ( $fields && ! in_array( $section['title'], array_column( $fields, 'label' ), true ) ) {
			$items[] = array(
				'name'  => "$file#{$section['id']}",
				'label' => $section['title'],
				'url'   => "$file#setting=admin-app-section-{$section['id']}",
				'type'  => 'section',
				'path'  => $path,
				'about' => html_entity_decode( $section['description'], ENT_QUOTES, 'UTF-8' ),
			);
		}
		array_push( $items, ...$fields );
	}
	return $items;
}

/**
 * Returns where the settings of a screen are, such as "Settings › General".
 *
 * @since 7.3.0
 *
 * @param array $screen The item of the screen. See wp_get_command_index().
 * @return string The path.
 */
function wp_get_command_path( $screen ) {
	return implode( ' › ', array_filter( array( $screen['path'] ?? '', $screen['label'] ) ) );
}

/**
 * Returns the names of the fields in a section, without the pairs that show next to each other.
 *
 * @since 7.3.0
 *
 * @param array $fields The fields. See wp_get_admin_app_form_layout().
 * @return string[] The names.
 */
function wp_flatten_layout_fields( $fields ) {
	return array_merge( ...array_map( static fn ( $names ) => (array) $names, $fields ) );
}

/**
 * Returns the sections and settings that plugins registered for a screen with the Settings API.
 *
 * @since 7.3.0
 *
 * @see add_settings_section()
 *
 * @global array[] $wp_settings_sections The sections, keyed by the name of the settings page.
 * @global array[] $wp_settings_fields   The fields, keyed by the name of the page and the section.
 *
 * @param string   $slug             The file of the screen, or its slug in the admin menu.
 * @param array    $screen           The item of the screen. See wp_get_command_index().
 * @param string[] $settings_screens The slugs of screens, by the pages of the Settings API on them. See wp_remember_settings_screen().
 * @return array[] The items.
 */
function wp_get_registered_setting_commands( $slug, $screen, $settings_screens ) {
	global $wp_settings_sections, $wp_settings_fields;

	// The settings page of `options-general.php` is `general`. A plugin can have another name than its screen.
	$pages  = array( preg_replace( '/^options-(.+)\.php$/', '$1', $slug ) );
	$pages  = array_merge( $pages, array_keys( $settings_screens, $slug, true ) );
	$items  = array();
	$titles = array();
	foreach ( $pages as $page ) {
		foreach ( $wp_settings_sections[ $page ] ?? array() as $section ) {
			$titles[ $section['id'] ] = trim( wp_strip_all_tags( (string) $section['title'] ) );
		}
		foreach ( $wp_settings_fields[ $page ] ?? array() as $section => $fields ) {
			foreach ( $fields as $field ) {
				$label = trim( wp_strip_all_tags( (string) $field['title'] ) );
				if ( '' === $label ) {
					continue;
				}
				$target  = $field['args']['label_for'] ?? $field['id'];
				$items[] = array(
					'name'  => "$slug#$target",
					'label' => html_entity_decode( $label, ENT_QUOTES, 'UTF-8' ),
					'url'   => "{$screen['url']}#setting=" . rawurlencode( $target ),
					'type'  => 'setting',
					'path'  => wp_get_command_path( $screen ),
					'about' => html_entity_decode( $titles[ $section ] ?? '', ENT_QUOTES, 'UTF-8' ),
				);
			}
		}
	}
	return $items;
}

/**
 * Remembers on which screen the settings of a plugin show.
 *
 * A field of the Settings API has a name for its page, which is not always the one of the screen. Only
 * do_settings_sections() knows both, so the palette has these settings after the screen was open once.
 *
 * @since 7.3.0
 *
 * @global string $plugin_page The slug of the screen.
 *
 * @param string $page The name of the page in the Settings API.
 */
function wp_remember_settings_screen( $page ) {
	global $plugin_page;

	if ( ! $plugin_page || $page === $plugin_page || ! did_action( 'admin_head' ) ) {
		return;
	}
	$screens = get_option( WP_SETTINGS_SCREENS_OPTION, array() );
	if ( ( $screens[ $page ] ?? '' ) !== $plugin_page ) {
		$screens[ $page ] = $plugin_page;
		update_option( WP_SETTINGS_SCREENS_OPTION, $screens, false );
	}
}

/**
 * Returns the icons of the admin menu, so that the command palette has the same ones.
 *
 * @since 7.3.0
 *
 * @see _wp_menu_output()
 *
 * @global array $menu The admin menu.
 *
 * @return string[] The icons, keyed by the slug of the menu. An icon is the markup of an SVG, a class of
 *                  Dashicons, or an address.
 */
function wp_get_menu_icons() {
	global $menu;

	$icons = array();
	foreach ( $menu as $item ) {
		$icon = $item[6] ?? '';
		$name = WP_Icons_Registry::get_instance()->get_admin_icon_name_for_dashicon( $icon ) ?? $icon;
		if ( wp_is_valid_icon_name( $name ) ) {
			$icon = wp_get_icon( $name );
		}
		if ( ! empty( $icon ) && ! in_array( $icon, array( 'none', 'div' ), true ) ) {
			$icons[ $item[2] ] = $icon;
		}
	}
	return $icons;
}

/**
 * Returns other words that people use for the screens of WordPress.
 *
 * @since 7.3.0
 *
 * @return string[] The words, with commas between them, by the file of the screen.
 */
function wp_get_screen_words() {
	return array(
		'index.php'                => __( 'start, overview' ),
		'update-core.php'          => __( 'upgrade, version' ),
		'post-new.php'             => __( 'new, create, write' ),
		'upload.php'               => __( 'images, photos, files, videos' ),
		'media-new.php'            => __( 'upload, new, images, photos, files' ),
		'edit-comments.php'        => __( 'spam, moderation, replies' ),
		'themes.php'               => __( 'design, change theme' ),
		'site-editor.php'          => __( 'site editor, design, header, footer, colors, fonts' ),
		'styles'                   => __( 'site editor, design, colors, fonts, style book' ),
		'templates'                => __( 'site editor, header, footer, layout' ),
		'patterns'                 => __( 'reusable blocks, sections, components' ),
		'navigation'               => __( 'menus, links' ),
		'font-library.php'         => __( 'typography, Google Fonts' ),
		'app-permissions'          => __( 'AI, agents, MCP, abilities, limits, assistant, bot' ),
		'connected-apps'           => __( 'OAuth, tokens, agents, integrations, API access' ),
		'site-facts'               => __( 'phone number, price, address, live values' ),
		'options-connectors.php'   => __( 'API keys, AI' ),
		'widgets.php'              => __( 'sidebar, footer' ),
		'nav-menus.php'            => __( 'navigation, links' ),
		'customize.php'            => __( 'design, colors, fonts' ),
		'plugins.php'              => __( 'extensions, turn off, deactivate' ),
		'plugin-install.php'       => __( 'new, install, upload, extensions' ),
		'theme-install.php'        => __( 'new, install, upload' ),
		'users.php'                => __( 'people, accounts, roles, team' ),
		'user-new.php'             => __( 'new, create, invite, people, account' ),
		'profile.php'              => __( 'my account, my name, my email' ),
		'import.php'               => __( 'move, migrate' ),
		'export.php'               => __( 'backup, download, move, migrate' ),
		'site-health.php'          => __( 'status, PHP version, server, debug, problems' ),
		'erase-personal-data.php'  => __( 'GDPR, delete' ),
		'export-personal-data.php' => __( 'GDPR, download' ),
		'options-permalink.php'    => __( 'URL, slug' ),
		'options-discussion.php'   => __( 'comments' ),
		'options-reading.php'      => __( 'homepage' ),
	);
}

/**
 * Returns the words for the settings of WordPress, where the layout of the screen is not enough.
 *
 * A setting needs a `label` here when its form has the only one, or when that one says too little
 * without the rest of the screen. `keywords` are the words that people use for it. A setting with
 * `is_available` set to false is not on the screen of this site.
 *
 * @since 7.3.0
 *
 * @return array[] The words, keyed by the name of the field.
 */
function wp_get_setting_words() {
	$is_single = ! is_multisite();
	/** This filter is documented in wp-admin/options.php */
	$has_email = $is_single && apply_filters( 'enable_post_by_email_configuration', true );
	/** This filter is documented in wp-admin/options.php */
	$has_services = $is_single && '1' === get_option( 'blog_public' ) && apply_filters( 'enable_update_services_configuration', true );
	$is_old       = get_site_option( 'initial_db_version' ) < 32453;
	$has_folder   = $is_single && ( get_option( 'upload_url_path' ) || ! in_array( get_option( 'upload_path' ), array( 'wp-content/uploads', '' ), true ) );

	return array(
		// General.
		'blogname'                      => array( 'keywords' => __( 'name of the site' ) ),
		'blogdescription'               => array(
			'label'    => __( 'Tagline' ),
			'keywords' => __( 'site description, slogan, subtitle' ),
		),
		'site-logo-section'             => array( 'is_available' => current_theme_supports( 'custom-logo' ) || wp_is_block_theme() ),
		'site-icon-section'             => array( 'keywords' => __( 'favicon, browser tab, app icon' ) ),
		'siteurl'                       => array(
			'keywords'     => __( 'URL, domain' ),
			'is_available' => $is_single,
		),
		'home'                          => array(
			'keywords'     => __( 'URL, domain' ),
			'is_available' => $is_single,
		),
		'new_admin_email'               => array( 'keywords' => __( 'admin email, notifications' ) ),
		'login_only_with'               => array(
			'label'        => __( 'Ways to log in' ),
			'keywords'     => __( 'single sign-on, SSO, password, login' ),
			// As in wp_login_setting_row().
			'is_available' => null !== wp_get_only_login_method() || array_filter( wp_get_login_methods(), static fn( $method ) => ! $method['is_hidden'] ),
		),
		'users_can_register'            => array(
			'label'        => __( 'Anyone can register' ),
			'keywords'     => __( 'registration, sign up, membership, new accounts' ),
			'is_available' => $is_single,
		),
		'default_role'                  => array(
			'keywords'     => __( 'default role' ),
			'is_available' => $is_single,
		),
		'WPLANG'                        => array( 'keywords' => __( 'locale, translation' ) ),
		'timezone_string'               => array(
			'label'    => __( 'Timezone' ),
			'keywords' => __( 'time zone, UTC, local time, clock' ),
		),
		'start_of_week'                 => array( 'keywords' => __( 'first day of the week, calendar' ) ),
		'date_format'                   => array( 'label' => __( 'Date Format' ) ),
		'time_format'                   => array(
			'label'    => __( 'Time Format' ),
			'keywords' => __( '24 hours, am, pm' ),
		),

		// Writing.
		'default_link_category'         => array( 'is_available' => (bool) get_option( 'link_manager_enabled' ) ),
		'use_smilies'                   => array( 'is_available' => $is_old ),
		'use_balanceTags'               => array( 'is_available' => $is_old ),
		'mailserver_url'                => array( 'is_available' => $has_email ),
		'mailserver_port'               => array(
			'label'        => __( 'Port of the mail server' ),
			'is_available' => $has_email,
		),
		'mailserver_login'              => array(
			'label'        => __( 'Login name for the mail server' ),
			'is_available' => $has_email,
		),
		'mailserver-pass-wrap'          => array(
			'label'        => __( 'Password for the mail server' ),
			'is_available' => $has_email,
		),
		'default_email_category'        => array( 'is_available' => $has_email ),
		'ping_sites'                    => array( 'is_available' => $has_services ),

		// Reading.
		'show_on_front'                 => array(
			'label'    => __( 'Your homepage displays' ),
			'keywords' => __( 'front page, home page, static page, latest posts' ),
		),
		'page_on_front'                 => array( 'keywords' => __( 'front page, home page' ) ),
		'page_for_posts'                => array( 'keywords' => __( 'blog page' ) ),
		'posts_per_page'                => array( 'keywords' => __( 'posts per page, number of posts' ) ),
		'posts_per_rss'                 => array( 'keywords' => __( 'RSS' ) ),
		'rss_use_excerpt'               => array(
			'label'    => __( 'For each post in a feed, include' ),
			'keywords' => __( 'RSS, full text, excerpt' ),
		),
		'blog_public'                   => array(
			'label'    => __( 'Search engine visibility' ),
			'keywords' => __( 'Google, SEO, noindex, robots, hide the site' ),
		),

		// Discussion.
		'default_comment_status'        => array( 'keywords' => __( 'turn off comments, disable comments' ) ),
		'comments_notify'               => array( 'label' => __( 'Email me when anyone posts a comment' ) ),
		'moderation_notify'             => array( 'label' => __( 'Email me when a comment is held for moderation' ) ),
		'wp_notes_notify'               => array( 'label' => __( 'Email me when anyone posts a note' ) ),
		'default_comments_page'         => array( 'label' => __( 'Page of comments to show first' ) ),
		'thread_comments'               => array( 'keywords' => __( 'threaded, nested comments' ) ),
		'moderation_keys'               => array( 'keywords' => __( 'spam, blocked words, moderation' ) ),
		'disallowed_keys'               => array( 'keywords' => __( 'spam, blocked words, blocklist' ) ),
		'show_avatars'                  => array( 'keywords' => __( 'Gravatar, profile pictures' ) ),
		'avatar_rating'                 => array( 'label' => __( 'Maximum rating of avatars' ) ),
		'avatar_default'                => array( 'keywords' => __( 'Gravatar, profile picture' ) ),

		// Media.
		'thumbnail_size_w'              => array( 'keywords' => __( 'image size' ) ),
		'medium_size_w'                 => array( 'keywords' => __( 'image size' ) ),
		'large_size_w'                  => array( 'keywords' => __( 'image size' ) ),
		'upload_path'                   => array(
			'label'        => __( 'Store uploads in this folder' ),
			'is_available' => $has_folder,
		),
		'upload_url_path'               => array(
			'label'        => __( 'Full URL path to files' ),
			'is_available' => $has_folder,
		),
		'uploads_use_yearmonth_folders' => array( 'is_available' => $is_single ),

		// Permalinks.
		'selection'                     => array(
			'label'    => __( 'Permalink structure' ),
			'keywords' => __( 'URL, slug, pretty links, address of posts' ),
		),
		'permalink_structure'           => array( 'label' => __( 'Custom permalink structure' ) ),
		'category_base'                 => array(
			'label'    => __( 'Category base' ),
			'keywords' => __( 'URL, permalink' ),
		),
		'tag_base'                      => array(
			'label'    => __( 'Tag base' ),
			'keywords' => __( 'URL, permalink' ),
		),

		// Privacy.
		'page_for_privacy_policy'       => array(
			'label'    => __( 'Privacy policy page' ),
			'keywords' => __( 'GDPR, personal data' ),
		),

		// Profile.
		'user_login'                    => array( 'label' => __( 'Username' ) ),
		'first_name'                    => array( 'label' => __( 'First Name' ) ),
		'last_name'                     => array( 'label' => __( 'Last Name' ) ),
		'nickname'                      => array( 'label' => __( 'Nickname' ) ),
		'display_name'                  => array( 'keywords' => __( 'name of the author' ) ),
		'email'                         => array( 'label' => __( 'Your email' ) ),
		'url'                           => array( 'label' => __( 'Your website' ) ),
		'user-profile-picture'          => array(
			'label'    => __( 'Profile Picture' ),
			'keywords' => __( 'avatar, Gravatar, photo' ),
		),
		'description'                   => array( 'keywords' => __( 'bio' ) ),
		'locale'                        => array(
			'label'        => __( 'Language of your admin' ),
			'keywords'     => __( 'locale, translation' ),
			'is_available' => (bool) get_available_languages(),
		),
		'user-admin-color-wrap'         => array(
			'label'    => __( 'Administration Color Scheme' ),
			'keywords' => __( 'dark mode, theme, colors' ),
		),
		'syntax_highlighting'           => array( 'label' => __( 'Syntax Highlighting' ) ),
		'admin_bar_front'               => array( 'keywords' => __( 'admin bar' ) ),
		'user-pass1-wrap'               => array(
			'label'    => __( 'New Password' ),
			'keywords' => __( 'change password' ),
		),
		'user-sessions-wrap'            => array(
			'label'    => __( 'Sessions' ),
			'keywords' => __( 'log out everywhere, devices' ),
		),

		// Network.
		'registration'                  => array(
			'label'    => __( 'Allow new registrations' ),
			'keywords' => __( 'sign up, membership, new sites' ),
		),
		'upload_filetypes'              => array(
			'label'    => __( 'Upload file types' ),
			'keywords' => __( 'extensions' ),
		),
	);
}

/**
 * Enqueues the command palette, with what it needs to know on this screen.
 *
 * @since 7.3.0
 *
 * @see wp_enqueue_command_palette_assets()
 * @see wp_send_command_index() for what is in the admin menu and in the settings.
 *
 * @global array $menu The admin menu.
 */
function wp_enqueue_command_palette_with_index() {
	global $menu;

	$scope                    = wp_get_command_scope();
	$command_palette_settings = array( 'scope' => $scope );
	if ( $menu ) {
		$command_palette_settings += array(
			'index'          => array(
				'url'     => self_admin_url( 'admin.php?action=wp-command-index' ),
				'version' => wp_get_command_index_version(),
			),
			'create'         => wp_get_create_commands(),
			'changeValueUrl' => 'site' === $scope && current_user_can( 'edit_posts' ) ? admin_url( 'admin.php?page=change-value' ) : null,
			'current'        => wp_get_current_command_item(),
			// The sites of a network can share the storage of the browser.
			'recents'        => 'wp-recent-' . get_current_user_id() . ( 'site' !== $scope ? "-$scope" : ( is_multisite() ? '-' . get_current_blog_id() : '' ) ),
		);
	}

	wp_enqueue_script( 'wp-commands' );
	// Prefetched from the login screen by wp_prefetch_admin_assets(), which needs updating if this changes.
	wp_enqueue_style( 'wp-commands' );
	wp_enqueue_script( 'wp-core-commands' );

	// The admin app runs a script with this ID again when it is different on the next screen.
	wp_scripts()->add_data(
		'wp-core-commands',
		'data',
		sprintf(
			'( ( palette, settings ) => { palette.settings = settings; palette.onSettings?.( settings ); } )( window.wpCommandPalette ??= {}, %s );',
			wp_json_encode( $command_palette_settings, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES )
		)
	);
	wp_add_inline_script( 'wp-core-commands', 'wp.coreCommands.initializeCommandPalette( wpCommandPalette.settings );' );
}

/**
 * Prints the script that shows the command palette before its own scripts are there, and runs these after the page.
 *
 * The palette needs the data of the site and some libraries that nothing else on a screen needs. So its scripts are in
 * a template at the end of the page. They run when the browser has nothing else to do, or when someone gets close to
 * the search or uses the shortcut.
 *
 * This is in the head, so that a click or the shortcut works as soon as the toolbar shows. An error can replace a page
 * that is past its head, and has it below the toolbar.
 *
 * Someone who is faster than the scripts gets an empty panel to type in, which looks like the one in `panel.tsx` of
 * `@wordpress/commands`. The palette continues with the text.
 *
 * @since 7.3.0
 */
function wp_print_command_palette_loader() {
	if ( ! wp_script_is( 'wp-core-commands', 'enqueued' ) || has_action( 'admin_print_footer_scripts', 'wp_print_command_palette_scripts' ) ) {
		return;
	}
	add_action( 'admin_print_footer_scripts', 'wp_print_command_palette_scripts', 9 );
	$panel  = sprintf(
		'<div class="commands-command-menu__backdrop"></div>
		<div class="commands-command-menu" role="dialog" aria-modal="true" aria-label="%1$s"><div class="commands-command-menu__container">
			<div class="commands-command-menu__header"><span class="commands-command-menu__header-search-icon">%2$s</span><input cmdk-input type="text" autocomplete="off" spellcheck="false" aria-label="%3$s" placeholder="%3$s"></div>
			<div cmdk-list></div>
			<div class="commands-command-menu__footer">&nbsp;</div>
		</div></div>',
		esc_attr__( 'Command palette' ),
		wp_get_icon( 'core/search' ),
		esc_attr__( 'Search content, settings and actions' )
	);
	$script = <<<'JS'
		( ( html ) => {
			const opener = '#wp-admin-bar-command-palette';
			const isApple = /Mac|iP(hone|ad)/.test( navigator.platform );
			let early;
			const show = ( isByPointer ) => {
				const focused = document.activeElement;
				const element = document.createElement( 'div' );
				element.innerHTML = html;
				isByPointer && element.childNodes.forEach( ( child ) => child.classList.add( 'is-by-pointer' ) );
				document.body.append( element );
				const input = element.querySelector( 'input' );
				early = { input, isByPointer, close: () => {
					early = undefined;
					element.remove();
					focused?.focus();
				} };
				element.addEventListener( 'compositionstart', () => ( early.isComposing = true ) );
				element.addEventListener( 'compositionend', () => ( early.isComposing = false ) );
				element.addEventListener( 'keydown', ( event ) => {
					event.stopPropagation();
					if ( event.key === 'Escape' && ! event.isComposing ) {
						early.close();
					} else if ( event.key === 'Tab' ) {
						event.preventDefault();
					}
				} );
				element.firstChild.addEventListener( 'click', early.close );
				input.focus();
			};
			const onUse = ( event ) => {
				const isUse = event.type === 'click'
					? event.target.closest( opener )
					: event.key?.toLowerCase() === 'k' && ( isApple ? event.metaKey : event.ctrlKey ) && ! event.shiftKey && ! event.altKey;
				if ( isUse && ! event.defaultPrevented ) {
					event.preventDefault();
					event.stopPropagation();
					if ( early ) {
						early.close();
					} else {
						// A click with the keys has no position.
						show( event.type === 'click' && event.detail > 0 );
						palette.load();
					}
				}
			};
			const onApproach = ( event ) => event.target.closest?.( opener ) && palette.load();
			const listen = ( method ) => {
				[ 'keydown', 'click' ].forEach( ( type ) => document[ method ]( type, onUse, true ) );
				[ 'pointerover', 'focusin' ].forEach( ( type ) => document[ method ]( type, onApproach ) );
			};

			const run = async () => {
				await window.wpAdminAppListeners.run( document.querySelector( 'template.wp-command-palette-scripts' ) );
				if ( ! window.wp?.coreCommands ) {
					// It did not load, so the shortcut belongs to the browser again.
					listen( 'removeEventListener' );
					early?.close();
				}
			};

			let loading;
			const palette = window.wpCommandPalette = {
				sources: new Set(),
				load: () => loading ??= new Promise( ( resolve ) => {
					if ( document.readyState === 'loading' ) {
						document.addEventListener( 'DOMContentLoaded', resolve );
					} else {
						resolve();
					}
				} ).then( run ),
				takeOver: ( open ) => {
					if ( early?.isComposing ) {
						early.input.addEventListener( 'compositionend', () => setTimeout( palette.takeOver, 0, open ), { once: true } );
						return;
					}
					listen( 'removeEventListener' );
					if ( early ) {
						const { input, isByPointer } = early;
						early.close();
						open( input.value, isByPointer );
					}
				},
			};
			listen( 'addEventListener' );
			// Safari has no idle callbacks.
			window.addEventListener( 'load', () => window.requestIdleCallback ? requestIdleCallback( palette.load ) : setTimeout( palette.load, 500 ) );
		} )( %s );
	JS;
	wp_print_inline_script_tag(
		str_replace( '%s', wp_json_encode( preg_replace( '/>\s+</', '><', $panel ), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ), $script ),
		array( 'id' => 'wp-command-palette-loader' )
	);
}

/**
 * Keeps the scripts that only the command palette needs from running with the page.
 *
 * A script of a plugin that adds commands waits with it. What any other script on the page depends on is printed as
 * always. It has to run right before the scripts of the footer.
 *
 * @since 7.3.0
 */
function wp_print_command_palette_scripts() {
	$scripts = wp_scripts();
	$waiting = array( 'wp-commands', 'wp-core-commands' );
	if ( ! in_array( 'wp-core-commands', $scripts->queue, true ) || in_array( 'wp-core-commands', $scripts->done, true ) ) {
		return;
	}
	foreach ( $scripts->queue as $handle ) {
		if ( ! in_array( $handle, $scripts->done, true ) && _wp_script_adds_commands( $handle ) ) {
			$waiting[] = $handle;
		}
	}
	wp_dequeue_script( $waiting );

	add_action(
		'admin_print_footer_scripts',
		static function () use ( $scripts, $waiting ) {
			$done = $scripts->done;
			// Browsers do not run what is in a template.
			echo '<template class="wp-command-palette-scripts">';
			$scripts->do_items( $waiting );
			echo "</template>\n";
			// A script that is printed after this still gets what it needs.
			$scripts->done = $done;
		},
		11
	);
}

/**
 * Checks whether a script is one of a plugin that depends on the command palette, itself or through others of plugins.
 *
 * The editor depends on the palette too, but who uses the editor does something on the screen.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $handle The handle of the script.
 * @return bool Whether it does.
 */
function _wp_script_adds_commands( $handle ) {
	$script = wp_scripts()->registered[ $handle ] ?? null;
	if ( ! $script || preg_match( '#^/wp-(admin|includes)/#', (string) $script->src ) ) {
		return false;
	}
	return array_intersect( array( 'wp-commands', 'wp-core-commands' ), $script->deps )
		|| array_any( $script->deps, '_wp_script_adds_commands' );
}
