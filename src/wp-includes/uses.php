<?php
/**
 * Functions that tell where something shared is used, such as a pattern or an image.
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * Tells where a template, template part, pattern, menu, file of the media library, or site fact is used.
 *
 * Call this before you change or delete one of them. It looks at the content of all posts, at the files of the
 * active theme, at block widgets, and at the settings of the site.
 *
 * The result never says that something is not used, because plugins can use it in ways that nobody can see from
 * outside. When there are no uses, it looks for signs of others, in custom fields, shortcodes, blocks of
 * plugins, the PHP files of the active theme, inactive themes, and the trash. That takes longer.
 *
 * The numbers have everything, but the names only what the current user can read.
 *
 * @since 7.3.0
 *
 * @param string     $type The post type: `wp_template`, `wp_template_part`, `wp_block`, `wp_navigation`, or
 *                         `attachment`. Or `nav_menu` for a classic menu, and `site_fact`.
 * @param int|string $id   The ID. For templates and template parts, it is `theme//slug`. For a pattern from a
 *                         file, it is the slug, and for a site fact, the key.
 * @param array      $args {
 *     Optional. An array of arguments.
 *
 *     @type int  $page              Which page of the names to return. Default 1.
 *     @type int  $per_page          How many names to return. Default 20.
 *     @type bool $check_permissions Whether to leave out names that the current user can't read. Default true.
 * }
 * @return array|WP_Error {
 *     Where it is used, or an error if the type or the ID is wrong.
 *
 *     @type string      $state    `used`, `maybe` if there are only signs of a use, `none` if there are none, or
 *                                 `counting` if there are none so far, but not all content is counted.
 *     @type string      $message  The same in a sentence.
 *     @type string      $where    Only the numbers, such as "3 pages, 7 posts, and 1 template part". Empty if there
 *                                 are none.
 *     @type int         $total    How many places use it.
 *     @type int[]       $counts   The number of places for each type. The types are post types, `widget`,
 *                                 `setting`, and `menu_location`.
 *     @type string|null $rule     For a template that WordPress chooses on its own, what it is for.
 *     @type array[]     $items    The places, each with `type`, `id`, `title`, and `url`, which is where the current
 *                                 user can edit it, or null.
 *     @type array[]     $maybe    Signs of uses, each with the same and a `reason`. The title is null if the current
 *                                 user can't read it.
 *     @type bool        $complete Whether all content is counted.
 * }
 */
function wp_get_uses( string $type, $id, array $args = array() ) {
	$args = wp_parse_args(
		$args,
		array(
			'page'              => 1,
			'per_page'          => 20,
			'check_permissions' => true,
		)
	);
	$keys = _wp_get_use_keys( $type, $id );
	if ( ! $keys ) {
		return new WP_Error( 'uses_not_found', __( 'There is no such template, template part, pattern, menu, file, or site fact.' ), array( 'status' => 404 ) );
	}

	$counted = _wp_count_uses( $type, $id, $keys );
	$places  = $counted['places'];
	$total   = array_sum( $counted['counts'] );
	$maybe   = $total || null !== $counted['rule'] ? array() : _wp_get_possible_uses( $type, $id, $keys, $counted );

	// Places that are not only posts come first.
	$offset = max( 0, ( $args['page'] - 1 ) * $args['per_page'] );
	$items  = array_slice( $places, $offset, $args['per_page'] );
	$posts  = WP_Uses_Index::find(
		$keys,
		array_keys( array_diff_key( $counted['counts'], array_flip( _wp_get_theme_use_types() ) ) ),
		false,
		$args['per_page'] - count( $items ),
		max( 0, $offset - count( $places ) )
	);
	_prime_post_caches( $posts, false, false );
	array_push( $items, ...array_map( '_wp_get_post_as_use', $posts ) );

	if ( $args['check_permissions'] ) {
		$items = array_filter( $items, '_wp_current_user_can_read_use' );
		foreach ( $maybe as &$sign ) {
			if ( ! _wp_current_user_can_read_use( $sign ) ) {
				$sign['id']    = null;
				$sign['title'] = null;
			}
		}
		unset( $sign );
	}
	foreach ( array( &$items, &$maybe ) as &$list ) {
		foreach ( $list as &$place ) {
			$place['url'] = _wp_get_use_url( $place );
		}
		unset( $place );
	}
	unset( $list );

	$complete = WP_Uses_Index::is_complete();
	if ( $total || null !== $counted['rule'] ) {
		$state = 'used';
	} elseif ( $maybe ) {
		$state = 'maybe';
	} else {
		$state = $complete ? 'none' : 'counting';
	}

	return array(
		'state'    => $state,
		'message'  => 'used' === $state ? _wp_fill_sentence(
			/* translators: %s: List of places, such as "3 pages, 1 template". */
			__( 'Used by: %s.' ),
			'Used by: %s.',
			static fn() => _wp_get_uses_message( $state, 'wp_template' === $type ? array( 'rule' => _wp_get_template_rule( (string) $id ) ) + $counted : $counted, $complete )
		) : _wp_get_uses_message( $state, $counted, $complete ),
		'where'    => _wp_fill_sentence(
			/* translators: %s: List of places, such as "3 pages, 7 posts, and 1 template part". */
			__( 'It disappears from %s.' ),
			'It disappears from %s.',
			static fn() => wp_sprintf( '%l', array_map( '_wp_get_use_count_label', array_keys( $counted['counts'] ), $counted['counts'] ) )
		),
		'total'    => $total,
		'counts'   => $counted['counts'],
		'rule'     => $counted['rule'],
		'items'    => array_values( $items ),
		'maybe'    => $maybe,
		'complete' => $complete,
	);
}

/**
 * Returns the keys under which the uses of something are in the index.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string     $type The type of the thing.
 * @param int|string $id   Its ID.
 * @return string[] The keys. Empty if the thing does not exist.
 */
