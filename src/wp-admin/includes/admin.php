<?php
/**
 * Core Administration API
 *
 * @package WordPress
 * @subpackage Administration
 * @since 2.3.0
 */

if ( ! defined( 'WP_ADMIN' ) ) {
	/*
	 * This file is being included from a file other than wp-admin/admin.php, so
	 * some setup was skipped. Make sure the admin message catalog is loaded since
	 * load_default_textdomain() will not have done so in this context.
	 */
	$admin_locale = get_locale();
	load_textdomain( 'default', WP_LANG_DIR . '/admin-' . $admin_locale . '.mo', $admin_locale );
	unset( $admin_locale );
}

/** WordPress Administration Hooks */
require_once ABSPATH . 'wp-admin/includes/admin-filters.php';

/** WordPress Bookmark Administration API */
require_once ABSPATH . 'wp-admin/includes/bookmark.php';

/** WordPress Comment Administration API */
require_once ABSPATH . 'wp-admin/includes/comment.php';

/** WordPress Administration File API */
require_once ABSPATH . 'wp-admin/includes/file.php';

/** WordPress Image Administration API */
require_once ABSPATH . 'wp-admin/includes/image.php';

/** WordPress Media Administration API */
require_once ABSPATH . 'wp-admin/includes/media.php';

/** WordPress Import Administration API */
require_once ABSPATH . 'wp-admin/includes/import.php';

/** WordPress Misc Administration API */
require_once ABSPATH . 'wp-admin/includes/misc.php';

/** WordPress Misc Administration API */
require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';

/** WordPress Options Administration API */
require_once ABSPATH . 'wp-admin/includes/options.php';

/** WordPress Plugin Administration API */
require_once ABSPATH . 'wp-admin/includes/plugin.php';

/** WordPress Post Administration API */
require_once ABSPATH . 'wp-admin/includes/post.php';
require_once ABSPATH . 'wp-admin/includes/editor-canvas.php';

/** WordPress Administration Screen API */
require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
require_once ABSPATH . 'wp-admin/includes/screen.php';

/** WordPress Taxonomy Administration API */
require_once ABSPATH . 'wp-admin/includes/taxonomy.php';

/** WordPress Template Administration API */
require_once ABSPATH . 'wp-admin/includes/template.php';

/** WordPress List Table Administration API and base class */
require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-list-table-compat.php';
require_once ABSPATH . 'wp-admin/includes/list-table.php';

/** WordPress Admin App API */
require_once ABSPATH . 'wp-admin/includes/admin-app.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-form.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-functions.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-header-actions.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-views.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-list-filters.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-errors.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-words.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-items.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-quick-edit.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-homepage.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-post-boxes.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-post-form.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-private-posts.php';
require_once ABSPATH . 'wp-admin/includes/admin-navigation.php';
require_once ABSPATH . 'wp-admin/includes/admin-notifications.php';
require_once ABSPATH . 'wp-admin/includes/assistant.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-screens.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-pages.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-templates.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-patterns.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-fonts.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-connect-app.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-permissions.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-changes.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-request.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-assistant-requests.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-connectors.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-site-facts.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-connected-apps.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-uses.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-site-editor.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-styles.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-navigation.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-lists.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-extensions.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-forms.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-media.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-settings-forms.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-core-pages.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-directories.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-tools.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-meta-boxes.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-links.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-revisions.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-sites.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-updates.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-file-editors.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-network.php';
require_once ABSPATH . 'wp-admin/includes/admin-app-widgets.php';
require_once ABSPATH . 'wp-admin/includes/command-palette.php';

/** WordPress Theme Administration API */
require_once ABSPATH . 'wp-admin/includes/theme.php';

/** WordPress Privacy Functions */
require_once ABSPATH . 'wp-admin/includes/privacy-tools.php';

/** WordPress Privacy List Table classes. */
// Previously in wp-admin/includes/user.php. Need to be loaded for backward compatibility.
require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-requests-table.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-data-export-requests-list-table.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-data-removal-requests-list-table.php';

/** WordPress User Administration API */
require_once ABSPATH . 'wp-admin/includes/user.php';

/** WordPress Site Icon API */
require_once ABSPATH . 'wp-admin/includes/class-wp-site-icon.php';
require_once ABSPATH . 'wp-admin/includes/site-logo.php';
require_once ABSPATH . 'wp-admin/includes/login-settings.php';

/** WordPress Update Administration API */
require_once ABSPATH . 'wp-admin/includes/update.php';

/** WordPress Deprecated Administration API */
require_once ABSPATH . 'wp-admin/includes/deprecated.php';

/** WordPress Multisite support API */
if ( is_multisite() ) {
	require_once ABSPATH . 'wp-admin/includes/ms-admin-filters.php';
	require_once ABSPATH . 'wp-admin/includes/ms.php';
	require_once ABSPATH . 'wp-admin/includes/ms-deprecated.php';
}
