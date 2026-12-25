<?php
/**
 * Admin app: quick edit and bulk edit in the list of posts.
 *
 * The values come from the REST API and go back to it, so it checks what the user
 * can change and which values are valid.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Returns what quick edit shows: the values of a post, its fields, and their layout.
 *
 * @param string $post_type The post type.
 * @param int[]  $ids       The IDs of the posts. With more than one, it is a bulk edit.
 * @return array|WP_Error The `ids`, `title`, `item`, `fields`, `form` and `modules`, and whether it
 *                        `needsControls` that are not in DataForm. An error when the user can not edit the posts.
 */
function wp_admin_app_get_quick_edit( $post_type, $ids ) {
	$ids = wp_parse_id_list( $ids );
	foreach ( $ids as $id ) {
		// Nobody can edit what is in the trash.
		if ( get_post_type( $id ) !== $post_type || 'trash' === get_post_status( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'not_allowed', __( 'Sorry, you are not allowed to do that.' ), array( 'status' => 403 ) );
		}
	}

	$is_bulk = count( $ids ) > 1;
	$item    = array();
	if ( ! $is_bulk ) {
		$request            = new WP_REST_Request( 'GET', rest_get_route_for_post( $ids[0] ) );
		$request['context'] = 'edit';
		$response           = rest_do_request( $request );
		if ( $response->is_error() ) {
			return $response->as_error();
		}
		foreach ( $response->get_data() as $name => $value ) {
			$item[ $name ] = is_array( $value ) && isset( $value['raw'] ) ? $value['raw'] : $value;
		}
	}

	$fields = wp_admin_app_get_quick_edit_fields( $post_type, $ids );
	foreach ( $fields as &$field ) {
		// The form can have a value that nobody can choose: none in a bulk edit, or a
		// user who was deleted. The API checks the values that change.
		$field['isValid'] = array( 'elements' => false ) + ( $field['isValid'] ?? array() );
		if ( isset( $field['terms'] ) ) {
			$item[ $field['id'] ] = $field['terms'];
			unset( $field['terms'] );
		}
		$control = $field['Edit'] ?? null;
		if ( 'radio' === $control ) {
			$field['Edit'] = 'select';
		} elseif ( in_array( $field['type'] ?? '', array( 'date', 'datetime' ), true ) && ( null === $control || is_string( $control ) ) ) {
			// A calendar for each date would be most of the form.
			$field['Edit'] = array(
				'control' => $control ?? $field['type'],
				'compact' => true,
			);
		}
		if ( $is_bulk ) {
			$field = _wp_admin_app_get_bulk_edit_field( $field );
		}
	}
	unset( $field );
	$modules = wp_admin_app_get_form_modules( $post_type, array_keys( $fields ) );
	$large   = wp_list_filter( wp_get_registered_entity_field_modules( 'postType', $post_type ), array( 'id' => WP_Entity_Fields_Registry::CONTROLS_MODULE ) );
	$large   = array_merge( array(), ...array_column( $large, 'fields' ) );
	return array(
		'ids'           => $ids,
		'item'          => $item,
		'fields'        => wp_admin_app_prepare_form_fields( array_values( $fields ), $item ),
		'modules'       => $modules,
		'needsControls' => (bool) array_merge( $modules, array_intersect( $large, array_keys( $fields ) ) ),
		'form'          => array(
			'layout' => array(
				'type'          => 'regular',
				'labelPosition' => 'top',
			),
			'fields' => _wp_admin_app_stack_form_fields( wp_admin_app_get_quick_edit_layout( $post_type, $fields, $is_bulk ) ),
		),
	);
}

/**
 * Changes a field for a bulk edit: it is empty at first, because the posts can have different values, and that is no change.
 *
 * @access private
 *
 * @param array $field The field.
 * @return array The field.
 */
