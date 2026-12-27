<?php
/**
 * Admin app: the screen that changes a value everywhere, such as a price or a phone number.
 *
 * The ability `core/value-update` does all of the work. This only calls it as the person who is logged in, and adds what
 * a screen needs: names and addresses. The component is in `gutenberg/routes/admin-screen/change-value/`.
 *
 * The screen is in no menu. The command palette, and a selected value in the editor, lead to it.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Adds the screen, and its command.
 */
function wp_admin_app_add_change_value_page() {
	wp_register_admin_app_page(
		'change-value',
		array(
			'parent'     => 'admin.php',
			'title'      => __( 'Change a value everywhere' ),
			'capability' => 'edit_posts',
			'data'       => 'wp_admin_app_get_change_value_screen',
			'script'     => 'wp-admin-app-change-value',
		)
	);
	wp_register_command(
		'core/change-value',
		array(
			'label'      => __( 'Change a value everywhere' ),
			'url'        => admin_url( 'admin.php?page=change-value' ),
			'keywords'   => array( __( 'find and replace' ), __( 'price' ), __( 'phone number' ), __( 'opening hours' ), __( 'email address' ) ),
			'capability' => 'edit_posts',
		)
	);
}
add_action( 'admin_menu', 'wp_admin_app_add_change_value_page' );

/**
 * Registers what the screen can do.
 */
function wp_admin_app_register_change_value_functions() {
	foreach ( array(
		'find'    => true,
		'preview' => true,
		'change'  => false,
		'undo'    => false,
	) as $name => $is_readonly ) {
		wp_register_admin_app_function(
			"change-value/$name",
			array(
				'callback'            => 'preview' === $name ? 'wp_admin_app_preview_value' : "wp_admin_app_{$name}_value",
				// The ability checks each item.
				'permission_callback' => static fn() => current_user_can( 'edit_posts' ),
				'is_readonly'         => $is_readonly,
			)
		);
	}
}
add_action( 'admin_init', 'wp_admin_app_register_change_value_functions' );

/**
 * Returns the data of the screen: what the address says.
 *
 * @return array {
 *     The data.
 *
 *     @type string     $find   The value to look for, or an empty string.
 *     @type array|null $change The change in the address, so that somebody who comes back can undo it. It has an `id`, a
 *                              `title`, a `count` of items, and `isUndone`.
 * }
 */
function wp_admin_app_get_change_value_screen() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Looking for something changes nothing.
	$find   = isset( $_GET['find'] ) && is_string( $_GET['find'] ) ? wp_unslash( $_GET['find'] ) : '';
	$id     = isset( $_GET['change'] ) && wp_is_uuid( $_GET['change'] ) ? $_GET['change'] : '';
	$change = $id ? wp_get_changes( $id )[0] ?? null : null;
	// phpcs:enable
	return array(
		'find'   => mb_substr( trim( wp_check_invalid_utf8( $find, true ) ), 0, 200 ),
		'change' => $change ? array(
			'id'       => $change['id'],
			'title'    => $change['title'],
			'count'    => $change['count'],
			'isUndone' => $change['is_undone'],
		) : null,
	);
}

/**
 * Calls the ability.
 *
 * @access private
 *
 * @param array $input Input. See WP_Abilities_Value_Update.
 * @return array|WP_Error Output.
 */
function _wp_admin_app_update_value( $input ) {
	$ability = wp_get_ability( 'core/value-update' );
	return $ability ? $ability->execute( $input ) : new WP_Error( 'no_ability', __( 'This is turned off on this site.' ), array( 'status' => 404 ) );
}

/**
 * Looks for a value.
 *
 * @param mixed $value The value.
 * @param mixed $run   Optional. The `run` of an answer that was not done, to go on with it.
 * @return array|WP_Error A `run` and what is `done` when it takes longer. Otherwise the `check`, the `items`, and what is
 *                        `elsewhere`, see WP_Abilities_Value_Update.
 */
function wp_admin_app_find_value( $value, $run = '' ) {
	$answer = _wp_admin_app_update_value( is_string( $run ) && '' !== $run ? array( 'run' => $run ) : array( 'find' => is_string( $value ) ? $value : '' ) );
	if ( is_wp_error( $answer ) ) {
		return $answer;
	}
	if ( 'found' !== $answer['state'] ) {
		return array(
			'run'  => $answer['run'],
			'done' => $answer['progress']['done'] ?? 0,
		);
	}
	// An agent gets them in parts, because it has to read them.
	$items = $answer['items'];
	$next  = $answer;
	while ( ! empty( $next['after'] ) ) {
		$next = _wp_admin_app_update_value(
			array(
				'check' => $answer['check'],
				'after' => $next['after'],
			)
		);
		if ( is_wp_error( $next ) ) {
			return $next;
		}
		array_push( $items, ...$next['items'] );
	}
	$ids = array_filter( array_column( $items, 'id' ), 'is_int' );
	_prime_post_caches( $ids, false, false );
	return array(
		'check'     => $answer['check'],
		'items'     => array_map( '_wp_admin_app_prepare_value_item', $items ),
		'elsewhere' => array_map( '_wp_admin_app_prepare_value_item', WP_Abilities_Value_Update::get_elsewhere( $answer['check'] ) ?? array() ),
	);
}

