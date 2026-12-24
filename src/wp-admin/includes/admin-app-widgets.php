<?php
/**
 * Admin app: the classic screen for widgets.
 *
 * @see gutenberg/routes/admin-screen/widgets/
 *
 * @package WordPress
 * @subpackage Administration
 */

use Dom\Element;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The names of the DOM.

/**
 * Reads the classic screen for widgets.
 *
 * The app draws the areas and what is around each widget. The form of a widget stays the element that WordPress
 * printed, because the scripts of widgets know it.
 *
 * @param Element $body The content of the screen.
 * @return array|null {
 *     The data for the component, or null when the screen shows the form of one widget, for the accessibility mode.
 *
 *     @type array[] $areas {
 *         The widget areas, with the ones that do not show on the site at the end.
 *
 *         @type string   $id          The ID.
 *         @type string   $name        The name.
 *         @type string   $description What it is for. HTML.
 *         @type string   $kind        'theme', 'inactive' for the widgets that nobody uses, or 'orphaned' for an area
 *                                     that the theme does not have any more.
 *         @type string[] $widgets     The IDs of its widgets.
 *     }
 *     @type array[] $widgets       The widgets by their ID, with a `name`, a `title`, and `hasOptions`. The part
 *                                  `widget-` and the ID has the markup.
 *     @type array[] $available     The widgets to add. See wp_admin_app_read_available_widget().
 *     @type string  $nonce         For saving widgets and their order.
 *     @type string  $inactiveNonce For deleting all that nobody uses.
 * }
 */
function wp_admin_app_read_widgets( $body ) {
	$wrap  = $body->querySelector( '.wrap' );
	$right = $wrap?->querySelector( '#widgets-right' );
	$nonce = $wrap?->querySelector( '#_wpnonce_widgets' );
	if ( ! $right || ! $nonce ) {
		return null;
	}

	$get_text = array( 'WP_Admin_App_Screen', 'get_text' );
	$areas    = array();
	$others   = array();
	$widgets  = array();
	$parts    = array();
	foreach ( $wrap->querySelectorAll( '.widgets-sortables' ) as $list ) {
		$area = array(
			'id'          => $list->id,
			'name'        => $get_text( $list->querySelector( '.sidebar-name h2' ) ),
			'description' => trim( (string) $list->querySelector( '.sidebar-description .description' )?->innerHTML ),
			'kind'        => match ( true ) {
				'wp_inactive_widgets' === $list->id => 'inactive',
				str_starts_with( $list->id, 'orphaned_widgets' ) => 'orphaned',
				default => 'theme',
			},
			'widgets'     => array(),
		);
		foreach ( iterator_to_array( $list->childNodes ) as $element ) {
			// PHP 8.4 neither has `children` nor `:scope`.
			if ( ! $element instanceof Element || ! $element->classList->contains( 'widget' ) ) {
				continue;
			}
			$id                    = (string) $element->querySelector( '.widget-id' )?->getAttribute( 'value' );
			$area['widgets'][]     = $id;
			$widgets[ $id ]        = wp_admin_app_read_widget( $element );
			$parts[ "widget-$id" ] = $body->ownerDocument->saveHtml( $element );
		}
		if ( 'theme' === $area['kind'] ) {
			$areas[] = $area;
		} else {
			$others[ $area['kind'] . $area['id'] ] = $area;
		}
	}
	// The ones that the theme does not have come after the ones that nobody uses.
	ksort( $others );

	$available = array();
	foreach ( $wrap->querySelectorAll( '#widget-list > .widget' ) as $element ) {
		$available[] = wp_admin_app_read_available_widget( $element );
	}

	$data = array(
		'type'          => 'widgets',
		'kind'          => 'form',
		'areas'         => array( ...$areas, ...array_values( $others ) ),
		'widgets'       => (object) $widgets,
		'available'     => $available,
		'nonce'         => $nonce->getAttribute( 'value' ),
		'inactiveNonce' => (string) $wrap->querySelector( '#_wpnonce_remove_inactive_widgets' )?->getAttribute( 'value' ),
	);

	foreach ( iterator_to_array( $body->querySelectorAll( '.widget-access-link, .widget-liquid-left, .widget-liquid-right, .widgets-chooser, .wrap > br.clear' ) ) as $element ) {
		$element->remove();
	}
	$sections      = wp_admin_app_read_plugin_sections( $body, __( 'More settings' ) );
	$data['parts'] = $parts + $sections['parts'];
	return $data + $sections;
}

/**
 * Reads what the app shows of a widget without its form.
 *
 * @param Element $element The element of the widget.
 * @return array The `name` of the kind of widget, the `title` that someone gave it, and whether it `hasOptions`.
 */
function wp_admin_app_read_widget( $element ) {
	$heading = $element->querySelector( '.widget-title h3' );
	$heading?->querySelector( '.in-widget-title' )?->remove();
	return array(
		'name'       => WP_Admin_App_Screen::get_text( $heading ),
		// The classic script finds it like this, too.
		'title'      => wp_admin_app_get_plain_text( $element->querySelector( '.widget-content input[id*="-title"]' )?->getAttribute( 'value' ) ),
		'hasOptions' => ! $element->querySelector( '.widget-control-noform' ),
	);
}

/**
 * Reads a widget that the user can add.
 *
 * @param Element $element The element of the widget in the list.
 * @return array {
 *     The widget, on top of wp_admin_app_read_widget().
 *
 *     @type string      $id          The ID, or the first part of it when there can be several of this widget.
 *     @type string      $description What it does.
 *     @type int|null    $number      The number of the next one. Null when there can only be one.
 *     @type bool        $isUsed      Whether that one is in an area.
 *     @type string      $html        The markup, with `__i__` for the number.
 * }
 */
function wp_admin_app_read_available_widget( $element ) {
	$is_used = 'multi' !== $element->querySelector( '.add_new' )->getAttribute( 'value' ) && $element->hasAttribute( 'style' );
	$number  = 'multi' === $element->querySelector( '.add_new' )->getAttribute( 'value' ) ? (int) $element->querySelector( '.multi_number' )->getAttribute( 'value' ) : null;
	$element->removeAttribute( 'style' );
	return array(
		'id'          => (string) $element->querySelector( null === $number ? '.widget-id' : '.id_base' )->getAttribute( 'value' ),
		'description' => WP_Admin_App_Screen::get_text( $element->querySelector( '.widget-description' ) ),
		'number'      => $number,
		'isUsed'      => $is_used,
		'html'        => $element->ownerDocument->saveHtml( $element ),
	) + wp_admin_app_read_widget( $element );
}
