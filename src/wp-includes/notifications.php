<?php
/**
 * The notifications: what waits for the current user.
 *
 * Something is a notification when it broke or someone waits, when this user can finish it, and when it has
 * an end. It is gone once it is solved, no matter who did that. So nothing here is a log, and nothing is stored
 * that WordPress knows already: a comment that waits for approval is a notification until it is approved.
 *
 * @package WordPress
 */

/**
 * Registers a kind of notification.
 *
 * With the callbacks, WordPress asks for the notifications of this kind. Without them, they come from
 * wp_create_notice() with this `kind`.
 *
 *     wp_register_notification_kind(
 *         'my-plugin/order',
 *         array(
 *             'label'          => __( 'Order', 'my-plugin' ),
 *             'plural'         => __( 'Orders', 'my-plugin' ),
 *             'capability'     => 'edit_shop_orders',
 *             'count_callback' => 'my_plugin_count_new_orders',
 *             'items_callback' => 'my_plugin_get_new_orders',
 *         )
 *     );
 *
 * @global array[] $wp_notification_kinds The kinds, by name.
 *
 * @param string $name The name, with a prefix.
 * @param array  $args {
 *     The kind.
 *
 *     @type string   $label          What one is, such as "Comment".
 *     @type string   $plural         What several are, for the filter.
 *     @type string   $icon           The name of a registered icon. Default empty string.
 *     @type bool     $isBroken       Whether something does not work. These come first. Default false.
 *     @type string   $capability     The capability that someone needs to finish them. Default empty string, when the
 *                                    callbacks or the notices decide.
 *     @type callable $count_callback Returns the number. It runs on every screen of the admin, so it has to be fast.
 *                                    Gets the IDs that do not count, because the user looks at them later.
 *     @type callable $items_callback Returns the notifications, with the newest first. See wp_get_notifications() for
 *                                    what they have. Gets an array with `number`, `before` (a timestamp or null, inclusive),
 *                                    `exclude` and `include` (IDs, or null for all).
 * }
 */
function wp_register_notification_kind( $name, $args ) {
	global $wp_notification_kinds;

	$wp_notification_kinds[ $name ] = wp_parse_args(
		$args,
		array(
			'label'          => $name,
			'plural'         => $args['label'] ?? $name,
			'icon'           => '',
			'isBroken'       => false,
			'capability'     => '',
			'count_callback' => null,
			'items_callback' => null,
		)
	);
}

/**
 * Returns the kinds of notifications that the current user can finish.
 *
 * @global array[] $wp_notification_kinds The kinds, by name.
 *
 * @return array[] The kinds, by name. See wp_register_notification_kind().
 */
function wp_get_notification_kinds() {
	global $wp_notification_kinds;
	return array_filter( (array) $wp_notification_kinds, static fn( $kind ) => '' === $kind['capability'] || current_user_can( $kind['capability'] ) );
}

/**
 * Returns the notifications that the current user looks at later.
 *
 * @return int[] The time when each one comes back, by ID.
 */
function wp_get_postponed_notifications() {
	$times = get_user_option( 'notifications_later' );
	return array_filter( is_array( $times ) ? $times : array(), static fn( $time ) => $time > time() );
}

/**
 * Hides a notification from the current user until the next day at 9:00, or brings it back.
 *
 * @param string $id       The ID. An empty string brings all of them back.
 * @param bool   $is_later Optional. Whether to hide it. Default true.
 * @return int When it comes back. 0 for right away.
 */
function wp_postpone_notification( $id, $is_later = true ) {
	$times = '' === $id ? array() : wp_get_postponed_notifications();
	unset( $times[ $id ] );
	$time = 0;
	if ( $is_later && '' !== $id ) {
		$time         = ( new DateTimeImmutable( 'tomorrow 9:00', wp_timezone() ) )->getTimestamp();
		$times[ $id ] = $time;
	}
	// The oldest ones come back when there are too many.
	update_user_option( get_current_user_id(), 'notifications_later', array_slice( $times, -200, null, true ) );
	return $time;
}

/**
 * Returns how many notifications wait for the current user.
 *
 * @return int[] The numbers, by kind. Those without any are not in it.
 */
function wp_get_notification_counts() {
	$later  = array_keys( wp_get_postponed_notifications() );
	$counts = array();
	foreach ( wp_get_notification_kinds() as $name => $kind ) {
		if ( $kind['count_callback'] ) {
			$counts[ $name ] = max( 0, (int) call_user_func( $kind['count_callback'], _wp_get_notification_object_ids( $name, $later ) ) );
		}
	}
	foreach ( _wp_get_notices_of_kinds() as $id => $notice ) {
		$counts[ $notice['kind'] ] = ( $counts[ $notice['kind'] ] ?? 0 ) + ( in_array( $id, $later, true ) ? 0 : 1 );
	}
	return array_filter( $counts );
}

/**
 * Returns the number for the button that opens the notifications.
 *
 * @return array {
 *     @type int  $number   How many wait for the current user.
 *     @type bool $isBroken Whether something does not work.
 * }
 */
