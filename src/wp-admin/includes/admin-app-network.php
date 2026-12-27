<?php
/**
 * Admin app: the screens of the network admin, and of the user admin.
 *
 * Both load many files of the site admin, which work the same there. This has what is only
 * in the network admin: its lists, its forms, and what the network needs for itself.
 *
 * @see gutenberg/routes/admin-screen/network/
 *
 * @package WordPress
 * @subpackage Administration
 */

use Dom\Element;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The names of the DOM.

/** The files that the network admin has itself, although some have the name of one of a site. */
const WP_ADMIN_APP_NETWORK_FILES = array(
	'settings.php',
	'site-info.php',
	'site-new.php',
	'site-settings.php',
	'site-themes.php',
	'site-users.php',
	'sites.php',
	'themes.php',
	'upgrade.php',
	'user-new.php',
	'users.php',
);

/** The files of a site that the network admin loads. */
const WP_ADMIN_APP_NETWORK_SITE_FILES = array(
	'about.php',
	'contribute.php',
	'credits.php',
	'freedoms.php',
	'index.php',
	'plugin-editor.php',
	'plugin-install.php',
	'plugins.php',
	'privacy.php',
	'profile.php',
	'theme-editor.php',
	'theme-install.php',
	'update-core.php',
	'update.php',
	'user-edit.php',
);

/** The files of a site that the user admin loads. */
const WP_ADMIN_APP_USER_FILES = array(
	'about.php',
	'contribute.php',
	'credits.php',
	'freedoms.php',
	'index.php',
	'privacy.php',
	'profile.php',
	'user-edit.php',
);

/**
 * Returns the screens of the current admin.
 *
 * @param array[] $screens The screens of a site. See wp_get_admin_app_screens().
 * @return array[] The screens of the network admin, of the user admin, or of the site.
 */
function wp_admin_app_get_current_admin_screens( $screens ) {
	if ( is_user_admin() ) {
		return array_intersect_key( $screens, array_flip( WP_ADMIN_APP_USER_FILES ) );
	}
	if ( ! is_network_admin() ) {
		return $screens;
	}
	return array_intersect_key( $screens, array_flip( WP_ADMIN_APP_NETWORK_SITE_FILES ) )
		+ array_fill_keys( WP_ADMIN_APP_NETWORK_FILES, array() )
		+ array( 'setup.php' => $screens['network.php'] );
}

/**
 * Returns the path of the file that a screen comes from.
 *
 * @param string $file The name of the file in the current admin, such as `users.php`.
 * @return string The path in `wp-admin`, such as `network/users.php` in the network admin.
 */
function wp_admin_app_get_file_path( $file ) {
	if ( ! is_network_admin() ) {
		return $file;
	}
	if ( 'setup.php' === $file ) {
		return 'network.php';
	}
	return in_array( $file, WP_ADMIN_APP_NETWORK_FILES, true ) ? "network/$file" : $file;
}

/**
 * Returns what the app does differently from the table on a screen of the network admin.
 *
 * @param string $file The path of the file, such as `network/users.php`.
 * @return array|null The configuration, or null when there is none. See wp_admin_app_get_list_config().
 */
