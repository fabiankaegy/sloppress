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
 *                                         returns the result, or a WP_Error. This can be in the request of anybody, so
 *                                         it must not read `$_GET`, `$_POST`, cookies or anything else about it. In a
 *                                         network, it has to be back on its own site before it calls a method of the
 *                                         run, because each of them can end it. Many small steps are better than one
 *                                         long one: after somebody has stopped it, only the current step goes on.
 *     @type callable $permission_callback Whether the current user may do this. Gets the input. Checked at the start,
 *                                         and each time before the work goes on. The same goes for it: the request is
 *                                         not the one of the user.
 *     @type callable $cancel_callback     Optional. Stops what goes on elsewhere, when somebody cancels the run. Gets the
 *                                         WP_Run. It can be called after the work has ended there.
 *                                         It has no limits of the app that started the run, because it also has to work
 *                                         after the app was disconnected. So it may only stop the job, and must not trust
 *                                         the input of the run.
 *     @type bool     $show_in_rest        Whether the REST API can start it. Default false.
 *     @type bool     $is_request          Whether a person asked for it, and wants to come back to it. It has a page then, see
 *                                         wp_get_request_url(), and a short record stays when the rest is deleted.
 *                                         Default false.
 *     @type bool     $is_conversation     Whether a person can go on after the answer. Such a run only starts with
 *                                         wp_say_in_conversation(), and its callback uses
 *                                         wp_ai_client_answer_in_conversation(). Default false.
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
 * WordPress does this for its own access tokens. Such a run goes on as long as the connection of the app exists, also when
 * the token itself has expired, and ends when somebody disconnects the app.
 *
 * Example:
 *
 *     wp_register_run_limit(
 *         'my-plugin/token',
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
 * @param string                  $name Name of the limit, with the prefix of the plugin. Runs are stored with it.
 * @param array<string, callable> $args {
 *     Arguments.
 *
 *     @type callable $get   Returns the limit of the current request as an array, or `'none'` if it has none. With
 *                           anything else, no run starts. It is stored as JSON, so it should have no secrets.
 *     @type callable $is_same Optional. Compares two limits, and returns true when both are of the same app with the same
 *                           rights. Only then an app can see and change a run. By default, they have to be equal.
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

	if ( in_array( $name, WP_Run_Owner::RESERVED_LIMITS, true ) ) {
		// In its place, another one would take the limit of WordPress away, and an app could do everything that the user can.
		/* translators: %s: Name of a limit. */
		_doing_it_wrong( __FUNCTION__, sprintf( __( 'The limit "%s" belongs to WordPress. Use a name with the prefix of your plugin.' ), esc_html( $name ) ), '7.3.0' );
		return false;
	}

	WP_Run_Owner::register_limit( $name, $args['get'], $args['apply'], $args['is_same'] ?? null );
	return true;
}

/**
 * Registers the limits that WordPress has for apps and models.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_register_default_run_limits(): void {
	WP_Run_Owner::register_limit(
		'access-token',
		static fn() => wp_get_current_access_token() ?? WP_Run_Owner::NO_LIMIT,
		static fn( array $claims, callable $work, WP_Run $run ) => ( $claims['user_id'] ?? 0 ) === $run->user_id
			? wp_run_with_access_token( $claims, $work )
			: new WP_Error( 'access_token_ended', __( 'The app is not connected with this account anymore.' ) ),
		// Another token of the same connection is the same app, but only with the same rights.
		static function ( array $mine, array $other ): bool {
			foreach ( array( 'issuer', 'user_id', 'resource', 'connection', 'scopes' ) as $name ) {
				if ( empty( $mine[ $name ] ) || empty( $other[ $name ] ) ) {
					return false;
				}
			}
			if ( ! is_array( $mine['scopes'] ) || ! is_array( $other['scopes'] ) ) {
				return false;
			}
			// The database can give the number of a deleted connection to another app, so the client counts, too.
			$get_app = static function ( array $claims ): array {
				sort( $claims['scopes'] );
				return array( $claims['issuer'], $claims['user_id'], $claims['resource'], $claims['connection'], $claims['client'] ?? null, $claims['scopes'] );
			};
			return $get_app( $mine ) === $get_app( $other );
		}
	);

	if ( function_exists( 'wp_run_as_ability_caller' ) ) {
		WP_Run_Owner::register_limit(
			'ability-callers',
			static function () {
				$callers = wp_get_ability_callers();
				return $callers ? $callers : WP_Run_Owner::NO_LIMIT;
			},
			'wp_run_as_ability_caller'
		);
	}
}

/**
 * Ends the runs of an app when somebody disconnects it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array<string, mixed> $connection The connection.
 */
function _wp_check_runs_after_disconnect( array $connection ): void {
	_wp_check_runs_on_sites( (int) $connection['user_id'], false );
}

/**
 * Ends the runs of all apps when somebody turns apps off. Turning them on again does not bring these runs back.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_check_runs_after_apps_changed(): void {
	WP_Run_Worker::end_runs_of_ended_apps();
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
 *     @type string $title    What people read in a list of runs, such as their request.
 *     @type array  $context  What the one who started it wants to know later. The rights of an app do not belong here,
 *                            see wp_register_run_limit().
 *     @type int    $time_limit How many seconds it may work until a person decides if it goes on. For work that looks at it,
 *                            such as wp_ai_client_run_agent(). See wp_get_run_time_limit() for the default and the
 *                            highest value.
 *     @type bool   $watched  Whether a browser opens the run right away and does the work. Default false.
 *     @type int    $keep_for Seconds to keep the run after its end. Default a week.
 *     @type array  $conversation Private. ID of the conversation, or null for a new one, and the number of the turn.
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
		'title'      => $args['title'] ?? '',
		'context'    => $args['context'] ?? array(),
		'origin'     => $origin,
		// The site can have another default tomorrow.
		'time_limit' => wp_get_run_time_limit( isset( $args['time_limit'] ) ? (int) $args['time_limit'] : null, $type ),
		// What it does later belongs to the request that started it.
		'change'     => wp_get_change_id(),
	);
	if ( $registered['is_request'] ) {
		// The type can be gone when somebody comes back.
		$settings['is_request'] = true;
	}
	if ( isset( $args['keep_for'] ) ) {
		$settings['keep_for'] = (int) $args['keep_for'];
	}

	$id  = wp_generate_uuid4();
	$row = array(
		'id'          => $id,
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

	/**
	 * Filters how large the input of a run can be, in bytes of JSON.
	 *
	 * @since 7.3.0
	 *
	 * @param int    $size Highest size. Default 2 MB. Files belong into the media library, and only their ID in here.
	 * @param string $type Name of the run type.
	 */
	if ( strlen( $row['input'] ) > (int) apply_filters( 'wp_run_max_input_size', 2 * MB_IN_BYTES, $type ) ) {
		return new WP_Error( 'run_input_too_large', __( 'The input is too large.' ), array( 'status' => 413 ) );
	}

	if ( $registered['is_conversation'] ) {
		if ( ! isset( $args['conversation'] ) ) {
			// Everything that somebody says there needs the checks of that function.
			return new WP_Error( 'run_is_conversation', __( 'Use wp_say_in_conversation() for this.' ), array( 'status' => 400 ) );
		}
		$row['conversation'] = $args['conversation'][0] ?? $id;
		$row['turn']         = $args['conversation'][1];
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
			return _wp_get_run_by_key( $before );
		}
	}

	/**
	 * Filters how many runs of one person can be open at the same time, also those that wait for an answer.
	 *
	 * @since 7.3.0
	 *
	 * @param int $limit   Highest number. Default 20.
	 * @param int $user_id ID of the user.
	 */
	$limit = (int) apply_filters( 'wp_max_open_runs_of_user', 20, $user_id );
	if ( $user_id && WP_Run_Store::count_open_of( $user_id ) >= $limit ) {
		return new WP_Error( 'run_too_many', __( 'You have too many of these open. Wait until one is done, or cancel one.' ), array( 'status' => 429 ) );
	}

	if ( ! WP_Run_Store::insert( $row ) ) {
		// The same request can come twice at the same moment.
		$before = isset( $row['run_key'] ) ? WP_Run_Store::get_by_key( $row['run_key'] ) : null;
		return $before
			? _wp_get_run_by_key( $before )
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
 * Returns how long a run may work until a person decides if it goes on.
 *
 * Only a person who is logged in with a browser can choose more than the default, because the work can cost money. An app
 * gets the default at most, and so does code without such a person, such as WP-Cron.
 *
 * @since 7.3.0
 *
 * @param int|null $seconds What somebody has asked for. Null for the default.
 * @param string   $type    Name of the run type.
 * @return int Seconds, a minute at least. Not more than the site allows.
 */
function wp_get_run_time_limit( ?int $seconds, string $type ): int {
	/**
	 * Filters how long a run may work when nobody says it at its start, and how much an app can ask for.
	 *
	 * @since 7.3.0
	 *
	 * @param int    $seconds Seconds. Default an hour.
	 * @param string $type    Name of the run type.
	 */
	$default = (int) apply_filters( 'wp_default_run_time_limit', HOUR_IN_SECONDS, $type );
	if ( null === $seconds || ( $seconds > $default && ! WP_Run_Owner::is_person() ) ) {
		$seconds = $default;
	}

	/**
	 * Filters the highest time that a person can give a run at its start. A person can add the same time again later.
	 *
	 * @since 7.3.0
	 *
	 * @param int    $seconds Seconds. Default four hours.
	 * @param string $type    Name of the run type.
	 */
	$highest = (int) apply_filters( 'wp_max_run_time_limit', 4 * HOUR_IN_SECONDS, $type );

	return max( MINUTE_IN_SECONDS, min( $seconds, $highest ) );
}

/**
 * Returns a run that has the key of a new one already.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array<string, mixed> $row The run.
 * @return WP_Run|WP_Error The run. An error for an app that did not start it.
 */
function _wp_get_run_by_key( array $row ) {
	$run = new WP_Run( $row );

	return WP_Run_Owner::can_work( $run ) ? $run : new WP_Error( 'run_key_in_use', __( 'This key is in use already.' ), array( 'status' => 409 ) );
}

/**
 * Returns a run of the current user.
 *
 * @since 7.3.0
 *
 * @param string $id ID of the run.
 * @return WP_Run|null The run. Null if there is none, if it belongs to somebody else, or if this request is from an app
 *                     that did not start it. Also null when nobody is logged in: all visitors would be the same person.
 */
function wp_get_run( string $id ): ?WP_Run {
	$user_id = get_current_user_id();
	$row     = $user_id && wp_is_uuid( $id ) ? WP_Run_Store::get( $id ) : null;
	if ( ! $row || $user_id !== (int) $row['user_id'] ) {
		return null;
	}

	$run = new WP_Run( $row );
	return WP_Run_Owner::can_read( $run ) ? $run : null;
}

/**
 * Returns what became of a request: a run whose type has `is_request`.
 *
 * The person who made it sees all of it. Others only see what changed on the site, and only of what they can edit
 * themselves. Without anything of that, there is no request for them.
 *
 * @since 7.3.0
 *
 * @param string $id ID of the run.
 * @return array|null {
 *     The request, or null.
 *
 *     @type string     $id        The ID.
 *     @type bool       $is_mine   Whether the current user made it.
 *     @type string     $title     What somebody asked for. Empty for others.
 *     @type string     $person    Name of the person.
 *     @type string     $state     The state of the run.
 *     @type int        $created   When it started, as a timestamp.
 *     @type int        $ended     When it ended, or 0.
 *     @type array[]    $items     What it changed, as it is now: `action` ('create', 'update', 'trash' or 'delete'), `title`,
 *                                 `kind`, `status`, `url` to edit it, `view` for visitors, and `is_gone`.
 *     @type int        $hidden    How many more it changed that the user may not see.
 *     @type bool       $is_short  Whether only the short record is left.
 *     @type array|null $progress  What it does now. This and the rest is only for the person who made it.
 *     @type string     $text      The answer.
 *     @type string     $error     Why it did not work.
 *     @type string     $missing   What the model says about the rest, when its time was over.
 *     @type bool       $is_stopped Whether it only ended because its time was over.
 *     @type array[]    $questions What waits for the person, by name. See WP_Run::get_questions().
 *     @type array[]    $decisions What the person decided: `message`, `is_fact`, `is_yes`, `text`, `person` and `time`.
 *     @type array|null $undo      `can_undo`, `is_undone`, `cannot_undo` and `publishes`, or null.
 * }
 */
function wp_get_request( string $id ): ?array {
	return WP_Run_Record::get( $id );
}

/**
 * Returns the address of the page about a request. It stays the same for good.
 *
 * @since 7.3.0
 *
 * @param string $id ID of the run.
 * @return string URL.
 */
function wp_get_request_url( string $id ): string {
	return add_query_arg( 'id', $id, admin_url( 'admin.php?page=request' ) );
}

/**
 * Works on a run in this request, for some seconds. If somebody else does, it can wait for the result.
 *
 * An ability can start a run and return what this returns, no matter who calls it. For an app from outside, that is the
 * run as it is after this time. When the ability is a step of a run itself, such as for an agent, this returns the new
 * run at once, and the step does its work and gives the result. Waiting for a run there in another way fails, because
 * it could never start.
 *
 * @since 7.3.0
 *
 * @param WP_Run $run     The run.
 * @param float  $seconds Optional. Highest number of seconds to work. Default 20.
 * @param float  $wait    Optional. Highest number of seconds to wait while another request works, or while it is not its
 *                        turn. So who asks for the result, such as a model, does not have to ask again at once. The time
 *                        of the work counts. Default 0.
 * @return WP_Run The run, with its new state.
 */
function wp_work_on_run( WP_Run $run, float $seconds = 20, float $wait = 0 ): WP_Run {
	if ( $run->is_over() ) {
		return $run;
	}

	$start = microtime( true );
	// The run does not see the request, but the code after this needs it.
	WP_Run_Request::keep( static fn() => WP_Run_Worker::work( $run->id, $seconds ) );
	$run->refresh();

	while ( ! WP_Run_Worker::is_working() && in_array( $run->state, array( 'queued', 'running' ), true ) && microtime( true ) - $start < $wait ) {
		// Somebody has to do it, also when that one dies meanwhile.
		WP_Run_Worker::expect();
		sleep( 1 );
		WP_Run_Request::keep( static fn() => WP_Run_Worker::work( $run->id, max( 1, $start + $wait - microtime( true ) ) ) );
		$run->refresh();
	}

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
	if ( PHP_SESSION_ACTIVE === session_status() ) {
		// A plugin can have one. The next page of the same person would wait for it, as long as this request takes.
		session_write_close();
	}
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
 * It finds out sooner than WP-Cron when PHP died. On sites that can not send requests to themselves, WP-Cron does not
 * work either, so the visit does the work there.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_continue_runs_after_visit(): void {
	// Nothing is scheduled on a site without runs, and this only reads an option that is loaded already. Every visit
	// gets here, so this is not `WP_Run_Worker::CRON_HOOK`, which would load that class.
	$due = wp_next_scheduled( 'wp_continue_runs' );
	if ( ! $due || wp_doing_cron() || wp_installing() || ! _wp_finish_request() ) {
		return;
	}
	WP_Run_Worker::continue_after_visit( $due <= time() );
}
// Not in default-filters.php: when WordPress stops early, `shutdown` comes before this file is loaded.
add_action( 'shutdown', '_wp_continue_runs_after_visit', 1000 );

/**
 * Deletes runs that are over for a while, and those that nobody answered for a month. Of a request, a short record stays.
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

	// Usually, WP_Run_Worker::continue_runs() has done this minutes after it happened.
	if ( WP_Run_Store::wake_answered() ) {
		WP_Run_Worker::expect_at_end();
	}

	$rows = array_filter(
		array_map(
			array( 'WP_Run_Store', 'get' ),
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT id FROM %i WHERE ( expires > 0 AND expires < %d ) OR ( state = 'waiting' AND state_since < %d ) LIMIT 1000",
					$wpdb->runs,
					time(),
					time() - MONTH_IN_SECONDS
				)
			)
		)
	);
	$gone = array();
	foreach ( $rows as $row ) {
		$run = new WP_Run( $row );
		if ( null !== $run->conversation && $run->is_over() ) {
			WP_Conversation::tidy( $run );
		} elseif ( ! $run->is_request() ) {
			$gone[] = $run->id;
		} elseif ( $run->is_over() ) {
			WP_Run_Record::shorten( $run );
		} else {
			WP_Run_Worker::end_without_answer( $run );
		}
	}
	WP_Run_Store::delete( $gone );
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
	do {
		$rows = WP_Run_Store::find( $user_id );
		foreach ( $rows as $row ) {
			( new WP_Run( $row ) )->end_by_cancel();
		}
		$count += count( $rows );
		// When the database refuses it, trying again would never end.
	} while ( $rows && WP_Run_Store::delete( array_column( $rows, 'id' ) ) );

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
function _wp_check_runs_of_user( $meta_id, $user_id = 0, $meta_key = '' ): void {
	global $wpdb;

	if ( ! in_array( $meta_key, array( 'session_tokens', '_application_passwords', $wpdb->get_blog_prefix() . 'capabilities' ), true ) ) {
		return;
	}

	// Without any session, the user has logged out everywhere. That is for all sites of a network.
	_wp_check_runs_on_sites( (int) $user_id, 'session_tokens' === $meta_key && 'deleted_user_meta' === current_action() );
}

/**
 * Lets all runs of a user wait when the password is new. Somebody else could have started them.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string  $password The password.
 * @param int     $user_id  ID of the user.
 * @param WP_User $old_user The user from before.
 */
function _wp_check_runs_after_new_password( $password, $user_id = 0, $old_user = null ): void {
	// Also called when WordPress could not store a new user.
	if ( ! $user_id ) {
		return;
	}

	// WordPress also stores the same password again when there is a better way to hash it.
	if ( ! $old_user || ! wp_check_password( $password, $old_user->user_pass, $user_id ) ) {
		update_user_meta( $user_id, WP_Run_Owner::PASSWORD_META, microtime( true ) );
		_wp_check_runs_on_sites( (int) $user_id, true );
	}
}

/**
 * Does the same for a password from the profile.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int          $user_id  ID of the user.
 * @param WP_User|null $old_user Optional. The user from before. Some plugins do the action without it.
 */
function _wp_check_runs_after_profile_update( $user_id, $old_user = null ): void {
	$user = get_userdata( $user_id );
	if ( $user && isset( $old_user->user_pass ) && $user->user_pass !== $old_user->user_pass ) {
		update_user_meta( $user_id, WP_Run_Owner::PASSWORD_META, microtime( true ) );
		_wp_check_runs_on_sites( (int) $user_id, true );
	}
}

/**
 * Checks the runs of a user.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int  $user_id   ID of the user.
 * @param bool $all_sites Whether to look at all sites of the user in a network.
 */
function _wp_check_runs_on_sites( int $user_id, bool $all_sites ): void {
	if ( ! did_action( 'init' ) || doing_action( 'init' ) ) {
		// Somebody can log in before plugins have registered their types and limits.
		add_action( 'wp_loaded', static fn() => _wp_check_runs_on_sites( $user_id, $all_sites ) );
		return;
	}

	$check = static function ( bool $only_logged_out ) use ( $user_id ): void {
		// Without a run that is not over, nothing is scheduled. That needs no query.
		if ( wp_next_scheduled( WP_Run_Worker::CRON_HOOK ) ) {
			WP_Run_Worker::check_runs_of( $user_id, $only_logged_out );
		}
	};

	$check( false );
	if ( $all_sites && is_multisite() ) {
		foreach ( get_blogs_of_user( $user_id ) as $site ) {
			if ( get_current_blog_id() !== (int) $site->userblog_id ) {
				switch_to_blog( $site->userblog_id );
				$check( true );
				restore_current_blog();
			}
		}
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

	$conversations = $user && 1 === $page ? WP_Run_Store::count_conversations( $user->ID ) : null;
	if ( $conversations && $conversations['count'] ) {
		// An administrator can create and open this file, and nobody else may read what somebody has said to the assistant.
		$data[] = array(
			'group_id'          => 'conversations',
			'group_label'       => __( 'Conversations with the Assistant' ),
			'group_description' => __( 'Only you can read these, so their text is not in this file. Log in, and download all of them in the assistant.' ),
			'item_id'           => 'conversations',
			'data'              => array(
				array(
					'name'  => __( 'Number' ),
					'value' => number_format_i18n( $conversations['count'] ),
				),
				array(
					'name'  => __( 'From' ),
					'value' => $conversations['first'],
				),
				array(
					'name'  => __( 'To' ),
					'value' => $conversations['last'],
				),
			),
		);
	}

	foreach ( $rows as $row ) {
		$run = new WP_Run( $row );
		if ( null !== $run->conversation || null !== ( WP_Run_Store::get( $run->get_change_id() )['conversation'] ?? null ) ) {
			// Also what the assistant has started in one, because that has its words.
			continue;
		}
		$type = WP_Run_Types_Registry::get_instance()->get( $run->type );
		$log  = '';
		$last = 0;
		while ( $events = $run->get_events( $last ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Until there are none.
			foreach ( $events as $event ) {
				$log .= $event['type'] . ': ' . wp_json_encode( WP_Run::hide_private( $event )['data'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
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
					// Of a request, this is what stays for good.
					'name'  => __( 'Title' ),
					'value' => $run->title,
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

/**
 * Says something to an assistant, in a new conversation or in one that is there.
 *
 * While the last request still works, this is added to it, and the model gets it before its next step. Otherwise, it is a
 * new turn, which knows what was said and done before. Only a person who is logged in with a browser can do this, and
 * only in their own conversations. Not even an administrator can read them.
 *
 * @since 7.3.0
 *
 * @param string               $text What the person says.
 * @param array<string, mixed> $args {
 *     Optional.
 *
 *     @type string $conversation ID of the conversation. A new one without it.
 *     @type string $type         Name of a run type with `is_conversation`, for a new one. Default 'core/assistant'.
 *     @type array  $context      Where the person is: `screen`, and the `type` and `id` of what is open.
 *     @type string $key          The same key again does nothing twice.
 *     @type bool   $go_on        Whether the last turn should go on after it was stopped or failed. The text can be empty.
 *     @type int    $time_limit   See wp_start_run().
 *     @type bool   $watched      See wp_start_run().
 * }
 * @return array{ run: WP_Run, is_new: bool }|WP_Error The run that works on it, and whether it is a new one.
 */
function wp_say_in_conversation( string $text, array $args = array() ) {
	return WP_Conversation::say( $text, $args );
}

/**
 * Returns a conversation of the current user.
 *
 * @since 7.3.0
 *
 * @param string $id ID of the conversation.
 * @return array<string, mixed>|null The conversation with its newest turns, or null. See WP_REST_Conversations_Controller.
 */
function wp_get_conversation( string $id ): ?array {
	return WP_Conversation::get( $id );
}

/**
 * Whether an ability has read, changed or made something in a conversation of the current user, or it was open there.
 *
 * This says nothing about what the person may see now.
 *
 * @since 7.3.0
 *
 * @param string     $conversation ID of the conversation.
 * @param string     $type         A post type, a taxonomy, `user`, or `change` for a proposal.
 * @param string|int $id           ID of the object.
 */
function wp_conversation_has_seen( string $conversation, string $type, $id ): bool {
	return in_array( "$type:$id", WP_Conversation::get_seen( $conversation ) ?? array(), true );
}

/**
 * Returns everything for which wp_conversation_has_seen() is true.
 *
 * @since 7.3.0
 *
 * @param string $conversation ID of the conversation.
 * @return string[]|null Such as `page:149`. Null when the current user has no such conversation.
 */
function wp_get_seen_in_conversation( string $conversation ): ?array {
	return WP_Conversation::get_seen( $conversation );
}

/**
 * Loads the assistant of WordPress and the things in its text.
 *
 * Visitors never need them. So `wp-settings.php` does not load these files, and whoever uses a function in them calls this
 * first. The admin has them.
 *
 * @since 7.3.0
 */
function wp_load_assistant(): void {
	require_once ABSPATH . WPINC . '/assistant.php';
}

/**
 * Registers the assistant as a kind of conversation.
 *
 * This runs on each page of the site. So nothing here loads a file or asks the database, also not whether the site has an
 * AI: that happens when somebody asks something.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_register_assistant(): void {
	if ( WP_Run_Types_Registry::get_instance()->get( 'core/assistant' ) ) {
		// Some code runs `init` again, such as tests.
		return;
	}
	wp_register_run_type(
		'core/assistant',
		array(
			'label'               => __( 'Assistant' ),
			'show_in_rest'        => true,
			'is_conversation'     => true,
			'permission_callback' => static function (): bool {
				wp_load_assistant();
				return current_user_can( 'edit_posts' ) && wp_is_assistant_connected();
			},
			'callback'            => static function ( WP_Run $run ) {
				wp_load_assistant();
				return _wp_run_assistant( $run );
			},
			'cancel_callback'     => static function ( WP_Run $run ) {
				wp_load_assistant();
				return wp_ai_client_cancel_in_run( $run, 'agent', _wp_get_assistant_prompt( array() ) );
			},
		)
	);
}