function _wp_get_use_keys( string $type, $id ): array {
	switch ( $type ) {
		case 'wp_template':
		case 'wp_template_part':
			list( $theme, $slug ) = explode( '//', (string) $id, 2 ) + array( '', '' );
			if ( '' === $slug || ! get_block_template( (string) $id, $type ) ) {
				return array();
			}
			if ( 'wp_template' === $type ) {
				return array( "template:$slug" );
			}
			// A template part without a theme is the one of the active theme.
			return get_stylesheet() === $theme ? array( "part:$id", "part:$slug" ) : array( "part:$id" );

		case 'wp_block':
			$is_slug = ! is_numeric( $id );
			$copy    = $is_slug ? wp_get_synced_pattern_copy( (string) $id ) : get_post( (int) $id );
			if ( $copy ? 'wp_block' !== $copy->post_type : ( ! $is_slug || ! WP_Block_Patterns_Registry::get_instance()->is_registered( $id ) ) ) {
				return array();
			}
			$slug = $is_slug ? (string) $id : (string) get_post_meta( $copy->ID, '_wp_pattern_slug', true );
			return array_merge( $copy ? array( "pattern:$copy->ID" ) : array(), '' === $slug ? array() : array( "pattern:$slug" ) );

		case 'wp_navigation':
			$menu = get_post( (int) $id );
			if ( ! $menu || 'wp_navigation' !== $menu->post_type ) {
				return array();
			}
			// A navigation without a menu shows the newest one. See WP_Navigation_Fallback.
			$newest = get_posts(
				array(
					'post_type'   => 'wp_navigation',
					'post_status' => 'publish',
					'numberposts' => 1,
					'fields'      => 'ids',
				)
			);
			return array_merge( array( "menu:$menu->ID" ), array( $menu->ID ) === $newest ? array( 'menu:fallback' ) : array() );

		case 'nav_menu':
			return wp_get_nav_menu_object( (int) $id ) ? array( 'classic-menu:' . (int) $id ) : array();

		case 'gap':
			return wp_get_gap( $id ) ? array( "gap:$id" ) : array();

		case 'site_fact':
			return isset( wp_get_site_facts()[ $id ] ) ? array( "fact:$id" ) : array();

		case 'attachment':
			if ( 'attachment' !== get_post_type( (int) $id ) ) {
				return array();
			}
			return _wp_get_file_use_keys( (int) $id, (int) get_post( (int) $id )->post_parent, (string) get_post_meta( (int) $id, '_wp_attached_file', true ) );
	}

	return array();
}

/**
 * Returns the keys under which the uses of a file are in the index.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int    $id     The ID of the file.
 * @param int    $parent The ID of the post that it was uploaded to, or 0.
 * @param string $path   Its path in the folder for uploads.
 * @return string[] The keys.
 */
function _wp_get_file_use_keys( int $id, int $parent, string $path ): array {
	$keys = array( "file:$id" );
	if ( '' !== $path ) {
		$keys[] = WP_Uses_Finder::get_file_key( $path );
	}
	if ( $parent ) {
		$keys[] = "attached:$parent";
	}

	return $keys;
}

/**
 * Counts where something is used.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string     $type The type of the thing.
 * @param int|string $id   Its ID.
 * @param string[]   $keys Its keys in the index.
 * @return array {
 *     @type int[]       $counts The number of places for each type.
 *     @type string|null $rule   What the template is for, if WordPress chooses it on its own.
 *     @type array[]     $places All places that are not only posts, such as the files of the theme.
 *     @type array[]     $others Places that nobody sees now, such as the templates of other themes, each with a
 *                               `reason`.
 *     @type int         $trash  How many posts in the trash use it.
 * }
 */
function _wp_count_uses( string $type, $id, array $keys ): array {
	$counts = array();
	$trash  = 0;
	$themes = array();
	foreach ( WP_Uses_Index::count( $keys ) as $row ) {
		if ( 'trash' === $row->post_status ) {
			$trash += (int) $row->total;
		} elseif ( in_array( $row->post_type, _wp_get_theme_use_types(), true ) ) {
			$themes[] = $row->post_type;
		} else {
			$counts[ $row->post_type ] = ( $counts[ $row->post_type ] ?? 0 ) + (int) $row->total;
		}
	}

	// Templates, template parts, and styles only count if they belong to the active theme.
	$places = array();
	$others = array();
	foreach ( WP_Uses_Index::find( $keys, array_unique( $themes ), false, 1000 ) as $post_id ) {
		$terms = get_the_terms( $post_id, 'wp_theme' );
		$place = _wp_get_post_as_use( $post_id );
		if ( is_array( $terms ) && get_stylesheet() === $terms[0]->name ) {
			$places[] = $place;
		} else {
			$others[] = $place + array( 'reason' => __( 'It belongs to a theme that is not active.' ) );
		}
	}

	foreach ( array_merge( _wp_get_uses_in_theme(), _wp_get_uses_in_settings() ) as $place ) {
		if ( array_intersect( $keys, $place['keys'] ) ) {
			unset( $place['keys'] );
			if ( isset( $place['reason'] ) ) {
				$others[] = $place;
			} else {
				$places[] = $place;
			}
		}
	}
	foreach ( $places as $place ) {
		$counts[ $place['type'] ] = ( $counts[ $place['type'] ] ?? 0 ) + 1;
	}

	return array(
		'counts' => $counts,
		'rule'   => 'wp_template' === $type ? _wp_get_template_rule( (string) $id ) : null,
		'places' => $places,
		'others' => $others,
		'trash'  => $trash,
	);
}

/**
 * Returns the types of posts that belong to a theme.
 *
 * @since 7.3.0
 * @access private
 *
 * @return string[] The post types.
 */
function _wp_get_theme_use_types(): array {
	return array( 'wp_template', 'wp_template_part', 'wp_global_styles' );
}

/**
 * Finds what the active theme and plugins use in templates, template parts, and synced patterns that only exist
 * as files.
 *
 * They are not in the index, so that it never has to notice when a file changes. Reading them is fast enough.
 *
 * @since 7.3.0
 * @access private
 *
 * @return array[] The places, each with `type`, `id`, `title`, and the `keys` of what it uses.
 */
function _wp_get_uses_in_theme(): array {
	static $cache = array();

	// Someone who edits a template replaces its file.
	$cache_key = implode( ' ', array( get_current_blog_id(), get_stylesheet(), wp_cache_get_last_changed( 'posts' ) ) );
	if ( isset( $cache[ $cache_key ] ) ) {
		return $cache[ $cache_key ];
	}

	$places = array();
	foreach ( array( 'wp_template', 'wp_template_part' ) as $type ) {
		foreach ( get_block_templates( array(), $type ) as $template ) {
			if ( ! $template->wp_id ) {
				$places[] = array(
					'type'  => $type,
					'id'    => $template->id,
					'title' => $template->title,
					'keys'  => _wp_find_uses_with_patterns( $template->content ),
				);
			}
		}
	}

	// A pattern that someone edited is a post, except for a copy that only stands in for a missing file.
	$edited = array();
	foreach ( _wp_get_synced_pattern_copies() as $copy ) {
		if ( 'publish' === $copy->post_status && ! get_post_meta( $copy->ID, '_wp_pattern_is_stand_in', true ) ) {
			$edited[] = get_post_meta( $copy->ID, '_wp_pattern_slug', true );
		}
	}
	foreach ( WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern ) {
		if ( ! empty( $pattern['synced'] ) && ! in_array( $pattern['name'], $edited, true ) ) {
			$places[] = array(
				'type'  => 'wp_block',
				'id'    => $pattern['name'],
				'title' => $pattern['title'],
				'keys'  => _wp_find_uses_with_patterns( $pattern['content'] ),
			);
		}
	}

	$cache = array( $cache_key => $places );
	return $places;
}

