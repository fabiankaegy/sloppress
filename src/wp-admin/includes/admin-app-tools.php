<?php
/**
 * Admin app: the screens of the Tools menu, and the guide for the privacy policy.
 *
 * Their files run as always. This reads what they printed, or what they gave to their
 * script, and React draws the screen from that. What a plugin prints keeps its markup.
 *
 * @see gutenberg/routes/admin-screen/tools/
 *
 * @package WordPress
 * @subpackage Administration
 */

use Dom\Element;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The names of the DOM.

/**
 * Returns the scripts of a screen that the app has its own code for.
 *
 * @param string $file The name of the file, such as `site-health.php`.
 * @return string[] The names of the scripts.
 */
function wp_admin_app_get_tool_scripts( $file ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only the name of the tab.
	$tab = $_GET['tab'] ?? '';
	switch ( $file ) {
		case 'export-personal-data.php':
		case 'erase-personal-data.php':
		case 'privacy-policy-guide.php':
			return array( 'privacy-tools' );
		case 'options-privacy.php':
			return 'policyguide' === $tab ? array( 'privacy-tools' ) : array();
		case 'site-health.php':
			// What plugins add to the other tabs can use what the script does.
			return '' === $tab ? array( 'site-health' ) : array();
		case 'link.php':
		case 'link-add.php':
			return array( 'link', 'xfn' );
		case 'revision.php':
			return array( 'revisions' );
		case 'plugin-editor.php':
		case 'theme-editor.php':
			return array( 'wp-theme-plugin-editor' );
	}
	return array();
}

/**
 * Reads a screen that has its own component.
 *
 * @param string  $file The name of the file, such as `import.php`.
 * @param Element $body The content of the screen.
 * @return array|null {
 *     The data for the component, or null when the screen has none.
 *
 *     @type string     $type        The name of the component.
 *     @type string     $kind        Optional. How the app shows the screen, when it is not like the others. See wp_admin_app_open().
 *     @type array|null $description What the screen is for, with a `text` and a `link`.
 *     @type array[]    $sections    What plugins print, with an `id` and a `title` for each. The title is empty
 *                                   when there is nothing to see, such as for a script.
 *     @type string[]   $parts       Their markup, by the ID.
 *     ...
 * }
 */
function wp_admin_app_read_tool( $file, $body ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only the name of the tab.
	$tab  = $_GET['tab'] ?? '';
	$tool = match ( $file ) {
		'tools.php' => wp_admin_app_read_tools( $body ),
		'import.php' => wp_admin_app_read_importers( $body ),
		'export.php' => wp_admin_app_read_export( $body ),
		'export-personal-data.php', 'erase-personal-data.php' => wp_admin_app_read_privacy_requests( $file, $body ),
		'site-health.php' => match ( $tab ) {
			'' => wp_admin_app_read_site_health(),
			'debug' => wp_admin_app_read_site_info( $body ),
			default => null,
		},
		'privacy-policy-guide.php' => wp_admin_app_read_policy_guide( $body ),
		'options-privacy.php' => 'policyguide' === $tab ? wp_admin_app_read_policy_guide( $body ) : null,
		'revision.php' => wp_admin_app_read_revisions(),
		'link.php', 'link-add.php' => wp_admin_app_read_link_form( $body ),
		'my-sites.php' => wp_admin_app_read_my_sites( $body ),
		'ms-delete-site.php' => wp_admin_app_read_delete_site( $body ),
		'widgets.php' => wp_admin_app_read_widgets( $body ),
		'update-core.php' => wp_admin_app_read_updates_screen( $body ),
		'update.php', 'network/update.php' => wp_admin_app_read_installation( $body ),
		'plugin-editor.php' => wp_admin_app_read_file_editor( 'plugin', $body ),
		'theme-editor.php' => wp_admin_app_read_file_editor( 'theme', $body ),
		default => wp_admin_app_read_network_tool( $file, $body ),
	};
	return $tool ? $tool + array(
		'description' => null,
		'sections'    => array(),
		'parts'       => array(),
	) : null;
}

/**
 * Splits what plugins printed into sections, at its headings.
 *
 * @param Element $element The element around it.
 * @param string  $title   The title for what has no heading.
 * @return array The `sections` and `parts` of wp_admin_app_read_tool().
 */
