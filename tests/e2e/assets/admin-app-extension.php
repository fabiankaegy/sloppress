<?php
/**
 * Plugin Name: Example: extend the posts and pages lists
 *
 * Every part has a name with the prefix of the plugin. Its data is registered here,
 * and admin-app-extension.js has the parts that need JavaScript, by the same name.
 */

add_action(
	'init',
	static function () {
		wp_register_script_module( 'acme/lists', content_url( 'mu-plugins/' . basename( __FILE__, '.php' ) . '.js' ), array(), '1' );
	}
);

add_action(
	'wp_entity_fields_api_init',
	static function () {
		$fields = array(
			array(
				'id'            => 'acme/words',
				'type'          => 'integer',
				'label'         => 'Words',
				'enableSorting' => false,
				'filterBy'      => false,
				'readOnly'      => true,
			),
			// Its JavaScript throws an error, which only leaves its cells empty.
			array(
				'id'            => 'acme/broken',
				'type'          => 'text',
				'label'         => 'Broken',
				'enableSorting' => false,
				'filterBy'      => false,
				'readOnly'      => true,
			),
		);
		wp_register_entity_fields( 'acme', 'postType', 'page', $fields, 'acme/lists' );
	}
);

add_action(
	'wp_entity_actions_api_init',
	static function () {
		$actions = array(
			array(
				'id'           => 'acme/close-comments',
				'label'        => 'Close comments',
				'isPrimary'    => true,
				'supportsBulk' => true,
			),
			array(
				'id'        => 'acme/report',
				'label'     => 'Report',
				'context'   => 'page-header',
				'isPrimary' => true,
			),
			array(
				'id'      => 'acme/tidy',
				'label'   => 'Tidy up',
				'context' => 'page-header',
			),
		);
		wp_register_entity_actions( 'acme', 'postType', 'page', $actions, 'acme/lists' );
	}
);

add_filter(
	'get_entity_view_config_posttype_page',
	static function ( $data ) {
		return $data->merge(
			array(
				'default_view' => array( 'fields' => array( 'acme/words', 'acme/broken' ) ),
				'view_list'    => array(
					array(
						'slug'  => 'acme/before-2020',
						'title' => 'Before 2020',
						'view'  => array(
							'filters' => array(
								array(
									'field'    => 'date',
									'operator' => 'before',
									'value'    => '2020-01-01T00:00:00',
									'isLocked' => true,
								),
							),
						),
					),
				),
			),
			1
		);
	}
);