function _wp_admin_app_get_bulk_edit_field( $field ) {
	$no_change                    = html_entity_decode( __( '&mdash; No Change &mdash;' ), ENT_QUOTES, 'UTF-8' );
	$field['placeholder']         = wp_admin_app_get_label( preg_replace( '/^[\s—]+|[\s—]+$/u', '', $no_change ) );
	$field['isValid']['required'] = false;
	if ( 'ping_status' === $field['id'] ) {
		// A checkbox would say that it is off.
		$field['type']     = 'text';
		$field['Edit']     = 'select';
		$field['elements'] = array(
			array(
				'value' => 'open',
				'label' => __( 'Yes' ),
			),
			array(
				'value' => 'closed',
				'label' => __( 'No' ),
			),
		);
	}
	// A combobox shows the placeholder.
	if ( ! empty( $field['elements'] ) && 'combobox' !== ( $field['Edit'] ?? '' ) ) {
		$elements = array(
			array(
				'value' => '',
				'label' => $field['placeholder'],
			),
		);
		foreach ( $field['elements'] as $element ) {
			if ( '' === $element['value'] && 'template' === $field['id'] ) {
				$element['value'] = 'default';
			}
			if ( '' !== $element['value'] ) {
				$elements[] = $element;
			}
		}
		$field['elements'] = $elements;
	}
	return $field;
}

/**
 * Returns the fields that quick edit has, with the values to choose from.
 *
 * @param string $post_type The post type.
 * @param int[]  $ids       The IDs of the posts.
 * @return array[] The fields, by ID.
 */