function wp_admin_app_read_plugin_sections( $element, $title ) {
	$titles = array();
	$parts  = array();
	$id     = 'plugin-0';
	foreach ( iterator_to_array( $element->childNodes ) as $node ) {
		$heading = null;
		if ( $node instanceof Element ) {
			$heading = $node->matches( 'h2, h3' ) ? $node : $node->querySelector( 'h2, h3' );
		}
		if ( $heading ) {
			$id            = 'plugin-' . count( $titles );
			$titles[ $id ] = WP_Admin_App_Screen::get_text( $heading );
			$parts[ $id ]  = '';
			if ( $heading === $node ) {
				continue;
			}
			$heading->remove();
		}
		$html = $element->ownerDocument->saveHtml( $node );
		if ( ! isset( $parts[ $id ] ) ) {
			if ( '' === trim( $html ) ) {
				continue;
			}
			$titles[ $id ] = '';
			$parts[ $id ]  = '';
		}
		if ( '' === $titles[ $id ] && wp_admin_app_is_visible( $node ) ) {
			$titles[ $id ] = $title;
		}
		$parts[ $id ] .= $html;
	}

	$sections = array();
	foreach ( $titles as $id => $title ) {
		$sections[] = array(
			'id'    => $id,
			'title' => $title,
		);
	}
	return array(
		'sections' => $sections,
		'parts'    => $parts,
	);
}

/**
 * Determines whether there is something to see in a node, and not only a script or a hidden field.
 *
 * @param Dom\Node $node The node.
 * @return bool Whether there is.
 */
function wp_admin_app_is_visible( $node ) {
	if ( ! $node instanceof Element ) {
		return $node instanceof Dom\Text && '' !== trim( $node->nodeValue ?? '' );
	}
	$controls = 'input:not([type="hidden"]), select, textarea, button, img, iframe, canvas, svg';
	return ! $node->matches( 'script, style, template, link, .hidden, .hide-if-js' )
		&& ( '' !== WP_Admin_App_Screen::get_text( $node ) || $node->matches( $controls ) || $node->querySelector( $controls ) );
}

/**
 * Returns the tools that share one screen, with a tab for each. The files stay separate, so all
 * addresses and permissions are the same as before.
 *
 * @return array[] {
 *     The screens.
 *
 *     @type string   $title       The title of the screen.
 *     @type string   $description What it is for, in the overview of the tools.
 *     @type string[] $tabs        The names of the tabs, by the file. The first one is in the menu.
 * }
 */
function wp_admin_app_get_joined_tools() {
	return array(
		array(
			'title'       => __( 'Import and export' ),
			'description' => __( 'Bring in posts, pages, and comments from somewhere else, or download your content as a file.' ),
			'tabs'        => array(
				'import.php' => __( 'Import' ),
				'export.php' => __( 'Export' ),
			),
		),
		array(
			'title'       => __( 'Personal data' ),
			'description' => __( 'Send someone the data your site holds about them, or erase it, when they ask for it.' ),
			'tabs'        => array(
				'export-personal-data.php' => __( 'Export' ),
				'erase-personal-data.php'  => __( 'Erase' ),
			),
		),
	);
}

/**
 * Gives tools that share a screen one item in the admin menu.
 *
 * The other item only hides. So browsers without JavaScript, which show the classic screens, still
 * have it, and so does everything else that reads the menu. Nothing changes when the user can not
 * open both, when a plugin removed one, or when one of them is a classic screen.
 *
 * @global array[] $submenu The items of the admin menu, by their parent.
 */
function wp_admin_app_join_tools() {
	global $submenu;

	foreach ( wp_admin_app_get_joined_tools() as $tool ) {
		$keys = array();
		foreach ( array_keys( $tool['tabs'] ) as $file ) {
			$key = array_find_key(
				$submenu['tools.php'] ?? array(),
				static fn( $item ) => $file === $item[2] && current_user_can( $item[1] )
			);
			if ( null === $key || ! wp_is_admin_app_screen( $file ) ) {
				continue 2;
			}
			$keys[] = $key;
		}
		list( $first, $other )             = $keys;
		$submenu['tools.php'][ $first ][0] = $tool['title'];
		$submenu['tools.php'][ $other ][4] = trim( ( $submenu['tools.php'][ $other ][4] ?? '' ) . ' hide-if-js' );
	}
}
add_action( 'admin_menu', 'wp_admin_app_join_tools', PHP_INT_MAX );

