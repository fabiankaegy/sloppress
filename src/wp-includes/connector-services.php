<?php
/**
 * Connectors API: working with another service.
 *
 * Three things do not know each other. A **connector** answers for one service (`provides` in
 * WP_Connector_Registry::register()). A **use** is a feature that needs something, such as documents to import
 * (wp_register_connector_use()). A person decides on Settings → Connections which service a use gets, and
 * wp_ask_connector() brings them together.
 *
 *     add_action( 'init', function () {
 *         wp_register_connector_use( 'my-plugin/briefs', array(
 *             'label' => __( 'Briefs next to a post', 'my-plugin' ),
 *             'needs' => array( 'core/document-query', 'core/document-get' ),
 *         ) );
 *     } );
 *
 *     $answer = wp_ask_connector( 'my-plugin/briefs', 'core/document-query', array( 'search' => 'Summer' ) );
 *
 * @package WordPress
 * @subpackage Connectors
 * @since 7.3.0
 */

/**
 * Registers a feature that needs another service.
 *
 * @since 7.3.0
 *
 * @param string $name The name, with a prefix, such as `my-plugin/briefs`.
 * @param array  $args {
 *     The feature.
 *
 *     @type string   $label       What the site does with the service, in a few words.
 *     @type string   $description Optional. One sentence more.
 *     @type string[] $needs       The abilities that it asks for, see wp_get_connector_abilities(). One service has to
 *                                 provide all of them.
 *     @type string[] $wants       Optional. More abilities that it asks for, when the service has them. Otherwise, the answer is
 *                                 an error with the code `connector_invalid`.
 *     @type bool     $asks_person Optional. Whether a person chooses the service each time, such as in the form of an import. The
 *                                 plugin then has `connector` in the arguments of wp_ask_connector(), and there is no choice on
 *                                 the screen. Default false.
 *     @type bool     $is_optional Optional. Whether the screen only shows it when there is a connector for it. Default false.
 * }
 * @return bool Whether it is registered.
 */
function wp_register_connector_use( string $name, array $args ): bool {
	if ( ! preg_match( '#^[a-z0-9-]+/[a-z0-9-]+$#D', $name ) || empty( $args['label'] ) || empty( $args['needs'] ) || ! is_array( $args['needs'] ) ) {
		_doing_it_wrong( __FUNCTION__, __( 'It needs a name with a prefix, such as "my-plugin/briefs", a "label", and in "needs" the abilities that it asks for.' ), '7.3.0' );
		return false;
	}
	$GLOBALS['wp_connector_uses'][ $name ] = array(
		'label'       => (string) $args['label'],
		'description' => (string) ( $args['description'] ?? '' ),
		'needs'       => array_values( $args['needs'] ),
		'wants'       => array_values( (array) ( $args['wants'] ?? array() ) ),
		'asks_person' => ! empty( $args['asks_person'] ),
		'is_optional' => ! empty( $args['is_optional'] ),
	);
	return true;
}

/**
 * Unregisters a feature that needs another service.
 *
 * @since 7.3.0
 *
 * @param string $name The name.
 * @return bool Whether there was one.
 */
function wp_unregister_connector_use( string $name ): bool {
	$has_use = isset( $GLOBALS['wp_connector_uses'][ $name ] );
	unset( $GLOBALS['wp_connector_uses'][ $name ] );
	return $has_use;
}

/**
 * Returns the features that need another service.
 *
 * @since 7.3.0
 *
 * @return array[] The features, by name. See wp_register_connector_use().
 */
function wp_get_connector_uses(): array {
	return $GLOBALS['wp_connector_uses'] ?? array();
}

/**
 * Registers what agents and apps do with services, one use for each kind.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_register_default_connector_uses(): void {
	$needs = array();
	$wants = array();
	foreach ( wp_get_connector_abilities() as $name => $ability ) {
		if ( empty( $ability['is_optional'] ) ) {
			$needs[ $ability['kind'] ][] = $name;
		} else {
			$wants[ $ability['kind'] ][] = $name;
		}
	}
	foreach ( array_intersect_key( wp_get_connector_kinds(), $needs ) as $kind => $texts ) {
		wp_register_connector_use(
			"core/agents-$kind",
			array(
				'label'       => $texts['agents'],
				'needs'       => $needs[ $kind ],
				'wants'       => $wants[ $kind ] ?? array(),
				'is_optional' => true,
			)
		);
	}
}
add_action( 'init', '_wp_register_default_connector_uses', 20 );

/**
 * Returns the connectors that a use can have, connected or not.
 *
 * @since 7.3.0
 *
 * @param string $name The name of the use.
 * @return string[] The IDs.
 */
function wp_get_connectors_for_use( string $name ): array {
	$needs = wp_get_connector_uses()[ $name ]['needs'] ?? null;
	if ( null === $needs ) {
		return array();
	}
	$ids = array();
	foreach ( wp_get_connectors() as $id => $connector ) {
		if ( isset( $connector['provides'] ) && ! array_diff( $needs, array_keys( $connector['provides'] ) ) ) {
			$ids[] = (string) $id;
		}
	}
	return $ids;
}

/**
 * Returns the connector that a use has.
 *
 * WordPress never picks one of several, because then the content of a site could end up in the wrong service. For the same
 * reason, nothing takes the place of one that someone chose and that does not work anymore.
 *
 * @since 7.3.0
 *
 * @param string $name The name of the use.
 * @param int    $user Optional. The ID of a person, whose own connections count too. Default 0.
 * @return array {
 *     The connector.
 *
 *     @type string|null $id        Its ID, or null when nothing can be asked.
 *     @type bool        $is_chosen Whether a person chose it. Without a choice, it is the only one that is connected.
 *     @type string      $problem   Without an ID: 'none' (nothing is connected), 'choose' (there are several), or 'gone' (the
 *                                  one that someone chose is not connected). Otherwise, an empty string.
 * }
 */
function wp_get_connector_of_use( string $name, int $user = 0 ): array {
	$connected = array_values(
		array_filter(
			wp_get_connectors_for_use( $name ),
			static fn( $id ) => _wp_is_connector_connected( $id, $user )
		)
	);
	$chosen    = (string) ( get_option( 'wp_connector.choices', array() )[ $name ] ?? '' );
	if ( '' !== $chosen ) {
		$is_there = in_array( $chosen, $connected, true );
		return array(
			'id'        => $is_there ? $chosen : null,
			'is_chosen' => true,
			'problem'   => $is_there ? '' : 'gone',
		);
	}
	return array(
		'id'        => 1 === count( $connected ) ? $connected[0] : null,
		'is_chosen' => false,
		'problem'   => array( 'none', '' )[ count( $connected ) ] ?? 'choose',
	);
}

