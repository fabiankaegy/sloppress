<?php
/**
 * Plugin Name: Example: events with states
 * Description: Events with a date and tickets. It says when an event is today, sold out, or over, and the theme designs it.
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
			'starts'       => array( 'string', 'Starts', array( 'format' => 'date-time' ) ),
			'ends'         => array( 'string', 'Ends', array( 'format' => 'date-time' ) ),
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

		$get_time = static fn( WP_Post $post, $key ) => strlen( get_post_meta( $post->ID, $key, true ) ) ? date_create_immutable( get_post_meta( $post->ID, $key, true ), wp_timezone() ) : false;

		wp_register_content_state(
			'events/today',
			array(
				'label'              => 'Today',
				'post_type'          => 'event',
				'get_value_callback' => static function ( WP_Post $post ) use ( $get_time ) {
					$starts = $get_time( $post, 'starts' );
					$ends   = $get_time( $post, 'ends' );
					return $starts && $ends ? array(
						'from'  => $starts->setTime( 0, 0 )->getTimestamp(),
						'until' => $ends->getTimestamp(),
					) : false;
				},
			)
		);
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
			'events/over',
			array(
				'label'              => 'Over',
				'post_type'          => 'event',
				'get_value_callback' => static function ( WP_Post $post ) use ( $get_time ) {
					$ends = $get_time( $post, 'ends' );
					return $ends ? array( 'from' => $ends->getTimestamp() ) : false;
				},
			)
		);

		// The date as a sentence, for any text.
		register_block_bindings_source(
			'events/details',
			array(
				'label'              => 'Event',
				'uses_context'       => array( 'postId', 'postType' ),
				'get_value_callback' => static function ( array $args, $block ) use ( $get_time ) {
					$post   = get_post( $block->context['postId'] ?? 0 );
					$starts = $post ? $get_time( $post, 'starts' ) : false;
					return $starts ? wp_date( 'l, F j, g:i a', $starts->getTimestamp() ) : '';
				},
				'fields'             => array(
					array(
						'label'      => 'Date and time',
						'args'       => array( 'key' => 'date' ),
						'post_types' => array( 'event' ),
					),
				),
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
