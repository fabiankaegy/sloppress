<?php
/**
 * Site facts: values that a site repeats in many places, such as a phone number or a price.
 *
 * A fact is saved once, and every text can use it as a live value, see `wp-includes/bits.php`. So a change in one
 * place changes all of them. The facts are in the option `site_facts`, and the screen Settings → Site Facts changes
 * them, see `wp-admin/includes/admin-app-site-facts.php`.
 *
 * @since 7.3.0
 * @package WordPress
 * @subpackage Block Bindings
 */

/**
 * Gets the facts of the site.
 *
 * @since 7.3.0
 *
 * @return array[] {
 *     The facts, keyed by their key and in the order of their labels.
 *
 *     @type array ...$0 {
 *         @type string $key     Identifies the fact in the content. It stays when the label changes.
 *         @type string $label   The name.
 *         @type string $value   The value, as plain text.
 *         @type bool   $removed Whether it only stays for the texts that use it. Nobody can choose it anymore.
 *     }
 * }
 */
function wp_get_site_facts(): array {
	$facts = get_option( 'site_facts', array() );

	return is_array( $facts ) ? $facts : array();
}

/**
 * Saves a fact: a new one, a changed one, or one that was deleted and comes back.
 *
 * It does not check who does that.
 *
 * @since 7.3.0
 *
 * @param string $label The name, as one line of plain text.
 * @param string $value The value, as one line of plain text. It is escaped where it shows.
 * @param string $key   Optional. The key of the fact. Without it, there is a new one.
 * @return string The key.
 */
function wp_save_site_fact( string $label, string $value, string $key = '' ): string {
	$facts = wp_get_site_facts();
	if ( '' === $key ) {
		// Readable in every script, as `phone` or `電話`. PHP would turn a number into another type.
		$base = urldecode( sanitize_title( $label, 'fact' ) );
		$base = is_numeric( $base ) ? "fact-$base" : $base;
		$key  = $base;
		// Also not the one of a deleted fact, because its texts would change.
		for ( $number = 2; isset( $facts[ $key ] ); $number++ ) {
			$key = "$base-$number";
		}
	}
	$facts[ $key ] = array(
		'key'     => $key,
		'label'   => $label,
		'value'   => $value,
		'removed' => false,
	);
	uasort( $facts, static fn( $a, $b ) => strnatcasecmp( remove_accents( $a['label'] ), remove_accents( $b['label'] ) ) );
	update_option( 'site_facts', $facts );

	return $key;
}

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
	$key  = $source_args['key'] ?? null;
	$fact = is_string( $key ) ? wp_get_site_facts()[ $key ] ?? null : null;

	return $fact ? esc_html( $fact['value'] ) : null;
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
	$fields = array();
	foreach ( wp_get_site_facts() as $fact ) {
		$fields[] = array(
			'label'   => $fact['label'],
			'args'    => array( 'key' => $fact['key'] ),
			'value'   => esc_html( $fact['value'] ),
			'removed' => $fact['removed'],
		);
	}

	return $fields;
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
