<?php
/**
 * Admin app: the views of the lists of posts.
 *
 * The URL and the choices of the user decide which posts the list has, so WordPress works out the view
 * before it runs the query. The browser gets the result, and the layers that it is from.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Returns the status that a view of a list shows.
 *
 * @param array $entry An entry of the list of views.
 * @return string The status, or an empty string.
 */
function wp_admin_app_get_view_status( $entry ) {
	$filter = current( wp_list_filter( $entry['view']['filters'] ?? array(), array( 'field' => 'status' ) ) );
	return $filter && is_string( $filter['value'] ?? null ) ? $filter['value'] : '';
}

/**
 * Returns the view that a URL opens.
 *
 * @param array   $search The query arguments of the URL.
 * @param array[] $views  The views of the post type.
 * @return string The slug of the view.
 */
function wp_admin_app_get_active_view( $search, $views ) {
	$is_active = static fn( $view ) => ( $search['view'] ?? null ) === $view['slug'];
	if ( ! array_filter( $views, $is_active ) ) {
		$is_active = match ( true ) {
			! empty( $search['post_status'] ) => static fn( $view ) => wp_admin_app_get_view_status( $view ) === $search['post_status'],
			! empty( $search['author'] )      => static fn( $view ) => 'mine' === $view['slug'],
			default                           => '__return_false',
		};
	}
	return current( array_filter( $views, $is_active ) )['slug'] ?? 'all';
}

/**
 * Returns the URL that opens a view. It has the arguments of the classic list where that has the view too.
 *
 * @param array   $entry     The view.
 * @param array[] $views     The views of the post type.
 * @param string  $post_type The post type.
 * @return string The URL, relative to the admin.
 */
function wp_admin_app_get_view_url( $entry, $views, $post_type ) {
	$args = array_filter(
		array(
			'post_status' => wp_admin_app_get_view_status( $entry ),
			'author'      => 'mine' === $entry['slug'] ? get_current_user_id() : 0,
		)
	);
	if ( wp_admin_app_get_active_view( $args, $views ) !== $entry['slug'] ) {
		$args = array( 'view' => rawurlencode( $entry['slug'] ) );
	}
	return add_query_arg( ( 'post' === $post_type ? array() : array( 'post_type' => $post_type ) ) + $args, 'edit.php' );
}

/**
 * Returns the layers that the view of a list is made of: the columns of the classic list in the layouts of
 * the app, the open tab, and what the user changed. `getUserModifications()` in JavaScript compares with them.
 *
 * @param string     $post_type The post type.
 * @param array      $config    The configuration of its views. See wp_get_entity_view_config().
 * @param array      $columns {
 *     The columns that the default view may not have.
 *
 *     @type string[] $shown  Those that the classic list shows.
 *     @type string[] $plugin Those of plugins, and the comments column.
 * }
 * @param array|null $entry     The open tab.
 * @param array|null $persisted What the user changed.
 * @param bool       $has_form  Optional. Whether there is a form to show next to a list. Default false.
 * @return array The layers.
 */