/**
 * Returns the screen that a tool shares with another one.
 *
 * @global array[] $submenu The items of the admin menu, by their parent.
 *
 * @param string $file The name of the file, such as `export.php`.
 * @return array|null The screen, or null when the tool has one of its own. See wp_admin_app_get_joined_tools().
 */
function wp_admin_app_get_joined_tool( $file ) {
	global $submenu;

	$tool = array_find( wp_admin_app_get_joined_tools(), static fn( $tool ) => isset( $tool['tabs'][ $file ] ) );
	if ( ! $tool ) {
		return null;
	}
	$other = array_key_last( $tool['tabs'] );
	$item  = array_find( $submenu['tools.php'] ?? array(), static fn( $item ) => $other === $item[2] );
	return str_contains( $item[4] ?? '', 'hide-if-js' ) ? $tool : null;
}

/**
 * Highlights the item of the menu that a tool shares with another one.
 *
 * @param string|null $submenu_file The file of the current item.
 * @return string|null The file.
 */
function wp_admin_app_filter_tool_submenu( $submenu_file ) {
	// It is empty on the screens of these tools.
	$tool = wp_admin_app_get_joined_tool( empty( $submenu_file ) ? $GLOBALS['pagenow'] ?? '' : $submenu_file );
	return $tool ? array_key_first( $tool['tabs'] ) : $submenu_file;
}
add_filter( 'submenu_file', 'wp_admin_app_filter_tool_submenu' );

/**
 * Reads the overview of the tools.
 *
 * @global array[] $submenu The items of the admin menu, by their parent.
 *
 * @param Element $body The content of the screen.
 * @return array The data. The `items` are the other screens of the menu, with a `title`, a `description` and a `url`.
 */
function wp_admin_app_read_tools( $body ) {
	global $submenu;

	$descriptions = array(
		'import.php'               => __( 'Bring in posts, pages, and comments from another WordPress site or another platform. Also converts categories to tags, and back.' ),
		'export.php'               => __( 'Download your content as a file, to move it to another site or keep a copy.' ),
		'site-health.php'          => __( 'Check how your site is set up and what could be faster or safer, and see the details a support request asks for.' ),
		'export-personal-data.php' => __( 'Send someone the personal data your site holds about them, when they ask for it.' ),
		'erase-personal-data.php'  => __( 'Remove the personal data your site holds about someone, when they ask for it.' ),
		'theme-editor.php'         => __( 'Edit the files of your themes in the browser. Changes take effect at once, so a mistake can break the site.' ),
		'plugin-editor.php'        => __( 'Edit the files of your plugins in the browser. Changes take effect at once, so a mistake can break the site.' ),
		'ms-delete-site.php'       => __( 'Remove this site from the network.' ),
		'network.php'              => __( 'Run more than one site from this installation of WordPress.' ),
	);

	$items = array();
	foreach ( $submenu['tools.php'] ?? array() as $item ) {
		list( $title, $capability, $slug ) = $item;
		$joined                            = wp_admin_app_get_joined_tool( $slug );
		if ( 'tools.php' === $slug || ! current_user_can( $capability ) || ( $joined && array_key_first( $joined['tabs'] ) !== $slug ) ) {
			continue;
		}
		// The page of a plugin has a slug without a file.
		$url = html_entity_decode( menu_page_url( $slug, false ), ENT_QUOTES, 'UTF-8' );
		// Plugins have no text for their page, but it helps to know whose it is.
		$plugin = $url ? WP_Admin_Notifications::get_page_plugin_name( get_plugin_page_hookname( $slug, 'tools.php' ) ) : '';
		/* translators: %s: The name of a plugin. */
		$from    = $plugin ? sprintf( __( 'Added by %s.' ), $plugin ) : '';
		$items[] = array(
			// Without the number of issues.
			'title'       => wp_admin_app_get_label( html_entity_decode( trim( wp_strip_all_tags( preg_replace( '#<span\b.*</span>#is', '', $title ) ) ), ENT_QUOTES, 'UTF-8' ) ),
			'description' => $joined['description'] ?? $descriptions[ $slug ] ?? $from,
			'url'         => $url ? $url : admin_url( $slug ),
		);
	}

	$wrap = $body->querySelector( '.wrap' );
	// The one of WordPress, about the converter, is in the text for the importers.
	$body->querySelector( '.wrap > .card:has(> h2.title):has(> p > a[href="import.php"])' )?->remove();

	return array(
		'type'        => 'tools',
		// The items below say it.
		'description' => null,
		'items'       => $items,
	) + wp_admin_app_read_plugin_sections( $wrap, __( 'More tools' ) );
}

