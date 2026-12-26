<?php
/**
 * Admin app: views of the lists of posts that people save.
 *
 * A view is a description of a list as data: its filters, its order, its layout and its columns. It gives no rights,
 * because the list checks what the current user can see and do, as in every other tab.
 *
 * It is stored as a post. A `private` one is for its author, and a `publish` one for everybody who can open the list.
 *
 * @package WordPress
 * @subpackage Administration
 */

/** The version of the format in which a view is stored. */
const WP_ADMIN_APP_VIEW_VERSION = 1;

/** The parts of a view that are stored. */
const WP_ADMIN_APP_VIEW_PROPERTIES = array( 'type', 'filters', 'sort', 'perPage', 'fields', 'layout', 'showLevels', 'showMedia', 'showTitle', 'showDescription', 'titleField', 'mediaField', 'descriptionField', 'groupBy' );

/**
 * Registers the post type for the views. Only the lists use it, so it has no screen and is not in the REST API.
 */
function wp_admin_app_register_view_post_type() {
	register_post_type(
		'wp_admin_view',
		array(
			'labels'           => array( 'name' => __( 'Views' ) ),
			'public'           => false,
			'rewrite'          => false,
			'query_var'        => false,
			'can_export'       => false,
			'supports'         => array( 'title', 'author' ),
			'delete_with_user' => true,
		)
	);
}

/**
 * Returns the ID of the saved view that the address opens.
 *
 * @return int The ID, or 0.
 */
function wp_admin_app_get_open_view_id() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
	$slug = $_GET['view'] ?? '';
	return is_string( $slug ) && preg_match( '/^saved-(\d+)$/', $slug, $matches ) ? (int) $matches[1] : 0;
}

/**
 * Returns the saved views that the current user has as tabs of a list.
 *
 * @param string $post_type The post type of the list.
 * @return array[] The entries for the list of views. What is only for saved ones is in `saved`.
 */
function wp_admin_app_get_saved_views( $post_type ) {
	$user_id = get_current_user_id();
	$query   = array(
		'post_type'              => 'wp_admin_view',
		'meta_key'               => '_wp_admin_view_list',
		'meta_value'             => $post_type,
		'numberposts'            => 100,
		'orderby'                => 'ID',
		'order'                  => 'ASC',
		// Nothing here reads these, and each takes a query more.
		'update_post_meta_cache' => false,
		'update_post_term_cache' => false,
	);
	// Two queries, so that the private views of everybody else never load.
	$posts = array_column(
		array_merge(
			get_posts( array( 'post_status' => 'publish' ) + $query ),
			$user_id ? get_posts(
				array(
					'post_status' => 'private',
					'author'      => $user_id,
				) + $query
			) : array()
		),
		null,
		'ID'
	);
	ksort( $posts );

	$views = array();
	foreach ( $posts as $post ) {
		$is_own = $user_id === (int) $post->post_author;
		$data   = json_decode( $post->post_content, true );
		if ( WP_ADMIN_APP_VIEW_VERSION !== ( $data['version'] ?? 0 ) ) {
			continue;
		}
		$views[] = array(
			// WordPress stores `&amp;` for people who can not write any HTML.
			'title' => html_entity_decode( $post->post_title, ENT_QUOTES, 'UTF-8' ),
			'slug'  => "saved-$post->ID",
			'view'  => $data['view'],
			'saved' => array(
				'id'        => $post->ID,
				'isShared'  => 'publish' === $post->post_status,
				'canChange' => wp_admin_app_can_change_view( $post ),
				'by'        => $is_own ? null : (string) get_the_author_meta( 'display_name', $post->post_author ),
				'labels'    => $data['labels'],
			),
		);
	}
	return $views;
}

/**
 * Determines whether the current user can change or delete a view: their own ones, and as an administrator also those
 * that somebody else shares.
 *
 * @param WP_Post|int $view The view.
 * @return bool Whether they can.
 */
function wp_admin_app_can_change_view( $view ) {
	$view = get_post( $view );
	return $view && 'wp_admin_view' === $view->post_type
		&& ( get_current_user_id() === (int) $view->post_author || 'publish' === $view->post_status && current_user_can( 'manage_options' ) );
}

/**
 * Determines whether the current user can share views of a list. A shared one is a tab for everybody, so that is for
 * people who also decide what is published.
 *
 * @param string $post_type The post type.
 * @return bool Whether they can.
 */
function wp_admin_app_can_share_views( $post_type ) {
	$type = get_post_type_object( $post_type );
	return $type && current_user_can( $type->cap->publish_posts ) && current_user_can( $type->cap->edit_others_posts );
}

