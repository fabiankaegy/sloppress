<?php
/**
 * Admin app: reads the list tables of the admin.
 *
 * The columns, views, filters, row actions and bulk actions come from the table that
 * the screen printed, so what plugins add with the hooks of the classic list is there
 * too.
 *
 * @package WordPress
 * @subpackage Administration
 */

use Dom\Element;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The names of the DOM.

/**
 * Returns what the app does differently from the table on a screen.
 *
 * @param string $file The path of the file, such as `users.php`. See wp_admin_app_get_file_path().
 * @return array {
 *     The configuration.
 *
 *     @type string[] $run        The row actions and bulk actions that change something, and lead back to
 *                                the list. The app runs them without a page load. It follows the links of
 *                                the others.
 *     @type string[] $open       Optional. Those that lead to another screen of the app, such as one that asks first.
 *     @type string[] $confirm    Optional. What the dialog of an action says, keyed by action.
 *     @type string[] $aliases    Optional. The names of row actions, keyed by the bulk action that does the same.
 *     @type array[]  $forms      Optional. The request for a bulk action, when the one of the table only asks first, keyed
 *                                by action. See wp_admin_app_read_list_form().
 *     @type array    $views      Optional. Shows the views as a filter, because the screen has tabs. The `name` of the
 *                                query argument, and the `label`.
 *     @type string   $side       Optional. The selector of what is in a panel next to the list.
 *     @type string   $sideTitle  Optional. Its title.
 *     @type string   $description Optional. What the screen is for.
 *     @type string[] $hidden     The row actions that need the script of the classic list.
 *     @type string[] $order      Optional. The columns that come first.
 *     @type string   $title      Optional. The column with the title. Default the primary one.
 *     @type string[] $merged     Optional. The columns that are a part of the title.
 *     @type array    $styles     Optional. The layout of columns, such as a `width`, keyed by column.
 *     @type callable $prepare    Optional. Gets each row, and its element, and returns the row.
 *     @type array[]  $columns    Optional. More columns, keyed by name, with a `label`.
 *     @type string   $titleLabel Optional. The label of the column with the title.
 *     @type bool     $keep       Optional. Whether the classic table stays in the page, hidden, because plugins
 *                                often have scripts that listen to its controls.
 *     @type string[] $click      Optional. The actions of such a table that always click its control, although the
 *                                app can run them.
 *     @type string   $rows       Optional. The selector of the rows in the body of the table.
 *     @type string   $itemType   Optional. Whether the rows are a 'plugin' or a 'theme', which have updates.
 *     @type string   $searchLabel Optional. What the search says. Default the text of its button.
 *     @type array    $itemLabels Optional. What the rows are, from _n_noop(), with `%s` for how many.
 *     @type string[] $words      Optional. The same for names that only the site knows. See wp_admin_app_get_item_words().
 * }
 */
function wp_admin_app_get_list_config( $file ) {
	switch ( $file ) {
		case 'users.php':
			return array(
				'run'        => array( 'resetpassword' ),
				// Both ask first.
				'open'       => array( 'delete', 'remove' ),
				'hidden'     => array(),
				'merged'     => array( 'name' ),
				'titleLabel' => __( 'Name' ),
				'prepare'    => 'wp_admin_app_prepare_user_row',
				/* translators: %s: Number of users. */
				'itemLabels' => _n_noop( '%s person', '%s people' ),
			);
		case 'edit-comments.php':
			return array(
				'run'        => array( 'approve', 'unapprove', 'spam', 'unspam', 'trash', 'untrash', 'delete' ),
				'hidden'     => array( 'quickedit', 'reply' ),
				'title'      => 'author',
				'order'      => array( 'comment', 'response', 'status', 'date' ),
				'columns'    => array( 'status' => array( 'label' => __( 'Status' ) ) ),
				'styles'     => array(
					'comment'  => array( 'width' => '40%' ),
					'response' => array( 'width' => '22%' ),
				),
				'titleLabel' => __( 'Author' ),
				'prepare'    => 'wp_admin_app_prepare_comment_row',
				/* translators: %s: Number of comments. */
				'itemLabels' => _n_noop( '%s comment', '%s comments' ),
			);
		case 'edit-tags.php':
			return array(
				'run'     => array( 'delete' ),
				'hidden'  => array( 'inline' ),
				'styles'  => array( 'description' => array( 'width' => '40%' ) ),
				'units'   => array( 'posts' => wp_admin_app_get_post_type_words( get_current_screen()->post_type, get_current_screen()->taxonomy ) ),
				'words'   => wp_admin_app_get_item_words( get_taxonomy( get_current_screen()->taxonomy )->labels ),
				'prepare' => 'wp_admin_app_prepare_term_row',
			);
		case 'edit.php':
			return array(
				'run'     => array( 'trash', 'untrash', 'delete' ),
				'hidden'  => array(),
				// Plugins add fields to the quick edit form, and scripts that fill them.
				'keep'    => true,
				'rows'    => 'tr:not(.no-items, .inline-edit-row, .hidden)',
				// Both open the form for quick edit, with one post or several.
				'aliases' => array( 'edit' => 'inline' ),
				'prepare' => 'wp_admin_app_prepare_post_row',
			);
		case 'export-personal-data.php':
		case 'erase-personal-data.php':
			return array(
				'run'        => array( 'resend', 'complete', 'delete' ),
				'hidden'     => array(),
				'prepare'    => 'wp_admin_app_prepare_request_row',
				// The tabs are for exporting and erasing.
				'views'      => array(
					'name'  => 'filter-status',
					'label' => __( 'Status' ),
				),
				'styles'     => array(
					'status'            => array( 'minWidth' => '130px' ),
					'created_timestamp' => array( 'minWidth' => '130px' ),
					'next_steps'        => array( 'minWidth' => '200px' ),
				),
				/* translators: %s: Number of requests. */
				'itemLabels' => _n_noop( '%s request', '%s requests' ),
			);
		case 'link-manager.php':
			return array(
				'run'         => array( 'delete' ),
				'hidden'      => array(),
				'prepare'     => 'wp_admin_app_prepare_link_row',
				'searchLabel' => __( 'Search links' ),
				/* translators: %s: Number of links. */
				'itemLabels'  => _n_noop( '%s link', '%s links' ),
			);
		case 'plugins.php':
			$switches = array( 'activate', 'deactivate', 'network-activate', 'network-deactivate' );
			return array(
				'run'        => array( ...$switches, 'resume', 'enable-auto-update', 'disable-auto-update' ),
				'hidden'     => array(),
				'keep'       => true,
				// Plugins ask why someone deactivates them.
				'click'      => $switches,
				'rows'       => 'tr:has(> .check-column)',
				'itemType'   => 'plugin',
				'order'      => array( 'description', 'version', 'author', 'auto-updates' ),
				'columns'    => array(
					'version' => array( 'label' => __( 'Version' ) ),
					'author'  => array( 'label' => __( 'Author' ) ),
				),
				'styles'     => array( 'description' => array( 'width' => '45%' ) ),
				'prepare'    => 'wp_admin_app_prepare_plugin_row',
				/* translators: %s: Number of plugins. */
				'itemLabels' => _n_noop( '%s plugin', '%s plugins' ),
			);
		case 'upload.php':
			return array(
				'run'         => array( 'detach', 'trash', 'untrash', 'delete' ),
				'hidden'      => array(),
				'order'       => array( 'author', 'parent', 'size', 'date' ),
				'columns'     => array( 'size' => array( 'label' => __( 'File size' ) ) ),
				'prepare'     => 'wp_admin_app_prepare_media_row',
				'searchLabel' => __( 'Search media' ),
			);
	}
	return wp_admin_app_get_network_list_config( $file ) ?? array(
		'run'    => array(),
		'hidden' => array(),
	);
}

