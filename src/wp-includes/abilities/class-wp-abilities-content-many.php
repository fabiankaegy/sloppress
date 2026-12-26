<?php
/**
 * Abilities API: WP_Abilities_Content_Many class.
 *
 * @package WordPress
 * @subpackage Abilities_API
 * @since 7.3.0
 */

declare( strict_types = 1 );

/**
 * Registers the abilities for work that can take longer than a request.
 *
 * `core/content-update-many` makes the same change to many items, and returns a run (see wp_start_run()). Any ability can
 * do that. `core/run-get` is for agents in apps that do not know about such work: it waits for the end of a run.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Abilities_Content_Many {

	/**
	 * How many items one call can change.
	 *
	 * @since 7.3.0
	 * @var int
	 */
	private const MAX_ITEMS = 500;

	/**
	 * How long `core/run-get` waits, in seconds. Agents pay for each call, but apps end one that takes too long.
	 *
	 * @since 7.3.0
	 * @var int
	 */
	private const WAIT = 20;

	/**
	 * Registers the abilities.
	 *
	 * Must run on the `wp_abilities_api_init` hook.
	 *
	 * @since 7.3.0
	 */
	public function register(): void {
		$post_types = array_values( array_diff( get_post_types( array( 'show_in_abilities' => true ) ), array( 'attachment' ) ) );
		if ( ! $post_types ) {
			return;
		}
		$terms = array(
			'type'                 => 'object',
			'description'          => __( 'IDs of terms, by the name of their taxonomy, such as `{"category":[3]}`.' ),
			'minProperties'        => 1,
			'additionalProperties' => array(
				'type'     => 'array',
				'minItems' => 1,
				'items'    => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
			),
		);

		wp_register_ability(
			'core/content-update-many',
			array(
				'label'               => __( 'Update Many Content Items' ),
				'description'         => __( 'Makes the same change to up to 500 content items of one type: their status, author, parent, or terms. Use it instead of many calls of `core/content-update`. The person agrees once to all of it. Returns how many changed, and why others did not.' ),
				'category'            => 'content',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'where', 'data' ),
					'properties'           => array(
						'where' => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'required'             => array( 'type', 'ids' ),
							'properties'           => array(
								'type' => array(
									'type' => 'string',
									'enum' => $post_types,
								),
								'ids'  => array(
									'type'        => 'array',
									'description' => __( 'The items, from `core/content-query`.' ),
									'minItems'    => 1,
									'maxItems'    => self::MAX_ITEMS,
									'uniqueItems' => true,
									'items'       => array(
										'type'    => 'integer',
										'minimum' => 1,
									),
								),
							),
						),
						'data'  => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'minProperties'        => 1,
							'properties'           => array(
								'status'      => array(
									'type' => 'string',
									'enum' => array_values( get_post_stati( array( 'internal' => false ) ) ),
								),
								'author'      => array(
									'type'                 => 'object',
									'additionalProperties' => false,
									'required'             => array( 'id' ),
									'properties'           => array(
										'id' => array(
											'type'    => 'integer',
											'minimum' => 1,
										),
									),
								),
								'parent'      => array(
									'type'        => 'integer',
									'minimum'     => 0,
									'description' => __( 'The ID of the parent, or 0 for none.' ),
								),
								'addTerms'    => $terms,
								'removeTerms' => $terms,
							),
						),
					),
				),
				'execute_callback'    => array( self::class, 'start' ),
				'permission_callback' => array( self::class, 'check_permission_to_start' ),
				// It asks on its own, and says exactly what is going to change.
				'needs_person'        => false,
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'      => true,
					'keywords'    => array( 'bulk', 'all', 'batch', 'category', 'tag', 'publish', 'author' ),
				),
			)
		);

		wp_register_ability(
			'core/run-get',
			array(
				'label'               => __( 'Get the State of Long Work' ),
				'description'         => __( 'Waits for work that another ability started and that is not over yet, for some seconds. Returns its result, or how far it is.' ),
				'category'            => 'site',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'id' ),
					'properties'           => array(
						'id' => array(
							'type'        => 'string',
							'format'      => 'uuid',
							'description' => __( 'The ID of the run.' ),
						),
					),
				),
				'execute_callback'    => array( self::class, 'wait' ),
				'permission_callback' => 'is_user_logged_in',
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'      => true,
				),
			)
		);
	}

	/**
	 * Registers the work, which goes on in requests that know nothing about abilities.
	 *
	 * @since 7.3.0
	 */
	public static function register_run_type(): void {
		// The `init` action can run more than once.
		if ( WP_Run_Types_Registry::get_instance()->get( 'core/content-update-many' ) ) {
			return;
		}
		wp_register_run_type(
			'core/content-update-many',
			array(
				'label'               => __( 'Update Many Content Items' ),
				'permission_callback' => array( self::class, 'check_permission' ),
				'callback'            => array( self::class, 'work' ),
			)
		);
	}

	/**
	 * Checks if the user can edit content of the type. Each item is checked when it changes.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input Input of the ability.
	 * @return bool Whether they can.
	 */
	public static function check_permission( $input ): bool {
		$type = get_post_type_object( is_array( $input ) ? $input['where']['type'] ?? '' : '' );
		return $type && $type->show_in_abilities && current_user_can( $type->cap->edit_posts );
	}

	/**
	 * Checks if the user can start the work, and if the app can go on with it later.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input Input of the ability.
	 * @return bool|WP_Error Whether they can, or why the app can not.
	 */
	public static function check_permission_to_start( $input ) {
		$is_allowed = self::check_permission( $input );
		if ( $is_allowed && array_any( wp_get_ability_callers(), '_wp_is_ability_caller_unknown' ) ) {
			// Each item would fail later, after a person has agreed.
			return new WP_Error( 'ability_not_allowed', __( 'WordPress does not know how this app logs in, so it can not go on with this work later. Change the items one by one with `core/content-update`.' ), array( 'status' => 403 ) );
		}
		return $is_allowed;
	}

	/**
	 * Asks the person, and starts the work.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input Input of the ability.
	 * @return WP_Run|WP_Error The work, or an error.
	 */
	public static function start( array $input ) {
		$question = self::get_question_before( $input );
		if ( is_wp_error( $question ) ) {
			return $question;
		}
		$answer = wp_ask_person( $question );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		return wp_start_run( 'core/content-update-many', self::add_versions( $input ) );
	}

	/**
	 * Adds what the items are now, when the status changes.
	 *
	 * The person agrees to this, and not to what somebody writes into them after that.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input Input of the ability.
	 * @return array<string, mixed> The input for the run.
	 */
	private static function add_versions( array $input ): array {
		$ids = $input['where']['ids'];
		if ( isset( $input['data']['status'] ) ) {
			_prime_post_caches( $ids, false, true );
			$input['versions'] = array_map( array( self::class, 'get_version' ), $ids );
		}
		return $input;
	}

	/**
	 * Returns the question to the person, before anything starts.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input Input of the ability.
	 * @return array<string, mixed>|WP_Error The arguments for wp_ask_person(), or why it can not work.
	 */
	public static function get_question_before( array $input ) {
		$changes = self::describe_changes( $input['where']['type'], $input['data'] );
		if ( is_wp_error( $changes ) ) {
			return $changes;
		}
		$input  = self::add_versions( $input );
		$ids    = $input['where']['ids'];
		$type   = get_post_type_object( $input['where']['type'] );
		$titles = array();
		foreach ( array_slice( $ids, 0, 3 ) as $id ) {
			if ( current_user_can( 'read_post', $id ) ) {
				/* translators: %s: Title of a post. */
				$titles[] = sprintf( __( '“%s”' ), _wp_shorten_for_question( wp_specialchars_decode( get_the_title( $id ), ENT_QUOTES ) ) );
			}
		}
		if ( count( $ids ) > count( $titles ) ) {
			$titles[] = '…';
		}
		return array(
			'key'     => 'content-update-many-' . md5( (string) wp_json_encode( $input ) ),
			// What changes comes first, because an app can cut off the end.
			'message' => sprintf(
				/* translators: 1: Number of items. 2: Type of the items, such as "Posts". 3: The changes, such as "Status: Draft". 4: Titles of the items. */
				__( 'Change %1$s items (%2$s)? %3$s. They are: %4$s' ),
				number_format_i18n( count( $ids ) ),
				$type->labels->name,
				implode( '. ', $changes ),
				implode( ', ', $titles )
			),
			'url'     => admin_url( 'edit.php?post_type=' . $type->name ),
		);
	}

	/**
	 * Returns a short text that is only the same for the same content of an item.
	 *
	 * The status is not in it, so that an item can get the same change twice.
	 *
	 * @since 7.3.0
	 *
	 * @param int $id ID of the item.
	 * @return string The text.
	 */
	private static function get_version( int $id ): string {
		$post = get_post( $id );
		return $post ? substr( hash( 'sha256', (string) wp_json_encode( array( $post->post_title, $post->post_content, $post->post_excerpt, $post->post_password, get_post_meta( $id, '_thumbnail_id', true ) ) ) ), 0, 16 ) : '';
	}

	/**
	 * Says what changes, for the person who decides. Finds what can not work for any item before anybody is asked.
	 *
	 * @since 7.3.0
	 *
	 * @param string               $post_type Name of the post type.
	 * @param array<string, mixed> $data      The changes.
	 * @return string[]|WP_Error The changes, or an error.
	 */
	private static function describe_changes( string $post_type, array $data ) {
		$texts = array();
		if ( isset( $data['status'] ) ) {
			/* translators: %s: Status of a post, such as "Draft". */
			$texts[] = sprintf( __( 'Status: %s' ), get_post_status_object( $data['status'] )->label );
		}
		if ( isset( $data['author'] ) ) {
			$user = get_userdata( $data['author']['id'] );
			/* translators: %s: Name of a person. */
			$texts[] = sprintf( __( 'Author: %s' ), _wp_shorten_for_question( $user ? $user->display_name : $data['author']['id'] ) );
		}
		if ( isset( $data['parent'] ) ) {
			/* translators: %s: Title of a page. */
			$texts[] = sprintf( __( 'Parent: %s' ), $data['parent'] ? _wp_shorten_for_question( wp_specialchars_decode( get_the_title( $data['parent'] ), ENT_QUOTES ) ) : __( 'None' ) );
		}
		foreach ( array( 'addTerms', 'removeTerms' ) as $key ) {
			foreach ( $data[ $key ] ?? array() as $name => $ids ) {
				$taxonomy = is_object_in_taxonomy( $post_type, (string) $name ) ? get_taxonomy( (string) $name ) : null;
				if ( ! $taxonomy || ! $taxonomy->show_in_rest ) {
					/* translators: 1: Name of a taxonomy. 2: Name of a post type. */
					return new WP_Error( 'content_invalid_taxonomy', sprintf( __( 'Nothing changed: there is no taxonomy "%1$s" for the type "%2$s".' ), $name, $post_type ), array( 'status' => 400 ) );
				}
				if ( ! current_user_can( $taxonomy->cap->assign_terms ) ) {
					return new WP_Error( 'content_forbidden_taxonomy', __( 'Sorry, you are not allowed to assign these terms.' ), array( 'status' => 403 ) );
				}
				$names = array();
				foreach ( $ids as $id ) {
					$term = get_term( $id, $taxonomy->name );
					if ( ! $term instanceof WP_Term ) {
						/* translators: 1: ID of a term. 2: Name of a taxonomy. */
						return new WP_Error( 'content_invalid_term', sprintf( __( 'Nothing changed: there is no term %1$d in the taxonomy "%2$s".' ), $id, $name ), array( 'status' => 400 ) );
					}
					$names[] = _wp_shorten_for_question( wp_specialchars_decode( $term->name, ENT_QUOTES ) );
				}
				$texts[] = sprintf(
					/* translators: 1: Name of a taxonomy, such as "Categories". 2: Names of terms. */
					'addTerms' === $key ? __( 'Add %1$s: %2$s' ) : __( 'Remove %1$s: %2$s' ),
					$taxonomy->labels->name,
					implode( ', ', $names )
				);
			}
		}
		return $texts;
	}

	/**
	 * Changes the items, for as long as there is time.
	 *
	 * An item can get the same change twice when PHP stops in the middle, which makes no difference.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The work.
	 * @return array<string, mixed> How many changed, and which ones did not.
	 */
	public static function work( WP_Run $run ): array {
		$input = $run->input;
		$ids   = $input['where']['ids'];
		$total = count( $ids );
		$saved = $run->saved ?? array(
			'done'   => 0,
			'failed' => array(),
		);
		while ( $saved['done'] < $total ) {
			if ( ! $run->has_time() ) {
				$run->save( $saved );
				$run->pause();
			}
			$id     = $ids[ $saved['done'] ];
			$result = isset( $input['versions'] ) && self::get_version( $id ) !== $input['versions'][ $saved['done'] ]
				? new WP_Error( 'content_changed', __( 'Somebody changed it after the person agreed. Look at it, and ask again.' ) )
				: self::update( $input['where']['type'], $id, $input['data'] );
			if ( is_wp_error( $result ) ) {
				$saved['failed'][] = array(
					'id'  => $id,
					'why' => implode( ' ', $result->get_error_messages() ),
				);
			}
			++$saved['done'];
			if ( 0 === $saved['done'] % 10 || $saved['done'] === $total ) {
				$run->save( $saved );
				$run->append(
					'progress',
					array(
						'done'  => $saved['done'],
						'total' => $total,
					)
				);
			}
		}
		return array(
			'changed' => $total - count( $saved['failed'] ),
			'failed'  => $saved['failed'],
		);
	}

	/**
	 * Changes one item, with all checks that the ability for one has.
	 *
	 * @since 7.3.0
	 *
	 * @param string               $type The post type.
	 * @param int                  $id   ID of the item.
	 * @param array<string, mixed> $data The changes.
	 * @return true|WP_Error True, or why it did not work.
	 */
	private static function update( string $type, int $id, array $data ) {
		$where  = array(
			'type' => $type,
			'id'   => $id,
		);
		$post   = get_post( $id );
		$fields = array_diff_key( $data, array_flip( array( 'addTerms', 'removeTerms' ) ) );
		if ( ! $post || $type !== $post->post_type || ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'content_not_found', __( 'There is no such item, or you are not allowed to edit it.' ) );
		}
		if ( $fields ) {
			$ability = wp_get_ability( 'core/content-update' );
			$input   = $ability->prepare_input(
				array(
					'where'  => $where,
					'data'   => $fields,
					'fields' => array( 'id' ),
				)
			);
			// The person has agreed to this change of all items before the work started, so nobody asks for each one.
			$result = is_wp_error( $input ) ? $input : WP_Ability_Approval::execute( $ability, $input );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		// The ability for one item has no terms, so nothing else notices when somebody has made another choice after the yes.
		$name    = 'core/content-update-many';
		$effects = wp_get_ability( $name )->get_effects( array( 'where' => array( 'ids' => array( $id ) ) ) );
		if ( ! in_array( _wp_get_ability_access_of_work( $name, array( 'content' ), $effects ), array( 'allow', 'ask' ), true ) ) {
			return new WP_Error( 'ability_not_allowed', __( 'Somebody has turned this off for apps and AI. What was changed before stays.' ), array( 'status' => 403 ) );
		}
		foreach ( array( 'addTerms', 'removeTerms' ) as $key ) {
			foreach ( $data[ $key ] ?? array() as $taxonomy => $terms ) {
				if ( ! current_user_can( get_taxonomy( $taxonomy )->cap->assign_terms ) ) {
					return new WP_Error( 'content_forbidden_taxonomy', __( 'Sorry, you are not allowed to assign these terms.' ) );
				}
				$result = 'addTerms' === $key ? wp_set_object_terms( $id, $terms, $taxonomy, true ) : wp_remove_object_terms( $id, $terms, $taxonomy );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
			}
		}
		return true;
	}

	/**
	 * Waits for a run, and asks the person what it wants to know.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input Input of the ability.
	 * @return WP_Run|WP_Error The run, or an error.
	 */
	public static function wait( array $input ) {
		$run = wp_get_run( $input['id'] );
		if ( ! $run ) {
			return new WP_Error( 'run_not_found', __( 'There is no such work. It may be over for more than a week, or it belongs to someone else.' ), array( 'status' => 404 ) );
		}
		foreach ( self::get_questions_for_app( $run ) as $name => $question ) {
			$answer = wp_ask_person( array( 'key' => "run-$run->id-$name" ) + self::get_question( $question ) );
			if ( is_wp_error( $answer ) && 'person_declined' !== $answer->get_error_code() ) {
				return $answer;
			}
			self::answer( $run, (string) $name, is_wp_error( $answer ) ? null : $answer );
		}
		return wp_work_on_run( $run, self::WAIT );
	}

	/**
	 * Returns the open questions that an app can pass on to the person.
	 *
	 * Some are only for somebody who is logged in to the site, because an agent must not agree to its own work.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The run.
	 * @return array<string, array<string, mixed>> The questions, by name.
	 */
	public static function get_questions_for_app( WP_Run $run ): array {
		return array_filter(
			$run->get_questions(),
			static fn( $question, $name ) => empty( $question['is_for_person'] ) && ! str_starts_with( $name, 'session:' ),
			ARRAY_FILTER_USE_BOTH
		);
	}

	/**
	 * Returns a question of a run in the format of wp_ask_person().
	 *
	 * People agree or not to a yes or no, and fill in a form for everything else.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $question The question.
	 * @return array<string, mixed> The arguments `message`, `fields` and `required`.
	 */
	public static function get_question( array $question ): array {
		$schema = $question['schema'] ?? array( 'type' => 'boolean' );
		if ( 'boolean' === ( $schema['type'] ?? '' ) ) {
			$fields = array();
		} elseif ( 'object' === ( $schema['type'] ?? '' ) ) {
			$fields   = $schema['properties'] ?? array();
			$required = $schema['required'] ?? array();
		} else {
			$fields   = array( 'answer' => $schema );
			$required = array( 'answer' );
		}
		return array(
			'message'  => $question['message'],
			'fields'   => $fields,
			'required' => $required ?? array(),
		);
	}

	/**
	 * Gives a run the answer of the person.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run                    $run    The run.
	 * @param string                    $name   Name of the question.
	 * @param array<string, mixed>|null $answer What the person filled in, or null when they said no.
	 * @return true|WP_Error True, or why it does not count.
	 */
	public static function answer( WP_Run $run, string $name, ?array $answer ) {
		$question = self::get_questions_for_app( $run )[ $name ] ?? null;
		if ( ! $question ) {
			return true;
		}
		$type = $question['schema']['type'] ?? 'boolean';
		if ( 'boolean' === $type ) {
			return $run->answer( $name, null !== $answer );
		}
		if ( null === $answer ) {
			return $run->cancel();
		}
		return $run->answer( $name, 'object' === $type ? $answer : $answer['answer'] ?? null );
	}
}