/**
 * Returns the address of a saved view.
 *
 * @param string $post_type The post type.
 * @param int    $id        The ID of the view.
 * @return string The URL, relative to the admin.
 */
function wp_admin_app_get_saved_view_url( $post_type, $id ) {
	return add_query_arg( 'view', "saved-$id", wp_admin_app_get_list_file( $post_type ) );
}

/**
 * Returns the address of a list, as the admin menu has it.
 *
 * @param string $post_type The post type.
 * @return string The URL, relative to the admin.
 */
function wp_admin_app_get_list_file( $post_type ) {
	return 'post' === $post_type ? 'edit.php' : "edit.php?post_type=$post_type";
}

/**
 * Returns the name of the preference with what the user changed in a list. Each saved view has its own, so that a
 * change in one is not in all other tabs.
 *
 * @param string $post_type The post type.
 * @return string The name.
 */
function wp_admin_app_get_view_preference_name( $post_type ) {
	$id = wp_admin_app_get_open_view_id();
	return "dataviews-postType-$post_type-admin" . ( $id ? "-saved-$id" : '' );
}

/**
 * Saves what a list shows, as a new view or as one that exists.
 *
 * @param string $post_type The post type of the list.
 * @param string $title     The name.
 * @param bool   $is_shared Whether everybody who can open the list has it.
 * @param array  $view      What the list shows.
 * @param int    $id        Optional. The view to change. Default 0, for a new one.
 * @return array|WP_Error The `url` of the view, or what is wrong.
 */
function wp_admin_app_save_view( $post_type, $title, $is_shared, $view, $id = 0 ) {
	$old = $id ? get_post( (int) $id ) : null;
	// Someone who can not share can still rename a view that an administrator has shared for them.
	$can_share = $old && 'publish' === $old->post_status || wp_admin_app_can_share_views( $post_type );
	if ( $id && ( ! wp_admin_app_can_change_view( $old ) || get_post_meta( $old->ID, '_wp_admin_view_list', true ) !== $post_type ) || $is_shared && ! $can_share ) {
		return new WP_Error( 'view_not_allowed', __( 'Sorry, you are not allowed to do that.' ), array( 'status' => 403 ) );
	}
	$title = is_string( $title ) ? trim( wp_strip_all_tags( $title ) ) : '';
	$view  = wp_admin_app_validate_view( $post_type, $view );
	if ( is_wp_error( $view ) ) {
		return $view;
	}
	if ( '' === $title ) {
		return new WP_Error( 'view_without_name', __( 'Enter a name.' ), array( 'status' => 400 ) );
	}
	// People can not tell two tabs with the same name apart.
	$tabs = array_filter( wp_admin_app_get_saved_views( $post_type ), static fn( $tab ) => $tab['saved']['id'] !== (int) $id && 0 === strcasecmp( $tab['title'], $title ) );
	if ( $tabs ) {
		return new WP_Error( 'view_same_name', __( 'There is a view with this name already.' ), array( 'status' => 400 ) );
	}

	$fields = array_column( wp_admin_app_get_view_fields( $post_type ), 'label', 'id' );
	$post   = array(
		'post_type'    => 'wp_admin_view',
		'post_title'   => $title,
		'post_status'  => $is_shared ? 'publish' : 'private',
		'post_content' => wp_json_encode(
			array(
				'version' => WP_ADMIN_APP_VIEW_VERSION,
				'view'    => $view,
				// When a plugin is gone, the list can still say what is missing.
				'labels'  => array_intersect_key( $fields, array_flip( array_column( $view['filters'], 'field' ) ) ),
			),
			// WordPress would look for HTML in it.
			JSON_HEX_TAG | JSON_HEX_AMP
		),
		'meta_input'   => array( '_wp_admin_view_list' => $post_type ),
	);
	$saved = $old ? wp_update_post( wp_slash( array( 'ID' => $old->ID ) + $post ), true ) : wp_insert_post( wp_slash( $post ), true );
	if ( is_wp_error( $saved ) ) {
		return $saved;
	}

	// The changes are in the view now. The tab that they were made in keeps its columns, but not the conditions.
	$changes = wp_admin_app_get_post_list_preferences( $post_type );
	if ( $changes ) {
		wp_admin_app_save_post_list_view( $post_type, wp_admin_app_get_open_view_id() ? null : array_diff_key( $changes, array_flip( array( 'filters', 'sort' ) ) ) );
	}
	return array( 'url' => wp_admin_app_get_saved_view_url( $post_type, $saved ) );
}

