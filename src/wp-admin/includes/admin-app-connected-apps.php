<?php
/**
 * Admin app: the apps that use this site, for the screen Connections, and their row in the profile.
 *
 * Everyone sees the apps that they have connected with their own account. Administrators also see those of all others, and
 * turn the feature on and off. The connections are in `wp-includes/class-wp-connected-apps.php`, and the components are in
 * `gutenberg/routes/admin-screen/connections/`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/** How many connections the screen shows. */
const WP_ADMIN_APP_MAX_CONNECTIONS = 500;

/**
 * Registers what the screen can change.
 */
function wp_admin_app_register_connected_apps_functions() {
	wp_register_admin_app_function(
		'connected-apps/end',
		array(
			'callback'            => 'wp_admin_app_end_connections',
			// The function only ends connections that the user can see.
			'permission_callback' => static fn() => current_user_can( 'read' ),
		)
	);
	wp_register_admin_app_function(
		'connected-apps/stop',
		array(
			'callback'            => static function () {
				update_option( 'connected_apps_enabled', 0 );
			},
			'permission_callback' => static fn() => current_user_can( 'manage_options' ),
		)
	);
	// These check themselves whose connection and whose change it is.
	wp_register_admin_app_function(
		'connected-apps/changes',
		array(
			'callback'            => 'wp_admin_app_get_changes_of_connection',
			'permission_callback' => static fn() => current_user_can( 'read' ),
			'is_readonly'         => true,
		)
	);
	wp_register_admin_app_function(
		'connected-apps/undo',
		array(
			'callback'            => 'wp_admin_app_undo_change_of_app',
			'permission_callback' => static fn() => current_user_can( 'read' ),
		)
	);
}
add_action( 'admin_init', 'wp_admin_app_register_connected_apps_functions' );

/**
 * Returns the apps that the current user can see. Administrators see those of everyone.
 *
 * @return array The apps. See `Apps` in `gutenberg/routes/admin-screen/connections/types.ts`.
 */
function wp_admin_app_get_apps_of_connections() {
	$can_manage = current_user_can( 'manage_options' );
	$found      = WP_Connected_Apps::get_connections(
		array(
			'user_id' => $can_manage ? 0 : get_current_user_id(),
			'number'  => WP_ADMIN_APP_MAX_CONNECTIONS,
		)
	);
	cache_users( wp_list_pluck( $found, 'user_id' ) );
	$last     = $found ? WP_Change_Log::get_last_of_apps( $can_manage ? 0 : get_current_user_id() ) : array();
	$post_ids = array();
	foreach ( $last as $change ) {
		if ( 'post' === $change['kind'] ) {
			$post_ids[] = (int) $change['item']['id'];
		}
	}
	_prime_post_caches( $post_ids, false, true );
	$questions = $found ? wp_admin_app_get_questions_of_apps() : array();

	$is_on       = wp_can_apps_connect();
	$guide       = $is_on ? wp_admin_app_get_connect_app_guide() : null;
	$logos       = array_column( $guide['apps'] ?? array(), 'logo', 'host' );
	$connections = array();
	$profiles    = array();
	foreach ( $found as $connection ) {
		$user = get_userdata( $connection['user_id'] );
		if ( ! $user ) {
			continue;
		}
		$resource = wp_get_protected_resource_for_url( $connection['resource'] );
		$change   = $last[ "{$user->ID}:{$connection['client']}" ] ?? null;
		// The same app can have been connected before. What it did then does not belong to this connection.
		$change  = $change && $change['date'] >= $connection['created'] ? $change : null;
		$profile = null;
		if ( $can_manage ) {
			// Many apps have the same rights, and the list of them is long.
			$rights  = array( array_values( $user->roles ), $connection['scopes'], array_filter( $user->caps ), is_super_admin( $user->ID ) );
			$profile = md5( (string) wp_json_encode( $rights ) );
			if ( ! isset( $profiles[ $profile ] ) ) {
				$profiles[ $profile ] = wp_admin_app_get_rights_of_connection( $user, $connection['scopes'] );
			}
		}
		$access        = wp_get_app_access_summary(
			$user,
			array(
				'type' => 'app',
				'id'   => $connection['client'],
				'name' => $connection['name'],
			),
			$connection['scopes']
		);
		$connections[] = array(
			'id'          => $connection['id'],
			'client'      => $connection['client'],
			'name'        => $connection['name'],
			// Only of a host that WordPress has checked. Anybody can give an app a known name.
			'logo'        => '' === $connection['host'] ? '' : ( $logos[ $connection['host'] ] ?? '' ),
			'origin'      => wp_admin_app_get_origin_of_connection( $connection ),
			'person'      => wp_admin_app_get_person_of_connection( $user ),
			'isMine'      => get_current_user_id() === $user->ID,
			'roles'       => _wp_get_roles_for_ability_limits( $user ),
			'profile'     => $profile,
			'level'       => $access['level'],
			'allowed'     => $access['can'],
			'asks'        => $access['asks'],
			'limits'      => $access['reasons'],
			/* A feature can be missing only while connected apps are off. */
			'uses'        => $resource ? $resource['title'] : ( wp_can_apps_connect() ? __( 'Not available anymore' ) : __( 'Not available now' ) ),
			'used'        => $connection['used'],
			'usedText'    => wp_admin_app_get_time_ago( $connection['used'] ),
			'createdText' => wp_date( get_option( 'date_format' ), $connection['created'] ),
			'endsText'    => wp_date( get_option( 'date_format' ), min( $connection['ends'], $connection['expires'] ) ),
			'last'        => $change ? array(
				'text' => wp_admin_app_describe_last_change( $change, get_current_user_id() === $user->ID ),
				'time' => wp_admin_app_get_time_ago( $change['date'] ),
			) : null,
			'questions'   => $questions[ $connection['id'] ] ?? array(),
		);
	}

	return array(
		'isOn'        => $is_on,
		'isSupported' => wp_is_oauth_server_supported(),
		// Some apps look for the login at an address that only exists with another structure.
		'permalinks'  => $can_manage && $is_on && ! get_option( 'permalink_structure' ) ? admin_url( 'options-permalink.php' ) : '',
		'total'       => $can_manage ? WP_Connected_Apps::count_connections() : count( $connections ),
		'passwordUrl' => wp_is_application_passwords_available_for_user( get_current_user_id() ) ? admin_url( 'profile.php#application-passwords-section' ) : '',
		'connections' => $connections,
		'profiles'    => (object) $profiles,
		'guide'       => $guide,
	);
}

