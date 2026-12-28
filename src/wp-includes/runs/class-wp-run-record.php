<?php
/**
 * Runs: WP_Run_Record class
 *
 * @package WordPress
 * @subpackage Runs
 * @since 7.3.0
 */

/**
 * Says what became of a request, for the page about it.
 *
 * The link to a request works for good. A week after the end, only a short record is left: what somebody asked for, what
 * changed, what a person decided, and how it ended. It is stored in the same rows, so the ID and the link stay. Nothing in
 * here needs the run type or an ability, because their plugins can be gone.
 *
 * @since 7.3.0
 * @access private
 */
final class WP_Run_Record {

	/**
	 * Type of the event that is left of all others.
	 *
	 * @since 7.3.0
	 */
	const EVENT = 'record';

	/**
	 * Key of the meta of a revision with the ID of the request that made it.
	 *
	 * @since 7.3.0
	 */
	const REVISION_META = '_wp_request';

	/**
	 * Returns a request for the current user.
	 *
	 * @since 7.3.0
	 *
	 * @see wp_get_request()
	 *
	 * @param string $id ID of the run.
	 * @return array<string, mixed>|null The request.
	 */
	public static function get( string $id ): ?array {
		$user_id = get_current_user_id();
		$row     = $user_id && wp_is_uuid( $id ) ? WP_Run_Store::get( $id ) : null;
		if ( ! $row ) {
			return null;
		}
		$run = new WP_Run( $row );
		if ( ! $run->is_request() || ! ( $user_id === $run->user_id ? WP_Run_Owner::can_read( $run ) : WP_Run_Owner::can_work( $run ) ) ) {
			return null;
		}

		$is_owner = $user_id === $run->user_id;
		$record   = self::read( $run );
		$items    = array_values( array_filter( array_map( static fn( array $item ): ?array => self::describe_item( $item, $is_owner ), $record['items'] ) ) );
		if ( ! $is_owner && ! array_filter( $items, static fn( array $item ): bool => ! $item['is_gone'] ) ) {
			// Somebody who can see nothing of it does not get to know that it exists.
			return null;
		}

		$owner   = get_userdata( $run->user_id );
		$request = array(
			'id'         => $run->id,
			'is_mine'    => $is_owner,
			'title'      => $is_owner ? $run->title : '',
			'person'     => $owner ? $owner->display_name : '',
			'state'      => $run->state,
			'created'    => (int) strtotime( $run->created . ' UTC' ),
			'ended'      => $row['ended_gmt'] ? (int) strtotime( $row['ended_gmt'] . ' UTC' ) : 0,
			'items'      => $items,
			'hidden'     => count( $record['items'] ) - count( $items ),
			'is_short'   => $record['is_short'],
			'progress'   => null,
			'text'       => '',
			'error'      => '',
			'missing'    => '',
			'is_stopped' => false,
			'questions'  => array(),
			'decisions'  => array(),
			'undo'       => null,
		);
		if ( ! $is_owner ) {
			// What somebody has asked, and the answer, are private. What is different on the site is not.
			return $request;
		}

		$result = $run->is_over() ? $run->result : null;
		return array(
			'progress'   => $run->is_over() ? null : $run->get_progress(),
			'text'       => null !== $run->conversation && $run->is_over()
				? implode( "\n\n", array_column( wp_list_filter( WP_Conversation::get_items( $run->get_events( 0, PHP_INT_MAX ) ), array( 'type' => 'text' ) ), 'text' ) )
				: ( is_array( $result ) && is_string( $result['text'] ?? null ) ? $result['text'] : '' ),
			'error'      => is_wp_error( $result ) ? $result->get_error_message() : '',
			'missing'    => is_wp_error( $result ) ? (string) ( ( (array) $result->get_error_data() )['missing'] ?? '' ) : '',
			'is_stopped' => is_wp_error( $result ) && 'agent_stopped' === $result->get_error_code(),
			'questions'  => $run->get_questions(),
			'decisions'  => array_map( array( self::class, 'describe_decision' ), $record['decisions'] ),
			'undo'       => $run->is_over() ? self::get_undo( $run, $items ) : null,
		) + $request;
	}