function wp_get_notification_summary() {
	$counts = wp_get_notification_counts();
	return array(
		'number'   => array_sum( $counts ),
		'isBroken' => (bool) array_intersect_key( array_filter( wp_get_notification_kinds(), static fn( $kind ) => $kind['isBroken'] ), $counts ),
	);
}

/**
 * Returns the notifications of the current user: what is broken, then what has no date, then the newest.
 *
 * @param array $args {
 *     Optional. Which ones.
 *
 *     @type string[] $kinds   Only these kinds. Default all.
 *     @type int      $number  How many. Default 20.
 *     @type int|null $before  Only those with a date, up to this time. For the next ones after a list.
 *     @type string[] $exclude Not these IDs. The ones of a list with the same time as its last one.
 *     @type string[] $include Only these IDs, also when the user looks at them later.
 * }
 * @return array[] {
 *     The notifications.
 *
 *     @type string      $id       The kind, a slash and what it is about, or the ID of the notice.
 *     @type string      $kind     The name of the kind.
 *     @type string      $title    What happened, as a sentence in plain text. Names of posts in it are short.
 *     @type string      $longTitle The same with the whole names. Default the title.
 *     @type string      $line     What helps to decide, in a few words. Default empty string.
 *     @type string      $text     All of it, as plain text. Default empty string.
 *     @type bool        $isQuote  Whether a person wrote the text. Default false.
 *     @type string      $person   The name of the person who waits. Default empty string.
 *     @type int|null    $date     When it happened, as a timestamp. Null when nobody knows.
 *     @type bool        $isBroken Whether something does not work.
 *     @type string[][]  $facts    Details, each with a label and a value. Default empty array.
 *     @type array[]     $actions  What the user can do, with the most important one first. See _wp_prepare_notification_action().
 * }
 */
function wp_get_notifications( $args = array() ) {
	$args  = wp_parse_args(
		$args,
		array(
			'kinds'   => array(),
			'number'  => 20,
			'before'  => null,
			'exclude' => array(),
			'include' => null,
		)
	);
	$items = array();
	if ( null === $args['include'] ) {
		$args['exclude'] = array_merge( $args['exclude'], array_keys( wp_get_postponed_notifications() ) );
	}

	$kinds = wp_get_notification_kinds();
	if ( $args['kinds'] ) {
		$kinds = array_intersect_key( $kinds, array_flip( $args['kinds'] ) );
	}
	foreach ( $kinds as $name => $kind ) {
		$include = null === $args['include'] ? null : _wp_get_notification_object_ids( $name, $args['include'] );
		$exclude = _wp_get_notification_object_ids( $name, $args['exclude'] );
		if ( ! $kind['items_callback'] || array() === $include ) {
			continue;
		}
		$own = call_user_func(
			$kind['items_callback'],
			array(
				'number'  => $args['number'],
				'before'  => $args['before'],
				'exclude' => $exclude,
				'include' => $include,
			)
		);
		foreach ( $own as $id => $item ) {
			// A callback of a plugin can return all that it has.
			if ( in_array( (string) $id, $exclude, true ) || ( null !== $include && ! in_array( (string) $id, $include, true ) ) ) {
				continue;
			}
			$items[ "$name/$id" ] = $item + array( 'kind' => $name );
		}
	}
	foreach ( array_intersect_key( _wp_get_notices_of_kinds(), $args['include'] ? array_flip( $args['include'] ) : _wp_get_notices_of_kinds() ) as $id => $notice ) {
		if ( isset( $kinds[ $notice['kind'] ] ) && ! in_array( $id, $args['exclude'], true ) && array() !== $args['include'] ) {
			$items[ $id ] = array(
				'kind'    => $notice['kind'],
				'title'   => $notice['content'],
				'line'    => $notice['line'] ?? '',
				'text'    => $notice['details'],
				'person'  => $notice['person'] ?? '',
				'date'    => $notice['date'],
				'actions' => $notice['actions'],
			);
		}
	}

	foreach ( $items as $id => $item ) {
		$items[ $id ] = array( 'id' => (string) $id ) + $item + array(
			'longTitle' => $item['title'],
			'line'      => '',
			'text'      => '',
			'isQuote'   => false,
			'person'    => '',
			'date'      => null,
			'isBroken'  => $kinds[ $item['kind'] ]['isBroken'],
			'facts'     => array(),
			'actions'   => array(),
		);
	}
	if ( null !== $args['before'] ) {
		// The others are at the start of the list.
		$items = array_filter( $items, static fn( $item ) => ! $item['isBroken'] && null !== $item['date'] && $item['date'] <= $args['before'] );
	}
	usort(
		$items,
		static function ( $a, $b ) {
			$order = array( $b['isBroken'], null === $b['date'], $b['date'] ) <=> array( $a['isBroken'], null === $a['date'], $a['date'] );
			return 0 === $order ? strnatcmp( $b['id'], $a['id'] ) : $order;
		}
	);
	return array_slice( $items, 0, $args['number'] );
}

