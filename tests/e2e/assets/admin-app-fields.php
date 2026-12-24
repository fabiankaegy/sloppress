<?php
/**
 * Plugin Name: Example: fields with every control that needs the editor
 *
 * The meta of concerts, and the fields to edit it. Their controls load when someone
 * uses them. admin-app-fields.js has one of a plugin.
 */

add_action(
	'init',
	static function () {
		wp_register_script_module( 'acme/fields', content_url( 'mu-plugins/' . basename( __FILE__, '.php' ) . '.js' ), array(), '1' );

		register_post_type(
			'concert',
			array(
				'label'        => 'Concerts',
				'show_ui'      => true,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor', 'custom-fields' ),
			)
		);
		$ids  = array(
			'type'         => 'array',
			'show_in_rest' => array( 'schema' => array( 'items' => array( 'type' => 'integer' ) ) ),
		);
		$band = array(
			'type'       => 'object',
			'properties' => array(
				'name'  => array( 'type' => 'string' ),
				'photo' => array( 'type' => 'integer' ),
			),
		);
		foreach ( array(
			'poster'  => array( 'type' => 'integer' ),
			'photos'  => $ids,
			'flyer'   => array( 'type' => 'integer' ),
			'venue'   => array( 'type' => 'integer' ),
			'topics'  => $ids,
			'intro'   => array( 'sanitize_callback' => 'wp_kses_post' ),
			'tickets' => array(),
			'rating'  => array( 'type' => 'integer' ),
			'bands'   => array(
				'type'         => 'array',
				'show_in_rest' => array( 'schema' => array( 'items' => $band ) ),
			),
		) as $key => $args ) {
			register_post_meta(
				'concert',
				$key,
				$args + array(
					'type'         => 'string',
					'single'       => true,
					'show_in_rest' => true,
				)
			);
		}
	}
);

add_action(
	'wp_entity_fields_api_init',
	static function () {
		$fields = array(
			'poster'  => array( 'Poster', 'integer', 'image' ),
			'photos'  => array( 'Photos', null, 'gallery' ),
			'flyer'   => array( 'Flyer', 'integer', 'file' ),
			'venue'   => array(
				'Venue',
				'integer',
				array(
					'control' => 'relation',
					'kind'    => 'postType',
					'name'    => 'page',
				),
			),
			'topics'  => array(
				'Topics',
				null,
				array(
					'control'  => 'relation',
					'kind'     => 'taxonomy',
					'name'     => 'category',
					'multiple' => true,
				),
			),
			'intro'   => array( 'Introduction', 'text', 'richText' ),
			'tickets' => array( 'Tickets', 'url', 'link' ),
			'bands'   => array(
				'Bands',
				null,
				array(
					'control'  => 'repeater',
					'addLabel' => 'Add band',
					'fields'   => array(
						array(
							'id'    => 'name',
							'label' => 'Name',
							'type'  => 'text',
						),
						array(
							'id'    => 'photo',
							'label' => 'Photo',
							'type'  => 'integer',
							'Edit'  => 'image',
						),
					),
				),
			),
		);
		foreach ( $fields as $key => list( $label, $type, $control ) ) {
			$fields[ $key ] = array_filter(
				array(
					'id'            => "meta.$key",
					'label'         => $label,
					// The type for lists is only for lists of text.
					'type'          => $type,
					'Edit'          => $control,
					'enableSorting' => false,
					'filterBy'      => false,
				),
				static function ( $part ) {
					return null !== $part;
				}
			);
		}
		wp_register_entity_fields( 'acme', 'postType', 'concert', array_values( $fields ) );
		wp_register_entity_fields(
			'acme',
			'postType',
			'concert',
			array(
				array(
					'id'            => 'meta.rating',
					'label'         => 'Rating',
					'type'          => 'integer',
					'enableSorting' => false,
					'filterBy'      => false,
				),
			),
			'acme/fields'
		);
	}
);