/**
 * Prepares the row of a user: the title is the name of the user, and not the username.
 *
 * @param array   $row     The row.
 * @param Element $element The table row.
 * @return array The row.
 */
function wp_admin_app_prepare_user_row( $row, $element ) {
	$details = array();
	$login   = WP_Admin_App_Screen::get_text( $element->querySelector( '.column-username strong > a' ) );
	if ( '' !== $login && $login !== $row['title'] ) {
		// What is after the username, such as "Super Admin".
		$details[]    = preg_replace( '/^[\s—-]+/u', '', substr( $row['title'], strlen( $login ) ) );
		$row['title'] = $login;
	}
	$name = $element->querySelector( '.column-name' );
	if ( $name && ! $name->querySelector( '[aria-hidden]' ) ) {
		$name = WP_Admin_App_Screen::get_text( $name );
		if ( $name !== $row['title'] ) {
			array_unshift( $details, $row['title'] );
			$row['title'] = $name;
		}
	}
	$row['detail'] = implode( ' · ', $details );
	return $row;
}

/**
 * Prepares the row of a term: its depth is not in the title, and an image in a cell of its own is next to it.
 *
 * @param array   $row     The row.
 * @param Element $element The table row.
 * @return array The row.
 */
function wp_admin_app_prepare_term_row( $row, $element ) {
	if ( preg_match( '/\blevel-(\d+)\b/', $element->className, $matches ) ) {
		$row['level'] = (int) $matches[1];
		$row['title'] = preg_replace( '/^(&#8212;|—|\s)+/u', '', $row['title'] );
	}
	foreach ( $row['cells'] as $column => $html ) {
		if ( ! $row['image'] && str_contains( $html, '<img' ) && '' === trim( strip_tags( $html ) ) ) {
			$row['image']            = $element->querySelector( ".column-$column img" )?->getAttribute( 'src' );
			$row['cells'][ $column ] = '';
			$row['imageColumn']      = $column;
		}
	}
	return $row;
}

/**
 * Returns the words for the posts that a taxonomy counts, such as "post" and "posts".
 *
 * @param string $post_type The post type of the screen.
 * @param string $taxonomy  The taxonomy.
 * @return string[] The words for one, and for several.
 */
function wp_admin_app_get_post_type_words( $post_type, $taxonomy ) {
	$labels = get_post_type_object( $post_type )?->labels;
	if ( ! $labels || count( get_taxonomy( $taxonomy )->object_type ?? array() ) > 1 ) {
		return array( __( 'item' ), __( 'items' ) );
	}
	return str_replace( '%s ', '', wp_admin_app_get_item_words( $labels ) );
}

/**
 * Returns what the items of a post type or a taxonomy are, such as "%s category" and "%s categories".
 *
 * @param object $labels The labels of the post type or the taxonomy.
 * @return string[] The words for one, and for several.
 */
function wp_admin_app_get_item_words( $labels ) {
	return array_map(
		// Only English has these in lowercase in a sentence.
		static fn( $word ) => '%s ' . substr( wp_admin_app_get_label( "0 $word", $word ), 2 ),
		array( $labels->singular_name, $labels->name )
	);
}

