<?php
/**
 * Abilities API: WP_Abilities_Many_Items class
 *
 * @package WordPress
 * @subpackage Abilities_API
 * @since 7.3.0
 */

declare( strict_types = 1 );

/**
 * Registers the ability that makes the same change in many content items.
 *
 * There are three steps, and each one is a run, because it can take longer than a request:
 *
 * 1. A dry run finds the items, and what each of them would be. It stores that, and changes nothing.
 * 2. The change does exactly that. An item that is not the same anymore as in the dry run is left alone.
 * 3. Undoing it, which leaves items alone that somebody has changed since.
 *
 * What a change has done is in the revisions of the items, so it can also be undone when the runs are deleted.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Abilities_Many_Items {

	/**
	 * Names of the run types.
	 *
	 * @since 7.3.0
	 */
	private const CHECK  = 'core/check-content-change';
	private const CHANGE = 'core/change-content';
	private const UNDO   = 'core/undo-content-change';

	/**
	 * Meta key of a revision, with the ID of the dry run whose change made it.
	 *
	 * @since 7.3.0
	 */
	private const REVISION_KEY = '_wp_change_of_many';

	/**
	 * How many items one change can have.
	 *
	 * @since 7.3.0
	 */
	private const MAX_ITEMS = 2000;

	/**
	 * How many names an answer has of each list.
	 *
	 * @since 7.3.0
	 */
	private const MAX_NAMES = 20;

	/**
	 * How many examples a dry run shows.
	 *
	 * @since 7.3.0
	 */
	private const MAX_EXAMPLES = 3;

	/**
	 * How long an answer can take. Then the agent gets a `run`, and asks again.
	 *
	 * @since 7.3.0
	 */
	private const MAX_SECONDS = 20;

	/**
	 * Registers the kinds of work.
	 *
	 * @since 7.3.0
	 */
	public static function register_run_types(): void {
		foreach ( array(
			self::CHECK  => array( __( 'Look for content to change' ), 'check' ),
			self::CHANGE => array( __( 'Change content' ), 'change' ),
			self::UNDO   => array( __( 'Undo a change of content' ), 'undo' ),
		) as $name => list( $label, $method ) ) {
			wp_register_run_type(
				$name,
				array(
					'label'               => $label,
					'callback'            => array( self::class, $method ),
					// Each item has its own check.
					'permission_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
				)
			);
		}
	}

	/**
	 * Registers the ability.
	 *
	 * Must run on the `wp_abilities_api_init` hook.
	 *
	 * @since 7.3.0
	 */
	public function register(): void {
		$names = array(
			'type'  => 'array',
			'items' => array( 'type' => 'object' ),
		);

		wp_register_ability(
			'core/content-update-many',
			array(
				'label'               => __( 'Make the Same Change in Many Content Items' ),
				'description'         => __( 'Makes the same change in many posts, pages, patterns, templates, or menus, up to thousands. Use this in place of `core/content-blocks-update` for more than about five items. First send `edits`, and `where` to have only some items. This is a dry run that changes nothing. It returns the items, examples, and a `check`. Look at the examples and at `other_items`, which are similar but would stay as they are. Then send only this `check` to make exactly this change. A person has to agree to it once. `undo` with the same `check` takes all of it back. When something takes longer, the answer has a `run`: send only this until it is done. What belongs on every page goes into a template or template part, and not into each item.' ),
				'category'            => 'content',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'where' => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'properties'           => array(
								'type'   => array(
									'type'        => 'string',
									'enum'        => WP_Abilities_Content_Blocks::get_post_types(),
									'description' => __( 'Without it, all types.' ),
								),
								'search' => array(
									'type'        => 'string',
									'description' => __( 'Only items with all of these words in a block or in the title.' ),
								),
								'ids'    => array(
									'type'  => 'array',
									'items' => array( 'type' => 'integer' ),
								),
							),
						),
						'edits' => array(
							'type'        => 'array',
							'minItems'    => 1,
							'description' => __( 'What to do in each item. An item where none of them finds something is not part of the change. To put something in the place of a block, `insert` it `before` this block, and `remove` the block, both with the same `block`.' ),
							'items'       => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'required'             => array( 'action' ),
								'properties'           => array(
									'action'     => array(
										'type'        => 'string',
										'enum'        => array( 'replace', 'update', 'insert', 'remove' ),
										'description' => __( '`replace` needs `find` and `replace`, and is also for titles. `update` needs `block` and `attributes`, `insert` needs `blocks`, `remove` needs `block`.' ),
									),
									'find'       => array(
										'type'        => 'string',
										'minLength'   => 1,
										'description' => __( 'An exact part of a text. All places where it is are replaced.' ),
									),
									'replace'    => array( 'type' => 'string' ),
									'block'      => array(
										'type'          => 'object',
										'additionalProperties' => false,
										'minProperties' => 1,
										'description'   => __( 'Which blocks. The smallest ones of the type `name` that have the words of `text` in them, also in their inner blocks. For example the group around a heading: `{"name":"core/group","text":"Words of the heading"}`.' ),
										'properties'    => array(
											'name' => array( 'type' => 'string' ),
											'text' => array( 'type' => 'string' ),
										),
									),
									'attributes' => array(
										'type'        => 'object',
										'description' => __( 'Only the ones to change. Each one replaces the whole old value, also `style`. Null resets an attribute.' ),
									),
									'blocks'     => WP_Abilities_Block_Markup::get_blocks_schema(),
									'position'   => array(
										'type'        => 'string',
										'enum'        => array( 'before', 'after', 'start', 'end' ),
										'description' => __( 'For `insert`: `before` or `after` the block in `block`, or at the `start` or `end` inside of it. Without `block`, it is about the whole content. The default is `end`.' ),
									),
								),
							),
						),
						'check' => array(
							'type'        => 'string',
							'description' => __( 'The `check` of a dry run, to make its change.' ),
						),
						'undo'  => array(
							'type'        => 'string',
							'description' => __( 'The `check` of a change, to take it back.' ),
						),
						'run'   => array(
							'type'        => 'string',
							'description' => __( 'The `run` of an answer that was not done.' ),
						),
					),
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'state' ),
					'properties'           => array(
						'state'        => array(
							'type' => 'string',
							'enum' => array( 'working', 'checked', 'changed', 'undone' ),
						),
						'run'          => array( 'type' => 'string' ),
						'progress'     => array( 'type' => 'object' ),
						'check'        => array( 'type' => 'string' ),
						'count'        => array(
							'type'        => 'integer',
							'description' => __( 'How many items this is about. The lists have only the first ones.' ),
						),
						'items'        => $names,
						'examples'     => $names,
						'other_items'  => $names + array( 'description' => __( 'Items that stay as they are, with the reason.' ) ),
						'other_count'  => array( 'type' => 'integer' ),
						'without_undo' => $names + array( 'description' => __( 'Items that keep no revisions, so this can not be undone there.' ) ),
						'hint'         => array( 'type' => 'string' ),
					),
				),
				'execute_callback'    => static fn( $input = array() ) => self::execute( json_decode( (string) wp_json_encode( $input ), true ) ),
				'permission_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'      => true,
				),
			)
		);
	}

	/**
	 * Runs the ability.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|WP_Error Output, or an error.
	 */
	private static function execute( array $input ) {
		$steps = array_intersect_key( $input, array_flip( array( 'edits', 'check', 'undo', 'run' ) ) );
		if ( 1 !== count( $steps ) || ( isset( $input['where'] ) && ! isset( $input['edits'] ) ) ) {
			return new WP_Error( 'invalid_input', __( 'Send either `edits`, with or without `where`, or only one of `check`, `undo`, and `run`.' ), array( 'status' => 400 ) );
		}

		if ( isset( $input['run'] ) ) {
			$run = wp_get_run( $input['run'] );
			if ( ! $run || ! in_array( $run->type, array( self::CHECK, self::CHANGE, self::UNDO ), true ) ) {
				return self::get_unknown_error();
			}
		} elseif ( isset( $input['undo'] ) ) {
			if ( ! wp_is_uuid( $input['undo'] ) ) {
				return self::get_unknown_error();
			}
			$run = wp_start_run( self::UNDO, array( 'check' => $input['undo'] ) );
		} elseif ( isset( $input['check'] ) ) {
			$check = wp_get_run( $input['check'] );
			if ( ! $check || self::CHECK !== $check->type || 'completed' !== $check->state ) {
				return self::get_unknown_error();
			}
			if ( ! $check->result['items'] ) {
				return self::describe( $check );
			}
			$answer = wp_ask_person(
				array(
					'key'     => "content-update-many-{$check->id}",
					'message' => self::get_question( $check->result ),
				)
			);
			if ( is_wp_error( $answer ) ) {
				return $answer;
			}
			$run = wp_start_run(
				self::CHANGE,
				array(
					'check' => $check->id,
					'edits' => $check->input['edits'],
					'items' => $check->result['items'],
				),
				// A client that sends it again gets the same one.
				array( 'key' => $check->id )
			);
			if ( ! is_wp_error( $run ) && $run->is_over() && array_filter( $run->result['items'] ?? array(), static fn( array $item ): bool => empty( $item['no_undo'] ) ) && ! self::get_revisions( $check->id ) ) {
				return new WP_Error( 'change_undone', __( 'This change was taken back. To make it again, start with `edits`.' ), array( 'status' => 409 ) );
			}
		} else {
			$run = wp_start_run( self::CHECK, array( 'where' => $input['where'] ?? array() ) + $steps );
		}
		if ( is_wp_error( $run ) ) {
			return $run;
		}

		// When another request works on it, this one waits, so that an agent does not have to ask every second.
		$end = microtime( true ) + self::MAX_SECONDS;
		while ( ! wp_work_on_run( $run, max( 1, $end - microtime( true ) ) )->is_over() && 'waiting' !== $run->state && microtime( true ) < $end - 1 ) {
			sleep( 1 );
		}
		return self::describe( $run );
	}

	/**
	 * Returns the error for a change that does not exist.
	 *
	 * @since 7.3.0
	 *
	 * @return WP_Error Error.
	 */
	private static function get_unknown_error(): WP_Error {
		return new WP_Error( 'change_not_found', __( 'There is no such change of yours, or it is more than a week old. Start again with `edits`.' ), array( 'status' => 404 ) );
	}

	/**
	 * Describes a run for an agent.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The run.
	 * @return array<string, mixed>|WP_Error Output of the ability, or an error.
	 */
	private static function describe( WP_Run $run ) {
		if ( ! $run->is_over() ) {
			return array(
				'state' => 'working',
				'run'   => $run->id,
				'hint'  => __( 'This is not done yet. Send this `run` to go on. The site also goes on without that.' ),
			) + array_filter( array( 'progress' => array_intersect_key( (array) $run->get_progress(), array_flip( array( 'done', 'total' ) ) ) ) );
		}
		if ( is_wp_error( $run->result ) ) {
			return $run->result;
		}
		if ( 'completed' !== $run->state ) {
			return new WP_Error( 'change_canceled', __( 'Somebody canceled this. What was changed before stays, and `undo` takes it back.' ), array( 'status' => 409 ) );
		}

		$result = $run->result;
		$names  = static fn( array $items ): array => array_map(
			static fn( array $item ): array => array_intersect_key( $item, array_flip( array( 'type', 'id', 'title', 'reason', 'url' ) ) ),
			array_slice( $items, 0, self::MAX_NAMES )
		);
		$hints  = array(
			self::CHECK  => $result['items'] ? __( 'Nothing is changed yet. Send only this `check` to make the change.' ) : __( 'Nothing would change. The text has to be exact. `core/content-blocks-query` finds where words are, and in which blocks.' ),
			self::CHANGE => '',
			self::UNDO   => $result['items'] ? '' : __( 'There was nothing to take back.' ),
		);
		$output = array(
			'state'       => array(
				self::CHECK  => 'checked',
				self::CHANGE => 'changed',
				self::UNDO   => 'undone',
			)[ $run->type ],
			'check'       => self::CHECK === $run->type ? $run->id : $run->input['check'],
			'count'       => count( $result['items'] ),
			'items'       => $names( $result['items'] ),
			'other_count' => count( $result['others'] ),
		);
		return $output + array_filter(
			array(
				'examples'     => $result['examples'] ?? array(),
				'other_items'  => $names( $result['others'] ),
				'without_undo' => $names( array_filter( $result['items'], static fn( array $item ): bool => ! empty( $item['no_undo'] ) ) ),
				'hint'         => $hints[ $run->type ],
			)
		);
	}

	/**
	 * Returns the question for the person.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $result Result of the dry run.
	 * @return string Question.
	 */
	private static function get_question( array $result ): string {
		$types = array();
		foreach ( array_count_values( array_column( $result['items'], 'type' ) ) as $type => $count ) {
			$types[] = get_post_type_object( $type )->labels->name . ': ' . number_format_i18n( $count );
		}
		$get_titles = static fn( array $items ): string => implode( ', ', array_map( static fn( array $item ): string => "“{$item['title']}”", array_slice( $items, 0, self::MAX_EXAMPLES ) ) );
		$count      = count( $result['items'] );
		$text       = sprintf(
			/* translators: 1: Number of items. 2: Their types, such as "Posts: 20, Pages: 3". 3: Some titles. 4: What changes, such as "Removed Group “Old box”." */
			_n( 'Change %1$s item (%2$s)? It is %3$s, and this happens there: %4$s', 'Change %1$s items (%2$s) in the same way? Some of them are %3$s. This happens in each: %4$s', $count ),
			number_format_i18n( $count ),
			implode( ', ', $types ),
			$get_titles( $result['examples'] ),
			$result['summary']
		);
		$no_undo = array_filter( $result['items'], static fn( array $item ): bool => ! empty( $item['no_undo'] ) );
		if ( $no_undo ) {
			$text .= ' ' . sprintf(
				/* translators: 1: Number of items. 2: Some titles. */
				_n( 'This can not be undone in %1$s of them, because it keeps no revisions: %2$s.', 'This can not be undone in %1$s of them, because they keep no revisions: %2$s.', count( $no_undo ) ),
				number_format_i18n( count( $no_undo ) ),
				$get_titles( $no_undo )
			);
		}
		return $text;
	}

	/**
	 * Finds the items, and what each of them would be. This is the callback of the dry run.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The run.
	 * @return array<string, mixed>|WP_Error Result.
	 */
	public static function check( WP_Run $run ) {
		WP_Block_Markup::load();
		$edits = $run->input['edits'];
		$where = $run->input['where'];
		if ( ! isset( $where['search'] ) && 1 === count( $edits ) ) {
			// Reads fewer items.
			$where['search'] = $edits[0]['find'] ?? $edits[0]['block']['text'] ?? '';
		}
		$state = $run->saved ?? array(
			'after'    => '0:0',
			'items'    => array(),
			'others'   => array(),
			'examples' => array(),
			'summary'  => '',
			'seen'     => array(),
		);
		while ( null !== $state['after'] ) {
			$found = WP_Abilities_Content_Blocks::search(
				array(
					'where'      => array_filter( $where ),
					'pagination' => array(
						'after'    => $state['after'],
						'per_page' => 100,
					),
				)
			);
			foreach ( $found['items'] as $result ) {
				$key = "{$result['type']} {$result['id']}";
				if ( isset( $state['seen'][ $key ] ) ) {
					// It has more blocks with these words than one page of the search.
					continue;
				}
				$state['seen'][ $key ] = 1;

				$post = WP_Abilities_Content_Blocks::get_post( array( 'where' => $result ) );
				if ( ! $post ) {
					continue;
				}
				$item   = array_intersect_key( $result, array_flip( array( 'type', 'id', 'title' ) ) ) + array( 'title' => '' );
				$change = self::get_change( $post, $edits );
				if ( is_wp_error( $change ) ) {
					$state['others'][] = $item + array( 'reason' => implode( ' ', $change->get_error_messages() ) );
					continue;
				}
				if ( null === $change ) {
					if ( ! empty( $run->input['where']['search'] ) || ! empty( $where['ids'] ) ) {
						$state['others'][] = $item + array( 'reason' => __( 'It does not have what the change is about.' ) );
					}
					continue;
				}
				if ( count( $state['items'] ) >= self::MAX_ITEMS ) {
					/* translators: %s: Number of items. */
					return new WP_Error( 'too_many_items', sprintf( __( 'This would change more than %s items. Do it in parts, for example one `type` after another.' ), number_format_i18n( self::MAX_ITEMS ) ), array( 'status' => 400 ) );
				}
				$state['items'][] = $item + array(
					'before' => self::get_hash( $post->post_title, $post->post_content ),
					'after'  => self::get_hash( $change['title'], $change['content'] ),
				) + ( wp_revisions_to_keep( self::get_saved_post( $post ) ) > 1 || wp_revisions_to_keep( self::get_saved_post( $post ) ) < 0 ? array() : array( 'no_undo' => true ) );
				if ( count( $state['examples'] ) < self::MAX_EXAMPLES ) {
					$diff = WP_Abilities_Content_Blocks::get_diff( $post->post_content, $change['content'] );
					if ( $change['title'] !== $post->post_title ) {
						$diff = trim( "-{$post->post_title}\n+{$change['title']}\n{$diff}" );
					}
					$state['examples'][] = $item + compact( 'diff' );
					$state['summary']    = $state['summary'] ? $state['summary'] : $change['summary'];
				}
			}
			$state['after'] = $found['after'] ?? null;
			$run->save( $state );
			$run->append( 'progress', array( 'done' => count( $state['seen'] ) ) );
			if ( null !== $state['after'] && ! $run->has_time( 2 ) ) {
				$run->pause();
			}
		}
		unset( $state['after'], $state['seen'] );
		return $state;
	}

	/**
	 * Changes the items of a dry run. This is the callback of the change.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The run.
	 * @return array<string, mixed> Result.
	 */
	public static function change( WP_Run $run ): array {
		$edits = $run->input['edits'];
		return self::for_each_item(
			$run,
			$run->input['items'],
			static function ( WP_Post $post, array $item ) use ( $edits, $run ) {
				$hash = self::get_hash( $post->post_title, $post->post_content );
				if ( $hash === $item['after'] ) {
					// PHP stopped right after this item was saved.
					self::mark_revision( $post, $run->input['check'] );
					return array();
				}
				$has_changed = new WP_Error( 'content_changed', __( 'Somebody changed it after the dry run.' ) );
				if ( $hash !== $item['before'] ) {
					return $has_changed;
				}
				$change = self::get_change( $post, $edits );
				if ( is_wp_error( $change ) ) {
					return $change;
				}
				if ( ! $change || self::get_hash( $change['title'], $change['content'] ) !== $item['after'] ) {
					return new WP_Error( 'content_changed', __( 'The change would not be the one of the dry run anymore, for example because a pattern is different now.' ) );
				}
				return $change;
			}
		);
	}

	/**
	 * Takes a change back. This is the callback for undoing.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The run.
	 * @return array<string, mixed> Result.
	 */
	public static function undo( WP_Run $run ): array {
		$check = $run->input['check'];
		$items = $run->step(
			'items',
			static function () use ( $check ): array {
				$items = array();
				foreach ( self::get_revisions( $check ) as $revision_id ) {
					$post = get_post( (int) wp_is_post_revision( $revision_id ) );
					// The titles of others are not for everybody.
					if ( $post && current_user_can( 'edit_post', $post->ID ) ) {
						$items[ $post->ID ] = array(
							'type'     => $post->post_type,
							'id'       => WP_Abilities_Design_Content::get_id( $post ),
							'title'    => $post->post_title,
							'revision' => $revision_id,
						);
					}
				}
				return array_values( $items );
			},
			array( 'repeat' => true )
		);

		$result = self::for_each_item(
			$run,
			$items,
			static function ( WP_Post $post, array $item ) {
				$revision = get_post( $item['revision'] );
				$undo     = $revision ? WP_Abilities_Content_Blocks::get_undo( $post, $item['revision'] ) : new WP_Error( 'revision_not_found', __( 'Its revision was deleted.' ) );
				if ( is_wp_error( $undo ) && 'content_changed' !== $undo->get_error_code() ) {
					return $undo;
				}
				if ( is_wp_error( $undo ) || $revision->post_title !== $post->post_title ) {
					return new WP_Error( 'content_changed', __( 'Somebody changed it after that. Its revisions have the content from before.' ), array( 'url' => admin_url( "revision.php?revision={$revision->ID}" ) ) );
				}
				return $undo;
			}
		);

		// What could not be undone from the start, as long as somebody knows it.
		$before = wp_get_run( $check );
		$known  = array_column( $items, 'id' );
		foreach ( $before->result['items'] ?? array() as $item ) {
			if ( ! empty( $item['no_undo'] ) && ! in_array( $item['id'], $known, true ) ) {
				$result['others'][] = $item + array( 'reason' => __( 'It keeps no revisions.' ) );
			}
		}
		return $result;
	}

	/**
	 * Changes one item after another, and remembers where it is.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run   $run        The run.
	 * @param array[]  $items      Items.
	 * @param callable $get_change Gets the post and the item. Returns the change with `title`, `content`, and `summary`,
	 *                             an empty array if it is done already, or an error with the reason.
	 * @return array<string, mixed> The changed `items`, and the `others` with a reason.
	 */
	private static function for_each_item( WP_Run $run, array $items, callable $get_change ): array {
		WP_Block_Markup::load();
		$state = $run->saved ?? array(
			'next'   => 0,
			'items'  => array(),
			'others' => array(),
		);
		while ( $state['next'] < count( $items ) ) {
			if ( ! $run->has_time( 2 ) ) {
				$run->pause();
			}
			$item  = $items[ $state['next'] ];
			$where = array( 'where' => $item );
			$error = WP_Abilities_Content_Blocks::run_alone( $where, static fn(): ?WP_Error => self::change_item( $where, $run, $item, $get_change ) );
			if ( $error ) {
				$state['others'][] = $item + array_filter(
					array(
						'reason' => implode( ' ', $error->get_error_messages() ),
						'url'    => $error->get_error_data()['url'] ?? '',
					)
				);
			} else {
				$state['items'][] = $item;
			}
			++$state['next'];
			$run->save( $state );
			$run->append(
				'progress',
				array(
					'done'  => $state['next'],
					'total' => count( $items ),
				)
			);
		}
		unset( $state['next'] );
		return $state;
	}

	/**
	 * Changes one item.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $where      Input that selects the post.
	 * @param WP_Run               $run        The run.
	 * @param array<string, mixed> $item       The item.
	 * @param callable             $get_change See `for_each_item()`.
	 * @return WP_Error|null Why it stays as it is, or null if it is changed.
	 */
	private static function change_item( array $where, WP_Run $run, array $item, callable $get_change ): ?WP_Error {
		$post = WP_Abilities_Content_Blocks::get_post( $where );
		if ( $post && $post->ID ) {
			clean_post_cache( $post->ID );
			$post = WP_Abilities_Content_Blocks::get_post( $where );
		}
		if ( ! $post || 'trash' === $post->post_status ) {
			return new WP_Error( 'content_not_found', __( 'It is not there anymore.' ) );
		}
		if ( ! WP_Abilities_Design_Content::can_edit( $post ) ) {
			return new WP_Error( 'content_forbidden', __( 'You are not allowed to edit it.' ) );
		}
		$change = $get_change( $post, $item );
		if ( ! $change ) {
			return null;
		}
		if ( is_wp_error( $change ) ) {
			return $change;
		}
		$editor = WP_Abilities_Content_Blocks::get_editor( $post );
		if ( null !== $editor ) {
			/* translators: %s: Name of a user. */
			return new WP_Error( 'content_in_use', sprintf( __( '%s has it open in the editor.' ), $editor ) );
		}
		// People who save in the editor do not wait for this.
		$hash = self::get_hash( $post->post_title, $post->post_content );
		if ( $post->ID ) {
			clean_post_cache( $post->ID );
		}
		$post = WP_Abilities_Content_Blocks::get_post( $where );
		if ( ! $post || self::get_hash( $post->post_title, $post->post_content ) !== $hash ) {
			return new WP_Error( 'content_in_use', __( 'Somebody saved it at the same moment.' ) );
		}
		$revision_id = WP_Abilities_Content_Blocks::save( $post, $change['content'], $change['summary'], $change['title'] );
		if ( is_wp_error( $revision_id ) ) {
			return $revision_id;
		}
		if ( ! empty( $change['is_file'] ) ) {
			// The file counts again, also when an update of the theme changes it.
			wp_trash_post( $post->ID );
		}
		if ( self::UNDO === $run->type ) {
			// Undoing it once more must not do anything.
			delete_metadata( 'post', $item['revision'], self::REVISION_KEY );
		} elseif ( $revision_id ) {
			update_metadata( 'post', $revision_id, self::REVISION_KEY, $run->input['check'] );
		}
		return null;
	}

	/**
	 * Returns the revisions that a change made.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $check ID of the dry run.
	 * @return int[] IDs, the newest first.
	 */
	private static function get_revisions( string $check ): array {
		global $wpdb;

		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM $wpdb->postmeta WHERE meta_key = %s AND meta_value = %s ORDER BY post_id DESC", self::REVISION_KEY, $check ) ) );
	}

	/**
	 * Notes on the newest revision of a post which change made it, if nobody did that yet.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post  Post.
	 * @param string  $check ID of the dry run.
	 */
	private static function mark_revision( WP_Post $post, string $check ): void {
		$revisions = wp_get_post_revisions(
			$post->ID,
			array(
				'orderby'        => 'ID',
				'posts_per_page' => 1,
			)
		);
		$revision  = reset( $revisions );
		if ( $revision && $revision->post_content === $post->post_content && $revision->post_title === $post->post_title ) {
			update_metadata( 'post', $revision->ID, self::REVISION_KEY, $check );
		}
	}

	/**
	 * Returns what an item would be after the change.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post  Post.
	 * @param array[] $edits The `edits` of the ability.
	 * @return array<string, string>|WP_Error|null The new `title` and `content`, and a `summary`. Null if nothing would be
	 *                                             different, and an error if it does not work there.
	 */
	private static function get_change( WP_Post $post, array $edits ) {
		$editor   = new WP_Block_Markup_Editor( $post->post_content, $post->post_type );
		$title    = $post->post_title;
		$compiled = array();
		foreach ( $edits as $edit ) {
			if ( 'replace' === $edit['action'] ) {
				if ( ! isset( $edit['find'], $edit['replace'] ) ) {
					return new WP_Error( 'invalid_edit', __( '`replace` needs `find` and `replace`.' ) );
				}
				$title      = str_replace( $edit['find'], $edit['replace'], $title );
				$compiled[] = array( 'is_any_count' => true ) + $edit;
				continue;
			}
			if ( ! isset( $edit['block'] ) ) {
				if ( 'insert' !== $edit['action'] ) {
					return new WP_Error( 'invalid_edit', __( '`update` and `remove` need `block`.' ) );
				}
				$compiled[] = $edit;
				continue;
			}
			foreach ( $editor->find_blocks( $edit['block']['name'] ?? '', $edit['block']['text'] ?? '' ) as $ref ) {
				$compiled[] = array( 'insert' === $edit['action'] ? 'to' : 'ref' => $ref ) + array_diff_key( $edit, array( 'block' => true ) );
			}
		}
		$content = $compiled ? WP_Block_Markup::edit( $post->post_content, $compiled, $post->post_type ) : $post->post_content;
		if ( is_wp_error( $content ) ) {
			return $content;
		}
		if ( $title === $post->post_title && $content === $post->post_content ) {
			return null;
		}
		$summary = $editor->summarize( $compiled );
		return compact( 'title', 'content', 'summary' );
	}

	/**
	 * Returns the post, or one of its type if it is only a file, to ask how many revisions it keeps.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post Post.
	 * @return WP_Post Post.
	 */
	private static function get_saved_post( WP_Post $post ): WP_Post {
		return $post->ID ? $post : new WP_Post( (object) array( 'post_type' => $post->post_type ) );
	}

	/**
	 * Returns something short that is different for other content.
	 *
	 * @since 7.3.0
	 *
	 * @param string $title   Title.
	 * @param string $content Content.
	 * @return string Hash.
	 */
	private static function get_hash( string $title, string $content ): string {
		return md5( "{$title}\n{$content}" );
	}
}