/**
 * Says if somebody has connected a service, also when that does not work at the moment.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $id   The ID of the connector.
 * @param int    $user Optional. The ID of a person, whose own connection counts too. Default 0.
 * @return bool Whether the site or the person has a connection.
 */
function _wp_is_connector_connected( string $id, int $user = 0 ): bool {
	return 'none' !== wp_get_connector_state( $id, 0 )['state'] || ( $user && 'none' !== wp_get_connector_state( $id, $user )['state'] );
}

/**
 * Returns the error for a use without a service.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $problem The `problem` of wp_get_connector_of_use().
 * @return WP_Error The error.
 */
function _wp_get_no_connector_error( string $problem ): WP_Error {
	return new WP_Error(
		'connector_not_connected',
		array(
			'none'   => __( 'No service is connected for this. An administrator can connect one in Settings → Connections.' ),
			'choose' => __( 'Several services are connected for this. An administrator has to choose one in Settings → Connections.' ),
			'gone'   => __( 'The service that was chosen for this is not connected anymore. An administrator can change that in Settings → Connections.' ),
		)[ $problem ],
		array( 'status' => 409 )
	);
}

/**
 * Returns who will have written something in a service, so that people see it before.
 *
 * @since 7.3.0
 *
 * @param string $name The name of the use.
 * @param int    $user The ID of the person.
 * @return array|WP_Error {
 *     The sender, or an error with a code of wp_ask_connector() when nothing can be written.
 *
 *     @type string $connector   The ID of the connector.
 *     @type string $name        The name of the service.
 *     @type string $account     The name of the account there. Empty when the service does not say it.
 *     @type bool   $is_personal Whether it is the own account of the person, and not the one of the site.
 *     @type int    $since       When somebody connected it. 0 for a key in a constant.
 *     @type string $connection  A text that is another one after somebody has connected again.
 * }
 */
function wp_get_connector_sender( string $name, int $user ) {
	$found = wp_get_connector_of_use( $name, $user );
	if ( null === $found['id'] ) {
		return _wp_get_no_connector_error( $found['problem'] );
	}
	$own    = $user ? wp_get_connector_state( $found['id'], $user ) : array( 'state' => 'none' );
	$state  = 'none' === $own['state'] ? wp_get_connector_state( $found['id'], 0 ) : $own;
	$stored = _wp_run_with_connector_owner( 'none' === $own['state'] ? 0 : $user, static fn() => _wp_get_connector_connection( $found['id'] ) );
	return array(
		'connector'   => $found['id'],
		'name'        => wp_get_connector( $found['id'] )['name'],
		'account'     => $state['account'],
		'is_personal' => 'none' !== $own['state'],
		// A key in a constant has no time, but its print.
		'since'       => (int) ( $stored['since'] ?? 0 ),
		'connection'  => wp_hash( ( $stored['since'] ?? '' ) . ( 'database' === $state['source'] ? '' : $stored['print'] ?? '' ) ),
	);
}

/**
 * Stores which connector a use has.
 *
 * @since 7.3.0
 *
 * @param string $name The name of the use.
 * @param string $id   The ID of the connector. Empty for no choice.
 * @return bool Whether this is possible.
 */
function wp_choose_connector( string $name, string $id ): bool {
	if ( '' !== $id && ! in_array( $id, wp_get_connectors_for_use( $name ), true ) ) {
		return false;
	}
	$choices = get_option( 'wp_connector.choices', array() );
	unset( $choices[ $name ] );
	if ( '' !== $id ) {
		$choices[ $name ] = $id;
	}
	update_option( 'wp_connector.choices', $choices, false );
	return true;
}

/**
 * Asks the service that a use has.
 *
 * It does not check what the current user can do, because it is also for code that works without one, such as a task of
 * WP-Cron. So check that before. Agents and apps use the ability with the same name, which does.
 *
 * Someone waits for the service, so do not call this while a page renders.
 *
 * @since 7.3.0
 *
 * @param string $use_name The name of the use, see wp_register_connector_use().
 * @param string $ability  The name of the ability, see wp_get_connector_abilities().
 * @param array  $input    Optional. The input. Default empty array.
 * @param array  $args     {
 *     Optional. Arguments.
 *
 *     @type bool   $is_fresh  Whether to ask even when there is an answer from a moment ago. Default false.
 *     @type string $connector The ID of a connector that a person has just chosen, such as in the form of an import. It has
 *                             to be one of wp_get_connectors_for_use(). By default, the one that the use has.
 *     @type string $key       For an ability that writes: a name for this one time, such as `note-12`. With the same name, the same
 *                             person and the same input, nothing happens twice for a day, and the first answer comes again.
 *                             When nobody knows if it worked, because the answer got lost, the error says so. An ability with
 *                             `is_repeatable` ignores it.
 *     @type int    $key_seconds How long that counts. Default is one day.
 *     @type int    $user      The ID of the person who asks, or who started a run. When they have connected the service with
 *                             their own account, it answers with what they can see there. Otherwise, the connection of the
 *                             site does. Without it, only the one of the site counts, because nobody else may see what a
 *                             person can open. What it returns is then for this person, until they decide to share it.
 * }
 * @return array|WP_Error The answer as in the schema of the ability, and with `connector`, the ID of the one that answered,
 *                        `is_personal`, whether it is from the connection of the person, `is_repeated`, when it is the first
 *                        answer to the same `key`, and `as_of`, the time of the answer. An old
 *                        one is possible when the service does not answer. The error
 *                        has one of these codes: `connector_not_connected`, `connector_refused` (the service does not
 *                        accept the key), `connector_not_found`, `connector_invalid`, `connector_try_later` (with
 *                        `retry_after` in seconds in its data), `connector_changed` (the service works in another way now),
 *                        `connector_unknown` (nobody knows if a change happened, because the answer got lost), or
 *                        `connector_failed`.
 */
