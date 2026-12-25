<?php
/**
 * Runs: work that can take longer than a request.
 *
 * A run has a state, and a log of numbered events. No request owns it: each one only moves it forward for a while,
 * or reads what is new since the last number that it knows. So nothing is lost when a tab closes, when a connection
 * breaks, or when the host stops PHP.
 *
 * @package WordPress
 * @subpackage Runs
 * @since 7.3.0
 */

/**
 * Registers a kind of work. Call this on `init`.
 *
 * Example:
 *
 *     wp_register_run_type(
 *         'my-plugin/import',
 *         array(
 *             'label'               => __( 'Import', 'my-plugin' ),
 *             'permission_callback' => static fn() => current_user_can( 'import' ),
 *             'callback'            => static function ( WP_Run $run ) {
 *                 $items = $run->step( 'list', 'my_plugin_get_items', array( 'repeat' => true ) );
 *                 foreach ( $items as $i => $item ) {
 *                     $run->step( "item-$i", static fn() => my_plugin_import_item( $item ) );
 *                     $run->append( 'progress', array( 'done' => $i + 1, 'total' => count( $items ) ) );
 *                 }
 *                 return array( 'imported' => count( $items ) );
 *             },
 *         )
 *     );
 *
 * @since 7.3.0
 *
 * @see WP_Run For what the callback can do.
 *
 * @param string               $name Name with a prefix, such as `my-plugin/import`.
 * @param array<string, mixed> $args {
 *     Arguments.
 *
 *     @type string   $label               What people read.
 *     @type callable $callback            Does the work. Gets the WP_Run. It is called from its start again until it
 *                                         returns the result, or a WP_Error.
 *     @type callable $permission_callback Whether the current user may do this. Gets the input. Checked at the start,
 *                                         and each time before the work goes on.
 *     @type callable $cancel_callback     Optional. Stops what goes on elsewhere, when somebody cancels the run. Gets the
 *                                         WP_Run. It can be called after the work has ended there.
 *                                         It has no limits of the app that started the run, because it also has to work
 *                                         after the app was disconnected. So it may only stop the job, and must not trust
 *                                         the input of the run.
 *     @type bool     $show_in_rest        Whether the REST API can start it. Default false.
 * }
 * @return bool Whether the type was registered.
 */
function wp_register_run_type( string $name, array $args ): bool {
	return WP_Run_Types_Registry::get_instance()->register( $name, $args );
}

/**
 * Unregisters a kind of work.
 *
 * @since 7.3.0
 *
 * @param string $name Name of the type.
 * @return bool Whether it was registered.
 */
function wp_unregister_run_type( string $name ): bool {
	return WP_Run_Types_Registry::get_instance()->unregister( $name );
}

/**
 * Registers a limit that a request can have, such as the scopes of an access token. Call this before `init` is over.
 *
 * What an app may do for a user is often less than what the user may do. A run goes on in other requests, which do not
 * have the token of the app. So WordPress stores the limit when a run starts, and applies it to everything that the
 * run does. When nothing with this name is registered anymore, or when it refuses, the run fails.
 *
 * Example:
 *
 *     wp_register_run_limit(
 *         'access-token',
 *         array(
 *             'get'   => static fn() => my_plugin_get_token_claims() ?? 'none',
 *             'apply' => static function ( array $claims, callable $work ) {
 *                 return my_plugin_is_connected( $claims )
 *                     ? my_plugin_run_with_claims( $claims, $work )
 *                     : new WP_Error( 'disconnected', __( 'The app is not connected anymore.', 'my-plugin' ) );
 *             },
 *         )
 *     );
 *
 * @since 7.3.0
 *
 * @param string                  $name Name of the limit. Runs are stored with it.
 * @param array<string, callable> $args {
 *     Arguments.
 *
 *     @type callable $get   Returns the limit of the current request as an array, or `'none'` if it has none. With
 *                           anything else, no run starts. It is stored as JSON, so it should have no secrets.
 *     @type callable $apply Gets the limit, what to do, and the WP_Run. Returns what this returns, or a WP_Error without
 *                           doing it. It is also called to check a run when its user changed, so it must be fast.
 * }
 * @return bool Whether the limit was registered.
 */