/**
 * Returns the IDs of the objects of one kind.
 *
 * @access private
 *
 * @param string   $kind The name of the kind.
 * @param string[] $ids  IDs of notifications.
 * @return string[] What is after the name of the kind.
 */
function _wp_get_notification_object_ids( $kind, $ids ) {
	$own = array_filter( $ids, static fn( $id ) => str_starts_with( $id, "$kind/" ) );
	return array_values( array_map( static fn( $id ) => substr( $id, strlen( "$kind/" ) ), $own ) );
}

/**
 * Returns the notices that are notifications, because they have a kind that is registered.
 *
 * @access private
 *
 * @return array[] The notices, by ID. See wp_get_notices().
 */
function _wp_get_notices_of_kinds() {
	$kinds = wp_get_notification_kinds();
	return array_filter( wp_get_notices(), static fn( $notice ) => isset( $kinds[ $notice['kind'] ?? '' ] ) );
}

/**
 * Prepares what a user can do for the browser.
 *
 * An action has a `label`, and a `url` or `requests`. A request has a `path` of the REST API with `data`, or the `ajax`
 * action of WordPress with `data` and the name of its `nonce`. With `hasPages`, it runs with the next `page` until the
 * server says that it is `done`. Without a way back (`undo`, another request), it can have a `question`. `done` is what the
 * user reads after it. With `goesOn`, a request that does not work does not stop the ones after it, and `short` is a shorter label for phones and for the button below the question. With a `field`, the user writes a text first, which is sent with the first request.
 *
 * @access private
 *
 * @param array $action The action.
 * @return array The action, with nonces.
 */
function _wp_prepare_notification_action( $action ) {
	foreach ( $action['requests'] ?? array() as $index => $request ) {
		if ( isset( $request['nonce'] ) ) {
			// Each action of WordPress has its own name for it.
			$action['requests'][ $index ]['data'][ $request['nonceField'] ?? '_ajax_nonce' ] = wp_create_nonce( $request['nonce'] );
			unset( $action['requests'][ $index ]['nonce'], $action['requests'][ $index ]['nonceField'] );
		}
	}
	return $action;
}

/**
 * Registers the kinds that WordPress knows itself.
 */
function _wp_register_notification_kinds() {
	wp_register_notification_kind(
		'core/missed-schedule',
		array(
			'label'    => __( 'Missed date' ),
			'plural'   => __( 'Missed dates' ),
			'icon'     => 'core/scheduled',
			'isBroken' => true,
		)
	);
	wp_register_notification_kind(
		'core/failed-update',
		array(
			'label'    => __( 'Failed update' ),
			'plural'   => __( 'Failed updates' ),
			'icon'     => 'core-admin/update',
			'isBroken' => true,
		)
	);
	wp_register_notification_kind(
		'core/site-health',
		array(
			'label'          => __( 'Site Health' ),
			'icon'           => 'core/shield',
			'isBroken'       => true,
			'capability'     => 'view_site_health_checks',
			'count_callback' => static fn( $later ) => ! $later && _wp_count_critical_site_health_problems() ? 1 : 0,
			'items_callback' => '_wp_get_site_health_notifications',
		)
	);
	wp_register_notification_kind(
		'core/update',
		array(
			'label'          => __( 'Updates' ),
			'icon'           => 'core-admin/update',
			'count_callback' => static fn( $later ) => count( array_diff_key( array_filter( _wp_get_updates_by_hand() ), array_flip( $later ) ) ),
			'items_callback' => '_wp_get_update_notifications',
		)
	);
	wp_register_notification_kind(
		'core/comment',
		array(
			'label'          => __( 'Comment' ),
			'plural'         => __( 'Comments' ),
			'icon'           => 'core/comment',
			'capability'     => 'moderate_comments',
			'count_callback' => '_wp_count_comment_notifications',
			'items_callback' => '_wp_get_comment_notifications',
		)
	);
	wp_register_notification_kind(
		'core/review',
		array(
			'label'          => __( 'Review' ),
			'plural'         => __( 'Reviews' ),
			'icon'           => 'core-admin/page',
			'count_callback' => '_wp_count_review_notifications',
			'items_callback' => '_wp_get_review_notifications',
		)
	);
	wp_register_notification_kind(
		'core/request',
		array(
			'label'          => __( 'Request' ),
			'plural'         => __( 'Requests' ),
			'icon'           => 'core/comment',
			'count_callback' => '_wp_count_request_notifications',
			'items_callback' => '_wp_get_request_notifications',
		)
	);
	wp_register_notification_kind(
		'core/privacy-request',
		array(
			'label'          => __( 'Privacy request' ),
			'plural'         => __( 'Privacy requests' ),
			'icon'           => 'core-admin/lock',
			'count_callback' => '_wp_count_privacy_notifications',
			'items_callback' => '_wp_get_privacy_notifications',
		)
	);
}
add_action( 'init', '_wp_register_notification_kinds' );

/**
 * Counts the requests of the current user that wait for an answer.
 *
 * @access private
 *
 * @param string[] $later The IDs that do not count.
 * @return int The number.
 */