/**
 * Finds what content from a file uses, also through the patterns that it includes.
 *
 * Themes often have nothing but a pattern in a template part, so that the text in it can be translated.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string   $content The content.
 * @param string[] $seen    Optional. Slugs of patterns that are already included. Default empty array.
 * @return string[] The keys of what it uses.
 */
function _wp_find_uses_with_patterns( string $content, array $seen = array() ): array {
	$keys = WP_Uses_Finder::in_post( '', $content );
	foreach ( $keys as $key ) {
		$slug    = str_starts_with( $key, 'pattern:' ) ? substr( $key, strlen( 'pattern:' ) ) : '';
		$pattern = in_array( $slug, $seen, true ) ? null : WP_Block_Patterns_Registry::get_instance()->get_registered( $slug );
		if ( $pattern && empty( $pattern['synced'] ) ) {
			$seen[] = $slug;
			$keys   = array_merge( $keys, _wp_find_uses_with_patterns( $pattern['content'], $seen ) );
		}
	}

	return $keys;
}

/**
 * Finds what the settings of the site use: its logo and icon, widgets, and the places for classic menus.
 *
 * @since 7.3.0
 * @access private
 *
 * @return array[] The places, each with `type`, `id`, `title`, and the `keys` of what it uses.
 */
function _wp_get_uses_in_settings(): array {
	$places = array();
	$add    = static function ( string $type, string $id, string $title, array $keys ) use ( &$places ): void {
		$places[] = compact( 'type', 'id', 'title', 'keys' );
	};

	$add( 'setting', 'site_logo', __( 'Site Logo' ), array( 'file:' . (int) ( get_theme_mod( 'custom_logo' ) ? get_theme_mod( 'custom_logo' ) : get_option( 'site_logo' ) ) ) );
	$add( 'setting', 'site_icon', __( 'Site Icon' ), array( 'file:' . (int) get_option( 'site_icon' ) ) );
	$add( 'setting', 'header_image', __( 'Header Image' ), WP_Uses_Finder::in_post( '', (string) get_theme_mod( 'header_image' ) ) );
	$add( 'setting', 'background_image', __( 'Background Image' ), WP_Uses_Finder::in_post( '', (string) get_theme_mod( 'background_image' ) ) );

	$locations = get_registered_nav_menus();
	foreach ( get_nav_menu_locations() as $location => $menu_id ) {
		if ( isset( $locations[ $location ] ) ) {
			$add( 'menu_location', $location, $locations[ $location ], array( 'classic-menu:' . (int) $menu_id ) );
		}
	}

	foreach ( wp_get_sidebars_widgets() as $sidebar => $widgets ) {
		foreach ( is_array( $widgets ) ? $widgets : array() as $widget ) {
			list( 'id_base' => $base, 'number' => $number ) = wp_parse_widget_id( $widget ) + array( 'number' => 0 );

			$values = get_option( "widget_$base" )[ $number ] ?? array();
			if ( 'block' === $base || 'text' === $base || 'custom_html' === $base ) {
				$keys = WP_Uses_Finder::in_post( '', (string) ( $values['content'] ?? $values['text'] ?? '' ) );
			} elseif ( 'nav_menu' === $base ) {
				$keys = array( 'classic-menu:' . (int) ( $values['nav_menu'] ?? 0 ) );
			} else {
				$keys = array();
				foreach ( array_merge( array( $values['attachment_id'] ?? 0 ), wp_parse_id_list( $values['ids'] ?? array() ) ) as $file ) {
					$keys[] = 'file:' . (int) $file;
				}
			}
			if ( 'wp_inactive_widgets' !== $sidebar && is_registered_sidebar( $sidebar ) ) {
				$add( 'widget', $widget, $GLOBALS['wp_registered_sidebars'][ $sidebar ]['name'], $keys );
			} else {
				// Someone can move it back, and another theme can have its area.
				$places[] = array(
					'type'   => 'widget',
					'id'     => $widget,
					'title'  => __( 'Inactive widgets' ),
					'keys'   => $keys,
					'reason' => __( 'It is in a widget that is not active.' ),
				);
			}
		}
	}

	return $places;
}

/**
 * Tells what WordPress uses a template for, when nobody has to choose it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $id The ID of the template.
 * @return string|null What it is for, or null if people have to choose it.
 */
function _wp_get_template_rule( string $id ): ?string {
	$template = get_block_template( $id );
	if ( ! $template ) {
		return null;
	}

	switch ( $template->slug ) {
		case 'index':
			return __( 'Everything without a template of its own' );
		case 'front-page':
			return __( 'The homepage' );
		case 'home':
			return __( 'The list of posts' );
		case 'single':
			return __( 'All posts' );
		case 'page':
			return __( 'All pages' );
		case 'singular':
			return __( 'All posts and pages' );
	}

	list( $kind, $rest ) = explode( '-', $template->slug, 2 ) + array( '', '' );
	$known               = get_default_block_template_types()[ $template->slug ] ?? null;
	if ( $known ) {
		return $known['title'];
	}
	if ( ! in_array( $kind, array( 'single', 'page', 'archive', 'author', 'category', 'tag', 'taxonomy' ), true ) || '' === $rest ) {
		return null;
	}
	// Themes also name templates like this that people choose, such as `page-no-title`.
	if ( isset( wp_get_theme_data_custom_templates()[ $template->slug ] ) ) {
		return null;
	}

	$post_type = 'single' === $kind || 'archive' === $kind ? get_post_type_object( $rest ) : null;
	if ( $post_type && 'single' === $kind ) {
		/* translators: %s: The name of a post type, such as "Products". */
		return sprintf( _x( 'All of these: %s', 'post type' ), $post_type->labels->name );
	}

	/* translators: %s: The end of the address that a template is for, such as "about". */
	return sprintf( __( 'What has "%s" in its address' ), $rest );
}

/**
 * Looks for signs that something is used in a way that WordPress does not know.
 *
 * @since 7.3.0
 * @access private
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 *
 * @param string     $type    The type of the thing.
 * @param int|string $id      Its ID.
 * @param string[]   $keys    Its keys in the index.
 * @param array      $counted The result of _wp_count_uses().
 * @return array[] The places, each with `type`, `id`, `title`, and `reason`.
 */