function wp_ask_connector( string $use_name, string $ability, array $input = array(), array $args = array() ) {
	$schema = wp_get_connector_abilities()[ $ability ] ?? null;
	$use    = wp_get_connector_uses()[ $use_name ] ?? null;
	if ( null === $schema || ! $use || ! in_array( $ability, array_merge( $use['needs'], $use['wants'] ), true ) ) {
		_doing_it_wrong(
			__FUNCTION__,
			/* translators: 1: Name of a feature, 2: name of an ability. */
			sprintf( __( '"%1$s" has to be registered with wp_register_connector_use(), and to say that it needs "%2$s".' ), esc_html( $use_name ), esc_html( $ability ) ),
			'7.3.0'
		);
		return new WP_Error( 'connector_invalid', __( 'This feature did not say that it needs this from a service.' ), array( 'status' => 400 ) );
	}

	$user  = (int) ( $args['user'] ?? 0 );
	$found = wp_get_connector_of_use( $use_name, $user );
	if ( isset( $args['connector'] ) ) {
		$is_there = in_array( $args['connector'], wp_get_connectors_for_use( $use_name ), true ) && _wp_is_connector_connected( $args['connector'], $user );
		$found    = array(
			'id'      => $is_there ? $args['connector'] : null,
			'problem' => 'gone',
		);
	}
	if ( null === $found['id'] ) {
		return _wp_get_no_connector_error( $found['problem'] );
	}
	$id    = $found['id'];
	$owner = $user && 'none' !== wp_get_connector_state( $id, $user )['state'] ? $user : 0;
	if ( (int) ( $GLOBALS['wp_connector_owner'] ?? 0 ) !== $owner ) {
		return _wp_run_with_connector_owner( $owner, static fn() => wp_ask_connector( $use_name, $ability, $input, $args ) );
	}
	$state = wp_get_connector_state( $id );
	// Before a call, a tool that has changed is checked again. It can be right by now.
	if ( ! in_array( $state['state'], array( 'connected', 'unchecked', 'changed' ), true ) ) {
		_wp_report_connector_problem( $id, $state );
		return new WP_Error( 'refused' === $state['state'] ? 'connector_refused' : 'connector_not_connected', $state['reason'], array( 'status' => 409 ) );
	}

	$is_valid = rest_validate_value_from_schema( $input, $schema['input_schema'], 'input' );
	if ( is_wp_error( $is_valid ) ) {
		return new WP_Error( 'connector_invalid', $is_valid->get_error_message(), array( 'status' => 400 ) );
	}
	$input = rest_sanitize_value_from_schema( $input, $schema['input_schema'], 'input' );
	foreach ( $schema['input_schema']['properties'] ?? array() as $name => $property ) {
		if ( isset( $property['default'] ) ) {
			$input += array( $name => $property['default'] );
		}
	}

	$cache  = ! empty( $schema['max_age'] ) ? _wp_get_connector_cache_key( $id, $ability, $input ) : '';
	$stored = $cache ? get_transient( $cache ) : false;
	if ( $stored && empty( $args['is_fresh'] ) && time() - $stored['time'] < $schema['max_age'] ) {
		return $stored['answer'];
	}

	$callback = wp_get_connector( $id )['provides'][ $ability ] ?? null;
	if ( ! $callback ) {
		/* translators: 1: Name of a service, 2: what is asked, such as "List folders with documents". */
		return new WP_Error( 'connector_invalid', sprintf( __( '%1$s does not have this: %2$s' ), wp_get_connector( $id )['name'], $schema['label'] ), array( 'status' => 400 ) );
	}
	$is_writing = ! empty( $schema['is_writing'] );
	$is_risky   = $is_writing && empty( $schema['is_repeatable'] );
	$once       = $is_risky && ! empty( $args['key'] ) ? 'wp_connector_once_' . md5( wp_json_encode( array( _wp_get_connection_name( $id ), $use_name, $ability, $args['key'], $user, $input ) ) ) : '';
	if ( $once ) {
		$first = get_transient( $once );
		if ( is_array( $first ) ) {
			return array( 'is_repeated' => true ) + $first;
		}
		$seconds = (int) ( $args['key_seconds'] ?? DAY_IN_SECONDS );
		// From here on, somebody who repeats this can not know if it worked.
		if ( $first || ! _wp_start_connector_change( $once, $seconds ) ) {
			return _wp_get_connector_error( $id, 'unknown' );
		}
	}

	$before                              = $GLOBALS['wp_connector_is_writing'] ?? false;
	$GLOBALS['wp_connector_is_writing']  = $is_writing;
	$written_before                      = $GLOBALS['wp_connector_has_written'] ?? 0;
	$GLOBALS['wp_connector_has_written'] = 0;
	$answer                              = _wp_call_connector( $id, $callback, $input );
	$has_written                         = $GLOBALS['wp_connector_has_written'];
	$GLOBALS['wp_connector_is_writing']  = $before;
	// A callback can ask for something else in the middle of its change.
	$GLOBALS['wp_connector_has_written'] = max( $written_before, $has_written );

	if ( $is_risky && is_wp_error( $answer ) && ( 'connector_failed' === $answer->get_error_code() || 2 === $has_written ) ) {
		// It can have happened, and only the answer got lost, or something after the change did not work.
		$answer = _wp_get_connector_error( $id, 'unknown' );
	} elseif ( $once && is_wp_error( $answer ) ) {
		// It did not happen, so it can be tried again.
		delete_transient( $once );
	}
	if ( is_wp_error( $answer ) ) {
		$bad = array(
			'connector_refused' => 'refused',
			'connector_changed' => 'changed',
		)[ $answer->get_error_code() ] ?? '';
		if ( '' !== $bad ) {
			_wp_update_connector_connection(
				$id,
				array(
					'state'   => $bad,
					'checked' => time(),
				)
			);
			_wp_report_connector_problem( $id, wp_get_connector_state( $id ) );
		}
		// An old answer is better than none, when nobody asked for a new one.
		if ( $stored && empty( $args['is_fresh'] ) && in_array( $answer->get_error_code(), array( 'connector_try_later', 'connector_failed' ), true ) ) {
			return $stored['answer'];
		}
		return $answer;
	}

	if ( 'changed' === $state['state'] ) {
		wp_check_connector( $id );
	}

	$is_valid = is_array( $answer ) ? rest_validate_value_from_schema( $answer, $schema['output_schema'], 'answer' ) : new WP_Error( 'no_array', __( 'The answer is not an array.' ) );
	if ( is_wp_error( $is_valid ) ) {
		_doing_it_wrong(
			__FUNCTION__,
			/* translators: 1: ID of a connector, 2: name of an ability, 3: what is wrong. */
			sprintf( __( 'The connector "%1$s" gave a wrong answer to "%2$s": %3$s' ), esc_html( $id ), esc_html( $ability ), esc_html( $is_valid->get_error_message() ) ),
			'7.3.0'
		);
		return _wp_get_connector_error( $id, $is_risky ? 'unknown' : 'failed' );
	}
	if ( isset( $schema['clean'] ) ) {
		$answer = call_user_func( $schema['clean'], $answer );
	}
	$answer['connector']   = $id;
	$answer['is_personal'] = $owner > 0;
	$answer['as_of']       = gmdate( 'Y-m-d\TH:i:s\Z' );

	if ( $once ) {
		set_transient( $once, $answer, $seconds );
	}
	if ( $is_writing ) {
		_wp_forget_connector_answers( $id );
	}
	if ( $cache ) {
		set_transient(
			$cache,
			array(
				'time'   => time(),
				'answer' => $answer,
			),
			DAY_IN_SECONDS
		);
	}
	return $answer;
}