/**
 * Prepares the row of a post: what is special about it, such as "Draft", is below the title.
 *
 * @param array   $row     The row.
 * @param Element $element The table row.
 * @return array The row.
 */
function wp_admin_app_prepare_post_row( $row, $element ) {
	$states = array();
	foreach ( $element->querySelectorAll( '.post-state' ) as $state ) {
		$states[] = trim( WP_Admin_App_Screen::get_text( $state ), " \t,—" );
	}
	$row['detail'] = implode( ' · ', $states );
	$title         = $element->querySelector( '.row-title' );
	$row['title']  = $title ? WP_Admin_App_Screen::get_text( $title ) : $row['title'];
	$row['status'] = preg_match( '/\bstatus-(\S+)/', $element->className, $matches ) ? $matches[1] : null;
	return wp_admin_app_prepare_term_row( $row, $element );
}

/**
 * Prepares the row of a comment: the title is its author.
 *
 * @param array   $row     The row.
 * @param Element $element The table row.
 * @return array The row.
 */
function wp_admin_app_prepare_comment_row( $row, $element ) {
	$is_pending = $element->matches( '.unapproved' );
	$author     = $element->querySelector( '.column-author' );
	$name       = WP_Admin_App_Screen::get_text( $author?->querySelector( 'strong' ) );
	$email      = $author?->querySelector( 'a[href^="mailto:"]' );

	$row['title']    = '' !== $name ? $name : __( 'Anonymous' );
	$row['detail']   = WP_Admin_App_Screen::get_text( $email );
	$row['image']    = $author?->querySelector( 'img' )?->getAttribute( 'src' );
	$row['isLinked'] = false;

	// The classic list has both, and hides one.
	unset( $row['actions'][ $is_pending ? 'unapprove' : 'approve' ] );

	// The classic date is a link to the comment on the site.
	$link = $element->querySelector( '.column-date a[href]' );
	if ( $link ) {
		$row['actions']['view'] = array(
			'label' => __( 'View' ),
			'href'  => $link->getAttribute( 'href' ),
			'html'  => $element->ownerDocument->saveHtml( $link ),
		);
	}
	$comment      = get_comment( (int) substr( $element->id, strlen( 'comment-' ) ) );
	$status       = array_find( array( 'unapproved', 'spam', 'trash' ), static fn( $name ) => $element->matches( ".$name" ) ) ?? 'approved';
	$row['cells'] = wp_admin_app_add_comment_cells( $row['cells'], $status, $comment );

	$reply = $element->querySelector( '.row-actions .reply button' );
	if ( $reply ) {
		$row['reply'] = array(
			'postId'    => (int) $reply->getAttribute( 'data-post-id' ),
			'commentId' => (int) $reply->getAttribute( 'data-comment-id' ),
			'isPending' => $is_pending,
		);
	}
	return $row;
}

/**
 * Adds the cells of a comment that are different in the app.
 *
 * @param string[]        $cells   The markup of the cells, by the names of the columns.
 * @param string          $status  The status. See wp_get_comment_status().
 * @param WP_Comment|null $comment The comment.
 * @return string[] The cells.
 */
function wp_admin_app_add_comment_cells( $cells, $status, $comment ) {
	$cells['status'] = 'unapproved' === $status ? '<span class="admin-app__badge is-caution">' . esc_html__( 'Pending' ) . '</span>' : esc_html(
		match ( $status ) {
			'spam' => _x( 'Spam', 'comment status' ),
			'trash' => _x( 'Trash', 'comment status' ),
			default => _x( 'Approved', 'comment status' ),
		}
	);
	if ( $comment ) {
		// The same format as in the list of posts.
		$cells['date'] = '<time>' . esc_html( get_comment_date( __( 'M j, Y g:i a' ), $comment ) ) . '</time>';
	}
	return $cells;
}

/**
 * Marks the rows of a table that stays in the page, and their controls, so that the app can
 * click them.
 *
 * @param Element $table  The table.
 * @param array   $config The configuration of the list.
 */
function wp_admin_app_mark_list_rows( $table, $config ) {
	foreach ( $table->querySelectorAll( 'tbody > tr' ) as $element ) {
		$checkbox = $element->querySelector( '.check-column input[type="checkbox"]' );
		if ( ! $element->matches( $config['rows'] ) ) {
			continue;
		}
		$element->setAttribute( 'data-admin-app-row', $checkbox?->getAttribute( 'value' ) ?? $element->getAttribute( 'data-plugin' ) ?? $element->getAttribute( 'data-slug' ) ?? $element->id );
		foreach ( $element->querySelectorAll( '.row-actions > span' ) as $action ) {
			$control = $action->querySelector( 'a, button' );
			$control?->setAttribute( 'data-admin-app-control', wp_admin_app_get_action_name( $action, $control ) );
		}
	}
}

/**
 * Returns the name of a row action.
 *
 * The links that a plugin adds without a name have a number, and it is not the same for
 * the links of another plugin.
 *
 * @param Element $action  The element around it.
 * @param Element $control The link or the button.
 * @return string The name.
 */
function wp_admin_app_get_action_name( $action, $control ) {
	$name = (string) $action->classList->item( 0 );
	return is_numeric( $name ) ? 'link-' . WP_Admin_App_Screen::get_text( $control ) : $name;
}