function wp_admin_app_get_view_layers( $post_type, $config, $columns, $entry, $persisted, $has_form = false ) {
	$default         = $config['default_view'];
	$layouts         = array_map( static fn( $layout ) => (array) $layout, (array) ( $config['default_layouts'] ?? array() ) );
	$default['type'] = in_array( $default['type'] ?? '', $has_form ? array( 'grid', 'list' ) : array( 'grid' ), true ) ? $default['type'] : 'table';
	// The configuration of posts has these, unless a plugin removes them. Other post types share theirs with the site editor.
	$from_list         = 'post' === $post_type ? array() : array( ...$columns['shown'], 'date' );
	$default['fields'] = array_values( array_unique( array( ...( $default['fields'] ?? array() ), ...$from_list, ...array_intersect( $columns['shown'], $columns['plugin'] ) ) ) );

	$default_layouts = array(
		// Most posts have no image, and an empty box is only in the way.
		'table' => ( $layouts['table'] ?? array() ) + array(
			'showMedia' => false,
			// Those from before the user looked at the list, which has less room.
			'fields'    => $persisted['tableFields'] ?? $default['fields'],
		),
		'grid'  => (object) ( $layouts['grid'] ?? array() ),
	);
	// The site does not show posts in the trash, so there is no preview.
	if ( $has_form ) {
		$default_layouts['list'] = $layouts['list'] ?? array();
	} elseif ( is_post_type_viewable( $post_type ) && 'trash' !== ( $entry['slug'] ?? '' ) ) {
		$default_layouts['list'] = ( $layouts['list'] ?? array() ) + array(
			'showMedia' => true,
			'fields'    => array( 'author', 'status' ),
		);
	}
	return array(
		'defaultView'         => $default,
		'defaultLayouts'      => $default_layouts,
		'activeViewOverrides' => $entry['view'] ?? null,
		'persistedView'       => $persisted,
	);
}

/**
 * Makes the view of a list from its layers, like `resolveView()` in `@wordpress/views`.
 *
 * @param array $layers See wp_admin_app_get_view_layers().
 * @param array $search The query arguments of the URL. Only they have the page and the search.
 * @return array The view.
 */
function wp_admin_app_resolve_view( $layers, $search ) {
	$persisted = $layers['persistedView'] ?? array();
	if ( ! isset( $persisted['type'], $layers['defaultLayouts'][ $persisted['type'] ] ) ) {
		// The list has no such layout anymore.
		unset( $persisted['type'] );
	}
	$overrides = $layers['activeViewOverrides'] ?? array();
	$type      = $persisted['type'] ?? $overrides['type'] ?? $layers['defaultView']['type'];
	$view      = array();
	foreach ( array( $layers['defaultView'], (array) ( $layers['defaultLayouts'][ $type ] ?? array() ), $overrides, $persisted ) as $layer ) {
		$view = wp_admin_app_merge_views( $view, $layer );
	}

	// The filters of a tab are not the user's to change.
	$locked = wp_list_filter( $overrides['filters'] ?? array(), array( 'isLocked' => true ) );
	if ( $locked ) {
		$fields          = array_column( $locked, 'field' );
		$view['filters'] = array( ...$locked, ...array_filter( $view['filters'] ?? array(), static fn( $filter ) => ! in_array( $filter['field'], $fields, true ) ) );
	}
	return array(
		'page'   => max( 1, (int) ( $search['paged'] ?? 1 ) ),
		'search' => $search['s'] ?? '',
	) + $view;
}

/**
 * Merges a view into another one. What has names is merged by name, and a list replaces the other one.
 *
 * @param array $lower The view.
 * @param array $upper What is on top of it.
 * @return array The view.
 */
function wp_admin_app_merge_views( $lower, $upper ) {
	foreach ( $upper as $key => $value ) {
		$value         = is_object( $value ) ? (array) $value : $value;
		$current       = $lower[ $key ] ?? null;
		$has_names     = is_array( $current ) && ! array_is_list( $current ) && is_array( $value ) && ( ! $value || ! array_is_list( $value ) );
		$lower[ $key ] = $has_names ? wp_admin_app_merge_views( $current, $value ) : $value;
	}
	return $lower;
}

/**
 * Determines whether the best matches of a search come first, like in the classic list. That is the case
 * until the user picks an order.
 *
 * @param array $view    The view.
 * @param array $default The default view of the post type.
 * @return bool Whether they do.
 */
function wp_admin_app_is_sorted_by_relevance( $view, $default ) {
	return '' !== $view['search']
		&& empty( $view['showLevels'] )
		&& ( $view['sort']['field'] ?? null ) === ( $default['sort']['field'] ?? null )
		&& ( $view['sort']['direction'] ?? null ) === ( $default['sort']['direction'] ?? null );
}