/**
 * Returns where an app is from, and whether that is certain.
 *
 * @access private
 *
 * @param array $connection The connection. See WP_Connected_Apps::get_connections().
 * @return string The text.
 */
function wp_admin_app_get_origin_of_connection( $connection ) {
	if ( '' !== $connection['host'] ) {
		return $connection['host'];
	}
	return '' !== $connection['return_to']
		/* translators: %s: A host, such as example.com. */
		? sprintf( __( '%s, name not checked' ), $connection['return_to'] )
		: __( 'App on a device, name not checked' );
}

/**
 * Returns the name and the picture of somebody who has connected something.
 *
 * @access private
 *
 * @param WP_User $user The user.
 * @return array The `name` and the `avatar`, which is empty when the site shows none.
 */
function wp_admin_app_get_person_of_connection( $user ) {
	return array(
		'name'   => $user->display_name,
		'avatar' => get_option( 'show_avatars' ) ? (string) get_avatar_url( $user, array( 'size' => 48 ) ) : '',
	);
}

/**
 * Says how long ago something was.
 *
 * @access private
 *
 * @param int $time The time. A connection knows its last use only up to an hour.
 * @return string The text.
 */
function wp_admin_app_get_time_ago( $time ) {
	/* translators: %s: Time since the app was active, such as "2 hours". */
	return time() - $time < HOUR_IN_SECONDS ? __( 'Within the last hour' ) : sprintf( __( '%s ago' ), human_time_diff( $time ) );
}

/**
 * Returns what an app can not do because of the person, and because of what was chosen when it was connected.
 *
 * @access private
 *
 * @param WP_User  $user   The person.
 * @param string[] $scopes What the app got.
 * @return array Two lists of abilities with their group, as `name:group`: all that it can not do (`cannot`), and what the
 *               person can not do either (`person`).
 */
function wp_admin_app_get_rights_of_connection( $user, $scopes ) {
	$of_person = wp_admin_app_get_impossible_abilities( _wp_get_user_with_scopes( $user, array( 'read', 'write', 'manage' ) ) );
	$of_app    = wp_admin_app_get_impossible_abilities( _wp_get_user_with_scopes( $user, $scopes ) );
	if ( ! in_array( 'write', $scopes, true ) ) {
		foreach ( wp_get_abilities() as $name => $ability ) {
			foreach ( _wp_get_ability_cases( $ability ) as $case ) {
				if ( array( 'read' ) !== $case['effects'] ) {
					$of_app[] = "$name:{$case['group']}";
				}
			}
		}
	}
	return array(
		'cannot' => array_values( array_unique( array_merge( $of_app, $of_person ) ) ),
		'person' => $of_person,
	);
}

/**
 * Returns the questions of apps that wait for the current user, by the ID of the connection.
 *
 * Only what a person has to decide in WordPress waits here, see WP_Ability_Approval. For everything else, the app asks.
 *
 * @access private
 *
 * @return array[] For each connection, a list of requests with their `id` and `questions`.
 */