/**
 * Moves a view to the trash, or takes it back.
 *
 * @param string $post_type The post type.
 * @param int    $id        The ID of the view.
 * @param bool   $is_undo   Optional. Whether to take it back. Default false.
 * @return array|WP_Error The `url` to open.
 */
function wp_admin_app_trash_view( $post_type, $id, $is_undo = false ) {
	// The status is in the meta while it is in the trash.
	$status = $is_undo ? get_post_meta( (int) $id, '_wp_trash_meta_status', true ) : '';
	$is_own = get_current_user_id() === (int) get_post_field( 'post_author', (int) $id );
	if ( ! $is_undo && ! wp_admin_app_can_change_view( (int) $id ) || $is_undo && ( 'wp_admin_view' !== get_post_type( (int) $id ) || ! $is_own && ( 'publish' !== $status || ! current_user_can( 'manage_options' ) ) ) ) {
		return new WP_Error( 'view_not_allowed', __( 'Sorry, you are not allowed to do that.' ), array( 'status' => 403 ) );
	}
	if ( $is_undo ) {
		add_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10, 3 );
		wp_untrash_post( (int) $id );
		remove_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10 );
		return array( 'url' => wp_admin_app_get_saved_view_url( $post_type, (int) $id ) );
	}
	wp_trash_post( (int) $id );
	return array( 'url' => wp_admin_app_get_list_file( $post_type ) );
}

/**
 * Returns the fields that a view of a list can filter and sort by.
 *
 * @param string $post_type The post type.
 * @return array[] The fields.
 */
function wp_admin_app_get_view_fields( $post_type ) {
	$fields = wp_get_registered_entity_fields( 'postType', $post_type );
	if ( ! in_array( 'title', array_column( $fields, 'id' ), true ) ) {
		$fields[] = array(
			'id'    => 'title',
			'label' => _x( 'Title', 'column name' ),
		);
	}
	foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
		if ( $taxonomy->show_admin_column ) {
			$fields[] = array(
				'id'       => $taxonomy->rest_base ? $taxonomy->rest_base : $taxonomy->name,
				'label'    => $taxonomy->labels->name,
				'filterBy' => array( 'operators' => array( 'isAny', 'isAll', 'isNone' ) ),
			);
		}
	}
	return wp_admin_app_add_filters_to_fields( $fields, $post_type );
}

/**
 * Checks a view. The fields of its filters have to exist, because a list that ignores a filter shows more than it says.
 *
 * @param string $post_type The post type of the list.
 * @param mixed  $view      The view.
 * @return array|WP_Error The view, with only what is stored.
 */
function wp_admin_app_validate_view( $post_type, $view ) {
	$fields          = array_column( wp_admin_app_get_view_fields( $post_type ), null, 'id' );
	$view            = array_intersect_key( is_array( $view ) ? $view : array(), array_flip( WP_ADMIN_APP_VIEW_PROPERTIES ) );
	$filters         = is_array( $view['filters'] ?? null ) ? $view['filters'] : array();
	$view['filters'] = array();
	foreach ( $filters as $filter ) {
		if ( ! is_array( $filter ) || ! wp_admin_app_has_filter_value( $filter ) ) {
			continue;
		}
		$operators = $fields[ $filter['field'] ?? '' ]['filterBy']['operators'] ?? null;
		if ( ! $operators || ! in_array( $filter['operator'] ?? '', array( ...$operators, 'is' ), true ) ) {
			return new WP_Error( 'view_unknown_filter', __( 'This list does not have one of these filters anymore. Reload the page and try again.' ), array( 'status' => 400 ) );
		}
		// The filter of a tab is one that people can change in their own view.
		$view['filters'][] = array_intersect_key( $filter, array_flip( array( 'field', 'operator', 'value' ) ) );
	}
	return $view;
}

/**
 * Determines whether a filter has a value. Someone who has just added one is still choosing.
 *
 * @param array $filter The filter.
 * @return bool Whether it has one.
 */
function wp_admin_app_has_filter_value( $filter ) {
	return ! in_array( $filter['value'] ?? null, array( null, '', array() ), true );
}

/**
 * Returns the filters of a view that do not work, because their field or all of their values are gone. The list closes
 * then: without one of its filters, it would have more than it says, next to buttons that change all of it.
 *
 * @param array[] $filters The filters of the view.
 * @param array[] $fields  The fields of the list.
 * @param array   $labels  What the fields were called when someone saved the view, by their ID.
 * @return array[] The `field` and the `label` of each, and whether it `isSlow`.
 */