function wp_admin_app_get_quick_edit_fields( $post_type, $ids ) {
	$type   = get_post_type_object( $post_type );
	$post   = get_post( $ids[0] );
	$fields = array();
	foreach ( wp_get_registered_entity_fields( 'postType', $post_type ) as $field ) {
		// These need the editor, or only show a value.
		if ( empty( $field['readOnly'] ) && ! in_array( $field['id'], array( 'featured_media', 'notesCount', 'discussion', 'post-content-info', 'scheduled_date' ), true ) ) {
			$fields[ $field['id'] ] = array_intersect_key( $field, array_flip( array( 'id', 'label', 'description', 'type', 'placeholder', 'elements', 'format', 'Edit', 'isValid', 'visibleWhen' ) ) );
		}
	}

	if ( isset( $fields['status'] ) ) {
		$can_publish                  = current_user_can( $type->cap->publish_posts );
		$fields['status']['Edit']     = 'radio';
		$fields['status']['elements'] = array_values(
			array_filter(
				$fields['status']['elements'],
				static function ( $element ) use ( $post, $can_publish ) {
					return $element['value'] === $post->post_status
						|| in_array( $element['value'], array( 'draft', 'pending' ), true )
						// The date decides about a scheduled post, and the action for the Trash keeps the status for the way back.
						|| $can_publish && ! in_array( $element['value'], array( 'future', 'trash' ), true );
				}
			)
		);
	}
	if ( ! current_user_can( $type->cap->publish_posts ) ) {
		// They can not protect a post on the classic screens either.
		unset( $fields['password'] );
	} elseif ( isset( $fields['password'] ) ) {
		$fields['password']['visibleWhen'] = array(
			'field'    => 'status',
			'operator' => 'isNot',
			'value'    => 'private',
		);
	}
	if ( isset( $fields['author'] ) && current_user_can( $type->cap->edit_others_posts ) ) {
		$fields['author']['elements'] = wp_admin_app_get_authors( $post_type );
		// Someone who can not write such posts anymore is still the author.
		$author = $post ? get_userdata( $post->post_author ) : false;
		if ( $author && ! in_array( $author->ID, array_column( $fields['author']['elements'], 'value' ), true ) ) {
			$fields['author']['elements'][] = array(
				'value' => $author->ID,
				'label' => $author->display_name,
			);
		}
	} else {
		unset( $fields['author'] );
	}
	if ( isset( $fields['template'] ) ) {
		$fields['template']['elements'] = array(
			array(
				'value' => '',
				'label' => __( 'Default template' ),
			),
		);
		foreach ( get_page_templates( $post ) as $label => $value ) {
			$fields['template']['elements'][] = compact( 'value', 'label' );
		}
		if ( count( $fields['template']['elements'] ) < 2 ) {
			unset( $fields['template'] );
		}
	}
	if ( is_post_type_hierarchical( $post_type ) && array_sum( (array) wp_count_posts( $post_type ) ) <= 5000 ) {
		$elements = array(
			array(
				'value' => 0,
				'label' => __( 'Main Page (no parent)' ),
			),
		);
		foreach ( get_pages(
			array(
				'post_type'    => $post_type,
				'exclude_tree' => $ids,
				'sort_column'  => 'menu_order, post_title',
			)
		) as $page ) {
			$elements[] = array(
				'value' => $page->ID,
				'label' => str_repeat( '— ', count( get_post_ancestors( $page ) ) ) . html_entity_decode( wp_strip_all_tags( get_the_title( $page ) ), ENT_QUOTES, 'UTF-8' ),
			);
		}
		$fields['parent'] = array(
			'id'       => 'parent',
			'label'    => __( 'Parent' ),
			'type'     => 'integer',
			'Edit'     => 'combobox',
			'elements' => $elements,
		);
	} else {
		unset( $fields['parent'] );
	}
	if ( post_type_supports( $post_type, 'page-attributes' ) ) {
		$fields['menu_order'] = array(
			'id'    => 'menu_order',
			'label' => __( 'Order' ),
			'type'  => 'integer',
		);
	}
	if ( post_type_supports( $post_type, 'post-formats' ) && current_theme_supports( 'post-formats' ) ) {
		$fields['format'] = array(
			'id'       => 'format',
			'label'    => __( 'Format' ),
			'type'     => 'text',
			'elements' => array(),
		);
		foreach ( array_intersect_key( get_post_format_strings(), array_flip( array_merge( array( 'standard' ), get_theme_support( 'post-formats' )[0] ?? array() ) ) ) as $value => $label ) {
			$fields['format']['elements'][] = compact( 'value', 'label' );
		}
	}

	foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
		if ( ! $taxonomy->show_in_quick_edit || ! $taxonomy->show_in_rest || ! current_user_can( $taxonomy->cap->assign_terms ) ) {
			continue;
		}
		$counts = array();
		$names  = array();
		foreach ( wp_get_object_terms( $ids, $taxonomy->name, array( 'fields' => 'all_with_object_id' ) ) as $term ) {
			$counts[ $term->term_id ] = ( $counts[ $term->term_id ] ?? 0 ) + 1;
			$names[ $term->term_id ]  = html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
		}
		$some  = array();
		$terms = array();
		foreach ( $names as $term_id => $name ) {
			if ( $counts[ $term_id ] < count( $ids ) ) {
				$some[] = $name;
			} else {
				$terms[] = array(
					'id'   => $term_id,
					'name' => $name,
				);
			}
		}

		$id    = wp_admin_app_get_taxonomy_field_id( $taxonomy );
		$field = array(
			'id'          => $id,
			'label'       => $taxonomy->labels->name,
			'description' => '',
			'terms'       => $terms,
			'searchPath'  => rest_get_route_for_taxonomy_items( $taxonomy->name ),
			'canCreate'   => ! $taxonomy->hierarchical,
		);
		if ( ! $taxonomy->hierarchical ) {
			$field['description'] = __( 'Press Enter to create a new one.' );
		}
		// As on the classic list, a bulk edit removes categories, but only adds tags.
		if ( count( $ids ) > 1 && ! $taxonomy->hierarchical ) {
			/* translators: %s: The name of a taxonomy, such as "Tags". */
			$field['label']       = sprintf( __( '%s to add' ), $taxonomy->labels->name );
			$field['description'] = __( 'The items keep the ones that they have.' ) . ' ' . $field['description'];
			$field['terms']       = array();
		} elseif ( $some ) {
			/* translators: %l: A list of categories. */
			$field['description'] = wp_sprintf( __( 'On some of the items: %l.' ), $some );
		}
		$fields[ $id ] = $field;
	}
	return $fields;
}

/**
 * Returns the name that the REST API has for the terms of a post.
 *
 * @param WP_Taxonomy $taxonomy The taxonomy.
 * @return string The name.
 */
function wp_admin_app_get_taxonomy_field_id( $taxonomy ) {
	return $taxonomy->rest_base ? $taxonomy->rest_base : $taxonomy->name;
}

/**
 * Returns the layout of quick edit: the one of the post type, without the fields
 * that quick edit does not have, and with those of the classic quick edit.
 *
 * @param string     $post_type   The post type.
 * @param array[]    $fields      The fields, by ID.
 * @param bool       $is_bulk     Whether the edit is for several posts.
 * @param array|null $form_fields Optional. The entries of the form. Default null, for those of the post type.
 * @return array The fields of the form.
 */