/**
 * Reads the importers.
 *
 * @param Element $body The content of the screen.
 * @return array {
 *     The data.
 *
 *     @type array[]     $importers {
 *         The importers.
 *
 *         @type string      $id          The name, in the URL of an importer that is active, or else of its plugin.
 *         @type string|null $slug        The folder of its plugin, when that has to be installed.
 *         @type string      $name        The name.
 *         @type string      $description What it does.
 *         @type string      $state       What to do next: 'install' its plugin, 'activate' that, or 'run' it. 'unavailable' when
 *                                        only the main site can install it.
 *         @type string|null $url         The URL that does this.
 *         @type string|null $detailsUrl  The URL with the details of the plugin.
 *     }
 *     @type string|null $mainSiteUrl The screen of the main site, when that has to install the others.
 *     @type string|null $searchUrl   The URL of the plugin directory with other importers.
 * }
 */
function wp_admin_app_read_importers( $body ) {
	$wrap          = $body->querySelector( '.wrap' );
	$importers     = array();
	$main_site_url = null;
	foreach ( $wrap->querySelectorAll( '.importer-item' ) as $row ) {
		$name    = WP_Admin_App_Screen::get_text( $row->querySelector( '.importer-title' ) );
		$link    = $row->querySelector( '.importer-action a[href]' );
		$details = $row->querySelector( '.importer-action a.open-plugin-details-modal' );
		$url     = (string) $link?->getAttribute( 'href' );
		$args    = array();
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );
		if ( isset( $args['import'] ) ) {
			$state = 'run';
		} elseif ( 'activate' === ( $args['action'] ?? '' ) ) {
			$state = 'activate';
		} elseif ( $link?->matches( '.install-now' ) ) {
			$state = 'install';
		} else {
			$state         = 'unavailable';
			$main_site_url = $url ? $url : $main_site_url;
		}
		$importers[] = array(
			'id'          => $args['import'] ?? $args['plugin'] ?? $name,
			'slug'        => $link?->getAttribute( 'data-slug' ),
			'name'        => $name,
			'description' => WP_Admin_App_Screen::get_text( $row->querySelector( '.importer-desc' ) ),
			'state'       => $state,
			'url'         => 'unavailable' === $state ? null : $url,
			'detailsUrl'  => $details?->getAttribute( 'href' ),
		);
	}

	$search = $body->querySelector( '.wrap > p > a[href*="tab=search"]' );
	$parts  = array( $body->querySelector( '.wrap > table.importers' ), $search?->parentNode );
	// What it is about, and that there are none.
	foreach ( WP_Admin_App_Screen::get_children( $wrap ) as $index => $element ) {
		if ( $element->matches( 'p' ) && ( 0 === $index || ( 1 === $index && ! $importers ) ) ) {
			$parts[] = $element;
		}
	}
	foreach ( array_filter( $parts ) as $element ) {
		$element->remove();
	}

	$sections = wp_admin_app_read_plugin_sections( $wrap, __( 'More import options' ) );
	// The script for updates looks for it, to find out whether the server needs credentials.
	$credentials = $body->querySelector( '#request-filesystem-credentials-dialog' );
	if ( $credentials ) {
		$sections['sections'][]           = array(
			'id'    => 'credentials',
			'title' => '',
		);
		$sections['parts']['credentials'] = WP_Admin_App_Screen::take( $credentials );
	}

	return array(
		'type'        => 'import',
		'description' => array(
			'text' => __( 'Pick the system that your content is in.' ),
			'link' => array(
				'text' => __( 'Learn more' ),
				'url'  => __( 'https://wordpress.org/documentation/article/tools-import-screen/' ),
			),
		),
		'importers'   => $importers,
		'mainSiteUrl' => $main_site_url,
		'searchUrl'   => $search?->getAttribute( 'href' ),
	) + $sections;
}

