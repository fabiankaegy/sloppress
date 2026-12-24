<?php
/**
 * Admin app: the data and the changes of the Site Facts screen.
 *
 * @see gutenberg/routes/admin-screen/site-facts/
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Adds the screen to the menu.
 */
function wp_admin_app_register_site_facts() {
	wp_register_admin_app_page(
		'site-facts',
		array(
			'parent'     => 'options-general.php',
			'title'      => __( 'Site Facts' ),
			'capability' => 'manage_options',
			'position'   => 1,
			'data'       => 'wp_admin_app_get_site_facts',
		)
	);
}
add_action( 'admin_menu', 'wp_admin_app_register_site_facts' );

/**
 * Throws unless the current user can change the facts of the site.
 *
 * Everyone can call a server function, with any arguments.
 *
 * @param string $nonce The nonce of the screen.
 * @throws RuntimeException When the user can not change them.
 */
function wp_admin_app_check_site_facts_request( $nonce ) {
	if ( ! current_user_can( 'manage_options' ) || ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, 'admin-app-site-facts' ) ) {
		throw new RuntimeException( 'The user is not allowed to change the facts of the site.' );
	}
}

/**
 * Returns what the Site Facts screen shows.
 *
 * @return array {
 *     The data, on top of wp_admin_app_get_page_data().
 *
 *     @type string      $nonce       Proves to the server functions that the screen sent the request.
 *     @type array       $description What the screen is for.
 *     @type array[]     $facts       The facts, each with a `key`, `label`, `type`, `value`, the number of `places` that
 *                                    use it, and whether it `isReadOnly`.
 *     @type string|null $openKey     The key of the fact to edit when the screen opens.
 * }
 */
function wp_admin_app_get_site_facts() {
	$usage = _wp_count_site_facts_usage();
	$facts = array();
	foreach ( wp_get_site_facts() as $key => $fact ) {
		try {
			$value = wp_get_site_fact_value( $key );
		} catch ( Throwable $error ) {
			// The code of a plugin. The other facts still show.
			error_log( "The value of the site fact $key can not be read. $error" );
			$value = null;
		}
		$facts[] = array(
			'key'        => (string) $key,
			'label'      => $fact['label'],
			'type'       => $fact['type'],
			'value'      => (string) $value,
			'places'     => $usage[ $key ] ?? 0,
			'isReadOnly' => isset( $fact['get_value_callback'] ),
		);
	}

	return array(
		'nonce'       => wp_create_nonce( 'admin-app-site-facts' ),
		'description' => array(
			'text' => __( 'What your site says in many places. Change it here, and every text that uses it changes.' ),
			'link' => null,
		),
		'facts'       => $facts,
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks what is open.
		'openKey'     => isset( $_GET['fact'] ) && is_string( $_GET['fact'] ) ? wp_unslash( $_GET['fact'] ) : null,
	);
}

/**
 * Saves a fact of the site: a new one, a changed one, or one that was removed.
 *
 * It reads the other facts again, so it keeps what someone else changed since the
 * screen was opened.
 *
 * @param string $nonce    The nonce of the screen.
 * @param array  $fact {
 *     The fact.
 *
 *     @type string $key   The key. Empty for a new fact.
 *     @type string $label The name.
 *     @type string $type  `string`, `date` or `url`.
 *     @type string $value The value.
 * }
 * @param int    $position Optional. Where a fact goes that is not in the list. Default 0, the start.
 * @return array {
 *     What happened.
 *
 *     @type string      $key   The key of the fact. Empty when it was not saved.
 *     @type string|null $error Why the fact was not saved.
 *     @type string|null $field The name of the field with the problem.
 * }
 */