/**
 * Remembers that a change has started, for only one of several requests that come at the same time.
 *
 * @since 7.3.0
 * @access private
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 *
 * @param string $name    The name of the transient that gets the answer.
 * @param int    $seconds Optional. How long it counts. Default is one day.
 * @return bool Whether this request is the first one.
 */
function _wp_start_connector_change( string $name, int $seconds = DAY_IN_SECONDS ): bool {
	global $wpdb;
	if ( wp_using_ext_object_cache() ) {
		return wp_cache_add( $name, 'started', 'transient', $seconds );
	}
	// set_transient() does not say who was first.
	if ( ! $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $wpdb->options ( option_name, option_value, autoload ) VALUES ( %s, %d, 'off' )", '_transient_timeout_' . $name, time() + $seconds ) ) ) {
		return false;
	}
	return set_transient( $name, 'started', $seconds );
}

/**
 * Sends a request to the service of a connector, with its key.
 *
 * It is for the callbacks of the connector. They never see the key, and it only goes to the addresses in `api`.
 *
 * PUT and PATCH are only possible during an ability that writes, and DELETE never is. That helps honest plugins to do what they
 * say. It is no protection: a service can also change something with a POST, and a plugin can send its own requests. What
 * protects is a key that only has the right to read.
 *
 * @since 7.3.0
 *
 * @param string $id   The ID of the connector.
 * @param string $path The path below the first address in `api`, or a whole address that starts with one of them.
 * @param array  $args {
 *     Optional. The request.
 *
 *     @type string $method  'GET', 'POST' (many services want it for a search), 'PUT' or 'PATCH'. Default 'GET'.
 *     @type bool   $is_reading Whether a POST only reads, such as a search. When something after a change does not work,
 *                           WordPress does not send the change again. This says that it was none. Default false.
 *     @type array  $query   What to add to the address.
 *     @type array  $body    What to send, as JSON.
 *     @type array  $headers More headers, such as the version of the API.
 *     @type int    $timeout How many seconds to wait. Default 15.
 * }
 * @return mixed|WP_Error The answer: decoded, when it is JSON, and otherwise a string. Or an error with a code of
 *                        wp_ask_connector(), and with `response` in its data, what the service said.
 */
function wp_connector_request( string $id, string $path, array $args = array() ) {
	$connector = wp_get_connector( $id );
	if ( empty( $connector['api'] ) ) {
		return new WP_Error( 'connector_invalid', __( 'This connector has no address.' ) );
	}
	$url  = str_contains( $path, '://' ) ? $path : $connector['api'][0] . ltrim( $path, '/' );
	$apis = array_filter( $connector['api'], static fn( $api ) => str_starts_with( $url, $api ) );
	if ( ! $apis || preg_match( '#(^|/)\.\.?(/|$)#', rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) ) {
		_doing_it_wrong( __FUNCTION__, __( 'The key can only be sent to the addresses in "api".' ), '7.3.0' );
		return new WP_Error( 'connector_invalid', __( 'The key can only be sent to the addresses in "api".' ) );
	}
	if ( ! empty( $args['query'] ) ) {
		$url = add_query_arg( rawurlencode_deep( $args['query'] ), $url );
	}

	return _wp_read_connector_response( $id, _wp_send_connector_request( $id, $url, $args ) );
}

/**
 * Calls a tool of the MCP server of a service.
 *
 * It is for the callbacks of a connector with `server`, which has to name the tool in `tools`. When the server has changed
 * it, it is not called, and the error has the code `connector_changed`.
 *
 * @since 7.3.0
 *
 * @param string $id    The ID of the connector.
 * @param string $name  The name of the tool.
 * @param array  $input Optional. What to send. Default empty array.
 * @return array|string|WP_Error The answer: an array, when it has data or is JSON, and otherwise its text. Or an error with a code
 *                               of wp_ask_connector().
 */
function wp_call_connector_tool( string $id, string $name, array $input = array() ) {
	return WP_Connector_Tools::call( $id, $name, $input );
}

/**
 * Sends a request with the key, or with a token for it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $id   The ID of the connector.
 * @param string $url  The address. Whoever calls this has checked that the key may go there.
 * @param array  $args The request, see wp_connector_request().
 * @return array|WP_Error The response, or an error with a code of wp_ask_connector().
 */
function _wp_send_connector_request( string $id, string $url, array $args ) {
	$method = $args['method'] ?? 'GET';
	if ( ! in_array( $method, empty( $GLOBALS['wp_connector_is_writing'] ) ? array( 'GET', 'POST' ) : array( 'GET', 'POST', 'PUT', 'PATCH' ), true ) ) {
		_doing_it_wrong( 'wp_connector_request', __( 'Only an ability that writes can use PUT and PATCH, and nothing can use DELETE.' ), '7.3.0' );
		return new WP_Error( 'connector_invalid', __( 'This can not change anything in the service.' ) );
	}

	// Here, because every request comes through here, also the ones that a plugin sends on its own.
	$state = wp_get_connector_state( $id );
	if ( 'paused' === $state['state'] ) {
		return new WP_Error( 'connector_not_connected', $state['reason'], array( 'status' => 409 ) );
	}
	$pause = (int) get_transient( 'wp_connector_pause_' . _wp_get_connection_name( $id ) ) - time();
	if ( $pause > 0 ) {
		return _wp_get_connector_error( $id, 'try_later', array( 'retry_after' => $pause ) );
	}

	// When a request after a change does not work, the change has happened. The connector only knows about its last request.
	if ( 1 === ( $GLOBALS['wp_connector_has_written'] ?? 0 ) ) {
		$GLOBALS['wp_connector_has_written'] = 2;
	}

	$auth                   = wp_get_connector( $id )['authentication'];
	list( $header, $value ) = explode( ':', $auth['header'] ?? 'Authorization: Bearer %s', 2 );

	$request = array(
		'method'              => $method,
		'timeout'             => $args['timeout'] ?? 15,
		// The key would go to the other address, too.
		'redirection'         => 0,
		'limit_response_size' => 20 * MB_IN_BYTES,
		'body'                => isset( $args['body'] ) ? wp_json_encode( $args['body'] ) : null,
	);
	$headers = ( $args['headers'] ?? array() ) + ( isset( $args['body'] ) ? array( 'Content-Type' => 'application/json' ) : array() );
	// A token can end early. Only when a new one does not work either, something is wrong with the key.
	$tries = isset( $auth['token'] ) || 'oauth' === $auth['method'] ? 2 : 1;
	for ( $try = 1; $try <= $tries; $try++ ) {
		$token = _wp_get_connector_token( $id, $try > 1 );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$request['headers'] = array( $header => str_replace( '%s', $token, trim( $value ) ) ) + $headers;

		$response = wp_safe_remote_request( $url, $request );
		if ( 401 !== wp_remote_retrieve_response_code( $response ) ) {
			break;
		}
	}
	$status = (int) wp_remote_retrieve_response_code( $response );
	if ( 'GET' !== $method && empty( $args['is_reading'] ) && 2 !== ( $GLOBALS['wp_connector_has_written'] ?? 0 ) && ( $status < 300 || $status >= 500 ) ) {
		$GLOBALS['wp_connector_has_written'] = 1;
	}
	return $response;
}

