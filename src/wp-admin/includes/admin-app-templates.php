<?php
/**
 * Admin app: the lists of templates and template parts.
 *
 * Most templates are files of the theme and not posts, so they have a screen of their own,
 * `themes.php?page=templates`. The changes go through the REST API, which has the checks and
 * the hooks for them. See `gutenberg/routes/admin-templates/`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Adds the screen to the admin menu.
 */
function wp_admin_app_add_templates_page() {
	if ( ! wp_get_admin_app_screens() ) {
		return;
	}
	$is_block_theme = wp_is_block_theme();
	if ( ! $is_block_theme && ! current_theme_supports( 'block-template-parts' ) ) {
		return;
	}
	$hook = wp_register_admin_app_page(
		'templates',
		array(
			'parent'     => 'themes.php',
			'title'      => $is_block_theme ? __( 'Templates' ) : __( 'Template parts' ),
			'capability' => 'edit_theme_options',
			// Below "Themes", "Add Theme" and "Editor".
			'position'   => 3,
			'data'       => 'wp_admin_app_get_templates_screen',
			'script'     => 'wp-admin-app-templates',
		)
	);
	if ( $hook ) {
		add_action(
			"load-$hook",
			static function () {
				wp_admin_app_enqueue_plugin_modules( wp_admin_app_get_template_type() );
			}
		);
	}
}
add_action( 'admin_menu', 'wp_admin_app_add_templates_page' );

/**
 * Returns the URL of the list.
 *
 * @param string $type Optional. The post type. Default 'wp_template'.
 * @return string The URL, relative to the admin.
 */
function wp_admin_app_get_templates_url( $type = 'wp_template' ) {
	return 'themes.php?page=templates' . ( 'wp_template_part' === $type && wp_is_block_theme() ? '&type=wp_template_part' : '' );
}

/**
 * Returns the post type that the screen shows.
 *
 * @return string Either 'wp_template' or 'wp_template_part'.
 */
function wp_admin_app_get_template_type() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
	return ! wp_is_block_theme() || 'wp_template_part' === ( $_GET['type'] ?? '' ) ? 'wp_template_part' : 'wp_template';
}

/**
 * Returns what the screen shows.
 *
 * @return array The data. See `TemplatesData` in `gutenberg/routes/admin-screen/templates/types.ts`.
 */