/**
 * Reads the form for an export.
 *
 * @param Element $body The content of the screen.
 * @return array {
 *     The data.
 *
 *     @type array[] $contents {
 *         What an export can have.
 *
 *         @type string  $value       The value of the field `content`.
 *         @type string  $label       The label.
 *         @type string  $description What is in it.
 *         @type array[] $filters     The filters, with a `name`, an `id`, a `label`, and `elements`. Without any `elements` there is
 *                                    nothing to choose, but the file still needs the value.
 *     }
 * }
 */
function wp_admin_app_read_export( $body ) {
	$form     = $body->querySelector( '#export-filters' );
	$contents = array();
	foreach ( $form->querySelectorAll( '#export-filters > fieldset input[type="radio"][name="content"]' ) as $radio ) {
		$description = $radio->getAttribute( 'aria-describedby' );
		$list        = $radio->closest( 'p' )?->nextElementSibling;
		$filters     = array();
		if ( $list?->matches( '.export-filters' ) ) {
			foreach ( $list->querySelectorAll( 'select[name]' ) as $select ) {
				$id        = $select->id;
				$label     = ( $id ? $list->querySelector( "label[for=\"$id\"]" ) : null ) ?? $select->closest( 'label' )?->querySelector( 'span' );
				$filters[] = array(
					'name'     => $select->getAttribute( 'name' ),
					'id'       => $id,
					'label'    => preg_replace( '/\s*[:：]$/u', '', WP_Admin_App_Screen::get_text( $label ) ),
					'elements' => wp_admin_app_read_options( $select ),
				);
			}
		}
		$value = $radio->getAttribute( 'value' );
		if ( 'posts' === $value && ! in_array( 'cat', array_column( $filters, 'name' ), true ) ) {
			// A site without categories does not have it.
			$filters[] = array(
				'name'     => 'cat',
				'id'       => 'cat',
				'label'    => '',
				'elements' => array(),
			);
		}
		$contents[] = array(
			'value'       => $value,
			'label'       => WP_Admin_App_Screen::get_text( $radio->closest( 'label' ) ),
			'description' => WP_Admin_App_Screen::get_text( $description ? $form->querySelector( "[id=\"$description\"]" ) : null ),
			'filters'     => $filters,
		);
	}
	$form->querySelector( '#export-filters > fieldset' )->remove();
	$form->querySelector( '#export-filters > .submit' )?->remove();

	return array(
		'type'        => 'export',
		'description' => array(
			'text' => __( 'Download a file with your site’s content, to move it to another WordPress site or keep a copy.' ),
			'link' => array(
				'text' => __( 'Learn more' ),
				'url'  => __( 'https://wordpress.org/documentation/article/tools-export-screen/' ),
			),
		),
		'contents'    => $contents,
	) + wp_admin_app_read_plugin_sections( $form, __( 'More options' ) );
}

/**
 * Reads what is around the list of requests for personal data. The list is the one of wp_admin_app_read_list().
 *
 * @param string  $file The name of the file.
 * @param Element $body The content of the screen.
 * @return array {
 *     The data.
 *
 *     @type bool    $isErase      Whether it is about erasing data, and not about exporting it.
 *     @type array[] $fields       The names and values that a new request needs, with its nonce.
 *     @type string  $confirmation The label of the control for the confirmation email.
 * }
 */
function wp_admin_app_read_privacy_requests( $file, $body ) {
	$form = $body->querySelector( '.wp-privacy-request-form' );
	return array(
		'type'         => 'requests',
		'description'  => array(
			'text' => 'erase-personal-data.php' === $file
				? __( 'Remove what your site knows about someone, when they ask for it.' )
				: __( 'Send someone a file with what your site knows about them, when they ask for it.' ),
			'link' => null,
		),
		'isErase'      => 'erase-personal-data.php' === $file,
		'fields'       => wp_admin_app_read_list_form( $form )['fields'],
		'confirmation' => WP_Admin_App_Screen::get_text( $form->querySelector( 'label[for="send_confirmation_email"]' ) ),
	);
}

/**
 * Prepares the row of a request for personal data.
 *
 * @param array   $row     The row.
 * @param Element $element The table row.
 * @return array The row. Its `request` has the `status`, the `nonce`, and the `count` of exporters or erasers.
 */
