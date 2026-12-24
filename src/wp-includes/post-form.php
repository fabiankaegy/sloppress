<?php
/**
 * Forms for posts: registered meta as fields, and the form of post types without a content editor.
 *
 * @package WordPress
 */

/**
 * Registers the labelled meta of each post type as fields.
 *
 * A meta key becomes the field `meta.<name>` when it is shown in the REST API
 * and has a `label`. The label is the opt-in: without one there is nothing to
 * show, and meta that a block or a plugin already edits stays out of forms.
 *
 * Plugins can refine a field with wp_update_entity_fields(), for example to
 * make it required.
 */
function wp_register_post_meta_fields() {
	foreach ( get_post_types( array( 'show_in_rest' => true ) ) as $post_type ) {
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
 * The rules in the REST API schema of the meta become the rules of the field,
 * so that the form refuses what the server would refuse.
 *
 * @param string $key  The meta key.
 * @param array  $args The arguments the meta was registered with.
 * @return array|null The field, or null if the meta cannot be shown in a form.
 */
function wp_get_post_meta_field( $key, $args ) {
	if ( empty( $args['show_in_rest'] ) || empty( $args['label'] ) ) {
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

	$formats = array(
		'date'           => 'date',
		'date-time'      => 'datetime',
		'email'          => 'email',
		'hex-color'      => 'color',
		'uri'            => 'url',
		'textarea-field' => 'text',
	);
	$types   = array(
		'string'  => $formats[ $schema['format'] ?? '' ] ?? 'text',
		'integer' => 'integer',
		'number'  => 'number',
		'boolean' => 'boolean',
		'array'   => 'array',
	);

	$type = is_string( $schema['type'] ) ? ( $types[ $schema['type'] ] ?? null ) : null;
	if ( ! $type || ( 'array' === $type && 'string' !== ( $schema['items']['type'] ?? '' ) ) ) {
		return null;
	}

	$field = array(
		'id'            => 'meta.' . ( ! empty( $rest['name'] ) ? $rest['name'] : $key ),
		'type'          => $type,
		'label'         => $args['label'],
		// The REST API cannot sort or filter posts by meta.
		'enableSorting' => false,
		'filterBy'      => false,
	);

	if ( ! empty( $args['description'] ) ) {
		$field['description'] = $args['description'];
	}

	// Many numbers are not amounts, such as a year, an ID or a coordinate.
	if ( 'integer' === $type ) {
		$field['format'] = array( 'separatorThousand' => '' );
	} elseif ( 'number' === $type ) {
		$field['format'] = array(
			'separatorThousand' => '',
			'decimals'          => 'any',
		);
	}

	if ( 'date' === $type || 'datetime' === $type ) {
		$field['Edit'] = array(
			'control' => $type,
			'compact' => true,
		);
	}

	if ( 'textarea-field' === ( $schema['format'] ?? '' ) ) {
		$field['Edit'] = array(
			'control' => 'textarea',
			'rows'    => 4,
		);
	}

	$options = 'array' === $type ? ( $schema['items']['enum'] ?? array() ) : ( $schema['enum'] ?? array() );
	foreach ( $options as $option ) {
		$field['elements'][] = array(
			'value' => $option,
			'label' => '' === $option ? __( 'None' ) : ucfirst( str_replace( array( '-', '_' ), ' ', (string) $option ) ),
		);
	}

	$rules = array(
		'minimum'   => 'min',
		'maximum'   => 'max',
		'minLength' => 'minLength',
		'maxLength' => 'maxLength',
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

	$children = array_values(
		array_filter(
			array( 'title', 'excerpt' ),
			static function ( $feature ) use ( $name ) {
				return post_type_supports( $name, $feature );
			}
		)
	);

	$config['form']['fields'] = array_values(
		array_filter(
			$config['form']['fields'],
			static function ( $field ) {
				return 'excerpt' !== ( $field['id'] ?? $field );
			}
		)
	);

	if ( $children ) {
		array_unshift(
			$config['form']['fields'],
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

	return $config;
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
	if ( 'postType' !== $kind || ! wp_post_type_uses_form( $name ) ) {
		return $config;
	}

	$placed = array();
	$walk   = static function ( $fields ) use ( &$walk, &$placed ) {
		foreach ( $fields as $field ) {
			$placed[] = $field['id'] ?? $field;
			$walk( $field['children'] ?? array() );
		}
	};
	$walk( $config['form']['fields'] ?? array() );

	$ids = array();
	foreach ( wp_get_registered_entity_fields( $kind, $name ) as $field ) {
		if ( str_starts_with( $field['id'], 'meta.' ) && ! in_array( $field['id'], $placed, true ) ) {
			$ids[] = $field['id'];
		}
	}

	if ( $ids ) {
		$config['form']['fields'][] = array(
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

	return $config;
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
		&& $post_type_object->show_in_rest
		&& ! post_type_supports( $post_type, 'editor' );
}

// After the fields of core, and before plugins change them.
add_action( 'wp_entity_fields_api_init', 'wp_register_post_meta_fields', 1 );