/**
 * Reads the list table of a screen.
 *
 * @param string  $file The path of the file, such as `users.php`. See wp_admin_app_get_file_path().
 * @param Element $body The content of the screen.
 * @param bool    $has_sortable_rows Optional. Whether a script of a plugin sorts the rows. Default false.
 * @param WP_List_Table|null $list_table Optional. The table that printed it. Default null.
 * @return array|null {
 *     The list, or null when there is none.
 *
 *     @type array[]    $columns      The `id`, `label`, `orderby`, `firstOrder`, `isHidden` and `isNumber` of each.
 *     @type string     $titleLabel   The label of the column with the title.
 *     @type string     $titleOrderby The value of `orderby` that sorts by the title.
 *     @type array[]    $rows         The rows. See wp_admin_app_read_list_row().
 *     @type array[]    $filters      The `name`, `label`, `defaultValue` and `elements` of each.
 *     @type array[]    $actions      The `id` and `label` of the row and bulk actions, the `bulkId` of those for several rows, and
 *                                    whether the app runs them (`isRun`), opens a screen (`isOpen`) or clicks the control of the
 *                                    classic table (`isClick`). Some have a text for the dialog that asks first (`confirm`),
 *                                    or a `form` of their own. Those with `isInRow` are only for the rows that have them.
 *     @type string     $html         The classic screen, when it stays in the page.
 *     @type string     $tableHtml    The classic table, when only that stays in the page.
 *     @type bool       $isSortable   Whether the user can move the rows.
 *     @type array|null $form         The form with the bulk actions: its `url`, its `method`, the `fields` to send,
 *                                    and the `name` of the checkboxes.
 *     @type array|null $roles        The roles that users can get.
 *     @type string     $empty        The message for a list without rows.
 *     @type string|null $emptyAll   The label of the button that deletes everything in the trash or in the spam.
 *     @type array|null $emptyLink    The `label` and `url` of the link in it.
 *     @type string|null $emptyHtml   Its markup, when a plugin shows more than a sentence.
 *     @type int|null   $perPage      The number of rows per page, when the user can change it.
 *     ...
 * }
 */