/**
 * Makes an answer or an error of a response, in the same way for all services.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string         $id       The ID of the connector.
 * @param array|WP_Error $response The response.
 * @return mixed|WP_Error See wp_connector_request().
 */
function _wp_read_connector_response( string $id, $response ) {
	if ( is_wp_error( $response ) ) {
		return str_starts_with( (string) $response->get_error_code(), 'connector_' ) ? $response : _wp_get_connector_error( $id, 'failed' );
	}
	$status = (int) wp_remote_retrieve_response_code( $response );
	$body   = wp_remote_retrieve_body( $response );
	if ( str_contains( (string) wp_remote_retrieve_header( $response, 'content-type' ), 'json' ) ) {
		$body = json_decode( $body, true );
	}
	if ( $status >= 200 && $status < 300 ) {
		return $body;
	}

	$data = array(
		'service_status' => $status,
		'response'       => $body,
	);
	if ( 429 === $status || 503 === $status ) {
		$after = wp_remote_retrieve_header( $response, 'retry-after' );
		$after = is_numeric( $after ) ? (int) $after : (int) strtotime( (string) $after ) - time();
		$after = min( max( $after, 5 ), DAY_IN_SECONDS );
		// Everybody else has to wait, too. Otherwise, the service counts these requests again.
		set_transient( 'wp_connector_pause_' . _wp_get_connection_name( $id ), time() + $after, $after );
		return _wp_get_connector_error( $id, 'try_later', $data + array( 'retry_after' => $after ) );
	}
	$code = array(
		400 => 'invalid',
		401 => 'refused',
		403 => 'not_found',
		404 => 'not_found',
		410 => 'not_found',
		422 => 'invalid',
	)[ $status ] ?? 'failed';
	return _wp_get_connector_error( $id, $code, $data );
}

/**
 * Returns an error with the same text for all services.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $id   The ID of the connector.
 * @param string $code The code, without `connector_`.
 * @param array  $data Optional. More data. Default empty array.
 * @return WP_Error The error.
 */
function _wp_get_connector_error( string $id, string $code, array $data = array() ): WP_Error {
	$texts = array(
		/* translators: %s: Name of a service. */
		'refused'   => __( '%s does not accept the key anymore.' ),
		/* translators: %s: Name of a service. */
		'not_found' => __( '%s has nothing with this ID, or it is not shared with this site.' ),
		/* translators: %s: Name of a service. */
		'invalid'   => __( '%s did not accept the request.' ),
		/* translators: %s: Name of a service. */
		'try_later' => __( '%s gets too many requests at the moment. Try again later.' ),
		/* translators: %s: Name of a service. */
		'unknown'   => __( '%s did not answer, so nobody knows if it worked. Look there before you try again.' ),
		/* translators: %s: Name of a service. */
		'failed'    => __( '%s did not answer. Try again later.' ),
	);
	$codes = array(
		'refused'   => 409,
		'not_found' => 404,
		'invalid'   => 400,
		'try_later' => 503,
		'unknown'   => 502,
		'failed'    => 502,
	);
	return new WP_Error( "connector_$code", sprintf( $texts[ $code ], wp_get_connector( $id )['name'] ), $data + array( 'status' => $codes[ $code ] ) );
}

/**
 * Calls a callback of a connector. An error in it stays there.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string     $id       The ID of the connector.
 * @param callable   $callback The callback.
 * @param array|null $input    The input. Null for a callback that only gets the ID.
 * @return mixed|WP_Error What it returned. An error has a code of wp_ask_connector(), and nothing of the response.
 */
function _wp_call_connector( string $id, callable $callback, ?array $input ) {
	try {
		$answer = null === $input ? call_user_func( $callback, $id ) : call_user_func( $callback, $input, $id );
	} catch ( Throwable $error ) {
		// The text can have something of the service in it, so it is only for the log.
		wp_trigger_error( '', "Connector $id: " . $error->getMessage(), E_USER_WARNING );
		return _wp_get_connector_error( $id, 'failed' );
	}
	if ( is_wp_error( $answer ) ) {
		$data = (array) $answer->get_error_data();
		// Texts of the service, which can reach an agent.
		unset( $data['response'], $data['detail'] );
		$code = $answer->get_error_code();
		return str_starts_with( (string) $code, 'connector_' )
			? new WP_Error( $code, $answer->get_error_message(), $data )
			: new WP_Error( 'connector_failed', $answer->get_error_message(), array( 'status' => 502 ) );
	}
	return $answer;
}

/*
 * The connection: the key, and what WordPress knows about it. It is one option for each connector, `wp_connector_{$id}`, which
 * does not load with the others.
 */

/**
 * Runs something with the connection of a person, and not the one of the site.
 *
 * The callbacks of a connector do not know whose connection it is, so nothing has to pass it on.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int|null $user     The ID of the user, 0 for the site, or null for what it is now.
 * @param callable $callback What to run.
 * @return mixed What it returned.
 */
function _wp_run_with_connector_owner( ?int $user, callable $callback ) {
	global $wp_connector_owner;
	$before             = $wp_connector_owner;
	$wp_connector_owner = $user ?? (int) $before;
	try {
		return $callback();
	} finally {
		$wp_connector_owner = $before;
	}
}

/**
 * Returns the end of a name for what belongs to one connection.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $id The ID of the connector.
 * @return string The ID, and for a person also theirs. The ID of a connector can not have a dot.
 */
function _wp_get_connection_name( string $id ): string {
	$owner = (int) ( $GLOBALS['wp_connector_owner'] ?? 0 );
	return $owner ? "$id.$owner" : $id;
}

