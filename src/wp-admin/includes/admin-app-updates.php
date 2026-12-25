<?php
/**
 * Admin app: the updates of WordPress, plugins, themes, and translations.
 *
 * `update-core.php` runs as always, and prints what the classic screen shows. This reads it,
 * and React draws the screen from that. What a plugin prints keeps its markup.
 *
 * @see gutenberg/routes/admin-screen/maintenance/
 *
 * @package WordPress
 * @subpackage Administration
 */

use Dom\Element;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The names of the DOM.

/**
 * Reads the updates.
 *
 * @param Element $body The content of the screen.
 * @return array|null {
 *     The data. Null for the pages that show how an update went, and those of plugins.
 *
 *     @type string     $version      The current version of WordPress, such as "Current version: 7.2".
 *     @type string     $checkUrl     The URL that looks for updates again.
 *     @type array|null $core         The updates of WordPress. See wp_admin_app_read_core_updates().
 *     @type array|null $plugins      The updates of plugins. See wp_admin_app_read_updates().
 *     @type array|null $themes       The same for themes.
 *     @type array|null $translations The same for translations.
 * }
 */
function wp_admin_app_read_updates_screen( $body ) {
	$wrap    = $body->querySelector( '.wrap' );
	$version = $wrap?->querySelector( '.wp-current-version' );
	$checked = $wrap?->querySelector( '.update-last-checked' );
	$link    = $checked?->querySelector( 'a[href]' );
	if ( ! $version || ! $link ) {
		return null;
	}
	$check_url = $link->getAttribute( 'href' );
	$link->remove();
	// What the screen is about.
	WP_Admin_App_Screen::get_children( $wrap )[0]->remove();

	$parts = array();
	$data  = array(
		'type'        => 'updates',
		'description' => array(
			'text' => WP_Admin_App_Screen::get_text( $checked ) . ' ' . __( 'Updates can take several minutes.' ),
			'link' => array(
				'text' => __( 'Learn more about updates' ),
				'url'  => __( 'https://wordpress.org/documentation/article/dashboard-updates-screen/' ),
			),
		),
		'version'     => WP_Admin_App_Screen::get_text( $version ),
		'checkUrl'    => $check_url,
		'core'        => wp_admin_app_read_core_updates( $wrap, $parts ),
	);
	$version->remove();
	$checked->remove();

	$data['plugins']      = wp_admin_app_read_updates( $wrap, 'plugins', __( 'Plugins' ), $parts );
	$data['themes']       = wp_admin_app_read_updates( $wrap, 'themes', __( 'Themes' ), $parts );
	$data['translations'] = wp_admin_app_read_updates( $wrap, 'translations', __( 'Translations' ), $parts );

	$sections = wp_admin_app_read_plugin_sections( $wrap, __( 'More updates' ) );
	// The classic screen asks for credentials on another page. The script for updates has a dialog.
	ob_start();
	wp_print_request_filesystem_credentials_modal();
	$credentials = trim( ob_get_clean() );
	if ( '' !== $credentials ) {
		$parts['credentials'] = $credentials;
	}
	$sections['parts'] += $parts;
	return $data + $sections;
}

/**
 * Reads the updates of WordPress itself, and removes them from the screen.
 *
 * @param Element  $wrap  The content of the screen.
 * @param string[] $parts The markup of plugins, by the name of the part. Gets one more.
 * @return array|null {
 *     The data, or null for a user who can not update WordPress.
 *
 *     @type string      $status      'latest', 'available', or 'development'.
 *     @type string      $title       The same in a sentence.
 *     @type string|null $warning     HTML that says to make a backup.
 *     @type array[]     $offers      The versions to update to. See wp_admin_app_read_core_update().
 *     @type string|null $note        HTML about the maintenance mode, or about the current version.
 *     @type array[]     $hidden      The versions that someone hid.
 *     @type array       $autoUpdates {
 *         Whether WordPress updates itself.
 *
 *         @type string|null $next   When it does the next time.
 *         @type string      $status What it does.
 *         @type array|null  $change The link that changes it, with a `label` and a `url`.
 *         @type bool        $isMore Whether plugins add something. That is in the part `auto-updates`.
 *     }
 * }
 */