function wp_admin_app_get_network_list_config( $file ) {
	$themes = array(
		'run'        => array( 'enable', 'disable', 'enable-auto-update', 'disable-auto-update' ),
		'hidden'     => array(),
		'rows'       => 'tr:has(> .check-column)',
		'itemType'   => 'theme',
		'order'      => array( 'description', 'version', 'author', 'auto-updates' ),
		'columns'    => array(
			'version' => array( 'label' => __( 'Version' ) ),
			'author'  => array( 'label' => __( 'Author' ) ),
		),
		'styles'     => array( 'description' => array( 'width' => '45%' ) ),
		'prepare'    => 'wp_admin_app_prepare_network_theme_row',
		/* translators: %s: Number of themes. */
		'itemLabels' => _n_noop( '%s theme', '%s themes' ),
	);

	switch ( $file ) {
		case 'network/sites.php':
			return array(
				'run'        => array( 'activate', 'deactivate', 'archive', 'unarchive', 'spam', 'unspam', 'delete' ),
				'hidden'     => array(),
				'aliases'    => array( 'notspam' => 'unspam' ),
				'confirm'    => array(
					'archive'    => __( 'Archiving a site makes the site unavailable to its users and visitors. This is a reversible action.' ),
					'deactivate' => __( 'Flagging a site for deletion makes the site unavailable to its users and visitors. This is a reversible action. A super admin can permanently delete the site at a later date.' ),
					'spam'       => __( 'Marking a site as spam makes the site unavailable to its users and visitors. This is a reversible action.' ),
					'delete'     => __( 'Deleting a site is a permanent action that cannot be undone. This will delete the entire site and its uploads directory.' ),
				),
				// The one of the table opens a page that asks first.
				'forms'      => array(
					'delete' => array(
						'url'    => 'sites.php?action=delete_sites',
						'method' => 'post',
						'fields' => array(
							array( 'action', 'delete_sites' ),
							array( '_wpnonce', wp_create_nonce( 'ms-delete-sites' ) ),
						),
						'name'   => 'site_ids[]',
					),
				),
				'order'      => array( 'status', 'users', 'lastupdated', 'registered' ),
				'columns'    => array( 'status' => array( 'label' => __( 'Status' ) ) ),
				'styles'     => array( 'status' => array( 'minWidth' => '160px' ) ),
				'titleLabel' => __( 'Site' ),
				'prepare'    => 'wp_admin_app_prepare_site_row',
				/* translators: %s: Number of sites. */
				'itemLabels' => _n_noop( '%s site', '%s sites' ),
			);
		case 'network/users.php':
			return array(
				'run'        => array( 'spam', 'unspam' ),
				'open'       => array( 'delete' ),
				'hidden'     => array(),
				'aliases'    => array( 'notspam' => 'unspam' ),
				'merged'     => array( 'name' ),
				'order'      => array( 'email', 'status', 'blogs', 'registered' ),
				'columns'    => array( 'status' => array( 'label' => __( 'Status' ) ) ),
				'styles'     => array( 'status' => array( 'minWidth' => '120px' ) ),
				'titleLabel' => __( 'Name' ),
				'prepare'    => 'wp_admin_app_prepare_network_user_row',
				/* translators: %s: Number of users. */
				'itemLabels' => _n_noop( '%s person', '%s people' ),
			);
		case 'network/themes.php':
			return array( 'keep' => true ) + $themes;
		case 'network/site-themes.php':
			return array(
				'description' => __( 'The themes that only this site can use. Those that are enabled for the network are not here.' ),
				'views'       => array(
					'name'  => 'theme_status',
					'label' => __( 'Status' ),
				),
			) + $themes;
		case 'network/site-users.php':
			return array(
				'run'        => array( 'remove' ),
				'hidden'     => array(),
				'merged'     => array( 'name' ),
				'titleLabel' => __( 'Name' ),
				'confirm'    => array( 'remove' => __( 'The user can no longer log in to this site. Their account and what they wrote stay.' ) ),
				'views'      => array(
					'name'  => 'role',
					'label' => __( 'Role' ),
				),
				// What plugins add after the list, and the forms.
				'side'       => '.wrap > form:has(.wp-list-table) ~ :not(script)',
				'sideTitle'  => __( 'Add user' ),
				'prepare'    => 'wp_admin_app_prepare_user_row',
				/* translators: %s: Number of users. */
				'itemLabels' => _n_noop( '%s person', '%s people' ),
			);
	}
	return null;
}

/**
 * Prepares the row of a site: the title is the name of the site, and not its address.
 *
 * @param array   $row     The row.
 * @param Element $element The table row.
 * @return array The row.
 */