/**
 * Returns the state of a connector.
 *
 * @since 7.3.0
 *
 * @param string   $id   The ID of the connector.
 * @param int|null $user Optional. The ID of a user for their own connection, or 0 for the one of the site, which is the default.
 * @return array {
 *     The state.
 *
 *     @type string $state   - 'none': there is no key.
 *                           - 'connected': the service answered.
 *                           - 'unchecked': there is a key, but the service did not answer yet.
 *                           - 'refused': the service does not accept the key.
 *                           - 'changed': its MCP server has changed a tool that the connector uses.
 *                           - 'unreadable': WordPress can not read the key, because the secret keys of the site are other ones.
 *                           - 'paused': the key is from another address, so this is a copy of the site, or it has moved.
 *     @type string $reason  What is wrong, as a text. Empty when nothing is.
 *     @type string $source  Where the key is: 'env', 'constant', 'database' or 'none'.
 *     @type string $account The name of the account in the service.
 *     @type int    $checked When WordPress checked it the last time.
 * }
 */
function wp_get_connector_state( string $id, ?int $user = null ): array {
	if ( null !== $user ) {
		return _wp_run_with_connector_owner( $user, static fn() => wp_get_connector_state( $id ) );
	}
	$connector = wp_get_connector( $id );
	$stored    = _wp_get_connector_connection( $id );
	$key       = $connector ? _wp_get_connector_key( $id, $source ) : null;
	$name      = $connector['name'] ?? $id;

	$reason = '';
	if ( null === $key ) {
		$state = 'none';
	} elseif ( isset( $stored['home'] ) && _wp_get_connector_home() !== $stored['home'] ) {
		$state = 'paused';
		/* translators: 1: Name of a service, 2: address of a site. */
		$reason = sprintf( __( 'The connection to %1$s belongs to %2$s. It does nothing here, so that a copy of a site does not change anything there.' ), $name, $stored['home'] );
	} elseif ( false === $key ) {
		$state = 'unreadable';
		/* translators: %s: Name of a service. */
		$reason = sprintf( __( 'WordPress can not read the key for %s anymore, because the secret keys in wp-config.php are new. Connect again.' ), $name );
	} elseif ( 'database' !== $source && ( $stored['print'] ?? '' ) !== _wp_get_connector_print( $key ) ) {
		// The key in the environment or in a constant is another one now.
		$state = 'unchecked';
	} else {
		$state = $stored['state'] ?? 'unchecked';
		if ( 'changed' === $state ) {
			/* translators: %s: Name of a service. */
			$reason = sprintf( __( '%s works in another way now, so WordPress does not use it. Update the plugin for it.' ), $name );
		} elseif ( 'refused' === $state && 'oauth' === $connector['authentication']['method'] ) {
			/* translators: %s: Name of a service. */
			$reason = sprintf( __( 'The login at %s ended. Connect again.' ), $name );
		} elseif ( 'refused' === $state ) {
			$reason = _wp_get_connector_error( $id, 'refused' )->get_error_message();
		} elseif ( 'unchecked' === $state && ! empty( $stored['checked'] ) ) {
			$reason = _wp_get_connector_error( $id, 'failed' )->get_error_message();
		}
	}
	return array(
		'state'   => $state,
		'reason'  => $reason,
		'source'  => $source ?? 'none',
		'account' => (string) ( $stored['account'] ?? '' ),
		'checked' => (int) ( $stored['checked'] ?? 0 ),
	);
}

/**
 * Checks if the service of a connector answers.
 *
 * @since 7.3.0
 *
 * @param string   $id   The ID of the connector.
 * @param int|null $user Optional. The ID of a user for their own connection, or 0 for the one of the site, which is the default.
 * @return true|WP_Error Whether it does.
 */
function wp_check_connector( string $id, ?int $user = null ) {
	if ( null !== $user ) {
		return _wp_run_with_connector_owner( $user, static fn() => wp_check_connector( $id ) );
	}
	$connector = wp_get_connector( $id );
	$key       = empty( $connector['test'] ) ? null : _wp_get_connector_key( $id );
	$is_login  = 'oauth' === ( $connector['authentication']['method'] ?? '' );
	// A copy needs a login of its own: the service gives a new token each time, and the site would lose the one that it has.
	if ( ! is_string( $key ) || ( $is_login && 'paused' === wp_get_connector_state( $id )['state'] ) ) {
		return new WP_Error( 'connector_not_connected', __( 'There is no key to check.' ), array( 'status' => 409 ) );
	}
	if ( 'paused' === wp_get_connector_state( $id )['state'] ) {
		// Somebody says that this key is for this site, too.
		_wp_update_connector_connection(
			$id,
			array(
				'state' => 'unchecked',
				'home'  => _wp_get_connector_home(),
			)
		);
	}
	$tools   = isset( $connector['tools'] ) ? WP_Connector_Tools::check( $id ) : true;
	$account = is_wp_error( $tools ) ? $tools : _wp_call_connector( $id, $connector['test'], null );
	$changes = array(
		'state'   => 'connected',
		'checked' => time(),
		'home'    => _wp_get_connector_home(),
		'print'   => _wp_get_connector_print( $key ),
	);
	if ( ! is_wp_error( $account ) ) {
		if ( empty( $GLOBALS['wp_connector_owner'] ) ) {
			wp_remove_notice( "core/connector/$id" );
		}
		_wp_update_connector_connection( $id, $changes + array( 'account' => sanitize_text_field( is_string( $account ) ? $account : '' ) ) );
		return true;
	}
	if ( 'connector_changed' === $account->get_error_code() ) {
		_wp_update_connector_connection( $id, array( 'state' => 'changed' ) + $changes );
	} elseif ( _wp_is_connector_refusal( $account ) ) {
		_wp_update_connector_connection( $id, array( 'state' => 'refused' ) + $changes );
	} elseif ( 'connected' !== wp_get_connector_state( $id )['state'] ) {
		// A service that is down for a moment does not end a connection that worked.
		_wp_update_connector_connection( $id, array( 'state' => 'unchecked' ) + $changes );
	}
	return $account;
}

/**
 * Says if the answer to a test means that the key is wrong, and not that the service has a problem.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Error $error The error.
 * @return bool Whether it does.
 */
function _wp_is_connector_refusal( WP_Error $error ): bool {
	return in_array( $error->get_error_code(), array( 'connector_refused', 'connector_invalid', 'connector_not_found' ), true );
}

/**
 * Stores the key of a connector, or removes it.
 *
 * @since 7.3.0
 *
 * @param string $id  The ID of the connector.
 * @param string $key The key. Empty to disconnect.
 * @return true|WP_Error An error when the service does not accept the key, and then the old one stays. When the service does not
 *                       answer, the key is stored, and the state is 'unchecked'.
 */
