<?php
/**
 * What a block or a sentence can show of a field of a post.
 *
 * A text is shown as it is. A group, an image or a related post has several parts, which
 * the argument `property` of the source `core/post-meta` selects:
 *
 *     {"key":"venue","property":"city"}          A field in a group.
 *     {"key":"photo","property":"url"}           Also `alt`, `caption`, and `name`.
 *     {"key":"host","property":"name"}           Also `link`.
 *     {"key":"format","property":"label"}        The label of an option.
 *     {"key":"venue","property":"photo.url"}     All of it together.
 *
 * `selectMetaPart()` in the editor does the same.
 *
 * @package WordPress
 * @subpackage Block Bindings
 */

/**
 * Returns the field of a meta key, also for meta that is not in a form.
 *
 * @access private
 *
 * @param string $key  The meta key.
 * @param array  $args The arguments that the meta was registered with.
 * @return array|null The field.
 */
function _wp_get_shown_meta_field( $key, $args ) {
	$args['label'] = empty( $args['label'] ) ? $key : $args['label'];
	if ( false === ( $args['field'] ?? null ) ) {
		$args['field'] = array();
	}
	if ( empty( $args['single'] ) ) {
		// Of several rows with a text, blocks have always shown the first one.
		$field = wp_get_post_meta_field( $key, array( 'single' => true ) + $args );
		if ( $field && empty( $field['elements'] ) && ! in_array( _wp_get_field_control( $field )['control'], array( 'group', 'image', 'file', 'relation' ), true ) ) {
			return $field + array( 'has_rows' => true );
		}
	}
	return wp_get_post_meta_field( $key, $args );
}

/**
 * Returns the configuration of the control of a field.
 *
 * @access private
 *
 * @param array $field The field.
 * @return array The configuration, with the name of the `control`.
 */
function _wp_get_field_control( $field ) {
	$config = $field['Edit'] ?? array();
	return ( is_string( $config ) ? array( 'control' => $config ) : $config ) + array( 'control' => '' );
}

/**
 * Returns the parts of a field that a block or a sentence can show.
 *
 * @access private
 *
 * @param string $key      The meta key. Empty for a part of an item of a list.
 * @param array  $field    The field.
 * @param string $label    The label.
 * @param string $property Where the field is in the value of the meta. Empty for the meta itself.
 * @return array[] The parts, as fields for register_block_bindings_source(). `entity` and
 *                 `elements` tell the editor how to find the text for a value. Nobody can
 *                 choose the types `id` and `raw`, but content can have them. A `list` has the
 *                 parts of its items in `items`, for the source `core/item`.
 */
function _wp_get_meta_parts( $key, $field, $label, $property = '' ) {
	$config = _wp_get_field_control( $field );
	$prefix = '' === $property ? '' : "$property.";
	$part   = static fn( $name, $part_label, $type = 'string', $more = array() ) => array(
		'label' => $part_label,
		'type'  => $type,
		'args'  => array_filter(
			array(
				'key'      => $key,
				'property' => trim( $prefix . $name, '.' ),
			),
			'strlen'
		),
	) + $more;
	// Lists inside of an item are not supported.
	$list = static fn( $items ) => $part( '', $label, 'list', array( 'items' => array_values( array_filter( $items, static fn( $item ) => 'list' !== $item['type'] ) ) ) );
	/* translators: 1: The label of a field, such as "Venue". 2: The label of a part of it, such as "City". */
	$get_label = static fn( $name ) => sprintf( __( '%1$s: %2$s' ), $label, $name );

	$is_list = 'array' === ( $field['type'] ?? '' ) || ! empty( $field['has_rows'] );

	switch ( $config['control'] ) {
		case 'group':
			$parts = array();
			foreach ( $config['fields'] ?? array() as $nested ) {
				array_push( $parts, ...array_values( _wp_get_meta_parts( $key, $nested, $get_label( $nested['label'] ?? $nested['id'] ), $prefix . $nested['id'] ) ) );
			}
			return $parts;

		case 'image':
		case 'file':
			$entity = array(
				'entity' => array(
					'kind' => 'postType',
					'name' => 'attachment',
				),
			);
			$parts  = array( $part( 'url', $label, 'url', $entity ) );
			if ( 'image' === $config['control'] ) {
				$parts[] = $part( 'alt', $get_label( __( 'Alternative text' ) ), 'string', $entity );
				$parts[] = $part( 'caption', $get_label( __( 'Caption' ) ), 'string', $entity );
			}
			$parts[] = $part( 'name', $get_label( __( 'Name' ) ), 'string', $entity );
			// The stored value comes last, because a saved bit belongs to the first part with the same arguments.
			$parts[] = $part( '', $label, 'id' );
			return $parts;

		case 'relation':
			$entity = array(
				'entity' => array(
					'kind' => $config['kind'] ?? '',
					'name' => $config['name'] ?? '',
				),
			);
			$parts  = array( $part( 'name', $label, 'string', $entity ) );
			if ( empty( $config['multiple'] ) ) {
				$parts[] = $part( 'link', $get_label( __( 'Link' ) ), 'url', $entity );
			}
			$parts[] = $part( '', $label, 'raw' );
			if ( ! empty( $config['multiple'] ) ) {
				$parts[] = $list( _wp_get_meta_parts( '', array( 'Edit' => array( 'multiple' => false ) + $config ), __( 'Name' ) ) );
			}
			return $parts;

		case 'link':
			// Without a type, it is an object, and not only an address.
			if ( empty( $field['type'] ) ) {
				return array(
					$part( 'title', $label ),
					$part( 'url', $get_label( __( 'Link' ) ), 'url' ),
				);
			}
			break;

		case 'repeater':
			$items = array();
			foreach ( $config['fields'] ?? array() as $nested ) {
				array_push( $items, ...array_values( _wp_get_meta_parts( '', $nested, $nested['label'] ?? $nested['id'], $nested['id'] ) ) );
			}
			return array( $list( $items ) );

		case 'gallery':
			return array( $list( _wp_get_meta_parts( '', array( 'Edit' => array( 'control' => 'image' ) ), __( 'Image' ) ) ) );
	}

	if ( ! empty( $field['elements'] ) ) {
		$parts = array(
			$part( 'label', $label, 'string', array( 'elements' => $field['elements'] ) ),
			$part( '', $label, 'raw' ),
		);
		if ( $is_list ) {
			$parts[] = $list( _wp_get_meta_parts( '', array( 'elements' => $field['elements'] ), __( 'Text' ) ) );
		}
		return $parts;
	}

	$types = array(
		'date'     => 'date',
		'datetime' => 'date',
		'url'      => 'url',
	);
	$parts = array( $part( '', $label, $types[ $field['type'] ?? '' ] ?? 'string' ) );
	if ( $is_list ) {
		$parts[] = $list( _wp_get_meta_parts( '', array( 'type' => 'array' === ( $field['type'] ?? '' ) ? 'text' : $field['type'] ?? '' ), __( 'Text' ) ) );
	}
	return $parts;
}

