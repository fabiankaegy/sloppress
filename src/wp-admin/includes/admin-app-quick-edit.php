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
 * @param string $nonce     The nonce of the screen.
 * @param int[]  $ids       The IDs of the posts. With more than one, it is a bulk edit.
 * @return array The `ids`, `title`, `item`, `fields`, `form` and `modules`.
 * @throws RuntimeException When the user can not edit the posts.
 */
function wp_admin_app_get_quick_edit( $post_type, $nonce, $ids ) {
	wp_admin_app_check_post_list_request( $post_type, $nonce );

	$ids = wp_parse_id_list( $ids );
	foreach ( $ids as $id ) {
		if ( get_post_type( $id ) !== $post_type || ! current_user_can( 'edit_post', $id ) ) {
			throw new RuntimeException( 'The user can not edit these posts.' );
		}
	}

	$is_bulk = count( $ids ) > 1;
	$item    = $is_bulk ? array() : wp_admin_app_get_raw_values( wp_admin_app_get_rest_post( $ids[0] )->get_data() );

	$fields = wp_admin_app_get_quick_edit_fields( $post_type, $ids );
	foreach ( $fields as &$field ) {
		// The form can have a value that nobody can choose: none in a bulk edit, or a
		// user who was deleted. The API checks the values that change.
		$field['isValid'] = array( 'elements' => false ) + ( $field['isValid'] ?? array() );
		if ( $is_bulk ) {
			$field['placeholder']         = html_entity_decode( __( '&mdash; No Change &mdash;' ), ENT_QUOTES, 'UTF-8' );
			$field['isValid']['required'] = false;
			if ( 'array' === ( $field['type'] ?? '' ) ) {
				$field['description'] = __( 'Adds to what each item has.' );
			} elseif ( str_starts_with( $field['id'], 'meta.' ) && ! empty( $field['elements'] ) ) {
				// An empty value is no change, so it can not be a choice.
				$field['elements'] = array_merge(
					array(
						array(
							'value' => '',
							'label' => $field['placeholder'],
						),
					),
					array_values( array_filter( $field['elements'], static fn( $element ) => '' !== $element['value'] ) )
				);
			}
		}
	}
	unset( $field );
	return array(
		'ids'     => $ids,
		'item'    => $item,
		'fields'  => wp_admin_app_prepare_form_fields( array_values( $fields ), $item ),
		'modules' => wp_admin_app_get_form_modules( $post_type, array_keys( $fields ) ),
		'form'    => array(
			'layout' => array(
				'type'                   => 'panel',
				'showPlaceholderIfEmpty' => $is_bulk,
			),
			'fields' => wp_admin_app_flatten_form_cards( wp_admin_app_get_quick_edit_layout( $post_type, $fields, $is_bulk ) ),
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
						// The date decides about a scheduled post.
						|| $can_publish && 'future' !== $element['value'];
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
		// The control lists all terms, which is too much for a taxonomy with many.
		if ( $taxonomy->show_in_quick_edit && $taxonomy->show_in_rest && current_user_can( $taxonomy->cap->assign_terms ) && (int) wp_count_terms( array( 'taxonomy' => $taxonomy->name ) ) <= 250 ) {
			$id            = wp_admin_app_get_taxonomy_field_id( $taxonomy );
			$fields[ $id ] = array(
				'id'       => $id,
				'label'    => $taxonomy->labels->name,
				'type'     => 'array',
				'elements' => wp_admin_app_get_terms( $taxonomy->name ),
			);
		}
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
		$taxonomies = array_map( 'wp_admin_app_get_taxonomy_field_id', get_object_taxonomies( $post_type, 'objects' ) );
		$shared     = array_merge( array( 'status', 'author', 'comment_status', 'ping_status', 'format', 'template', 'parent' ), $taxonomies );
		$fields     = array_filter(
			$fields,
			// What several posts can have in common is a choice. A title or an ISBN is not.
			static fn( $field ) => in_array( $field['id'], $shared, true ) || str_starts_with( $field['id'], 'meta.' ) && ! empty( $field['elements'] ) && 'array' !== ( $field['type'] ?? '' )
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
 * Replaces the cards of a form with the fields in them. The cards are for a page, and
 * quick edit has a row for each field.
 *
 * @param array $layout The fields of the form.
 * @return array The fields without cards.
 */
function wp_admin_app_flatten_form_cards( $layout ) {
	$rows = array();
	foreach ( $layout as $field ) {
		$is_card = is_array( $field ) && 'card' === ( $field['layout']['type'] ?? '' );
		foreach ( $is_card ? $field['children'] : array( $field ) as $row ) {
			$rows[] = 'title' === $row ? wp_admin_app_get_title_layout() : $row;
		}
	}
	return $rows;
}

/**
 * Saves the changes of quick edit or bulk edit.
 *
 * @param string $post_type The post type.
 * @param string $nonce     The nonce of the screen.
 * @param int[]  $ids       The IDs of the posts.
 * @param array  $changes   The new values, as the REST API accepts them.
 * @return array The number of posts that were `done`, the messages in `errors`, and
 *               those for a field in `fieldErrors`.
 */
function wp_admin_app_save_quick_edit( $post_type, $nonce, $ids, $changes ) {
	$problem = wp_admin_app_get_post_list_problem( $post_type, $nonce );
	$result  = array(
		'done'        => 0,
		'errors'      => $problem ? array( $problem ) : array(),
		'fieldErrors' => array(),
	);
	if ( $problem ) {
		return $result;
	}
	$changes = is_array( $changes ) ? $changes : array();
	$ids     = wp_parse_id_list( $ids );
	$terms   = array();
	if ( count( $ids ) > 1 ) {
		if ( is_array( $changes['meta'] ?? null ) ) {
			// Someone chose "No Change" again.
			$changes['meta'] = array_filter( $changes['meta'], static fn( $value ) => null !== $value && '' !== $value );
		}
		foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
			$field = wp_admin_app_get_taxonomy_field_id( $taxonomy );
			if ( is_array( $changes[ $field ] ?? null ) ) {
				$terms[ $field ] = $taxonomy->name;
			}
		}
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
		foreach ( $terms as $field => $taxonomy ) {
			// Like on the classic list, nobody loses a term in a bulk edit.
			$request->set_param( $field, array_values( array_unique( array_merge( wp_get_object_terms( $id, $taxonomy, array( 'fields' => 'ids' ) ), $changes[ $field ] ) ) ) );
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