function wp_admin_app_get_templates_screen() {
	$type        = wp_admin_app_get_template_type();
	$is_part     = 'wp_template_part' === $type;
	$labels      = get_post_type_object( $type )->labels;
	$config      = wp_get_entity_view_config( 'postType', $type );
	$preferences = get_user_meta( get_current_user_id(), $GLOBALS['wpdb']->get_blog_prefix() . 'persisted_preferences', true );
	$templates   = get_block_templates( array(), $type );
	$modules     = wp_admin_app_get_plugin_modules( $type );
	// What plugins add is about the templates as the REST API has them.
	$has_plugins = (bool) array_filter( $modules );

	$fields = array();
	foreach ( wp_get_registered_entity_fields( 'postType', $type ) as $field ) {
		$is_core     = 'core' === $field['origin']['registeredBy'];
		$has_plugins = $has_plugins || ! $is_core;
		// The other fields of core are for the editor.
		if ( ! $is_core || in_array( $field['id'], array( 'title', 'description', 'author' ), true ) ) {
			$fields[] = array_merge(
				array_intersect_key( $field, array_flip( array( 'id', 'label', 'type', 'elements', 'enableHiding', 'enableSorting', 'enableGlobalSearch', 'filterBy' ) ) ),
				$is_core && ! isset( $modules['fields'][ $field['id'] ] ) ? array() : array( 'registered' => $modules['fields'][ $field['id'] ] ?? array() )
			);
		}
	}

	$actions = array();
	foreach ( wp_get_registered_entity_actions( 'postType', $type ) as $action ) {
		if ( 'core' === $action['origin']['registeredBy'] ) {
			$actions[] = array(
				'id'           => $action['id'],
				'label'        => $action['label'],
				'supportsBulk' => ! empty( $action['supportsBulk'] ),
			);
		}
	}

	$tabs = array();
	if ( wp_is_block_theme() ) {
		$names = array(
			'wp_template'      => __( 'Templates' ),
			'wp_template_part' => __( 'Template parts' ),
		);
		foreach ( $names as $tab => $name ) {
			$tabs[] = array(
				'label'     => $name,
				'href'      => wp_admin_app_get_templates_url( $tab ),
				'count'     => null,
				'isCurrent' => $tab === $type,
			);
		}
	}

	return array(
		'tabs'           => $tabs,
		'postType'       => $type,
		'url'            => wp_admin_app_get_templates_url( $type ),
		'itemWords'      => wp_admin_app_get_item_words( $labels ),
		'labels'         => array(
			'add'      => $is_part ? __( 'Add template part' ) : __( 'Add template' ),
			'search'   => $is_part ? __( 'Search template parts' ) : __( 'Search templates' ),
			'notFound' => $labels->not_found,
		),
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
		'search'         => (object) array_filter( wp_unslash( array_intersect_key( $_GET, array_flip( array( 's', 'paged', 'area', 'author' ) ) ) ), 'is_string' ),
		'defaultView'    => $config['default_view'],
		'defaultLayouts' => $config['default_layouts'],
		'persistedView'  => $preferences['core/views'][ "dataviews-postType-$type-admin" ] ?? null,
		'fields'         => $fields,
		'actions'        => $actions,
		'pluginActions'  => wp_admin_app_get_plugin_actions( $type, $modules['actions'] ),
		'headerActions'  => wp_admin_app_get_header_actions( $type ),
		'groups'         => $is_part ? array() : wp_admin_app_get_template_groups( $templates ),
		'areas'          => $is_part ? array_values( get_allowed_block_template_part_areas() ) : array(),
		'choices'        => $is_part ? array() : wp_admin_app_get_template_choices( $templates ),
		'exportUrl'      => wp_is_block_theme() && current_user_can( 'export' ) ? add_query_arg( '_wpnonce', wp_create_nonce( 'wp_rest' ), rest_url( 'wp-block-editor/v1/export' ) ) : null,
		'items'          => wp_admin_app_get_template_items( $templates, $type, $has_plugins ),
	);
}

/**
 * Returns the groups that have templates, in the order of the list.
 *
 * @param WP_Block_Template[] $templates The templates.
 * @return array[] The `name` and the `label` of each group.
 */
function wp_admin_app_get_template_groups( $templates ) {
	$groups = array();
	foreach ( $templates as $template ) {
		$group                    = wp_get_block_template_group( $template );
		$groups[ $group['name'] ] = $group;
	}
	// The registered ones have an order. What plugins and post types have on their own is before the last one.
	$order = array_keys( wp_get_block_template_groups() );
	$last  = count( $order ) - 1;
	$place = static function ( $group ) use ( $order, $last ) {
		$index = array_search( $group['name'], $order, true );
		return false === $index ? $last - 0.5 : $index;
	};
	usort( $groups, static fn( $a, $b ) => array( $place( $a ), $a['label'] ) <=> array( $place( $b ), $b['label'] ) );
	return $groups;
}

/**
 * Returns the templates for the list.
 *
 * @param WP_Block_Template[] $templates    The templates.
 * @param string              $type         The post type.
 * @param bool                $with_records Whether a plugin needs the templates as the REST API has them.
 * @return array[] The templates.
 */