function wp_admin_app_get_quick_edit_layout( $post_type, $fields, $is_bulk, $form_fields = null ) {
	if ( $is_bulk ) {
		$fields = array_filter(
			$fields,
			static function ( $field ) {
				return isset( $field['searchPath'] ) || in_array( $field['id'], array( 'status', 'author', 'comment_status', 'ping_status', 'format', 'template', 'parent' ), true )
					// What several posts can have in common is a choice. A title or an ISBN is not.
					|| str_starts_with( $field['id'], 'meta.' ) && ! empty( $field['elements'] ) && 'array' !== ( $field['type'] ?? '' );
			}
		);
	}

	$shown  = array();
	$filter = static function ( $layout ) use ( &$filter, &$shown, $fields, $is_bulk ) {
		$result = array();
		foreach ( $layout as $field ) {
			$id = is_array( $field ) ? $field['id'] : $field;
			if ( is_array( $field ) && isset( $field['children'] ) ) {
				$field['children'] = $filter( $field['children'] );
				if ( ! $field['children'] ) {
					continue;
				}
				// The values of several posts can be different.
				$field['layout']['showPlaceholderIfEmpty'] = $is_bulk;

				$summary = $field['layout']['summary'] ?? null;
				if ( $summary && is_string( $summary ) && ! isset( $fields[ $summary ] ) ) {
					$child                      = $field['children'][0];
					$field['layout']['summary'] = is_array( $child ) ? $child['id'] : $child;
				}
			} elseif ( ! isset( $fields[ $id ] ) || $is_bulk && str_starts_with( $id, 'meta.' ) ) {
				// In a bulk edit, each of them gets a row at the end.
				continue;
			} elseif ( is_array( $field ) ) {
				unset( $field['layout']['summary'] );
			}
			$shown[ $id ] = true;
			$result[]     = $field;
		}
		return $result;
	};

	$layout = $filter( $form_fields ?? wp_get_entity_view_config( 'postType', $post_type )['form']['fields'] ?? array() );
	$rest   = array_diff_key( $fields, $shown );
	if ( isset( $rest['title'] ) ) {
		array_unshift( $layout, wp_admin_app_get_title_layout() );
		unset( $rest['title'] );
	}
	return array_merge( $layout, array_keys( $rest ) );
}

/**
 * Returns the layout of the title in a form with rows.
 *
 * @return array The entry of the form.
 */
function wp_admin_app_get_title_layout() {
	return array(
		'id'     => 'title',
		'layout' => array(
			'type'          => 'regular',
			'labelPosition' => 'top',
		),
	);
}

/**
 * Puts the fields of a form below each other. The cards are for a page, and the entries that open a popover for a
 * sidebar. The rows, details and headings that a plugin has for its fields stay.
 *
 * @access private
 *
 * @param array $layout The fields of the form.
 * @return array The fields without cards and popovers.
 */
function _wp_admin_app_stack_form_fields( $layout ) {
	$fields = array();
	foreach ( $layout as $field ) {
		if ( ! is_array( $field ) || ! isset( $field['children'] ) ) {
			$fields[] = is_array( $field ) ? $field['id'] : $field;
			continue;
		}
		$children = _wp_admin_app_stack_form_fields( $field['children'] );
		if ( in_array( $field['layout']['type'] ?? 'panel', array( 'panel', 'card' ), true ) ) {
			array_push( $fields, ...$children );
		} else {
			$fields[] = array( 'children' => $children ) + $field;
		}
	}
	return $fields;
}

/**
 * Returns the IDs of terms, and creates those that do not exist.
 *
 * @param WP_Taxonomy    $taxonomy The taxonomy.
 * @param (int|string)[] $terms    The ID of each term, or the name of a new one.
 * @return int[]|WP_Error The IDs, or an error when the user can not create one.
 */