function wp_register_run_limit( string $name, array $args ): bool {
	if ( ! is_callable( $args['get'] ?? null ) || ! is_callable( $args['apply'] ?? null ) ) {
		_doing_it_wrong( __FUNCTION__, __( 'A limit needs the functions "get" and "apply".' ), '7.3.0' );
		return false;
	}

	WP_Run_Owner::register_limit( $name, $args['get'], $args['apply'] );
	return true;
}

/**
 * Registers the limits that WordPress has for apps and models.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_register_default_run_limits(): void {
	if ( function_exists( 'wp_run_as_ability_caller' ) ) {
		wp_register_run_limit(
			'ability-callers',
			array(
				'get'   => static function () {
					$callers = wp_get_ability_callers();
					return $callers ? $callers : WP_Run_Owner::NO_LIMIT;
				},
				'apply' => 'wp_run_as_ability_caller',
			)
		);
	}
}

/**
 * Starts work that can take longer than this request.
 *
 * This only stores the run. It starts with wp_work_on_run(), with the first browser that watches it, or at the end
 * of this request.
 *
 * @since 7.3.0
 *
 * @param string               $type  Name of the type.
 * @param mixed                $input Optional. What the work is about. Must be possible to store as JSON.
 * @param array<string, mixed> $args  {
 *     Optional.
 *
 *     @type string $key      The same key of the same user returns the first run, for 24 hours. For clients that send
 *                            a request again when they got no answer.
 *     @type array  $context  What the one who started it wants to know later. The rights of an app do not belong here,
 *                            see wp_register_run_limit().
 *     @type bool   $watched  Whether a browser opens the run right away and does the work. Default false.
 *     @type int    $keep_for Seconds to keep the run after its end. Default a week.
 * }
 * @return WP_Run|WP_Error The run.
 */
function wp_start_run( string $type, $input = null, array $args = array() ) {
	$registered = WP_Run_Types_Registry::get_instance()->get( $type );
	if ( ! $registered ) {
		/* translators: %s: Name of a run type. */
		return new WP_Error( 'run_unknown_type', sprintf( __( 'There is no run type "%s".' ), $type ), array( 'status' => 400 ) );
	}

	$allowed = call_user_func( $registered['permission_callback'], $input );
	if ( is_wp_error( $allowed ) ) {
		return $allowed;
	}
	if ( ! $allowed ) {
		return new WP_Error( 'run_forbidden', __( 'Sorry, you are not allowed to do that.' ), array( 'status' => rest_authorization_required_code() ) );
	}

	$origin = WP_Run_Owner::get_origin();
	if ( is_wp_error( $origin ) ) {
		return $origin;
	}

	$user_id  = get_current_user_id();
	$settings = array(
		'context' => $args['context'] ?? array(),
		'origin'  => $origin,
	);
	if ( isset( $args['keep_for'] ) ) {
		$settings['keep_for'] = (int) $args['keep_for'];
	}

	$row = array(
		'id'          => wp_generate_uuid4(),
		'type'        => $type,
		'state'       => 'queued',
		'state_since' => time(),
		'user_id'     => $user_id,
		'input'       => wp_json_encode( $input ),
		'context'     => wp_json_encode( $settings ),
		'created_gmt' => current_time( 'mysql', true ),
	);
	if ( false === $row['input'] || false === $row['context'] ) {
		return new WP_Error( 'run_invalid_input', __( 'The input can not be stored as JSON.' ), array( 'status' => 400 ) );
	}

	if ( ! WP_Run_Store::install() ) {
		return new WP_Error( 'run_no_tables', __( 'The site could not create its tables for long work.' ), array( 'status' => 500 ) );
	}

	if ( isset( $args['key'] ) ) {
		$row['run_key'] = md5( $user_id . '|' . $type . '|' . $args['key'] );
		$before         = WP_Run_Store::get_by_key( $row['run_key'] );
		if ( $before && strtotime( $before['created_gmt'] . ' UTC' ) < time() - DAY_IN_SECONDS ) {
			WP_Run_Store::release_key( $row['run_key'] );
			$before = null;
		}
		if ( $before ) {
			return new WP_Run( $before );
		}
	}

	if ( ! WP_Run_Store::insert( $row ) ) {
		// The same request can come twice at the same moment.
		$before = isset( $row['run_key'] ) ? WP_Run_Store::get_by_key( $row['run_key'] ) : null;
		return $before
			? new WP_Run( $before )
			: new WP_Error( 'run_not_stored', __( 'The work could not be started.' ), array( 'status' => 500 ) );
	}

	$run = new WP_Run( WP_Run_Store::get( $row['id'] ) );
	if ( ! empty( $args['watched'] ) ) {
		WP_Run_Store::want( $run->id, 10 );
	}
	WP_Run_Worker::expect_at_end();

	return $run;
}

