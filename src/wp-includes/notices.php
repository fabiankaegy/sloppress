<?php
/**
 * Notices that stay until they are solved, for the notifications in the toolbar.
 *
 * `wp_admin_notice()` prints a notice once. These are there on every screen, for everyone who can do
 * something about them. In JavaScript, it is `createNotice()` with the type `persistent`.
 *
 * @package WordPress
 */

/**
 * Creates a notice that stays until it is solved, or updates the one with the same ID.
 *
 *     wp_create_notice(
 *         'warning',
 *         __( 'The shop needs a key', 'my-plugin' ),
 *         array(
 *             'id'      => 'my-plugin/key',
 *             'actions' => array( array( 'label' => __( 'Add the key', 'my-plugin' ), 'url' => $url ) ),
 *         )
 *     );
 *
 * @param string $status  `error`, `warning`, `info` or `success`. An error stays until wp_remove_notice().
 * @param string $content What happened, as plain text in one sentence.
 * @param array  $options {
 *     The options, with the same names as in `createNotice()`.
 *
 *     @type string          $id            Required. A name with a prefix, such as `my-plugin/key`. The prefix is the folder
 *                                          of the plugin, whose name shows. The same ID again updates the notice.
 *     @type string          $details       What it means, as plain text. Default empty string.
 *     @type array[]         $actions       What the user can do, each with a `label` and a `url`. Default empty array.
 *                                          Instead of a `url`, one can have `requests` that solve the problem right there.
 *                                          See _wp_prepare_notification_action().
 *     @type string          $kind          What it is, from wp_register_notification_kind(). Then it is one of the
 *                                          notifications that wait for someone, until wp_remove_notice(). So only use it
 *                                          for something that has an end, and that the ones who see it can finish.
 *     @type string          $person        The name of the person who waits, when there is one.
 *     @type string          $line          What helps to decide, in a few words.
 *     @type int             $date          When it happened, as a timestamp. Default now.
 *     @type bool            $isDismissible Whether the user can close it. Default true, and false for an error.
 *     @type string|array    $capability    Who sees it: a capability, or also the ID of an object that it is about, such as
 *                                          `array( 'edit_post', 12 )`. Default 'manage_options'.
 *     @type int             $user          The ID of the only user who sees it, instead of a capability.
 * }
 * @return bool Whether something changed.
 */
function wp_create_notice( $status, $content, $options ) {
	$id = $options['id'] ?? '';
	if ( ! is_string( $id ) || ! preg_match( '#^[\w.-]+/[\w./-]+$#', $id ) || strlen( $id ) > 150 ) {
		_doing_it_wrong( __FUNCTION__, __( 'A notice needs an ID with a prefix, such as "my-plugin/key".' ), '7.3.0' );
		return false;
	}

	$status = in_array( $status, array( 'error', 'warning', 'info', 'success' ), true ) ? $status : 'info';
	$notice = array(
		'id'            => $id,
		'status'        => $status,
		'content'       => mb_substr( wp_strip_all_tags( $content, true ), 0, 200 ),
		'details'       => mb_substr( wp_strip_all_tags( $options['details'] ?? '' ), 0, 1000 ),
		'actions'       => array(),
		'isDismissible' => (bool) ( $options['isDismissible'] ?? 'error' !== $status ),
	);
	foreach ( array_slice( $options['actions'] ?? array(), 0, 3 ) as $action ) {
		$notice['actions'][] = array( 'label' => wp_strip_all_tags( $action['label'] ) )
			+ ( isset( $action['requests'] )
				? array_intersect_key( $action, array_flip( array( 'requests', 'undo', 'question', 'done', 'short' ) ) )
				: array( 'url' => sanitize_url( $action['url'] ) ) );
	}
	foreach ( array( 'kind', 'person', 'line' ) as $name ) {
		if ( ! empty( $options[ $name ] ) ) {
			$notice[ $name ] = mb_substr( wp_strip_all_tags( $options[ $name ], true ), 0, 200 );
		}
	}
	$user = (int) ( $options['user'] ?? 0 );
	if ( ! $user ) {
		$notice['capability'] = array_values( (array) ( $options['capability'] ?? 'manage_options' ) );
	}

	$notices = _wp_get_stored_notices( $user );
	$current = $notices[ $id ] ?? null;
	if ( $current && array_diff_key( $current, array( 'date' => 0 ) ) === $notice ) {
		return false;
	}
	$notice['date'] = (int) ( $options['date'] ?? time() );
	if ( $user ) {
		return (bool) update_user_option( $user, "wp_notice_$id", $notice );
	}

	// The oldest ones make room. Someone who creates more than that needs a log and not notices.
	if ( ! $current && count( $notices ) >= 100 ) {
		$old = array_filter( $notices, static fn( $other ) => $other['isDismissible'] );
		$old = $old ? $old : $notices;
		wp_remove_notice( array_search( min( array_column( $old, 'date' ) ), array_column( $old, 'date', 'id' ), true ) );
	}
	$is_changed = update_option( "wp_notice_$id", $notice, false );
	wp_cache_delete( 'site', 'notices' );
	return $is_changed;
}