function wp_admin_app_prepare_site_row( $row, $element ) {
	$title = $element->querySelector( '.column-primary' );
	$name  = (string) $title?->getAttribute( 'aria-label' );
	$args  = array();
	parse_str( (string) wp_parse_url( $row['actions']['edit']['href'] ?? $row['href'] ?? '', PHP_URL_QUERY ), $args );
	$site = get_site( $args['id'] ?? $row['id'] );
	if ( ! $site ) {
		return $row;
	}

	$address       = WP_Admin_App_Screen::get_text( $title->querySelector( 'strong a' ) );
	$row['id']     = (string) $site->blog_id;
	$row['title']  = '' !== $name ? $name : $address;
	$row['detail'] = $row['title'] === $address ? '' : $address;

	$labels = array(
		'main'     => __( 'Main' ),
		'archived' => __( 'Archived' ),
		'spam'     => _x( 'Spam', 'site' ),
		'deleted'  => __( 'Flagged for Deletion' ),
		'mature'   => __( 'Mature' ),
	);
	$states = array();
	foreach ( $labels as $state => $label ) {
		if ( 'main' === $state ? is_main_site( $site->id ) : (int) $site->$state ) {
			$states[ $state ] = $label;
		}
	}
	// A plugin can have its own.
	foreach ( $element->querySelectorAll( '.post-state' ) as $state ) {
		$label = trim( WP_Admin_App_Screen::get_text( $state ), wp_get_list_item_separator() );
		if ( ! in_array( $label, $labels, true ) ) {
			$states[ sanitize_title( $label ) ] = $label;
		}
	}
	$row['states'] = wp_admin_app_get_row_states( $states );

	$row['cells']['status'] = (int) $site->public ? esc_html_x( 'Public', 'site' ) : esc_html_x( 'Not public', 'site' );
	foreach ( $row['actions'] as $id => $action ) {
		// The app asks by itself. The page that asks checks the nonce of the action, so the link has it.
		$row['actions'][ $id ]['href'] = preg_replace( '/([?&])action=confirm&action2=/', '$1action=', (string) $action['href'] );
	}
	return $row;
}

/**
 * Returns the states of a row, such as "Archived".
 *
 * @param string[] $states The labels, by name.
 * @return array[] The `id` and the `label` of each.
 */
function wp_admin_app_get_row_states( $states ) {
	return array_map(
		static fn( $id, $label ) => array(
			'id'    => (string) $id,
			'label' => $label,
		),
		array_keys( $states ),
		$states
	);
}

/**
 * Prepares the row of a user of the network.
 *
 * @param array   $row     The row.
 * @param Element $element The table row.
 * @return array The row.
 */
function wp_admin_app_prepare_network_user_row( $row, $element ) {
	$row = wp_admin_app_prepare_user_row( $row, $element );
	// Super admins have no checkbox with their ID.
	$login = WP_Admin_App_Screen::get_text( $element->querySelector( '.column-username strong > a' ) );
	$user  = is_numeric( $row['id'] ) ? get_userdata( (int) $row['id'] ) : get_user_by( 'login', $login );
	if ( ! $user ) {
		return $row;
	}
	// The status has the rest.
	$row['detail']  = $user->user_login !== $row['title'] ? $user->user_login : '';
	$is_super_admin = is_super_admin( $user->ID );
	$row['id']      = (string) $user->ID;
	$row['states']  = wp_admin_app_get_row_states(
		array_filter(
			array(
				'super'   => $is_super_admin ? __( 'Super Admin' ) : '',
				'spam'    => (int) $user->spam ? _x( 'Spam', 'user' ) : '',
				'deleted' => (int) $user->deleted ? _x( 'Deleted', 'user' ) : '',
			)
		)
	);

	if ( isset( $row['cells']['blogs'] ) ) {
		$row['cells']['blogs'] = wp_admin_app_shorten_site_list( $element->querySelector( '.column-blogs' ) );
	}
	$row['cells']['status'] = esc_html_x( 'Active', 'user' );
	if ( ! $is_super_admin ) {
		// The table only has them for several users.
		$row['actions'][ (int) $user->spam ? 'unspam' : 'spam' ] = array(
			'label' => (int) $user->spam ? _x( 'Not spam', 'user' ) : _x( 'Mark as spam', 'user' ),
			'href'  => null,
			'html'  => '',
		);
	}
	return $row;
}

/**
 * Returns the sites of a user. Only the first ones show, because some have hundreds.
 *
 * @param Element $cell The cell of the classic list.
 * @return string The HTML.
 */