	/**
	 * Returns the key of an item, which is the same for each change to it.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $item The item. See the `wp_change_noted` action.
	 */
	public static function get_key( array $item ): string {
		return implode( ':', array( $item['site'] ?? '', $item['type'], $item['id'] ) );
	}

	/**
	 * Returns what is known about the changes and the decisions.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The run.
	 * @return array{ is_short: bool, items: array[], decisions: array[] } What is known.
	 */
	private static function read( WP_Run $run ): array {
		$short = WP_Run_Store::get_newest_event( $run->id, self::EVENT );
		if ( $short ) {
			return array( 'is_short' => true ) + $short['data'];
		}

		$items = array();
		$add   = static function ( array $item, string $action ) use ( &$items ): void {
			// The last one counts: something new stays `create`, until it is in the trash.
			$key = self::get_key( $item );
			if ( 'update' === $action && 'create' === ( $items[ $key ]['action'] ?? '' ) ) {
				$action = 'create';
			}
			if ( isset( $item['changed'] ) ) {
				// Another email address stays important when the role changes after it.
				$item['changed'] = array_values( array_unique( array_merge( $items[ $key ]['changed'] ?? array(), $item['changed'] ) ) );
			}
			$items[ $key ] = array( 'action' => $action ) + $item;
		};

		$questions = array();
		$decisions = array();
		foreach ( WP_Run_Store::get_events( $run->id, 0, PHP_INT_MAX, array( 'change', 'question', 'answer' ) ) as $event ) {
			$data = $event['data'];
			if ( 'change' === $event['type'] ) {
				$add( $data['object'], $data['action'] );
			} elseif ( 'question' === $event['type'] ) {
				$questions[ $data['name'] ] = $data['question'];
			} elseif ( 'answer' === $event['type'] && isset( $questions[ $data['name'] ] ) ) {
				$question = $questions[ $data['name'] ];
				$answer   = $data['answer'];
				$decision = array(
					'message' => $question['message'],
					'button'  => $question['button'] ?? '',
					'object'  => $question['object'] ?? null,
					// Somebody who fills something in tells a fact, and does not agree to anything.
					'is_fact' => ! empty( (array) ( $question['fields'] ?? array() ) ),
					'is_yes'  => is_array( $answer ) ? 'accept' === ( $answer['action'] ?? '' ) : (bool) $answer,
					'text'    => is_array( $answer ) ? implode( ', ', array_filter( (array) ( $answer['content'] ?? array() ), 'is_scalar' ) ) . ( $answer['reason'] ?? '' ) : '',
					'user'    => (int) ( $data['user'] ?? 0 ),
					'time'    => (int) $event['time'],
				);
				// One question about several things is a decision about each.
				foreach ( $question['items'] ?? array( array() ) as $item ) {
					$decisions[] = $item ? array(
						'message' => $item['message'],
						'button'  => $item['button'],
						'object'  => $item['object'],
						'is_yes'  => $decision['is_yes'] && in_array( $item['id'], (array) ( $answer['content']['items'] ?? array() ), true ),
					) + $decision : $decision;
				}
				unset( $questions[ $data['name'] ] );
			}
		}

		// This also has what another run of the same request has noted.
		foreach ( get_current_user_id() === $run->user_id ? wp_get_changes( $run->get_change_id() ) : array() as $change ) {
			foreach ( $change['items'] as $item ) {
				$add( $item, $item['action'] );
			}
		}

		return array(
			'is_short'  => false,
			'items'     => array_values( $items ),
			'decisions' => $decisions,
		);
	}

	/**
	 * Leaves only the short record of a run that is over.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The run.
	 */
	public static function shorten( WP_Run $run ): void {
		// Only the owner sees all changes.
		$before = WP_Run_Owner::switch_to( $run->user_id );
		try {
			$record = self::read( $run );
		} finally {
			WP_Run_Owner::switch_to( $before );
		}
		if ( $record['is_short'] ) {
			WP_Run_Store::shorten( $run->id, null );
			return;
		}

		// What the person said to the assistant was between the two. What they agreed to has to stay.
		$decisions = array();
		foreach ( $record['decisions'] as $decision ) {
			if ( ! $decision['is_fact'] ) {
				$decisions[] = array(
					'message' => '',
					'text'    => '',
				) + $decision;
			}
		}
		WP_Run_Store::shorten(
			$run->id,
			array(
				'items'     => $record['items'],
				'decisions' => $decisions,
			)
		);
	}