/**
 * Returns a run of the current user.
 *
 * @since 7.3.0
 *
 * @param string $id ID of the run.
 * @return WP_Run|null The run. Null if there is none, or if it belongs to somebody else.
 */
function wp_get_run( string $id ): ?WP_Run {
	$row = wp_is_uuid( $id ) ? WP_Run_Store::get( $id ) : null;

	return $row && get_current_user_id() === (int) $row['user_id'] ? new WP_Run( $row ) : null;
}

/**
 * Works on a run in this request.
 *
 * It returns when the work is over, when it waits for an answer, or when the time is over. When somebody else works
 * on it already, it returns at once.
 *
 * @since 7.3.0
 *
 * @param WP_Run $run     The run.
 * @param float  $seconds Optional. How long at most. A step that has started can take longer. Default 20.
 * @return WP_Run The run, with its current state.
 */
function wp_work_on_run( WP_Run $run, float $seconds = 20 ): WP_Run {
	WP_Run_Worker::work( $run->id, $seconds );
	$run->refresh();

	if ( ! $run->is_over() ) {
		WP_Run_Worker::expect_at_end();
	}

	return $run;
}

/**
 * Ends the answer to the browser, while PHP goes on.
 *
 * @since 7.3.0
 * @access private
 *
 * @return bool Whether this PHP can do it.
 */
function _wp_finish_request(): bool {
	if ( function_exists( 'fastcgi_finish_request' ) ) {
		return fastcgi_finish_request();
	}
	if ( function_exists( 'litespeed_finish_request' ) ) {
		return litespeed_finish_request();
	}
	return false;
}

/**
 * Lets a visit look after runs that nobody works on, after its answer.
 *
 * This is for sites that can not send requests to themselves, because WP-Cron does not work there either.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_continue_runs_after_visit(): void {
	$due = wp_next_scheduled( WP_Run_Worker::CRON_HOOK );
	// Nothing is scheduled on a site without runs, and this only reads an option that is loaded already.
	if ( ! $due || $due > time() || wp_doing_cron() || wp_installing() || WP_Run_Worker::has_loopback() ) {
		return;
	}

	if ( ! _wp_finish_request() ) {
		return;
	}
	WP_Run_Worker::continue_runs();
}
// Not in default-filters.php: when WordPress stops early, `shutdown` comes before this file is loaded.
add_action( 'shutdown', '_wp_continue_runs_after_visit', 1000 );

/**
 * Deletes runs that are over for a while, and those that nobody answered for a month.
 *
 * @since 7.3.0
 * @access private
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 */
function _wp_delete_old_runs(): void {
	global $wpdb;

	if ( ! WP_Run_Store::is_installed() ) {
		return;
	}

	WP_Run_Store::delete(
		$wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM %i WHERE ( expires > 0 AND expires < %d ) OR ( state = 'waiting' AND state_since < %d ) LIMIT 1000",
				$wpdb->runs,
				time(),
				time() - MONTH_IN_SECONDS
			)
		)
	);
}

/**
 * Cancels and deletes the runs of a user.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int $user_id ID of the user.
 * @return int How many there were.
 */