function wp_admin_app_shorten_site_list( $cell ) {
	$sites = array();
	foreach ( WP_Admin_App_Screen::get_children( $cell ) as $site ) {
		// Both lead to the screen that the address links to. Plugins can add others.
		foreach ( iterator_to_array( $site->querySelectorAll( '.row-actions > :is(.edit, .view)' ) ) as $action ) {
			$action->remove();
		}
		$actions = $site->querySelector( '.row-actions' );
		if ( $actions && ! $actions->querySelector( 'a, button' ) ) {
			$actions->remove();
		}
		if ( ! $site->matches( 'br, .toggle-row' ) ) {
			$sites[] = '<li>' . $cell->ownerDocument->saveHtml( $site ) . '</li>';
		}
	}
	$first = array_splice( $sites, 0, 3 );
	$html  = '<ul>' . implode( '', $first ) . '</ul>';
	if ( $sites ) {
		$count = count( $sites );
		/* translators: %s: Number of sites. */
		$label = sprintf( _n( '%s more', '%s more', $count ), number_format_i18n( $count ) );
		$html .= '<details><summary>' . esc_html( $label ) . '</summary><ul>' . implode( '', $sites ) . '</ul></details>';
	}
	return $html;
}

/**
 * Prepares the row of a theme.
 *
 * @param array   $row     The row.
 * @param Element $element The table row.
 * @param Element $current The table row in the list.
 * @return array The row.
 */
function wp_admin_app_prepare_network_theme_row( $row, $element, $current ) {
	$theme  = wp_get_theme( $row['id'] );
	$name   = wp_admin_app_get_plain_text( $theme->display( 'Name' ) );
	$author = wp_admin_app_get_plain_text( $theme->display( 'Author', false ) );
	$url    = sanitize_url( (string) $theme->get( 'AuthorURI' ) );

	// Such as "Active Theme" for the one that a site uses.
	$row['detail'] = preg_replace( '/^[\s—-]+/u', '', substr( $row['title'], strlen( $name ) ) );
	$row['title']  = $name;
	$row['image']  = sanitize_url( (string) $theme->get_screenshot() );

	$row['cells']['version'] = esc_html( (string) $theme->get( 'Version' ) );
	$row['cells']['author']  = $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $author ) . '</a>' : esc_html( $author );
	return wp_admin_app_prepare_extension_row( $row, $element, $current );
}

/**
 * Returns the layout of a form of the network admin.
 *
 * @param string $file The path of the file, such as `network/settings.php`.
 * @return array The layout. Empty for a file without one. See wp_get_admin_app_form_layout().
 */
function wp_admin_app_get_network_form_layout( $file ) {
	switch ( $file ) {
		case 'network.php':
			$text = '.form-table tr:not(:has(input))';
			return array(
				'is_new'   => true,
				'sections' => array(
					array(
						'id'          => 'details',
						'title'       => __( 'Network details' ),
						'description' => __( 'What the network is called, and who gets its emails. You can change both later.' ),
						'fields'      => array( 'sitename', 'email', $text, $text ),
					),
				),
			);
		case 'network/site-info.php':
			return wp_admin_app_get_site_info_layout();
		case 'network/site-new.php':
			return wp_admin_app_get_new_site_layout();
		case 'network/user-new.php':
			return array(
				'is_new'      => true,
				'description' => __( 'Create an account for someone. After that, add them to one or more sites.' ),
				'sections'    => array(
					array(
						'id'          => 'account',
						'title'       => __( 'Account' ),
						'description' => __( 'The username and email are how they sign in.' ),
						'fields'      => array( 'user[username]', 'user[email]', '.td-full' ),
					),
				),
				'fields'      => array(
					'user[username]' => array( 'description' => __( 'It cannot be changed later.' ) ),
				),
			);
		case 'network/settings.php':
			return wp_admin_app_get_network_settings_layout();
	}
	return array();
}

/**
 * Returns the layout of the form with the address and the state of a site.
 *
 * @return array The layout.
 */
