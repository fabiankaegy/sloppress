<?php
/**
 * Groups of block templates by what they are for, and names that people know.
 *
 * The group comes from the slug of a template, so nobody has to sort anything.
 *
 * @package WordPress
 */

/**
 * Registers a group of templates, for example for the events of a plugin.
 *
 * The templates that a plugin registers with register_block_template() have a group with the name of the
 * plugin already. This is for another name, for more than one group, or for templates that are in themes.
 * The name of a group of core, such as `blog`, replaces that one.
 *
 * @param string $name The name, with a prefix, such as `my-plugin/events`.
 * @param array  $args {
 *     The group.
 *
 *     @type string   $label The label.
 *     @type string[] $slugs The slugs of the templates. `single-event` is also for `single-event-<slug>`. When
 *                           several groups have a slug, the longest one counts.
 * }
 */
function wp_register_block_template_group( $name, $args ) {
	$GLOBALS['wp_block_template_groups'][ $name ] = $args;
}

/**
 * Unregisters a group of templates. Its templates go to the group that they would be in without it.
 *
 * @param string $name The name of the group.
 */
function wp_unregister_block_template_group( $name ) {
	$GLOBALS['wp_block_template_groups'][ $name ] = null;
}

/**
 * Returns the registered groups of templates.
 *
 * @global array[] $wp_block_template_groups The groups that plugins registered. One that was unregistered is null.
 *
 * @return array[] The `label` and the `slugs` of each group, by name. The one for all others is last.
 */
function wp_get_block_template_groups() {
	$own    = $GLOBALS['wp_block_template_groups'] ?? array();
	$groups = array(
		'pages' => array(
			'label' => __( 'Pages' ),
			'slugs' => array( 'front-page', 'page', 'privacy-policy', 'search', '404' ),
		),
		'blog'  => array(
			'label' => _x( 'Blog', 'group of templates' ),
			'slugs' => array( 'home', 'single', 'single-post', 'archive', 'author', 'category', 'tag', 'date', 'taxonomy-post_format' ),
		),
	);
	$last   = array(
		'general' => array(
			'label' => _x( 'General', 'group of templates' ),
			'slugs' => array( 'index', 'singular', 'attachment', 'taxonomy' ),
		),
	);
	return array_filter( array_merge( $groups, array_diff_key( $own, $last ), array_merge( $last, array_intersect_key( $own, $last ) ) ) );
}

/**
 * Returns the group of a template.
 *
 * @param WP_Block_Template $template The template.
 * @return array The `name` and the `label` of the group.
 */
function wp_get_block_template_group( $template ) {
	$groups = wp_get_block_template_groups();
	$slug   = (string) $template->slug;
	$found  = '';
	$length = 0;
	foreach ( $groups as $name => $group ) {
		foreach ( $group['slugs'] ?? array() as $start ) {
			if ( strlen( $start ) > $length && ( $slug === $start || str_starts_with( $slug, "$start-" ) ) ) {
				$found  = $name;
				$length = strlen( $start );
			}
		}
	}
	// What only a part of the slug says is less than what the template says about itself.
	$is_exact = $found && in_array( $slug, $groups[ $found ]['slugs'], true );
	$is_core  = in_array( $found, array( '', 'pages', 'blog', 'general' ), true );

	if ( ! $is_exact && $is_core ) {
		if ( ! empty( $template->plugin ) ) {
			return array(
				'name'  => "plugin:$template->plugin",
				'label' => WP_REST_Templates_Controller::get_wp_templates_author_text_field( $template ),
			);
		}
		if ( $template->is_custom ) {
			// Someone picks these for a page or a post.
			$found = array( 'post' ) === $template->post_types ? 'blog' : 'pages';
		} else {
			$type = _wp_get_block_template_post_type( $slug );
			if ( $type ) {
				return array(
					'name'  => "type:$type->name",
					'label' => $type->labels->name,
				);
			}
		}
	}
	$found = isset( $groups[ $found ] ) ? $found : 'general';
	return array(
		'name'  => $found,
		'label' => $groups[ $found ]['label'] ?? _x( 'General', 'group of templates' ),
	);
}

/**
 * Returns the post type of a plugin that a template is for.
 *
 * @access private
 *
 * @param string $slug The slug of the template, such as `archive-event` or `taxonomy-event_kind-concert`.
 * @return WP_Post_Type|null The post type, or null if it is for one of core, or for none.
 */
function _wp_get_block_template_post_type( $slug ) {
	list( $kind, $name ) = explode( '-', $slug, 2 ) + array( 1 => '' );

	$names = array();
	if ( 'taxonomy' === $kind ) {
		foreach ( get_taxonomies( array( '_builtin' => false ), 'objects' ) as $taxonomy ) {
			$names[ $taxonomy->name ] = $taxonomy->object_type[0] ?? '';
		}
	} elseif ( in_array( $kind, array( 'single', 'archive' ), true ) ) {
		$names = get_post_types( array( '_builtin' => false ) );
	}
	// The names can have hyphens too, so the longest one counts.
	uksort( $names, static fn( $a, $b ) => strlen( $b ) - strlen( $a ) );
	foreach ( $names as $candidate => $post_type ) {
		if ( $name === $candidate || str_starts_with( $name, "$candidate-" ) ) {
			$type = get_post_type_object( $post_type );
			return $type && ! $type->_builtin ? $type : null;
		}
	}
	return null;
}

/**
 * Determines whether a template shows the homepage right now.
 *
 * @param WP_Block_Template   $template  The template.
 * @param WP_Block_Template[] $templates All templates.
 * @return bool Whether visitors see it on the homepage.
 */
function wp_is_homepage_block_template( $template, $templates ) {
	$slugs = array( 'front-page' );
	if ( 'page' === get_option( 'show_on_front' ) && get_option( 'page_on_front' ) ) {
		$page    = (int) get_option( 'page_on_front' );
		$slugs[] = (string) get_page_template_slug( $page );
		$slugs[] = 'page-' . get_post_field( 'post_name', $page );
		$slugs[] = "page-$page";
		$slugs[] = 'page';
		$slugs[] = 'singular';
	} else {
		$slugs[] = 'home';
	}
	$slugs[]  = 'index';
	$existing = array_intersect( $slugs, wp_list_pluck( $templates, 'slug' ) );
	return $existing && reset( $existing ) === $template->slug;
}

/**
 * Gives the templates of the hierarchy names that people know. The slugs stay the same.
 *
 * @param array[] $types The kinds of templates, by slug. See get_default_block_template_types().
 * @return array[] The kinds of templates.
 */
function wp_name_block_template_types( $types ) {
	/** This filter is documented in wp-admin/includes/admin-app-screens.php */
	if ( ! apply_filters( 'admin_app_screens', array( 'index.php' => array() ) ) ) {
		// Upstream's tests turn off the app, and look for the old names.
		return $types;
	}
	$names = array(
		'front-page' => array( __( 'Homepage' ), __( 'Your homepage, whether it shows the latest posts or a page.' ) ),
		'home'       => array( __( 'Latest posts' ), __( 'The latest posts, on the homepage or on the page for posts.' ) ),
		'404'        => array( __( 'Page not found' ), __( 'What visitors see when an address does not exist, such as after a dead link.' ) ),
		'index'      => array( __( 'Everything else' ), __( 'Everything that has no template of its own.' ) ),
	);
	foreach ( array_intersect_key( $names, $types ) as $slug => $name ) {
		$types[ $slug ] = array(
			'title'       => $name[0],
			'description' => $name[1],
		);
	}
	return $types;
}
add_filter( 'default_template_types', 'wp_name_block_template_types', 1 );
