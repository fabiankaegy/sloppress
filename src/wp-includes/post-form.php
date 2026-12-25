<?php
/**
 * Forms for posts: registered meta as fields, and the form of post types without a content editor.
 *
 * @package WordPress
 */

/**
 * Registers the labelled meta of each post type as fields.
 *
 * A meta key becomes the field `meta.<name>` when it has a `label`, and is shown in
 * the REST API or has the `field` argument. The label is the opt-in: without one
 * there is nothing to show, and meta that a block or a plugin already edits stays
 * out of forms.
 *
 * Plugins can refine a field with wp_update_entity_fields(), for example to
 * make it required.
 */
function wp_register_post_meta_fields() {
	foreach ( get_post_types() as $post_type ) {
		if ( ! post_type_supports( $post_type, 'custom-fields' ) ) {
			continue;
		}

		$fields = array();
		$meta   = get_registered_meta_keys( 'post', $post_type ) + get_registered_meta_keys( 'post' );
		foreach ( $meta as $key => $args ) {
			$field = wp_get_post_meta_field( $key, $args );
			if ( $field ) {
				$fields[] = $field;
			}
		}

		if ( $fields ) {
			wp_register_entity_fields( 'core', 'postType', $post_type, $fields );
		}
	}
}

/**
 * Builds the field for a registered meta key.
 *
 * The REST API schema of the meta decides the control and the rules, so that the
 * form refuses what the server would refuse. An object becomes a group of fields,
 * and a list of objects a repeater.
 *
 * The `field` argument of register_meta() changes the result. It has the same
 * properties as a field for wp_register_entity_fields(). The fields inside of a
 * group or a repeater are changed by their id.
 *
 * @param string $key  The meta key.
 * @param array  $args The arguments the meta was registered with.
 * @return array|null The field, or null if the meta cannot be shown in a form.
 */
function wp_get_post_meta_field( $key, $args ) {
	$changes = $args['field'] ?? array();
	if ( empty( $args['label'] ) || false === $changes || ( empty( $args['show_in_rest'] ) && ! $changes ) ) {
		return null;
	}

	$rest   = is_array( $args['show_in_rest'] ) ? $args['show_in_rest'] : array();
	$schema = ( $rest['schema'] ?? array() ) + array( 'type' => $args['type'] );

	// Several rows with the same key are an array in the REST API.
	if ( empty( $args['single'] ) ) {
		$schema = array(
			'type'  => 'array',
			'items' => $schema,
		);
	}

	$schema['title']       = $args['label'];
	$schema['description'] = $args['description'];

	$field = _wp_get_field_for_schema( 'meta.' . ( ! empty( $rest['name'] ) ? $rest['name'] : $key ), $schema );
	if ( is_array( $changes ) ) {
		$field = _wp_change_field( $field, $changes );
	}
	if ( isset( $field['Edit']['fields'] ) ) {
		$field['Edit'] += array( 'control' => 'array' === $schema['type'] ? 'repeater' : 'group' );
	}

	// There is no control for lists of numbers, for example, unless the meta names one.
	if ( empty( $field['type'] ) && empty( $field['Edit'] ) ) {
		return null;
	}

	return $field + array(
		// The REST API cannot sort or filter posts by meta.
		'enableSorting' => false,
		'filterBy'      => false,
	);
}

/**
 * Builds a field from a JSON schema.
 *
 * @param string $id     The id of the field.
 * @param array  $schema The schema of its value.
 * @return array The field. Without a `type`, there is no control for the value.
 */
