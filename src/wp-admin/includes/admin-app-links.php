<?php
/**
 * Admin app: the links, which only exist when a plugin turns them on.
 *
 * @see gutenberg/routes/admin-screen/links/
 *
 * @package WordPress
 * @subpackage Administration
 */

use Dom\Element;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The names of the DOM.

/**
 * Prepares the row of a link.
 *
 * @param array $row The row.
 * @return array The row.
 */
function wp_admin_app_prepare_link_row( $row ) {
	if ( isset( $row['cells']['rel'] ) && '<br>' === $row['cells']['rel'] ) {
		$row['cells']['rel'] = '';
	}
	if ( isset( $row['actions']['delete'] ) ) {
		$row['actions']['delete']['href'] = wp_admin_app_get_delete_link_url( $row['id'] );
	}
	return $row;
}

/**
 * Returns the URL that deletes a link. It is the one of the bulk action, because that says what it did.
 *
 * @param int $link_id The ID of the link.
 * @return string The URL.
 */
function wp_admin_app_get_delete_link_url( $link_id ) {
	return add_query_arg(
		array(
			'action'      => 'delete',
			'linkcheck[]' => (int) $link_id,
			'_wpnonce'    => wp_create_nonce( 'bulk-bookmarks' ),
		),
		admin_url( 'link-manager.php' )
	);
}

/**
 * Reads the form for a link.
 *
 * @global object $link The link.
 *
 * @param Element $body The content of the screen.
 * @return array|null {
 *     The data for the component, or null when there is no form.
 *
 *     @type int           $id            The ID of the link, or 0 for a new one.
 *     @type string        $formId        The ID of the form.
 *     @type array[]       $fields        The hidden fields of the form.
 *     @type array         $values        What the link has. A value is null when its box is not there, or is the one of a plugin.
 *     @type array[]|null  $categories    The categories, with an `id`, a `name`, and whether the link `isChecked`.
 *     @type string        $categoryNonce The nonce to add a category. It is empty when the user can not do that.
 *     @type string|null   $deleteUrl     The URL that deletes the link.
 *     @type bool          $hasSubmitPart Whether a plugin adds something to the box with the button.
 *     @type array         $metaBoxes     The meta boxes. See wp_admin_app_read_meta_boxes().
 * }
 */
function wp_admin_app_read_link_form( $body ) {
	global $link;

	$form = $body->querySelector( 'form#editlink, form#addlink' );
	if ( ! $form || ! $link ) {
		return null;
	}

	$get_value = static function ( $selector ) use ( $form ) {
		$control = $form->querySelector( $selector );
		if ( ! $control ) {
			return null;
		}
		return $control->matches( 'textarea' ) ? $control->textContent : (string) $control->getAttribute( 'value' );
	};

	$categories = null;
	$checklist  = $form->querySelector( '#categorychecklist' );
	if ( $checklist ) {
		$categories = array();
		foreach ( $checklist->querySelectorAll( 'input[type="checkbox"]' ) as $checkbox ) {
			$categories[] = array(
				'id'        => (int) $checkbox->getAttribute( 'value' ),
				'name'      => WP_Admin_App_Screen::get_text( $checkbox->closest( 'label' ) ),
				'isChecked' => $checkbox->hasAttribute( 'checked' ),
			);
		}
	}

	$link_id = (int) ( $link->link_id ?? 0 );
	$data    = array(
		'type'          => 'link',
		'kind'          => 'form',
		'id'            => $link_id,
		'formId'        => $form->id,
		'fields'        => wp_admin_app_read_hidden_fields( $form ),
		'values'        => array(
			'name'        => (string) $get_value( '#link_name' ),
			'url'         => (string) $get_value( '#link_url' ),
			'description' => (string) $get_value( '#link_description' ),
			'isPrivate'   => (bool) $form->querySelector( '#link_private[checked]' ),
			'target'      => (string) $get_value( 'input[name="link_target"][checked]' ),
			'rel'         => (string) $get_value( '#link_rel' ),
			'image'       => (string) $get_value( '#link_image' ),
			'rss'         => (string) $get_value( '#rss_uri' ),
			'notes'       => (string) $get_value( '#link_notes' ),
			'rating'      => (string) ( $get_value( '#link_rating option[selected]' ) ?? '0' ),
		),
		'categories'    => $categories,
		'categoryNonce' => current_user_can( get_taxonomy( 'link_category' )->cap->manage_terms ) ? wp_create_nonce( 'add-link-category' ) : '',
		'deleteUrl'     => $form->querySelector( '#delete-action a.submitdelete' ) ? wp_admin_app_get_delete_link_url( $link_id ) : null,
	);

	$boxes  = wp_admin_app_read_meta_boxes(
		$form,
		array(
			'linkcategorydiv' => 'link_categories_meta_box',
			'linktargetdiv'   => 'link_target_meta_box',
			'linkxfndiv'      => 'link_xfn_meta_box',
			'linkadvanceddiv' => 'link_advanced_meta_box',
		),
		array( 'linksubmitdiv' )
	);
	$submit = wp_admin_app_read_link_submit_box( $form );
	$parts  = $boxes['parts'];
	if ( '' !== $submit ) {
		$parts['submit'] = $submit;
	}
	return $data + array(
		'hasSubmitPart' => '' !== $submit,
		'metaBoxes'     => $boxes['boxes'],
		'parts'         => $parts,
	);
}

/**
 * Returns what plugins add around the button that saves a link.
 *
 * @param Element $form The form.
 * @return string The markup, or an empty string when there is nothing.
 */
function wp_admin_app_read_link_submit_box( $form ) {
	$html = '';
	// `submitlink_box` runs before the boxes and in this one.
	$side = $form->querySelector( '#postbox-container-1' );
	$box  = $form->querySelector( '#linksubmitdiv .inside' );
	$form->querySelector( '#side-sortables' )?->remove();
	if ( $box ) {
		$known = '#submitlink > #minor-publishing > div:first-child, #minor-publishing-actions, .misc-pub-private, #delete-action, #publishing-action, .clear';
		foreach ( iterator_to_array( $box->querySelectorAll( $known ) ) as $element ) {
			$element->remove();
		}
		// What is left of the box has a background, also when nothing is in it.
		foreach ( array_reverse( iterator_to_array( $box->querySelectorAll( '#minor-publishing, #misc-publishing-actions, #major-publishing-actions' ) ) ) as $element ) {
			if ( ! $element->firstElementChild && '' === trim( $element->textContent ) ) {
				$element->remove();
			}
		}
	}
	foreach ( array_filter( array( $side, $box ) ) as $element ) {
		if ( '' !== WP_Admin_App_Screen::get_text( $element ) || $element->querySelector( 'input, select, textarea, button, img, iframe, script, style' ) ) {
			$html .= trim( $element->innerHTML );
		}
	}
	return $html;
}
