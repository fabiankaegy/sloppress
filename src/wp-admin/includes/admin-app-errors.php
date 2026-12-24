<?php
/**
 * Admin app: the page for an error, such as "You are not allowed to access this page".
 *
 * WordPress prints it with `wp_die()`, on a page without a menu. In the admin it has the frame of every other
 * screen, so that people can go on from there.
 *
 * @see gutenberg/routes/admin-screen/error-screen.tsx
 *
 * @package WordPress
 * @subpackage Administration
 */

use Dom\Element;
use Dom\HTMLDocument;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The names of the DOM.

/**
 * Lets the app show the errors of the admin. The handler of a plugin stays.
 *
 * @param callable $handler The function that shows an error.
 * @return callable The function.
 */
function wp_admin_app_filter_die_handler( $handler ) {
	return '_default_wp_die_handler' === $handler && wp_admin_app_can_show_error() ? 'wp_admin_app_die' : $handler;
}

/**
 * Determines whether the app can show an error now.
 *
 * That needs the admin menu, and a page that has not started. The app itself reads the plain page,
 * so requests with its header get that one.
 *
 * @return bool Whether it can.
 */
function wp_admin_app_can_show_error() {
	return isset( $GLOBALS['menu'], $GLOBALS['pagenow'] )
		&& ! headers_sent()
		&& ! did_action( 'admin_head' )
		// Files like customize.php say that they are a frame, also when someone opens them as a page.
		&& ( ! defined( 'IFRAME_REQUEST' ) || 'document' === ( $_SERVER['HTTP_SEC_FETCH_DEST'] ?? '' ) )
		&& ! isset( $_SERVER['HTTP_X_WP_REACT_ROWS'] )
		&& ! in_array( $GLOBALS['pagenow'], array( 'admin-ajax.php', 'admin-post.php', 'async-upload.php' ), true )
		&& current_user_can( 'read' )
		&& wp_supports_react_server()
		&& ! wp_is_admin_app_off();
}

/**
 * Shows an error in the app, and stops.
 *
 * @see _default_wp_die_handler()
 *
 * @param string|WP_Error $message The message. HTML.
 * @param string          $title   Optional. The title of the page.
 * @param string|array    $args    Optional. See wp_die().
 */
function wp_admin_app_die( $message, $title = '', $args = array() ) {
	list( $text, , $parsed ) = _wp_die_process_input( $message, $title, $args );
	// Plugins also use the function for answers that are no errors. Press This says that a plugin is missing.
	$is_error = $parsed['response'] >= 400 || 'press-this.php' === $GLOBALS['pagenow'];
	if ( ! is_string( $text ) || ! $parsed['exit'] || ! $is_error ) {
		_default_wp_die_handler( $message, $title, $args );
		return;
	}

	$error = wp_admin_app_read_error( $text, $parsed );
	if ( ! did_action( 'admin_init' ) ) {
		// WordPress found out that the user can not see the page before the menu and the toolbar were finished.
		$GLOBALS['menu'] = add_menu_classes( $GLOBALS['menu'] );
	}
	if ( ! isset( $GLOBALS['wp_admin_bar'] ) ) {
		$GLOBALS['wp_admin_app_error'] = true;
		_wp_admin_bar_init();
	}
	// The screen of the file does not show.
	remove_action( 'current_screen', 'wp_admin_app_show_screen', PHP_INT_MAX );
	if ( isset( $GLOBALS['wp_admin_app_screen'] ) ) {
		$GLOBALS['wp_admin_app_screen']->stop();
	}
	// No item of the menu is the current one.
	$GLOBALS['plugin_page']  = null;
	$GLOBALS['parent_file']  = '';
	$GLOBALS['submenu_file'] = '';
	$GLOBALS['hook_suffix']  = 'admin-error';
	$GLOBALS['title']        = $error['title'];
	set_current_screen( 'admin-error' );

	status_header( $parsed['response'] );
	nocache_headers();
	$end = wp_admin_app_init( array( 'error' => $error ) );
	require_once ABSPATH . 'wp-admin/admin-header.php';
	$rest = $end();
	// phpcs:ignore WordPress.Security.EscapeOutput -- React escapes it, and the message is HTML like in the function of WordPress.
	echo $rest ? $rest : "<div class=\"wrap\"><div class=\"wp-die-message\">$text</div></div>";
	require_once ABSPATH . 'wp-admin/admin-footer.php';
	die();
}

/**
 * Reads the message of an error.
 *
 * Many have a heading, or a first sentence that says everything. A link that is alone in its paragraph
 * says what to do, so it is a button.
 *
 * @param string $message The message. HTML.
 * @param array  $args    The arguments of wp_die(), with all defaults.
 * @return array {
 *     The error.
 *
 *     @type string  $title   The title.
 *     @type string  $html    The rest of the message.
 *     @type array[] $actions The links, each with a `label` and a `url`.
 * }
 */
function wp_admin_app_read_error( $message, $args ) {
	$body    = HTMLDocument::createFromString( '<!DOCTYPE html><body><p>' . wp_kses_post( $message ) . '</p>', LIBXML_NOERROR )->body;
	$text    = static fn( $element ) => trim( preg_replace( '/\s+/u', ' ', $element->textContent ) );
	$actions = array();
	if ( $args['link_url'] && $args['link_text'] ) {
		$actions[] = array(
			'label' => wp_strip_all_tags( $args['link_text'] ),
			'url'   => $args['link_url'],
		);
	}
	foreach ( iterator_to_array( $body->querySelectorAll( 'p, h1' ) ) as $element ) {
		$link = $element->querySelector( 'a[href]' );
		if ( '' === $text( $element ) && ! $element->querySelector( 'img' ) ) {
			$element->remove();
		} elseif ( $link && $text( $link ) === $text( $element ) ) {
			$actions[] = array(
				'label' => rtrim( $text( $link ), '.' ),
				'url'   => $link->getAttribute( 'href' ),
			);
			$element->remove();
		}
	}

	$first = $body->querySelector( 'h1' ) ?? $body->firstElementChild;
	$title = __( 'Something went wrong.' );
	if ( $first instanceof Element && $first->matches( 'h1, p' ) && ! $first->querySelector( 'a, code, br' ) && mb_strlen( $text( $first ) ) <= 120 ) {
		$title = $text( $first );
		$first->remove();
	}
	foreach ( $args['additional_errors'] as $error ) {
		$paragraph              = $body->ownerDocument->createElement( 'p' );
		$paragraph->textContent = wp_strip_all_tags( $error['message'] );
		$body->append( $paragraph );
	}
	return array(
		// A title has no full stop.
		'title'   => preg_replace( '/(?<!\.)[.。]$/u', '', $title ),
		'html'    => trim( $body->innerHTML ),
		'actions' => $actions,
	);
}
