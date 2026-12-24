<?php
/**
 * Post Data source for Block Bindings.
 *
 * @since 6.9.0
 * @package WordPress
 * @subpackage Block Bindings
 */

/**
 * Gets value for Post Data source.
 *
 * @since 6.9.0
 * @since 7.3.0 Added the `title`, `author`, `reading-time` and `terms` fields, and the `$attribute_name` parameter.
 * @access private
 *
 * @param array    $source_args    Array containing arguments used to look up the source value.
 *                                 Example: array( "field" => "foo" ).
 * @param WP_Block $block_instance The block instance.
 * @param ?string  $attribute_name The attribute that gets the value. Empty for a value inside a sentence.
 * @return mixed The value computed for the source.
 */
function _block_bindings_post_data_get_value( array $source_args, $block_instance, ?string $attribute_name = null ) {
	if ( empty( $source_args['field'] ) ) {
		// Backward compatibility for when the source argument was called `key` in Gutenberg plugin.
		if ( empty( $source_args['key'] ) ) {
			return null;
		}
		$field = $source_args['key'];
	} else {
		$field = $source_args['field'];
	}

	/*
	 * BACKWARDS COMPATIBILITY: Hardcoded exception for navigation blocks.
	 * Required for WordPress 6.9+ navigation blocks. DO NOT REMOVE.
	 */
	$block_name          = $block_instance->name ?? '';
	$is_navigation_block = in_array(
		$block_name,
		array( 'core/navigation-link', 'core/navigation-submenu' ),
		true
	);

	if ( $is_navigation_block ) {
		// Navigation blocks: read from block attributes.
		$post_id = $block_instance->attributes['id'] ?? null;
	} else {
		// All other blocks: use context.
		$post_id = $block_instance->context['postId'] ?? null;
	}

	// If we don't have an entity ID, bail early.
	if ( empty( $post_id ) ) {
		return null;
	}

	// If a post isn't public, we need to prevent unauthorized users from accessing the post data.
	$post = get_post( $post_id );
	if ( ( ! is_post_publicly_viewable( $post ) && ! current_user_can( 'read_post', $post_id ) ) || post_password_required( $post ) ) {
		return null;
	}

	if ( 'date' === $field ) {
		return esc_attr( get_the_date( 'c', $post_id ) );
	}

	if ( 'modified' === $field ) {
		/*
		 * Only return the modified date if it is later than the publishing date.
		 * A sentence always gets a date: "Last updated on" has to end with one.
		 */
		if ( '' === $attribute_name || get_the_modified_date( 'U', $post_id ) > get_the_date( 'U', $post_id ) ) {
			return esc_attr( get_the_modified_date( 'c', $post_id ) );
		} else {
			return '';
		}
	}

	if ( 'link' === $field ) {
		$permalink = get_permalink( $post_id );
		return false === $permalink ? null : esc_url( $permalink );
	}

	if ( 'title' === $field ) {
		$title = get_the_title( $post );
		return empty( $source_args['link'] ) ? $title : sprintf( '<a href="%1$s">%2$s</a>', esc_url( get_permalink( $post ) ), $title );
	}

	if ( 'excerpt' === $field ) {
		// Only one that someone wrote. The automatic one would render the whole post.
		return $post->post_excerpt;
	}

	// The ID of the featured image. It is not one of the fields, because it is no text.
	if ( 'image' === $field ) {
		return (int) get_post_thumbnail_id( $post );
	}

	if ( 'author' === $field ) {
		$author = get_userdata( $post->post_author );
		if ( ! $author ) {
			return null;
		}
		$name = esc_html( $author->display_name );
		return empty( $source_args['link'] ) ? $name : sprintf( '<a href="%1$s" rel="author">%2$s</a>', esc_url( get_author_posts_url( $author->ID ) ), $name );
	}

	if ( 'reading-time' === $field ) {
		// The same count and speed as the Time to Read block.
		$words   = block_core_post_time_to_read_word_count( $post->post_content, wp_get_word_count_type() );
		$minutes = max( 1, (int) round( $words / 189 ) );
		/* translators: %s: The number of minutes to read the post. */
		return sprintf( _n( '%s minute', '%s minutes', $minutes ), number_format_i18n( $minutes ) );
	}

	if ( 'terms' === $field ) {
		$taxonomy = $source_args['taxonomy'] ?? '';
		if ( ! is_taxonomy_viewable( $taxonomy ) ) {
			return null;
		}
		$terms = get_the_terms( $post, $taxonomy );
		if ( is_wp_error( $terms ) ) {
			return null;
		}
		$names = array();
		foreach ( $terms ? $terms : array() as $term ) {
			$name    = esc_html( $term->name );
			$names[] = empty( $source_args['link'] ) ? $name : sprintf( '<a href="%1$s" rel="tag">%2$s</a>', esc_url( get_term_link( $term ) ), $name );
		}
		return wp_sprintf( '%l', $names );
	}
}

/**
 * Gets the fields of the Post Data source.
 *
 * @since 7.3.0
 * @access private
 *
 * @return array[] The fields.
 */
function _block_bindings_post_data_get_fields(): array {
	$link   = array(
		'link' => array(
			'label'   => __( 'Link to the post' ),
			'type'    => 'boolean',
			'default' => false,
		),
	);
	$fields = array(
		array(
			'label'    => _x( 'Title', 'post field' ),
			'args'     => array( 'field' => 'title' ),
			'settings' => $link,
		),
		array(
			'label' => _x( 'Excerpt', 'post field' ),
			'args'  => array( 'field' => 'excerpt' ),
		),
		array(
			'label'    => _x( 'Author', 'post field' ),
			'args'     => array( 'field' => 'author' ),
			'settings' => array( 'link' => array( 'label' => __( 'Link to the author archive' ) ) + $link['link'] ),
		),
		array(
			'label' => _x( 'Publish date', 'post field' ),
			'args'  => array( 'field' => 'date' ),
			'type'  => 'date',
		),
		array(
			'label' => _x( 'Modified date', 'post field' ),
			'args'  => array( 'field' => 'modified' ),
			'type'  => 'date',
		),
		array(
			'label' => _x( 'Reading time', 'post field' ),
			'args'  => array( 'field' => 'reading-time' ),
		),
		array(
			'label' => _x( 'Post link', 'post field' ),
			'args'  => array( 'field' => 'link' ),
			'type'  => 'url',
		),
	);

	foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $taxonomy ) {
		if ( ! is_taxonomy_viewable( $taxonomy ) ) {
			continue;
		}
		$fields[] = array(
			'label'      => $taxonomy->label,
			'args'       => array(
				'field'    => 'terms',
				'taxonomy' => $taxonomy->name,
			),
			'settings'   => array( 'link' => array( 'label' => __( 'Link to the archives' ) ) + $link['link'] ),
			'post_types' => $taxonomy->object_type,
		);
	}

	return $fields;
}

/**
 * Registers Post Data source in the block bindings registry.
 *
 * @since 6.9.0
 * @access private
 */
function _register_block_bindings_post_data_source() {
	register_block_bindings_source(
		'core/post-data',
		array(
			'label'              => _x( 'Post Data', 'block bindings source' ),
			'get_value_callback' => '_block_bindings_post_data_get_value',
			'uses_context'       => array( 'postId', 'postType' ), // Both are needed on the client side.
			'fields'             => '_block_bindings_post_data_get_fields',
		)
	);
}

add_action( 'init', '_register_block_bindings_post_data_source' );