function wp_admin_app_get_site_info_layout() {
	return array(
		'sections' => array(
			array(
				'id'          => 'address',
				'title'       => __( 'Address' ),
				'description' => __( 'Where visitors reach the site.' ),
				'fields'      => array( 'blog[url]', '.form-field:has(> td > code)' ),
			),
			array(
				'id'          => 'attributes',
				'title'       => __( 'Status' ),
				'description' => __( 'Whether the site is open to its users and visitors.' ),
				'fields'      => array( 'blog[public]', 'blog[archived]', 'blog[spam]', 'blog[deleted]', 'blog[mature]' ),
			),
			array(
				'id'          => 'dates',
				'title'       => __( 'Dates' ),
				'description' => __( 'WordPress sets both. The network can order its sites by them.' ),
				'fields'      => array( array( 'blog[registered]', 'blog[last_updated]' ) ),
			),
		),
		'fields'   => array(
			'blog[public]'   => array(
				'control'     => 'toggle',
				'description' => __( 'Search engines may show the site.' ),
			),
			'blog[archived]' => array(
				'control'     => 'toggle',
				'description' => __( 'Nobody can open the site. Its content stays.' ),
			),
			'blog[spam]'     => array(
				'control'     => 'toggle',
				'description' => __( 'Nobody can open the site. Its content stays.' ),
			),
			'blog[deleted]'  => array(
				'control'     => 'toggle',
				'description' => __( 'Nobody can open the site, until a super admin deletes it or removes the flag.' ),
			),
			'blog[mature]'   => array(
				'control'     => 'toggle',
				'description' => __( 'The site is not for everyone. WordPress only stores this, for plugins and themes.' ),
			),
		),
	);
}

/**
 * Returns the layout of the form that adds a site.
 *
 * @return array The layout.
 */
function wp_admin_app_get_new_site_layout() {
	return array(
		'is_new'      => true,
		'description' => __( 'Add a site to the network. It starts with the default content and settings of the network.' ),
		'sections'    => array(
			array(
				'id'          => 'site',
				'title'       => __( 'Site' ),
				'description' => __( 'Where it is, and what it is called. The title and language can change later.' ),
				'fields'      => array( 'blog[domain]', 'blog[title]', 'WPLANG' ),
			),
			array(
				'id'          => 'admin',
				'title'       => __( 'Administrator' ),
				'description' => __( 'Who runs the site.' ),
				'fields'      => array( 'blog[email]', '.form-field:has(#site-admin-email)' ),
			),
		),
	);
}

/**
 * Returns the layout of the settings of the network.
 *
 * @return array The layout.
 */
function wp_admin_app_get_network_settings_layout() {
	return array(
		'description' => __( 'What applies to all sites of the network, and what new sites start with.' ),
		'link'        => array(
			'text' => __( 'Learn more about network settings' ),
			'url'  => __( 'https://developer.wordpress.org/advanced-administration/multisite/admin/#network-admin-settings-screen' ),
		),
		'sections'    => array(
			array(
				'id'          => 'network',
				'title'       => __( 'Network' ),
				'description' => __( 'The name of the network, and the address for its notifications.' ),
				'fields'      => array( 'site_name', 'new_admin_email', 'WPLANG' ),
			),
			array(
				'id'          => 'registration',
				'title'       => __( 'Registration' ),
				'description' => __( 'Who can create an account or a site by themselves.' ),
				'fields'      => array( 'registration', 'registrationnotification', 'login_only_with', 'two-factor-required-wrap', 'add_new_users', 'illegal_names', array( 'limited_email_domains', 'banned_email_domains' ) ),
			),
			array(
				'id'          => 'emails',
				'title'       => __( 'Welcome emails' ),
				'description' => __( 'What people get when they have a new site or a new account. Words in capital letters, such as SITE_NAME, are replaced.' ),
				'fields'      => array( 'welcome_email', 'welcome_user_email' ),
			),
			array(
				'id'          => 'new-sites',
				'title'       => __( 'Content of new sites' ),
				'description' => __( 'The post, the page and the comment that a new site has. Without a text, it has the ones of WordPress.' ),
				'fields'      => array( 'first_post', 'first_page', 'first_comment', array( 'first_comment_author', 'first_comment_email' ), 'first_comment_url' ),
			),
			array(
				'id'          => 'uploads',
				'title'       => __( 'Uploads' ),
				'description' => __( 'What the users of all sites can upload, and how much.' ),
				'fields'      => array( '.form-table tr:has(#blog_upload_space)', 'upload_filetypes', 'fileupload_maxk' ),
			),
			array(
				'id'          => 'menus',
				'title'       => __( 'Menus' ),
				'description' => __( 'What the administrators of a site see in their admin menu.' ),
				'fields'      => array( '.form-table tr:has([name^="menu_items["])' ),
			),
		),
		'fields'      => array(
			'site_name'                => array( 'label' => __( 'Network title' ) ),
			'new_admin_email'          => array(
				'label'       => __( 'Network admin email' ),
				'description' => __( 'A new address has to be confirmed first. WordPress sends an email to it.' ),
			),
			'WPLANG'                   => array( 'label' => __( 'Default language' ) ),
			'registrationnotification' => array(
				'label'       => __( 'Send an email about each registration' ),
				'description' => __( 'To the address of the network admin, for new sites and new accounts.' ),
				'control'     => 'toggle',
			),
			'add_new_users'            => array(
				'label'       => __( 'Let site administrators add new users' ),
				'description' => __( 'Otherwise, they can only add people who have an account already.' ),
				'control'     => 'toggle',
			),
			'illegal_names'            => array( 'label' => __( 'Banned names' ) ),
			'limited_email_domains'    => array( 'label' => __( 'Limited email registrations' ) ),
			'banned_email_domains'     => array( 'label' => __( 'Banned email domains' ) ),
			'welcome_email'            => array( 'label' => __( 'Email about a new site' ) ),
			'welcome_user_email'       => array( 'label' => __( 'Email about a new account' ) ),
			'first_post'               => array( 'label' => __( 'First post' ) ),
			'first_page'               => array( 'label' => __( 'First page' ) ),
			'first_comment'            => array( 'label' => __( 'First comment' ) ),
			'first_comment_author'     => array( 'label' => __( 'Author of the comment' ) ),
			'first_comment_email'      => array( 'label' => __( 'Email of the author' ) ),
			'first_comment_url'        => array( 'label' => __( 'Website of the author' ) ),
			'fileupload_maxk'          => array( 'label' => __( 'Largest file' ) ),
		),
	);
}

