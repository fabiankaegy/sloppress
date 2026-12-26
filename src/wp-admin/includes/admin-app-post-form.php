<?php
/**
 * Admin app: the form of a post without content to write.
 *
 * It is a screen of the app at `post.php` and `post-new.php`, instead of an editor. The
 * components are in `gutenberg/routes/admin-post-form/`. The values come from the REST
 * API and go back to it, like in quick edit. For a post type that is not in the API, only
 * the form has the same, see `admin-app-private-posts.php`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Checks whether a post is edited in a form.
 *
 * Posts without content to write are, and those whose content is not made of blocks. What
 * plugins add to the classic screen, such as meta boxes, is below the fields. Of the post
 * types of core, only posts and pages have the form.
 *
 * @param WP_Post $post The post.
 * @return bool Whether the post is edited in a form.
 */
function wp_use_post_form( $post ) {
	$type     = get_post_type_object( $post->post_type );
	$has_form = $type && ( ! $type->_builtin || in_array( $post->post_type, array( 'post', 'page' ), true ) );
	$is_plain = $has_form && post_type_supports( $post->post_type, 'editor' ) && ! use_block_editor_for_post( $post );
	$use_form = wp_post_type_uses_form( $post->post_type ) || $is_plain;

	/**
	 * Filters whether a post without content is edited in a form.
	 *
	 * @param bool    $use_form Whether the post is edited in a form.
	 * @param WP_Post $post     The post.
	 */
	return (bool) apply_filters( 'use_post_form', $use_form, $post );
}

/**
 * Checks whether a theme or plugin adds something to the classic screen of a post.
 *
 * Many plugins have a callback for every post type, and only show something for their
 * own. So this looks at what they show, and not at who has a callback.
 *
 * @param WP_Post $post The post.
 * @return bool Whether the classic screen has meta boxes or output that core did not add.
 */
function wp_has_custom_post_screen_output( $post ) {
	require_once ABSPATH . 'wp-admin/includes/meta-boxes.php';

	// Leave no trace: the classic screen may follow, and the list asks too, from another screen.
	$previous = array();
	foreach ( array( 'wp_filter', 'wp_meta_boxes', 'current_screen', 'post', 'pagenow' ) as $name ) {
		$previous[ $name ] = $GLOBALS[ $name ] ?? null;
	}
	$scripts = wp_scripts()->queue;
	$styles  = wp_styles()->queue;
	// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- set_current_screen() would run the hooks of the other screen.
	$GLOBALS['wp_filter']      = array_map( static fn( $hook ) => clone $hook, $GLOBALS['wp_filter'] );
	$GLOBALS['current_screen'] = WP_Screen::get( $post->post_type );
	$GLOBALS['post']           = $post;
	try {
		if ( ! did_action( 'load-post.php' ) && ! did_action( 'load-post-new.php' ) ) {
			// Plugins often add their meta boxes only here.
			$GLOBALS['pagenow'] = 'post.php';
			_wp_get_plugin_output( 'load-post.php', array() );
		}
		return _wp_has_custom_meta_box( $post ) || _wp_has_custom_edit_form_output( $post );
	} catch ( Throwable $error ) {
		// The form shows what still works.
		return true;
	} finally {
		foreach ( $previous as $name => $value ) {
			$GLOBALS[ $name ] = $value;
		}
		wp_scripts()->queue = $scripts;
		wp_styles()->queue  = $styles;
	}
	// phpcs:enable
}

/**
 * Checks whether the classic screen of a post has a meta box that the form does not replace.
 *
 * @access private
 *
 * @param WP_Post $post The post.
 * @return bool Whether it has one.
 */
function _wp_has_custom_meta_box( $post ) {
	register_and_do_post_meta_boxes( $post );
	$plugin_boxes = _wp_find_plugin_post_boxes( $post );
	if ( in_array( 'submitdiv', $plugin_boxes, true ) ) {
		return true;
	}
	foreach ( $GLOBALS['wp_meta_boxes'][ $post->post_type ] ?? array() as $priorities ) {
		foreach ( $priorities as $context_boxes ) {
			foreach ( $context_boxes as $id => $box ) {
				// A removed box is false.
				if ( $box && ( ! in_array( $box['callback'], _wp_get_replaced_post_boxes(), true ) || in_array( $id, $plugin_boxes, true ) ) ) {
					return true;
				}
			}
		}
	}
	return false;
}

