<?php
/**
 * Abilities API: WP_Abilities_Value_Update class
 *
 * @package WordPress
 * @subpackage Abilities_API
 * @since 7.3.0
 */

declare( strict_types = 1 );

/**
 * Registers the ability that changes a value everywhere, such as a price or a phone number.
 *
 * It looks for the value first, however it is written, and returns each place with its sentence. Then it changes the places
 * that somebody has chosen, and nothing else. Both are runs, because they can take longer than a request.
 *
 * `core/change-undo` takes the change back, as everything else that a run did.
 *
 * @since 7.3.0
 *
 * @access private
 *
 * @see WP_Value_Places
 */
final class WP_Abilities_Value_Update {

	/**
	 * Name of the ability.
	 *
	 * @since 7.3.0
	 */
	private const NAME = 'core/value-update';

	/**
	 * Names of the run types.
	 *
	 * @since 7.3.0
	 */
	private const FIND   = 'core/find-value';
	private const CHANGE = 'core/change-value';

	/**
	 * Start of the names of the transients with the places.
	 *
	 * @since 7.3.0
	 */
	private const PLACES = 'value_places_';

	/**
	 * How many places a value can have.
	 *
	 * @since 7.3.0
	 */
	private const MAX_PLACES = 3000;

	/**
	 * How many places an answer has, and how many items of the other lists.
	 *
	 * @since 7.3.0
	 */
	private const PER_ANSWER = 100;
	private const MAX_OTHERS = 20;

	/**
	 * How many posts are read at once.
	 *
	 * @since 7.3.0
	 */
	private const BATCH = 50;

	/**
	 * How long a value can be.
	 *
	 * @since 7.3.0
	 */
	private const MAX_LENGTH = 200;