function wp_admin_app_read_list( $file, $body, $has_sortable_rows = false, $list_table = null ) {
	$table = $body->querySelector( 'table.wp-list-table' );
	// A form can have one, such as the application passwords of a user.
	if ( ! $table || $table->closest( 'form' )?->querySelector( '.form-table' ) ) {
		return null;
	}

	$config     = wp_admin_app_get_list_config( $file );
	$html       = '';
	$table_html = null;
	if ( ! empty( $config['keep'] ) || $has_sortable_rows ) {
		$config['rows'] ??= 'tr:not(.no-items, .inline-edit-row, .hidden)';
		wp_admin_app_mark_list_rows( $table, $config );
		if ( ! empty( $config['keep'] ) ) {
			$html = $body->innerHTML;
		} else {
			$table_html = $table->ownerDocument->saveHtml( $table );
		}
	}
	$columns = array();
	$primary = null;
	$sort    = null;
	foreach ( $table->querySelectorAll( 'thead tr:first-child > *' ) as $cell ) {
		$column = wp_admin_app_read_list_column( $cell );
		if ( $cell->matches( '.sorted' ) ) {
			$sort = array(
				'field'     => $cell->id,
				'direction' => 'desc' === $column['firstOrder'] ? 'asc' : 'desc',
			);
			// The next click on the header is the other direction.
			$column['firstOrder'] = 'asc';
		}
		if ( $cell->matches( '.column-primary' ) ) {
			$primary = $cell->id;
		}
		$columns[ $cell->id ] = $column;
	}

	$title = $config['title'] ?? $primary;
	$rows  = $list_table->app_rows ?? array();
	foreach ( $table->querySelectorAll( 'tbody:not([id*="extra"]) > ' . ( $config['rows'] ?? 'tr:not(.no-items, .inline-edit-row, .hidden)' ) ) as $element ) {
		$rows[] = wp_admin_app_read_list_row( $element, array_keys( $columns ), $primary, $config );
	}

	// The image of a row is next to its title.
	$columns = array_diff_key( $columns, array_flip( array_filter( array_column( $rows, 'imageColumn' ) ) ) );
	// Such as the one that a plugin has for its handles, which only has hidden fields.
	foreach ( $columns as $id => $column ) {
		$cells = implode( '', array_map( static fn( $row ) => $row['cells']->$id ?? '', $rows ) );
		if ( $column['label'] === $id && $rows && '' === trim( strip_tags( preg_replace( '/<input[^>]*type="hidden"[^>]*>/', '', $cells ), '<img><svg><button><input><select>' ) ) ) {
			unset( $columns[ $id ] );
		}
	}

	$actions = array();
	foreach ( $rows as $row ) {
		foreach ( $row['actions'] as $id => $action ) {
			$actions[ $id ] ??= array( 'label' => $action['label'] );
		}
	}
	foreach ( $body->querySelectorAll( '#bulk-action-selector-top option' ) as $option ) {
		$bulk_id = $option->getAttribute( 'value' );
		if ( '-1' !== $bulk_id ) {
			$id             = preg_replace( '/-selected$/', '', $bulk_id );
			$id             = $config['aliases'][ $id ] ?? $id;
			$actions[ $id ] = array( 'bulkId' => $bulk_id ) + ( $actions[ $id ] ?? array( 'label' => WP_Admin_App_Screen::get_text( $option ) ) );
			if ( 'trash' === $id ) {
				// It is "Trash" in the row, and "Move to trash" here, like in the other lists.
				$actions[ $id ]['label'] = WP_Admin_App_Screen::get_text( $option );
			}
		}
	}
	// What the switch does is the first in the menu of a row.
	$actions = array_intersect_key( $actions, array_flip( $config['click'] ?? array() ) ) + $actions;
	foreach ( $actions as $id => $action ) {
		$actions[ $id ] = array(
			'id'      => (string) $id,
			'label'   => $action['label'],
			'bulkId'  => $action['bulkId'] ?? null,
			'isRun'   => in_array( $id, $config['run'], true ),
			'isOpen'  => in_array( $id, $config['open'] ?? array(), true ),
			'isInRow' => in_array( $id, $config['aliases'] ?? array(), true ),
			'isClick' => $html && ( in_array( $id, $config['click'] ?? array(), true ) || ! in_array( $id, $config['run'], true ) ),
			'confirm' => $config['confirm'][ $id ] ?? null,
			'form'    => $config['forms'][ $id ] ?? null,
		);
	}

	$title_column = $columns[ $title ] ?? null;
	$columns      = array_diff_key( $columns, array_flip( array( 'cb', $title, ...( $config['merged'] ?? array() ) ) ) );
	foreach ( $config['columns'] ?? array() as $id => $column ) {
		$columns[ $id ] ??= array(
			'id'         => $id,
			'orderby'    => null,
			'firstOrder' => 'asc',
			'isHidden'   => false,
			'isNumber'   => false,
		) + $column;
	}
	$order   = array_intersect( $config['order'] ?? array(), array_keys( $columns ) );
	$columns = array_replace( array_flip( $order ), $columns );
	// The app shows these. The others, such as the one of the title, are in what `$config['prepare']` made of them.
	foreach ( $rows as $index => $row ) {
		$rows[ $index ]['cells'] = (object) array_intersect_key( (array) $row['cells'], $columns + array( 'role' => true ) );
	}

	$form  = $table->closest( 'form' );
	$total = wp_admin_app_read_number( $body->querySelector( '.tablenav-pages .displaying-num' ) );
	$list  = array(
		'html'         => $html,
		'tableHtml'    => $table_html,
		'isSortable'   => $has_sortable_rows,
		'itemType'     => $config['itemType'] ?? null,
		'itemWords'    => $config['words'] ?? null,
		'columns'      => array_values( $columns ),
		'styles'       => (object) ( $config['styles'] ?? array() ),
		'units'        => $config['units'] ?? null,
		'titleField'   => $title,
		'titleLabel'   => $config['titleLabel'] ?? $title_column['label'] ?? __( 'Title' ),
		'titleOrderby' => $title_column['orderby'] ?? null,
		'rows'         => $rows,
		'filters'      => array(
			...( isset( $config['views'] ) ? array( wp_admin_app_read_list_views( $body, $config['views'] ) ) : array() ),
			...wp_admin_app_read_list_filters( $body ),
		),
		'actions'      => array_values( $actions ),
		'form'         => $form ? wp_admin_app_read_list_form( $form, $list_table ) : null,
		'roles'        => null,
		'replyNonce'   => 'edit-comments.php' === $file ? wp_create_nonce( 'replyto-comment' ) : null,
		'hasSearch'    => (bool) $body->querySelector( 'input[name="s"]' ),
		'searchLabel'  => $config['searchLabel'] ?? $body->querySelector( '.search-box input[type="submit"]' )?->getAttribute( 'value' ),
		...wp_admin_app_read_empty_list( $table ),
		// "Empty Trash" or "Empty Spam".
		'emptyAll'     => $body->querySelector( '[name="delete_all"]' )?->getAttribute( 'value' ),
		'totalItems'   => $total ? $total : count( $rows ), // A table without pages does not know it.
		'totalPages'   => wp_admin_app_read_number( $body->querySelector( '.tablenav-pages .total-pages' ) ) ?? 1,
		'perPage'      => null,
		'sort'         => $sort,
		'args'         => wp_admin_app_get_args(),
	);

	if ( isset( $config['itemLabels'] ) ) {
		$list['itemWords']  = array( translate_nooped_plural( $config['itemLabels'], 1 ), translate_nooped_plural( $config['itemLabels'], 2 ) );
		$list['countLabel'] = sprintf( translate_nooped_plural( $config['itemLabels'], $list['totalItems'] ), number_format_i18n( $list['totalItems'] ) );
	}
	if ( 'edit.php' === $GLOBALS['pagenow'] && 'wp_block' === $GLOBALS['typenow'] ) {
		// The script for this looks for the button of the classic screen.
		$list['canImport'] = current_user_can( get_post_type_object( 'wp_block' )->cap->create_posts );
	}
	$roles = $body->querySelector( 'select[name="new_role"]' );
	if ( $roles ) {
		$list['roles'] = array_slice( wp_admin_app_read_options( $roles ), 1 );
	}
	$table_object = $GLOBALS['wp_list_table'] ?? null;
	if ( get_current_screen()->get_option( 'per_page' ) && $table_object instanceof WP_List_Table ) {
		$list['perPage']       = (int) $table_object->get_pagination_arg( 'per_page' );
		$list['perPageOption'] = get_current_screen()->get_option( 'per_page', 'option' ) ?? str_replace( '-', '_', get_current_screen()->id . '_per_page' );
		$list['perPageNonce']  = wp_create_nonce( 'screen-options-nonce' );
	}
	return $list;
}

