<?php
/**
 * Admin app: the screen Settings → Site Facts, with its data and changes.
 *
 * The facts are in `wp-includes/block-bindings/site-facts.php`, and the component is in
 * `gutenberg/routes/admin-screen/site-facts/`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Adds the screen to the menu.
 */
function wp_admin_app_add_site_facts_page() {
	wp_register_admin_app_page(
		'site-facts',
		array(
			'parent'     => 'options-general.php',
			'title'      => __( 'Site Facts' ),
			'capability' => 'manage_options',
			'position'   => 1,
			'data'       => 'wp_admin_app_get_site_facts_screen',
		)
	);
}
add_action( 'admin_menu', 'wp_admin_app_add_site_facts_page' );

/**
 * Registers what the screen can change.
 */
function wp_admin_app_register_site_facts_functions() {
	foreach ( array( 'save', 'delete' ) as $action ) {
		wp_register_admin_app_function(
			"site-facts/$action",
			array(
				'callback'            => "wp_admin_app_{$action}_site_fact",
				'permission_callback' => static fn() => current_user_can( 'manage_options' ),
			)
		);
	}
}
add_action( 'admin_init', 'wp_admin_app_register_site_facts_functions' );

/**
 * Returns the data of the screen.
 *
 * @return array {
 *     The data.
 *
 *     @type array[]     $facts The facts that people can choose, each with a `key`, a `label` and a `value`.
 *     @type string|null $open  The key of the fact in the URL, or `new`.
 * }
 */
function wp_admin_app_get_site_facts_screen() {
	$facts = array();
	foreach ( wp_get_site_facts() as $fact ) {
		if ( ! $fact['removed'] ) {
			$facts[] = array_intersect_key( $fact, array_flip( array( 'key', 'label', 'value' ) ) );
		}
	}

	return array(
		'facts' => $facts,
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks what is open.
		'open'  => isset( $_GET['fact'] ) && is_string( $_GET['fact'] ) ? wp_unslash( $_GET['fact'] ) : null,
	);
}

/**
 * Saves a fact: a new one, a changed one, or one that was deleted and comes back.
 *
 * @param mixed $fact {
 *     The fact.
 *
 *     @type string $key   Its key. Empty for a new one.
 *     @type string $label The name.
 *     @type string $value The value.
 * }
 * @return array The `key` of the fact, or the `errors` by field when there is nothing to save.
 */
function wp_admin_app_save_site_fact( $fact ) {
	$fact = array_filter( (array) $fact, 'is_string' ) + array_fill_keys( array( 'key', 'label', 'value' ), '' );
	// One line of plain text. It is escaped where it shows.
	$fact   = array_map( static fn( $text ) => trim( preg_replace( '/\s+/u', ' ', wp_check_invalid_utf8( $text ) ) ), $fact );
	$key    = $fact['key'];
	$label  = $fact['label'];
	$value  = $fact['value'];
	$errors = array_filter(
		array(
			'label' => '' === $label ? __( 'Enter a name.' ) : '',
			'value' => '' === $value ? __( 'Enter a value.' ) : '',
		)
	);
	if ( $errors ) {
		return array( 'errors' => $errors );
	}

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

	return array( 'key' => $key );
}

/**
 * Deletes a fact.
 *
 * When something can still use it, it only leaves the lists, so that those texts keep their value. Otherwise they
 * would show the one from when somebody wrote them, which can be an old price.
 *
 * @param mixed $key The key of the fact.
 */
function wp_admin_app_delete_site_fact( $key ) {
	$facts = wp_get_site_facts();
	if ( ! is_string( $key ) || ! isset( $facts[ $key ] ) ) {
		return;
	}
	if ( 'none' === wp_get_uses( 'site_fact', $key )['state'] ) {
		unset( $facts[ $key ] );
	} else {
		$facts[ $key ]['removed'] = true;
	}
	update_option( 'site_facts', $facts );
}