function wp_connect_connector( string $id, #[SensitiveParameter] string $key ) {
	$connector = wp_get_connector( $id );
	if ( ! isset( $connector['provides'] ) || ( 'oauth' === $connector['authentication']['method'] && '' !== $key ) ) {
		return new WP_Error( 'connector_invalid', __( 'This connector has no key.' ), array( 'status' => 400 ) );
	}
	$key    = trim( $key );
	$before = _wp_get_connector_connection( $id );
	if ( empty( $connector['authentication']['is_file'] ) && preg_match( '/[\x00-\x20\x7F]/', $key ) ) {
		/* translators: %s: Name of a service. */
		return new WP_Error( 'connector_refused', sprintf( __( 'This is not a key of %s. A key has no spaces.' ), $connector['name'] ), array( 'status' => 400 ) );
	}
	if ( '' === $key ) {
		return wp_disconnect_connector( $id );
	}
	if ( ! _wp_start_connector_connection( $id, $key ) ) {
		return new WP_Error( 'connector_not_stored', __( 'WordPress could not store the key. Nothing changed.' ), array( 'status' => 500 ) );
	}
	$checked = wp_check_connector( $id );
	if ( is_wp_error( $checked ) && _wp_is_connector_refusal( $checked ) ) {
		_wp_store_connector_connection( $id, $before );
		_wp_forget_connector_answers( $id );
		/* translators: %s: Name of a service. */
		return new WP_Error( 'connector_refused', sprintf( __( '%s did not accept this key.' ), $connector['name'] ), array( 'status' => 400 ) );
	}
	return true;
}

/**
 * Ends the connection to a service.
 *
 * @since 7.3.0
 *
 * @param string   $id   The ID of the connector.
 * @param int|null $user Optional. The ID of a user for their own connection, or 0 for the one of the site, which is the default.
 * @return true Always.
 */
function wp_disconnect_connector( string $id, ?int $user = null ): bool {
	if ( null !== $user ) {
		return _wp_run_with_connector_owner( $user, static fn() => wp_disconnect_connector( $id ) );
	}
	$connector = wp_get_connector( $id );
	// The login of another site stays: this one is a copy, and forgets only what it has.
	if ( 'oauth' === ( $connector['authentication']['method'] ?? '' ) && 'paused' !== wp_get_connector_state( $id )['state'] ) {
		WP_Connector_Login::revoke( $id );
	}
	_wp_reset_connector( $id );
	_wp_store_connector_connection( $id, array() );
	return true;
}

/**
 * Forgets everything about a service that only counts for the connection until now.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $id The ID of the connector.
 */
function _wp_reset_connector( string $id ): void {
	_wp_forget_connector_answers( $id );
	delete_transient( 'wp_connector_pause_' . _wp_get_connection_name( $id ) );
	delete_transient( 'wp_connector_server_' . _wp_get_connection_name( $id ) );
	if ( empty( $GLOBALS['wp_connector_owner'] ) ) {
		wp_remove_notice( "core/connector/$id" );
	}
}

/**
 * Stores a new key or login, in place of the one before.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $id  The ID of the connector.
 * @param string $key The key, or the login as JSON.
 * @return bool Whether it is stored.
 */
function _wp_start_connector_connection( string $id, #[SensitiveParameter] string $key ): bool {
	_wp_reset_connector( $id );
	return _wp_store_connector_connection(
		$id,
		array(
			'key'   => _wp_encrypt_secret( $key, 'connector_' . _wp_get_connection_name( $id ) ),
			'home'  => _wp_get_connector_home(),
			// Another key or login is another connection, also when the service does not say the name of the account.
			'since' => microtime( true ),
		)
	);
}

/**
 * Returns what is stored about a connection.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $id The ID of the connector.
 * @return array The data. Empty when there is none.
 */
function _wp_get_connector_connection( string $id ): array {
	$owner  = (int) ( $GLOBALS['wp_connector_owner'] ?? 0 );
	$stored = $owner ? get_user_option( "wp_connector_$id", $owner ) : get_option( "wp_connector_$id" );
	return is_array( $stored ) ? $stored : array();
}

/**
 * Changes what is stored about a connection. Everything else stays.
 *
 * When somebody has disconnected or connected again while this request waited for the service, nothing changes. Otherwise,
 * the old connection would come back.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string      $id      The ID of the connector.
 * @param array       $changes The changes.
 * @param string|null $key     Optional. The encrypted key that the changes are about. By default, the last one that this
 *                             request has seen.
 * @return bool Whether it was still the same connection.
 */
function _wp_update_connector_connection( string $id, array $changes, ?string $key = null ): bool {
	$key = $key ?? _wp_get_connector_connection( $id )['key'] ?? null;
	_wp_refresh_connector_connection( $id );
	$stored = _wp_get_connector_connection( $id );
	// Without a stored key, there has to be one in the environment or in a constant.
	if ( ( $stored['key'] ?? null ) !== $key || ( null === $key && ! _wp_get_connector_key( $id ) ) ) {
		return false;
	}
	_wp_store_connector_connection( $id, array_merge( $stored, $changes ) );
	return true;
}

/**
 * Reads a connection from the database again the next time, because another request can have changed it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $id The ID of the connector.
 */
function _wp_refresh_connector_connection( string $id ): void {
	$owner = (int) ( $GLOBALS['wp_connector_owner'] ?? 0 );
	$owner ? wp_cache_delete( $owner, 'user_meta' ) : wp_cache_delete( "wp_connector_$id", 'options' );
}

/**
 * Stores everything about a connection: for the site in an option, and for a person in their user options.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $id   The ID of the connector.
 * @param array  $data The data. Empty to delete it.
 * @return bool Whether something changed.
 */
function _wp_store_connector_connection( string $id, array $data ): bool {
	$owner = (int) ( $GLOBALS['wp_connector_owner'] ?? 0 );
	$name  = "wp_connector_$id";
	if ( $owner ) {
		return (bool) ( $data ? update_user_option( $owner, $name, $data ) : delete_user_option( $owner, $name ) );
	}
	return $data ? update_option( $name, $data, false ) : delete_option( $name );
}

/**
 * Returns the key of a connector.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string      $id     The ID of the connector.
 * @param string|null $source Set to where it is, see wp_get_connector_state().
 * @return string|false|null The key, false if it can not be read, or null if there is none.
 */