function _wp_get_possible_uses( string $type, $id, array $keys, array $counted ): array {
	global $wpdb;

	$limit = 20;
	$signs = array();
	$add   = static function ( array $place, string $reason ) use ( &$signs ): void {
		$signs[] = $place + array( 'reason' => $reason );
	};

	array_push( $signs, ...$counted['others'] );
	if ( $counted['trash'] ) {
		foreach ( WP_Uses_Index::find( $keys, get_post_types(), true, $limit ) as $post_id ) {
			$add( _wp_get_post_as_use( $post_id ), __( 'It is in the trash.' ) );
		}
	}

	if ( is_numeric( $id ) && 'nav_menu' !== $type ) {
		foreach ( WP_Uses_Index::find( array( "maybe:$id" ), get_post_types(), false, $limit ) as $post_id ) {
			/* translators: %d: ID. */
			$add( _wp_get_post_as_use( $post_id ), sprintf( __( 'A shortcode or a block of a plugin has the number %d.' ), $id ) );
		}

		// Custom fields of plugins. The number can be alone, in a list, or in serialized data.
		foreach ( _wp_get_object_types_with_uses( $type ) as $object_type ) {
			$fields    = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT %i AS object_id, meta_key FROM %i WHERE meta_value LIKE %s AND meta_value RLIKE %s AND meta_key NOT IN ( %s, %s, %s, %s, %s ) ORDER BY %i DESC LIMIT 200',
					"{$object_type}_id",
					_get_meta_table( $object_type ),
					"%$id%",
					"(^|[^0-9]){$id}([^0-9]|$)",
					...array_merge( _wp_get_fields_without_uses(), array( 'user' === $object_type ? 'umeta_id' : 'meta_id' ) )
				)
			);
			$get_place = static fn( int $object_id ) => 'post' === $object_type ? _wp_get_post_as_use( $object_id ) : array(
				'type'  => $object_type,
				'id'    => $object_id,
				'title' => 'term' === $object_type ? (string) get_term_field( 'name', $object_id ) : (string) get_the_author_meta( 'display_name', $object_id ),
			);
			foreach ( $fields as $field ) {
				// The field plugin that most sites have keeps the kind of each field in a second one with this name.
				$is_field = str_starts_with( (string) get_metadata( $object_type, (int) $field->object_id, "_$field->meta_key", true ), 'field_' );
				if ( ! $is_field && ! _wp_can_field_have_uses( $object_type, $field->meta_key ) ) {
					continue;
				}
				/* translators: 1: Name of a custom field, 2: ID. */
				$add( $get_place( (int) $field->object_id ), sprintf( __( 'The custom field "%1$s" has the number %2$d.' ), $field->meta_key, $id ) );
				if ( count( $signs ) >= $limit ) {
					break 2;
				}
			}
			if ( 'attachment' !== $type ) {
				continue;
			}
			// Page builders keep the address of a file, in the layout of the whole page.
			foreach ( _wp_get_custom_fields_with_addresses( $object_type, (int) $id ) as $field ) {
				if ( array_intersect( $keys, WP_Uses_Finder::in_text( $field->meta_value ) ) ) {
					/* translators: %s: Name of a custom field. */
					$add( $get_place( (int) $field->object_id ), sprintf( __( 'The custom field "%s" has the address of the file.' ), $field->meta_key ) );
				}
			}
		}
	}

	foreach ( _wp_find_in_theme_php( $type, $id, $keys ) as $file ) {
		$add(
			array(
				'type'  => 'file',
				'id'    => $file,
				'title' => $file,
			),
			__( 'The PHP code of the theme mentions it.' )
		);
	}

	return array_slice( $signs, 0, $limit );
}

/**
 * Returns whose custom fields can have the ID of something.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $type The type of the thing.
 * @return string[] The types for {@see get_metadata()}.
 */
function _wp_get_object_types_with_uses( string $type ): array {
	return 'attachment' === $type ? array( 'post', 'term', 'user' ) : array( 'post', 'term' );
}

/**
 * Tells whether a custom field has a name that people give to the ID of something.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $object_type Whose field it is: `post`, `term`, or `user`.
 * @param string $name        The name of the field.
 * @return bool Whether the value can be an ID.
 */
function _wp_can_field_have_uses( string $object_type, string $name ): bool {
	return WP_Uses_Finder::can_be_id( $name ) &&
		// WordPress keeps many settings of a user there, but no files.
		( 'user' !== $object_type || preg_match( '~avatar|image|photo|picture|logo|banner|cover|attachment|media(?!_library)~i', $name ) );
}

/**
 * Finds the PHP files of the active theme that mention something.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string     $type The type of the thing.
 * @param int|string $id   Its ID.
 * @param string[]   $keys Its keys in the index.
 * @return string[] The paths of the files, in the folder for themes.
 */
function _wp_find_in_theme_php( string $type, $id, array $keys ): array {
	$names = array();
	foreach ( $keys as $key ) {
		$name = preg_replace( '~^[a-z-]+:(?:.*//)?~', '', $key );
		if ( ! is_numeric( $name ) ) {
			$names[] = '["\']' . preg_quote( $name, '~' ) . '["\']';
		}
	}
	if ( 'attachment' === $type ) {
		$names = array( preg_quote( wp_basename( (string) get_post_meta( (int) $id, '_wp_attached_file', true ) ), '~' ) );
	}
	if ( 'site_fact' === $type ) {
		// Its key is an ordinary word.
		$names = array( '\bcore/site-facts\b[^>}]*' . $names[0] );
	}
	if ( is_numeric( $id ) ) {
		// In a call or in block markup, but not as any other number.
		$names[] = '\(\s*["\']?' . (int) $id . '["\']?\s*[,)]';
		$names[] = '"(?:id|ref|mediaId)":' . (int) $id . '\b';
	}

	return array_keys( preg_grep( '~' . implode( '|', array_filter( $names ) ) . '~', _wp_get_theme_php() ) );
}

/**
 * Reads the PHP files of the active theme, apart from its patterns.
 *
 * @since 7.3.0
 * @access private
 *
 * @return array<string, string> The code of each file, by its path in the folder for themes.
 */
function _wp_get_theme_php(): array {
	// A list asks for many things at once.
	static $files = array();

	$folders   = array_unique( array( get_stylesheet_directory(), get_template_directory() ) );
	$cache_key = implode( ' ', $folders );
	if ( ! isset( $files[ $cache_key ] ) ) {
		$files = array( $cache_key => array() );
		foreach ( $folders as $folder ) {
			foreach ( wp_get_theme( basename( $folder ) )->get_files( 'php', -1 ) as $path => $file ) {
				// Patterns are blocks, and their own file always has their name.
				if ( ! str_starts_with( $path, 'patterns/' ) ) {
					$files[ $cache_key ][ basename( $folder ) . '/' . $path ] = (string) file_get_contents( $file );
				}
			}
		}
	}

	return $files[ $cache_key ];
}

