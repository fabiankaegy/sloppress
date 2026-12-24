<?php
/**
 * Site Data source for Block Bindings.
 *
 * @since 7.3.0
 * @package WordPress
 * @subpackage Block Bindings
 */

/**
 * Gets value for Site Data source.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $source_args Array containing arguments used to look up the source value.
 *                           Example: array( "field" => "title" ).
 * @return string|null The value computed for the source.
 */
function _block_bindings_site_data_get_value( array $source_args ): ?string {
	switch ( $source_args['field'] ?? '' ) {
		case 'title':
			return get_bloginfo( 'name', 'display' );

		case 'tagline':
			return get_bloginfo( 'description', 'display' );

		case 'url':
			return esc_url( home_url( '/' ) );

		case 'year':
			$year       = wp_date( 'Y' );
			$start_year = (int) ( $source_args['startYear'] ?? 0 );
			return $start_year > 0 && $start_year < (int) $year ? "{$start_year}–{$year}" : $year;

		default:
			return null;
	}
}

/**
 * Registers Site Data source in the block bindings registry.
 *
 * @since 7.3.0
 * @access private
 */
function _register_block_bindings_site_data_source() {
	register_block_bindings_source(
		'core/site-data',
		array(
			'label'              => _x( 'Site', 'block bindings source' ),
			'get_value_callback' => '_block_bindings_site_data_get_value',
			'fields'             => array(
				array(
					'label' => _x( 'Site title', 'site field' ),
					'args'  => array( 'field' => 'title' ),
				),
				array(
					'label' => _x( 'Tagline', 'site field' ),
					'args'  => array( 'field' => 'tagline' ),
				),
				array(
					'label'    => _x( 'Current year', 'site field' ),
					'args'     => array( 'field' => 'year' ),
					'settings' => array(
						'startYear' => array(
							'label' => __( 'Start year' ),
							'type'  => 'integer',
						),
					),
				),
				array(
					'label' => _x( 'Site address', 'site field' ),
					'args'  => array( 'field' => 'url' ),
					'type'  => 'url',
				),
			),
		)
	);
}

add_action( 'init', '_register_block_bindings_site_data_source' );
