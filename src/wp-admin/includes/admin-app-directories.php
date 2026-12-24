<?php
/**
 * Admin app: the directories of plugins and themes.
 *
 * @see gutenberg/routes/admin-screen/directory/
 *
 * @package WordPress
 * @subpackage Administration
 */

use Dom\Element;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The names of the DOM.

/**
 * Reads the plugins that `plugin-install.php` prints, and removes from the page what the app draws.
 *
 * The cards have what the filters of plugins changed, such as other links. The numbers are from
 * the directory, because a card only has them as text.
 *
 * @global WP_Plugin_Install_List_Table $wp_list_table The list.
 * @global string                       $tab           The current tab.
 *
 * @param Element $body What the file printed.
 * @return array|null {
 *     The directory, or null for a tab that a plugin prints on its own.
 *
 *     @type array[]     $items      The plugins. See `Plugin` in gutenberg/routes/admin-screen/directory/types.ts.
 *     @type int         $totalItems How many plugins there are.
 *     @type int         $totalPages How many pages they have.
 *     @type int         $page       The current page.
 *     @type string      $tab        The current tab.
 *     @type string      $search     What the user searches for.
 *     @type string      $searchType What the search looks at: `term`, `author` or `tag`.
 *     @type string|null $problem    Why the directory did not answer.
 *     @type array|null  $upload     The form for a file. See wp_admin_app_read_plugin_upload().
 *     @type array|null  $favorites  The form for the favorites of a user, with the `user` and a `nonce`.
 *     @type string      $intro      The markup above the plugins.
 * }
 */