/**
 * Removes a notice, because it is solved.
 *
 * @param string $id   The ID.
 * @param int    $user Optional. The ID of the user, for a notice that only one user sees. Default 0.
 * @return bool Whether there was one.
 */
function wp_remove_notice( $id, $user = 0 ) {
	if ( ! isset( _wp_get_stored_notices( $user )[ $id ] ) ) {
		return false;
	}
	if ( $user ) {
		return delete_user_option( $user, "wp_notice_$id" );
	}
	$is_removed = delete_option( "wp_notice_$id" );
	wp_cache_delete( 'site', 'notices' );
	return $is_removed;
}

/**
 * Returns the notices that the current user sees, with the newest first.
 *
 * @return array[] The notices, by ID, with the options of wp_create_notice() and a `date`.
 */
function wp_get_notices() {
	$notices = array_filter( _wp_get_stored_notices(), static fn( $notice ) => current_user_can( ...$notice['capability'] ) );
	$notices = _wp_get_stored_notices( get_current_user_id() ) + $notices;
	uasort( $notices, static fn( $a, $b ) => $b['date'] <=> $a['date'] );
	return $notices;
}

/**
 * Returns the notices of the site, or those that only one user sees.
 *
 * Each one is an option of its own, so two requests can not overwrite each other. They do not load with the
 * other options, because visitors do not need them. Those of a user come with the rest of their data.
 *
 * @access private
 *
 * @global wpdb $wpdb The database.
 *
 * @param int $user Optional. The ID of the user. Default 0, for those of the site.
 * @return array[] The notices, by ID.
 */
function _wp_get_stored_notices( $user = 0 ) {
	global $wpdb;

	// Something else can have an option with such a name.
	$is_notice = static fn( $notice ) => is_array( $notice ) && isset( $notice['id'], $notice['date'], $notice['actions'] ) && is_array( $notice['capability'] ?? array() );
	$notices   = array();
	if ( $user ) {
		$prefix = $wpdb->get_blog_prefix() . 'wp_notice_';
		foreach ( (array) get_user_meta( $user ) as $name => $values ) {
			if ( str_starts_with( $name, $prefix ) ) {
				$notices[ substr( $name, strlen( $prefix ) ) ] = maybe_unserialize( $values[0] );
			}
		}
		return array_filter( $notices, $is_notice );
	}

	$notices = wp_cache_get( 'site', 'notices' );
	if ( ! is_array( $notices ) ) {
		$notices = array();
		$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM $wpdb->options WHERE option_name LIKE %s", $wpdb->esc_like( 'wp_notice_' ) . '%' ) );
		foreach ( $rows as $row ) {
			$notices[ substr( $row->option_name, strlen( 'wp_notice_' ) ) ] = maybe_unserialize( $row->option_value );
		}
		$notices = array_filter( $notices, $is_notice );
		wp_cache_set( 'site', $notices, 'notices' );
	}
	return $notices;
}

/**
 * Creates or removes the notices about automatic updates.
 *
 * @param array[] $results The results of all updates, by type.
 */
function _wp_notice_automatic_updates( $results ) {
	foreach ( $results as $type => $updates ) {
		foreach ( $updates as $update ) {
			if ( 'translation' === $type ) {
				continue;
			}
			$name = 'core' === $type ? 'WordPress' : ( 'theme' === $type ? $update->item->theme : dirname( $update->item->plugin ) );
			$name = '.' === $name ? basename( $update->item->plugin, '.php' ) : $name;
			// WordPress replaces its own files, which needs a page of its own.
			$retry = 'core' === $type ? array() : array(
				array(
					'label'    => __( 'Try again' ),
					'requests' => array(
						array(
							'ajax'  => "update-$type",
							'data'  => 'theme' === $type ? array( 'slug' => $update->item->theme ) : array(
								'plugin' => $update->item->plugin,
								'slug'   => $update->item->slug ?? $name,
							),
							'nonce' => 'updates',
						),
					),
					/* translators: %s: Name of a plugin or theme. */
					'done'     => sprintf( __( '%s is up to date' ), $update->name ),
				),
			);
			$old = $update->item->current_version ?? '';
			$new = $update->item->new_version ?? '';
			if ( true === $update->result || ( 'core' === $type && ! is_wp_error( $update->result ) ) ) {
				wp_remove_notice( "core/update-failed/$type/$name" );
				continue;
			}
			wp_create_notice(
				'error',
				/* translators: %s: Name of a plugin or theme, or WordPress. */
				sprintf( __( 'The automatic update of %s failed' ), 'core' === $type ? 'WordPress' : $update->name ),
				array(
					'id'         => "core/update-failed/$type/$name",
					'details'    => is_wp_error( $update->result ) ? $update->result->get_error_message() : '',
					'capability' => "update_{$type}" . ( 'core' === $type ? '' : 's' ),
					'kind'       => 'core/failed-update',
					'line'       => $old && $new ? "$old → $new" : $new,
					'actions'    => array(
						...$retry,
						array(
							'label' => __( 'View updates' ),
							'url'   => network_admin_url( 'update-core.php' ),
						),
					),
				)
			);
		}
	}
}
add_action( 'automatic_updates_complete', '_wp_notice_automatic_updates' );