function wp_admin_app_get_or_create_terms( $taxonomy, $terms ) {
	$ids = array();
	foreach ( $terms as $term ) {
		if ( ! is_string( $term ) ) {
			$ids[] = (int) $term;
			continue;
		}
		// The API checks what the user can do.
		$request = new WP_REST_Request( 'POST', rest_get_route_for_taxonomy_items( $taxonomy->name ) );
		$request->set_body_params( array( 'name' => $term ) );
		$response = rest_do_request( $request );
		$error    = $response->as_error();
		if ( ! $error ) {
			$ids[] = $response->get_data()['id'];
		} elseif ( 'term_exists' === $error->get_error_code() ) {
			// Someone else can have created it in the meantime.
			$ids[] = $error->get_error_data()['term_id'];
		} else {
			return $error;
		}
	}
	return $ids;
}

/**
 * Saves the changes of quick edit or bulk edit.
 *
 * @param string $post_type The post type.
 * @param int[]  $ids       The IDs of the posts.
 * @param array  $changes   The new values, as the REST API accepts them. For a taxonomy, the terms to `add`, by
 *                          their ID or the name of a new one, and the IDs of those to `remove`.
 * @return array The number of posts that were `done`, the messages in `errors`, and
 *               those for a field in `fieldErrors`.
 */
function wp_admin_app_save_quick_edit( $post_type, $ids, $changes ) {
	$result  = array(
		'done'        => 0,
		'errors'      => array(),
		'fieldErrors' => array(),
	);
	$changes = is_array( $changes ) ? $changes : array();
	$ids     = wp_parse_id_list( $ids );
	if ( count( $ids ) > 1 && is_array( $changes['meta'] ?? null ) ) {
		// Someone chose "No Change" again.
		$changes['meta'] = array_filter( $changes['meta'], static fn( $value ) => null !== $value && '' !== $value );
	}
	if ( count( $ids ) > 1 ) {
		$changes = array_filter( $changes, static fn( $value ) => null !== $value && '' !== $value );
		if ( 'default' === ( $changes['template'] ?? '' ) ) {
			$changes['template'] = '';
		}
	}

	$term_changes = array();
	foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
		$name = wp_admin_app_get_taxonomy_field_id( $taxonomy );
		if ( ! $taxonomy->show_in_rest || ! is_array( $changes[ $name ] ?? null ) ) {
			continue;
		}
		$added = wp_admin_app_get_or_create_terms( $taxonomy, (array) ( $changes[ $name ]['add'] ?? array() ) );
		if ( is_wp_error( $added ) ) {
			$result['fieldErrors'][ $name ] = $added->get_error_message();
			return $result;
		}
		$term_changes[ $name ] = array( $taxonomy->name, $added, wp_parse_id_list( $changes[ $name ]['remove'] ?? array() ) );
		unset( $changes[ $name ] );
	}

	foreach ( $ids as $id ) {
		$user = wp_check_post_lock( $id );
		if ( $user ) {
			/* translators: 1: Title of a post. 2: Name of a user. */
			$result['errors'][] = sprintf( __( '%2$s is editing “%1$s”.' ), get_the_title( $id ), get_userdata( $user )->display_name );
			continue;
		}
		if ( get_post_type( $id ) !== $post_type ) {
			$result['errors'][] = __( 'Sorry, you are not allowed to do that.' );
			continue;
		}

		// The API checks what the user can do, and the values.
		$request = new WP_REST_Request( 'POST', rest_get_route_for_post( $id ) );
		$request->set_body_params( $changes );
		foreach ( $term_changes as $name => list( $taxonomy, $added, $removed ) ) {
			$terms = wp_get_object_terms( $id, $taxonomy, array( 'fields' => 'ids' ) );
			$terms = array_values( array_unique( array_merge( array_diff( $terms, $removed ), $added ) ) );
			if ( ! $terms && 'category' === $taxonomy && 'post' === $post_type ) {
				// The API does not do that, but the classic list does.
				$terms = array( (int) get_option( 'default_category' ) );
			}
			$request[ $name ] = $terms;
		}
		$response = rest_do_request( $request );
		if ( ! $response->is_error() ) {
			++$result['done'];
			continue;
		}
		$error  = $response->as_error();
		$params = $error->get_error_data()['params'] ?? array();
		if ( $params ) {
			$result['fieldErrors'] += $params;
		} else {
			$result['errors'][] = $error->get_error_message();
		}
	}
	$result['errors'] = array_values( array_unique( $result['errors'] ) );
	return $result;
}