function wp_admin_app_prepare_request_row( $row, $element ) {
	$tool           = $element->querySelector( '.export-personal-data, .remove-personal-data' );
	$row['href']    = 'mailto:' . $row['title'];
	$row['request'] = array(
		'status' => preg_match( '/\bstatus-(request-\w+)/', $element->className, $matches ) ? $matches[1] : '',
		'nonce'  => $tool?->getAttribute( 'data-nonce' ) ?? '',
		'count'  => (int) ( $tool?->getAttribute( 'data-exporters-count' ) ?? $tool?->getAttribute( 'data-erasers-count' ) ),
	);
	// The component has them, because they take several requests.
	unset( $row['actions']['download-data'], $row['actions']['remove-data'], $row['cells']['next_steps'] );
	// The bulk action has another name.
	if ( isset( $row['actions']['complete-request'] ) ) {
		$row['actions']['complete'] = $row['actions']['complete-request'];
		unset( $row['actions']['complete-request'] );
	}

	$status = $element->querySelector( '.status-label' );
	if ( $status ) {
		$date = $status->querySelector( '.status-date' );
		$time = WP_Admin_App_Screen::get_text( $date );
		$date?->remove();
		$row['cells']['status'] = sprintf(
			'<span class="admin-app__title"><span>%s</span><span class="admin-app__title-detail">%s</span></span>',
			esc_html( WP_Admin_App_Screen::get_text( $status ) ),
			esc_html( $time )
		);
	}
	return $row;
}

/**
 * Reads the results of Site Health.
 *
 * WordPress has run the direct tests for its script by now. The others run in the browser, so
 * the first HTML has what they said the last time.
 *
 * @return array {
 *     The data.
 *
 *     @type array[] $direct  The results of the direct tests.
 *     @type array[] $async {
 *         The tests that the browser runs.
 *
 *         @type string      $id         The name of the test.
 *         @type string      $label      What it is about.
 *         @type string      $test       The URL, or the name of the ajax action.
 *         @type bool        $hasRest    Whether it is a URL of the REST API.
 *         @type object      $headers    The headers for the request.
 *         @type string|null $lastStatus The status of the last time.
 *     }
 *     @type string  $lastRun When these tests ran the last time, such as "2 hours ago". Empty when they never did.
 *     @type array   $nonces  The nonces for the `test` and the `result`.
 * }
 */
function wp_admin_app_read_site_health() {
	$data = (string) wp_scripts()->get_data( 'site-health', 'data' );
	if ( ! preg_match( '/^var SiteHealth = (\{.*\});$/m', $data, $matches ) ) {
		throw new Exception( 'The results of Site Health are missing.' );
	}
	$data   = json_decode( $matches[1], true, 512, JSON_THROW_ON_ERROR );
	$detail = WP_Site_Health::get_site_status_detail();
	$tests  = array();
	foreach ( WP_Site_Health::get_tests()['async'] as $id => $test ) {
		if ( is_string( $test['test'] ) ) {
			$tests[ $test['test'] ] = array( (string) $id, $test['label'] ?? $id );
		}
	}

	$async    = array();
	$last_run = 0;
	foreach ( $data['site_status']['async'] as $test ) {
		list( $id, $label ) = $tests[ $test['test'] ] ?? array( $test['test'], $test['test'] );
		$last               = $detail['results'][ $id ] ?? null;
		$last_run           = max( $last_run, $last['timestamp'] ?? 0 );
		$async[]            = array(
			'id'         => $id,
			'label'      => $label,
			'test'       => $test['test'],
			'hasRest'    => (bool) $test['has_rest'],
			'headers'    => (object) $test['headers'],
			'lastStatus' => $last['status'] ?? null,
		);
	}

	return array(
		'type'    => 'health',
		'direct'  => $data['site_status']['direct'],
		'async'   => $async,
		/* translators: %s: Human-readable time difference. */
		'lastRun' => $last_run ? sprintf( __( '%s ago' ), human_time_diff( $last_run ) ) : '',
		'nonces'  => array(
			'test'   => $data['nonce']['site_status'],
			'result' => $data['nonce']['site_status_result'],
		),
	);
}

/**
 * Reads the details about the site.
 *
 * @param Element $body The content of the screen.
 * @return array {
 *     The data.
 *
 *     @type array[] $groups {
 *         The groups of details.
 *
 *         @type string   $id          The name in the URL, such as `health-check-section-wp-core`.
 *         @type string   $label       The label.
 *         @type int|null $count       How many details there are, when that is of interest.
 *         @type string   $description What the group has, as HTML.
 *         @type array[]  $fields      The details, with a `label`, the `values`, and the name of a `size` that takes longer.
 *     }
 *     @type string  $copyText The text for a support request.
 * }
 */