/**
 * Describes a post as a place that uses something.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int $post_id The ID of the post.
 * @return array The `type`, `id`, and `title`. Templates and template parts have the ID that they have elsewhere.
 */
function _wp_get_post_as_use( int $post_id ): array {
	$post = get_post( $post_id );
	$id   = $post_id;
	if ( $post && in_array( $post->post_type, array( 'wp_template', 'wp_template_part' ), true ) ) {
		$terms = get_the_terms( $post, 'wp_theme' );
		$id    = is_array( $terms ) ? "{$terms[0]->name}//$post->post_name" : $post_id;
	}

	return array(
		'type'  => $post->post_type ?? '',
		'id'    => $id,
		'title' => html_entity_decode( get_the_title( $post ?? 0 ), ENT_QUOTES, 'UTF-8' ),
	);
}

/**
 * Tells whether the current user can read the name of a place.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $place The place, with `type` and `id`.
 * @return bool Whether the user can read it.
 */
function _wp_current_user_can_read_use( array $place ): bool {
	if ( 'term' === $place['type'] || 'user' === $place['type'] ) {
		return current_user_can( "edit_{$place['type']}", $place['id'] );
	}
	$post_type = get_post_type_object( $place['type'] );
	if ( ! $post_type ) {
		// Settings, widgets, and files of the theme.
		return current_user_can( 'edit_theme_options' );
	}

	return is_int( $place['id'] ) ? current_user_can( 'read_post', $place['id'] ) : current_user_can( $post_type->cap->read );
}

/**
 * Tells whether the current user can ask where something is used.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string     $type The type of the thing.
 * @param int|string $id   Its ID.
 * @return bool Whether the user can ask.
 */
function _wp_current_user_can_get_uses( string $type, $id ): bool {
	if ( 'wp_block' === $type || 'attachment' === $type ) {
		// That something does not exist is no secret, and a better answer than that the user can't see it.
		return current_user_can( 'edit_posts' ) && ( ! is_numeric( $id ) || ! get_post( (int) $id ) || current_user_can( 'read_post', (int) $id ) );
	}

	if ( 'gap' === $type ) {
		return current_user_can( 'edit_posts' );
	}

	return current_user_can( 'site_fact' === $type ? 'manage_options' : 'edit_theme_options' );
}

/**
 * Returns what goes into a sentence, in the language of the sentence.
 *
 * WordPress has translations for a part of it, such as "and" and "All posts". Without one for the sentence, it would be
 * in two languages.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string   $translation The translation of the sentence.
 * @param string   $sentence    The sentence in English. It is the same when there is no translation.
 * @param callable $get         Returns the text.
 * @return string The text.
 */
function _wp_fill_sentence( string $translation, string $sentence, callable $get ): string {
	if ( $translation !== $sentence || 'en_US' === determine_locale() ) {
		return $get();
	}
	$get_text   = static fn( $translation, $text ) => $text;
	$get_number = static fn( $translation, $single, $plural, $number ) => 1 === (int) $number ? $single : $plural;
	add_filter( 'gettext_default', $get_text, PHP_INT_MAX, 2 );
	add_filter( 'gettext_with_context_default', $get_text, PHP_INT_MAX, 2 );
	add_filter( 'ngettext_default', $get_number, PHP_INT_MAX, 4 );
	try {
		return $get();
	} finally {
		remove_filter( 'gettext_default', $get_text, PHP_INT_MAX );
		remove_filter( 'gettext_with_context_default', $get_text, PHP_INT_MAX );
		remove_filter( 'ngettext_default', $get_number, PHP_INT_MAX );
	}
}

/**
 * Describes where something is used in a sentence.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $state    The state, see wp_get_uses().
 * @param array  $counted  The result of _wp_count_uses().
 * @param bool   $complete Whether all content is counted.
 * @return string The sentence.
 */
function _wp_get_uses_message( string $state, array $counted, bool $complete ): string {
	switch ( $state ) {
		case 'maybe':
			return __( 'No uses found, but there are signs of some.' );
		case 'none':
			return __( 'No uses found. The code and the options of plugins were not checked.' );
		case 'counting':
			return __( 'No uses found so far. Not all content is counted yet.' );
	}

	$parts = null === $counted['rule'] ? array() : array( $counted['rule'] );
	foreach ( $counted['counts'] as $type => $count ) {
		$parts[] = _wp_get_use_count_label( $type, $count );
	}
	/* translators: Used between list items, there is a space after the comma. */
	$list = implode( __( ', ' ), $parts );
	/* translators: %s: List of places, such as "3 pages, 1 template". */
	$message = sprintf( __( 'Used by: %s.' ), $list );

	return $complete ? $message : $message . ' ' . __( 'Not all content is counted yet.' );
}

/**
 * Returns a number of places with their name, such as "3 pages".
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $type  The type of the places.
 * @param int    $count How many there are.
 * @return string The text.
 */
function _wp_get_use_count_label( string $type, int $count ): string {
	$labels = array(
		/* translators: %s: Number. */
		'post'             => _n_noop( '%s post', '%s posts' ),
		/* translators: %s: Number. */
		'page'             => _n_noop( '%s page', '%s pages' ),
		/* translators: %s: Number. */
		'wp_template'      => _n_noop( '%s template', '%s templates' ),
		/* translators: %s: Number. */
		'wp_template_part' => _n_noop( '%s template part', '%s template parts' ),
		/* translators: %s: Number. */
		'wp_block'         => _n_noop( '%s pattern', '%s patterns' ),
		/* translators: %s: Number. */
		'widget'           => _n_noop( '%s widget', '%s widgets' ),
		/* translators: %s: Number. */
		'setting'          => _n_noop( '%s setting', '%s settings' ),
		/* translators: %s: Number. */
		'menu_location'    => _n_noop( '%s menu location', '%s menu locations' ),
	);
	if ( isset( $labels[ $type ] ) ) {
		return sprintf( translate_nooped_plural( $labels[ $type ], $count ), number_format_i18n( $count ) );
	}

	if ( 'wp_navigation' === $type ) {
		// The labels of the post type are only in one language.
		$name = 1 === $count ? _x( 'Navigation Menu', 'post type singular name' ) : _x( 'Navigation Menus', 'post type general name' );
	} else {
		$post_type = get_post_type_object( $type );
		$name      = $post_type ? ( 1 === $count ? $post_type->labels->singular_name : $post_type->labels->name ) : $type;
	}

	/* translators: 1: Number, 2: Name of a post type, such as "Pages". */
	return sprintf( _x( '%1$s %2$s', 'number of posts' ), number_format_i18n( $count ), $name );
}

