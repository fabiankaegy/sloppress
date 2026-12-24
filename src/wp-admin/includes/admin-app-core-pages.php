<?php
/**
 * Admin app: the screens that are only for WordPress itself.
 *
 * Their files run as always, with their checks. These functions read what the files print,
 * so that a new version of WordPress can change the texts and the rules.
 *
 * @see gutenberg/routes/admin-screen/core-pages/
 *
 * @package WordPress
 * @subpackage Administration
 */

use Dom\Element;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The names of the DOM.

/**
 * Returns the sentence below the title of a screen about WordPress, or of the one where an
 * application asks for access.
 *
 * @param Element $body What the file printed.
 * @return string The sentence, or an empty string.
 */
function wp_admin_app_read_introduction( $body ) {
	return WP_Admin_App_Screen::get_text( $body->querySelector( '.about__header-text, .auth-app-card > .title' ) );
}

/**
 * Reads the request of an application for access to the account of the user.
 *
 * @param Element $body What `authorize-application.php` printed.
 * @return array|null {
 *     The request, or null when there is no form.
 *
 *     @type string   $name         The name of the application.
 *     @type string   $nameLabel    The label for the name of the password.
 *     @type string   $appId        The ID of the application.
 *     @type string   $question     What the user decides.
 *     @type string   $successUrl   Where the password goes, or an empty string when the user enters it.
 *     @type string   $host         The same in short.
 *     @type string   $result       What happens after the user approves.
 *     @type string   $caution      When not to approve.
 *     @type string   $confirmation What the user has to confirm before that.
 *     @type string   $userLogin    The username.
 *     @type string   $siteUrl      The URL of the site.
 *     @type string   $dashboardUrl The URL of the dashboard.
 *     @type string   $profileUrl   The URL of the application passwords of the user.
 *     @type string[] $parts        The markup of plugins as `fields`, and the text about other sites of the network as `sites`.
 * }
 */
function wp_admin_app_read_authorization( $body ) {
	$form = $body->querySelector( '.auth-app-card form' );
	if ( ! $form ) {
		return null;
	}

	// Plugins print their fields between the last element of WordPress and the buttons.
	$fields  = '';
	$is_past = false;
	foreach ( iterator_to_array( $form->childNodes ) as $node ) {
		if ( ! $node instanceof Element ) {
			$fields .= $is_past ? $form->ownerDocument->saveHtml( $node ) : '';
		} elseif ( $node->matches( '.form-field:has(#app_name)' ) ) {
			$is_past = true;
		} elseif ( $node->matches( '#approve, #reject' ) ) {
			$is_past = false;
		} elseif ( $is_past && ! $node->matches( '.auth-app-warning, .auth-app-checkbox' ) ) {
			$fields .= $form->ownerDocument->saveHtml( $node );
		}
	}

	$get_text  = static fn( $selector ) => WP_Admin_App_Screen::get_text( $form->querySelector( $selector ) );
	$get_value = static fn( $selector ) => (string) $form->querySelector( $selector )?->getAttribute( 'value' );
	$sites     = $form->querySelector( 'p:has(a[href*="my-sites.php"])' );

	return array(
		'name'         => $get_value( '#app_name' ),
		'nameLabel'    => $get_text( 'label[for="app_name"]' ),
		'appId'        => $get_value( '[name="app_id"]' ),
		'question'     => $get_text( 'p' ),
		'successUrl'   => $get_value( '[name="success_url"]' ),
		'host'         => $get_text( '.auth-app-host' ),
		'result'       => $get_text( '.auth-app-warning p' ),
		'caution'      => $get_text( '.auth-app-caution' ),
		'confirmation' => $get_text( 'label[for="confirm_external_redirect"]' ),
		'userLogin'    => wp_get_current_user()->user_login,
		'siteUrl'      => site_url(),
		'dashboardUrl' => admin_url(),
		'profileUrl'   => admin_url( 'profile.php#application-passwords-section' ),
		'parts'        => array_filter(
			array(
				'fields' => trim( $fields ),
				'sites'  => $sites ? $sites->innerHTML : '',
			)
		),
	);
}

/**
 * Reads the options that `options.php` prints, or the settings of a site in the network admin.
 * The file decides which of them can change.
 *
 * @param Element $body What the file printed.
 * @return array|null {
 *     The options, or null when there is no form.
 *
 *     @type string     $url    The URL of the form.
 *     @type string[][] $fields The names and values that the form always sends.
 *     @type string     $prefix The name of the field for a control, such as `option[%s]`.
 *     @type bool       $isList Whether the form says which options it sends.
 *     @type array[]    $items  The options, each with its `name`, its `value`, and whether it `isEditable`.
 *     @type string[]   $parts  What plugins add to the form, as `fields`.
 * }
 */
function wp_admin_app_read_all_settings( $body ) {
	$is_site = ! $body->querySelector( '#all-options' );
	$form    = $body->querySelector( '#all-options, form[action^="site-settings.php"]' );
	if ( ! $form ) {
		return null;
	}

	$fields = array();
	foreach ( iterator_to_array( $form->querySelectorAll( 'input[type="hidden"][name]:not(tr *)' ) ) as $input ) {
		if ( 'page_options' !== $input->getAttribute( 'name' ) ) {
			$fields[] = array( $input->getAttribute( 'name' ), $input->getAttribute( 'value' ) ?? '' );
		}
		$input->remove();
	}
	$reserved = array( 'action', 'option_page', 'page_options', '_wpnonce', '_wp_http_referer' );
	$items    = array();
	foreach ( iterator_to_array( $form->querySelectorAll( $is_site ? 'tr :is([name^="option["], td > code)' : 'tr :is(input, textarea)' ) ) as $control ) {
		$name = $control->getAttribute( 'name' ) ?? '';
		if ( $is_site ) {
			$row  = $control->closest( 'tr' );
			$name = '' !== $name ? substr( $name, strlen( 'option[' ), -1 ) : WP_Admin_App_Screen::get_text( $row->querySelector( 'th' ) );
			$row->remove();
		}
		$items[] = array(
			'name'       => $name,
			'value'      => $control->matches( 'textarea, code' ) ? $control->textContent : $control->getAttribute( 'value' ),
			// PHP changes some characters in the names of fields, and the form has its own fields. The classic
			// screen empties such an option.
			'isEditable' => ! $control->matches( '.disabled, code' ) && ( $is_site ? ! preg_match( '/[[\]]/', $name ) : ! preg_match( '/[\s.,[]/', $name ) && ! in_array( $name, $reserved, true ) ),
		);
	}
	$form->querySelector( '.submit' )?->remove();
	return array(
		'url'    => $is_site ? 'site-settings.php?action=update-site' : 'options.php',
		'fields' => $fields,
		'prefix' => $is_site ? 'option[%s]' : '%s',
		'isList' => ! $is_site,
		'items'  => $items,
		'parts'  => $is_site && $form->querySelector( 'table :is(td, th, input)' ) ? array( 'fields' => trim( $form->innerHTML ) ) : array(),
	);
}
