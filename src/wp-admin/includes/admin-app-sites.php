<?php
/**
 * Admin app: the screens that only a site in a network has.
 *
 * @see gutenberg/routes/admin-screen/sites/
 *
 * @package WordPress
 * @subpackage Administration
 */

use Dom\Element;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The names of the DOM.

/**
 * Reads the sites of the user.
 *
 * @param Element $body The content of the screen.
 * @return array {
 *     The data for the component.
 *
 *     @type array[]  $sites {
 *         The sites.
 *
 *         @type int          $id      The ID.
 *         @type string       $name    The name.
 *         @type string       $address The address, without the protocol.
 *         @type array[]|null $links   The `label` and the `url` of each link. Null when a plugin adds something else, which is
 *                                     in the part `links-` and the ID.
 *     }
 *     @type array[]  $fields  The hidden fields of the form, with its nonce.
 *     @type int|null $primary The ID of the primary site. Null when there is nothing to choose.
 *     @type bool     $canSave Whether a plugin adds settings, which need a button to save.
 * }
 */
function wp_admin_app_read_my_sites( $body ) {
	$form  = $body->querySelector( '#myblogs' );
	$list  = $form?->querySelector( '.my-sites' );
	$sites = array();
	$parts = array();
	$blogs = array_values( get_blogs_of_user( get_current_user_id() ) );
	if ( $list ) {
		foreach ( iterator_to_array( $list->querySelectorAll( '.my-sites > li' ) ) as $index => $element ) {
			$blog = $blogs[ $index ] ?? null;
			if ( ! $blog ) {
				break;
			}
			$id      = (int) $blog->userblog_id;
			$name    = $element->querySelector( 'h2' );
			$actions = $element->querySelector( '.my-sites-actions' );
			$links   = $actions ? wp_admin_app_read_site_links( $actions ) : array();
			$sites[] = array(
				'id'      => $id,
				'name'    => WP_Admin_App_Screen::get_text( $name ),
				'address' => untrailingslashit( $blog->domain . $blog->path ),
				'links'   => $links,
			);
			if ( null === $links ) {
				$parts[ "links-$id" ] = trim( $actions->innerHTML );
			}
			$name?->remove();
			$actions?->remove();
			if ( '' !== trim( $element->innerHTML ) ) {
				$parts[ "site-$id" ] = trim( $element->innerHTML );
			}
			$element->remove();
		}
	}

	$select = $form?->querySelector( 'select[name="primary_blog"]' );
	$fields = $form ? wp_admin_app_read_hidden_fields( $form ) : array();
	if ( $form ) {
		$primary = $select?->querySelector( 'option[selected]' ) ?? $select?->querySelector( 'option' );
		// What is left is from plugins: the settings for all sites, which are in the list, and what is above it.
		foreach ( iterator_to_array( $form->querySelectorAll( '#myblogs > input[type="hidden"], #myblogs > .submit, #myblogs > br, .my-sites > h2:first-child' ) ) as $element ) {
			$element->remove();
		}
		( $select?->closest( 'table' ) ?? $form->querySelector( '#myblogs > table.form-table' ) )?->remove();
		$global = trim( (string) $list?->innerHTML );
		$list?->remove();
		$above = trim( $form->innerHTML );
		if ( '' !== $above . $global ) {
			$parts['settings'] = $above . $global;
		}
	}

	return array(
		'type'        => 'my-sites',
		'kind'        => $parts ? 'form' : 'list',
		'description' => null,
		'sites'       => $sites,
		'fields'      => $fields,
		'primary'     => $select ? (int) $primary?->getAttribute( 'value' ) : null,
		'canSave'     => (bool) array_filter(
			array_keys( $parts ),
			static function ( $name ) {
				return ! str_starts_with( $name, 'links-' );
			}
		),
		'parts'       => $parts,
	);
}

/**
 * Reads the links of a site.
 *
 * @param Element $actions The element with the links.
 * @return array[]|null The `label` and the `url` of each, or null when there is more than links.
 */
function wp_admin_app_read_site_links( $actions ) {
	$links = array();
	foreach ( $actions->childNodes as $node ) {
		if ( ! $node instanceof Element ) {
			if ( '' !== trim( $node->nodeValue ?? '', " \t\n\r|" ) ) {
				return null;
			}
			continue;
		}
		if ( ! $node->matches( 'a[href]:not([onclick], [target], [id], [data-wp-lists])' ) || $node->querySelector( '*' ) ) {
			return null;
		}
		$links[] = array(
			'label' => WP_Admin_App_Screen::get_text( $node ),
			'url'   => $node->getAttribute( 'href' ),
		);
	}
	return $links;
}

/**
 * Reads the form that asks to delete the current site. WordPress sends an email with a link, and only that
 * link deletes the site.
 *
 * @param Element $body The content of the screen.
 * @return array|null {
 *     The data for the component, or null when a plugin replaced the screen.
 *
 *     @type string   $site         The name of the site.
 *     @type string   $address      Its address.
 *     @type string[] $texts        What WordPress says about it.
 *     @type bool     $isSent       Whether the email is on its way.
 *     @type array[]  $fields       The hidden fields of the form, with its nonce.
 *     @type string   $confirmation The label of the control that confirms it.
 *     @type string   $button       The label of the button.
 * }
 */
function wp_admin_app_read_delete_site( $body ) {
	$site  = get_site();
	$form  = $body->querySelector( 'form[name="deletedirect"]' );
	$texts = array();
	foreach ( $body->querySelectorAll( '.wrap > p' ) as $text ) {
		$texts[] = WP_Admin_App_Screen::get_text( $text );
	}
	if ( ! $texts ) {
		return null;
	}
	return array(
		'type'         => 'delete-site',
		'site'         => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
		'address'      => untrailingslashit( $site->domain . $site->path ),
		'texts'        => $texts,
		'isSent'       => ! $form,
		'fields'       => $form ? wp_admin_app_read_hidden_fields( $form ) : array(),
		'confirmation' => WP_Admin_App_Screen::get_text( $form?->querySelector( 'label[for="confirmdelete"]' ) ),
		'button'       => (string) $form?->querySelector( 'input[type="submit"]' )?->getAttribute( 'value' ),
	);
}