/**
 * Checks whether people see something that a theme or plugin prints on a hook of the classic screen of a post.
 *
 * @access private
 *
 * @param WP_Post $post The post.
 * @return bool Whether they do.
 */
function _wp_has_custom_edit_form_output( $post ) {
	$actions = array(
		'post_edit_form_tag',
		'edit_form_top',
		'edit_form_before_permalink',
		'edit_form_after_title',
		'edit_form_after_editor',
		'page' === $post->post_type ? 'submitpage_box' : 'submitpost_box',
		'page' === $post->post_type ? 'edit_page_form' : 'edit_form_advanced',
		'dbx_post_sidebar',
		'post_submitbox_minor_actions',
		'post_submitbox_misc_actions',
		'post_submitbox_start',
	);
	foreach ( $actions as $action ) {
		foreach ( _wp_get_plugin_output( $action, array( $post ) ) as $output ) {
			if ( _wp_is_visible_output( $output, ! str_starts_with( $action, 'post_submitbox_' ) ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * Runs the callbacks that core did not add to an action, and returns what each one prints.
 *
 * @access private
 *
 * @param string $action The action.
 * @param array  $args   The arguments of the action.
 * @return string[] The output.
 */
function _wp_get_plugin_output( $action, $args ) {
	// What core adds to the classic screen is for the content editor.
	$core_callbacks = array(
		'_disable_content_editor_for_navigation_post_type',
		'_enable_content_editor_for_navigation_post_type',
		array( $GLOBALS['wp_embed'], 'maybe_run_ajax_cache' ),
	);

	$outputs = array();
	foreach ( $GLOBALS['wp_filter'][ $action ]->callbacks ?? array() as $callbacks ) {
		foreach ( $callbacks as $callback ) {
			if ( ! in_array( $callback['function'], $core_callbacks, true ) ) {
				ob_start();
				try {
					call_user_func_array( $callback['function'], array_slice( $args, 0, $callback['accepted_args'] ) );
				} finally {
					$outputs[] = ob_get_clean();
				}
			}
		}
	}
	return $outputs;
}

/**
 * Checks whether HTML of a plugin on the classic screen shows something, or has a script.
 *
 * Styles, hidden inputs and the elements around them do not count. Plugins print them on
 * every screen, for the controls that they only have on some.
 *
 * @access private
 *
 * @param string $html       The HTML.
 * @param bool   $with_empty Whether an empty element counts, because a script can fill it. In
 *                           the publish box, many plugins have one for every post type.
 * @return bool Whether it does.
 */
function _wp_is_visible_output( $html, $with_empty = true ) {
	$tags          = new WP_HTML_Tag_Processor( $html );
	$has_hidden    = false;
	$has_container = false;
	while ( $tags->next_token() ) {
		if ( '#text' === $tags->get_token_type() ) {
			if ( '' !== trim( $tags->get_modifiable_text() ) ) {
				return true;
			}
		} elseif ( '#tag' === $tags->get_token_type() && ! $tags->is_tag_closer() ) {
			if ( 'INPUT' === $tags->get_tag() && 'hidden' === strtolower( (string) $tags->get_attribute( 'type' ) ) ) {
				$has_hidden = true;
			} elseif ( in_array( $tags->get_tag(), array( 'DIV', 'P', 'SPAN' ), true ) ) {
				$has_container = true;
			} elseif ( ! in_array( $tags->get_tag(), array( 'STYLE', 'LINK' ), true ) ) {
				return true;
			}
		}
	}
	return $with_empty && $has_container && ! $has_hidden;
}

/**
 * Returns the name of the user setting with the choice between the form and the classic screen.
 *
 * @param string $post_type The post type.
 * @return string The name.
 */
function _wp_get_post_form_setting( $post_type ) {
	return 'form_' . str_replace( '-', '_', $post_type );
}

/**
 * Checks whether the current user prefers the classic screen for the posts of a post type, for
 * example because a box of a plugin does not work in the form.
 *
 * @param string $post_type The post type.
 * @return bool Whether they do.
 */
function wp_prefers_classic_post_form( $post_type ) {
	return 'classic' === get_user_setting( _wp_get_post_form_setting( $post_type ) );
}

/**
 * Shows the form in place of the editor.
 *
 * It also saves the choice between the form and the classic screen, which the `admin_screen`
 * query argument makes for all posts of the post type.
 *
 * @param bool    $replace Whether something replaces the editor already.
 * @param WP_Post $post    The post.
 * @return bool Whether the editor is replaced.
 */
function wp_admin_app_show_post_form( $replace, $post ) {
	// WP_Screen applies the filter too, only to ask: before there is a current screen, or for a plugin in one of its hooks.
	$is_question = ! get_current_screen() || count( $GLOBALS['wp_current_filter'] ) > 1;
	if ( $replace || $is_question || wp_is_admin_app_off() || ! wp_use_post_form( $post ) ) {
		return $replace;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Picks what to show.
	$choice = $_GET['admin_screen'] ?? '';
	if ( in_array( $choice, array( 'app', 'classic' ), true ) ) {
		set_user_setting( _wp_get_post_form_setting( $post->post_type ), $choice );
	}
	if ( wp_prefers_classic_post_form( $post->post_type ) ) {
		add_action( 'all_admin_notices', 'wp_admin_app_print_screen_link', PHP_INT_MAX );
		return $replace;
	}

	wp_admin_app_add_post_boxes( $post );
	$url  = get_edit_post_link( $post, 'raw' );
	$open = wp_admin_app_init( array( 'post' => $post->ID ), add_query_arg( 'admin_screen', 'classic', $url ) );
	wp_admin_app_enqueue_form();
	// It tells when someone else takes over the post.
	wp_enqueue_script( 'heartbeat' );
	require_once ABSPATH . 'wp-admin/admin-header.php';

	$end = $open();
	if ( ! $end ) {
		// The classic form follows, in the page that is already open.
		return $replace;
	}
	// `common.js` moves the notices of plugins after this element, as on the classic screen.
	echo '<div class="admin-app__classic-start"><hr class="wp-header-end"></div>', $end; // phpcs:ignore WordPress.Security.EscapeOutput -- The end of the data, and the markup of plugins.
	return true;
}
add_filter( 'replace_editor', 'wp_admin_app_show_post_form', 20, 2 );

/**
 * Checks whether the list of a post type can show the form of a post.
 *
 * It can not when plugins add something to the classic screen: their scripts are for one post,
 * so its form is only on a page.
 *
 * @param string $post_type The post type.
 * @return bool Whether it can.
 */
function wp_admin_app_list_has_form( $post_type ) {
	if ( ! wp_post_type_uses_form( $post_type ) || wp_prefers_classic_post_form( $post_type ) ) {
		return false;
	}
	$post = get_default_post_to_edit( $post_type );
	return wp_use_post_form( $post ) && ! wp_has_custom_post_screen_output( $post );
}

/**
 * Returns the form of the post that a list opens with.
 *
 * @param string $post_type The post type.
 * @param int    $id        The ID of the post, which can be from the URL.
 * @return array|null The form, or null when the user can not edit the post, or it is in the trash.
 */
function wp_admin_app_get_post_list_form( $post_type, $id ) {
	$post = $id > 0 ? get_post( (int) $id ) : null;
	if ( ! $post || $post->post_type !== $post_type || 'trash' === $post->post_status || ! current_user_can( 'edit_post', $post->ID ) || ! wp_use_post_form( $post ) || wp_has_custom_post_screen_output( $post ) ) {
		return null;
	}
	return wp_admin_app_get_post_form( $post_type, $post->ID );
}

/**
 * Creates a post for an empty form, and returns the form.
 *
 * @param string $post_type The post type.
 * @return array The form.
 */
function wp_admin_app_create_post_form( $post_type ) {
	$post = get_default_post_to_edit( $post_type, true );
	return wp_admin_app_get_post_form( $post_type, $post->ID, $post );
}

/**
 * Returns what the screen with the form of a post shows.
 *
 * @param int $id The ID of the post.
 * @return array The data of the screen, with the form in `form`, and the markup of plugins in `parts`.
 */
function wp_admin_app_get_post_form_screen( $id ) {
	$post_type = get_post_type( $id );
	$post      = $GLOBALS['post'] ?? null;
	if ( ! $post instanceof WP_Post || $post->ID !== $id ) {
		$post = get_post( $id );
	}
	$boxes = wp_admin_app_get_post_boxes( $post );
	// The page has the markup, so that its scripts run.
	$parts  = $boxes ? array_intersect_key( $boxes, array_flip( array( 'hidden', 'top', 'content', 'main', 'side' ) ) ) : array();
	$labels = get_post_type_object( $post_type )->labels;
	// The screen options have the boxes.
	return ( $boxes ? array( 'hasScreenSettings' => true ) : array() ) + wp_admin_app_get_screen() + array(
		'title'        => wp_admin_app_get_label( $labels->edit_item, $labels->singular_name ),
		'parent'       => array(
			'label' => $labels->name,
			'url'   => wp_admin_app_post_list_url( $post_type ),
		),
		'classicUrl'   => add_query_arg( 'admin_screen', 'classic', get_edit_post_link( $id, 'raw' ) ),
		'classicLabel' => __( 'Switch to the classic screen' ),
		'classicInfo'  => $boxes ? __( 'When a box of a plugin does not work here.' ) : null,
		'boxes'        => $boxes ? array_diff_key( $boxes, $parts ) : null,
		'parts'        => $parts,
		'form'         => wp_admin_app_get_post_form( $post_type, $id, $post ),
	);
}

/**
 * Registers the functions for the form of a post. See `gutenberg/routes/admin-post-form/functions.ts`.
 */
function wp_admin_app_register_post_form_functions() {
	$can_edit  = static function ( $post_type, $id = null ) {
		$post = is_int( $id ) ? get_post( $id ) : null;
		return $post && $post->post_type === $post_type && current_user_can( 'edit_post', $id );
	};
	$functions = array(
		'get-form'        => array( 'wp_admin_app_get_post_list_form', $can_edit ),
		'create-form'     => array(
			'wp_admin_app_create_post_form',
			static function ( $post_type ) {
				$type = is_string( $post_type ) ? get_post_type_object( $post_type ) : null;
				return $type && current_user_can( $type->cap->create_posts );
			},
		),
		'save-form'       => array( 'wp_admin_app_save_post_form', $can_edit ),
		'preview-form'    => array( 'wp_admin_app_preview_post_form', $can_edit ),
		'get-saved-boxes' => array( 'wp_admin_app_get_saved_post_boxes', $can_edit ),
		'lock'            => array( 'wp_admin_app_lock_post', $can_edit ),
	);
	foreach ( $functions as $name => list( $callback, $permission_callback ) ) {
		wp_register_admin_app_function(
			"posts/$name",
			array(
				'callback'            => $callback,
				'permission_callback' => $permission_callback,
				// Only a list needs its new version, after a save. The form keeps what someone does in it, and updates itself.
				'is_readonly'         => 'save-form' !== $name || 'edit.php' !== $GLOBALS['pagenow'],
			)
		);
	}
}

/**
 * Returns the form of a post: its values, its fields, and their layout.
 *
 * This only reads, so it can run before someone opens the form.
 *
 * @param string       $post_type The post type.
 * @param int          $id        The ID of the post.
 * @param WP_Post|null $new_post  Optional. A new post, with what plugins want to be in it. Default null.
 * @return array The form. See `PostFormData` in `gutenberg/routes/admin-post-form/types.ts`.
 */
function wp_admin_app_get_post_form( $post_type, $id, $new_post = null ) {
	$post   = get_post( $id );
	$type   = get_post_type_object( $post_type );
	$saved  = wp_admin_app_get_saved_post( $post );
	$fields = wp_admin_app_get_post_form_fields( $post );
	$config = wp_get_entity_view_config( 'postType', $post_type )['form'] ?? array();
	$layout = $config['fields'] ?? array();
	if ( ! wp_post_type_uses_form( $post_type ) ) {
		// This configuration is for the block editor, which has the content and the meta elsewhere.
		$layout = _wp_add_meta_card( _wp_add_content_card( $layout, $post_type ), $post_type );
	}
	$layout = _wp_admin_app_get_form_sections( wp_admin_app_get_quick_edit_layout( $post_type, $fields, false, $layout ), $type );

	foreach ( $fields as &$field ) {
		// The value can be one that nobody can choose, such as a user who was deleted. The API checks what changes.
		$field['isValid'] = array( 'elements' => false ) + ( $field['isValid'] ?? array() );
	}
	unset( $field );

	$labels   = $type->labels;
	$statuses = array();
	foreach ( get_post_stati( array( 'internal' => false ), 'objects' ) as $name => $status ) {
		$statuses[ $name ] = $status->label;
	}

	return array(
		'postType'         => $post_type,
		'id'               => $id,
		'saved'            => $saved,
		// They are only stored when someone saves the post.
		'defaults'         => $new_post && 'auto-draft' === $new_post->post_status ? array_filter(
			array_intersect_key(
				array(
					'title'   => $new_post->post_title,
					'content' => $new_post->post_content,
					'excerpt' => $new_post->post_excerpt,
				),
				$saved['item']
			)
		) : array(),
		'fields'           => wp_admin_app_prepare_form_fields( array_values( $fields ), $saved['item'] ),
		'modules'          => wp_admin_app_get_form_modules( $post_type, array_keys( $fields ) ),
		'form'             => array( 'fields' => $layout ) + $config,
		'labels'           => array(
			'name'      => $labels->name,
			'add'       => wp_admin_app_get_label( $labels->add_new_item, $labels->singular_name ),
			'edit'      => wp_admin_app_get_label( $labels->edit_item, $labels->singular_name ),
			'view'      => wp_admin_app_get_label( $labels->view_item, $labels->singular_name ),
			'updated'   => $labels->item_updated,
			'published' => $labels->item_published,
			'scheduled' => $labels->item_scheduled,
			'reverted'  => $labels->item_reverted_to_draft,
		),
		'statuses'         => $statuses,
		/** This filter is documented in wp-admin/edit-form-advanced.php */
		'titlePlaceholder' => apply_filters( 'enter_title_here', __( 'Add title' ), $post ),
		'canPublish'       => current_user_can( $type->cap->publish_posts ),
		'canDelete'        => current_user_can( 'delete_post', $id ) && EMPTY_TRASH_DAYS,
		'editUrl'          => get_edit_post_link( $post, 'raw' ),
		'trashUrl'         => html_entity_decode( (string) get_delete_post_link( $post ), ENT_QUOTES, 'UTF-8' ),
		'unlockNonce'      => wp_create_nonce( "update-post_$id" ),
		'lockedBy'         => wp_admin_app_get_post_editor( $post ),
	);
}

/**
 * Gives the first card of the form of a post a heading, because each card is a section in the admin.
 *
 * A title alone has no section of its own. It is the first of the details, which no plugin has put into a section.
 *
 * @access private
 *
 * @param array        $layout The entries of the form.
 * @param WP_Post_Type $type   The post type.
 * @return array The entries of the form.
 */
function _wp_admin_app_get_form_sections( $layout, $type ) {
	if ( 'content' !== ( $layout[0]['id'] ?? '' ) || ! isset( $layout[0]['children'] ) ) {
		return $layout;
	}
	$children    = $layout[0]['children'];
	$has_content = in_array( 'content', $children, true );
	$details     = array_search( 'meta', array_column( array_map( static fn( $entry ) => is_array( $entry ) ? $entry : array( 'id' => $entry ), $layout ), 'id' ), true );
	if ( $details && ! $has_content ) {
		$section             = $layout[ $details ];
		$section['children'] = array_merge( $children, $section['children'] );
		unset( $layout[0], $layout[ $details ] );
		return array( $section, ...$layout );
	}
	$layout[0]['label']  = $has_content ? __( 'Content' ) : $type->labels->singular_name;
	$layout[0]['layout'] = array(
		'type'          => 'card',
		'isCollapsible' => false,
		'headingLevel'  => 2,
	);
	return $layout;
}

/**
 * Returns the fields that the form of a post can have. The layout decides which it does have.
 *
 * @param WP_Post $post The post.
 * @return array[] The fields, by ID.
 */
function wp_admin_app_get_post_form_fields( $post ) {
	$post_type = $post->post_type;
	$fields    = wp_admin_app_get_quick_edit_fields( $post_type, array( $post->ID ) );
	$type      = get_post_type_object( $post_type );

	if ( post_type_supports( $post_type, 'editor' ) ) {
		// The classic editor, see `wp_admin_app_get_post_boxes()`.
		$fields['content'] = array(
			'id'    => 'content',
			'label' => __( 'Content' ),
			'type'  => 'text',
		);
	}
	if ( post_type_supports( $post_type, 'thumbnail' ) && current_theme_supports( 'post-thumbnails', $post_type ) ) {
		$fields['featured_media'] = array(
			'id'    => 'featured_media',
			'label' => $type->labels->featured_image,
			'type'  => 'integer',
			'Edit'  => 'image',
		);
	}
	foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
		$id = $taxonomy->rest_base ? $taxonomy->rest_base : $taxonomy->name;
		unset( $fields[ $id ] );
		// With a callback of its own, it has a meta box instead.
		$has_field = in_array( $taxonomy->meta_box_cb, _wp_get_replaced_post_boxes(), true );
		if ( $taxonomy->show_ui && $taxonomy->show_in_rest && $has_field && current_user_can( $taxonomy->cap->assign_terms ) ) {
			$fields[ $id ] = array(
				'id'    => $id,
				'label' => $taxonomy->labels->name,
				'Edit'  => array(
					'control'   => 'relation',
					'kind'      => 'taxonomy',
					'name'      => $taxonomy->name,
					'multiple'  => true,
					// The same as in the REST API.
					'canCreate' => current_user_can( $taxonomy->hierarchical ? $taxonomy->cap->edit_terms : $taxonomy->cap->assign_terms ),
				),
			);
		}
	}
	$fields += _wp_admin_app_get_private_term_fields( $post_type );
	$fields += array(
		// Links to other screens, see `getPostField()`.
		'revisions' => array(
			'id'       => 'revisions',
			'label'    => __( 'Revisions' ),
			'readOnly' => true,
		),
		'comments'  => array(
			'id'       => 'comments',
			'label'    => __( 'Comments' ),
			'readOnly' => true,
		),
	);
	return array_diff_key( $fields, array_flip( _wp_get_fields_of_plugin_boxes() ) );
}

/**
 * Returns what the server has for a post. It is different after a save.
 *
 * @param WP_Post $post       The post.
 * @param bool    $with_items Optional. Whether to add what the controls show for the values, as `knownItems`. The fields
 *                            of a new form have that already. Default false.
 * @return array The values in `item`, whether the post `isNew`, its `link`, and the `editableMeta`.
 * @throws RuntimeException When the REST API does not return the post.
 */
function wp_admin_app_get_saved_post( $post, $with_items = false ) {
	$response = wp_admin_app_get_rest_post( $post->ID );
	$item     = wp_admin_app_get_raw_values( $response->get_data() ) + _wp_admin_app_get_private_terms( $post );
	$is_new   = 'auto-draft' === $post->post_status;
	if ( $is_new ) {
		// WordPress names a new post "Auto Draft" until someone saves it.
		$item['title']  = '';
		$item['status'] = 'draft';
	}
	$revisions         = post_type_supports( $post->post_type, 'revisions' ) ? wp_get_latest_revision_id_and_total_count( $post->ID ) : null;
	$item['revisions'] = is_array( $revisions ) && $revisions['count'] > 1 ? array(
		'count' => $revisions['count'],
		'url'   => get_edit_post_link( $revisions['latest_id'], 'raw' ),
	) : null;
	$item['comments']  = $post->comment_count > 0 ? array(
		'count' => (int) $post->comment_count,
		'url'   => admin_url( "edit-comments.php?p=$post->ID" ),
	) : null;
	return array(
		'item'         => $item,
		'isNew'        => $is_new,
		'link'         => is_post_publicly_viewable( $post ) ? get_permalink( $post ) : null,
		'previewLink'  => is_post_type_viewable( $post->post_type ) ? get_preview_post_link( $post ) : null,
		'editableMeta' => $response->get_links()['https://api.w.org/action-edit-meta'][0]['attributes']['keys'] ?? array(),
	) + ( $with_items ? array( 'knownItems' => (object) wp_admin_app_get_known_items( wp_admin_app_get_post_form_fields( $post ), $item ) ) : array() );
}

/**
 * Saves the form of a post.
 *
 * @param string $post_type The post type.
 * @param int    $id        The ID of the post.
 * @param array  $changes   The new values, as the REST API accepts them.
 * @return array What the server has for the post in `saved`, the `message` of a plugin, why it refused values in `error`,
 *               and whether there is a new revision in `hasNewRevision`. Or who is editing the post in `lockedBy`.
 */
function wp_admin_app_save_post_form( $post_type, $id, $changes ) {
	$post      = get_post( $id );
	$locked_by = wp_admin_app_get_post_editor( $post );
	if ( $locked_by ) {
		return array( 'lockedBy' => $locked_by );
	}

	$get_last_revision = static fn() => array_key_first( wp_get_post_revisions( $id, array( 'posts_per_page' => 1 ) ) );
	$last_revision     = $get_last_revision();

	$is_new     = 'auto-draft' === $post->post_status;
	$was_public = in_array( $post->post_status, array( 'publish', 'private', 'future' ), true );

	// The API checks what the user can do, and the values.
	$changes = is_array( $changes ) ? $changes : array();
	if ( ! current_user_can( get_post_type_object( $post_type )->cap->publish_posts ) ) {
		// Only the classic screen checks this. The form does not have the field then.
		unset( $changes['password'] );
	}
	$stop     = _wp_admin_app_add_private_terms( $post, $changes );
	$response = wp_admin_app_request_post( $post, 'POST', $changes );
	$stop();
	if ( $is_new && ! $response->is_error() ) {
		_wp_set_no_terms( $id );
	}
	$post = get_post( $id );
	return array(
		// When the API refuses meta, it has already saved the rest.
		'saved'          => wp_admin_app_get_saved_post( $post, true ),
		'message'        => $response->is_error() ? null : _wp_get_post_updated_message(
			$post,
			array(
				'pending' => 8,
				'future'  => 9,
				'draft'   => 10,
			)[ $post->post_status ] ?? ( $was_public ? 1 : 6 )
		),
		'error'          => $response->is_error() ? $response->get_data() : null,
		'hasNewRevision' => $get_last_revision() !== $last_revision,
	);
}

/**
 * Returns what a plugin says after a post of its type was saved.
 *
 * @access private
 *
 * @param WP_Post $post         The post.
 * @param int     $number       The number that the message has on the classic screen.
 * @param bool    $with_default Optional. Whether to return the usual message when no plugin has one. Default false.
 * @return string|null The markup, or null when there is no message.
 */
function _wp_get_post_updated_message( $post, $number, $with_default = false ) {
	$labels = static function ( $type ) {
		$labels = get_post_type_object( $type )->labels;
		return array(
			1  => $labels->item_updated,
			4  => $labels->item_updated,
			6  => $labels->item_published,
			7  => __( 'Draft saved.' ),
			8  => __( 'Submitted for review.' ),
			9  => $labels->item_scheduled,
			10 => __( 'Draft saved.' ),
		);
	};
	// The ones of core. The form has the same, with the labels of the type.
	$messages = array(
		'post'       => $labels( 'post' ),
		'page'       => $labels( 'page' ),
		'attachment' => $labels( 'attachment' ),
	);

	$previous        = $GLOBALS['post'] ?? null;
	$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The callbacks of plugins use it.
	/** This filter is documented in wp-admin/edit-form-advanced.php */
	$changed         = apply_filters( 'post_updated_messages', $messages );
	$GLOBALS['post'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- See above.

	$message = $changed[ $post->post_type ][ $number ] ?? null;
	if ( $message && ( $messages[ $post->post_type ][ $number ] ?? null ) !== $message ) {
		return (string) $message;
	}
	return $with_default ? $labels( $post->post_type )[ $number ] ?? null : null;
}

/**
 * Says for a new post that nobody has chosen terms, like the classic screen does.
 *
 * Plugins set their default on the hooks of this, such as a default category.
 *
 * @access private
 *
 * @param int $id The ID of the post.
 */
function _wp_set_no_terms( $id ) {
	foreach ( get_object_taxonomies( get_post_type( $id ), 'objects' ) as $taxonomy ) {
		if ( $taxonomy->show_ui && current_user_can( $taxonomy->cap->assign_terms ) && ! wp_get_object_terms( $id, $taxonomy->name, array( 'fields' => 'ids' ) ) ) {
			wp_set_object_terms( $id, array(), $taxonomy->name );
		}
	}
}

/**
 * Stores values of the form of a post in an autosave, for the preview.
 *
 * @param string $post_type The post type.
 * @param int    $id        The ID of the post.
 * @param array  $changes   The new values, as the REST API accepts them.
 * @return array The `link` to the preview, and why the API refused the values in `error`.
 */
function wp_admin_app_preview_post_form( $post_type, $id, $changes ) {
	$post     = get_post( $id );
	$response = wp_admin_app_request_post( $post, 'POST', is_array( $changes ) ? $changes : array(), '/autosaves' );
	return array(
		'link'  => $response->is_error() ? null : $response->get_data()['preview_link'] ?? null,
		'error' => $response->is_error() ? $response->get_data() : null,
	);
}

/**
 * Returns who else is editing a post.
 *
 * @param WP_Post $post The post.
 * @return array|null The `name` of the user, and whether the current user `canTakeOver`. Null when nobody is.
 */
function wp_admin_app_get_post_editor( $post ) {
	$user = get_userdata( (int) wp_check_post_lock( $post->ID ) );

	/** This filter is documented in wp-admin/includes/post.php */
	if ( ! $user || ! apply_filters( 'show_post_locked_dialog', true, $post, $user ) ) {
		return null;
	}
	return array(
		'name'        => $user->display_name,
		/** This filter is documented in wp-admin/includes/post.php */
		'canTakeOver' => (bool) apply_filters( 'override_post_lock', true, $post, $user ),
	);
}

/**
 * Locks a post for the current user.
 *
 * @param string $post_type    The post type.
 * @param int    $id           The ID of the post.
 * @param bool   $is_take_over Optional. Whether to take over from someone else. Default false.
 * @return array The `lock`, and the current values in `saved`. Or who is editing the post in `lockedBy`.
 */
function wp_admin_app_lock_post( $post_type, $id, $is_take_over = false ) {
	$post      = get_post( $id );
	$locked_by = wp_admin_app_get_post_editor( $post );
	if ( $locked_by && ! ( $is_take_over && $locked_by['canTakeOver'] ) ) {
		return array( 'lockedBy' => $locked_by );
	}
	$lock = wp_set_post_lock( $id );
	return array(
		'lock'  => $lock ? implode( ':', $lock ) : '',
		// Someone else may have changed them since the form has loaded.
		'saved' => wp_admin_app_get_saved_post( $post ),
	);
}