/**
 * Returns the query arguments of the current screen, without those that say what has changed.
 *
 * @return object The values, by name.
 */
function wp_admin_app_get_args() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
	return (object) array_filter( wp_unslash( array_diff_key( $_GET, array_flip( wp_removable_query_args() ) ) ), 'is_string' );
}

/**
 * Reads the header of a column.
 *
 * @param Element $cell The cell.
 * @return array The column. See wp_admin_app_read_list().
 */
function wp_admin_app_read_list_column( $cell ) {
	$link = $cell->querySelector( 'a[href*="orderby"]' );
	$args = array();
	parse_str( (string) wp_parse_url( $link?->getAttribute( 'href' ) ?? '', PHP_URL_QUERY ), $args );

	// The first text, because plugins add tooltips after it. Some columns only have an
	// icon, with a text for screen readers.
	$label  = '';
	$walker = static function ( $node ) use ( &$walker, &$label ) {
		foreach ( $node->childNodes as $child ) {
			if ( '' !== $label ) {
				return;
			}
			if ( $child instanceof Element ) {
				if ( ! $child->matches( '.screen-reader-text, .sorting-indicators' ) ) {
					$walker( $child );
				}
			} else {
				$label = trim( $child->nodeValue ?? '' );
			}
		}
	};
	$walker( $cell );
	if ( '' === $label ) {
		// Not the ones after it, which are about the order.
		$text  = $cell->querySelector( '.screen-reader-text' ) ?? $cell;
		$label = trim( preg_replace( '/\s+/u', ' ', $text->textContent ) );
	}

	return array(
		'id'         => $cell->id,
		'label'      => '' !== $label ? $label : $cell->id,
		'orderby'    => $args['orderby'] ?? null,
		'firstOrder' => 'desc' === ( $args['order'] ?? '' ) ? 'desc' : 'asc',
		'isHidden'   => $cell->matches( '.hidden' ),
		'isNumber'   => $cell->matches( '.num' ),
	);
}

/**
 * Reads a row of a list table.
 *
 * @param Element  $element The table row.
 * @param string[] $columns The IDs of the columns.
 * @param string   $primary The ID of the primary column.
 * @param array    $config  The configuration of the list.
 * @return array {
 *     The row.
 *
 *     @type string      $id           The value of the checkbox, or else the ID of the element.
 *     @type bool        $isSelectable Whether the row has a checkbox.
 *     @type string      $title        The title.
 *     @type string      $detail       What shows below the title.
 *     @type string|null $image        The URL of the image next to the title.
 *     @type string|null $href         The URL that the title links to.
 *     @type int         $level        The depth in a tree.
 *     @type string[]    $cells        The HTML of the other cells, keyed by column.
 *     @type array[]     $actions      The row actions, keyed by name, with a `label`, the `html`, and the `href` of a link.
 * }
 */
function wp_admin_app_read_list_row( $element, $columns, $primary, $config ) {
	$actions = array();
	// Another column can have some for what is in it, such as the sites of a user.
	foreach ( $element->querySelectorAll( ".column-primary .row-actions > span, [class~=\"column-$primary\"] .row-actions > span" ) as $action ) {
		$control = $action->querySelector( 'a, button' );
		$name    = $control ? wp_admin_app_get_action_name( $action, $control ) : '';
		if ( $name && ! in_array( $name, $config['hidden'], true ) ) {
			$href = $control->getAttribute( 'href' );
			// The app only clicks a copy of the control when it has no other way. See `runListAction()`.
			$is_copied = ! $href || ( empty( $config['keep'] ) && ! in_array( $name, array( ...$config['run'], ...( $config['open'] ?? array() ) ), true ) );

			$actions[ $name ] = array(
				'label' => WP_Admin_App_Screen::get_text( $control ),
				'href'  => $href,
				'html'  => $is_copied ? $element->ownerDocument->saveHtml( $control ) : '',
			);
		}
	}

	$original = $element->cloneNode( true );
	foreach ( iterator_to_array( $element->querySelectorAll( '.row-actions, .toggle-row, [id^="inline"].hidden, .check-column label, .column-comment :is(.comment-author, .submitted-on)' ) ) as $part ) {
		$part->remove();
	}
	$checkbox = $element->querySelector( '.check-column input[type="checkbox"]' );
	$cells    = array();
	$title    = null;
	foreach ( WP_Admin_App_Screen::get_children( $element ) as $index => $cell ) {
		$column = $columns[ $index ] ?? 'cb';
		if ( $column === $primary ) {
			$title = $cell;
		}
		if ( 'cb' !== $column ) {
			$cells[ $column ] = trim( $cell->innerHTML );
		}
	}

	$name = $title?->querySelector( '.row-title, strong' ) ?? $title;
	$row  = array(
		'id'           => $element->getAttribute( 'data-admin-app-row' ) ?? $checkbox?->getAttribute( 'value' ) ?? $element->id,
		'isSelectable' => (bool) $checkbox,
		'title'        => WP_Admin_App_Screen::get_text( $name ),
		'detail'       => '',
		'image'        => $title?->querySelector( 'img' )?->getAttribute( 'src' ),
		'href'         => $title?->querySelector( 'strong a[href], a.row-title' )?->getAttribute( 'href' ) ?? $actions['edit']['href'] ?? null,
		'level'        => 0,
		'cells'        => $cells,
		'actions'      => $actions,
	);
	if ( isset( $config['prepare'] ) ) {
		$row = call_user_func( $config['prepare'], $row, $original, $element );
	}
	unset( $row['cells']['cb'] );
	$row['cells'] = (object) $row['cells'];
	return $row;
}

