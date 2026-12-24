<?php
/**
 * Plugin Name: Suggest Fields
 * Description: Suggests the title, the slug, and the excerpt of a post from its content.
 */

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'suggest-fields/v1',
			'/(?P<field>title|slug|excerpt)',
			array(
				'methods'             => 'POST',
				'args'                => array( 'content' => array( 'type' => 'string' ) ),
				'permission_callback' => static fn() => current_user_can( 'edit_posts' ),
				'callback'            => static function ( $request ) {
					$text = trim( wp_strip_all_tags( $request['content'], true ) );
					if ( ! $text ) {
						return new WP_Error( 'no_content', 'Write some content first.', array( 'status' => 400 ) );
					}
					$title = rtrim( wp_trim_words( $text, 5, '' ), '.,' );
					return array(
						'title'   => $title,
						'slug'    => sanitize_title( $title ),
						'excerpt' => wp_trim_words( $text, 20, '…' ),
					)[ $request['field'] ];
				},
			)
		);
	}
);

add_action(
	'init',
	static function () {
		$module = <<<'JS'
const suggest = ( field, label ) => ( {
	actions: [ {
		id: 'suggest-fields/suggest',
		label,
		callback: ( { item } ) => window.wp.apiFetch( {
			path: '/suggest-fields/v1/' + field,
			method: 'POST',
			data: { content: typeof item.content === 'function' ? item.content( item ) : item.content },
		} ),
	} ],
} );
export default {
	title: suggest( 'title', 'Suggest a title' ),
	slug: suggest( 'slug', 'Suggest a slug' ),
	excerpt: suggest( 'excerpt', 'Suggest an excerpt' ),
};
JS;
		wp_register_script_module( 'suggest-fields', 'data:text/javascript,' . rawurlencode( $module ), array(), null );
	}
);

add_action(
	'wp_entity_fields_api_init',
	static function () {
		$fields = array( array( 'id' => 'title' ), array( 'id' => 'slug' ), array( 'id' => 'excerpt' ) );
		wp_update_entity_fields( 'suggest-fields', 'postType', 'post', $fields, 'suggest-fields' );
	}
);
