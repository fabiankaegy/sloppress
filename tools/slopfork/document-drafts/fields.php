<?php
/**
 * What a service knows about a document, such as its category, becomes fields of the post.
 */

declare( strict_types = 1 );

/**
 * Finds the fields that the properties of a document belong to.
 *
 * It goes by the name of a property, and only takes what the site has already. A category or an author that does not exist
 * is never created.
 *
 * @param array  $document  The document.
 * @param string $post_type Post type of the draft.
 * @return array[] {
 *     The fields, in the order of the properties.
 *
 *     @type string $label   Name of the field.
 *     @type string $value   Value, for people.
 *     @type array  $post    Arguments for `wp_insert_post()`. Empty when the site does not have the value.
 *     @type string $problem Why it is not used, or an empty string.
 * }
 */
function document_drafts_get_fields( array $document, string $post_type ): array {
	$names = array(
		'excerpt'  => array( 'description', 'meta description', 'seo description', 'summary', 'excerpt', 'teaser', 'abstract' ),
		'slug'     => array( 'slug', 'url', 'path', 'permalink' ),
		'date'     => array( 'date', 'publish on', 'publish date', 'publication date', 'go live', 'published' ),
		'author'   => array( 'author', 'writer', 'written by', 'byline' ),
		'category' => array( 'category', 'categories', 'section', 'topic' ),
		'post_tag' => array( 'tag', 'tags', 'keywords' ),
	);

	/**
	 * Filters which names of properties belong to which field of a post.
	 *
	 * @param array<string, string[]> $names     Names in lowercase, by the field. A taxonomy goes by its own name.
	 * @param string                  $post_type Post type of the draft.
	 */
	$names  = apply_filters( 'document_drafts_property_names', $names, $post_type );
	$fields = array();
	foreach ( $document['properties'] as $property ) {
		$value = is_array( $property['value'] ) ? array_values( array_filter( $property['value'], 'is_string' ) ) : trim( (string) $property['value'] );
		$field = array_find_key( $names, static fn( $of_field ) => in_array( mb_strtolower( trim( $property['name'] ) ), $of_field, true ) );
		if ( null === $field || ! $value || isset( $fields[ $field ] ) ) {
			continue;
		}
		$text   = is_array( $value ) ? implode( ', ', $value ) : $value;
		$result = null;
		switch ( $field ) {
			case 'excerpt':
				$result = post_type_supports( $post_type, 'excerpt' ) ? array( __( 'Excerpt', 'document-drafts' ), $text, array( 'post_excerpt' => $text ), '' ) : null;
				break;
			case 'slug':
				// A whole address ends with it.
				$slug   = sanitize_title( wp_basename( (string) wp_parse_url( $text, PHP_URL_PATH ) ) );
				$result = '' === $slug ? null : array( __( 'Slug', 'document-drafts' ), $slug, array( 'post_name' => $slug ), '' );
				break;
			case 'date':
				$result = document_drafts_get_date_field( $text );
				break;
			case 'author':
				$result = document_drafts_get_author_field( $text, $post_type );
				break;
			default:
				$result = is_object_in_taxonomy( $post_type, $field ) ? document_drafts_get_terms_field( $field, is_array( $value ) ? $value : preg_split( '~\s*[,;]\s*~', $value ) ) : null;
		}
		if ( $result ) {
			$fields[ $field ] = array_combine( array( 'label', 'value', 'post', 'problem' ), $result );
		}
	}
	return array_values( $fields );
}

/** Returns the date of the post. It stays a draft, so nothing is scheduled. */
function document_drafts_get_date_field( string $text ): ?array {
	$date = date_create_immutable( $text, wp_timezone() );
	if ( ! $date ) {
		return array( __( 'Date', 'document-drafts' ), $text, array(), __( 'This is not a date.', 'document-drafts' ) );
	}
	return array(
		__( 'Date', 'document-drafts' ),
		(string) wp_date( get_option( 'date_format' ), $date->getTimestamp() ),
		array(
			'post_date' => $date->format( 'Y-m-d H:i:s' ),
			'edit_date' => true,
		),
		'',
	);
}

/** Returns the author, when exactly one person has this name. */
function document_drafts_get_author_field( string $name, string $post_type ): ?array {
	if ( ! post_type_supports( $post_type, 'author' ) || ! current_user_can( get_post_type_object( $post_type )->cap->edit_others_posts ) ) {
		return null;
	}
	$users = array_filter(
		get_users( array( 'capability' => array( get_post_type_object( $post_type )->cap->edit_posts ) ) ),
		static fn( $user ) => mb_strtolower( $user->display_name ) === mb_strtolower( $name )
	);
	return 1 === count( $users )
		? array( __( 'Author', 'document-drafts' ), current( $users )->display_name, array( 'post_author' => current( $users )->ID ), '' )
		: array( __( 'Author', 'document-drafts' ), $name, array(), __( 'Nobody on this site has this name, so you are the author.', 'document-drafts' ) );
}

/** Returns the terms that exist, and names those that do not. */
function document_drafts_get_terms_field( string $taxonomy, array $names ): ?array {
	$object = get_taxonomy( $taxonomy );
	if ( ! current_user_can( $object->cap->assign_terms ) ) {
		return null;
	}
	$ids     = array();
	$missing = array();
	foreach ( array_filter( $names ) as $name ) {
		$term = get_term_by( 'name', wp_slash( $name ), $taxonomy );
		if ( $term ) {
			$ids[] = $term->term_id;
		} else {
			$missing[] = $name;
		}
	}
	return array(
		1 === count( $names ) ? $object->labels->singular_name : $object->labels->name,
		implode( ', ', $names ),
		$ids ? array( 'tax_input' => array( $taxonomy => $ids ) ) : array(),
		/* translators: %s: Names. */
		$missing ? sprintf( __( 'Not on this site: %s. Add it first if you want it.', 'document-drafts' ), implode( ', ', $missing ) ) : '',
	);
}