	/**
	 * Describes an item that the request changed, as it is now.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $item     The item, with `type`, `id`, `title` and `action`.
	 * @param bool                 $is_owner Whether the current user made the request.
	 * @return array<string, mixed>|null The item, or null when the current user may not see it.
	 */
	private static function describe_item( array $item, bool $is_owner ): ?array {
		if ( isset( $item['site'] ) && get_current_blog_id() !== (int) $item['site'] ) {
			// The rights on another site of the network are other ones.
			return null;
		}
		$type   = (string) ( $item['type'] ?? '' );
		$id     = $item['id'] ?? 0;
		$title  = (string) ( $item['title'] ?? '' );
		$result = array(
			'action'   => $item['action'],
			'title'    => $title,
			'kind'     => '',
			'status'   => '',
			'url'      => '',
			'view'     => '',
			'is_gone'  => false,
			'is_final' => false,
		);

		if ( 'user' === $type && isset( $item['access'] ) ) {
			$user = 'delete' === $item['action'] ? false : get_userdata( (int) $id );
			if ( ! $is_owner && ( ! $user || ! current_user_can( 'edit_user', $user->ID ) ) ) {
				return null;
			}
			$names = array( 'super_admin' => __( 'Super Admin' ) ) + array_map( 'translate_user_role', wp_roles()->get_names() );
			// Somebody new has a new password anyway.
			$changes = array(
				'create' => array_intersect( $item['changed'] ?? array(), array( 'app' ) ),
				'update' => $item['changed'] ?? array(),
			)[ $item['action'] ] ?? array();
			$changed = array_intersect_key(
				array(
					'email'    => __( 'Email address changed' ),
					'password' => __( 'Password changed' ),
					'app'      => __( 'Application password added' ),
				),
				array_flip( $changes )
			);
			return array(
				'kind'     => __( 'User' ),
				// What the request gave them. They can have other rights by now.
				'status'   => implode( ', ', array_merge( array_map( static fn( $name ): string => (string) ( $names[ $name ] ?? $name ), (array) $item['access'] ), array_values( $changed ) ) ),
				'url'      => $user ? (string) get_edit_user_link( $user->ID ) : '',
				'is_gone'  => ! $user,
				'is_final' => true,
			) + $result;
		}

		if ( post_type_exists( $type ) && ( is_numeric( $id ) || 'wp_global_styles' === $type ) ) {
			$post           = get_post( (int) $id );
			$result['kind'] = get_post_type_object( $type )->labels->singular_name;
			if ( ! $post || (int) $id < 1 ) {
				return $is_owner ? array( 'is_gone' => true ) + $result : null;
			}
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				return null;
			}
			$is_styles = 'wp_global_styles' === $type;
			$status    = get_post_status_object( $post->post_status );
			return array(
				'title'  => $is_styles ? __( 'Styles of the site' ) : $post->post_title,
				'status' => $is_styles || 'attachment' === $type || ! $status ? '' : $status->label,
				'url'    => $is_styles ? admin_url( 'themes.php?page=styles' ) : ( 'trash' === $post->post_status ? '' : (string) get_edit_post_link( $post, 'raw' ) ),
				'view'   => is_post_publicly_viewable( $post ) && 'attachment' !== $type ? (string) get_permalink( $post ) : '',
			) + $result;
		}

		if ( taxonomy_exists( $type ) ) {
			$result['kind'] = get_taxonomy( $type )->labels->singular_name;
			$term           = get_term( (int) $id, $type );
			if ( ! $term instanceof WP_Term ) {
				return $is_owner ? array( 'is_gone' => true ) + $result : null;
			}
			return current_user_can( 'edit_term', $term->term_id ) ? array(
				'title' => $term->name,
				'url'   => (string) get_edit_term_link( $term ),
			) + $result : null;
		}

