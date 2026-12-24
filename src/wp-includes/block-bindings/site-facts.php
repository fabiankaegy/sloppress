<?php
/**
 * Site Facts source for Block Bindings.
 *
 * @since 7.3.0
 * @package WordPress
 * @subpackage Block Bindings
 */

/**
 * Gets value for Site Facts source.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $source_args Array containing arguments used to look up the source value.
 *                           Example: array( "key" => "phone" ).
 * @return string|null The value computed for the source.
 */
function _block_bindings_site_facts_get_value( array $source_args ): ?string {
	$key   = $source_args['key'] ?? '';
	$fact  = is_string( $key ) ? wp_get_site_facts( true )[ $key ] ?? null : null;
	$value = $fact ? wp_get_site_fact_value( $key ) : null;

	if ( null === $value ) {
		return null;
	}

	return 'url' === $fact['type'] ? esc_url( $value ) : esc_html( $value );
}

/**
 * Gets the fields of the Site Facts source: one for each fact.
 *
 * @since 7.3.0
 * @access private
 *
 * @return array[] The fields.
 */
function _block_bindings_site_facts_get_fields(): array {
	return array_values(
		array_map(
			static fn( $fact ) => array(
				'label'   => $fact['label'],
				'type'    => $fact['type'],
				'args'    => array( 'key' => $fact['key'] ),
				'removed' => ! empty( $fact['removed'] ),
			),
			wp_get_site_facts( true )
		)
	);
}

/**
 * Registers Site Facts source in the block bindings registry.
 *
 * @since 7.3.0
 * @access private
 */
function _register_block_bindings_site_facts_source() {
	register_block_bindings_source(
		'core/site-facts',
		array(
			'label'              => _x( 'Site facts', 'block bindings source' ),
			'get_value_callback' => '_block_bindings_site_facts_get_value',
			'fields'             => '_block_bindings_site_facts_get_fields',
		)
	);
}

add_action( 'init', '_register_block_bindings_site_facts_source' );
