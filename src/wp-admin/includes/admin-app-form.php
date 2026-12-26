<?php
/**
 * Admin app: what a form needs from the server to show and edit registered fields.
 *
 * Controls such as the media library need the scripts of the editor. The app does not
 * load them with the page: PHP says what the control shows, and the browser gets the
 * rest when someone uses it. See `gutenberg/routes/admin-post-form/form-controls.tsx`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Returns a post as the REST API has it for someone who edits it.
 *
 * @param int $id The ID of the post.
 * @return WP_REST_Response The response.
 * @throws RuntimeException When the API does not return the post.
 */
function wp_admin_app_get_rest_post( $id ) {
	$response = wp_admin_app_request_post( get_post( $id ), 'GET', array( 'context' => 'edit' ) );
	if ( $response->is_error() ) {
		throw new RuntimeException( $response->as_error()->get_error_message() );
	}
	return $response;
}

/**
 * Returns the values that a form can edit, such as the title without what
 * `the_title` changes.
 *
 * @param array $data An item from the REST API.
 * @return array The values.
 */
function wp_admin_app_get_raw_values( $data ) {
	return array_map(
		static function ( $value ) {
			return is_array( $value ) && isset( $value['raw'] ) ? $value['raw'] : $value;
		},
		$data
	);
}

/**
 * Adds to fields what their controls show for the values of an item, such as the
 * title of a page whose ID the value is.
 *
 * @param array[] $fields The fields, as registered.
 * @param array   $item   The item, as the REST API returns it, with raw values.
 * @return array[] The fields.
 */
function wp_admin_app_prepare_form_fields( $fields, $item ) {
	foreach ( $fields as &$field ) {
		$field = wp_admin_app_prepare_form_field( $field, array( _wp_array_get( $item, explode( '.', $field['id'] ) ) ) );
	}
	return $fields;
}

/**
 * Returns what the controls show for the values of an item that can have changed on the server, such as the name of
 * a category that a plugin has set.
 *
 * @param array[] $fields The fields, as registered.
 * @param array   $item   The item, as the REST API returns it, with raw values.
 * @return array[] The items of each control, by the ID of the field. See wp_admin_app_get_control_items().
 */
function wp_admin_app_get_known_items( $fields, $item ) {
	$items = array();
	foreach ( wp_admin_app_prepare_form_fields( $fields, $item ) as $field ) {
		$known = (array) ( $field['Edit']['items'] ?? array() );
		if ( $known ) {
			$items[ $field['id'] ] = $known;
		}
	}
	return $items;
}

/**
 * Adds to a field what its control shows for some values.
 *
 * @param array $field  The field.
 * @param array $values The values. There are several when the field is in the rows of a `repeater`.
 * @return array The field.
 */
function wp_admin_app_prepare_form_field( $field, $values ) {
	$config = $field['Edit'] ?? null;
	$config = is_string( $config ) ? array( 'control' => $config ) : $config;
	$name   = $config['control'] ?? '';

	if ( 'group' === $name || 'repeater' === $name ) {
		$rows = array_filter( 'group' === $name ? $values : array_merge( array(), ...array_filter( $values, 'wp_is_numeric_array' ) ), 'is_array' );
		foreach ( $config['fields'] ?? array() as $index => $nested ) {
			$config['fields'][ $index ] = wp_admin_app_prepare_form_field( $nested, array_column( $rows, $nested['id'] ) );
		}
	} elseif ( in_array( $name, array( 'image', 'gallery', 'file', 'relation' ), true ) ) {
		$config['items'] = (object) wp_admin_app_get_control_items( $config, $values );
	} elseif ( 'richText' === $name ) {
		$config['known'] = array();
		foreach ( array_unique( array_filter( $values, 'is_string' ) ) as $value ) {
			// Nobody can follow the links in a control.
			$html              = wp_kses( $value, array_fill_keys( array( 'strong', 'em', 'br', 'a' ), array() ) );
			$config['known'][] = array(
				'value' => $value,
				'html'  => $html,
				'text'  => html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ),
			);
		}
	} else {
		return $field;
	}
	$field['Edit'] = $config;
	return $field;
}

/**
 * Returns the names and previews of what is in the values of a control. The REST API
 * decides what the user can see.
 *
 * @param array $config The configuration of the control.
 * @param array $values The values: IDs, and lists of them.
 * @return array[] The items, with their `label` and maybe an `image` with its `alt` text, by ID.
 */