function wp_admin_app_get_questions_of_apps() {
	$requests = array();
	foreach ( WP_Run_Store::find_requests( get_current_user_id(), 'waiting' ) as $run ) {
		$claims     = $run->get_origin()['limits']['access-token'] ?? null;
		$connection = is_array( $claims ) ? (int) ( $claims['connection'] ?? 0 ) : 0;
		$questions  = $connection ? $run->get_questions() : array();
		if ( $questions ) {
			$requests[ $connection ][] = array(
				'id'        => $run->id,
				'questions' => $questions,
			);
		}
	}
	return $requests;
}

/**
 * Says in a few words what an app has changed last.
 *
 * @access private
 *
 * @param array $change  The change. See WP_Change_Log::get_last_of_apps().
 * @param bool  $is_mine Whether the app has done it for the current user.
 * @return string The text.
 */
function wp_admin_app_describe_last_change( $change, $is_mine ) {
	$item = $change['item'];
	if ( ! $item ) {
		// The sentence can have the title of a post that is gone, or the subject of an email.
		return '' === $change['note'] || ! $is_mine ? __( 'Changed something' ) : $change['note'];
	}
	if ( $change['count'] > 1 ) {
		/* translators: %s: Number of posts, terms or settings. */
		return sprintf( _n( 'Changed %s item', 'Changed %s items', $change['count'] ), number_format_i18n( $change['count'] ) );
	}

	$title = (string) $item['title'];
	if ( 'post' === $change['kind'] ) {
		$post = get_post( (int) $item['id'] );
		if ( $post ) {
			$title = current_user_can( 'read_post', $post->ID ) ? $post->post_title : '';
		} elseif ( ! $is_mine ) {
			// Nobody can say anymore who could read it.
			$title = '';
		}
	}
	if ( '' === $title ) {
		$type = 'post' === $change['kind'] ? get_post_type_object( $item['type'] ) : null;
		/* translators: %s: Kind of something that was changed, such as "Page". */
		return $type ? sprintf( __( 'Changed: %s' ), $type->labels->singular_name ) : __( 'Changed something' );
	}
	$texts = array(
		/* translators: %s: Title of a post, or name of a setting. */
		'create' => __( 'Added “%s”' ),
		/* translators: %s: Title of a post, or name of a setting. */
		'update' => __( 'Changed “%s”' ),
		/* translators: %s: Title of a post, or name of a setting. */
		'trash'  => __( 'Moved “%s” to the trash' ),
		/* translators: %s: Title of a post, or name of a setting. */
		'delete' => __( 'Deleted “%s”' ),
	);
	return sprintf( $texts[ $item['action'] ] ?? $texts['update'], $title );
}

/**
 * Finds a connection that the current user can see.
 *
 * @access private
 *
 * @param mixed $id The ID.
 * @return array|null The connection. See WP_Connected_Apps::get_connections().
 */
function wp_admin_app_find_connection( $id ) {
	$found = is_numeric( $id ) ? WP_Connected_Apps::get_connection( (int) $id ) : null;
	return $found && ( get_current_user_id() === $found['user_id'] || current_user_can( 'manage_options' ) ) ? $found : null;
}

/**
 * Returns what an app has changed with one connection.
 *
 * @param mixed $id     ID of the connection.
 * @param mixed $offset Optional. How many to skip. Default 0.
 * @param mixed $number Optional. How many, up to 20. Default 20.
 * @return array|WP_Error The `changes`, and whether there are more (`hasMore`).
 */
