<?php
/**
 * Admin app: the words of its screens.
 *
 * The app has its labels in sentence case, and WordPress has many in title case. They stay as they are in
 * the files of WordPress, and change where the app reads them. Only English has this difference, so other
 * languages keep their translations.
 *
 * @package WordPress
 * @subpackage Administration
 */

use Dom\Element;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The names of the DOM.

/**
 * The words that a label can have in lowercase. A label with another word in uppercase, such as a name,
 * stays as it is.
 */
const WP_ADMIN_APP_COMMON_WORDS = array(
	'about',
	'access',
	'account',
	'accounts',
	'actions',
	'activity',
	'address',
	'administration',
	'all',
	'application',
	'archives',
	'attachment',
	'author',
	'automatic',
	'avatar',
	'box',
	'categories',
	'category',
	'clause',
	'color',
	'comment',
	'comments',
	'confirm',
	'content',
	'country',
	'county',
	'credits',
	'custom',
	'data',
	'date',
	'default',
	'delete',
	'deletion',
	'details',
	'disabled',
	'display',
	'draft',
	'drafts',
	'editing',
	'editor',
	'edits',
	'else',
	'email',
	'enabled',
	'erase',
	'events',
	'everywhere',
	'export',
	'feature',
	'field',
	'file',
	'files',
	'filter',
	'filters',
	'form',
	'format',
	'found',
	'from',
	'glance',
	'group',
	'groups',
	'guide',
	'highlighting',
	'icon',
	'identity',
	'image',
	'in',
	'info',
	'involved',
	'item',
	'items',
	'keys',
	'language',
	'last',
	'library',
	'link',
	'links',
	'list',
	'logo',
	'maximum',
	'media',
	'menu',
	'menus',
	'message',
	'moderation',
	'more',
	'my',
	'name',
	'network',
	'new',
	'news',
	'notification',
	'now',
	'number',
	'of',
	'options',
	'order',
	'orders',
	'out',
	'overview',
	'page',
	'pages',
	'pagination',
	'parent',
	'password',
	'passwords',
	'permanently',
	'personal',
	'picture',
	'plugin',
	'plugins',
	'policy',
	'post',
	'posts',
	'primary',
	'privacy',
	'product',
	'products',
	'profile',
	'published',
	'rating',
	'region',
	'registration',
	'request',
	'requests',
	'reset',
	'reviews',
	'revisions',
	'role',
	'scheduled',
	'scheme',
	'scrolling',
	'search',
	'selected',
	'send',
	'services',
	'settings',
	'shortcuts',
	'site',
	'sites',
	'soon',
	'spam',
	'state',
	'status',
	'tag',
	'tags',
	'term',
	'terms',
	'text',
	'theme',
	'themes',
	'time',
	'title',
	'to',
	'toolbar',
	'translations',
	'trash',
	'type',
	'types',
	'update',
	'updates',
	'upload',
	'uploading',
	'uploads',
	'used',
	'user',
	'users',
	'version',
	'view',
	'visibility',
	'widget',
	'widgets',
	'with',
	'words',
);

/**
 * Returns a label in sentence case, such as "Delete permanently" for "Delete Permanently".
 *
 * @param string $label The label.
 * @param string $noun  Optional. What the label is about, such as the name of a post type. A single word can
 *                      be in lowercase as well. Default empty.
 * @return string The label. It is the same in other languages than English, and when it has a name in it.
 */
function wp_admin_app_get_label( $label, $noun = '' ) {
	if ( ! preg_match( '/\S[\s\-\/]+\p{Lu}\p{Ll}/u', $label ) || ! str_starts_with( determine_locale(), 'en' ) ) {
		return $label;
	}
	// What is in quotes is the title of something.
	list( $label, $quote ) = array( ...preg_split( '/(?=[“"„«])/u', $label, 2 ), '' );

	$is_common = true;
	$changed   = preg_replace_callback(
		// The words after the first one that only start with an uppercase letter, so neither "WordPress" nor "URL".
		'/(?<=\S[\s\-\/])\p{Lu}\p{Ll}+(?![\p{L}\d’\']|\.\p{L})/u',
		static function ( $matches ) use ( &$is_common, $noun ) {
			$word      = strtolower( $matches[0] );
			$is_common = $is_common && ( $noun === $matches[0] || in_array( $word, WP_ADMIN_APP_COMMON_WORDS, true ) );
			return $word;
		},
		$label
	);
	return ( $is_common ? $changed : $label ) . $quote;
}

/**
 * Returns the title of a screen of the settings: the name that it has in the menu, such as "General".
 *
 * @global array[] $submenu The items of the admin menu, by their parent.
 *
 * @param string $file The name of the file.
 * @return string|null The title, or null for another screen.
 */
function wp_admin_app_get_settings_title( $file ) {
	global $submenu;
	$item = array_find( $submenu['options-general.php'] ?? array(), static fn( $item ) => $file === $item[2] );
	return $item ? trim( wp_strip_all_tags( $item[0] ) ) : null;
}

/**
 * Changes the titles and labels that a file of WordPress printed to the words of the app.
 *
 * What people write is not in these elements, apart from titles and labels with a name in them.
 *
 * @param Element $body The content of the screen.
 */
function wp_admin_app_change_labels( $body ) {
	// What saves has the same word in every form. In quick edit and bulk edit, it is "Update".
	foreach ( $body->querySelectorAll( '.inline-edit-save button.save, .inline-edit-save #bulk_edit' ) as $button ) {
		if ( 'INPUT' === $button->nodeName ) {
			$button->setAttribute( 'value', __( 'Save' ) );
		} else {
			$button->textContent = __( 'Save' );
		}
	}
	if ( ! str_starts_with( determine_locale(), 'en' ) ) {
		return;
	}
	// Without `:is()`, for which PHP only finds the first one.
	$selector = 'h1, h2, h3, legend, legend span, label, label > .screen-reader-text, th, thead a, thead span, button, a.button, .submitdelete, .page-title-action, .nav-tab, nav a, .subsubsub a, .row-actions a, .bulkactions option, input[type="submit"]';
	// The names of plugins, themes and categories, and the text about a release. Asking each element whether it
	// is in one of them would take much longer.
	$names   = '.plugin-card, .theme-browser, .theme-overlay, .categorychecklist, .cat-checklist, .about__section, .wp-editor-wrap';
	$skipped = new SplObjectStorage();
	foreach ( $body->querySelectorAll( $names ) as $container ) {
		$skipped->offsetSet( $container );
		foreach ( $container->querySelectorAll( $selector ) as $element ) {
			$skipped->offsetSet( $element );
		}
	}
	foreach ( $body->querySelectorAll( $selector ) as $element ) {
		if ( isset( $skipped[ $element ] ) ) {
			continue;
		}
		if ( 'INPUT' === $element->nodeName ) {
			$element->setAttribute( 'value', wp_admin_app_get_label( $element->getAttribute( 'value' ) ?? '' ) );
			continue;
		}
		// A script puts these into the button later.
		foreach ( array( 'data-choose-text', 'data-update-text' ) as $name ) {
			if ( $element->hasAttribute( $name ) ) {
				$element->setAttribute( $name, wp_admin_app_get_label( $element->getAttribute( $name ) ) );
			}
		}
		foreach ( $element->childNodes as $node ) {
			if ( XML_TEXT_NODE === $node->nodeType ) {
				$label = wp_admin_app_get_label( $node->data );
				if ( $label !== $node->data ) {
					$node->data = $label;
				}
			}
		}
	}
}