/**
 * Adds the name of the type to an item, and where people can edit it.
 *
 * @access private
 *
 * @param array $item An item of the ability.
 * @return array The item with `typeLabel` and `url`, and with `whereLabel` for each place.
 */
function _wp_admin_app_prepare_value_item( $item ) {
	// Not everything has a type and an ID.
	$type  = $item['type'] ?? '';
	$id    = $item['id'] ?? null;
	$names = array(
		'site_fact' => __( 'Site fact' ),
		'setting'   => __( 'Settings' ),
		'widget'    => __( 'Widget' ),
	);
	$url   = null;
	if ( 'site_fact' === $type ) {
		$url = current_user_can( 'manage_options' ) ? admin_url( 'options-general.php?page=site-facts&fact=' . rawurlencode( (string) $id ) ) : null;
	} elseif ( 'setting' === $type ) {
		$url = current_user_can( 'manage_options' ) ? admin_url( 'options-general.php' ) : null;
	} elseif ( taxonomy_exists( $type ) && ! post_type_exists( $type ) ) {
		$names[ $type ] = get_taxonomy( $type )->labels->singular_name;
		$url            = get_edit_term_link( $id, $type );
	} elseif ( $id ) {
		$url = _wp_get_use_url( $item );
	}
	$item['title']     = html_entity_decode( $item['title'], ENT_QUOTES );
	$item['typeLabel'] = $names[ $type ] ?? get_post_type_object( $type )->labels->singular_name ?? $type;
	$item['url']       = $url;
	$item['viewUrl']   = is_int( $id ) && post_type_exists( $type ) && is_post_publicly_viewable( $id ) ? get_permalink( $id ) : null;
	foreach ( $item['places'] ?? array() as $index => $place ) {
		$item['places'][ $index ]['whereLabel'] = array(
			'title'     => __( 'Title' ),
			'excerpt'   => __( 'Excerpt' ),
			'site_fact' => '',
		)[ $place['where'] ] ?? WP_Block_Type_Registry::get_instance()->get_registered( $place['where'] )->title ?? '';
	}
	return $item;
}

/**
 * Returns how a new value looks in each place, while somebody types it. Nothing is stored.
 *
 * @param mixed $check   The search.
 * @param mixed $replace The new value.
 * @param mixed $ids     The places that are not chosen from the start, because they need a look.
 * @return array The `forms`, from each old text to the new one, or why the value does not work as `error`.
 */
function wp_admin_app_preview_value( $check, $replace, $ids ) {
	$change = WP_Abilities_Value_Update::get_change(
		array(
			'check'   => $check,
			'replace' => $replace,
			'also'    => array_values( array_filter( (array) $ids, 'is_string' ) ),
		)
	);
	return is_array( $change ) ? array( 'forms' => (object) $change['forms'] ) : array( 'error' => $change ? $change->get_error_message() : __( 'Look for the value again.' ) );
}

/**
 * Changes the chosen places.
 *
 * The ability asks a person before it changes something. The screen has shown everything that the question says: both
 * values, each place with its sentence, and how many there are. So the button is the answer, and only for this change.
 *
 * @param mixed $change The change: `check`, `replace`, `also` and `leave_out`. Or the `run` of an answer that was not done.
 * @return array|WP_Error A `run`, with what is `done` of the `total`, when it takes longer. Otherwise the `change` for the
 *                        way back, how many places and items it changed, and the `others` that stayed as they are.
 */
function wp_admin_app_change_value( $change ) {
	$input    = array_intersect_key( (array) $change, array_flip( array( 'check', 'replace', 'also', 'leave_out', 'run' ) ) );
	$question = WP_Abilities_Value_Update::get_question( $input );
	if ( is_wp_error( $question ) ) {
		return $question;
	}
	$say_yes = static fn( $answer, $args ) => $question && $args['key'] === $question['key'] ? array(
		'action'  => 'accept',
		'content' => array(),
	) : $answer;
	add_filter( 'wp_ask_person_answer', $say_yes, 10, 2 );
	$answer  = _wp_admin_app_update_value( $input );
	remove_filter( 'wp_ask_person_answer', $say_yes );
	if ( is_wp_error( $answer ) ) {
		return $answer;
	}
	if ( 'changed' !== $answer['state'] ) {
		return array( 'run' => $answer['run'] ) + ( $answer['progress'] ?? array() );
	}
	return array(
		'change'     => $answer['change'],
		'count'      => $answer['count'],
		'itemCount'  => $answer['item_count'],
		'others'     => $answer['others'] ?? array(),
		'otherCount' => $answer['other_count'] ?? count( $answer['others'] ?? array() ),
	);
}

/**
 * Takes a change back.
 *
 * @param mixed $id The change.
 * @return array|WP_Error Whether there was time for all of it, as `isDone`, and the `others` that stayed as they are.
 */
function wp_admin_app_undo_value( $id ) {
	$result = is_string( $id ) ? wp_undo_change( $id, 15 ) : new WP_Error( 'invalid_change', __( 'Something went wrong. Reload the page and try again.' ), array( 'status' => 400 ) );
	return is_wp_error( $result ) ? $result : array(
		'isDone' => $result['is_done'],
		'others' => $result['others'],
	);
}