/**
 * Reads a screen of the network that has its own component, or the one that deletes users.
 *
 * @param string  $file The path of the file, such as `network/upgrade.php`.
 * @param Element $body The content of the screen.
 * @return array|null The data for the component, or null when the screen has none. See wp_admin_app_read_tool().
 */
function wp_admin_app_read_network_tool( $file, $body ) {
	return match ( $file ) {
		'users.php', 'network/users.php' => wp_admin_app_read_user_deletion( $body ),
		'network/upgrade.php' => wp_admin_app_read_network_upgrade( $body ),
		'network.php' => wp_admin_app_read_network_setup( $body ),
		default => null,
	};
}

/**
 * Reads the form that asks what happens to the content of users before they are deleted, or
 * whether to remove them from a site.
 *
 * @param Element $body The content of the screen.
 * @return array|null {
 *     The data, or null when the screen does not have the form.
 *
 *     @type string     $url    Where the form goes.
 *     @type string     $label  The text of the button. Empty when there is nobody to delete.
 *     @type string[][] $fields The names and values that the form has anyway.
 *     @type array[]    $users  The users, each with a `name`, a `detail`, the `image`, a `note`, and the `contents` on each
 *                              site: its `site`, the `name` of the choice, and the `users` who can take over, with the
 *                              `userName` of that field.
 * }
 */