		if ( '' === $type ) {
			return $is_owner ? array( 'is_gone' => true ) + $result : null;
		}
		// A setting, or something of a plugin that is not there anymore.
		return $is_owner || current_user_can( 'manage_options' ) ? array( 'title' => '' === $title ? (string) $id : $title ) + $result : null;
	}

	/**
	 * Describes what a person has decided.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $decision The decision.
	 * @return array<string, mixed> What to show.
	 */
	private static function describe_decision( array $decision ): array {
		$user    = get_userdata( $decision['user'] );
		$message = $decision['message'];
		if ( '' === $message ) {
			$post    = is_array( $decision['object'] ) ? get_post( (int) $decision['object']['id'] ) : null;
			$message = $decision['button'] . ( $post && current_user_can( 'edit_post', $post->ID ) ? ': ' . _wp_quote_for_question( $post->post_title, "$post->ID" ) : '' );
		}
		return array(
			'message' => $message,
			'is_fact' => $decision['is_fact'],
			'is_yes'  => $decision['is_yes'],
			'text'    => $decision['text'],
			'person'  => $user ? $user->display_name : '',
			'time'    => $decision['time'],
		);
	}

	/**
	 * Says if all changes can go back together.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run  $run   The run.
	 * @param array[] $items The items on the page. See describe_item().
	 * @return array<string, mixed>|null What is known, or null when nothing can go back.
	 */
	private static function get_undo( WP_Run $run, array $items ): ?array {
		$change = wp_get_changes( $run->get_change_id() )[0] ?? null;
		if ( ! $change || ( ! $change['count'] && ! $change['cannot_undo'] ) ) {
			return null;
		}
		// The line of a user says it already.
		$known = array();
		foreach ( wp_list_filter( $items, array( 'is_final' => true ) ) as $item ) {
			array_push( $known, ...array_values( WP_Change_Log::get_user_sentences( $item['title'] ) ) );
		}
		return array(
			'is_undone'   => $change['is_undone'],
			'can_undo'    => $change['count'] > 0 && ! $change['is_undone'],
			'cannot_undo' => array_values( array_diff( $change['cannot_undo'], $known ) ),
			// Taking something back can show it to visitors again.
			'publishes'   => $change['is_undone'] ? array() : array_values( wp_list_pluck( WP_Change_Log::get_posts_to_publish( array( $run->get_change_id() ) ), 'post_title' ) ),
		);
	}

	/**
	 * Remembers at the revision of a change which request made it, so that the editor can lead there.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run  $run         The run.
	 * @param WP_Post $post        The post, right after it was saved.
	 * @param int     $revision_id The newest revision that the run made of this post.
	 */
	public static function link_revision( WP_Run $run, WP_Post $post, int $revision_id ): void {
		$revision = $run->is_request() ? get_post( $revision_id ) : null;
		// It is from this change when it has what the post has now, and not what it had before.
		if ( $revision && $revision->post_title === $post->post_title && $revision->post_content === $post->post_content && $revision->post_excerpt === $post->post_excerpt && ! metadata_exists( 'post', $revision_id, self::REVISION_META ) ) {
			update_metadata( 'post', $revision_id, self::REVISION_META, $run->id );
		}
	}

	/**
	 * Adds the address of the request to the revisions in the REST API.
	 *
	 * @since 7.3.0
	 */
	public static function register_revision_field(): void {
		foreach ( get_post_types( array( 'show_in_rest' => true ) ) as $post_type ) {
			if ( ! post_type_supports( $post_type, 'revisions' ) ) {
				continue;
			}
			register_rest_field(
				"{$post_type}-revision",
				'request_url',
				array(
					'get_callback' => static function ( array $revision ): string {
						$id = (string) get_metadata( 'post', $revision['id'], self::REVISION_META, true );
						return '' === $id ? '' : wp_get_request_url( $id );
					},
					'schema'       => array(
						'description' => __( 'The page about the request that made this revision, if one did.' ),
						'type'        => 'string',
						'context'     => array( 'edit' ),
						'readonly'    => true,
					),
				)
			);
		}
	}
}