function _wp_get_field_for_schema( $id, $schema ) {
	$format  = $schema['format'] ?? '';
	$formats = array(
		'date'      => 'date',
		'date-time' => 'datetime',
		'email'     => 'email',
		'hex-color' => 'color',
		'uri'       => 'url',
	);
	$types   = array(
		'string'  => $formats[ $format ] ?? 'text',
		'integer' => 'integer',
		'number'  => 'number',
		'boolean' => 'boolean',
	);
	$type    = is_string( $schema['type'] ?? null ) ? $schema['type'] : '';
	$items   = 'array' === $type ? ( $schema['items'] ?? array() ) : array();

	// The control for a list without a control of its own has texts.
	if ( 'string' === ( $items['type'] ?? '' ) ) {
		$types['array'] = 'array';
	}

	$field = array_filter(
		array(
			'id'          => $id,
			'type'        => $types[ $type ] ?? null,
			'label'       => ! empty( $schema['title'] ) ? $schema['title'] : _wp_get_field_label( $id ),
			'description' => $schema['description'] ?? null,
			'readOnly'    => ! empty( $schema['readonly'] ),
		)
	);

	// Many numbers are not amounts, such as a year, an ID or a coordinate.
	if ( 'integer' === $type ) {
		$field['format'] = array( 'separatorThousand' => '' );
	} elseif ( 'number' === $type ) {
		$field['format'] = array(
			'separatorThousand' => '',
			'decimals'          => 'any',
		);
	}

	if ( 'boolean' === $type ) {
		// A checkbox is for choosing several, or for agreeing to something.
		$field['Edit'] = 'toggle';
	} elseif ( 'date' === $format || 'date-time' === $format ) {
		$field['Edit'] = array(
			'control' => $field['type'],
			'compact' => true,
		);
	} elseif ( 'textarea-field' === $format ) {
		$field['Edit'] = array(
			'control' => 'textarea',
			'rows'    => 4,
		);
	} elseif ( 'object' === $type && ! empty( $schema['properties'] ) ) {
		$field['Edit'] = array(
			'control' => 'group',
			'fields'  => _wp_get_fields_for_properties( $schema ),
		);
	} elseif ( ! empty( $items['properties'] ) ) {
		$field['Edit'] = array(
			'control' => 'repeater',
			'fields'  => _wp_get_fields_for_properties( $items ),
		);
	}

	foreach ( $items['enum'] ?? $schema['enum'] ?? array() as $option ) {
		$field['elements'][] = array(
			'value' => $option,
			'label' => '' === $option ? __( 'None' ) : _wp_get_field_label( (string) $option ),
		);
	}

	$rules = array(
		'minimum'   => 'min',
		'maximum'   => 'max',
		'minLength' => 'minLength',
		'maxLength' => 'maxLength',
		'minItems'  => 'minLength',
		'maxItems'  => 'maxLength',
		'pattern'   => 'pattern',
	);
	foreach ( $rules as $keyword => $rule ) {
		if ( isset( $schema[ $keyword ] ) ) {
			$field['isValid'][ $rule ] = $schema[ $keyword ];
		}
	}

	return $field;
}

/**
 * Builds the fields for the properties of an object in a JSON schema.
 *
 * @param array $schema The schema of the object.
 * @return array[] The fields.
 */
function _wp_get_fields_for_properties( $schema ) {
	$fields = array();
	foreach ( $schema['properties'] as $name => $property ) {
		$field = _wp_get_field_for_schema( $name, $property );
		if ( true === ( $property['required'] ?? null ) || in_array( $name, (array) ( $schema['required'] ?? array() ), true ) ) {
			$field['isValid']['required'] = true;
		}
		$fields[] = $field;
	}
	return $fields;
}

/**
 * Makes a label from the name of a property or an option, such as "Hard cover" from `hard_cover`.
 *
 * @param string $name The name.
 * @return string The label.
 */
function _wp_get_field_label( $name ) {
	return ucfirst( str_replace( array( '-', '_' ), ' ', $name ) );
}

/**
 * Changes some properties of a field. The rules, the configuration of the control,
 * and the fields inside of it keep what is not changed.
 *
 * @param array $field   The field.
 * @param array $changes The properties to change.
 * @return array The changed field.
 */
function _wp_change_field( $field, $changes ) {
	if ( isset( $changes['isValid'], $field['isValid'] ) ) {
		$changes['isValid'] += $field['isValid'];
	}

	$edit = $changes['Edit'] ?? null;
	if ( is_array( $edit ) && ! isset( $edit['control'] ) ) {
		$edit += is_array( $field['Edit'] ?? null ) ? $field['Edit'] : array();
		if ( isset( $changes['Edit']['fields'], $field['Edit']['fields'] ) ) {
			$fields = array_column( $field['Edit']['fields'], null, 'id' );
			foreach ( $changes['Edit']['fields'] as $nested ) {
				$fields[ $nested['id'] ] = _wp_change_field( $fields[ $nested['id'] ] ?? array(), $nested );
			}
			$edit['fields'] = array_values( $fields );
		}
		$changes['Edit'] = $edit;
	}

	return array_merge( $field, $changes );
}

/**
 * Prepares the default form of a post type without a content editor.
 *
 * What the post consists of comes first, in cards. The settings follow in the
 * same order as for other post types.
 *
 * @param array  $config The default view configuration.
 * @param string $kind   The entity kind.
 * @param string $name   The entity name.
 * @return array The view configuration.
 */
function _wp_add_post_form_content( $config, $kind, $name ) {
	if ( 'postType' !== $kind || ! wp_post_type_uses_form( $name ) ) {
		return $config;
	}

	$config['form']['fields'] = _wp_add_content_card( $config['form']['fields'], $name );
	return $config;
}

/**
 * Adds a card with the title, the content and the excerpt to a form, before everything else.
 *
 * @param array  $form_fields The entries of the form.
 * @param string $post_type   The post type.
 * @return array The entries of the form.
 */
function _wp_add_content_card( $form_fields, $post_type ) {
	$features    = array(
		'title'   => 'title',
		'editor'  => 'content',
		'excerpt' => 'excerpt',
	);
	$children    = array_values( array_filter( $features, static fn( $feature ) => post_type_supports( $post_type, $feature ), ARRAY_FILTER_USE_KEY ) );
	$form_fields = array_values( array_filter( $form_fields, static fn( $field ) => ! in_array( $field['id'] ?? $field, $features, true ) ) );
	if ( $children ) {
		array_unshift(
			$form_fields,
			array(
				'id'       => 'content',
				'layout'   => array(
					'type'       => 'card',
					'withHeader' => false,
				),
				'children' => $children,
			)
		);
	}
	return $form_fields;
}