function wp_admin_app_read_plugin_directory( $body ) {
	global $wp_list_table, $tab;

	$wrap  = $body->querySelector( '.wrap' );
	$list  = $wrap?->querySelector( '#plugin-filter' );
	$nonce = $wrap?->querySelector( 'form #wporg-username-nonce' );
	if ( ! $list && ! $nonce ) {
		return null;
	}

	$items = array();
	foreach ( $list ? (array) $wp_list_table->items : array() as $plugin ) {
		$plugin = (array) $plugin;
		$card   = $list->querySelector( '.plugin-card-' . sanitize_html_class( $plugin['slug'] ) );
		if ( $card ) {
			$items[] = wp_admin_app_read_plugin_card( $card, $plugin );
		}
	}

	$get_text = array( 'WP_Admin_App_Screen', 'get_text' );
	$upload   = wp_admin_app_read_plugin_upload( $body );
	$problem  = $list?->querySelector( '#the-list > .error p' );
	$parts    = array( '.upload-plugin-wrap', 'p:has(+ .wp-filter)', '.wp-filter', 'br', '.spinner', '.screen-reader-text' );
	if ( $nonce ) {
		$form    = $nonce->closest( 'form' );
		$user    = $form->querySelector( '[name="user"]' )->getAttribute( 'value' );
		$parts[] = 'p:has(+ form #wporg-username-nonce)';
		$parts[] = 'form:has(#wporg-username-nonce)';
	}
	$data = array(
		'items'      => $items,
		'totalItems' => $items ? (int) $wp_list_table->get_pagination_arg( 'total_items' ) : 0,
		'totalPages' => $items ? (int) $wp_list_table->get_pagination_arg( 'total_pages' ) : 0,
		'page'       => $wp_list_table->get_pagenum(),
		'tab'        => $tab,
		'search'     => 'search' === $tab ? wp_unslash( $_REQUEST['s'] ?? '' ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
		'searchType' => wp_unslash( $_REQUEST['type'] ?? 'term' ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
		'problem'    => $problem ? $get_text( $problem ) : null,
		'upload'     => $upload,
		'favorites'  => $nonce ? array(
			'user'  => $user,
			'nonce' => $nonce->getAttribute( 'value' ),
		) : null,
	);

	// What plugins print above the list stays there.
	$controls = $list?->querySelector( '.tablenav.top .actions' );
	if ( $controls && '' !== trim( $controls->innerHTML ) ) {
		$list->before( $controls );
	}
	$list?->remove();
	foreach ( $parts as $part ) {
		foreach ( iterator_to_array( $wrap->querySelectorAll( $part ) ) as $element ) {
			if ( $element->parentNode === $wrap ) {
				$element->remove();
			}
		}
	}
	$data['intro'] = trim( $wrap->innerHTML );
	$wrap->remove();
	return $data;
}

/**
 * Reads the card of a plugin.
 *
 * @param Element $card   The card.
 * @param array   $plugin What the directory knows about the plugin.
 * @return array The plugin. See `Plugin` in gutenberg/routes/admin-screen/directory/types.ts.
 */
function wp_admin_app_read_plugin_card( $card, $plugin ) {
	$get_text = array( 'WP_Admin_App_Screen', 'get_text' );
	$action   = null;
	$links    = array();
	foreach ( $card->querySelectorAll( '.plugin-action-buttons > li' ) as $item ) {
		$control = $item->querySelector( '.button' );
		if ( ! $action && $control ) {
			$action = array(
				'type'     => array_find( array( 'install', 'update', 'activate' ), static fn( $type ) => $control->matches( ".$type-now" ) ),
				'label'    => $get_text( $control ),
				'name'     => $control->getAttribute( 'aria-label' ),
				'url'      => $control->getAttribute( 'href' ),
				'plugin'   => $control->getAttribute( 'data-plugin' ),
				'isActive' => ! $control->hasAttribute( 'href' ) && _x( 'Active', 'plugin' ) === $get_text( $control ),
			);
		} elseif ( ! $item->querySelector( '.open-plugin-details-modal' ) && '' !== trim( $item->innerHTML ) ) {
			// The app opens the details with the name.
			$links[] = trim( $item->innerHTML );
		}
	}

	$updated = strtotime( (string) ( $plugin['last_updated'] ?? '' ) );
	return array(
		'slug'        => $plugin['slug'],
		'name'        => $get_text( $card->querySelector( '.name' ) ),
		'icon'        => $card->querySelector( '.plugin-icon' )?->getAttribute( 'src' ),
		'author'      => $get_text( $card->querySelector( '.authors' ) ),
		'description' => $get_text( $card->querySelector( '.desc p' ) ),
		// Why it does not work here, or which other plugins it needs.
		'notes'       => array_map(
			static function ( $note ) {
				return array(
					'isError' => $note->matches( '.notice-error' ),
					'html'    => trim( $note->innerHTML ),
				);
			},
			iterator_to_array( $card->querySelectorAll( '.notice' ) )
		),
		'action'      => $action,
		'links'       => $links,
		'rating'      => (float) ( $plugin['rating'] ?? 0 ),
		'ratingCount' => (int) ( $plugin['num_ratings'] ?? 0 ),
		'installs'    => $get_text( $card->querySelector( '.column-downloaded' ) ),
		/* translators: %s: Human-readable time difference. */
		'updated'     => $updated ? sprintf( __( 'Updated %s ago' ), human_time_diff( $updated ) ) : '',
		'untested'    => $get_text( $card->querySelector( '.compatibility-untested' ) ),
	);
}

/**
 * Reads the form that uploads a plugin or a theme.
 *
 * @param Element $body What the file printed.
 * @return array|null {
 *     The form, or null when the user can not upload one.
 *
 *     @type string $url   Where the file goes.
 *     @type string $nonce The nonce.
 *     @type string $field The name of the field.
 *     @type string $label The label of the field.
 *     @type string $help  What it is for.
 * }
 */
function wp_admin_app_read_plugin_upload( $body ) {
	$form = $body->querySelector( '.wp-upload-form' );
	$file = $form?->querySelector( 'input[type="file"]' );
	if ( ! $file ) {
		return null;
	}
	return array(
		'url'   => $form->getAttribute( 'action' ),
		'nonce' => $form->querySelector( '[name="_wpnonce"]' )->getAttribute( 'value' ),
		'field' => $file->getAttribute( 'name' ),
		'label' => trim( $form->querySelector( 'label' )->textContent ),
		'help'  => WP_Admin_App_Screen::get_text( $body->querySelector( '.install-help' ) ),
	);
}