function _wp_count_request_notifications( $later ) {
	$waiting = WP_Run_Store::find_requests( get_current_user_id(), 'asking' );
	return count( array_filter( $waiting, static fn( $run ) => ! in_array( $run->id, $later, true ) ) );
}

/**
 * Returns the requests of the current user that wait for an answer.
 *
 * @access private
 *
 * @param array $args Which ones. See wp_register_notification_kind().
 * @return array[] The notifications, by ID.
 */
function _wp_get_request_notifications( $args ) {
	$items = array();
	foreach ( WP_Run_Store::find_requests( get_current_user_id(), 'asking' ) as $run ) {
		$is_wanted = ! in_array( $run->id, $args['exclude'], true )
			&& ( null === $args['include'] || in_array( $run->id, $args['include'], true ) )
			&& ( null === $args['before'] || $run->since <= $args['before'] );
		if ( ! $is_wanted ) {
			continue;
		}
		$question          = current( $run->get_questions() );
		$items[ $run->id ] = array(
			'title'   => '' === $run->title ? __( 'Request' ) : $run->title,
			'line'    => 'waiting' === $run->state ? __( 'Waits for you' ) : __( 'Goes on meanwhile' ),
			'text'    => $question ? $question['message'] : '',
			'date'    => $run->since,
			'actions' => array(
				array(
					'label' => __( 'Open request' ),
					'url'   => wp_get_request_url( $run->id ),
				),
			),
		);
	}
	uasort( $items, static fn( $a, $b ) => $b['date'] <=> $a['date'] );
	return array_slice( $items, 0, $args['number'], true );
}

/**
 * Returns the number of critical problems from the last check of Site Health.
 *
 * @access private
 *
 * @return int The number.
 */
function _wp_count_critical_site_health_problems() {
	if ( false === get_transient( 'health-check-site-status-result' ) ) {
		return 0;
	}
	if ( ! class_exists( 'WP_Site_Health' ) ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
	}
	return WP_Site_Health::get_site_status_counts()['critical'];
}

/**
 * Returns the notification about critical problems. Site Health only stores how many there are.
 *
 * @access private
 *
 * @param array $args Which ones. See wp_register_notification_kind().
 * @return array[] The notifications, by ID.
 */
function _wp_get_site_health_notifications( $args ) {
	$count = _wp_count_critical_site_health_problems();
	if ( ! $count || $args['exclude'] || null !== $args['before'] ) {
		return array();
	}
	$checked = WP_Site_Health::get_site_status_detail()['timestamp'];
	return array(
		'critical' => array(
			/* translators: %s: Number of problems. */
			'title'   => sprintf( _n( 'Site Health found %s critical problem', 'Site Health found %s critical problems', $count ), number_format_i18n( $count ) ),
			'text'    => __( 'Site Health says what is wrong, and how to solve it.' ),
			/* translators: %s: Date and time. */
			'line'    => $checked ? sprintf( __( 'Checked on %s' ), wp_date( __( 'F j, Y g:i a' ), $checked ) ) : '',
			'actions' => array(
				array(
					'label' => __( 'Look at it' ),
					'url'   => admin_url( 'site-health.php' ),
				),
			),
		),
	);
}

/**
 * Returns the plugins and themes with an update that someone has to install.
 *
 * @access private
 *
 * @return array[] The updates by type, `plugins` and `themes`. Only the ones that the user can install.
 */
function _wp_get_updates_by_hand() {
	$updates = array();
	foreach ( array( 'plugins', 'themes' ) as $type ) {
		$response = current_user_can( "update_$type" ) ? get_site_transient( "update_$type" )->response ?? array() : array();
		// Those that update themselves need nobody. When it does not work, there is another notification.
		$updates[ $type ] = array_diff_key( (array) $response, array_flip( (array) get_site_option( "auto_update_$type", array() ) ) );
	}
	return $updates;
}

/**
 * Returns one notification for all updates of plugins, and one for those of themes.
 *
 * @access private
 *
 * @param array $args Which ones. See wp_register_notification_kind().
 * @return array[] The notifications, by ID.
 */