function wp_admin_app_get_changes_of_connection( $id, $offset = 0, $number = 20 ) {
	$connection = wp_admin_app_find_connection( $id );
	if ( ! $connection ) {
		return new WP_Error( 'connection_not_found', __( 'This app is not connected anymore.' ), array( 'status' => 404 ) );
	}
	$number  = max( 1, min( 20, (int) $number ) );
	$found   = WP_Change_Log::get_changes_of_app( $connection['user_id'], $connection['client'], $number + 1, max( 0, (int) $offset ) );
	$is_mine = get_current_user_id() === $connection['user_id'];
	$changes = array();
	foreach ( $found as $change ) {
		$time = strtotime( $change['date'] );
		if ( $time < $connection['created'] ) {
			// From a connection before this one.
			break;
		}
		$items = array();
		foreach ( $change['items'] as $item ) {
			$is_here = ! isset( $item['site'] );
			$post    = $is_here && is_int( $item['id'] ) && post_type_exists( $item['type'] ) ? get_post( $item['id'] ) : null;
			$type    = get_post_type_object( $item['type'] );
			$tax     = get_taxonomy( $item['type'] );
			$items[] = array(
				// For others, only what they can read now. Of something that is gone, nobody can say anymore who could read it.
				'title'  => $is_mine || 'option' === $item['type'] || $tax ? $item['title'] : ( $post && current_user_can( 'read_post', $post->ID ) ? $post->post_title : '' ),
				'kind'   => $type ? $type->labels->singular_name : ( $tax ? $tax->labels->singular_name : ( 'option' === $item['type'] ? __( 'Setting' ) : __( 'Something else' ) ) ),
				'action' => $item['action'],
				'url'    => $post && 'trash' !== $post->post_status ? (string) get_edit_post_link( $post, 'raw' ) : '',
			);
		}
		$changes[] = array(
			'id'       => $change['id'],
			'day'      => wp_date( get_option( 'date_format' ), $time ),
			'time'     => wp_date( get_option( 'time_format' ), $time ),
			'items'    => $items,
			'more'     => max( 0, $change['count'] - count( $items ) ),
			'notes'    => $is_mine || ! $change['cannot_undo'] ? $change['cannot_undo'] : array( __( 'Something that only this person can see' ) ),
			'isUndone' => $change['is_undone'],
			// WordPress only lets the person take it back whom the app has worked for.
			'canUndo'  => $is_mine && $change['count'] > 0 && ! $change['is_undone'],
		);
	}
	return array(
		'changes' => array_slice( $changes, 0, $number ),
		'hasMore' => count( $changes ) > $number,
	);
}

/**
 * Takes back what an app has changed for the current user.
 *
 * @param mixed $id        ID of the change.
 * @param mixed $is_agreed Optional. Whether the person knows what visitors can see again after it. Default false.
 * @return array|WP_Error What did not go back (`others`, each with a `title` and a `reason`), and whether it `isDone`. Or only
 *                        the titles of what visitors could see again (`publishes`), when nothing has happened yet.
 */
function wp_admin_app_undo_change_of_app( $id, $is_agreed = false ) {
	// Only the own ones.
	$change = is_string( $id ) && '' !== $id ? ( wp_get_changes( $id )[0] ?? null ) : null;
	if ( ! $change || ! $change['count'] || $change['is_undone'] ) {
		return new WP_Error( 'change_no_undo', __( 'There is nothing to take back anymore.' ) );
	}
	$publishes = true === $is_agreed ? array() : WP_Change_Log::get_posts_to_publish( array( $change['id'] ) );
	if ( $publishes ) {
		return array( 'publishes' => array_values( wp_list_pluck( $publishes, 'post_title' ) ) );
	}
	$result = wp_undo_change( $change['id'] );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	return array(
		'publishes' => array(),
		'isDone'    => $result['is_done'],
		'others'    => array_map(
			static fn( $item ) => array(
				'title'  => $item['title'],
				'reason' => $item['reason'],
			),
			$result['others']
		),
	);
}

/**
 * Ends connections: own ones, or for administrators those of anyone on this site.
 *
 * @param mixed $ids The IDs.
 * @return true|WP_Error True, or an error when one of them is still there.
 */
function wp_admin_app_end_connections( $ids ) {
	$user_id  = current_user_can( 'manage_options' ) ? 0 : get_current_user_id();
	$is_ended = true;
	foreach ( array_filter( (array) $ids, 'is_int' ) as $id ) {
		// It is also gone when someone else was faster.
		$is_ended = ( WP_Connected_Apps::end( $id, $user_id ) || ! get_metadata_by_mid( 'user', $id ) ) && $is_ended;
	}
	// Such as when somebody is not an administrator anymore. The app still works then.
	return $is_ended ? true : new WP_Error( 'connection_not_ended', __( 'Reload the page to see which apps are still connected.' ), array( 'status' => 403 ) );
}

/**
 * Prints the row of the profile that leads to the screen.
 *
 * @param WP_User $user The user.
 */
function wp_admin_app_print_connected_apps_row( $user ) {
	if ( ! wp_is_oauth_server_enabled() ) {
		return;
	}
	$is_own = get_current_user_id() === $user->ID;
	if ( ! $is_own && ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$names = array_unique( wp_list_pluck( WP_Connected_Apps::get_connections( array( 'user_id' => $user->ID ) ), 'name' ) );
	?>
	<tr class="user-connected-apps-wrap" id="connected-apps">
		<th><?php esc_html_e( 'Connected apps' ); ?></th>
		<td>
			<p><?php echo $names ? esc_html( wp_sprintf( '%l', $names ) ) : esc_html__( 'No app uses this account.' ); ?></p>
			<p><a href="<?php echo esc_url( wp_get_connections_url() ); ?>"><?php esc_html_e( 'Manage connected apps' ); ?></a></p>
		</td>
	</tr>
	<?php
}
