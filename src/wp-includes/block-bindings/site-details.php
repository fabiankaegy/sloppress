<?php
/**
 * Site Details source for Block Bindings.
 *
 * Site details are facts that a site repeats in many places, such as a phone
 * number or the price of a ticket. They are kept in the `site_details` option,
 * so that a change in one place changes them everywhere.
 *
 * @since 7.3.0
 * @package WordPress
 * @subpackage Block Bindings
 */

/**
 * Registers the setting that holds the site details.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_register_site_details_setting() {
	register_setting(
		'general',
		'site_details',
		array(
			'type'              => 'array',
			'label'             => __( 'Site details' ),
			'description'       => __( 'Facts that can be used in any text of the site.' ),
			'default'           => array(),
			'sanitize_callback' => '_wp_sanitize_site_details',
			'show_in_rest'      => array(
				'schema' => array(
					'items' => array(
						'type'                 => 'object',
						'properties'           => array(
							'key'   => array(
								'description' => __( 'Identifies the detail in the content. It is made from the label when it is missing.' ),
								'type'        => 'string',
							),
							'label' => array(
								'type' => 'string',
							),
							'type'  => array(
								'type'    => 'string',
								'enum'    => array( 'string', 'date', 'url' ),
								'default' => 'string',
							),
							'value' => array(
								'description' => __( 'The value. A date is written as YYYY-MM-DD.' ),
								'type'        => 'string',
							),
						),
						'additionalProperties' => false,
					),
				),
			),
		)
	);
}

/**
 * Sanitizes the site details.
 *
 * A detail keeps its key when its label changes, because the content refers to it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param mixed $details The details, or null when a form does not have them.
 * @return array[] A list of details, each with a `key`, `label`, `type`, and `value`.
 */
function _wp_sanitize_site_details( $details ): array {
	if ( ! is_array( $details ) ) {
		return get_option( 'site_details', array() );
	}

	$result = array();
	$keys   = array_filter( array_column( $details, 'key' ) );

	foreach ( $details as $detail ) {
		$detail = array_map( 'sanitize_text_field', array_filter( (array) $detail, 'is_scalar' ) );
		$type   = $detail['type'] ?? '';
		$value  = $detail['value'] ?? '';
		$label  = $detail['label'] ?? '';
		$label  = '' === $label ? $value : $label;

		// An empty row of the form.
		if ( '' === $label ) {
			continue;
		}

		if ( 'url' === $type ) {
			$value = sanitize_url( $value );
		} elseif ( 'date' === $type ) {
			$date  = '' === $value ? false : date_create_immutable( $value );
			$value = $date ? $date->format( 'Y-m-d' ) : '';
		} else {
			$type = 'string';
		}

		$key = $detail['key'] ?? '';
		if ( '' === $key || isset( $result[ $key ] ) ) {
			// Readable in every script, as `phone` or `電話`.
			$base = urldecode( sanitize_title( $label, 'detail' ) );
			$key  = $base;
			for ( $number = 2; isset( $result[ $key ] ) || in_array( $key, $keys, true ); $number++ ) {
				$key = "$base-$number";
			}
		}

		$result[ $key ] = compact( 'key', 'label', 'type', 'value' );
	}

	return array_values( $result );
}

/**
 * Gets value for Site Details source.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $source_args Array containing arguments used to look up the source value.
 *                           Example: array( "key" => "phone" ).
 * @return string|null The value computed for the source.
 */
function _block_bindings_site_details_get_value( array $source_args ): ?string {
	$details = array_column( get_option( 'site_details', array() ), null, 'key' );
	$detail  = $details[ $source_args['key'] ?? '' ] ?? null;

	if ( ! $detail ) {
		return null;
	}

	return 'url' === $detail['type'] ? esc_url( $detail['value'] ) : esc_html( $detail['value'] );
}

/**
 * Gets the fields of the Site Details source: one for each detail.
 *
 * @since 7.3.0
 * @access private
 *
 * @return array[] The fields.
 */
function _block_bindings_site_details_get_fields(): array {
	return array_map(
		static fn( $detail ) => array(
			'label' => $detail['label'],
			'type'  => $detail['type'],
			'args'  => array( 'key' => $detail['key'] ),
		),
		get_option( 'site_details', array() )
	);
}

/**
 * Registers Site Details source in the block bindings registry.
 *
 * @since 7.3.0
 * @access private
 */
function _register_block_bindings_site_details_source() {
	register_block_bindings_source(
		'core/site-details',
		array(
			'label'              => _x( 'Site details', 'block bindings source' ),
			'get_value_callback' => '_block_bindings_site_details_get_value',
			'fields'             => '_block_bindings_site_details_get_fields',
		)
	);
}

add_action( 'init', '_wp_register_site_details_setting' );
add_action( 'init', '_register_block_bindings_site_details_source' );