function wp_admin_app_read_site_info( $body ) {
	$tab    = $body->querySelector( '.health-check-debug-tab' );
	$groups = array();
	foreach ( $tab->querySelectorAll( '#health-check-debug > .health-check-accordion-heading' ) as $heading ) {
		$panel  = $heading->nextElementSibling;
		$button = $heading->querySelector( 'button' );
		$label  = WP_Admin_App_Screen::get_text( $heading->querySelector( '.title' ) );
		$count  = null;
		if ( preg_match( '/^(.+?)\s*\((\d[^()]*)\)$/u', $label, $matches ) ) {
			$label = $matches[1];
			$count = (int) preg_replace( '/\D/', '', $matches[2] );
		}
		$fields = array();
		foreach ( $panel->querySelectorAll( '.health-check-table tr' ) as $row ) {
			$cell   = $row->querySelector( 'td' );
			$values = iterator_to_array( $cell->querySelectorAll( 'li' ) );
			// Line breaks of a value are not visible on the classic screen either.
			$fields[] = array(
				'label'  => WP_Admin_App_Screen::get_text( $row->querySelector( 'th' ) ),
				'values' => array_map( array( 'WP_Admin_App_Screen', 'get_text' ), $values ? $values : array( $cell ) ),
				'size'   => $cell->className,
			);
		}
		$description = $panel->querySelector( '.health-check-accordion-panel > p' );
		$groups[]    = array(
			'id'          => $button->id,
			'label'       => $label,
			'count'       => $count,
			'description' => $description ? trim( $description->innerHTML ) : '',
			'fields'      => $fields,
		);
	}
	$copy_text = $tab->querySelector( '.copy-button' )->getAttribute( 'data-clipboard-text' );
	$tab->remove();

	return array(
		'type'     => 'site-info',
		'groups'   => $groups,
		'copyText' => $copy_text,
	) + wp_admin_app_read_plugin_sections( $body, __( 'More information' ) );
}

/**
 * Reads the guide for the privacy policy.
 *
 * @param Element $body The content of the screen.
 * @return array {
 *     The data.
 *
 *     @type string[]    $introduction The paragraphs of the introduction.
 *     @type string      $guide        The template, as HTML.
 *     @type array[]     $policies     The texts of WordPress, the theme and plugins, with a `name`, the `html`, a `badge`
 *                                     that says since when it is different, and `removed`, which says that it is not needed anymore.
 *     @type string|null $editUrl      The URL to edit the policy of the site.
 * }
 */
function wp_admin_app_read_policy_guide( $body ) {
	$content      = $body->querySelector( '.privacy-settings-body' );
	$introduction = array();
	foreach ( WP_Admin_App_Screen::get_children( $content ) as $element ) {
		if ( $element->matches( 'p' ) ) {
			$introduction[] = WP_Admin_App_Screen::get_text( $element );
		}
	}

	$policies = array();
	foreach ( $content->querySelectorAll( '.wp-privacy-policy-guide > .privacy-settings-accordion-heading' ) as $heading ) {
		$text    = $heading->nextElementSibling->querySelector( '.privacy-text-copy-content' );
		$notice  = $heading->querySelector( '.badge.red' ) ? $text->querySelector( '.privacy-text-copy-content > .notice' ) : null;
		$removed = WP_Admin_App_Screen::get_text( $notice );
		$notice?->remove();
		$policies[] = array(
			'name'    => WP_Admin_App_Screen::get_text( $heading->querySelector( '.title' ) ),
			'badge'   => WP_Admin_App_Screen::get_text( $heading->querySelector( '.badge' ) ),
			'removed' => $removed,
			'html'    => trim( $text->innerHTML ),
		);
	}

	$page = (int) get_option( 'wp_page_for_privacy_policy' );
	return array(
		'type'         => 'policy-guide',
		'description'  => array(
			'text' => array_shift( $introduction ),
			'link' => null,
		),
		'introduction' => $introduction,
		'guide'        => $content->querySelector( '#privacy-settings-accordion-block-privacy-policy-guide' )->innerHTML,
		'policies'     => $policies,
		'editUrl'      => $page ? get_edit_post_link( $page, 'raw' ) : null,
	);
}
