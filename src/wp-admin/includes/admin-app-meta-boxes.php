<?php
/**
 * Admin app: the meta boxes of a form.
 *
 * WordPress prints them as always, in the order that the user has chosen. This reads them, so
 * that React can draw the boxes. What a plugin prints in one keeps its markup.
 *
 * @see gutenberg/routes/admin-screen/meta-boxes/
 *
 * @package WordPress
 * @subpackage Administration
 */

use Dom\Element;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The names of the DOM.

/**
 * Reads the meta boxes that do_meta_boxes() printed for the current screen.
 *
 * @param Element    $root       The element with the boxes.
 * @param callable[] $components The boxes that the app has a component for, with the callback of WordPress. When
 *                               a plugin replaced that, the box has the markup of the plugin.
 * @param string[]   $fixed      The boxes that the form has in another place, such as the one with the button to save.
 * @return array {
 *     The boxes.
 *
 *     @type array    $boxes {
 *         The data for `useMetaBoxes()`.
 *
 *         @type string     $page    The ID of the screen, for the options of the user.
 *         @type string[][] $columns The IDs of the boxes in 'normal', 'side' and 'advanced'.
 *         @type string[][] $fixed   The same for the `$fixed` ones.
 *         @type string[]   $closed  The IDs of those that only show their title.
 *         @type string[]   $hidden  The IDs of those that do not show.
 *         @type object     $widgets The boxes, by ID, with a `title`, the `classes` of plugins, and whether the app `hasComponent`.
 *         @type string[]   $nonces  The nonces for `boxes` and for their `order`.
 *     }
 *     @type string[] $parts The markup in the boxes without a component, by `box-` and the ID.
 * }
 */
function wp_admin_app_read_meta_boxes( $root, $components = array(), $fixed = array() ) {
	$data  = array(
		'page'    => get_current_screen()->id,
		'columns' => array(),
		'fixed'   => array(),
		'closed'  => array(),
		'hidden'  => array(),
		'widgets' => array(),
		'nonces'  => array(
			'boxes' => wp_create_nonce( 'closedpostboxes' ),
			'order' => wp_create_nonce( 'meta-box-order' ),
		),
	);
	$parts = array();
	foreach ( array( 'normal', 'side', 'advanced' ) as $index => $context ) {
		$data['columns'][ $index ] = array();
		$data['fixed'][ $index ]   = array();
		$list                      = $root->querySelector( "#$context-sortables" );
		foreach ( $list ? WP_Admin_App_Screen::get_children( $list ) : array() as $element ) {
			$id = $element->id;
			if ( ! $element->matches( '.postbox' ) || isset( $data['widgets'][ $id ] ) ) {
				continue;
			}
			if ( in_array( $id, $fixed, true ) ) {
				$data['fixed'][ $index ][] = $id;
				continue;
			}
			$has_component               = isset( $components[ $id ] ) && wp_admin_app_get_meta_box_callback( $id ) === $components[ $id ];
			$data['columns'][ $index ][] = $id;
			if ( $element->matches( '.closed' ) ) {
				$data['closed'][] = $id;
			}
			if ( $element->matches( '.hide-if-js' ) ) {
				$data['hidden'][] = $id;
			}
			$title = $element->querySelector( '.hndle' );
			foreach ( iterator_to_array( $title?->querySelectorAll( '.hide-if-js, .postbox-title-action' ) ?? array() ) as $hidden ) {
				$hidden->remove();
			}
			$data['widgets'][ $id ] = array(
				'id'           => $id,
				'title'        => WP_Admin_App_Screen::get_text( $title ),
				'classes'      => implode( ' ', array_diff( iterator_to_array( $element->classList ), array( 'postbox', 'closed', 'hide-if-js' ) ) ),
				'hasComponent' => $has_component,
				'hasControl'   => false,
				'canMove'      => true,
			);
			if ( ! $has_component ) {
				$parts[ "box-$id" ] = trim( $element->querySelector( '.inside' )?->innerHTML ?? '' );
			}
		}
	}
	$data['widgets'] = (object) $data['widgets'];
	return array(
		'boxes' => $data,
		'parts' => $parts,
	);
}

/**
 * Returns the callback of a meta box on the current screen.
 *
 * @global array $wp_meta_boxes The meta boxes.
 *
 * @param string $id The ID of the box.
 * @return callable|null The callback, or null when there is no such box.
 */
function wp_admin_app_get_meta_box_callback( $id ) {
	global $wp_meta_boxes;

	foreach ( $wp_meta_boxes[ get_current_screen()->id ] ?? array() as $priorities ) {
		foreach ( $priorities as $boxes ) {
			if ( ! empty( $boxes[ $id ]['callback'] ) ) {
				return $boxes[ $id ]['callback'];
			}
		}
	}
	return null;
}

/**
 * Reads the hidden fields of a form, such as its nonce. Those in a meta box stay there.
 *
 * @param Element $form The form.
 * @return array[] The `name`, the `value` and the `id` of each.
 */
function wp_admin_app_read_hidden_fields( $form ) {
	$fields = array();
	foreach ( $form->querySelectorAll( 'input[type="hidden"][name]' ) as $input ) {
		if ( ! $input->closest( '.postbox' ) ) {
			$fields[] = array(
				'name'  => $input->getAttribute( 'name' ),
				'value' => (string) $input->getAttribute( 'value' ),
				'id'    => $input->id,
			);
		}
	}
	return $fields;
}

/**
 * Takes the forms out of notices, for a screen that is one form. A form can not be in another one,
 * so the browser would end the one of the screen after the notices.
 *
 * The controls stay where they are, and belong to their form by its ID.
 *
 * @param string $html The notices.
 * @return string[] The notices, and the forms without their content.
 */
function wp_admin_app_take_forms( $html ) {
	if ( false === stripos( $html, '<form' ) ) {
		return array( $html, '' );
	}
	$document = Dom\HTMLDocument::createFromString( "<!DOCTYPE html><meta charset=\"utf-8\"><body>$html", LIBXML_NOERROR );
	$forms    = '';
	foreach ( iterator_to_array( $document->querySelectorAll( 'form' ) ) as $index => $form ) {
		$content = $document->createElement( 'div' );
		if ( ! $form->id ) {
			$form->id = "admin-app-notice-form-$index";
		}
		foreach ( $form->querySelectorAll( 'input, select, textarea, button, fieldset, output, object' ) as $control ) {
			$control->setAttribute( 'form', $form->id );
		}
		$form->replaceWith( $content );
		while ( $form->firstChild ) {
			$content->appendChild( $form->firstChild );
		}
		$forms .= $document->saveHtml( $form );
	}
	return array( $document->body->innerHTML, $forms );
}