function _wp_get_update_notifications( $args ) {
	if ( null !== $args['before'] ) {
		return array();
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/plugin.php';

	$items = array();
	foreach ( array_filter( _wp_get_updates_by_hand() ) as $type => $updates ) {
		if ( in_array( $type, $args['exclude'], true ) || ( null !== $args['include'] && ! in_array( $type, $args['include'], true ) ) ) {
			continue;
		}
		$installed = 'plugins' === $type ? get_plugins() : array();
		$requests  = array();
		$facts     = array();
		foreach ( $updates as $file => $update ) {
			$update = (array) $update;
			if ( 'plugins' === $type ) {
				$name    = $installed[ $file ]['Name'] ?? $file;
				$version = $installed[ $file ]['Version'] ?? '';
				$request = array(
					'ajax' => 'update-plugin',
					'data' => array(
						'plugin' => $file,
						'slug'   => $update['slug'] ?? dirname( $file ),
					),
				);
			} else {
				$theme   = wp_get_theme( $file );
				$name    = $theme->get( 'Name' );
				$version = $theme->get( 'Version' );
				$request = array(
					'ajax' => 'update-theme',
					'data' => array( 'slug' => $file ),
				);
			}
			// Without the package, only its own site has the update.
			if ( ! empty( $update['package'] ) ) {
				$requests[] = $request + array( 'nonce' => 'updates' );
			}
			$facts[] = array( html_entity_decode( wp_strip_all_tags( $name ), ENT_QUOTES ), "$version → " . ( $update['new_version'] ?? '' ) );
		}

		$count = count( $updates );
		$more  = $count - 3;
		if ( $more > 1 ) {
			/* translators: %s: Number of plugins or themes. */
			$facts = array( ...array_slice( $facts, 0, 3 ), array( sprintf( __( 'And %s more' ), number_format_i18n( $more ) ), '' ) );
		}
		$is_plugin = 'plugins' === $type;
		$number    = number_format_i18n( count( $requests ) );
		$actions   = array(
			array(
				'label' => __( 'Choose' ),
				'url'   => self_admin_url( 'update-core.php' ),
			),
		);
		// Otherwise the server needs credentials, and the screen for updates asks for them.
		if ( $requests && 'direct' === get_filesystem_method() ) {
			array_unshift(
				$actions,
				array(
					'label'    => 1 === count( $requests ) ? __( 'Update' ) : __( 'Update all' ),
					'short'    => __( 'Update' ),
					'requests' => $requests,
					'goesOn'   => true,
					'question' => $is_plugin
						/* translators: %s: Number of plugins. */
						? sprintf( _n( 'Update %s plugin?', 'Update %s plugins?', count( $requests ) ), $number )
						/* translators: %s: Number of themes. */
						: sprintf( _n( 'Update %s theme?', 'Update %s themes?', count( $requests ) ), $number ),
					'done'     => $is_plugin
						/* translators: %s: Number of plugins. */
						? sprintf( _n( 'Updated %s plugin', 'Updated %s plugins', count( $requests ) ), $number )
						/* translators: %s: Number of themes. */
						: sprintf( _n( 'Updated %s theme', 'Updated %s themes', count( $requests ) ), $number ),
				)
			);
		}
		$items[ $type ] = array(
			'title'   => $is_plugin
				/* translators: %s: Number of plugins. */
				? sprintf( _n( '%s plugin has an update', '%s plugins have an update', $count ), number_format_i18n( $count ) )
				/* translators: %s: Number of themes. */
				: sprintf( _n( '%s theme has an update', '%s themes have an update', $count ), number_format_i18n( $count ) ),
			'line'    => _n( 'It does not update itself', 'They do not update themselves', $count ),
			'facts'   => $facts,
			'actions' => $actions,
		);
	}
	return $items;
}

/**
 * Counts the comments that wait for approval.
 *
 * @access private
 *
 * @param string[] $later The IDs that do not count.
 * @return int The number.
 */
function _wp_count_comment_notifications( $later ) {
	// The admin menu has this number, too, so it is there already.
	$count = wp_count_comments()->moderated;
	if ( $count && $later ) {
		$count -= get_comments(
			array(
				'comment__in' => $later,
				'status'      => 'hold',
				'count'       => true,
			)
		);
	}
	return $count;
}

/**
 * Returns the comments that wait for approval.
 *
 * @access private
 *
 * @param array $args Which ones. See wp_register_notification_kind().
 * @return array[] The notifications, by ID.
 */
function _wp_get_comment_notifications( $args ) {
	$comments = get_comments(
		array(
			'status'          => 'hold',
			'comment__not_in' => $args['exclude'],
			'comment__in'     => $args['include'] ?? '',
		) + _wp_get_comment_notification_query( $args )
	);
	$before   = _wp_count_approved_comments( wp_list_pluck( $comments, 'comment_author_email' ) );
	$items    = array();
	foreach ( $comments as $comment ) {
		$id    = (int) $comment->comment_ID;
		$path  = "/wp/v2/comments/$id";
		$hosts = _wp_get_linked_hosts( $comment->comment_content . ' ' . $comment->comment_author_url );
		$line  = array();
		if ( $comment->comment_author_email ) {
			$count  = $before[ strtolower( $comment->comment_author_email ) ] ?? 0;
			$line[] = $count
				/* translators: %s: Number of comments. */
				? sprintf( _n( '%s approved comment before', '%s approved comments before', $count ), number_format_i18n( $count ) )
				: __( 'The first comment of this person' );
		}
		// The text is without its links, which often say more than the words.
		if ( $hosts ) {
			/* translators: %s: Names of sites. */
			$line[] = sprintf( __( 'links to %s' ), implode( ', ', $hosts ) );
		}
		/* translators: 1: Name of a person, 2: Title of a post. */
		$items[ $id ] = _wp_get_comment_notification_texts( $comment, __( '%1$s on “%2$s”' ) ) + array(
			'line'    => ucfirst( implode( ' · ', $line ) ),
			'actions' => array(
				array(
					'label'    => __( 'Approve' ),
					'requests' => array(
						array(
							'path' => $path,
							'data' => array( 'status' => 'approved' ),
						),
					),
					'undo'     => array(
						'path' => $path,
						'data' => array( 'status' => 'hold' ),
					),
					'done'     => __( 'Comment approved' ),
				),
				array(
					'label'    => __( 'Reply' ),
					'field'    => array(
						'name'  => 'content',
						'label' => __( 'Your answer' ),
						'send'  => __( 'Approve and reply' ),
					),
					'requests' => array(
						array(
							'path' => '/wp/v2/comments',
							'data' => array(
								'post'   => (int) $comment->comment_post_ID,
								'parent' => $id,
							),
						),
						array(
							'path' => $path,
							'data' => array( 'status' => 'approved' ),
						),
					),
					'done'     => __( 'Comment approved, and your answer is there' ),
				),
				array(
					'label'    => _x( 'Spam', 'verb' ),
					'requests' => array(
						array(
							'path' => $path,
							'data' => array( 'status' => 'spam' ),
						),
					),
					'undo'     => array(
						'path' => $path,
						'data' => array( 'status' => 'hold' ),
					),
					'done'     => __( 'Comment marked as spam' ),
				),
			),
		);
	}
	return $items;
}

/**
 * Returns the parts of a query that all notifications about comments have.
 *
 * @access private
 *
 * @param array $args Which ones. See wp_register_notification_kind().
 * @return array The arguments for get_comments().
 */
function _wp_get_comment_notification_query( $args ) {
	$query = array(
		'number'  => $args['number'],
		'orderby' => array(
			'comment_date_gmt' => 'DESC',
			'comment_ID'       => 'DESC',
		),
	);
	if ( null !== $args['before'] ) {
		$query['date_query'] = array(
			'column'    => 'comment_date_gmt',
			'before'    => gmdate( 'Y-m-d H:i:s', $args['before'] ),
			'inclusive' => true,
		);
	}
	return $query;
}

/**
 * Returns what a notification says about a comment.
 *
 * @access private
 *
 * @param WP_Comment $comment The comment.
 * @param string     $title   The title, with a place for the person and the post.
 * @return array The titles, the text, the person and the date.
 */
function _wp_get_comment_notification_texts( $comment, $title ) {
	$person = html_entity_decode( wp_strip_all_tags( get_comment_author( $comment ) ), ENT_QUOTES );
	$post   = html_entity_decode( wp_strip_all_tags( get_the_title( $comment->comment_post_ID ) ), ENT_QUOTES );
	$post   = '' === $post ? __( '(no title)' ) : $post;
	return array(
		'title'     => sprintf( $title, $person, _wp_shorten_name( $post ) ),
		'longTitle' => sprintf( $title, $person, $post ),
		'text'      => _wp_get_notification_text( $comment->comment_content ),
		'isQuote'   => true,
		'person'    => $person,
		'date'      => (int) mysql2date( 'U', $comment->comment_date_gmt, false ),
	);
}

/**
 * Counts the approved comments of people.
 *
 * @access private
 *
 * @global wpdb $wpdb The database.
 *
 * @param string[] $emails Their email addresses.
 * @return int[] The numbers, by email address in lower case.
 */
function _wp_count_approved_comments( $emails ) {
	global $wpdb;

	$emails = array_values( array_unique( array_filter( $emails ) ) );
	if ( ! $emails ) {
		return array();
	}
	$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT comment_author_email AS email, COUNT(*) AS number FROM $wpdb->comments WHERE comment_author_email IN (" . implode( ',', array_fill( 0, count( $emails ), '%s' ) ) . ") AND comment_approved = '1' GROUP BY comment_author_email", $emails ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders
	$counts = array();
	foreach ( $rows as $row ) {
		$email            = strtolower( $row->email );
		$counts[ $email ] = ( $counts[ $email ] ?? 0 ) + (int) $row->number;
	}
	return $counts;
}

/**
 * Makes the name of a post short enough for a sentence, so that the end of the sentence stays.
 *
 * @access private
 *
 * @param string $name The name, as plain text.
 * @return string The name with at most 36 characters.
 */
function _wp_shorten_name( $name ) {
	// Not in the middle of a word, unless there is only one.
	return mb_strlen( $name ) > 36 ? preg_replace( '/\s+\S*$/u', '', mb_substr( $name, 0, 36 ) ) . '…' : $name;
}

/**
 * Returns the sites that a text links to.
 *
 * @access private
 *
 * @param string $html The text.
 * @return string[] The first three names, without the site itself.
 */
function _wp_get_linked_hosts( $html ) {
	$hosts = array_map( static fn( $url ) => preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) ), wp_extract_urls( $html ) );
	$own   = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	return array_slice( array_values( array_unique( array_diff( array_filter( $hosts ), array( $own ) ) ) ), 0, 3 );
}