function wp_admin_app_read_core_updates( $wrap, &$parts ) {
	$title  = $wrap->querySelector( 'h2.response' );
	$status = $wrap->querySelector( '.auto-update-status' );
	$offers = $wrap->querySelector( '.core-updates:not(.dismissed)' );
	if ( ! $title || ! $status || ! $offers ) {
		return null;
	}

	$next = $status->previousElementSibling;
	$next = $next->matches( '.update-last-checked' ) ? null : $next;
	$link = $status->querySelector( 'a.core-auto-update-settings-link' );
	$link = $link ? array(
		'label' => WP_Admin_App_Screen::get_text( $link ),
		'url'   => $link->getAttribute( 'href' ),
		'html'  => WP_Admin_App_Screen::take( $link ),
	) : null;

	// Between them is what plugins add to the settings.
	$html = '';
	while ( $status->nextSibling !== $title ) {
		$node  = $status->nextSibling;
		$html .= wp_admin_app_is_visible( $node ) || $node instanceof Element ? $wrap->ownerDocument->saveHtml( $node ) : '';
		$node->remove();
	}
	if ( '' !== $html ) {
		$parts['auto-updates'] = $html;
	}

	$warning = $title->nextElementSibling;
	$warning = $warning->matches( '.notice' ) ? $warning : null;
	$note    = $offers->nextElementSibling;
	$note    = $note?->matches( 'p:not(.hide-if-no-js)' ) ? $note : null;
	$button  = $wrap->querySelector( '#show-dismissed' )?->closest( 'p' );
	$hidden  = $wrap->querySelector( '#dismissed-updates' );
	// It is for the button.
	$script = $button?->previousElementSibling;
	$script = $script?->matches( 'script' ) ? $script : null;

	$updates = get_core_updates();
	$version = $updates[0]->version ?? null;
	if ( $version && version_compare( $version, wp_get_wp_version(), '>' ) ) {
		$state = 'available';
	} else {
		$state = preg_match( '/alpha|beta|RC/', wp_get_wp_version() ) ? 'development' : 'latest';
	}

	$data = array(
		'status'      => $state,
		'title'       => WP_Admin_App_Screen::get_text( $title ),
		'warning'     => $warning?->querySelector( 'p' )?->innerHTML,
		'offers'      => array_map( 'wp_admin_app_read_core_update', WP_Admin_App_Screen::get_children( $offers ) ),
		'note'        => $note?->innerHTML,
		'hidden'      => $hidden ? array_map( 'wp_admin_app_read_core_update', WP_Admin_App_Screen::get_children( $hidden ) ) : array(),
		'autoUpdates' => array(
			'next'   => $next ? WP_Admin_App_Screen::get_text( $next ) : null,
			'status' => WP_Admin_App_Screen::get_text( $status ),
			'change' => $link ? array(
				'label' => $link['label'],
				'url'   => $link['url'],
			) : null,
			'isMore' => '' !== $html,
		),
	);
	foreach ( array_filter( array( $next, $status, $title, $warning, $offers, $note, $script, $button, $hidden ) ) as $element ) {
		$element->remove();
	}
	return $data;
}

/**
 * Reads a version of WordPress to update to.
 *
 * @param Element $item The element with its form.
 * @return array {
 *     The version.
 *
 *     @type string      $id      Tells it apart from the others.
 *     @type string[]    $texts   What it is, and why it does not work here. HTML.
 *     @type string      $url     Where its form goes.
 *     @type array[]     $fields  The hidden fields, each with a name and a value.
 *     @type string|null $submit  The label of the button that starts the update. Null when it does not work here.
 *     @type bool        $isMain  Whether that is the main button of the screen.
 *     @type array|null  $toggle  The button that hides the version, or brings it back, with a `name` and a `label`.
 *     @type string|null $hint    What to know before the update. HTML.
 * }
 */
