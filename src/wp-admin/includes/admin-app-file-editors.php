<?php
/**
 * Admin app: the editors for the files of plugins and themes.
 *
 * `plugin-editor.php` and `theme-editor.php` run as always, and print what the classic screens
 * show. This reads it, and React draws the screens from that.
 *
 * @see gutenberg/routes/admin-screen/maintenance/
 *
 * @package WordPress
 * @subpackage Administration
 */

use Dom\Element;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The names of the DOM.

/**
 * Reads the editor for the files of plugins or themes.
 *
 * @param string  $type 'plugin' or 'theme'.
 * @param Element $body The content of the screen.
 * @return array|null {
 *     The data, or null when there are no plugins.
 *
 *     @type string      $itemType   'plugin' or 'theme'.
 *     @type string      $item       The file of the plugin, or the folder of the theme.
 *     @type array       $picker     The control for another one, with a `label` and `elements`.
 *     @type string      $filesLabel The label of the files.
 *     @type array[]     $files      The files. See wp_admin_app_read_file_tree().
 *     @type string      $path       The path of the current file.
 *     @type string|null $note       What to know about a child theme. HTML.
 *     @type array|null  $editor     The form for the file, or null when that does not exist. See wp_admin_app_read_code_form().
 *     @type array|null  $warning    What to say before the first use. See wp_admin_app_read_file_warning().
 * }
 */
function wp_admin_app_read_file_editor( $type, $body ) {
	$header = $body->querySelector( '.fileedit-sub' );
	$tree   = $body->querySelector( '#templateside [role="tree"]' );
	if ( ! $header || ! $tree ) {
		return null;
	}
	$select  = $header->querySelector( "select[name=\"$type\"]" );
	$form    = $body->querySelector( '#template' );
	$warning = $body->querySelector( '#file-editor-warning' );
	$current = $header->querySelector( 'option[selected]' );
	$label   = WP_Admin_App_Screen::get_text( $header->querySelector( 'label' ) );
	$files   = wp_admin_app_read_file_tree( $tree->querySelector( 'ul[role="group"]' ) );
	if ( 'plugin' === $type ) {
		$files = wp_admin_app_sort_file_tree( $files );
	}
	return array(
		'type'        => 'file-editor',
		'description' => array(
			'text' => WP_Admin_App_Screen::get_text( $header->querySelector( 'h2' ) ),
			'link' => null,
		),
		'itemType'    => $type,
		'item'        => $current?->getAttribute( 'value' ) ?? '',
		'picker'      => array(
			'label'    => preg_replace( '/\s*[:：]$/u', '', $label ),
			'elements' => wp_admin_app_read_options( $select ),
		),
		'filesLabel'  => WP_Admin_App_Screen::get_text( $body->querySelector( '#templateside > h2' ) ),
		'files'       => $files,
		'path'        => (string) $form?->querySelector( 'input[name="file"]' )?->getAttribute( 'value' ),
		'note'        => $tree->querySelector( '.howto' )?->innerHTML,
		'editor'      => $form ? wp_admin_app_read_code_form( $form ) : null,
		'warning'     => $warning ? wp_admin_app_read_file_warning( $type, $warning ) : null,
	);
}

/**
 * Reads the files of a plugin or a theme.
 *
 * @param Element $group The list of the files in a folder.
 * @return array[] {
 *     The files and folders.
 *
 *     @type string  $name  The name of the file or the folder.
 *     @type string  $path  The path of a file.
 *     @type string  $title What a file of a theme is for, such as "Main Index Template".
 *     @type array[] $files The files of a folder.
 * }
 */
function wp_admin_app_read_file_tree( $group ) {
	$files = array();
	foreach ( WP_Admin_App_Screen::get_children( $group ) as $item ) {
		// The first one is its own. The ones of the folders in it are after that.
		$folder = $item->querySelector( '.tree-folder' );
		if ( $folder ) {
			$files[] = array(
				'name'  => WP_Admin_App_Screen::get_text( $item->querySelector( '.folder-label' ) ),
				'files' => wp_admin_app_read_file_tree( $folder ),
			);
			continue;
		}
		$link = $item->querySelector( 'a[href]' );
		$args = array();
		wp_parse_str( (string) wp_parse_url( $link->getAttribute( 'href' ), PHP_URL_QUERY ), $args );
		$file = array(
			'name' => wp_basename( $args['file'] ),
			'path' => $args['file'],
		);
		$link->querySelector( '.nonessential' )?->remove();
		$title = WP_Admin_App_Screen::get_text( $link );
		if ( $title !== $file['name'] ) {
			$file['title'] = $title;
		}
		$files[] = $file;
	}
	return $files;
}

/**
 * Sorts the files of a plugin by name, with the folders after them, so that its main file is near the top.
 *
 * WordPress has them in the order of the disk, which looks random on many servers. It sorts those of a theme.
 *
 * @param array[] $files The files and folders. See wp_admin_app_read_file_tree().
 * @return array[] The same ones, sorted.
 */