/**
 * Reads what a list table says when it has no rows.
 *
 * @param Element $table The table.
 * @return array The `empty`, `emptyLink` and `emptyHtml` of the list. See wp_admin_app_read_list().
 */
function wp_admin_app_read_empty_list( $table ) {
	$cell = $table->querySelector( '.no-items > td' );
	// Plugins explain there how to start.
	$html = $cell?->querySelector( 'p, img, h2, h3' ) ? trim( $cell->innerHTML ) : null;
	$link = $html ? null : $cell?->querySelector( 'a[href]' );
	$link?->remove();
	return array(
		'empty'     => wp_admin_app_get_label( WP_Admin_App_Screen::get_text( $cell ) ),
		'emptyLink' => $link ? array(
			'label' => WP_Admin_App_Screen::get_text( $link ),
			'url'   => $link->getAttribute( 'href' ),
		) : null,
		'emptyHtml' => $html,
	);
}

/**
 * Returns the class of a list table that hands its rows to the app, unless a plugin has chosen another one.
 *
 * @param string $class_name The class.
 * @return string The class.
 */
function wp_admin_app_use_list_table( $class_name ) {
	switch ( $class_name ) {
		case 'WP_Comments_List_Table':
			require_once ABSPATH . 'wp-admin/includes/class-wp-admin-app-comments-list-table.php';
			return 'WP_Admin_App_Comments_List_Table';
		case 'WP_Media_List_Table':
			require_once ABSPATH . 'wp-admin/includes/class-wp-admin-app-media-list-table.php';
			return 'WP_Admin_App_Media_List_Table';
	}
	return $class_name;
}

/**
 * Reads the actions of a row from their markup.
 *
 * @param string[] $links  The markup, by the names of the actions.
 * @param array    $config The configuration of the list. See wp_admin_app_get_list_config().
 * @return array[] The actions. See wp_admin_app_read_list_row().
 */
function wp_admin_app_read_actions( $links, $config ) {
	$actions = array();
	foreach ( $links as $name => $html ) {
		// Such as "approve hide-if-no-js".
		$name = (string) strtok( (string) $name, ' ' );
		if ( in_array( $name, $config['hidden'], true ) || ! preg_match( '~<(a|button)\b((?:"[^"]*"|\'[^\']*\'|[^>"\'])*)>(.*?)</\1>~is', $html, $matches ) ) {
			continue;
		}
		list( $control, , $attributes, $content ) = $matches;

		$href  = preg_match( '~(?:^|\s)href=("|\')(.*?)\1~is', $attributes, $matches ) ? html_entity_decode( $matches[2], ENT_QUOTES | ENT_HTML5 ) : null;
		$label = html_entity_decode( trim( preg_replace( '/\s+/u', ' ', strip_tags( $content ) ) ), ENT_QUOTES | ENT_HTML5 );
		$name  = is_numeric( $name ) ? "link-$label" : $name;

		$actions[ $name ] = array(
			'label' => wp_admin_app_get_label( $label ),
			'href'  => $href,
			// See wp_admin_app_read_list_row().
			'html'  => $href && in_array( $name, array( ...$config['run'], ...( $config['open'] ?? array() ) ), true ) ? '' : $control,
		);
	}
	return $actions;
}

/**
 * Reads the filters of a list table.
 *
 * @param Element $body The content of the screen.
 * @return array[] The filters. See wp_admin_app_read_list().
 */
function wp_admin_app_read_list_filters( $body ) {
	$filters = array();
	// Not with `:is()`, for which PHP only finds the first one.
	foreach ( $body->querySelectorAll( '.tablenav.top select[name], .wp-filter .filter-items select[name]' ) as $select ) {
		$name = $select->getAttribute( 'name' );
		if ( in_array( $name, array( 'action', 'new_role' ), true ) || str_ends_with( $name, '[]' ) || 'post' === strtolower( $select->closest( 'form' )?->getAttribute( 'method' ) ?? '' ) ) {
			continue;
		}
		$options   = wp_admin_app_read_options( $select );
		$label     = $select->id ? $body->querySelector( "label[for=\"{$select->id}\"]" ) : null;
		$first     = array_shift( $options );
		$filters[] = array(
			'name'         => $name,
			// The label of the classic screen is "Filter by comment type".
			'label'        => 'comment_type' === $name ? __( 'Type' ) : ( $label ? trim( $label->textContent ) : $first['label'] ?? $name ),
			'defaultValue' => $first['value'] ?? '',
			'elements'     => $options,
		);
	}
	return $filters;
}

/**
 * Reads the views of a list as a filter.
 *
 * @param Element $body  The content of the screen.
 * @param array   $views The configuration of the views. See wp_admin_app_get_list_config().
 * @return array The filter. See wp_admin_app_read_list().
 */
function wp_admin_app_read_list_views( $body, $views ) {
	$options = array();
	foreach ( $body->querySelectorAll( '.subsubsub a[href]' ) as $link ) {
		$args = array();
		parse_str( (string) wp_parse_url( $link->getAttribute( 'href' ), PHP_URL_QUERY ), $args );
		$options[] = array(
			'value' => (string) ( $args[ $views['name'] ] ?? '' ),
			'label' => WP_Admin_App_Screen::get_text( $link ),
		);
	}
	$first = array_shift( $options );
	$body->querySelector( '.subsubsub' )?->remove();
	return array(
		'name'         => $views['name'],
		'label'        => $views['label'],
		'defaultValue' => $first['value'] ?? '',
		'elements'     => $options,
	);
}