function wp_admin_app_read_core_update( $item ) {
	$form   = $item->querySelector( 'form' );
	$submit = $form->querySelector( '[name="upgrade"]' );
	$toggle = $form->querySelector( '[name="dismiss"], [name="undismiss"]' );
	$texts  = array();
	foreach ( WP_Admin_App_Screen::get_children( $item ) as $element ) {
		if ( $element->matches( 'p' ) && '' !== WP_Admin_App_Screen::get_text( $element ) ) {
			$texts[] = $element->innerHTML;
		}
	}
	$fields = array();
	foreach ( $form->querySelectorAll( 'input[type="hidden"][name]' ) as $input ) {
		$fields[] = array( $input->getAttribute( 'name' ), $input->getAttribute( 'value' ) ?? '' );
	}
	$values = array_column( $fields, 1, 0 );
	return array(
		// The other fields are different after each request.
		'id'     => trim( ( $values['version'] ?? '' ) . ' ' . ( $values['locale'] ?? '' ) ),
		'texts'  => $texts,
		'url'    => $form->getAttribute( 'action' ),
		'fields' => $fields,
		'submit' => $submit?->getAttribute( 'value' ),
		'isMain' => (bool) $submit?->matches( '.button-primary' ),
		'toggle' => $toggle ? array(
			'name'  => $toggle->getAttribute( 'name' ),
			'label' => $toggle->getAttribute( 'value' ),
		) : null,
		'hint'   => $form->querySelector( '.hint' )?->innerHTML,
	);
}

/**
 * Reads the updates of plugins, themes, or translations, and removes them from the screen.
 *
 * @param Element  $wrap  The content of the screen.
 * @param string   $type  'plugins', 'themes', or 'translations'.
 * @param string   $title The title above them.
 * @param string[] $parts The markup of plugins, by the name of the part. Gets those for the updates.
 * @return array|null {
 *     The updates, or null when the screen does not have them for this user.
 *
 *     @type string  $url    Where the form goes.
 *     @type array[] $fields Its hidden fields, each with a name and a value.
 *     @type array[] $items  {
 *         The updates.
 *
 *         @type string      $id           The value of its checkbox: the file, the folder, or the ID.
 *         @type string|null $slug         The name in the requests of the script for updates.
 *         @type string      $name         The name.
 *         @type string      $description  What it is, for a translation.
 *         @type string      $version      The version that is installed. Empty for a translation.
 *         @type string      $newVersion   The new version.
 *         @type string      $image        The URL of the icon or the screenshot.
 *         @type bool        $canUpdate    Whether it works here.
 *         @type bool        $isSelected   Whether it is selected at first.
 *         @type string|null $problem      Why it does not work here. HTML.
 *         @type string[]    $notes        What else to know about it, such as whether it was tested. HTML.
 *         @type string|null $autoUpdate   When it updates itself, for one that does.
 *         @type string|null $notice       What its author says about the update.
 *         @type string|null $detailsUrl   The URL with the details.
 *         @type string|null $detailsLabel The label for that.
 *         @type string|null $part         The name of the part with what plugins print for it.
 *     }
 * }
 */