function wp_admin_app_get_missing_filters( $filters, $fields, $labels ) {
	$fields  = array_column( $fields, null, 'id' );
	$missing = array();
	foreach ( array_filter( $filters, 'wp_admin_app_has_filter_value' ) as $filter ) {
		$id    = (string) ( $filter['field'] ?? '' );
		$field = $fields[ $id ] ?? null;
		// Somebody deleted all of its categories.
		$is_gone = ! empty( $field['hasNames'] ) && ! array_intersect( (array) $filter['value'], array_column( $field['elements'], 'value' ) );
		// A tab can filter by a field that has no filter of its own.
		$is_off = $field && empty( $field['filterBy'] ) && empty( $filter['isLocked'] );
		if ( ! $field || $is_gone || $is_off ) {
			$missing[] = array(
				'field'  => $id,
				'label'  => $field['label'] ?? $labels[ $id ] ?? $id,
				// The site has too many posts for a filter by meta now.
				'isSlow' => $is_off && str_starts_with( $id, 'meta.' ),
			);
		}
	}
	return $missing;
}

/**
 * Adds the values of the taxonomies that a view filters by. The sentence about the list needs their names at once. All
 * others load when someone opens the filter.
 *
 * @param array[] $fields    The fields of the list.
 * @param array[] $filters   The filters of the view.
 * @param string  $post_type The post type.
 * @return array[] The fields.
 */
function wp_admin_app_add_names_of_filters( $fields, $filters, $post_type ) {
	$used = array_column( array_filter( $filters, 'wp_admin_app_has_filter_value' ), 'field' );
	foreach ( $fields as &$field ) {
		if ( ! empty( $field['hasElements'] ) && in_array( $field['id'], $used, true ) ) {
			$field['elements']    = wp_admin_app_get_field_elements( $post_type, $field['id'] );
			$field['hasElements'] = false;
			// Someone without posts is still a person, and not gone.
			$field['hasNames'] = 'author' !== $field['id'];
		}
	}
	return $fields;
}

/**
 * Says that a view is not there, for a link that somebody kept. It does not say whether it was deleted or belongs to
 * somebody else. The list of all posts would be more than the link promised.
 *
 * @param string $post_type The post type of the list.
 * @param bool   $is_app    Whether the app shows the list. The classic one has no saved views.
 */
function wp_admin_app_check_open_view( $post_type, $is_app ) {
	$id      = wp_admin_app_get_open_view_id();
	$is_here = $id && wp_admin_app_has_post_records( $post_type ) && wp_list_filter( wp_admin_app_get_saved_views( $post_type ), array( 'slug' => "saved-$id" ) );
	if ( ! $id || $is_here && $is_app ) {
		return;
	}
	$type       = get_post_type_object( $post_type );
	$can_switch = $is_here && 'classic' === get_user_setting( 'posts_list' );
	// The menu still shows where the list is.
	$GLOBALS['parent_file']  = wp_admin_app_get_list_file( $post_type );
	$GLOBALS['submenu_file'] = $GLOBALS['parent_file'];
	wp_die(
		sprintf(
			'<h1>%s</h1><p>%s</p><p><a href="%s">%s</a></p>',
			esc_html( $can_switch ? __( 'The classic list has no saved views' ) : __( 'This saved view is not here' ) ),
			esc_html( $can_switch ? __( 'You have chosen the classic list. To see this view, switch to the new one.' ) : __( 'Somebody deleted it, or does not share it anymore.' ) ),
			esc_url( $can_switch ? add_query_arg( 'posts_list', 'app', wp_admin_app_get_saved_view_url( $post_type, $id ) ) : wp_admin_app_post_list_url( $post_type ) ),
			esc_html( $can_switch ? __( 'Switch to the new list' ) : wp_admin_app_get_label( $type->labels->all_items, $type->labels->name ) )
		),
		'',
		array( 'response' => 404 )
	);
}

/**
 * Registers the functions of the lists for saved views.
 */
function wp_admin_app_register_view_functions() {
	foreach ( array(
		'views/save'  => 'wp_admin_app_save_view',
		'views/trash' => 'wp_admin_app_trash_view',
	) as $name => $callback ) {
		wp_register_admin_app_function(
			$name,
			array(
				'callback'            => $callback,
				'permission_callback' => static fn( $post_type ) => is_string( $post_type ) && wp_admin_app_has_post_records( $post_type ),
				// The app opens another address after it, so the answer does not need this list.
				'is_readonly'         => true,
			)
		);
	}
}