/**
 * Returns the options of a select element.
 *
 * @param Element $select The element.
 * @return array[] The `value` and `label` of each.
 */
function wp_admin_app_read_options( $select ) {
	$options = array();
	foreach ( $select->querySelectorAll( 'option' ) as $option ) {
		$label     = WP_Admin_App_Screen::get_text( $option );
		$options[] = array(
			'value' => $option->getAttribute( 'value' ) ?? $label,
			'label' => $label,
		);
	}
	return $options;
}

/**
 * Reads the form around a list table, which sends the bulk actions.
 *
 * @param Element $form The form.
 * @return array The form. See wp_admin_app_read_list().
 */
function wp_admin_app_read_list_form( $form, $list_table = null ) {
	$fields = array();
	foreach ( $form->querySelectorAll( 'input[type="hidden"][name]' ) as $input ) {
		if ( ! $input->closest( 'tbody' ) ) {
			$fields[] = array( $input->getAttribute( 'name' ), $input->getAttribute( 'value' ) ?? '' );
		}
	}
	return array(
		'url'    => $form->getAttribute( 'action' ) ?? '',
		'method' => strtolower( $form->getAttribute( 'method' ) ?? 'get' ),
		'fields' => $fields,
		'name'   => array_any( $list_table->app_rows ?? array(), static fn( $row ) => $row['isSelectable'] ) ? $list_table->get_checkbox_name() : $form->querySelector( 'tbody .check-column input[type="checkbox"]' )?->getAttribute( 'name' ) ?? '',
	);
}

/**
 * Returns the number in an element.
 *
 * @param Element|null $element The element.
 * @return int|null The number, or null when there is none.
 */
function wp_admin_app_read_number( $element ) {
	$digits = preg_replace( '/\D/', '', $element?->textContent ?? '' );
	return '' === $digits ? null : (int) $digits;
}

/**
 * Gives the items of the lists a fixed order.
 *
 * Items with the same value, such as files that were uploaded in the same second, or tags
 * without posts, have no order in the database. One of them can then be on two pages, and
 * another one on none. The ID comes after every other order, also one of the user or a plugin.
 * Comments have this already.
 */
function wp_admin_app_give_lists_a_fixed_order() {
	add_filter( 'posts_orderby', 'wp_admin_app_order_posts', PHP_INT_MAX, 2 );
	add_filter( 'terms_clauses', 'wp_admin_app_order_terms', PHP_INT_MAX, 3 );
	add_filter( 'sites_clauses', 'wp_admin_app_order_sites', PHP_INT_MAX );
	add_action( 'pre_user_query', 'wp_admin_app_order_users', PHP_INT_MAX );
}

/**
 * Adds the ID to the end of an order, in the direction of the last column.
 *
 * @param string $orderby The columns, with their direction. An empty string has no order.
 * @param string $id      The column with the ID.
 * @return string The columns.
 */
function wp_admin_app_add_id_to_order( $orderby, $id ) {
	if ( '' === trim( $orderby ) || str_contains( $orderby, $id ) || preg_match( '/\bRAND\(/i', $orderby ) ) {
		return $orderby;
	}
	return "$orderby, $id " . ( preg_match( '/\bDESC\s*$/i', $orderby ) ? 'DESC' : 'ASC' );
}

/**
 * Adds the ID to the order of the posts or files on the screen.
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 *
 * @param string   $orderby The columns.
 * @param WP_Query $query   The query.
 * @return string The columns.
 */
function wp_admin_app_order_posts( $orderby, $query ) {
	global $wpdb;
	return $query->is_main_query() ? wp_admin_app_add_id_to_order( $orderby, "$wpdb->posts.ID" ) : $orderby;
}

/**
 * Adds the ID to the order of terms, when a query is for one page of them.
 *
 * @param string[] $clauses    The parts of the query.
 * @param string[] $taxonomies The taxonomies.
 * @param array    $args       The arguments of the query.
 * @return string[] The parts of the query.
 */
function wp_admin_app_order_terms( $clauses, $taxonomies, $args ) {
	if ( ! empty( $args['number'] ) && '' !== $clauses['orderby'] ) {
		// The direction is a part of its own.
		$orderby          = wp_admin_app_add_id_to_order( "{$clauses['orderby']} {$clauses['order']}", 't.term_id' );
		$clauses['order'] = substr( $orderby, strlen( "{$clauses['orderby']} " ) );
	}
	return $clauses;
}

/**
 * Adds the ID to the order of the sites in a network.
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 *
 * @param string[] $clauses The parts of the query.
 * @return string[] The parts of the query.
 */
function wp_admin_app_order_sites( $clauses ) {
	global $wpdb;
	$clauses['orderby'] = wp_admin_app_add_id_to_order( $clauses['orderby'], "$wpdb->blogs.blog_id" );
	return $clauses;
}

/**
 * Adds the ID to the order of users, when a query is for one page of them.
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 *
 * @param WP_User_Query $query The query.
 */
function wp_admin_app_order_users( $query ) {
	global $wpdb;
	if ( $query->get( 'number' ) > 0 ) {
		$query->query_orderby = wp_admin_app_add_id_to_order( $query->query_orderby, "$wpdb->users.ID" );
	}
}