/**
 * Returns where the current user can edit a place that uses something.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $place The place, with `type` and `id`.
 * @return string|null The URL, or null if there is none.
 */
function _wp_get_use_url( array $place ): ?string {
	$id = $place['id'];
	if ( null === $id ) {
		return null;
	}

	switch ( $place['type'] ) {
		case 'wp_template':
		case 'wp_template_part':
			return admin_url( 'site-editor.php?p=' . rawurlencode( "/{$place['type']}/$id" ) . '&canvas=edit' );
		case 'wp_global_styles':
			return admin_url( 'site-editor.php?p=' . rawurlencode( '/styles' ) );
		case 'wp_block':
			if ( ! is_numeric( $id ) ) {
				return admin_url( 'site-editor.php?p=' . rawurlencode( "/wp_block/$id" ) . '&canvas=edit' );
			}
			break;
		case 'widget':
			return admin_url( 'widgets.php' );
		case 'menu_location':
			return admin_url( 'nav-menus.php?action=locations' );
		case 'setting':
			return 'site_icon' === $id ? admin_url( 'options-general.php' ) : null;
		case 'term':
			return get_edit_term_link( $id );
		case 'user':
			return get_edit_user_link( $id );
	}

	return is_int( $id ) ? get_edit_post_link( $id, 'raw' ) : null;
}

/**
 * Returns the custom fields that are no sign of a use, because WordPress knows what is in them.
 *
 * @since 7.3.0
 * @access private
 *
 * @return string[] The names of the fields.
 */
function _wp_get_fields_without_uses(): array {
	return array( '_edit_lock', '_edit_last', '_wp_attachment_metadata', '_wp_attached_file', '_thumbnail_id' );
}

/**
 * Returns custom fields that can have the address of an uploaded file.
 *
 * @since 7.3.0
 * @access private
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 *
 * @param string $object_type Whose fields: `post`, `term`, or `user`.
 * @param int    $file        Optional. The ID of a file, to only return fields that can have this one. Default 0.
 * @param int    $after       Optional. Only fields with a higher ID. Default 0.
 * @param int    $limit       Optional. How many fields to return. Default 200.
 * @return object[] The fields, with `id`, `object_id`, `meta_key`, and `meta_value`, by their ID.
 */
function _wp_get_custom_fields_with_addresses( string $object_type, int $file = 0, int $after = 0, int $limit = 200 ): array {
	global $wpdb;

	$folder = '%' . $wpdb->esc_like( wp_basename( wp_get_upload_dir()['baseurl'] ) ) . '%';
	$name   = '%';
	if ( $file ) {
		// The start of the name, which all sizes of an image share.
		$name = pathinfo( (string) get_post_meta( $file, '_wp_attached_file', true ), PATHINFO_FILENAME );
		$name = '%' . $wpdb->esc_like( preg_replace( '~(?:-e\d{13})?(?:-scaled|-rotated)?$~', '', $name ) ) . '%';
	}
	$column = 'user' === $object_type ? 'umeta_id' : 'meta_id';

	return $wpdb->get_results(
		$wpdb->prepare(
			'SELECT %i AS id, %i AS object_id, meta_key, meta_value FROM %i WHERE %i > %d AND meta_value LIKE %s AND meta_value LIKE %s AND meta_key NOT IN ( %s, %s, %s, %s, %s ) ORDER BY 1 LIMIT %d',
			$column,
			"{$object_type}_id",
			_get_meta_table( $object_type ),
			$column,
			$after,
			$folder,
			$name,
			...array_merge( _wp_get_fields_without_uses(), array( $limit ) )
		)
	);
}

/**
 * Finds out which numbers are in the custom fields that plugins can keep an ID in.
 *
 * The same check as in {@see _wp_get_possible_uses()}, but for a whole list at once, because the database has to read
 * all custom fields for it.
 *
 * @since 7.3.0
 * @access private
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 *
 * @param int[]  $ids  The IDs of posts.
 * @param string $type The type of the posts.
 * @return int[] Those that are in a custom field.
 */