/**
 * Returns the start of a text without its markup.
 *
 * @access private
 *
 * @param string $html The text.
 * @return string The plain text, with its line breaks.
 */
function _wp_get_notification_text( $html ) {
	$html = preg_replace( '#</(p|div|li|h[1-6]|blockquote)>|<br\s*/?>#i', "\n", $html );
	$text = trim( preg_replace( "/\s*\n\s*/", "\n", html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES ) ) );
	return mb_strlen( $text ) > 1000 ? mb_substr( $text, 0, 999 ) . '…' : $text;
}

/**
 * Returns the post types whose posts the current user can review.
 *
 * @access private
 *
 * @return WP_Post_Type[] The post types, by name.
 */
function _wp_get_reviewed_post_types() {
	return array_filter(
		get_post_types( array( 'show_ui' => true ), 'objects' ),
		static fn( $type ) => ( ! $type->_builtin || in_array( $type->name, array( 'post', 'page' ), true ) )
			&& current_user_can( $type->cap->publish_posts )
			&& current_user_can( $type->cap->edit_others_posts )
	);
}

/**
 * Counts the posts that wait for a review.
 *
 * Not with wp_count_posts(), which reads all posts of a type to count each status. This only reads the ones that wait.
 *
 * @access private
 *
 * @global wpdb $wpdb The database.
 *
 * @param string[] $later The IDs that do not count.
 * @return int The number.
 */