/**
 * Adds a card with the meta fields that the form of a post type does not show yet.
 *
 * It runs after the filters, so a plugin that puts a field into a card of its
 * own does not have to take it out of this one.
 *
 * @param array  $config The filtered view configuration.
 * @param string $kind   The entity kind.
 * @param string $name   The entity name.
 * @return array The view configuration.
 */
function _wp_add_unplaced_meta_fields( $config, $kind, $name ) {
	if ( 'postType' === $kind && wp_post_type_uses_form( $name ) ) {
		$config['form']['fields'] = _wp_add_meta_card( $config['form']['fields'] ?? array(), $name );
	}

	return $config;
}

/**
 * Adds a card with the meta fields of a post type that are not in a form yet.
 *
 * @param array  $form_fields The entries of the form.
 * @param string $post_type   The post type.
 * @return array The entries of the form, with the card if there is something to show in it.
 */
function _wp_add_meta_card( $form_fields, $post_type ) {
	$placed = array();
	$walk   = static function ( $fields ) use ( &$walk, &$placed ) {
		foreach ( $fields as $field ) {
			$placed[] = $field['id'] ?? $field;
			$walk( $field['children'] ?? array() );
		}
	};
	$walk( $form_fields );

	$ids = array();
	foreach ( wp_get_registered_entity_fields( 'postType', $post_type ) as $field ) {
		if ( str_starts_with( $field['id'], 'meta.' ) && ! in_array( $field['id'], $placed, true ) ) {
			$ids[] = $field['id'];
		}
	}

	if ( $ids ) {
		$form_fields[] = array(
			'id'       => 'meta',
			'label'    => __( 'Details' ),
			'layout'   => array(
				'type'          => 'card',
				'isCollapsible' => false,
				'headingLevel'  => 2,
			),
			'children' => $ids,
		);
	}

	return $form_fields;
}

/**
 * Returns the form that the block editor shows in its "Fields" view.
 *
 * It has the cards of the form of the post type, and the meta that is not in the
 * form yet. All other entries stay in the settings sidebar.
 *
 * @param string $post_type The post type.
 * @return array|null The form, or null if there are no fields to show.
 */
function wp_get_fields_view_form( $post_type ) {
	// Patterns, templates and the like are not made of fields.
	if ( ! post_type_supports( $post_type, 'editor' ) || ( get_post_type_object( $post_type )->_builtin && ! in_array( $post_type, array( 'post', 'page' ), true ) ) ) {
		return null;
	}

	$form  = wp_get_entity_view_config( 'postType', $post_type )['form'];
	$cards = array_values(
		array_filter(
			_wp_add_meta_card( $form['fields'] ?? array(), $post_type ),
			static function ( $field ) {
				return 'card' === ( $field['layout']['type'] ?? '' );
			}
		)
	);
	if ( ! $cards ) {
		return null;
	}

	if ( post_type_supports( $post_type, 'title' ) && ! in_array( 'title', array_merge( ...array_column( $cards, 'children' ) ), true ) ) {
		array_unshift(
			$cards,
			array(
				'id'       => 'content',
				'layout'   => array(
					'type'       => 'card',
					'withHeader' => false,
				),
				'children' => array( 'title' ),
			)
		);
	}

	return array( 'fields' => $cards ) + $form;
}

/**
 * Tells the block editor about the "Fields" view of the post.
 *
 * A post type opens in this view when it is registered with
 * `'supports' => array( 'editor' => array( 'default-view' => 'fields' ) )`.
 *
 * @param array                   $settings The editor settings.
 * @param WP_Block_Editor_Context $context  The current editor.
 * @return array The editor settings.
 */
function wp_add_fields_view_editor_setting( $settings, $context ) {
	if ( 'core/edit-post' !== $context->name || empty( $context->post ) ) {
		return $settings;
	}

	$post_type = $context->post->post_type;
	$form      = wp_get_fields_view_form( $post_type );
	if ( $form ) {
		$supports               = get_all_post_type_supports( $post_type )['editor'];
		$settings['fieldsView'] = array(
			'postType'  => $post_type,
			'form'      => $form,
			'isDefault' => is_array( $supports ) && in_array( 'fields', array_column( $supports, 'default-view' ), true ),
		);
	}

	return $settings;
}

/**
 * Checks whether posts of a type are edited in a form, because they have no content to write.
 *
 * @param string $post_type The post type.
 * @return bool Whether the post type uses a form.
 */
function wp_post_type_uses_form( $post_type ) {
	$post_type_object = get_post_type_object( $post_type );

	return $post_type_object
		&& ! $post_type_object->_builtin
		&& ! post_type_supports( $post_type, 'editor' );
}

// After the fields of core, and before plugins change them.
add_action( 'wp_entity_fields_api_init', 'wp_register_post_meta_fields', 1 );
add_filter( 'block_editor_settings_all', 'wp_add_fields_view_editor_setting', 10, 2 );