function _wp_get_connector_key( string $id, ?string &$source = null ) {
	$auth = wp_get_connector( $id )['authentication'] ?? array();
	// The key on the server is the one of the site.
	if ( ! empty( $GLOBALS['wp_connector_owner'] ) ) {
		$auth = array();
	}
	$env = isset( $auth['env_var_name'] ) ? getenv( $auth['env_var_name'] ) : false;
	if ( is_string( $env ) && '' !== $env ) {
		$source = 'env';
		return $env;
	}
	$constant = isset( $auth['constant_name'] ) && defined( $auth['constant_name'] ) ? constant( $auth['constant_name'] ) : '';
	if ( is_string( $constant ) && '' !== $constant ) {
		$source = 'constant';
		return $constant;
	}
	$key    = _wp_get_connector_connection( $id )['key'] ?? null;
	$source = null === $key ? 'none' : 'database';
	return null === $key ? null : _wp_decrypt_secret( $key, 'connector_' . _wp_get_connection_name( $id ) );
}

/**
 * Returns what the header of a request needs: the key, or a token that the service gave for it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $id     The ID of the connector.
 * @param bool   $is_new Optional. Whether the stored token does not work. Default false.
 * @return string|WP_Error The key or token.
 */
function _wp_get_connector_token( string $id, bool $is_new = false ) {
	$key = _wp_get_connector_key( $id );
	if ( ! is_string( $key ) ) {
		return new WP_Error( 'connector_not_connected', __( 'There is no key for this service.' ), array( 'status' => 409 ) );
	}
	if ( 'oauth' === wp_get_connector( $id )['authentication']['method'] ) {
		return WP_Connector_Login::get_token( $id, $is_new );
	}
	$callback = wp_get_connector( $id )['authentication']['token'] ?? null;
	if ( null === $callback ) {
		return $key;
	}
	$name   = _wp_get_connector_cache_key( $id, 'token', array( _wp_get_connector_print( $key ) ) );
	$stored = $is_new ? false : get_transient( $name );
	$token  = is_string( $stored ) ? _wp_decrypt_secret( $stored, $name ) : false;
	if ( is_string( $token ) ) {
		return $token;
	}
	$answer = call_user_func( $callback, $key, $id );
	if ( is_wp_error( $answer ) ) {
		return $answer;
	}
	// It ends a bit earlier, so that it still works when it arrives.
	$seconds = (int) ( $answer['expires_in'] ?? 0 ) - MINUTE_IN_SECONDS;
	if ( $seconds > 0 ) {
		set_transient( $name, _wp_encrypt_secret( $answer['token'], $name ), $seconds );
	}
	return $answer['token'];
}

/**
 * Returns a text that is another one when the key is. Nobody can read the key from it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $key The key.
 * @return string The text.
 */
function _wp_get_connector_print( #[SensitiveParameter] string $key ): string {
	return substr( wp_hash( $key, 'auth' ), 0, 16 );
}

/**
 * Returns the address that a connection belongs to.
 *
 * @since 7.3.0
 * @access private
 *
 * @return string The address of the site, without http or https, because changing that is no move. It is not from
 *                home_url(), because plugins for languages change that.
 */
function _wp_get_connector_home(): string {
	return untrailingslashit( (string) preg_replace( '#^https?://#', '', (string) get_option( 'home' ) ) );
}

/**
 * Returns the name of the transient for an answer.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $id      The ID of the connector.
 * @param string $ability The name of the ability.
 * @param array  $input   The input.
 * @return string The name.
 */
function _wp_get_connector_cache_key( string $id, string $ability, array $input ): string {
	return 'wp_connector_' . md5( wp_json_encode( array( _wp_get_connection_name( $id ), get_transient( 'wp_connector_answers_' . _wp_get_connection_name( $id ) ), $ability, $input ) ) );
}

/**
 * Forgets the answers of a service, because it has another key, or because something changed there.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $id The ID of the connector.
 */
function _wp_forget_connector_answers( string $id ): void {
	// The names of the old ones do not come back, and they end after a day.
	set_transient( 'wp_connector_answers_' . _wp_get_connection_name( $id ), wp_generate_uuid4() );
}

/**
 * Tells the administrators that a connection stopped working.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $id    The ID of the connector.
 * @param array  $state The state, see wp_get_connector_state().
 */
function _wp_report_connector_problem( string $id, array $state ): void {
	// A copy of a site is not a problem of anyone. The connection of a person is not one of the administrators.
	if ( 'paused' === $state['state'] || ! empty( $GLOBALS['wp_connector_owner'] ) ) {
		return;
	}
	wp_create_notice(
		'error',
		/* translators: %s: Name of a service. */
		sprintf( __( 'The connection to %s does not work anymore' ), wp_get_connector( $id )['name'] ),
		array(
			'id'      => "core/connector/$id",
			'details' => $state['reason'],
			'actions' => array(
				array(
					'label' => __( 'Open Connectors' ),
					'url'   => admin_url( 'options-connectors.php' ),
				),
			),
		)
	);
}

/*
 * Secrets.
 */

/**
 * Encrypts a secret for the database.
 *
 * The key for that is made from the secret keys in wp-config.php. So a copy of the database alone, such as a backup, does not
 * have the secret. It is no protection from plugins, because all code of the site can read it. When wp-config.php has no secret
 * keys, WordPress keeps its own ones in the database, and then this only hides the secret.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $secret The secret.
 * @param string $name   What it is for. Only the same name reads it again.
 * @return string The encrypted secret.
 */
function _wp_encrypt_secret( #[SensitiveParameter] string $secret, string $name ): string {
	$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
	return 'v1:' . base64_encode( $nonce . sodium_crypto_secretbox( $secret, $nonce, _wp_get_key_for_secrets( $name ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The database only stores texts.
}

/**
 * Reads a secret from the database.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $encrypted What _wp_encrypt_secret() returned.
 * @param string $name      What it is for.
 * @return string|false The secret, or false when the secret keys in wp-config.php are other ones now.
 */
function _wp_decrypt_secret( string $encrypted, string $name ) {
	$data = str_starts_with( $encrypted, 'v1:' ) ? base64_decode( substr( $encrypted, 3 ), true ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- See above.
	if ( ! is_string( $data ) || strlen( $data ) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
		return false;
	}
	return sodium_crypto_secretbox_open(
		substr( $data, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
		substr( $data, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
		_wp_get_key_for_secrets( $name )
	);
}

/**
 * Returns the key that encrypts a secret.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $name What the secret is for.
 * @return string The key.
 */
function _wp_get_key_for_secrets( string $name ): string {
	return hash_hmac( 'sha256', "secret:$name", wp_salt( 'secure_auth' ), true );
}

// The class only loads when one of these runs, or for a login.
add_action( 'delete_user', array( 'WP_Connector_Login', 'end_logins_of_user' ) );
// Also runs for each site when a network deletes a user.
add_action( 'remove_user_from_blog', array( 'WP_Connector_Login', 'end_logins_of_user' ) );
add_action( 'rest_api_init', array( 'WP_Connector_Login', 'register_route' ) );