function wp_admin_app_get_control_items( $config, $values ) {
	$ids = array();
	foreach ( $values as $value ) {
		$ids = array_merge( $ids, wp_parse_id_list( is_scalar( $value ) ? (string) $value : (array) $value ) );
	}
	$ids      = array_filter( array_unique( $ids ) );
	$is_media = 'relation' !== $config['control'];
	$name     = $config['name'] ?? '';
	if ( $is_media ) {
		$route = rest_get_route_for_post_type_items( 'attachment' );
	} else {
		$route = match ( $config['kind'] ?? '' ) {
			'postType' => rest_get_route_for_post_type_items( $name ),
			'taxonomy' => rest_get_route_for_taxonomy_items( $name ),
			'root'     => 'user' === $name ? '/wp/v2/users' : '',
			default    => '',
		};
	}
	if ( ! $ids || ! $route ) {
		return array();
	}

	$items = array();
	// The API returns 100 items at most.
	foreach ( array_chunk( $ids, 100 ) as $chunk ) {
		$request = new WP_REST_Request( 'GET', $route );
		$request->set_query_params(
			array(
				'include'  => $chunk,
				'per_page' => 100,
				'_fields'  => 'id,name,title,source_url,alt_text,media_type,media_details',
			)
		);
		$response = rest_do_request( $request );
		if ( $response->is_error() ) {
			continue;
		}
		foreach ( $response->get_data() as $record ) {
			$label = $record['title']['rendered'] ?? $record['name'] ?? '';
			$item  = array( 'label' => html_entity_decode( $label, ENT_QUOTES, 'UTF-8' ) );
			if ( $is_media ) {
				// Without details, it is an object.
				$details = (array) ( $record['media_details'] ?? array() );
				$sizes   = (array) ( $details['sizes'] ?? array() );
				if ( 'image' === ( $record['media_type'] ?? '' ) ) {
					$item['image'] = $sizes['medium_large']['source_url'] ?? $sizes['medium']['source_url'] ?? $record['source_url'];
					$item['alt']   = $record['alt_text'];
				}
			} elseif ( '' === $item['label'] ) {
				$item['label'] = __( '(no title)' );
			}
			$items[ $record['id'] ] = $item;
		}
	}
	return $items;
}

/**
 * Returns the script modules with the JavaScript that plugins have for the fields of a form.
 *
 * @param string   $post_type The post type.
 * @param string[] $ids       The IDs of the fields in the form.
 * @return array[] The modules, each with its `id` and the IDs of its `fields`.
 */
function wp_admin_app_get_form_modules( $post_type, $ids ) {
	$modules = array();
	foreach ( wp_admin_app_get_plugin_modules( $post_type )['fields'] as $field => $field_modules ) {
		foreach ( in_array( $field, $ids, true ) ? $field_modules : array() as $id ) {
			$modules[ $id ]['id']       = $id;
			$modules[ $id ]['fields'][] = $field;
		}
	}
	return array_values( $modules );
}

/**
 * Enqueues what the controls of a form need. The import map of the page can not change, so a screen from where a
 * form can open also needs this.
 */
function wp_admin_app_enqueue_form() {
	// Images and files look like the control of the media library, which loads later.
	wp_admin_app_enqueue_style( 'wp-media-utils' );
	wp_register_script( 'wp-admin-app-controls', false );
	wp_script_add_data( 'wp-admin-app-controls', 'module_dependencies', array( WP_Entity_Fields_Registry::CONTROLS_MODULE ) );
	wp_enqueue_script( 'wp-admin-app-controls' );
}

/**
 * Registers the function for the controls of a form.
 */
function wp_admin_app_register_form_functions() {
	wp_register_admin_app_function(
		'forms/get-control-assets',
		array(
			'callback'            => 'wp_admin_app_get_control_assets',
			'permission_callback' => static fn() => current_user_can( 'edit_posts' ),
			'is_readonly'         => true,
		)
	);
}

/**
 * Returns the scripts and styles of the controls that need the editor or the media library.
 *
 * The browser asks for them when someone uses such a control. It leaves out what the
 * page already has.
 *
 * @return string The elements.
 */
function wp_admin_app_get_control_assets() {
	wp_enqueue_media();
	wp_enqueue_script( 'wp-editor' );
	wp_enqueue_script( 'wp-format-library' );
	wp_enqueue_style( 'wp-editor' );
	wp_enqueue_style( 'wp-format-library' );
	if ( wp_use_media_picker() ) {
		// The page did not print this, because it had no such control. See _wp_prepare_media_dialogs().
		wp_add_inline_script( 'wp-media-utils', _wp_get_media_picker_script(), 'before' );
	}

	ob_start();
	wp_styles()->do_items();
	wp_print_media_templates();
	wp_scripts()->do_items();
	return ob_get_clean();
}
