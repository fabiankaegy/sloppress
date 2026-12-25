<?php
/**
 * Plugin Name: Example: events with states
 * Description: Events with tickets. It says when an event is sold out or cancelled, and the theme designs it.
 */

add_action(
	'init',
	static function () {
		register_post_type(
			'event',
			array(
				'label'        => 'Events',
				'labels'       => array(
					'name'          => 'Events',
					'singular_name' => 'Event',
				),
				'public'       => true,
				'has_archive'  => 'events',
				'menu_icon'    => 'dashicons-calendar-alt',
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail', 'custom-fields' ),
			)
		);

		foreach ( array(
			'cancelled'    => array( 'boolean', 'Cancelled', array() ),
			'place'        => array( 'string', 'Place', array() ),
			'intro'        => array( 'string', 'Introduction', array() ),
			'tickets_left' => array( 'integer', 'Tickets left', array( 'minimum' => 0 ) ),
		) as $key => list( $type, $label, $schema ) ) {
			register_post_meta(
				'event',
				$key,
				array(
					'type'         => $type,
					'label'        => $label,
					'single'       => true,
					'show_in_rest' => array( 'schema' => array( 'type' => $type ) + $schema ),
				)
			);
		}

		wp_register_content_state(
			'events/sold-out',
			array(
				'label'      => 'Sold out',
				'post_type'  => 'event',
				'meta_key'   => 'tickets_left',
				'meta_value' => 0,
			)
		);
		wp_register_content_state(
			'events/cancelled',
			array(
				'label'     => 'Cancelled',
				'post_type' => 'event',
				'meta_key'  => 'cancelled',
			)
		);
	}
);

// The last ticket does not save the event, so caches of pages have to know.
add_action(
	'updated_post_meta',
	static function ( $meta_id, $post_id, $key ) {
		if ( 'tickets_left' === $key ) {
			clean_post_cache( $post_id );
		}
	},
	10,
	3
);