function wp_admin_app_read_updates( $wrap, $type, $title, &$parts ) {
	$form = $wrap->querySelector( "form[name=\"upgrade-$type\"]" );
	if ( ! $form ) {
		foreach ( WP_Admin_App_Screen::get_children( $wrap ) as $element ) {
			$text = $element->nextElementSibling;
			if ( $element->matches( 'h2:not([class])' ) && WP_Admin_App_Screen::get_text( $element ) === $title && $text?->matches( 'p' ) ) {
				$element->remove();
				$text->remove();
				return array(
					'url'    => '',
					'fields' => array(),
					'items'  => array(),
				);
			}
		}
		return null;
	}

	$fields = array();
	foreach ( $form->querySelectorAll( 'input[type="hidden"][name]:not([name$="[]"])' ) as $input ) {
		$fields[] = array( $input->getAttribute( 'name' ), $input->getAttribute( 'value' ) ?? '' );
	}
	$rows  = iterator_to_array( $form->querySelectorAll( '.updates-table > tbody > tr' ) );
	$items = array();
	foreach ( wp_admin_app_get_updates( $type ) as $index => $item ) {
		$row      = $rows[ $index ];
		$checkbox = $row->querySelector( 'input[type="checkbox"]' );
		$items[]  = $item + array(
			'canUpdate'  => (bool) $checkbox,
			'isSelected' => (bool) $checkbox?->hasAttribute( 'checked' ),
		) + wp_admin_app_read_update_notes( $row, $item );
		if ( isset( $item['part'] ) ) {
			$parts[ $item['part'] ] = $item['message'];
		}
		unset( $items[ $index ]['message'] );
	}
	$data = array(
		'url'    => $form->getAttribute( 'action' ),
		'fields' => $fields,
		'items'  => $items,
	);

	// The title, and what it says to do.
	while ( $form->previousElementSibling?->matches( 'p, h2' ) ) {
		$element = $form->previousElementSibling;
		$element->remove();
		if ( $element->matches( 'h2' ) ) {
			break;
		}
	}
	$form->remove();
	return $data;
}

/**
 * Returns the updates of plugins, themes, or translations, in the order of the classic screen.
 *
 * @param string $type 'plugins', 'themes', or 'translations'.
 * @return array[] The updates. See wp_admin_app_read_updates(). A plugin can have a `message` for the `part`.
 */
function wp_admin_app_get_updates( $type ) {
	$items = array();
	$base  = array(
		'slug'         => null,
		'description'  => '',
		'version'      => '',
		'image'        => '',
		'notice'       => null,
		'detailsUrl'   => null,
		'detailsLabel' => null,
		'part'         => null,
	);
	if ( 'translations' === $type ) {
		foreach ( wp_get_translation_update_data() as $update ) {
			$items[] = array(
				'id'          => $update['id'],
				'name'        => $update['name'],
				/* translators: 1: Language name or locale, 2: Version number. */
				'description' => sprintf( __( '%1$s translation for version %2$s' ), $update['language'], $update['version'] ),
				'newVersion'  => $update['version'],
				'problem'     => null,
				'notes'       => $update['deferred'] ? array( __( 'This translation update will remain available until you select it.' ) ) : array(),
				'autoUpdate'  => null,
			) + $base;
		}
	} elseif ( 'themes' === $type ) {
		foreach ( get_theme_updates() as $stylesheet => $theme ) {
			$image   = $theme->get_screenshot();
			$items[] = array(
				'id'         => (string) $stylesheet,
				'slug'       => (string) $stylesheet,
				'name'       => wp_admin_app_get_plain_text( $theme->display( 'Name' ) ),
				'version'    => $theme->get( 'Version' ),
				'newVersion' => $theme->update['new_version'],
				'image'      => $image ? $image . '?ver=' . $theme->version : '',
			) + $base;
		}
	} else {
		foreach ( get_plugin_updates() as $file => $plugin ) {
			$update  = $plugin->update;
			$slug    = $update->slug ?? dirname( $file );
			$message = wp_admin_app_get_plugin_update_message( $file, (array) $plugin, $update );
			$notice  = trim( wp_admin_app_get_plain_text( $update->upgrade_notice ?? '' ) );
			$items[] = array(
				'id'           => $file,
				'slug'         => $slug,
				'name'         => wp_admin_app_get_plain_text( $plugin->Name ),
				'version'      => $plugin->Version,
				'newVersion'   => $update->new_version,
				'image'        => wp_admin_app_get_plugin_icon( $file, (array) $update ),
				'notice'       => '' !== $notice ? $notice : null,
				'detailsUrl'   => self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . $slug . '&section=changelog&TB_iframe=true&width=640&height=662' ),
				/* translators: %s: Plugin version. */
				'detailsLabel' => sprintf( __( 'View version %s details' ), $update->new_version ),
				'part'         => '' !== $message ? 'plugin-update-' . $file : null,
				'message'      => $message,
			) + $base;
		}
	}
	return $items;
}

