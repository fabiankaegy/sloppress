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
 * There are two steps, and each one is a run, because it can take longer than a request:
 *
 * 1. A dry run finds the items, and what each of them would be. It stores that as a plan, and changes nothing.
 * 2. The change does exactly that. An item that is not the same anymore as in the dry run is left alone.
 *
 * `core/change-undo` takes it back, as everything else that a run did.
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

	/**
	 * Start of the names of the transients with the plans.
	 *
	 * The ID of the run is not enough, because work inside of another run has none of its own.
	 *
	 * @since 7.3.0
	 */
	private const PLAN = 'content_change_';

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
		if ( WP_Run_Types_Registry::get_instance()->get( self::CHECK ) ) {
			// Some code runs `init` again, such as tests.
			return;
		}
		foreach ( array(
			self::CHECK  => array( __( 'Look for content to change' ), 'check' ),
			self::CHANGE => array( __( 'Change content' ), 'change' ),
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
			'core/content-blocks-update-many',
			array(
				'label'               => __( 'Make the Same Change to the Blocks of Many Content Items' ),
				'description'         => __( 'Makes the same change to the texts or blocks of many posts, pages, patterns, templates, or menus, up to 2000. Use this in place of `core/content-blocks-update` for more than about five items. First send `edits`, and `where` to have only some items. This is a dry run that changes nothing. It returns the items, examples, and a `check`. Look at the examples and at `other_items`, which are similar but would stay as they are. Then send only this `check` to make exactly this change. A person has to agree to it once. The answer has a `change`, which `core/change-undo` takes back. When something takes longer, the answer has a `run`: send only this until it is done. What belongs on every page goes into a template or template part, and not into each item.' ),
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
							// The person reads all of them before they agree.
							'maxItems'    => 10,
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
						'state'       => array(
							'type' => 'string',
							'enum' => array( 'working', 'checked', 'changed' ),
						),
						'run'         => array( 'type' => 'string' ),
						'progress'    => array( 'type' => 'object' ),
						'check'       => array( 'type' => 'string' ),
						'change'      => array(
							'type'        => 'string',
							'description' => __( 'ID for `core/change-undo`.' ),
						),
						'count'       => array(
							'type'        => 'integer',
							'description' => __( 'How many items this is about. The lists have only the first ones.' ),
						),
						'items'       => $names,
						'examples'    => $names,
						'other_items' => $names + array( 'description' => __( 'Items that stay as they are, with the reason.' ) ),
						'other_count' => array( 'type' => 'integer' ),
						'hint'        => array( 'type' => 'string' ),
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
		$steps = array_intersect_key( $input, array_flip( array( 'edits', 'check', 'run' ) ) );
		if ( 1 !== count( $steps ) || ( isset( $input['where'] ) && ! isset( $input['edits'] ) ) ) {
			return new WP_Error( 'invalid_input', __( 'Send either `edits`, with or without `where`, or only one of `check` and `run`.' ), array( 'status' => 400 ) );
		}

		if ( isset( $input['run'] ) ) {
			$run = wp_get_run( $input['run'] );
			if ( ! $run || ! in_array( $run->type, array( self::CHECK, self::CHANGE ), true ) ) {
				return self::get_unknown_error();
			}
		} elseif ( isset( $input['check'] ) ) {
			$plan = self::get_plan( $input['check'] );
			if ( ! $plan ) {
				return self::get_unknown_error();
			}
			if ( ! $plan['items'] ) {
				return self::describe( 'checked', $input['check'], $plan );
			}
			$question = self::get_question( $input );
			$answer   = is_wp_error( $question ) ? $question : wp_ask_person( $question );
			if ( is_wp_error( $answer ) ) {
				return $answer;
			}
			$run = wp_start_run(
				self::CHANGE,
				array(
					'check' => $input['check'],
					'edits' => $plan['edits'],
					'items' => $plan['items'],
				),
				// A client that sends it again gets the same one.
				array( 'key' => $input['check'] )
			);
			if ( ! is_wp_error( $run ) ) {
				set_transient( self::PLAN . $input['check'], array( 'change' => $run->get_change_id() ) + $plan, WEEK_IN_SECONDS );
			}
		} else {
			$run = wp_start_run(
				self::CHECK,
				array(
					'check' => wp_generate_uuid4(),
					'where' => $input['where'] ?? array(),
					'app'   => WP_Change_Log::get_app(),
				) + $steps
			);
		}
		return is_wp_error( $run ) ? $run : self::work( $run );
	}

	/**
	 * Works on a run for as long as an answer can take.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The run.
	 * @return array<string, mixed>|WP_Error Its result, or what an agent needs to go on with it.
	 */
	public static function work( WP_Run $run ) {
		// When another request works on it, this one waits, so that an agent does not have to ask every second.
		$end = microtime( true ) + self::MAX_SECONDS;
		while ( ! wp_work_on_run( $run, max( 1, $end - microtime( true ) ) )->is_over() && 'waiting' !== $run->state && microtime( true ) < $end - 1 ) {
			sleep( 1 );
		}
		if ( ! $run->is_over() ) {
			return array(
				'state' => 'working',
				'run'   => $run->id,
				'hint'  => __( 'This is not done yet. Send this `run` to go on. The site also goes on without that.' ),
			) + array_filter( array( 'progress' => array_intersect_key( (array) $run->get_progress(), array_flip( array( 'done', 'total' ) ) ) ) );
		}
		return 'canceled' === $run->state
			/* translators: %s: ID of a change. */
			? new WP_Error( 'change_canceled', sprintf( __( 'Somebody canceled this. What was changed before stays. `core/change-undo` with the ID %s takes it back.' ), $run->get_change_id() ), array( 'status' => 409 ) )
			: $run->result;
	}

	/**
	 * Returns the items that a call is going to change.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input Input of the ability.
	 * @return array<int, array<string, mixed>> The items of the plan. None for a dry run, or to go on with a change.
	 */
	public static function get_planned_items( $input ): array {
		return self::get_plan( ( (array) $input )['check'] ?? null )['items'] ?? array();
	}

	/**
	 * Returns the groups of abilities that items belong to. See wp_get_ability_groups().
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $items The items of a plan.
	 * @return string[] The names of the groups.
	 */
	public static function get_groups( array $items ): array {
		$types = array_column( $items, 'type' );
		return array_keys(
			array_filter(
				array(
					'content' => array_diff( $types, WP_Abilities_Design_Content::TYPES ),
					'design'  => array_intersect( $types, WP_Abilities_Design_Content::TYPES ),
				)
			)
		);
	}

	/**
	 * Returns the question to the person, before anything changes.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input Input of the ability.
	 * @return array<string, string>|WP_Error|null The arguments for wp_ask_person(), an error when the change can not be made,
	 *                                             or null when nothing is going to change.
	 */
	public static function get_question( $input ) {
		$id   = ( (array) $input )['check'] ?? null;
		$plan = self::get_plan( $id );
		if ( empty( $plan['items'] ) ) {
			return null;
		}
		if ( ! empty( wp_get_changes( $plan['change'] ?? 'none' )[0]['is_undone'] ) ) {
			return new WP_Error( 'change_undone', __( 'Somebody took this change back. To make it again, start with `edits`.' ), array( 'status' => 409 ) );
		}
		// The language can be another one than in the dry run, and longer.
		$question = WP_Content_Change_Question::get( $plan );
		return WP_Content_Change_Question::get_error( $question ) ?? array(
			'key'     => "content-blocks-update-many-$id",
			'message' => $question,
		);
	}

	/**
	 * Returns the plan that a dry run made.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $id ID of the plan.
	 * @return array<string, mixed>|null The plan, or null if the current user, or the app that asks, has none with this ID.
	 */
	private static function get_plan( $id ): ?array {
		$plan = wp_is_uuid( $id ) ? get_transient( self::PLAN . $id ) : false;
		$app  = WP_Change_Log::get_app();
		return is_array( $plan ) && get_current_user_id() === $plan['user'] && ( ! array_filter( $app ) || $app === $plan['app'] ) ? $plan : null;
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
	 * Describes a step for an agent, without the parts that it does not need.
	 *
	 * @since 7.3.0
	 *
	 * @param string               $state  State, see the output schema.
	 * @param string               $id     ID of the plan.
	 * @param array<string, mixed> $result The `items`, the `others` with a `reason`, and maybe `examples`.
	 * @return array<string, mixed> Output of the ability.
	 */
	private static function describe( string $state, string $id, array $result ): array {
		$names = static fn( array $items ): array => array_map(
			static fn( array $item ): array => array_intersect_key( $item, array_flip( array( 'type', 'id', 'title', 'reason' ) ) ),
			array_slice( array_values( $items ), 0, self::MAX_NAMES )
		);
		$hint  = '';
		if ( 'checked' === $state ) {
			$hint = $result['items'] ? __( 'Nothing is changed yet. Send only this `check` to make the change.' ) : __( 'Nothing would change. The text has to be exact. `core/content-blocks-query` finds where words are, and in which blocks.' );
		}
		return array(
			'state'       => $state,
			'check'       => $id,
			'count'       => count( $result['items'] ),
			'items'       => $names( $result['items'] ),
			'other_count' => count( $result['others'] ),
		) + array_filter(
			array(
				'change'      => $result['change'] ?? '',
				'examples'    => $result['examples'] ?? array(),
				'other_items' => $names( $result['others'] ),
				'hint'        => $hint,
			)
		);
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
			// Reads fewer items. The search only knows texts, and not the tags around them.
			$text            = $edits[0]['find'] ?? $edits[0]['block']['text'] ?? '';
			$where['search'] = str_contains( $text, '<' ) ? '' : html_entity_decode( $text, ENT_QUOTES | ENT_HTML5 );
		}
		$state = $run->saved ?? array(
			'after'    => '0:0',
			'items'    => array(),
			'others'   => array(),
			'examples' => array(),
			// For the question: which edits do something, and what they link to.
			'used'      => array(),
			'addresses' => array(),
			'found'     => array(
				'code'       => array(),
				'hosts'      => array(),
				'shortcodes' => array(),
			),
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
				$safety = null === $change ? null : WP_Ability_Content_Check::check_post( 'core/content-blocks-update-many', $post, $change['title'], $change['content'] );
				$error  = $safety ? $safety->get_error() : null;
				if ( $error ) {
					$state['others'][] = $item + array( 'reason' => $error->get_error_message() );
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
					'status' => $post->post_status,
					'before' => self::get_hash( $post->post_title, $post->post_content ),
					'after'  => self::get_hash( $change['title'], $change['content'] ),
				);
				$state['used']     += $change['used'];
				$state['found']     = $safety->get_found( $state['found'] );
				$state['addresses'] = WP_Content_Change_Question::add_addresses( $state['addresses'], $post->post_title . $post->post_content, $change['title'] . $change['content'] );
				if ( count( $state['examples'] ) < self::MAX_EXAMPLES ) {
					$diff = WP_Abilities_Content_Blocks::get_diff( $post->post_content, $change['content'] );
					if ( $change['title'] !== $post->post_title ) {
						$diff = trim( "-{$post->post_title}\n+{$change['title']}\n{$diff}" );
					}
					$state['examples'][] = $item + compact( 'diff' );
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
		$plan = $state + array(
			'edits' => $edits,
			'user'  => get_current_user_id(),
			'app'   => $run->input['app'],
		);
		$error = $plan['items'] ? WP_Content_Change_Question::get_error( WP_Content_Change_Question::get( $plan ) ) : null;
		if ( $error ) {
			return $error;
		}
		set_transient( self::PLAN . $run->input['check'], $plan, WEEK_IN_SECONDS );
		return self::describe( 'checked', $run->input['check'], $state );
	}

	/**
	 * Changes the items of a dry run. This is the callback of the change.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The run.
	 * @return array<string, mixed>|WP_Error Result, or an error when somebody has turned this off in the meantime.
	 */
	public static function change( WP_Run $run ) {
		// This runs again in each slice.
		if ( 'off' === _wp_get_ability_access_of_work( 'core/content-blocks-update-many', self::get_groups( $run->input['items'] ), array( 'change' ) ) ) {
			/* translators: %s: ID of a change. */
			return new WP_Error( 'ability_not_allowed', sprintf( __( 'Somebody has turned this off for apps and AI. What was changed before stays. `core/change-undo` with the ID %s takes it back.' ), $run->get_change_id() ), array( 'status' => 403 ) );
		}

		$edits  = $run->input['edits'];
		$result = self::for_each_item(
			$run,
			$run->input['items'],
			static function ( WP_Post $post, array $item ) use ( $edits ) {
				$hash = self::get_hash( $post->post_title, $post->post_content );
				if ( $hash === $item['after'] ) {
					// PHP stopped right after this item was saved.
					return array();
				}
				$has_changed = new WP_Error( 'content_changed', __( 'Somebody changed it after the dry run.' ) );
				if ( $hash !== $item['before'] ) {
					return $has_changed;
				}
				if ( $post->post_status !== $item['status'] ) {
					// The person has agreed to a change of a draft, for example, and not of something that everybody sees.
					return new WP_Error( 'content_changed', __( 'Somebody changed its status after the dry run, for example published it.' ) );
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
		return self::describe( 'changed', $run->input['check'], $result + array( 'change' => $run->get_change_id() ) );
	}

	/**
	 * Changes one item after another, and remembers where it is.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run   $run        The run.
	 * @param array[]  $items      Items.
	 * @param callable $get_change Gets the post and the item. Returns the change with `title`, `content`, and `summary`, and
	 *                             maybe the `excerpt` and `fields` by their meta key, an empty array if it is done already,
	 *                             or an error with the reason.
	 * @return array<string, mixed> The changed `items`, and the `others` with a reason.
	 */
	public static function for_each_item( WP_Run $run, array $items, callable $get_change ): array {
		WP_Block_Markup::load();
		$state = $run->saved ?? array(
			'next'   => 0,
			'items'  => array(),
			'others' => array(),
			// Items that another request changes right now.
			'later'  => array(),
			'until'  => 0,
			// What the current item becomes, when only this knows that.
			'saving' => array(),
		);
		while ( $state['next'] < count( $items ) || $state['later'] ) {
			if ( ! $run->has_time( 2 ) ) {
				$run->pause();
			}
			// Before the state changes, so that the next worker starts with the same item when PHP stops here.
			$set_saving = static function ( array $saving ) use ( $run, $state ): void {
				$run->save( compact( 'saving' ) + $state );
			};
			$is_first   = $state['next'] < count( $items );
			if ( ! $is_first && ! $state['until'] ) {
				// When PHP stops in the middle of an item, it stays locked for a minute, and so do a few others.
				$state['until'] = time() + 2 * MINUTE_IN_SECONDS;
			}
			$item  = $is_first ? $items[ $state['next']++ ] : array_shift( $state['later'] );
			// An item that PHP stopped at can still be locked, and is a later one then.
			$saving = $state['saving'] ? $state['saving'] : $item['saving'] ?? array();
			unset( $item['saving'] );
			$where = array( 'where' => $item );
			$error = WP_Abilities_Content_Blocks::run_alone( $where, static fn(): ?WP_Error => self::change_item( $where, $item, $get_change, $saving, $set_saving ), $is_first ? 0 : 1 );

			$state['saving'] = array();
			if ( ! $error ) {
				$state['items'][] = $item;
			} elseif ( 'content_in_use' === $error->get_error_code() && ( $is_first || time() < $state['until'] ) ) {
				$state['later'][] = $item + array_filter( array( 'saving' => $saving ) );
			} else {
				$state['others'][] = $item + array( 'reason' => implode( ' ', $error->get_error_messages() ) );
			}
			$run->save( $state );
			$run->append(
				'progress',
				array(
					'done'  => count( $state['items'] ) + count( $state['others'] ),
					'total' => count( $items ),
				)
			);
		}
		unset( $state['next'], $state['later'], $state['until'], $state['saving'] );
		return $state;
	}

	/**
	 * Changes one item.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $where      Input that selects the post.
	 * @param array<string, mixed> $item       The item.
	 * @param callable             $get_change See `for_each_item()`.
	 * @param array<string, mixed> $saving     What the item was going to be when PHP stopped, as a `hash` and the `fields`,
	 *                                         or an empty array.
	 * @param callable             $set_saving Remembers that for the next time.
	 * @return WP_Error|null Why it stays as it is, or null if it is changed.
	 */
	private static function change_item( array $where, array $item, callable $get_change, array $saving, callable $set_saving ): ?WP_Error {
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
		if ( $saving && self::get_hash( $post->post_title, $post->post_content . $post->post_excerpt ) === $saving['hash'] ) {
			$fields = array_map( static fn( string $key ) => get_post_meta( $post->ID, $key, true ), array_keys( $saving['fields'] ) );
			if ( array_values( $saving['fields'] ) === $fields ) {
				return null;
			}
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
			return new WP_Error( 'content_open', sprintf( __( '%s has it open in the editor.' ), $editor ) );
		}
		// People who save in the editor do not wait for this.
		$hash   = self::get_hash( $post->post_title, $post->post_content );
		$status = $post->post_status;
		if ( $post->ID ) {
			clean_post_cache( $post->ID );
		}
		$post = WP_Abilities_Content_Blocks::get_post( $where );
		if ( ! $post || $post->post_status !== $status || self::get_hash( $post->post_title, $post->post_content ) !== $hash ) {
			return new WP_Error( 'content_in_use', __( 'Somebody saved it at the same moment.' ) );
		}
		if ( ! isset( $item['after'] ) ) {
			$set_saving(
				array(
					'hash'   => self::get_hash( $change['title'], $change['content'] . ( $change['excerpt'] ?? $post->post_excerpt ) ),
					'fields' => $change['fields'] ?? array(),
				)
			);
		}
		$revision_id = WP_Abilities_Content_Blocks::save( $post, $change['content'], $change['summary'], $change['title'], $change['excerpt'] ?? null, $change['fields'] ?? array() );
		return is_wp_error( $revision_id ) ? $revision_id : null;
	}

	/**
	 * Returns what an item would be after the change, without saving it.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post  Post.
	 * @param array[] $edits The `edits` of the ability.
	 * @return array<string, mixed>|WP_Error|null The new `title` and `content`, a `summary`, and the indexes of the edits
	 *                                            that do something as the keys of `used`. Null if nothing would be
	 *                                            different, and an error if it does not work there.
	 */
	public static function get_change( WP_Post $post, array $edits ) {
		$editor   = new WP_Block_Markup_Editor( $post->post_content, $post->post_type );
		$title    = $post->post_title;
		$compiled = array();
		// The edits that do something, and the ones where only the editor knows that.
		$used     = array();
		$indexes  = array();
		foreach ( $edits as $index => $edit ) {
			if ( 'replace' === $edit['action'] ) {
				if ( ! isset( $edit['find'], $edit['replace'] ) ) {
					return new WP_Error( 'invalid_edit', __( '`replace` needs `find` and `replace`.' ) );
				}
				// A title has no formatting.
				$title = str_replace( $edit['find'], wp_strip_all_tags( $edit['replace'] ), $title, $count );
				if ( $count ) {
					$used[ $index ] = true;
				}
				$indexes[ count( $compiled ) ] = $index;
				$compiled[]                    = array( 'is_any_count' => true ) + $edit;
				continue;
			}
			if ( ! isset( $edit['block'] ) ) {
				if ( 'insert' !== $edit['action'] ) {
					return new WP_Error( 'invalid_edit', __( '`update` and `remove` need `block`.' ) );
				}
				$used[ $index ] = true;
				$compiled[]     = $edit;
				continue;
			}
			foreach ( $editor->find_blocks( $edit['block']['name'] ?? '', $edit['block']['text'] ?? '' ) as $ref ) {
				$used[ $index ] = true;
				$compiled[]     = array( 'insert' === $edit['action'] ? 'to' : 'ref' => $ref ) + array_diff_key( $edit, array( 'block' => true ) );
			}
		}
		$content = $post->post_content;
		if ( $compiled ) {
			$writer  = new WP_Block_Markup_Editor( $post->post_content, $post->post_type );
			$content = $writer->edit( $compiled );
			$used   += array_fill_keys( array_intersect_key( $indexes, $writer->get_replaced() ), true );
		}
		if ( is_wp_error( $content ) ) {
			return $content;
		}
		if ( $title === $post->post_title && $content === $post->post_content ) {
			return null;
		}
		if ( $title !== $post->post_title && array() !== WP_Removed_Html::find( $title, wp_kses( $title, 'title_save_pre' ) ) ) {
			// Parts that are harmless on their own can become a tag together.
			return new WP_Error( 'unsafe_html', __( 'The new title would have HTML that a title can not have.' ) );
		}
		$summary = $editor->summarize( $compiled );
		return compact( 'title', 'content', 'summary', 'used' );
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