/**
 * Removes the notice about an update that failed, when someone updates by hand.
 *
 * @param WP_Upgrader $upgrader The upgrader.
 * @param array       $extra    What it did.
 */
function _wp_notice_updated( $upgrader, $extra = array() ) {
	if ( 'update' !== ( $extra['action'] ?? '' ) || empty( $upgrader->result ) || is_wp_error( $upgrader->result ) ) {
		return;
	}
	$type = $extra['type'] ?? '';
	if ( 'core' === $type ) {
		wp_remove_notice( 'core/update-failed/core/wordpress' );
	}
	// Not for translations, which are arrays and have no notice.
	if ( 'plugin' !== $type && 'theme' !== $type ) {
		return;
	}
	foreach ( (array) ( $extra[ "{$type}s" ] ?? $extra[ $type ] ?? array() ) as $file ) {
		$name = 'plugin' === $type ? dirname( $file ) : $file;
		wp_remove_notice( "core/update-failed/$type/" . ( '.' === $name ? basename( $file, '.php' ) : $name ) );
	}
}
add_action( 'upgrader_process_complete', '_wp_notice_updated', 10, 2 );

/**
 * Creates notices for scheduled posts that should be public already.
 *
 * The list of scheduled tasks is loaded anyway. Without visitors, a task is often late, and runs right after this
 * request. So it only counts when it is still there ten minutes after someone could see that it is late.
 */
function _wp_notice_missed_posts() {
	$late = array();
	foreach ( _get_cron_array() as $time => $hooks ) {
		if ( $time > time() - 10 * MINUTE_IN_SECONDS ) {
			break;
		}
		foreach ( $hooks['publish_future_post'] ?? array() as $event ) {
			$late[] = $event['args'][0];
		}
	}
	if ( ! $late ) {
		return;
	}
	$since = get_transient( 'wp_late_posts' );
	if ( ! $since ) {
		set_transient( 'wp_late_posts', time(), DAY_IN_SECONDS );
		return;
	}
	if ( $since > time() - 10 * MINUTE_IN_SECONDS ) {
		return;
	}
	foreach ( array_slice( $late, 0, 10 ) as $id ) {
		$post = get_post( $id );
		if ( ! $post || 'future' !== $post->post_status ) {
			continue;
		}
		$person  = (string) get_the_author_meta( 'display_name', $post->post_author );
		$path    = rest_get_route_for_post( $post );
		$publish = array(
			array(
				'label'    => __( 'Publish now' ),
				'short'    => __( 'Publish' ),
				'requests' => array(
					array(
						'path' => $path,
						'data' => array( 'status' => 'publish' ),
					),
				),
				// WordPress can not schedule it for a time that is over.
				'undo'     => array(
					'path' => $path,
					'data' => array( 'status' => 'draft' ),
				),
				'done'     => __( 'Published' ),
			),
		);
		wp_create_notice(
			'error',
			/* translators: %s: Title of a post. */
			sprintf( __( '“%s” was not published' ), html_entity_decode( get_the_title( $post ), ENT_QUOTES ) ),
			array(
				'id'         => "core/missed-schedule/$id",
				/* translators: 1: Name of a person, 2: Date and time. */
				'line'       => sprintf( __( 'By %1$s · planned for %2$s' ), $person, get_the_date( __( 'F j, Y g:i a' ), $post ) ),
				'details'    => wp_trim_words( _wp_get_notification_text( strip_shortcodes( excerpt_remove_blocks( $post->post_content ) ) ), 45, '…' ),
				'capability' => array( 'publish_post', $post->ID ),
				'kind'       => 'core/missed-schedule',
				'date'       => get_post_timestamp( $post ),
				'person'     => $person,
				'actions'    => array(
					...( $path ? $publish : array() ),
					array(
						'label' => __( 'Edit' ),
						'url'   => admin_url( "post.php?post=$id&action=edit" ),
					),
				),
			)
		);
	}
}
add_action( 'admin_init', '_wp_notice_missed_posts' );

/**
 * Removes the notice about a scheduled post, when it is not scheduled anymore.
 *
 * @param string  $new_status The new status.
 * @param string  $old_status The status before.
 * @param WP_Post $post       The post.
 */
function _wp_notice_post_published( $new_status, $old_status = '', $post = null ) {
	if ( 'future' === $old_status && $post ) {
		wp_remove_notice( "core/missed-schedule/{$post->ID}" );
	}
}
add_action( 'transition_post_status', '_wp_notice_post_published', 10, 3 );
add_action( 'deleted_post', static fn( $id, $post = null ) => _wp_notice_post_published( '', $post->post_status ?? '', $post ), 10, 2 );