function wp_admin_app_sort_file_tree( $files ) {
	usort(
		$files,
		static fn( $a, $b ) => isset( $a['files'] ) === isset( $b['files'] )
			? strnatcasecmp( $a['name'], $b['name'] )
			: isset( $a['files'] ) <=> isset( $b['files'] )
	);
	foreach ( $files as &$file ) {
		if ( isset( $file['files'] ) ) {
			$file['files'] = wp_admin_app_sort_file_tree( $file['files'] );
		}
	}
	return $files;
}

/**
 * Reads the form for a file.
 *
 * @param Element $form The form.
 * @return array {
 *     The form.
 *
 *     @type string      $label      The label of the control for the content.
 *     @type string      $content    The content of the file.
 *     @type string      $url        Where the form goes without the app.
 *     @type array[]     $fields     The hidden fields, each with a name and a value.
 *     @type string|null $submit     The label of the button that saves. Null when the server can not change the file.
 *     @type string|null $readOnly   What to do about that. HTML.
 *     @type string[]    $notices    What to know about the file, such as that its plugin is active. HTML.
 *     @type string[]    $functions  The functions of WordPress and PHP in the file.
 *     @type string      $lookUpUrl  The URL with the documentation of a function, without its name.
 *     @type object|null $codeEditor The settings for the code editor. Null when the user turned off the colors of the syntax.
 * }
 */
function wp_admin_app_read_code_form( $form ) {
	$submit = $form->querySelector( '[type="submit"]' );
	$fields = array();
	foreach ( $form->querySelectorAll( 'input[type="hidden"][name]' ) as $input ) {
		$fields[] = array( $input->getAttribute( 'name' ), $input->getAttribute( 'value' ) ?? '' );
	}
	$notices = array();
	foreach ( $form->querySelectorAll( '.editor-notices .notice > p' ) as $notice ) {
		$notices[] = $notice->innerHTML;
	}
	$functions = $form->querySelector( '#docs-list' );
	$functions = $functions ? array_column( wp_admin_app_read_options( $functions ), 'value' ) : array();
	return array(
		'label'      => preg_replace( '/\s*[:：]$/u', '', WP_Admin_App_Screen::get_text( $form->querySelector( '#theme-plugin-editor-label' ) ) ),
		'content'    => $form->querySelector( '#newcontent' )->textContent,
		'url'        => $form->getAttribute( 'action' ),
		'fields'     => $fields,
		'submit'     => $submit?->getAttribute( 'value' ),
		'readOnly'   => $submit ? null : $form->querySelector( 'p:has(> a)' )?->innerHTML,
		'notices'    => $notices,
		'functions'  => array_values( array_filter( $functions ) ),
		'lookUpUrl'  => add_query_arg(
			array(
				'locale'   => rawurlencode( get_user_locale() ),
				'version'  => rawurlencode( get_bloginfo( 'version' ) ),
				'redirect' => 'true',
			),
			'https://api.wordpress.org/core/handbook/1.0/'
		),
		'codeEditor' => wp_admin_app_get_code_editor_settings(),
	);
}

/**
 * Returns the settings for the code editor, which the file of the screen gave to its script.
 *
 * @return object|null The settings, or null when the user turned off the colors of the syntax.
 */
function wp_admin_app_get_code_editor_settings() {
	$code = wp_scripts()->get_data( 'wp-theme-plugin-editor', 'after' );
	if ( ! preg_match( '/themePluginEditor\.init\( \$\( "#template" \), (\{.*\}) \);/s', implode( "\n", array_filter( (array) $code ) ), $match ) ) {
		return null;
	}
	$settings = json_decode( $match[1] );
	return empty( $settings->codeEditor ) ? null : $settings->codeEditor;
}

/**
 * Reads the warning before the first use of the editor.
 *
 * @param string  $type   'plugin' or 'theme'.
 * @param Element $dialog The dialog.
 * @return array {
 *     The warning.
 *
 *     @type string   $title   The title.
 *     @type string[] $texts   The text. HTML.
 *     @type array    $back    The link to the last screen, with a `label` and a `url`.
 *     @type string   $confirm The label of the button that closes it.
 *     @type string   $pointer The name that WordPress remembers it by.
 * }
 */
function wp_admin_app_read_file_warning( $type, $dialog ) {
	$back  = $dialog->querySelector( '.file-editor-warning-go-back' );
	$texts = array();
	foreach ( $dialog->querySelectorAll( '.file-editor-warning-message > p' ) as $text ) {
		$texts[] = trim( $text->innerHTML );
	}
	return array(
		'title'   => WP_Admin_App_Screen::get_text( $dialog->querySelector( 'h1' ) ),
		'texts'   => array_values( array_filter( $texts ) ),
		'back'    => array(
			'label' => WP_Admin_App_Screen::get_text( $back ),
			'url'   => $back->getAttribute( 'href' ),
		),
		'confirm' => WP_Admin_App_Screen::get_text( $dialog->querySelector( '.file-editor-warning-dismiss' ) ),
		'pointer' => "{$type}_editor_notice",
	);
}