function _wp_count_review_notifications( $later ) {
	global $wpdb;

	$types = array_keys( _wp_get_reviewed_post_types() );
	if ( ! $types ) {
		return 0;
	}
	$sql = $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ") AND post_status = 'pending'", $types ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders
	if ( $later ) {
		$sql .= ' AND ID NOT IN (' . implode( ',', array_map( 'intval', $later ) ) . ')';
	}
	return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL
}

/**
 * Returns the posts that wait for a review.
 *
 * @access private
 *
 * @param array $args Which ones. See wp_register_notification_kind().
 * @return array[] The notifications, by ID.
 */
function _wp_get_review_notifications( $args ) {
	$types = _wp_get_reviewed_post_types();
	if ( ! $types ) {
		return array();
	}
	$query = array(
		'post_type'              => array_keys( $types ),
		'post_status'            => 'pending',
		'posts_per_page'         => $args['number'],
		// When it was sent for a review. A later change also is a reason to look at it.
		'orderby'                => array(
			'modified' => 'DESC',
			'ID'       => 'DESC',
		),
		'post__not_in'           => $args['exclude'],
		'ignore_sticky_posts'    => true,
		'no_found_rows'          => true,
		'update_post_term_cache' => false,
	);
	if ( null !== $args['include'] ) {
		$query['post__in'] = $args['include'];
	}
	if ( null !== $args['before'] ) {
		$query['date_query'] = array(
			'column'    => 'post_modified_gmt',
			'before'    => gmdate( 'Y-m-d H:i:s', $args['before'] ),
			'inclusive' => true,
		);
	}

	$posts     = ( new WP_Query( $query ) )->posts;
	$authors   = array_values( array_unique( array_map( 'intval', wp_list_pluck( $posts, 'post_author' ) ) ) );
	$published = $authors ? count_many_users_posts( $authors, array_keys( $types ), true ) : array();
	$items     = array();
	foreach ( $posts as $post ) {
		$type    = $types[ $post->post_type ];
		$title   = html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES );
		$title   = '' === $title ? __( '(no title)' ) : $title;
		$person  = html_entity_decode( (string) get_the_author_meta( 'display_name', $post->post_author ), ENT_QUOTES );
		$content = _wp_get_notification_text( strip_shortcodes( excerpt_remove_blocks( $post->post_content ) ) );
		$actions = array(
			array(
				'label' => __( 'Read it' ),
				'url'   => get_edit_post_link( $post, 'raw' ) ?? admin_url( 'edit.php' ),
			),
		);
		if ( $type->show_in_rest && current_user_can( 'publish_post', $post->ID ) ) {
			$path      = rest_get_route_for_post( $post );
			$actions[] = array(
				'label'    => __( 'Publish' ),
				'requests' => array(
					array(
						'path' => $path,
						'data' => array( 'status' => 'publish' ),
					),
				),
				'undo'     => array(
					'path' => $path,
					'data' => array( 'status' => 'pending' ),
				),
				/* translators: %s: Title of a post. */
				'done'     => sprintf( __( '“%s” is published' ), $title ),
			);
		}
		$count    = (int) ( $published[ $post->post_author ] ?? 0 );
		$sentence = '' === $person
			/* translators: 2: Title of a post. */
			? __( '“%2$s” waits for a review' )
			/* translators: 1: Name of a person, 2: Title of a post. */
			: __( '%1$s wants to publish “%2$s”' );
		$items[ $post->ID ] = array(
			'title'     => sprintf( $sentence, $person, _wp_shorten_name( $title ) ),
			'longTitle' => sprintf( $sentence, $person, $title ),
			'line'      => ( 'post' === $post->post_type ? '' : $type->labels->singular_name . ' · ' ) . ( $count
				/* translators: %s: Number of posts. */
				? sprintf( _n( 'By someone with %s published post', 'By someone with %s published posts', $count ), number_format_i18n( $count ) )
				: __( 'The first post of this person' ) ),
			'text'      => wp_trim_words( $content, 45, '…' ),
			'person'    => $person,
			'date'      => (int) get_post_timestamp( $post, 'modified' ),
			'actions'   => $actions,
		);
	}
	return $items;
}