function wp_admin_app_get_template_items( $templates, $type, $with_records ) {
	$records = array();
	if ( $with_records ) {
		$response = wp_admin_app_request_template( 'GET', $type, '', array( 'context' => 'edit' ) );
		$records  = is_wp_error( $response ) ? array() : array_column( $response, null, 'id' );
	}

	$items = array();
	foreach ( $templates as $template ) {
		$revisions = $template->wp_id ? wp_get_latest_revision_id_and_total_count( $template->wp_id ) : null;
		$revisions = is_array( $revisions ) && $revisions['count'] > 1 ? array(
			'count' => $revisions['count'],
			'id'    => $revisions['latest_id'],
		) : null;
		/** This filter is documented in wp-includes/post-template.php */
		$title   = $template->wp_id ? apply_filters( 'the_title', $template->title, $template->wp_id ) : $template->title;
		$author  = WP_REST_Templates_Controller::get_wp_templates_author_text_field( $template );
		$items[] = array(
			'id'           => $template->id,
			'title'        => html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES, 'UTF-8' ),
			'description'  => (string) $template->description,
			'author'       => $author,
			'isFromTheme'  => wp_get_theme( $template->theme )->get( 'Name' ) === $author,
			'area'         => (string) $template->area,
			'slug'         => (string) $template->slug,
			'group'        => 'wp_template' === $type ? wp_get_block_template_group( $template )['name'] : '',
			'isHomepage'   => 'wp_template' === $type && wp_is_homepage_block_template( $template, $templates ),
			'isCustomized' => 'custom' === $template->source && ( $template->has_theme_file || ! empty( $template->plugin ) ),
			'preview'      => wp_get_block_template_preview_url( $template ),
			'revisions'    => $revisions,
			'actions'      => wp_admin_app_get_available_template_actions( $template, (bool) $revisions ),
			'record'       => $records[ $template->id ] ?? null,
		);
	}
	return $items;
}

/**
 * Returns the actions of core that are possible for a template.
 *
 * @param WP_Block_Template $template      The template.
 * @param bool              $has_revisions Optional. Whether it has revisions to look at. Default false.
 * @return string[] The IDs of the actions.
 */
function wp_admin_app_get_available_template_actions( $template, $has_revisions = false ) {
	$is_part   = 'wp_template_part' === $template->type;
	$is_saved  = 'custom' === $template->source;
	$has_other = $template->has_theme_file || ( ! $is_part && ! empty( $template->plugin ) );
	return array_keys(
		array_filter(
			array(
				'view-post-revisions'     => $has_revisions,
				'duplicate-template-part' => $is_part,
				'rename-post'             => $is_saved && ! $has_other && ( $is_part || $template->is_custom ),
				'reset-post'              => $is_saved && $has_other,
				'delete-post'             => $is_saved && ! $has_other,
			)
		)
	);
}

/**
 * Sends a request for templates to the REST API, which checks and does everything else.
 *
 * @param string $method The method.
 * @param string $type   The post type.
 * @param string $id     The ID of the template, or an empty string.
 * @param array  $params The parameters.
 * @return array|WP_Error The answer.
 */
function wp_admin_app_request_template( $method, $type, $id, $params ) {
	$request = new WP_REST_Request( $method, rest_get_route_for_post_type_items( $type ) . ( $id ? "/$id" : '' ) );
	if ( 'POST' === $method ) {
		$request->set_body_params( $params );
	} else {
		$request->set_query_params( $params );
	}
	$response = rest_do_request( $request );
	return $response->is_error() ? $response->as_error() : $response->get_data();
}

/**
 * Runs an action of core on templates.
 *
 * @param string   $type   The post type.
 * @param string   $action The ID of the action.
 * @param string[] $ids    The IDs of the templates.
 * @param mixed    $value  The new name.
 * @return array The number of templates that were `done`, and the messages in `errors`.
 */
function wp_admin_app_run_template_action( $type, $action, $ids, $value = null ) {
	$done   = 0;
	$errors = array();
	foreach ( array_filter( (array) $ids, 'is_string' ) as $id ) {
		$template = get_block_template( $id, $type );
		if ( ! $template || ! in_array( $action, wp_admin_app_get_available_template_actions( $template ), true ) ) {
			$errors[] = __( 'Sorry, you are not allowed to do that.' );
			continue;
		}
		if ( 'rename-post' === $action ) {
			$result = wp_admin_app_request_template( 'POST', $type, $id, array( 'title' => (string) $value ) );
		} elseif ( in_array( $action, array( 'reset-post', 'delete-post' ), true ) ) {
			// Without its post, the template is the file of the theme or the plugin again.
			$result = wp_admin_app_request_template( 'DELETE', $type, $id, array( 'force' => true ) );
		} else {
			$result = new WP_Error( 'unknown_action', __( 'An error occurred. Please try again.' ) );
		}
		if ( is_wp_error( $result ) ) {
			$errors[] = $result->get_error_message();
		} else {
			++$done;
		}
	}
	return array(
		'done'   => $done,
		'errors' => array_values( array_unique( $errors ) ),
	);
}