/**
 * Returns what plugins add to the update of a plugin, such as that its license is not valid. The
 * classic screen only shows this in the list of plugins, where people do not look before they
 * update from here.
 *
 * @param string $file   The file of the plugin.
 * @param array  $plugin The headers of the plugin.
 * @param object $update The update.
 * @return string The HTML.
 */
function wp_admin_app_get_plugin_update_message( $file, $plugin, $update ) {
	unset( $plugin['update'] );
	if ( ! has_action( "in_plugin_update_message-{$file}" ) ) {
		return '';
	}
	ob_start();
	/** This action is documented in wp-admin/includes/update.php */
	do_action( "in_plugin_update_message-{$file}", array_merge( (array) $update, $plugin, array( 'update' => true ) ), $update ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores
	$html = trim( ob_get_clean() );
	if ( '' === $html ) {
		return '';
	}
	// It is made for the end of a paragraph, which many close to start their own.
	$body = Dom\HTMLDocument::createFromString( "<!DOCTYPE html><meta charset=\"utf-8\"><body><p>$html</p>", LIBXML_NOERROR )->body;
	foreach ( iterator_to_array( $body->querySelectorAll( 'p' ) ) as $element ) {
		if ( '' === trim( $element->innerHTML ) ) {
			$element->remove();
		}
	}
	return trim( $body->innerHTML );
}

/**
 * Reads what the classic screen says about an update.
 *
 * @param Element $row  The row of the table.
 * @param array   $item The update.
 * @return array The `problem`, `notes` and `autoUpdate`. See wp_admin_app_read_updates().
 */
function wp_admin_app_read_update_notes( $row, $item ) {
	$html = array();
	foreach ( $row->querySelectorAll( '.plugin-title > p' ) as $text ) {
		$html[] = trim( $text->innerHTML );
	}
	$notes = preg_split( '#<br\s*/?>#', implode( '<br>', array_filter( $html ) ) );
	// The last line is what the author says.
	if ( null !== $item['notice'] ) {
		array_pop( $notes );
	}
	// At the end of the one before is when the update installs itself.
	$auto_update = null;
	$last        = (string) array_pop( $notes );
	$start       = strrpos( $last, ' | ' );
	if ( false !== $start && ! str_contains( substr( $last, $start ), '<' ) ) {
		$auto_update = wp_admin_app_get_plain_text( substr( $last, $start + 3 ) );
		$last        = substr( $last, 0, $start );
	}
	$notes[] = $last;
	// The name and the versions are in the first line.
	array_shift( $notes );

	$problem = null;
	if ( ! $row->querySelector( 'input[type="checkbox"]' ) ) {
		// For someone who can not update PHP, the classic screen says nothing about a plugin.
		$problem  = __( 'This update does not work with your version of PHP.' );
		$problems = array(
			$problem,
			__( 'This update does not work with your version of WordPress.' ),
			__( 'This update does not work with your versions of WordPress and PHP.' ),
		);
		foreach ( $notes as $index => $note ) {
			foreach ( $problems as $text ) {
				if ( str_starts_with( $note, $text ) ) {
					$problem = $note;
					unset( $notes[ $index ] );
				}
			}
		}
	}
	return array(
		'problem'    => $problem,
		'notes'      => array_values( array_filter( array_map( 'trim', $notes ) ) ),
		'autoUpdate' => $auto_update,
	);
}

/**
 * Reads what `update.php` says after it installed or updated a plugin or a theme, or before it
 * replaces one with an uploaded file.
 *
 * @global WP_Upgrader $upgrader What installed it.
 *
 * @param Element $body The content of the screen.
 * @return array|null {
 *     The data for the component, or null when the screen shows something else, such as the form for the credentials.
 *
 *     @type string      $status   'done', 'failed', or 'question' when the user has to decide.
 *     @type string      $title    The result, or what the question is about.
 *     @type string[]    $steps    What WordPress did before. HTML.
 *     @type array[]     $actions  What to do next, with a `label`, a `name`, a `url`, `isPrimary`, `isChange` when the link
 *                                 changes something, and `isReplacing` when it replaces what is installed.
 *     @type string|null $expired  What to say when the uploaded file is gone.
 * }
 */
function wp_admin_app_read_installation( $body ) {
	global $upgrader;

	$wrap = $body->querySelector( '.wrap' );
	if ( ! $wrap || ! isset( $upgrader ) || ! $upgrader instanceof WP_Upgrader || $wrap->querySelector( 'form' ) ) {
		return null;
	}

	$get_text = array( 'WP_Admin_App_Screen', 'get_text' );
	$heading  = $wrap->querySelector( '.update-from-upload-heading' );
	$expired  = $wrap->querySelector( '.update-from-upload-expired' );
	$expired?->remove();

	$steps   = array();
	$actions = array();
	$content = '';
	$rest    = '';
	$is_step = true;
	foreach ( iterator_to_array( $wrap->childNodes ) as $node ) {
		if ( $node === $heading ) {
			$is_step = false;
			continue;
		}
		$links = $node instanceof Element && $node->matches( 'p' ) ? wp_admin_app_read_installation_actions( $node ) : array();
		if ( $links ) {
			$actions = array( ...$actions, ...$links );
		} elseif ( $is_step && $node instanceof Element && $node->matches( 'p' ) ) {
			$steps[] = trim( $node->innerHTML );
		} elseif ( wp_admin_app_is_visible( $node ) ) {
			$content .= $body->ownerDocument->saveHtml( $node );
		} else {
			$rest .= $body->ownerDocument->saveHtml( $node );
		}
	}

	// The one that people are here for comes first.
	usort( $actions, static fn( $a, $b ) => $b['isPrimary'] <=> $a['isPrimary'] );

	$result    = $upgrader->skin->result;
	$is_failed = ! $result || is_wp_error( $result );
	$title     = $heading ? $get_text( $heading ) : wp_admin_app_get_plain_text( array_pop( $steps ) );
	return array(
		'type'    => 'installation',
		'kind'    => 'form',
		'status'  => match ( true ) {
			(bool) $heading => 'question',
			$is_failed => 'failed',
			default => 'done',
		},
		'title'   => $title,
		'steps'   => $steps,
		'actions' => $actions,
		'expired' => $expired ? $get_text( $expired ) : null,
		'parts'   => array_filter(
			array(
				'content' => $content,
				'rest'    => trim( $rest ),
			)
		),
	);
}

/**
 * Reads the links that say what to do next.
 *
 * @param Element $element The element with the links.
 * @return array[] The links. See wp_admin_app_read_installation(). It is empty when there is something else in the element.
 */
function wp_admin_app_read_installation_actions( $element ) {
	$actions = array();
	foreach ( $element->childNodes as $node ) {
		if ( ! $node instanceof Element ) {
			if ( '' !== trim( $node->nodeValue ?? '', " \t\n\r|" ) ) {
				return array();
			}
			continue;
		}
		if ( ! $node->matches( 'a[href]:not([onclick])' ) ) {
			return array();
		}
		$url       = $node->getAttribute( 'href' );
		$label     = WP_Admin_App_Screen::get_text( $node->querySelector( '[aria-hidden]' ) ?? $node );
		$actions[] = array(
			'label'       => $label,
			'name'        => WP_Admin_App_Screen::get_text( $node->querySelector( '.screen-reader-text' ) ?? $node ),
			'url'         => $url,
			'isPrimary'   => $node->matches( '.button-primary, .activatelink' ),
			'isChange'    => str_contains( $url, '_wpnonce=' ),
			'isReplacing' => $node->matches( '.update-from-upload-overwrite' ),
		);
	}
	return $actions;
}