function wp_admin_app_read_user_deletion( $body ) {
	$form = $body->querySelector( 'form.delete-and-reassign-users-form, form#updateusers' );
	if ( ! $form ) {
		return null;
	}

	$button = $form->querySelector( '#submit, #confirm-users-deletion' );
	$plugin = wp_admin_app_read_user_deletion_fields( $form, $button );
	$users  = array();
	// The first one is in the network admin. The sites of a user are a list in it.
	$list = $form->querySelector( 'table.form-table > tbody' ) ?? $form->querySelector( 'ul' );
	foreach ( $list ? WP_Admin_App_Screen::get_children( $list ) : array() as $element ) {
		$input = $element->querySelector( 'input[name="users[]"], input[name="user[]"]' );
		preg_match( '/#(\d+)/', $element->textContent, $matches );
		$user     = get_userdata( (int) ( $input?->getAttribute( 'value' ) ?? $matches[1] ?? 0 ) );
		$contents = array();
		foreach ( $element->querySelectorAll( 'input[type="radio"][value="reassign"]' ) as $radio ) {
			$select     = $radio->closest( 'li' )->querySelector( 'select' );
			$contents[] = array(
				'site'     => WP_Admin_App_Screen::get_text( $radio->closest( 'fieldset' )->querySelector( 'legend a' ) ),
				'name'     => $radio->getAttribute( 'name' ),
				'userName' => (string) $select?->getAttribute( 'name' ),
				'users'    => $select ? array_slice( wp_admin_app_read_options( $select ), 1 ) : array(),
			);
		}
		$note = '';
		if ( ! $input ) {
			// Such as that people can not delete themselves.
			$note = WP_Admin_App_Screen::get_text( $element->querySelector( 'strong' ) );
		} elseif ( ! $contents && $element->querySelector( 'p' ) ) {
			$note = __( 'This user does not have any content.' );
		}
		$name    = $user ? $user->display_name : WP_Admin_App_Screen::get_text( $element );
		$users[] = array(
			'name'     => $name,
			'detail'   => $user && $user->user_login !== $name ? $user->user_login : '',
			'image'    => $user ? (string) get_avatar_url( $user->ID, array( 'size' => 64 ) ) : '',
			'note'     => $note,
			'contents' => $contents,
		);
	}

	$fields = array();
	foreach ( $form->querySelectorAll( 'input[type="hidden"][name]' ) as $input ) {
		$fields[] = array( $input->getAttribute( 'name' ), $input->getAttribute( 'value' ) ?? '' );
	}
	$count      = count( $form->querySelectorAll( 'input[name="users[]"], input[name="user[]"]' ) );
	$is_removal = in_array( array( 'action', 'doremove' ), $fields, true );
	if ( ! $button ) {
		$question = WP_Admin_App_Screen::get_text( $form->querySelector( 'ul ~ p' ) );
	} elseif ( $is_removal ) {
		$question = _n( 'This person can no longer log in to this site. Their account and what they wrote stay.', 'These people can no longer log in to this site. Their accounts and what they wrote stay.', $count );
	} else {
		$question = _n( 'The account will be permanently deleted. This cannot be undone.', 'The accounts will be permanently deleted. This cannot be undone.', $count );
	}
	return array(
		'type'        => 'user-deletion',
		'url'         => $form->getAttribute( 'action' ) ?? 'users.php',
		'description' => array(
			'text' => $question,
			'link' => null,
		),
		'label'       => (string) $button?->getAttribute( 'value' ),
		'fields'      => $fields,
		'users'       => $users,
	) + $plugin;
}

/**
 * Takes out of the form that deletes users what plugins added to it, which is between the
 * list of the users and the end.
 *
 * @param Element      $form   The form.
 * @param Element|null $button The button that sends it.
 * @return array The `sections` and `parts` of wp_admin_app_read_tool().
 */
function wp_admin_app_read_user_deletion_fields( $form, $button ) {
	$last   = $form->querySelector( 'table.form-table, ul' );
	$end    = $button?->closest( '.submit' ) ?? $button;
	$holder = $form->ownerDocument->createElement( 'div' );
	if ( $end ) {
		// What WordPress has in front of its button.
		$before = $end->previousElementSibling;
		$end    = $before && $before->matches( 'p, input[name="action"]' ) ? $before : $end;
		while ( $last?->nextSibling && $last->nextSibling !== $end ) {
			$holder->append( $last->nextSibling );
		}
	}
	return wp_admin_app_read_plugin_sections( $holder, __( 'More about this' ) );
}

/**
 * Reads the update of the databases of all sites.
 *
 * @global int $wp_db_version The version of the database that the files need.
 *
 * @param Element $body The content of the screen.
 * @return array {
 *     The data.
 *
 *     @type bool     $isNeeded Whether the files of WordPress are newer than the databases.
 *     @type int      $total    The number of sites.
 *     @type int      $done     How many the server has updated.
 *     @type string[] $sites    The addresses of the last ones.
 *     @type string   $next     The URL that updates the next ones, or an empty string.
 * }
 */