/**
 * Creates a template or a template part.
 *
 * @param string $type     The post type.
 * @param array  $template {
 *     The template.
 *
 *     @type string $title       The title.
 *     @type string $slug        Optional. The slug, for a kind of page. Default made from the title, which makes a
 *                               custom template.
 *     @type string $description Optional. The description.
 *     @type string $area        Optional. The area of a template part.
 *     @type string $copy        Optional. The ID of the template part to copy.
 * }
 * @return array|WP_Error The `id` and the `title` of the new template, or an error.
 */
function wp_admin_app_create_template( $type, $template ) {
	$template = array_filter( (array) $template, 'is_string' ) + array( 'title' => '' );
	$is_part  = 'wp_template_part' === $type;
	$title    = trim( $template['title'] );
	$params   = array_intersect_key( $template, array_flip( array( 'description', 'area' ) ) );
	if ( isset( $template['slug'] ) ) {
		$params['slug']             = $template['slug'];
		$params['is_wp_suggestion'] = true;
	} else {
		if ( $is_part ) {
			// Several template parts with the same name are hard to tell apart.
			$titles = array_map( 'mb_strtolower', wp_list_pluck( get_block_templates( array(), $type ), 'title' ) );
			$name   = $title;
			for ( $number = 2; in_array( mb_strtolower( $title ), $titles, true ); $number++ ) {
				$title = "$name $number";
			}
		}
		// The REST API only takes Latin letters.
		$slug           = preg_replace( '/%[a-f0-9]{2}|[^\w-]+/', '', sanitize_title( $title ) );
		$params['slug'] = $slug ? $slug : ( $is_part ? 'wp-custom-part' : 'wp-custom-template' );
	}
	$params['title'] = $title;
	if ( isset( $template['copy'] ) ) {
		$original          = get_block_template( $template['copy'], $type );
		$params['content'] = $original ? $original->content : '';
	}
	if ( ! $is_part ) {
		$params['status'] = 'publish';
	}

	$result = wp_admin_app_request_template( 'POST', $type, '', $params );
	return is_wp_error( $result ) ? $result : array(
		'id'    => $result['id'],
		'title' => $result['title']['raw'],
	);
}

/**
 * Returns what a new template can be for.
 *
 * @param WP_Block_Template[] $templates The templates that exist.
 * @return array[] {
 *     The kinds of pages, in the order of the list.
 *
 *     @type string     $slug        The slug of the template.
 *     @type string     $title       The title.
 *     @type string     $description The description.
 *     @type bool       $exists      Whether there is a template for all of these pages.
 *     @type array|null $items       What to show when one of them can have its own template: the `type` ('post',
 *                                   'term' or 'user') and `name` for wp_admin_app_search_template_items(), and the
 *                                   labels `singular`, `all`, `search` and `notFound`.
 * }
 */
