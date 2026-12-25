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
 * @return array|WP_Error The `ids`, `title`, `item`, `fields` and `form`. An error when the user can not edit the posts.
 */
function wp_admin_app_get_quick_edit( $post_type, $ids ) {
	$ids = wp_parse_id_list( $ids );
	foreach ( $ids as $id ) {
		if ( get_post_type( $id ) !== $post_type || ! current_user_can( 'edit_post', $id ) ) {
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
		if ( $is_bulk ) {
			$field['placeholder'] = html_entity_decode( __( '&mdash; No Change &mdash;' ), ENT_QUOTES, 'UTF-8' );
		}
	}
	unset( $field );
	return array(
		'ids'    => $ids,
		'item'   => $item,
		'fields' => array_values( $fields ),
		'form'   => array(
			'layout' => array(
				'type'                   => 'panel',
				'showPlaceholderIfEmpty' => $is_bulk,
			),
			'fields' => wp_admin_app_get_quick_edit_layout( $post_type, $fields, $is_bulk ),
		),
	);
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
		if ( empty( $field['readOnly'] ) && ! str_starts_with( $field['id'], 'meta.' ) && ! in_array( $field['id'], array( 'featured_media', 'notesCount', 'discussion', 'post-content-info', 'scheduled_date' ), true ) ) {
			$fields[ $field['id'] ] = array_intersect_key( $field, array_flip( array( 'id', 'label', 'description', 'type', 'placeholder', 'elements', 'Edit', 'isValid' ) ) );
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
	if ( isset( $fields['password'] ) ) {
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

		$id    = $taxonomy->rest_base ? $taxonomy->rest_base : $taxonomy->name;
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
 * Returns the layout of quick edit: the one of the post type, without the fields
 * that quick edit does not have, and with those of the classic quick edit.
 *
 * @param string  $post_type The post type.
 * @param array[] $fields    The fields, by ID.
 * @param bool    $is_bulk   Whether the edit is for several posts.
 * @return array The fields of the form.
 */
function wp_admin_app_get_quick_edit_layout( $post_type, $fields, $is_bulk ) {
	if ( $is_bulk ) {
		$fields = array_filter(
			$fields,
			static function ( $field ) {
				return isset( $field['searchPath'] ) || in_array( $field['id'], array( 'status', 'author', 'comment_status', 'ping_status', 'format', 'template', 'parent' ), true );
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
			} elseif ( ! isset( $fields[ $id ] ) ) {
				continue;
			} elseif ( is_array( $field ) ) {
				unset( $field['layout']['summary'] );
			}
			$shown[ $id ] = true;
			$result[]     = $field;
		}
		return $result;
	};

	$layout = $filter( wp_get_entity_view_config( 'postType', $post_type )['form']['fields'] ?? array() );
	$rest   = array_diff_key( $fields, $shown );
	if ( isset( $rest['title'] ) ) {
		array_unshift(
			$layout,
			array(
				'id'     => 'title',
				'layout' => array(
					'type'          => 'regular',
					'labelPosition' => 'top',
				),
			)
		);
		unset( $rest['title'] );
	}
	return array_merge( $layout, array_keys( $rest ) );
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

	$term_changes = array();
	foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
		$name = $taxonomy->rest_base ? $taxonomy->rest_base : $taxonomy->name;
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