function wp_admin_app_save_site_fact( $nonce, $fact, $position = 0 ) {
	wp_admin_app_check_site_facts_request( $nonce );

	$fact  = array_map( 'trim', array_filter( array_intersect_key( (array) $fact, array_flip( array( 'key', 'label', 'type', 'value' ) ) ), 'is_string' ) );
	$fact += array_fill_keys( array( 'key', 'label', 'type', 'value' ), '' );
	$clean = _wp_sanitize_site_facts( array( $fact ) )[0] ?? null;
	$fail  = static function ( $field, $error ) {
		return array(
			'key'   => '',
			'error' => $error,
			'field' => $field,
		);
	};
	if ( '' === $fact['label'] ) {
		return $fail( 'label', __( 'Enter a name.' ) );
	}
	if ( '' === $fact['value'] ) {
		return $fail( 'value', __( 'Enter a value.' ) );
	}
	if ( 'date' === $fact['type'] && '' === $clean['value'] ) {
		return $fail( 'value', __( 'Enter a valid date.' ) );
	}
	if ( 'url' === $fact['type'] && ( '' === $clean['value'] || preg_match( '/\s/', $fact['value'] ) ) ) {
		return $fail( 'value', __( 'Enter a valid address, such as https://example.com.' ) );
	}

	list( $facts, $removed ) = wp_admin_app_split_site_facts();

	$removed = array_filter( $removed, static fn( $item ) => $item['key'] !== $fact['key'] );
	$index   = '' === $fact['key'] ? false : array_search( $fact['key'], array_column( $facts, 'key' ), true );
	if ( false === $index ) {
		$index = max( 0, min( count( $facts ), (int) $position ) );
		array_splice( $facts, $index, 0, array( $fact ) );
	} else {
		$facts[ $index ] = $fact;
	}
	update_option( 'site_facts', array_merge( $facts, $removed ) );

	return array(
		'key'   => get_option( 'site_facts' )[ $index ]['key'],
		'error' => null,
		'field' => null,
	);
}

/**
 * Returns the facts of the site, and the removed ones that something still uses.
 *
 * A removed one that nothing uses is in neither list, so it goes away for good with the
 * next change. What is in the trash counts, because it can come back.
 *
 * @return array[] Both lists.
 */
function wp_admin_app_split_site_facts() {
	$facts   = array();
	$removed = array();
	foreach ( get_option( 'site_facts', array() ) as $fact ) {
		if ( empty( $fact['removed'] ) ) {
			$facts[] = $fact;
		} else {
			$removed[] = $fact;
		}
	}
	if ( $removed ) {
		$usage   = _wp_count_site_facts_usage( true );
		$removed = array_filter( $removed, static fn( $fact ) => isset( $usage[ $fact['key'] ] ) );
	}
	return array( $facts, $removed );
}

/**
 * Removes a fact of the site. The texts that use it stay as they are.
 *
 * Without the fact, they would show what was saved with them, which can be an old value.
 *
 * @param string $nonce The nonce of the screen.
 * @param string $key   The key of the fact.
 */
function wp_admin_app_remove_site_fact( $nonce, $key ) {
	wp_admin_app_check_site_facts_request( $nonce );

	list( $facts, $removed ) = wp_admin_app_split_site_facts();

	$usage = _wp_count_site_facts_usage( true );
	foreach ( $facts as $index => $fact ) {
		if ( $fact['key'] === $key ) {
			unset( $facts[ $index ] );
			if ( isset( $usage[ $key ] ) ) {
				$removed[] = array( 'removed' => true ) + $fact;
			}
		}
	}
	update_option( 'site_facts', array_merge( $facts, $removed ) );
}

/**
 * Returns the places that use a fact, for the list on the screen.
 *
 * @param string $nonce The nonce of the screen.
 * @param string $key   The key of the fact.
 * @return array[] The block widgets and the last 100 changed posts, each with an `id`, a `title`, the name of its
 *                 `type`, and the `url` where the user can edit it, if they can.
 */
function wp_admin_app_get_site_fact_places( $nonce, $key ) {
	wp_admin_app_check_site_facts_request( $nonce );

	$places = array();
	foreach ( _wp_get_widgets_with_site_facts() as $index => $widget ) {
		if ( in_array( $key, $widget['keys'], true ) ) {
			$places[] = array(
				'id'    => "widget-$index",
				'title' => html_entity_decode( wp_trim_words( do_blocks( $widget['content'] ), 8 ), ENT_QUOTES, 'UTF-8' ),
				'type'  => __( 'Widget' ),
				'url'   => current_user_can( 'edit_theme_options' ) ? admin_url( 'widgets.php' ) : null,
			);
		}
	}

	$query = new WP_Query(
		array(
			'post_type'              => array_values( get_post_types() ),
			'post_status'            => array_values( array_diff( get_post_stati(), array( 'trash', 'auto-draft' ) ) ),
			'meta_key'               => '_wp_site_fact',
			'meta_value'             => (string) $key,
			'posts_per_page'         => 100,
			'orderby'                => 'modified',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		)
	);
	foreach ( $query->posts as $post ) {
		$type     = get_post_type_object( $post->post_type );
		$places[] = array(
			'id'    => "post-$post->ID",
			'title' => html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' ),
			'type'  => $type ? $type->labels->singular_name : $post->post_type,
			'url'   => get_edit_post_link( $post, 'raw' ),
		);
	}
	return $places;
}