function wp_admin_app_get_template_choices( $templates ) {
	$existing = wp_list_pluck( $templates, 'slug' );
	$defaults = get_default_block_template_types();
	$choices  = array();
	foreach ( array( 'front-page', 'home', 'single', 'page', 'index', 'archive', 'author', 'category', 'date', 'tag', 'search', '404' ) as $slug ) {
		if ( isset( $defaults[ $slug ] ) ) {
			$choices[ $slug ] = array( 'items' => null ) + $defaults[ $slug ];
		}
	}

	$get_names  = static function ( $objects ) {
		return array_count_values(
			array_map(
				static function ( $item ) {
					return mb_strtolower( $item->labels->template_name ?? $item->labels->singular_name );
				},
				array_values( $objects )
			)
		);
	};
	$get_labels = static function ( $labels ) {
		return array(
			'singular' => $labels->singular_name,
			'all'      => $labels->all_items,
			'search'   => $labels->search_items,
			'notFound' => $labels->not_found,
		);
	};

	$post_types = array_filter( get_post_types( array( 'show_in_rest' => true ), 'objects' ), 'is_post_type_viewable' );
	unset( $post_types['attachment'] );
	$names = $get_names( $post_types );
	foreach ( $post_types as $name => $post_type ) {
		$singular = $post_type->labels->singular_name;
		if ( $post_type->has_archive ) {
			$choices[ "archive-$name" ] = array(
				'title'       => $names[ mb_strtolower( $post_type->labels->template_name ?? $singular ) ] > 1
					/* translators: 1: Name of the post type e.g: "Post"; 2: Slug of the post type e.g: "book". */
					? sprintf( __( 'Archive: %1$s (%2$s)' ), $singular, $name )
					/* translators: %s: Name of the post type e.g: "Post". */
					: sprintf( __( 'Archive: %s' ), $singular ),
				/* translators: %s: Name of the post type e.g: "Post". */
				'description' => sprintf( __( 'Displays an archive with the latest posts of type: %s.' ), $singular ),
				'items'       => null,
			);
		}
	}
	foreach ( $post_types as $name => $post_type ) {
		$labels = $post_type->labels;
		$slug   = 'page' === $name ? 'page' : "single-$name";
		/* translators: %s: Name of the post type e.g: "Post". */
		$title = $labels->template_name ?? sprintf( __( 'Single item: %s' ), $labels->singular_name );
		if ( $names[ mb_strtolower( $labels->template_name ?? $labels->singular_name ) ] > 1 ) {
			/* translators: 1: Name of the template e.g: "Single Item: Post". 2: Slug of the post type e.g: "book". */
			$title = sprintf( _x( '%1$s (%2$s)', 'post type menu label' ), $title, $name );
		}
		$choices[ $slug ]          = ( $choices[ $slug ] ?? array() ) + array(
			'title'       => $title,
			/* translators: %s: Name of the post type e.g: "Post". */
			'description' => sprintf( __( 'Displays a single item: %s.' ), $labels->singular_name ),
		);
		$choices[ $slug ]['items'] = get_posts(
			array(
				'post_type'   => $name,
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		) ? array(
			'type' => 'post',
			'name' => $name,
		) + $get_labels( $labels ) : null;
	}

	$taxonomies = array_filter( get_taxonomies( array( 'show_in_rest' => true ), 'objects' ), 'is_taxonomy_viewable' );
	$names      = $get_names( $taxonomies );
	foreach ( $taxonomies as $name => $taxonomy ) {
		$labels = $taxonomy->labels;
		$slug   = wp_admin_app_get_template_prefix( 'term', $name );
		$title  = $labels->template_name ?? $labels->singular_name;
		if ( $names[ mb_strtolower( $title ) ] > 1 ) {
			/* translators: 1: Name of the template e.g: "Products by Category". 2: Slug of the taxonomy e.g: "product_cat". */
			$title = sprintf( _x( '%1$s (%2$s)', 'taxonomy template menu label' ), $title, $name );
		}
		$choices[ $slug ]          = ( $choices[ $slug ] ?? array() ) + array(
			'title'       => $title,
			/* translators: %s: Name of the taxonomy e.g: "Product Categories". */
			'description' => sprintf( __( 'Displays taxonomy: %s.' ), $labels->singular_name ),
		);
		$choices[ $slug ]['items'] = get_terms(
			array(
				'taxonomy'   => $name,
				'number'     => 1,
				'fields'     => 'ids',
				'hide_empty' => false,
			)
		) ? array(
			'type' => 'term',
			'name' => $name,
		) + $get_labels( $labels ) : null;
	}

	if ( isset( $choices['author'] ) ) {
		$choices['author']['items'] = array(
			'type'     => 'user',
			'name'     => 'user',
			'singular' => __( 'Author' ),
			'all'      => __( 'All authors' ),
			'search'   => __( 'Search authors' ),
			'notFound' => __( 'No authors found.' ),
		);
	}

	$result = array();
	foreach ( $choices as $slug => $choice ) {
		$exists = in_array( (string) $slug, $existing, true );
		if ( ! $exists || $choice['items'] ) {
			$result[] = array(
				'slug'   => (string) $slug,
				'exists' => $exists,
			) + $choice;
		}
	}
	return $result;
}

/**
 * Returns the slug of the template for all items of a kind. The one for a single item starts with it.
 *
 * @param string $type Either 'post', 'term' or 'user'.
 * @param string $name The name of the post type or the taxonomy.
 * @return string The slug.
 */
function wp_admin_app_get_template_prefix( $type, $name ) {
	if ( 'user' === $type ) {
		return 'author';
	}
	if ( 'term' === $type ) {
		$prefixes = array(
			'category' => 'category',
			'post_tag' => 'tag',
		);
		return $prefixes[ $name ] ?? "taxonomy-$name";
	}
	return 'page' === $name ? 'page' : "single-$name";
}

/**
 * Searches for a post, a term or a user that a new template can be for.
 *
 * @param string $type   Either 'post', 'term' or 'user'.
 * @param string $name   The name of the post type or the taxonomy.
 * @param string $search The search.
 * @return array[] The `title` and `link` of each item, and the `template` for wp_admin_app_create_template().
 */
function wp_admin_app_search_template_items( $type, $name, $search ) {
	$search = trim( (string) $search );
	$items  = array();
	if ( 'post' === $type && is_post_type_viewable( $name ) ) {
		$posts = get_posts(
			array(
				'post_type'   => $name,
				's'           => $search,
				'numberposts' => 20,
				'orderby'     => $search ? 'relevance' : 'modified',
			)
		);
		foreach ( $posts as $post ) {
			$items[] = array( $post->post_name, html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' ), get_permalink( $post ) );
		}
	} elseif ( 'term' === $type && is_taxonomy_viewable( $name ) ) {
		$terms = get_terms(
			array(
				'taxonomy'   => $name,
				'search'     => $search,
				'number'     => 20,
				'hide_empty' => false,
				'orderby'    => $search ? 'name' : 'count',
				'order'      => $search ? 'ASC' : 'DESC',
			)
		);
		foreach ( $terms as $term ) {
			$items[] = array( $term->slug, html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ), get_term_link( $term ) );
		}
	} elseif ( 'user' === $type ) {
		$users = get_users(
			array(
				'capability' => 'edit_posts',
				'number'     => 20,
				'orderby'    => 'display_name',
				'search'     => $search ? "*$search*" : '',
			)
		);
		foreach ( $users as $user ) {
			$items[] = array( $user->user_nicename, $user->display_name, get_author_posts_url( $user->ID ) );
		}
	}

	$prefix   = wp_admin_app_get_template_prefix( $type, $name );
	$existing = wp_list_pluck( get_block_templates(), 'slug' );
	$result   = array();
	foreach ( $items as list( $slug, $title, $link ) ) {
		// The database keeps other letters than Latin ones encoded, and can cut a long slug in the middle of one.
		$slug = "$prefix-" . rawurldecode( $slug );
		if ( ! in_array( $slug, $existing, true ) ) {
			$result[] = array(
				'title'    => $title,
				'link'     => rawurldecode( $link ),
				'template' => array(
					'slug'  => $slug,
					/* translators: %s: Name of the author e.g: "Admin". */
					'title' => 'user' === $type ? sprintf( __( 'Author: %s' ), $title ) : $slug,
				),
			);
		}
	}
	return $result;
}

/**
 * Registers the functions that the screen calls. See `gutenberg/routes/admin-screen/templates/functions.ts`.
 */
function wp_admin_app_register_template_functions() {
	$can_edit = static fn( $type ) => in_array( $type, array( 'wp_template', 'wp_template_part' ), true ) && current_user_can( 'edit_theme_options' );
	wp_register_admin_app_function(
		'templates/run-action',
		array(
			'callback'            => 'wp_admin_app_run_template_action',
			'permission_callback' => $can_edit,
		)
	);
	wp_register_admin_app_function(
		'templates/create',
		array(
			'callback'            => 'wp_admin_app_create_template',
			'permission_callback' => $can_edit,
		)
	);
	wp_register_admin_app_function(
		'templates/search-items',
		array(
			'callback'            => 'wp_admin_app_search_template_items',
			'permission_callback' => static fn() => current_user_can( 'edit_theme_options' ),
			'is_readonly'         => true,
		)
	);
}
add_action( 'admin_init', 'wp_admin_app_register_template_functions' );