	/**
	 * Registers the kinds of work.
	 *
	 * @since 7.3.0
	 */
	public static function register_run_types(): void {
		if ( WP_Run_Types_Registry::get_instance()->get( self::FIND ) ) {
			// Some code runs `init` again, such as tests.
			return;
		}
		foreach ( array(
			self::FIND   => array( __( 'Look for a value' ), 'find' ),
			self::CHANGE => array( __( 'Change a value' ), 'change' ),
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
		$list = array(
			'type'  => 'array',
			'items' => array( 'type' => 'object' ),
		);
		$ids  = array(
			'type'  => 'array',
			'items' => array( 'type' => 'string' ),
		);

		wp_register_ability(
			self::NAME,
			array(
				'label'               => __( 'Change a Value Everywhere' ),
				'description'         => __( 'Changes a price, a phone number, opening hours, an email address, or a name in all places of the site. It knows other ways to write the same value, such as €240 and 240,00 €, or +49 30 5550100 and 030 555 01 00 with its `tel:` link, and keeps the way of each place. First send only `find`. This changes nothing, and returns the places with their sentences, and a `check`. A place with a `reason` is not chosen, for example a quote. Then send the `check` with `replace`, and maybe with `also` and `leave_out`. A person has to agree once. The answer has a `change`, which `core/change-undo` takes back. `elsewhere` has what a person has to change. It does not see text in images and files, or an amount in other words, such as “two times 120 €”: say so. When something takes longer, the answer has a `run`: send only this until it is done.' ),
				'category'            => 'content',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'find'      => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => self::MAX_LENGTH,
							'description' => __( 'The value as it is now. An amount with its currency or unit, a phone number with its area code.' ),
						),
						'check'     => array(
							'type'        => 'string',
							'description' => __( 'The `check` of an answer. On its own, it returns the places again.' ),
						),
						'after'     => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => __( 'With `check`: the `after` of the last answer, for more places.' ),
						),
						'replace'   => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => self::MAX_LENGTH,
							'description' => __( 'With `check`: the new value, as plain text.' ),
						),
						'also'      => $ids + array( 'description' => __( 'IDs of places with a `reason` to change too.' ) ),
						'leave_out' => $ids + array( 'description' => __( 'IDs of places that stay as they are.' ) ),
						'fact'      => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 100,
							'description' => __( 'With `replace`: a name, such as “Price of the course”. This makes the new value a site fact, and the texts show it live. The next change is then one field for them. Titles, links, and texts that write it in another way can not do that, and only get the new value. `replace` can be the same value as before.' ),
						),
						'run'       => array(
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
						'state'           => array(
							'type' => 'string',
							'enum' => array( 'working', 'found', 'changed' ),
						),
						'run'             => array( 'type' => 'string' ),
						'progress'        => array( 'type' => 'object' ),
						'check'           => array( 'type' => 'string' ),
						'change'          => array(
							'type'        => 'string',
							'description' => __( 'ID for `core/change-undo`.' ),
						),
						'count'           => array(
							'type'        => 'integer',
							'description' => __( 'How many places there are, or how many were changed.' ),
						),
						'chosen'          => array(
							'type'        => 'integer',
							'description' => __( 'How many of them change without `also` and `leave_out`.' ),
						),
						'item_count'      => array( 'type' => 'integer' ),
						'items'           => $list + array( 'description' => __( 'Items with their `places`. `blocked` says why a place can not be changed here. `shown_in` says where a pattern or a template shows up.' ) ),
						'after'           => array( 'type' => 'integer' ),
						'elsewhere'       => $list + array( 'description' => __( 'Where the value is too, but only a person can change it.' ) ),
						'elsewhere_count' => array( 'type' => 'integer' ),
						'others'          => $list + array( 'description' => __( 'Items that stayed as they are, with the reason.' ) ),
						'other_count'     => array( 'type' => 'integer' ),
						'live'            => array(
							'type'        => 'integer',
							'description' => __( 'How many places show the site fact now.' ),
						),
						'hint'            => array( 'type' => 'string' ),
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
		$with_check = array_flip( array( 'after', 'replace', 'also', 'leave_out', 'fact' ) );
		if ( 1 !== count( array_diff_key( $input, $with_check ) ) || ( ! isset( $input['check'] ) && array_intersect_key( $input, $with_check ) ) ) {
			return new WP_Error( 'invalid_input', __( 'Send only `find`, only `run`, or `check` with what belongs to it.' ), array( 'status' => 400 ) );
		}
		if ( isset( $input['run'] ) ) {
			$run = wp_get_run( $input['run'] );
			return $run && in_array( $run->type, array( self::FIND, self::CHANGE ), true ) ? WP_Abilities_Many_Items::work( $run ) : self::get_unknown_error();
		}
		if ( isset( $input['find'] ) ) {
			WP_Block_Markup::load();
			$find  = self::clean( $input['find'] );
			$value = WP_Written_Value::parse( $find );
			if ( 'text' === $value->kind && mb_strlen( $find ) < 3 ) {
				return new WP_Error( 'value_too_short', __( 'This is too short to find only the right places. Send an amount with its currency or unit, a phone number with its area code, or more words.' ), array( 'status' => 400 ) );
			}
			$run = wp_start_run(
				self::FIND,
				array(
					'find'  => $find,
					'check' => wp_generate_uuid4(),
					'app'   => WP_Change_Log::get_app(),
				)
			);
			return is_wp_error( $run ) ? $run : WP_Abilities_Many_Items::work( $run );
		}

		$plan = self::get_plan( $input['check'] );
		if ( ! $plan ) {
			return self::get_unknown_error();
		}
		if ( ! isset( $input['replace'] ) ) {
			return self::describe( $input['check'], $plan, $input['after'] ?? 0 );
		}
		$change = self::get_change( $input );
		if ( is_wp_error( $change ) ) {
			return $change;
		}
		$answer = wp_ask_person( self::get_question( $input ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		// A client that sends it again gets the same one.
		$run = wp_start_run(
			self::CHANGE,
			$change,
			array(
				'key'   => $change['key'],
				// Somebody can take it back days later, and has to know which one it is.
				/* translators: 1: Old value. 2: New value. */
				'title' => sprintf( __( 'Changed “%1$s” to “%2$s”' ), $change['find'], $change['replace'] ),
			)
		);
		if ( is_wp_error( $run ) ) {
			return $run;
		}
		if ( $run->is_over() && ! empty( wp_get_changes( $run->get_change_id() )[0]['is_undone'] ) ) {
			return new WP_Error( 'change_undone', __( 'Somebody took this change back. To make it again, start with `find`.' ), array( 'status' => 409 ) );
		}
		return WP_Abilities_Many_Items::work( $run );
	}

	/**
	 * Turns a value into one line of text.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text Text.
	 * @return string Text.
	 */
	private static function clean( string $text ): string {
		return trim( (string) preg_replace( '/[\s\p{Z}]+/u', ' ', wp_check_invalid_utf8( $text, true ) ) );
	}

	/**
	 * Returns the places that a search has found.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $id ID of the search.
	 * @return array<string, mixed>|null The places, or null if the current user, or the app that asks, has none with this ID.
	 */
	private static function get_plan( $id ): ?array {
		$plan = wp_is_uuid( $id ) ? get_transient( self::PLACES . $id ) : false;
		$app  = WP_Change_Log::get_app();
		return is_array( $plan ) && get_current_user_id() === $plan['user'] && ( ! array_filter( $app ) || $app === $plan['app'] ) ? $plan : null;
	}

	/**
	 * Returns all places that only a person can change, for a screen. The answer of the ability has only the first ones.
	 *
	 * @since 7.3.0
	 *
	 * @param string $check ID of the search.
	 * @return array[]|null Each with a `title` and a `reason`, and maybe `type`, `id` and `status`, or null if the current user
	 *                      has no such search.
	 */
	public static function get_elsewhere( string $check ): ?array {
		return self::get_plan( $check )['elsewhere'] ?? null;
	}

	/**
	 * Returns the error for a search that does not exist.
	 *
	 * @since 7.3.0
	 *
	 * @return WP_Error Error.
	 */
	private static function get_unknown_error(): WP_Error {
		return new WP_Error( 'change_not_found', __( 'There is no such search or change of yours, or it is more than a week old. Start again with `find`.' ), array( 'status' => 404 ) );
	}

	/**
	 * Returns what a call is going to change.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input Input of the ability.
	 * @return array<string, mixed>|WP_Error|null The input for the run, with the chosen `items`. An error if the change can not
	 *                                            be made, or null if this call changes nothing.
	 */
	public static function get_change( $input ) {
		$input = json_decode( (string) wp_json_encode( $input ), true );
		$plan  = is_array( $input ) && is_string( $input['replace'] ?? null ) ? self::get_plan( $input['check'] ?? null ) : null;
		if ( ! $plan ) {
			return null;
		}
		WP_Block_Markup::load();
		$new  = self::clean( $input['replace'] );
		$fact = self::clean( $input['fact'] ?? '' );
		if ( '' === $new || preg_match( '/[<>\[\]\p{C}]|:\/\//u', $new . $fact ) ) {
			return new WP_Error( 'invalid_value', __( 'The new value has to be one line of plain text, without HTML, shortcodes, and addresses of pages.' ), array( 'status' => 400 ) );
		}
		if ( $new === $plan['find'] && '' === $fact ) {
			return new WP_Error( 'same_value', __( 'The new value is the same as the old one.' ), array( 'status' => 400 ) );
		}
		if ( '' !== $fact && ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'facts_not_allowed', __( 'You are not allowed to add a site fact. Leave `fact` out.' ), array( 'status' => 403 ) );
		}
		foreach ( '' === $fact ? array() : wp_get_site_facts() as $known ) {
			if ( ! $known['removed'] && mb_strtolower( $known['label'] ) === mb_strtolower( $fact ) && ! in_array( $known['value'], array( $new, $plan['find'] ), true ) ) {
				/* translators: 1: Name of a site fact. 2: Its value. */
				return new WP_Error( 'fact_exists', sprintf( __( 'There is a site fact “%1$s” already, and its value is “%2$s”. Use another name.' ), $known['label'], $known['value'] ), array( 'status' => 409 ) );
			}
		}

		$also   = array_flip( $input['also'] ?? array() );
		$out    = array_flip( $input['leave_out'] ?? array() );
		$known  = array();
		$items  = array();
		$count  = 0;
		$forms  = array();
		$value  = WP_Written_Value::parse( $plan['find'] );
		$new    = WP_Written_Value::parse( $new );
		$urls   = 0;
		$titles = array();
		foreach ( $plan['items'] as $item ) {
			$ids = array();
			foreach ( $item['places'] as $place ) {
				$id           = $place['id'];
				$known[ $id ] = true;
				if ( isset( $also[ $id ] ) && '' !== $place['blocked'] ) {
					/* translators: 1: ID of a place. 2: Why it can not be changed. */
					return new WP_Error( 'place_blocked', sprintf( __( 'The place %1$s can not be changed: %2$s' ), $id, $place['blocked'] ), array( 'status' => 400 ) );
				}
				if ( '' !== $place['blocked'] || isset( $out[ $id ] ) || ( '' !== $place['reason'] && ! isset( $also[ $id ] ) ) ) {
					continue;
				}
				$ids[] = $id;
				$urls += (int) $place['has_link'];

				$forms[ $place['written'] ] = $value->convert( $place['written'], $new );
			}
			if ( $ids ) {
				$items[] = array_intersect_key( $item, array_flip( array( 'type', 'id', 'title', 'status' ) ) ) + array( 'places' => $ids );
				$count  += count( $ids );
			}
		}
		$unknown = array_diff_key( $also + $out, $known );
		if ( $unknown ) {
			/* translators: %s: IDs of places. */
			return new WP_Error( 'unknown_place', sprintf( __( 'There is no place with this ID: %s.' ), implode( ', ', array_slice( array_keys( $unknown ), 0, 10 ) ) ), array( 'status' => 400 ) );
		}
		foreach ( '' === $fact ? array() : wp_get_site_facts() as $key => $known_fact ) {
			if ( ! $known_fact['removed'] && mb_strtolower( $known_fact['label'] ) === mb_strtolower( $fact ) && $known_fact['value'] !== $new->text && ! wp_list_filter(
				$items,
				array(
					'type' => 'site_fact',
					'id'   => (string) $key,
				)
			) ) {
				/* translators: %s: Name of a site fact. */
				return new WP_Error( 'fact_left_out', sprintf( __( 'The site fact “%s” is not chosen, so it can not change. Choose it, or use another name.' ), $known_fact['label'] ), array( 'status' => 400 ) );
			}
		}
		if ( ! $items ) {
			return new WP_Error( 'no_places', __( 'No place is chosen, so there is nothing to change.' ), array( 'status' => 400 ) );
		}
		if ( $urls && $value->kind !== $new->kind ) {
			return new WP_Error( 'other_kind', __( 'Links lead to the old value, so the new one has to be of the same kind: a phone number, or an email address.' ), array( 'status' => 400 ) );
		}
		$change = array(
			'find'    => $plan['find'],
			'replace' => $new->text,
			'fact'    => $fact,
			'check'   => $input['check'],
			'items'   => $items,
		);
		return array( 'key' => md5( (string) wp_json_encode( $change ) ) ) + $change + compact( 'count', 'forms' );
	}

	/**
	 * Returns the groups of abilities that a change belongs to. See wp_get_ability_groups().
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $change See get_change().
	 * @return string[] The names of the groups.
	 */
	public static function get_groups( array $change ): array {
		$has_facts = '' !== $change['fact'] || in_array( 'site_fact', array_column( $change['items'], 'type' ), true );
		$items     = array_filter( $change['items'], static fn( array $item ): bool => 'site_fact' !== $item['type'] );
		return array_merge( WP_Abilities_Many_Items::get_groups( $items ), $has_facts ? array( 'settings' ) : array() );
	}

	/**
	 * Returns the question to the person, before anything changes.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input Input of the ability.
	 * @return array<string, string>|WP_Error|null The arguments for wp_ask_person(), an error when the change can not be made,
	 *                                             or null when this call changes nothing.
	 */
	public static function get_question( $input ) {
		$change = self::get_change( $input );
		if ( ! is_array( $change ) ) {
			return $change;
		}
		$quote  = array( 'WP_Content_Change_Question', 'quote' );
		$counts = array_count_values( array_column( $change['items'], 'type' ) );
		$types  = array();
		foreach ( $counts as $type => $count ) {
			$types[] = ( 'site_fact' === $type ? __( 'Site facts' ) : get_post_type_object( $type )->labels->name ?? $type ) . ': ' . number_format_i18n( $count );
		}
		$posts = wp_list_filter( $change['items'], array( 'type' => 'site_fact' ), 'NOT' );
		$text  = sprintf(
			/* translators: 1: Old value, such as "240 €". 2: New value. 3: Number of places. 4: Where they are, such as "Pages: 7, Posts: 3". */
			_n( 'Change %1$s to %2$s in %3$s place (%4$s)?', 'Change %1$s to %2$s in %3$s places (%4$s)?', $change['count'] ),
			$quote( $change['find'] ),
			$quote( $change['replace'] ),
			number_format_i18n( $change['count'] ),
			implode( ', ', $types )
		);
		if ( $posts ) {
			$text .= ' ' . WP_Content_Change_Question::describe_status( count( $posts ), count( wp_list_filter( $posts, array( 'status' => 'publish' ) ) ) );
		}
		$forms = array();
		foreach ( array_diff_key( $change['forms'], array( $change['find'] => true ) ) as $old => $new ) {
			/* translators: 1: Old text. 2: New text. */
			$forms[] = sprintf( __( '%1$s becomes %2$s.' ), $quote( (string) $old ), $quote( $new ) );
		}
		$text .= rtrim( ' ' . implode( ' ', $forms ) );
		if ( '' !== $change['fact'] ) {
			/* translators: %s: Name of a site fact. */
			$text .= ' ' . sprintf( __( 'The new value becomes the site fact %s. Texts that have it in the same form and without a link show it from there.' ), $quote( $change['fact'] ) );
		}
		$titles = array_map( static fn( array $item ): string => $quote( WP_Content_Change_Question::shorten( $item['title'] ) ), array_slice( $change['items'], 0, 3 ) );
		$text  .= ' ' . sprintf(
			/* translators: %s: Titles of posts. */
			count( $change['items'] ) > 3 ? __( 'Some of the items are %s.' ) : __( 'It is in %s.' ),
			implode( ', ', $titles )
		);
		return WP_Content_Change_Question::get_error( $text ) ?? array(
			'key'     => "value-update-{$change['key']}",
			'message' => $text,
		);
	}

	/**
	 * Describes the places for an agent, or a screen.
	 *
	 * @since 7.3.0
	 *
	 * @param string               $id    ID of the search.
	 * @param array<string, mixed> $plan  The places.
	 * @param int                  $after How many items to leave out.
	 * @return array<string, mixed> Output of the ability.
	 */
	private static function describe( string $id, array $plan, int $after ): array {
		$reasons = WP_Value_Places::get_reasons();
		$items   = array();
		$shown   = 0;
		$next    = $after;
		foreach ( array_slice( $plan['items'], $after ) as $item ) {
			if ( $shown && $shown + count( $item['places'] ) > self::PER_ANSWER ) {
				break;
			}
			++$next;
			$shown += count( $item['places'] );
			foreach ( $item['places'] as $index => $place ) {
				$place['reason'] = $reasons[ $place['reason'] ] ?? '';
				if ( '' !== $place['blocked'] ) {
					unset( $place['reason'] );
				}
				// A value can also be at the start of its sentence.
				$item['places'][ $index ] = array_filter( $place, static fn( $value ): bool => $value || 0 === $value );
			}
			if ( in_array( $item['type'], array( 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation' ), true ) ) {
				$uses = wp_get_uses( $item['type'], $item['id'] );

				$item['shown_in'] = $uses['message'] ?? '';
			}
			$items[] = array_filter( $item );
		}
		$places = array_merge( array(), ...array_column( $plan['items'], 'places' ) );
		$chosen = count( array_filter( $places, static fn( array $place ): bool => '' === $place['reason'] && '' === $place['blocked'] ) );
		return array(
			'state'      => 'found',
			'check'      => $id,
			'count'      => count( $places ),
			'chosen'     => $chosen,
			'item_count' => count( $plan['items'] ),
			'items'      => $items,
			'hint'       => $places
				? __( 'Nothing is changed yet. Send this `check` with `replace` to change the places that have no `reason`.' )
				: __( 'The value is in no text of this site that you can edit. It can be in an image, or somebody wrote it in other words. `core/content-blocks-query` finds words.' ),
		) + array_filter(
			array(
				'after'           => $next < count( $plan['items'] ) ? $next : 0,
				'elsewhere'       => array_slice( $plan['elsewhere'], 0, self::MAX_OTHERS ),
				'elsewhere_count' => count( $plan['elsewhere'] ),
			)
		);
	}

	/**
	 * Finds the places. This is the callback of the search.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The run.
	 * @return array<string, mixed>|WP_Error Result.
	 */
	public static function find( WP_Run $run ) {
		WP_Block_Markup::load();
		$value  = WP_Written_Value::parse( $run->input['find'] );
		$places = new WP_Value_Places( $value );
		// What was true when somebody wrote it.
		$has_time = in_array( $value->kind, array( 'amount', 'hours' ), true );
		$types    = array_values( array_filter( WP_Abilities_Content_Blocks::get_post_types(), static fn( string $type ): bool => current_user_can( get_post_type_object( $type )->cap->edit_posts ) ) );
		$state    = $run->saved;
		if ( ! $state ) {
			$state = array(
				// The ID of the last post, or null after all of them.
				'after'     => PHP_INT_MAX,
				'done'      => 0,
				'count'     => 0,
				'items'     => self::find_in_facts( $value ),
				'elsewhere' => array(),
			);
			// There are only a few dozen of these, and many are not in the database.
			foreach ( WP_Abilities_Design_Content::get_all( $types ) as $post ) {
				$state = self::add_post( $state, $post, $places, $has_time );
			}
		}
		while ( null !== $state['after'] ) {
			$posts = self::query( $value, WP_Abilities_Design_Content::without_templates( $types ), $state['after'] );
			foreach ( $posts as $post ) {
				$state          = self::add_post( $state, WP_Block_Footnotes::join_post( $post ), $places, $has_time );
				$state['after'] = $post->ID;
				if ( $state['count'] > self::MAX_PLACES ) {
					/* translators: %s: Number of places. */
					return new WP_Error( 'too_many_places', sprintf( __( 'This is in more than %s places. Look for more words, so that it is only about one thing.' ), number_format_i18n( self::MAX_PLACES ) ), array( 'status' => 400 ) );
				}
			}
			$state['done'] += count( $posts );
			if ( count( $posts ) < self::BATCH ) {
				$state['after'] = null;
			}
			$run->save( $state );
			$run->append( 'progress', array( 'done' => $state['done'] ) );
			if ( null !== $state['after'] && ! $run->has_time( 2 ) ) {
				$run->pause();
			}
		}
		$plan = array(
			'find'      => $value->text,
			'items'     => $state['items'],
			'elsewhere' => array_merge( $state['elsewhere'], self::find_elsewhere( $value, $types ) ),
			'user'      => get_current_user_id(),
			'app'       => $run->input['app'],
		);
		set_transient( self::PLACES . $run->input['check'], $plan, WEEK_IN_SECONDS );
		return self::describe( $run->input['check'], $plan, 0 );
	}

	/**
	 * Adds the places of a post.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $state    State of the search.
	 * @param WP_Post              $post     Post, which can be one without an ID for a file.
	 * @param WP_Value_Places      $places   Finds the places.
	 * @param bool                 $has_time Whether the value is about a time, such as a price. A phone number is not.
	 * @return array<string, mixed> The new state.
	 */
	private static function add_post( array $state, WP_Post $post, WP_Value_Places $places, bool $has_time ): array {
		$found = array_values( $places->find( $post ) );
		if ( ! $found ) {
			return $state;
		}
		$item = array(
			'type'   => $post->post_type,
			'id'     => WP_Abilities_Design_Content::get_id( $post ),
			'title'  => $post->post_title,
			'status' => $post->post_status,
		);
		if ( ! WP_Abilities_Design_Content::can_edit( $post ) ) {
			if ( ! $post->ID || ( '' === $post->post_password && is_post_publicly_viewable( $post ) && $places->find( self::get_visible( $post ) ) ) ) {
				$state['elsewhere'][] = $item + array( 'reason' => __( 'You are not allowed to edit it.' ) );
			}
			return $state;
		}
		$reason = in_array( $post->post_status, array( 'draft', 'pending' ), true ) ? 'draft' : '';
		if ( 'post' === $post->post_type && $has_time && '' === $reason && strtotime( $post->post_date_gmt . ' UTC' ) < time() - YEAR_IN_SECONDS ) {
			$reason = 'old';
		}
		foreach ( $found as $index => $place ) {
			$found[ $index ]['reason'] = '' === $place['reason'] ? $reason : $place['reason'];
		}
		$state['items'][] = $item + array( 'places' => $found );
		$state['count']  += count( $found );
		return $state;
	}

	/**
	 * Returns a post with only the texts that every visitor sees: no hidden blocks, no attributes of blocks, and nothing that
	 * PHP of a plugin can hide, such as a text for members in a shortcode.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post Post.
	 * @return WP_Post Post without an ID.
	 */
	private static function get_visible( WP_Post $post ): WP_Post {
		$get_html           = static function ( array $blocks ) use ( &$get_html ): string {
			$html = '';
			foreach ( $blocks as $block ) {
				$name = (string) $block['blockName'];
				$type = WP_Block_Type_Registry::get_instance()->get_registered( $name );
				if ( isset( $block['attrs']['metadata']['blockVisibility'] ) || ( $type && $type->is_dynamic() && ! str_starts_with( $name, 'core/' ) ) ) {
					continue;
				}
				$inner = $block['innerBlocks'];
				foreach ( $block['innerContent'] as $part ) {
					$html .= $part ?? $get_html( array( array_shift( $inner ) ) );
				}
			}
			return $html;
		};
		$copy               = clone $post;
		$copy->ID           = 0;
		$copy->post_content = strip_shortcodes( $get_html( parse_blocks( $post->post_content ) ) );
		return $copy;
	}

	/**
	 * Finds the value in the site facts. Each of them is one place, no matter how many texts show it.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Written_Value $value The value.
	 * @return array[] Items.
	 */
	private static function find_in_facts( WP_Written_Value $value ): array {
		$items = array();
		foreach ( wp_get_site_facts() as $key => $fact ) {
			$places = array();
			foreach ( $value->find( $fact['value'] ) as $index => $found ) {
				$places[] = array(
					'id'       => 'v' . substr( md5( "site_fact $key {$fact['value']} $index" ), 0, 9 ),
					'where'    => 'site_fact',
					'written'  => $found['written'],
					'sentence' => $fact['value'],
					'position' => WP_Value_Places::count_characters( substr( $fact['value'], 0, $found['start'] ) ),
					'before'   => $fact['label'],
					'has_link' => false,
					'reason'   => $found['doubt'],
					'blocked'  => current_user_can( 'manage_options' ) ? '' : __( 'You are not allowed to change site facts.' ),
				);
			}
			if ( $places ) {
				$items[] = array(
					'type'   => 'site_fact',
					'id'     => (string) $key,
					'title'  => $fact['label'],
					'status' => 'publish',
					'places' => $places,
				);
			}
		}
		return $items;
	}

	/**
	 * Returns the next posts that might have the value.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param WP_Written_Value $value  The value.
	 * @param string[]         $types  Post types.
	 * @param int              $before Only posts with a lower ID.
	 * @return WP_Post[] Posts, the newest first.
	 */
	private static function query( WP_Written_Value $value, array $types, int $before ): array {
		global $wpdb;

		if ( ! $types ) {
			return array();
		}
		$query  = new WP_Query();
		$keys   = array_merge( array( WP_Block_Footnotes::META_KEY ), ...array_map( static fn( string $type ): array => array_keys( WP_Value_Places::get_fields( $type ) ), $types ) );
		$filter = static function ( string $where, WP_Query $current ) use ( $wpdb, $query, $value, $before, $keys ): string {
			if ( $current !== $query ) {
				return $where;
			}
			$sql = array();
			foreach ( array( 'post_title', 'post_excerpt', 'post_content' ) as $column ) {
				$sql[] = self::get_sql( "{$wpdb->posts}.{$column}", $value );
			}
			$names = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The names are placeholders.
			$sql[]  = $wpdb->prepare( "EXISTS ( SELECT 1 FROM {$wpdb->postmeta} fields WHERE fields.post_id = {$wpdb->posts}.ID AND fields.meta_key IN ( $names ) AND ", $keys ) . self::get_sql( 'fields.meta_value', $value ) . ' )';
			$where .= ' AND ( ' . implode( ' OR ', $sql ) . ' )';
			return $where . $wpdb->prepare( " AND {$wpdb->posts}.ID < %d", $before );
		};
		add_filter( 'posts_where', $filter, 10, 2 );
		$posts = $query->query(
			array(
				'post_type'              => $types,
				// Not the trash.
				'post_status'            => 'any',
				'posts_per_page'         => self::BATCH,
				'orderby'                => 'ID',
				'order'                  => 'DESC',
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);
		remove_filter( 'posts_where', $filter );
		return $posts;
	}

	/**
	 * Returns the SQL that is true for a column that might have the value.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string           $column Column.
	 * @param WP_Written_Value $value  The value.
	 * @return string SQL.
	 */
	private static function get_sql( string $column, WP_Written_Value $value ): string {
		global $wpdb;

		$conditions = array();
		foreach ( $value->get_parts_to_search() as $parts ) {
			$pattern = '%' . implode( '%', array_map( array( $wpdb, 'esc_like' ), $parts ) ) . '%';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The name of a column.
			$conditions[] = $wpdb->prepare( "$column LIKE %s", $pattern );
		}
		return '( ' . implode( ' OR ', $conditions ) . ' )';
	}

	/**
	 * Finds the value where only a person can change it.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param WP_Written_Value $value The value.
	 * @param string[]         $types Post types that were searched.
	 * @return array[] List of `type`, `id`, `title` and `reason`.
	 */
	private static function find_elsewhere( WP_Written_Value $value, array $types ): array {
		global $wpdb;

		$has    = static function ( ...$texts ) use ( $value ): bool {
			foreach ( $texts as $text ) {
				// Data of a plugin can have anything around the value.
				$text = preg_replace( array( '~</?(?:a|b|em|i|span|strong)\b[^>]*>~i', '~<[^>]*>~' ), array( '', ' ' ), is_string( $text ) ? $text : '' );
				$text = html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5 );
				if ( array_filter( $value->find( $text ), static fn( array $found ): bool => 'no_unit' !== $found['doubt'] ) ) {
					return true;
				}
			}
			return false;
		};
		$found  = array();
		$others = array_diff( get_post_types( array( 'show_ui' => true ) ), $types, WP_Abilities_Design_Content::TYPES );
		foreach ( self::query( $value, array_values( $others ), PHP_INT_MAX ) as $post ) {
			if ( current_user_can( 'edit_post', $post->ID ) && $has( $post->post_title, $post->post_excerpt, $post->post_content ) ) {
				$found[] = array(
					'type'   => $post->post_type,
					'id'     => $post->ID,
					'title'  => $post->post_title,
					'reason' => __( 'Only a person can change this type of content.' ),
				);
			}
		}

		// Fields of plugins. Nobody knows what depends on them.
		$known = array_merge( array( '_wp_attachment_metadata', WP_Block_Footnotes::META_KEY ), ...array_map( static fn( string $type ): array => array_keys( WP_Value_Places::get_fields( $type ) ), $types ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- See get_sql().
		$rows = $wpdb->get_results( "SELECT meta.post_id, meta.meta_key, meta.meta_value FROM {$wpdb->postmeta} meta JOIN {$wpdb->posts} posts ON posts.ID = meta.post_id WHERE posts.post_type NOT IN ( 'revision', 'wp_change' ) AND posts.post_status NOT IN ( 'trash', 'auto-draft' ) AND " . self::get_sql( 'meta.meta_value', $value ) . ' LIMIT 500' );
		foreach ( $rows as $row ) {
			if ( in_array( $row->meta_key, $known, true ) || str_starts_with( $row->meta_key, '_oembed_' ) || ! $has( $row->meta_value ) || ! current_user_can( 'edit_post', (int) $row->post_id ) ) {
				continue;
			}
			$post = get_post( (int) $row->post_id );
			// The search must not tell what is in a field that this person can not see. Nobody can edit the hidden fields of
			// a plugin, but administrators should know that the value is there.
			$is_registered = registered_meta_key_exists( 'post', $row->meta_key ) || registered_meta_key_exists( 'post', $row->meta_key, $post->post_type );
			if ( ! current_user_can( 'edit_post_meta', $post->ID, $row->meta_key ) && ( $is_registered || ! current_user_can( 'manage_options' ) ) ) {
				continue;
			}
			$found[] = array(
				'type'   => $post->post_type,
				'id'     => $post->ID,
				'title'  => $post->post_title,
				/* translators: %s: Name of a custom field. */
				'reason' => sprintf( __( 'It is in the custom field “%s”.' ), $row->meta_key ),
			);
		}

		if ( current_user_can( 'edit_theme_options' ) ) {
			foreach ( array( 'blogname', 'blogdescription' ) as $name ) {
				if ( $has( get_option( $name ) ) ) {
					$found[] = array(
						'type'   => 'setting',
						'id'     => $name,
						'title'  => 'blogname' === $name ? __( 'Site Title' ) : __( 'Tagline' ),
						'reason' => __( 'It is in the settings of the site.' ),
					);
				}
			}
			foreach ( array_merge( array(), ...array_values( array_diff_key( (array) get_option( 'sidebars_widgets', array() ), array_flip( array( 'wp_inactive_widgets', 'array_version' ) ) ) ) ) as $widget ) {
				list( $base, $number ) = array( _get_widget_id_base( $widget ), (int) substr( strrchr( $widget, '-' ), 1 ) );
				$texts                 = array();
				$data                  = (array) ( get_option( "widget_$base", array() )[ $number ] ?? array() );
				array_walk_recursive(
					$data,
					static function ( $text ) use ( &$texts ): void {
						$texts[] = $text;
					}
				);
				if ( $has( ...$texts ) ) {
					$found[] = array(
						'type'   => 'widget',
						'id'     => $widget,
						'title'  => is_string( $data['title'] ?? null ) ? $data['title'] : '',
						'reason' => __( 'It is in a widget.' ),
					);
				}
			}
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- See get_sql().
		foreach ( $wpdb->get_results( "SELECT term_id, taxonomy, description FROM {$wpdb->term_taxonomy} terms WHERE " . self::get_sql( 'terms.description', $value ) . ' LIMIT 500' ) as $row ) {
			if ( taxonomy_exists( $row->taxonomy ) && $has( $row->description ) && current_user_can( 'edit_term', (int) $row->term_id ) ) {
				$found[] = array(
					'type'   => $row->taxonomy,
					'id'     => (int) $row->term_id,
					'title'  => get_term( (int) $row->term_id )->name,
					'reason' => __( 'It is in the description.' ),
				);
			}
		}
		return $found;
	}

	/**
	 * Changes the chosen places. This is the callback of the change.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The run.
	 * @return array<string, mixed>|WP_Error Result, or an error when somebody has turned this off in the meantime.
	 */
	public static function change( WP_Run $run ) {
		$change = $run->input;
		// This runs again in each slice.
		if ( 'off' === _wp_get_ability_access_of_work( self::NAME, self::get_groups( $change ), array( 'change' ) ) ) {
			/* translators: %s: ID of a change. */
			return new WP_Error( 'ability_not_allowed', sprintf( __( 'Somebody has turned this off for apps and AI. What was changed before stays. `core/change-undo` with the ID %s takes it back.' ), $run->get_change_id() ), array( 'status' => 403 ) );
		}
		WP_Block_Markup::load();
		$value  = WP_Written_Value::parse( $change['find'] );
		$new    = WP_Written_Value::parse( $change['replace'] );
		$places = new WP_Value_Places( $value );
		$facts  = wp_list_filter( $change['items'], array( 'type' => 'site_fact' ) );
		$items  = array_values( array_diff_key( $change['items'], $facts ) );
		// Before the texts that show it.
		$fact = '' === $change['fact'] ? '' : self::get_fact( $change['fact'], $new->text, $value );

		$summary = $run->title;
		$result  = WP_Abilities_Many_Items::for_each_item(
			$run,
			$items,
			static function ( WP_Post $post, array $item ) use ( $places, $new, $fact, $summary ) {
				if ( $post->post_status !== $item['status'] ) {
					// The person has agreed to a change of a draft, for example, and not of something that everybody sees.
					return new WP_Error( 'content_changed', __( 'Somebody changed its status after the search, for example published it.' ) );
				}
				$texts = $places->change( $post, $new, $item['places'], $fact );
				if ( is_wp_error( $texts ) ) {
					return $texts;
				}
				$fields = array_diff_assoc( $texts['fields'], array_map( static fn( string $key ) => get_post_meta( $post->ID, $key, true ), array_combine( array_keys( $texts['fields'] ), array_keys( $texts['fields'] ) ) ) );
				if ( ! $fields && $texts['title'] === $post->post_title && $texts['excerpt'] === $post->post_excerpt && $texts['content'] === $post->post_content ) {
					return new WP_Error( 'not_live', __( 'A title, a link, and the text of an image can not show a site fact.' ) );
				}
				return array( 'fields' => $fields ) + $texts + compact( 'summary' );
			}
		);
		foreach ( $facts as $item ) {
			$error = self::change_fact( $item, $value, $new );
			if ( $error ) {
				$result['others'][] = $item + array( 'reason' => $error->get_error_message() );
			} else {
				$result['items'][] = $item;
			}
		}

		$count = count( array_merge( array(), ...array_column( $result['items'], 'places' ) ) );
		$names = static fn( array $items ): array => array_map(
			static fn( array $item ): array => array_intersect_key( $item, array_flip( array( 'type', 'id', 'title', 'reason' ) ) ),
			array_slice( array_values( $items ), 0, self::MAX_OTHERS )
		);
		return array(
			'state'      => 'changed',
			'check'      => $change['check'],
			'change'     => $run->get_change_id(),
			'count'      => $count,
			'item_count' => count( $result['items'] ),
			'items'      => $names( $result['items'] ),
		) + array_filter(
			array(
				'others'      => $names( $result['others'] ),
				'other_count' => count( $result['others'] ),
				'live'        => '' === $fact ? 0 : self::count_live( $result['items'], $fact ),
				'hint'        => '' === $fact && $count > 2 && ! $facts && current_user_can( 'manage_options' ) ? __( 'Offer the person to make this a site fact, so that the next change is one field at Settings → Site facts: `find` the new value, and then send the `check` with the same value as `replace`, and a name as `fact`.' ) : '',
			)
		);
	}

	/**
	 * Counts the places that show a site fact in some items.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $items Items.
	 * @param string  $key   Key of the fact.
	 * @return int Number.
	 */
	private static function count_live( array $items, string $key ): int {
		$count = 0;
		foreach ( wp_list_filter( $items, array( 'type' => 'site_fact' ), 'NOT' ) as $item ) {
			$post   = WP_Abilities_Content_Blocks::get_post( array( 'where' => $item ) );
			$count += substr_count( stripslashes( $post->post_content ?? '' ), 'data-key="' . esc_attr( $key ) . '"' );
		}
		return $count;
	}

	/**
	 * Returns the key of a site fact with a name, and creates it if there is none.
	 *
	 * @since 7.3.0
	 *
	 * @param string           $label Name.
	 * @param string           $text  Value.
	 * @param WP_Written_Value $old   The value before the change, which a fact with this name can still have.
	 * @return string Key.
	 */
	private static function get_fact( string $label, string $text, WP_Written_Value $old ): string {
		foreach ( wp_get_site_facts() as $key => $fact ) {
			if ( ! $fact['removed'] && mb_strtolower( $fact['label'] ) === mb_strtolower( $label ) && in_array( $fact['value'], array( $text, $old->text ), true ) ) {
				if ( $fact['value'] !== $text ) {
					wp_save_site_fact( $label, $text, (string) $key );
				}
				return (string) $key;
			}
		}
		return wp_save_site_fact( $label, $text );
	}

	/**
	 * Changes the value of a site fact.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $item  The item.
	 * @param WP_Written_Value     $value The old value.
	 * @param WP_Written_Value     $new   The new one.
	 * @return WP_Error|null Why it stays as it is, or null if it is changed.
	 */
	private static function change_fact( array $item, WP_Written_Value $value, WP_Written_Value $new ): ?WP_Error {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'facts_not_allowed', __( 'You are not allowed to change site facts.' ) );
		}
		$facts = wp_get_site_facts();
		$fact  = $facts[ $item['id'] ] ?? null;
		$text  = $fact['value'] ?? '';
		foreach ( array_reverse( self::find_in_facts( $value ) ) as $found ) {
			if ( $found['id'] !== $item['id'] || array_diff( $item['places'], array_column( $found['places'], 'id' ) ) ) {
				continue;
			}
			$all = $value->find( $text );
			foreach ( array_reverse( array_keys( $all ) ) as $index ) {
				if ( in_array( $found['places'][ $index ]['id'], $item['places'], true ) ) {
					$text = substr_replace( $text, $value->convert( $all[ $index ]['written'], $new ), $all[ $index ]['start'], strlen( $all[ $index ]['written'] ) );
				}
			}
			$facts[ $item['id'] ]['value'] = $text;
			update_option( 'site_facts', $facts );
			return null;
		}
		// PHP can have stopped right after it was changed.
		return $fact && $new->find( $text ) && ! $value->find( $text ) ? null : new WP_Error( 'content_changed', __( 'Somebody changed it after the search.' ) );
	}
}