/**
 * Returns the kinds of requests about personal data that the current user can answer.
 *
 * @access private
 *
 * @return string[] The names of the actions.
 */
function _wp_get_answered_privacy_actions() {
	return array_keys(
		array_filter(
			array(
				'export_personal_data' => current_user_can( 'export_others_personal_data' ),
				'remove_personal_data' => current_user_can( 'erase_others_personal_data' ) && current_user_can( 'delete_users' ),
			)
		)
	);
}

/**
 * Counts the requests for personal data whose email address is confirmed.
 *
 * @access private
 *
 * @global wpdb $wpdb The database.
 *
 * @param string[] $later The IDs that do not count.
 * @return int The number.
 */
function _wp_count_privacy_notifications( $later ) {
	global $wpdb;

	$actions = _wp_get_answered_privacy_actions();
	if ( ! $actions ) {
		return 0;
	}
	$sql = $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_type = 'user_request' AND post_status = 'request-confirmed' AND post_name IN (" . implode( ',', array_fill( 0, count( $actions ), '%s' ) ) . ')', $actions ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders
	if ( $later ) {
		$sql .= ' AND ID NOT IN (' . implode( ',', array_map( 'intval', $later ) ) . ')';
	}
	return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL
}

/**
 * Returns the requests for personal data whose email address is confirmed.
 *
 * @access private
 *
 * @param array $args Which ones. See wp_register_notification_kind().
 * @return array[] The notifications, by ID.
 */
function _wp_get_privacy_notifications( $args ) {
	$actions = _wp_get_answered_privacy_actions();
	if ( ! $actions ) {
		return array();
	}
	$query = array(
		'post_type'      => 'user_request',
		'post_status'    => 'request-confirmed',
		'post_name__in'  => $actions,
		'posts_per_page' => $args['number'],
		'orderby'        => array(
			'modified' => 'DESC',
			'ID'       => 'DESC',
		),
		'post__not_in'   => $args['exclude'],
		'no_found_rows'  => true,
	);
	if ( null !== $args['include'] ) {
		$query['post__in'] = $args['include'];
	}
	if ( null !== $args['before'] ) {
		$query['date_query'] = array(
			'column'    => 'post_modified_gmt',
			'before'    => gmdate( 'Y-m-d H:i:s', $args['before'] ),
			'inclusive' => true,
		);
	}

	$items = array();
	foreach ( ( new WP_Query( $query ) )->posts as $post ) {
		$request = wp_get_user_request( $post->ID );
		if ( ! $request ) {
			continue;
		}
		$user      = get_user_by( 'email', $request->email );
		$person    = $user ? $user->display_name : $request->email;
		$is_export = 'export_personal_data' === $request->action_name;
		$own       = array(
			array(
				'label' => $is_export ? __( 'Look at it first' ) : __( 'Look at it' ),
				'url'   => admin_url( $is_export ? 'export-personal-data.php' : 'erase-personal-data.php' ),
			),
		);
		/** This filter is documented in wp-admin/includes/ajax-actions.php */
		$exporters = $is_export ? count( apply_filters( 'wp_privacy_personal_data_exporters', array() ) ) : 0;
		// To erase something has no way back, and depends on what is there. That is on its own screen.
		if ( $exporters ) {
			$requests = array();
			for ( $index = 1; $index <= $exporters; $index++ ) {
				$requests[] = array(
					'ajax'       => 'wp-privacy-export-personal-data',
					'data'       => array(
						'id'          => $post->ID,
						'exporter'    => $index,
						'sendAsEmail' => 'true',
					),
					'hasPages'   => true,
					'nonce'      => "wp-privacy-export-personal-data-{$post->ID}",
					'nonceField' => 'security',
				);
			}
			array_unshift(
				$own,
				array(
					'label'    => __( 'Send the data' ),
					'requests' => $requests,
					/* translators: %s: Email address. */
					'question' => sprintf( __( 'Send it to %s?' ), $request->email ),
					'short'    => __( 'Send' ),
					'done'     => __( 'The data is on its way' ),
				)
			);
		}
		$items[ $post->ID ] = array(
			'title'   => $is_export
				/* translators: %s: Name or email address of a person. */
				? sprintf( __( '%s asks for their personal data' ), $person )
				/* translators: %s: Name or email address of a person. */
				: sprintf( __( '%s asks to erase their personal data' ), $person ),
			/* translators: %s: Date. */
			'line'    => sprintf( __( 'Email address confirmed on %s' ), wp_date( __( 'F j, Y' ), (int) $request->modified_timestamp ) ),
			/* translators: %s: Email address. */
			'text'    => sprintf( $is_export ? __( 'WordPress collects the data and sends a link to it to %s.' ) : __( 'The request is from %s.' ), $request->email ),
			'person'  => $person,
			// This is when the person confirmed it, and what the list is sorted by.
			'date'    => (int) $request->modified_timestamp,
			'actions' => $own,
		);
	}
	return $items;
}