/**
 * Returns the value of a part of a field.
 *
 * Only what the schema of the meta has can be shown, because the REST API does not return the rest either.
 *
 * @access private
 *
 * @param mixed      $value    The value of the meta.
 * @param array|null $field    The field.
 * @param string     $property The part.
 * @return mixed HTML, a list of it, or null when there is nothing to show.
 */
function _wp_get_meta_part( $value, $field, $property ) {
	foreach ( explode( '.', $property ) as $name ) {
		if ( ! $field ) {
			return null;
		}
		$config = _wp_get_field_control( $field );
		if ( 'group' !== $config['control'] ) {
			return is_array( $value )
				? array_values( array_filter( array_map( static fn( $item ) => _wp_get_meta_detail( $item, $field, $config, $name ), $value ), 'is_string' ) )
				: _wp_get_meta_detail( $value, $field, $config, $name );
		}
		$value = is_array( $value ) ? ( $value[ $name ] ?? null ) : null;
		$field = array_column( $config['fields'] ?? array(), null, 'id' )[ $name ] ?? null;
	}
	return $field ? $value : null;
}

/**
 * Returns what a stored value stands for, such as the name of a post for its ID.
 *
 * @access private
 *
 * @param mixed  $value  The value.
 * @param array  $field  The field.
 * @param array  $config The configuration of its control.
 * @param string $name   What to return.
 * @return string|null HTML, or null when there is nothing to show.
 */
function _wp_get_meta_detail( $value, $field, $config, $name ) {
	if ( ! is_scalar( $value ) ) {
		return null;
	}
	if ( 'label' === $name ) {
		foreach ( $field['elements'] ?? array() as $element ) {
			if ( (string) $element['value'] === (string) $value ) {
				return '' === (string) $value ? '' : esc_html( $element['label'] );
			}
		}
		return null;
	}

	$id = (int) $value;
	if ( ! $id ) {
		return null;
	}
	if ( 'image' === $config['control'] || 'file' === $config['control'] ) {
		if ( 'attachment' !== get_post_type( $id ) ) {
			return null;
		}
		$url = 'image' === $config['control'] ? wp_get_attachment_image_url( $id, 'full' ) : wp_get_attachment_url( $id );
		return match ( $name ) {
			'url'     => $url ? esc_url( $url ) : null,
			'alt'     => esc_html( get_post_meta( $id, '_wp_attachment_image_alt', true ) ),
			'caption' => (string) wp_get_attachment_caption( $id ),
			'name'    => get_the_title( $id ),
			default   => null,
		};
	}
	if ( 'relation' !== $config['control'] || ! in_array( $name, array( 'name', 'link' ), true ) ) {
		return null;
	}

	$is_link = 'link' === $name;
	$entity  = $config['name'] ?? '';
	switch ( $config['kind'] ?? '' ) {
		case 'postType':
			// Nobody learns about a draft because another post is related to it.
			if ( get_post_type( $id ) !== $entity || ! is_post_publicly_viewable( $id ) && ! current_user_can( 'read_post', $id ) ) {
				return null;
			}
			return $is_link ? esc_url( get_permalink( $id ) ) : get_the_title( $id );

		case 'taxonomy':
			$term = get_term( $id, $entity );
			if ( ! $term instanceof WP_Term || ! is_taxonomy_viewable( $entity ) ) {
				return null;
			}
			return $is_link ? esc_url( get_term_link( $term ) ) : esc_html( $term->name );

		case 'root':
			$user = 'user' === $entity ? get_userdata( $id ) : false;
			if ( ! $user ) {
				return null;
			}
			return $is_link ? esc_url( get_author_posts_url( $id ) ) : esc_html( $user->display_name );
	}
	return null;
}