function _wp_delete_runs_of_user( int $user_id ): int {
	$count = 0;
	while ( $rows = WP_Run_Store::find( $user_id ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Until there are none.
		foreach ( $rows as $row ) {
			( new WP_Run( $row ) )->cancel();
		}
		WP_Run_Store::delete( array_column( $rows, 'id' ) );
		$count += count( $rows );
	}
	return $count;
}

/**
 * Checks the runs of a user when their roles or their sessions change.
 *
 * @since 7.3.0
 * @access private
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 *
 * @param int|string[] $meta_id  ID of the row, or IDs of deleted rows.
 * @param int          $user_id  ID of the user.
 * @param string       $meta_key Key of the changed value.
 */
function _wp_check_runs_of_user( $meta_id, $user_id, $meta_key ): void {
	global $wpdb;

	// Without a run that is not over, nothing is scheduled. That needs no query.
	if ( in_array( $meta_key, array( 'session_tokens', '_application_passwords', $wpdb->get_blog_prefix() . 'capabilities' ), true ) && wp_next_scheduled( WP_Run_Worker::CRON_HOOK ) ) {
		WP_Run_Worker::check_runs_of( (int) $user_id );
	}
}

/**
 * Adds the runs of a person to the export of their data.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array<string, array<string, mixed>> $exporters The exporters.
 * @return array<string, array<string, mixed>> The exporters.
 */
function _wp_register_runs_exporter( array $exporters ): array {
	$exporters['wordpress-runs'] = array(
		'exporter_friendly_name' => __( 'Long Work and Conversations' ),
		'callback'               => '_wp_export_runs',
	);
	return $exporters;
}

/**
 * Adds the runs of a person to what gets erased.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array<string, array<string, mixed>> $erasers The erasers.
 * @return array<string, array<string, mixed>> The erasers.
 */
function _wp_register_runs_eraser( array $erasers ): array {
	$erasers['wordpress-runs'] = array(
		'eraser_friendly_name' => __( 'Long Work and Conversations' ),
		'callback'             => '_wp_erase_runs',
	);
	return $erasers;
}

/**
 * Exports the runs of a person.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $email The email address.
 * @param int    $page  Number of the page.
 * @return array{ data: array<int, array<string, mixed>>, done: bool } The data.
 */
function _wp_export_runs( string $email, int $page = 1 ): array {
	$user = get_user_by( 'email', $email );
	$rows = $user ? WP_Run_Store::find( $user->ID, array(), 10, 10 * ( $page - 1 ) ) : array();
	$data = array();

	foreach ( $rows as $row ) {
		$run  = new WP_Run( $row );
		$type = WP_Run_Types_Registry::get_instance()->get( $run->type );
		$log  = '';
		$last = 0;
		while ( $events = $run->get_events( $last ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Until there are none.
			foreach ( $events as $event ) {
				$log .= $event['type'] . ': ' . wp_json_encode( $event['data'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
				$last = $event['seq'];
			}
		}

		$data[] = array(
			'group_id'          => 'runs',
			'group_label'       => __( 'Long Work and Conversations' ),
			'group_description' => __( 'What you asked the site to do, and how it went.' ),
			'item_id'           => 'run-' . $run->id,
			'data'              => array(
				array(
					'name'  => __( 'Type' ),
					'value' => $type['label'] ?? $run->type,
				),
				array(
					'name'  => __( 'Date' ),
					'value' => $run->created,
				),
				array(
					'name'  => __( 'Request' ),
					'value' => (string) $row['input'],
				),
				array(
					'name'  => __( 'Result' ),
					'value' => (string) $row['result'],
				),
				array(
					'name'  => __( 'Log' ),
					'value' => $log,
				),
			),
		);
	}

	return array(
		'data' => $data,
		'done' => count( $rows ) < 10,
	);
}

/**
 * Deletes the runs of a person.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $email The email address.
 * @return array{ items_removed: int, items_retained: bool, messages: string[], done: bool } What happened.
 */
function _wp_erase_runs( string $email ): array {
	$user = get_user_by( 'email', $email );

	return array(
		'items_removed'  => $user ? _wp_delete_runs_of_user( $user->ID ) : 0,
		'items_retained' => false,
		'messages'       => array(),
		'done'           => true,
	);
}