function _wp_find_ids_in_custom_fields( array $ids, string $type ): array {
	global $wpdb;

	$found = array();
	// A pattern with thousands of numbers is slower than to look at all of them here.
	$numbers = count( $ids ) > 500 ? '[0-9]+' : implode( '|', array_map( 'intval', $ids ) );
	foreach ( $ids ? _wp_get_object_types_with_uses( $type ) : array() as $object_type ) {
		$table  = _get_meta_table( $object_type );
		$column = 'user' === $object_type ? 'umeta_id' : 'meta_id';
		$fields = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM %i WHERE meta_value <> ''", $table ) );
		$names  = array_flip( $fields );
		$fields = array_filter(
			array_diff( $fields, _wp_get_fields_without_uses() ),
			static fn( $field ) => _wp_can_field_have_uses( $object_type, $field ) ||
				( isset( $names[ "_$field" ] ) && str_starts_with( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT meta_value FROM %i WHERE meta_key = %s LIMIT 1', $table, "_$field" ) ), 'field_' ) )
		);
		if ( ! $fields ) {
			continue;
		}

		$limit = 5000;
		$last  = 0;
		do {
			$values = $wpdb->get_results(
				$wpdb->prepare(
					sprintf( 'SELECT %%i AS id, meta_value FROM %%i WHERE meta_key IN ( %s ) AND meta_value RLIKE %%s AND %%i > %%d ORDER BY %%i LIMIT %%d', implode( ', ', array_fill( 0, count( $fields ), '%s' ) ) ),
					$column,
					$table,
					...array_values( $fields ),
					...array( "(^|[^0-9])($numbers)([^0-9]|$)", $column, $last, $column, $limit )
				)
			);
			foreach ( $values as $value ) {
				preg_match_all( '~[0-9]+~', $value->meta_value, $matches );
				$found += array_flip( $matches[0] );
				$last   = $value->id;
			}
		} while ( count( $values ) === $limit );
	}

	return array_values( array_filter( $ids, static fn( $id ) => isset( $found[ $id ] ) ) );
}

/**
 * Looks at the custom fields for the things in a response that have no uses.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_REST_Response|WP_HTTP_Response|WP_Error|mixed $response The response.
 * @param array                                            $handler  The route.
 * @param WP_REST_Request                                  $request  The request.
 * @return WP_REST_Response|WP_HTTP_Response|WP_Error|mixed The response.
 */
function _wp_check_custom_fields_for_uses( $response, $handler, $request ) {
	if ( ! $response instanceof WP_REST_Response || ! isset( $request['_fields'] ) || ! is_array( $response->get_data() ) ) {
		return $response;
	}

	$data    = $response->get_data();
	$is_list = array_is_list( $data );
	$items   = $is_list ? $data : array( $data );
	$unused  = array();
	foreach ( $items as $index => $item ) {
		if ( is_array( $item ) && 'none' === ( $item['used_by']['state'] ?? '' ) && is_int( $item['id'] ?? null ) ) {
			$unused[ $index ] = $item['id'];
		}
	}
	$type = $unused ? (string) get_post_type( reset( $unused ) ) : '';
	foreach ( array_intersect( $unused, _wp_find_ids_in_custom_fields( array_values( $unused ), $type ) ) as $index => $id ) {
		$items[ $index ]['used_by']['state'] = 'maybe';
	}

	if ( $unused ) {
		$response->set_data( $is_list ? $items : $items[0] );
	}
	return $response;
}

/**
 * Returns what a list shows about the uses of something.
 *
 * The names of the places come from {@see wp_get_uses()}. The state is the same, except for custom fields, which are
 * for {@see _wp_check_custom_fields_for_uses()}.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string     $type The type of the thing.
 * @param int|string $id   Its ID.
 * @return array|null {
 *     The uses, or null if there is no such thing.
 *
 *     @type string      $state    See wp_get_uses().
 *     @type int         $total    How many places use it.
 *     @type int[]       $counts   The number of places for each type.
 *     @type array[]     $places   The same to show, each with a `type`, a `label` such as "3 pages", and the `url` of a
 *                                 list of them, or null if there is none.
 *     @type string|null $rule     What a template is for that WordPress chooses on its own.
 *     @type bool        $complete Whether all content is counted.
 * }
 */
function _wp_get_uses_summary( string $type, $id ): ?array {
	$keys = _wp_get_use_keys( $type, $id );
	if ( ! $keys ) {
		return null;
	}

	$counted  = _wp_count_uses( $type, $id, $keys );
	$complete = WP_Uses_Index::is_complete();
	if ( $counted['counts'] || null !== $counted['rule'] ) {
		$state = 'used';
	} elseif ( $counted['others'] || $counted['trash'] || ( is_numeric( $id ) && WP_Uses_Index::count( array( "maybe:$id" ) ) ) || _wp_find_in_theme_php( $type, $id, $keys ) ) {
		$state = 'maybe';
	} else {
		$state = $complete ? 'none' : 'counting';
	}

	$places = array();
	foreach ( $counted['counts'] as $use_type => $count ) {
		$post_type = get_post_type_object( $use_type );
		$has_list  = $post_type && $post_type->show_ui && ! in_array( $use_type, array( 'attachment', 'wp_block', 'wp_navigation' ), true ) && ! in_array( $use_type, _wp_get_theme_use_types(), true );
		$places[]  = array(
			'type'  => $use_type,
			'label' => _wp_get_use_count_label( $use_type, $count ),
			'url'   => $has_list && current_user_can( $post_type->cap->edit_posts ) ? add_query_arg(
				array(
					'post_type' => 'post' === $use_type ? false : $use_type,
					'uses'      => rawurlencode( "$type:$id" ),
				),
				admin_url( 'edit.php' )
			) : null,
		);
	}

	return array(
		'state'    => $state,
		'total'    => array_sum( $counted['counts'] ),
		'counts'   => (object) $counted['counts'],
		'places'   => $places,
		'rule'     => $counted['rule'],
		'complete' => $complete,
	);
}

/**
 * Returns what the list of posts is limited to by the `uses` argument of its URL.
 *
 * @since 7.3.0
 * @access private
 *
 * @return array|null The `value` of the argument, the `label` of what the posts use, and its `keys` in the index. Null
 *                    without the argument.
 */
function _wp_get_requested_use(): ?array {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
	$value = wp_unslash( $_GET['uses'] ?? '' );
	if ( ! is_string( $value ) || '' === $value ) {
		return null;
	}

	list( $type, $id ) = explode( ':', $value, 2 ) + array( '', '' );

	$keys = _wp_current_user_can_get_uses( $type, $id ) ? _wp_get_use_keys( $type, $id ) : array();
	$name = '';
	if ( $keys ) {
		if ( 'site_fact' === $type ) {
			$name = wp_get_site_facts()[ $id ]['label'];
		} elseif ( 'nav_menu' === $type ) {
			$name = wp_get_nav_menu_object( (int) $id )->name;
		} elseif ( is_numeric( $id ) ) {
			$name = _wp_get_post_as_use( (int) $id )['title'];
		} elseif ( 'wp_block' === $type ) {
			$name = WP_Block_Patterns_Registry::get_instance()->get_registered( $id )['title'] ?? '';
		} else {
			$name = get_block_template( $id, $type )->title;
		}
	}

	return array(
		'value' => $value,
		'label' => '' === $name ? $id : $name,
		'keys'  => $keys,
	);
}

/**
 * Finds all files of the media library that have no uses and no signs of any.
 *
 * It has the same rules as {@see wp_get_uses()}, but reads everything at once, because there can be many files.
 *
 * @since 7.3.0
 * @access private
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 *
 * @return int[] The IDs. Empty while not all content is counted, because nobody knows it yet.
 */
function _wp_find_files_without_uses(): array {
	global $wpdb;

	if ( ! WP_Uses_Index::is_complete() ) {
		return array();
	}

	$used = WP_Uses_Index::get_all_keys( array( 'file', 'attached', 'maybe' ) );
	foreach ( array_merge( _wp_get_uses_in_theme(), _wp_get_uses_in_settings() ) as $place ) {
		$used += array_fill_keys( $place['keys'], true );
	}
	foreach ( _wp_get_object_types_with_uses( 'attachment' ) as $object_type ) {
		$last = 0;
		do {
			$fields = _wp_get_custom_fields_with_addresses( $object_type, 0, $last, 500 );
			foreach ( $fields as $field ) {
				$used += array_fill_keys( WP_Uses_Finder::in_text( $field->meta_value ), true );
				$last  = (int) $field->id;
			}
		} while ( count( $fields ) === 500 );
	}
	$code = implode( "\n", _wp_get_theme_php() );
	preg_match_all( '~\(\s*["\']?(\d+)["\']?\s*[,)]|"(?:id|ref|mediaId)":(\d+)\b~', $code, $matches );
	$used += array_fill_keys( preg_filter( '~^(?=.)~', 'maybe:', array_merge( $matches[1], $matches[2] ) ), true );

	$files = array();
	foreach (
		$wpdb->get_results(
			"SELECT p.ID, p.post_parent, m.meta_value AS path FROM $wpdb->posts p
			LEFT JOIN $wpdb->postmeta m ON m.post_id = p.ID AND m.meta_key = '_wp_attached_file'
			WHERE p.post_type = 'attachment'"
		) as $file
	) {
		$keys   = _wp_get_file_use_keys( (int) $file->ID, (int) $file->post_parent, (string) $file->path );
		$keys[] = "maybe:$file->ID";
		if ( ! array_intersect_key( array_flip( $keys ), $used ) ) {
			$files[ $file->ID ] = wp_basename( (string) $file->path );
		}
	}

	// Only the lines with the end of a file name matter, so that there is not much to search.
	$types = array_filter( array_unique( array_map( static fn( $name ) => preg_quote( pathinfo( $name, PATHINFO_EXTENSION ), '~' ), $files ) ) );
	preg_match_all( '~^.*\.(?:' . implode( '|', $types ) . ').*$~m', $code, $matches );
	$code  = implode( "\n", array_unique( $matches[0] ) );
	$files = array_keys( array_filter( $files, static fn( $name ) => '' === $name || ! str_contains( $code, $name ) ) );

	return array_values( array_diff( $files, _wp_find_ids_in_custom_fields( $files, 'attachment' ) ) );
}

/**
 * Prints the filter for files without uses above the media library.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $post_type The post type of the list.
 */
function _wp_print_uses_filter( $post_type ): void {
	// While WordPress still counts, nobody can tell.
	if ( 'attachment' !== $post_type || ! current_user_can( 'edit_posts' ) || ! WP_Uses_Index::is_complete() ) {
		return;
	}
	?>
	<label for="filter-by-uses" class="screen-reader-text"><?php esc_html_e( 'Filter by uses' ); ?></label>
	<select name="uses" id="filter-by-uses">
		<option value=""><?php esc_html_e( 'With and without uses' ); ?></option>
		<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads. ?>
		<option value="none"<?php selected( 'none', $_GET['uses'] ?? '' ); ?>><?php esc_html_e( 'No uses found' ); ?></option>
	</select>
	<?php
}

/**
 * Limits the media library to the files without uses, with `upload.php?uses=none`, and the list of posts to those
 * that use something, for example with `edit.php?post_type=page&uses=wp_block:12`.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $vars The query variables.
 * @return array The query variables.
 */
function _wp_filter_list_by_use( $vars ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
	if ( is_admin() && 'upload.php' === $GLOBALS['pagenow'] && 'none' === ( $_GET['uses'] ?? '' ) ) {
		$files            = current_user_can( 'edit_posts' ) ? _wp_find_files_without_uses() : array();
		$vars['post__in'] = $files ? $files : array( 0 );
		return $vars;
	}

	$use = is_admin() && 'edit.php' === $GLOBALS['pagenow'] ? _wp_get_requested_use() : null;
	if ( ! $use ) {
		return $vars;
	}
	if ( ! $use['keys'] ) {
		$vars['post__in'] = array( 0 );
		return $vars;
	}

	$vars['meta_query'][] = array(
		'key'         => array_map( array( 'WP_Uses_Index', 'get_meta_key' ), $use['keys'] ),
		'compare_key' => 'IN',
		'compare'     => 'EXISTS',
	);
	return $vars;
}

/**
 * Adds the field `used_by` to things that can be shared in the REST API.
 *
 * The ability `core/uses-get` has the names, and looks for more signs of other uses.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_register_uses_rest_field(): void {
	register_rest_field(
		// The last one has the patterns from files.
		array( 'wp_template', 'wp_template_part', 'wp_block', 'wp_navigation', 'attachment', 'block-pattern' ),
		'used_by',
		array(
			'get_callback' => static function ( array $item, string $field, WP_REST_Request $request, string $type ): ?array {
				$id = $item['id'] ?? $item['name'] ?? 0;
				if ( 'block-pattern' === $type ) {
					$type = 'wp_block';
					// The others become copies, and nobody can tell where these are.
					if ( empty( WP_Block_Patterns_Registry::get_instance()->get_registered( (string) $id )['synced'] ) ) {
						return null;
					}
				}
				// Every item needs a query, so only who asks for the field gets it.
				if ( ! isset( $request['_fields'] ) || ! rest_is_field_included( $field, wp_parse_list( $request['_fields'] ) ) || ! _wp_current_user_can_get_uses( $type, $id ) ) {
					return null;
				}
				return _wp_get_uses_summary( $type, $id );
			},
			'schema'       => array(
				'description' => __( 'Where it is used. Only there if `_fields` asks for it.' ),
				'type'        => array( 'object', 'null' ),
				'context'     => array( 'edit' ),
				'readonly'    => true,
				'properties'  => array(
					'state'    => array(
						'description' => __( 'Whether it is used. With `maybe`, only something that WordPress does not know can use it.' ),
						'type'        => 'string',
						'enum'        => array( 'used', 'maybe', 'none', 'counting' ),
					),
					'places'   => array(
						'description' => __( 'The number of places for each type, with a link to a list of them.' ),
						'type'        => 'array',
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'type'  => array( 'type' => 'string' ),
								'label' => array( 'type' => 'string' ),
								'url'   => array( 'type' => array( 'string', 'null' ) ),
							),
						),
					),
					'total'    => array(
						'description' => __( 'How many places use it.' ),
						'type'        => 'integer',
					),
					'counts'   => array(
						'description'          => __( 'The number of places for each type.' ),
						'type'                 => 'object',
						'additionalProperties' => array( 'type' => 'integer' ),
					),
					'rule'     => array(
						'description' => __( 'What a template is for that WordPress chooses on its own.' ),
						'type'        => array( 'string', 'null' ),
					),
					'complete' => array(
						'description' => __( 'Whether all content is counted.' ),
						'type'        => 'boolean',
					),
				),
			),
		)
	);
}

WP_Uses_Index::add_hooks();
add_action( 'rest_api_init', '_wp_register_uses_rest_field' );
add_filter( 'rest_request_after_callbacks', '_wp_check_custom_fields_for_uses', 10, 3 );
add_filter( 'request', '_wp_filter_list_by_use' );
add_action( 'restrict_manage_posts', '_wp_print_uses_filter' );
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once ABSPATH . WPINC . '/class-wp-cli-uses-command.php';
	WP_CLI::add_command( 'uses', 'WP_CLI_Uses_Command' );
}