function wp_admin_app_read_network_upgrade( $body ) {
	$link  = $body->querySelector( 'a.button[href*="action=upgrade"]' );
	$next  = (string) $link?->getAttribute( 'href' );
	$sites = array();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only reads.
	$is_running = 'upgrade' === ( $_GET['action'] ?? '' );
	$count      = $is_running ? (int) ( $_GET['n'] ?? 0 ) : 0;
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	if ( $is_running ) {
		foreach ( $body->querySelectorAll( '.wrap > ul > li' ) as $site ) {
			$sites[] = WP_Admin_App_Screen::get_text( $site );
		}
	}
	// The hook for plugins is after the button.
	$plugin = array();
	$last   = $link?->closest( 'p' );
	if ( ! $is_running && $last ) {
		$holder = $body->ownerDocument->createElement( 'div' );
		while ( $last->nextSibling ) {
			$node = $last->nextSibling;
			$node->remove();
			$holder->append( $node );
		}
		$plugin = wp_admin_app_read_plugin_sections( $holder, __( 'More about the update' ) );
	}

	return array(
		'type'        => 'network-upgrade',
		'description' => array(
			'text' => __( 'After an update of WordPress, the database of each site needs one too.' ),
			'link' => null,
		),
		'isNeeded'    => (int) get_site_option( 'wpmu_upgrade_site' ) !== $GLOBALS['wp_db_version'],
		'isRunning'   => $is_running,
		'total'       => (int) get_sites(
			array(
				'spam'       => 0,
				'deleted'    => 0,
				'archived'   => 0,
				'network_id' => get_current_network_id(),
				'count'      => true,
			)
		),
		'done'        => $count + count( $sites ),
		'sites'       => $sites,
		'next'        => $next,
	) + $plugin;
}

/**
 * Reads the steps that turn a site into a network. The first screen is a form, which has a layout.
 *
 * @param Element $body The content of the screen.
 * @return array|null {
 *     The data, or null for the form.
 *
 *     @type string[] $intro The HTML of the texts above the steps.
 *     @type array[]  $steps The steps, each with a list of `parts`: a text as `html`, or a `code` with a `label`.
 *     @type string[] $outro The HTML of the texts below the steps.
 * }
 */
function wp_admin_app_read_network_setup( $body ) {
	$list = $body->querySelector( '.wrap ol' );
	if ( ! $list ) {
		return null;
	}

	$steps = array();
	foreach ( WP_Admin_App_Screen::get_children( $list ) as $element ) {
		$parts = array();
		foreach ( WP_Admin_App_Screen::get_children( $element ) as $part ) {
			if ( $part->matches( 'textarea' ) ) {
				$parts[] = array(
					'label' => WP_Admin_App_Screen::get_text( $element->querySelector( "label[for=\"{$part->id}\"]" ) ),
					'code'  => trim( $part->textContent ),
				);
			} elseif ( ! $part->matches( '.configuration-rules-label' ) ) {
				$parts[] = array( 'html' => trim( $part->innerHTML ) );
			}
		}
		$steps[] = array( 'parts' => $parts );
	}

	$texts = array(
		'intro' => array(),
		'outro' => array(),
	);
	$place = 'intro';
	foreach ( WP_Admin_App_Screen::get_children( $list->parentElement ) as $element ) {
		if ( $element === $list ) {
			$place = 'outro';
		} elseif ( $element->matches( 'p, .notice' ) ) {
			$texts[ $place ][] = trim( ( $element->querySelector( 'p' ) ?? $element )->innerHTML );
		}
	}
	return array(
		'type'  => 'network-setup',
		'steps' => $steps,
	) + $texts;
}

/**
 * Takes what a change of users was out of the address of the list, with the notice about it.
 *
 * @global string $pagenow The filename of the current screen.
 *
 * @param string[] $args The query arguments that only count once.
 * @return string[] The arguments.
 */
function wp_admin_app_remove_user_change( $args ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
	if ( is_network_admin() && 'users.php' === $GLOBALS['pagenow'] && isset( $_GET['updated'] ) ) {
		$args[] = 'action';
	}
	return $args;
}
add_filter( 'removable_query_args', 'wp_admin_app_remove_user_change' );
