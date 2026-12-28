<?php
/**
 * Runs: WP_Conversation class
 *
 * @package WordPress
 * @subpackage Runs
 * @since 7.3.0
 */

use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\ModelMessage;
use WordPress\AiClient\Messages\DTO\UserMessage;

/**
 * A conversation: a chain of runs, one for each thing that a person says after an answer.
 *
 * Such a run is a turn. The ID of the conversation is the one of its first turn. So limits, questions and undoing are the
 * ones of a run, and a conversation in which nothing happens has no open run.
 *
 * Next to the events of all runs, a turn has these:
 *
 * - `said`: what the person added while the turn worked.
 * - `heard`: up to which number the model has got that, and before which of its answers.
 * - `closed`: the turn takes nothing more. What the person says after it is the next turn.
 * - `delivered`: before which answer the model has got what came of a question.
 * - `did`: a call of an ability is over, with what it was about, and what the model has seen in it.
 * - `proposal`: the ID of a change that waits for a decision.
 * - `forgets`: how many turns were too much for the model.
 *
 * @since 7.3.0
 * @access private
 */
final class WP_Conversation {

	/**
	 * Types of events that stay after the end of a turn. Everything else can have what a tool returned.
	 *
	 * @since 7.3.0
	 */
	const KEPT_EVENTS = array( 'said', 'heard', 'delivered', 'closed', 'did', 'proposal', 'forgets', 'text', 'question', 'answer', 'change', 'completed', 'failed', 'canceled' );

	/**
	 * What the parts of a run are called in which the model of the conversation answers.
	 *
	 * @since 7.3.0
	 */
	const ANSWER = '/^agent(-short)?\/model-\d+(-\d+)?$/';

	/**
	 * How long one message can be, in characters.
	 *
	 * @since 7.3.0
	 */
	const MAX_LENGTH = 20000;

	/**
	 * How many objects one turn remembers.
	 *
	 * @since 7.3.0
	 */
	const MAX_SEEN = 2000;

	/**
	 * Says something, in a new conversation or in one that is there.
	 *
	 * @since 7.3.0
	 *
	 * @see wp_say_in_conversation()
	 *
	 * @param string               $text What the person says.
	 * @param array<string, mixed> $args See wp_say_in_conversation().
	 * @return array{ run: WP_Run, is_new: bool }|WP_Error The turn, and whether this started it.
	 */
	public static function say( string $text, array $args ) {
		$text    = trim( wp_check_invalid_utf8( $text ) );
		$goes_on = ! empty( $args['go_on'] );
		$id      = $args['conversation'] ?? null;
		$key     = isset( $args['key'] ) ? md5( (string) $args['key'] ) : '';

		if ( ! WP_Run_Owner::is_person() ) {
			return new WP_Error( 'conversation_needs_person', __( 'Only somebody who is logged in with a browser can do this.' ), array( 'status' => 403 ) );
		}
		if ( '' === $text && ( ! $goes_on || null === $id ) ) {
			return new WP_Error( 'conversation_empty', __( 'There is no text.' ), array( 'status' => 400 ) );
		}
		if ( mb_strlen( $text ) > self::MAX_LENGTH ) {
			/* translators: %s: Number of characters. */
			return new WP_Error( 'conversation_too_long', sprintf( __( 'This is too long. At most %s characters are possible.' ), number_format_i18n( self::MAX_LENGTH ) ), array( 'status' => 413 ) );
		}

		$input = array(
			'said'    => $text,
			'context' => self::check_context( (array) ( $args['context'] ?? array() ) ),
			'key'     => $key,
		);
		if ( null === $id ) {
			$run = self::start( $args['type'] ?? 'core/assistant', $input, null, 1, $args );
			return is_wp_error( $run ) ? $run : array(
				'run'    => $run,
				'is_new' => true,
			);
		}

		// Each round is for somebody else who was faster: the worker that ends the turn, or the same person in another tab.
		for ( $attempt = 0; $attempt < 50; $attempt++ ) {
			if ( $attempt ) {
				usleep( random_int( 1000, 20000 ) );
			}
			$run = self::get_newest_turn( $id );
			if ( ! $run ) {
				return self::get_unknown_error();
			}

			$before = '' === $key ? null : self::find_by_key( $id, $key );
			if ( $before ) {
				// PHP can have died after it was stored.
				self::wake_up( $before );
				return array(
					'run'    => $before,
					'is_new' => ( $before->input['key'] ?? '' ) === $key,
				);
			}

			// The number first. When the worker closes the turn after it, there is a newer one, and nothing gets written.
			$last = WP_Run_Store::get_last_number( $run->id );
			if ( ! $run->is_over() && ! WP_Run_Store::get_events( $run->id, 0, 1, array( 'closed' ) ) ) {
				if ( $goes_on && '' === $text ) {
					return new WP_Error( 'conversation_works', __( 'This is not over yet.' ), array( 'status' => 409 ) );
				}
				if ( ! WP_Run_Store::append( $run->id, 'said', $input, null, '', $last ) ) {
					continue;
				}
				$run->refresh();
				if ( ! $run->is_over() ) {
					self::wake_up( $run );
					return array(
						'run'    => $run,
						'is_new' => false,
					);
				}
				// It has failed or was stopped at this moment. The next turn has everything that nobody has heard.
				$input['said'] = '';
			}

			$new = self::start( $run->type, $input, $id, $run->turn + 1, $args );
			if ( ! is_wp_error( $new ) || 'run_not_stored' !== $new->get_error_code() ) {
				return is_wp_error( $new ) ? $new : array(
					'run'    => $new,
					'is_new' => true,
				);
			}
			// Somebody else has started the turn with this number.
			$input['said'] = $text;
		}
		return new WP_Error( 'conversation_busy', __( 'This did not arrive, because too much happens at the same time. Try again.' ), array( 'status' => 503 ) );
	}

	/**
	 * Lets a turn go on that waits for an answer, because the person has said something in place of it.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The turn.
	 */
	private static function wake_up( WP_Run $run ): void {
		if ( 'waiting' === $run->state && WP_Run_Store::change_state( $run->id, array( 'waiting' ), 'queued' ) ) {
			WP_Run_Store::want( $run->id );
			WP_Run_Worker::expect_at_end();
			$run->refresh();
		}
	}

	/**
	 * Starts a turn.
	 *
	 * @since 7.3.0
	 *
	 * @param string               $type  Name of the run type.
	 * @param array<string, mixed> $input What the person said.
	 * @param string|null          $id    ID of the conversation, or null for a new one.
	 * @param int                  $turn  Number of the turn.
	 * @param array<string, mixed> $args  See wp_say_in_conversation().
	 * @return WP_Run|WP_Error The turn.
	 */
	private static function start( string $type, array $input, ?string $id, int $turn, array $args ) {
		$registered = WP_Run_Types_Registry::get_instance()->get( $type );
		if ( ! $registered || ! $registered['is_conversation'] ) {
			return new WP_Error( 'conversation_unknown_type', __( 'There is no such assistant.' ), array( 'status' => 400 ) );
		}
		$run = wp_start_run(
			$type,
			$input,
			array(
				'title'        => self::make_title( $input['said'] ),
				'conversation' => array( $id, $turn ),
				'watched'      => ! empty( $args['watched'] ),
			) + ( null === $id && '' !== $input['key'] ? array( 'key' => 'conversation|' . $input['key'] ) : array() )
			+ ( isset( $args['time_limit'] ) ? array( 'time_limit' => $args['time_limit'] ) : array() )
		);
		if ( ! is_wp_error( $run ) && null !== $id && ! WP_Run_Store::get( $id ) ) {
			// Somebody has deleted the conversation at this moment.
			$run->end_by_cancel();
			WP_Run_Store::delete( array( $run->id ) );
			return self::get_unknown_error();
		}
		return $run;
	}

	/**
	 * Returns the error for a conversation that is not there, or not for this person. Nobody gets to know which.
	 *
	 * @since 7.3.0
	 */
	public static function get_unknown_error(): WP_Error {
		return new WP_Error( 'conversation_not_found', __( 'This conversation does not exist.' ), array( 'status' => 404 ) );
	}

	/**
	 * Makes a title from the first words.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text What the person said.
	 */
	private static function make_title( string $text ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		return mb_strlen( $text ) > 80 ? rtrim( mb_substr( $text, 0, 79 ) ) . '…' : $text;
	}

	/**
	 * Leaves only what is known about the place where the person was, and what they can edit.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $context What the browser said: `screen`, `type`, and `id`.
	 * @return array<string, mixed> What is true.
	 */
	private static function check_context( array $context ): array {
		$result = array();
		if ( is_string( $context['screen'] ?? null ) && '' !== sanitize_key( $context['screen'] ) ) {
			$result['screen'] = substr( sanitize_key( $context['screen'] ), 0, 60 );
		}
		$type = $context['type'] ?? null;
		$id   = $context['id'] ?? null;
		if ( is_string( $type ) && is_numeric( $id ) ) {
			$is_post = post_type_exists( $type ) && get_post_type( (int) $id ) === $type && current_user_can( 'edit_post', (int) $id );
			$is_term = ! $is_post && taxonomy_exists( $type ) && get_term( (int) $id, $type ) instanceof WP_Term && current_user_can( 'edit_term', (int) $id );
			if ( $is_post || $is_term ) {
				$result += array(
					'type' => $type,
					'id'   => (int) $id,
				);
			}
		}
		return $result;
	}

	/**
	 * Returns the turns of a conversation of the current user, the oldest first.
	 *
	 * @since 7.3.0
	 *
	 * @param string   $id     ID of the conversation.
	 * @param int|null $before Optional. Only those before this number.
	 * @param int      $limit  Optional. Highest number of turns, the newest ones.
	 * @return WP_Run[] The turns. None when it does not exist or belongs to somebody else.
	 */
	public static function get_turns( string $id, ?int $before = null, int $limit = PHP_INT_MAX ): array {
		$user_id = get_current_user_id();
		if ( ! $user_id || ! wp_is_uuid( $id ) || ! WP_Run_Owner::is_person() ) {
			return array();
		}
		return array_map( static fn( array $row ): WP_Run => new WP_Run( $row ), WP_Run_Store::get_turns( $id, $user_id, $before, $limit ) );
	}

	/**
	 * Returns the newest turn of a conversation of the current user.
	 *
	 * @since 7.3.0
	 *
	 * @param string $id ID of the conversation.
	 */
	public static function get_newest_turn( string $id ): ?WP_Run {
		return self::get_turns( $id, null, 1 )[0] ?? null;
	}

	/**
	 * Finds the turn that got a message with this key already.
	 *
	 * @since 7.3.0
	 *
	 * @param string $id  ID of the conversation.
	 * @param string $key The key.
	 */
	private static function find_by_key( string $id, string $key ): ?WP_Run {
		// The browser sends the same again after seconds, so it can only be in one of the last ones.
		foreach ( array_reverse( self::get_turns( $id, null, 3 ) ) as $run ) {
			$keys   = array_column( array_column( WP_Run_Store::get_events( $run->id, 0, PHP_INT_MAX, array( 'said' ) ), 'data' ), 'key' );
			$keys[] = $run->input['key'] ?? '';
			if ( in_array( $key, $keys, true ) ) {
				return $run;
			}
		}
		return null;
	}

	/**
	 * Returns a conversation of the current user for the interface.
	 *
	 * @since 7.3.0
	 *
	 * @param string      $id     ID of the conversation.
	 * @param string|null $before Optional. Only turns before this one.
	 * @param int         $limit  Optional. Highest number of turns.
	 * @return array<string, mixed>|null The conversation, or null.
	 */
	public static function get( string $id, ?string $before = null, int $limit = 20 ): ?array {
		$number = null;
		if ( null !== $before ) {
			$row    = wp_is_uuid( $before ) ? WP_Run_Store::get( $before ) : null;
			$number = $row && $row['conversation'] === $id ? (int) $row['turn'] : 0;
		}
		$turns  = self::get_turns( $id, $number, $limit + 1 );
		$newest = self::get_newest_turn( $id );
		if ( ! $newest ) {
			return null;
		}
		$has_more = count( $turns ) > $limit;
		$turns    = $has_more ? array_slice( $turns, 1 ) : $turns;

		return array(
			'id'    => $id,
			'title' => ( new WP_Run( WP_Run_Store::get( $id ) ) )->title,
			'state' => self::get_state( $newest->state ),
			'turns' => array_map( array( self::class, 'describe_turn' ), $turns ),
			'more'  => $has_more,
		);
	}

	/**
	 * Returns the state for the interface.
	 *
	 * @since 7.3.0
	 *
	 * @param string $state State of the run.
	 */
	public static function get_state( string $state ): string {
		return 'canceled' === $state ? 'stopped' : $state;
	}

	/**
	 * Describes a turn for the interface.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The turn.
	 * @return array<string, mixed> The turn.
	 */
	public static function describe_turn( WP_Run $run ): array {
		$events = array_map( array( WP_Run::class, 'hide_private' ), $run->get_events( 0, PHP_INT_MAX ) );
		$result = $run->is_over() ? $run->result : null;
		$items  = self::get_items( $events );
		$error  = is_wp_error( $result ) ? $result : null;

		return array(
			'id'      => $run->id,
			'said'    => (string) ( $run->input['said'] ?? '' ),
			'at'      => (int) strtotime( $run->created . ' UTC' ),
			'state'   => self::get_state( $run->state ),
			'last'    => $events ? end( $events )['seq'] : 0,
			'items'   => $items,
			'error'   => $error ? $error->get_error_message() : '',
			// The model wrote it. Whoever shows it has to say that.
			'missing' => $error ? (string) ( ( (array) $error->get_error_data() )['missing'] ?? '' ) : '',
			'forgets' => (int) ( array_column( array_column( wp_list_filter( $events, array( 'type' => 'forgets' ) ), 'data' ), 'count' )[0] ?? 0 ),
			'undo'    => array_filter( $items, static fn( array $item ): bool => 'change' === $item['type'] && 'propose' !== $item['action'] ) ? $run->get_change_id() : null,
		);
	}

	/**
	 * Makes what the interface shows from the events of a turn.
	 *
	 * The package `runs` does the same in JavaScript, for events that arrive live. Both have the same test.
	 *
	 * @since 7.3.0
	 *
	 * @param array<int, array<string, mixed>> $events The events.
	 * @return array<int, array<string, mixed>> The items, in the order in which it happened.
	 */
	public static function get_items( array $events ): array {
		$items = array();
		$order = array();
		$add   = static function ( string $key, int $seq, array $item ) use ( &$items, &$order ): void {
			$order[ $key ] ??= $seq;
			$items[ $key ]   = array_merge( $items[ $key ] ?? array(), $item );
		};

		foreach ( $events as $event ) {
			list( 'seq' => $seq, 'type' => $type, 'data' => $data, 'part' => $part ) = $event;
			if ( 'text' === $type && preg_match( self::ANSWER, $part ) ) {
				$text = $data['text'] ?? '';
				$key  = "text:$part";
				// At the end, one event has the whole text, and where it began.
				$is_whole = isset( $data['from'] );
				if ( $is_whole || '' !== $text ) {
					$add(
						$key,
						$is_whole ? $data['from'] : $seq,
						array(
							'type' => 'text',
							'id'   => $part,
							'text' => ( $is_whole ? '' : $items[ $key ]['text'] ?? '' ) . $text,
						)
					);
				}
			} elseif ( 'restart' === $type ) {
				unset( $items[ "text:$part" ], $order[ "text:$part" ] );
			} elseif ( 'said' === $type && '' !== $data['said'] ) {
				$add(
					"said:$seq",
					$seq,
					array(
						'type' => 'said',
						'id'   => $seq,
						'text' => $data['said'],
						'read' => false,
					)
				);
			} elseif ( 'heard' === $type ) {
				foreach ( $items as $key => $item ) {
					if ( 'said' === $item['type'] && $item['id'] <= $data['until'] ) {
						$items[ $key ]['read'] = true;
					}
				}
			} elseif ( ( 'progress' === $type || 'did' === $type ) && isset( $data['step'] ) ) {
				$add(
					"step:{$data['step']}",
					$seq,
					array(
						'type'   => 'step',
						'id'     => $data['step'],
						'label'  => $data['message'] ?? '',
						'object' => $data['object'] ?? null,
						'done'   => null,
						'total'  => null,
						'state'  => $data['state'] ?? 'working',
					)
				);
			} elseif ( 'progress' === $type && isset( $data['done'], $data['total'] ) ) {
				// From inside of an ability, such as "80 of 312".
				foreach ( $items as $key => $item ) {
					if ( 'step' === $item['type'] && 'working' === $item['state'] && ( $part === $item['id'] || str_starts_with( $part, "{$item['id']}/" ) || str_starts_with( $part, "{$item['id']}-" ) ) ) {
						$items[ $key ] = array(
							'done'  => (int) $data['done'],
							'total' => (int) $data['total'],
						) + $item;
					}
				}
			} elseif ( 'question' === $type && null === ( $items[ "question:{$data['name']}" ]['at'] ?? null ) ) {
				// It can come again when nothing else is left to do, at the same moment as its answer.
				$add(
					"question:{$data['name']}",
					$seq,
					array(
						'type'     => 'question',
						'id'       => $data['name'],
						'question' => $data['question'],
						'answer'   => null,
						'at'       => null,
					)
				);
			} elseif ( 'answer' === $type && isset( $items[ "question:{$data['name']}" ] ) && null === $items[ "question:{$data['name']}" ]['at'] ) {
				$items[ "question:{$data['name']}" ] = array(
					'answer' => $data['answer'],
					'at'     => (int) $event['time'],
				) + $items[ "question:{$data['name']}" ];
			} elseif ( 'change' === $type || 'proposal' === $type ) {
				$add(
					"change:$seq",
					$seq,
					array(
						'type'   => 'change',
						'id'     => $seq,
						'action' => 'proposal' === $type ? 'propose' : $data['action'],
						'object' => 'proposal' === $type ? array(
							'type' => 'change',
							'id'   => $data['id'],
						) : array_intersect_key(
							$data['object'],
							array(
								'type' => 1,
								'id'   => 1,
							)
						),
					)
				);
			}
		}

		uksort( $items, static fn( string $a, string $b ): int => $order[ $a ] <=> $order[ $b ] );
		return array_values( $items );
	}

	/**
	 * Returns the conversation for the model, up to what the person said in this turn.
	 *
	 * What tools returned in the turns before is gone. The model knows what it did, and can read it again.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run  The turn.
	 * @param int    $size Highest size of what came before, in bytes.
	 * @return array{ messages: Message[], forgets: int } The messages, and how many turns are left out.
	 */
	public static function get_messages( WP_Run $run, int $size ): array {
		$messages = array();
		$forgets  = 0;
		$turns    = WP_Run_Store::get_turns( $run->conversation, $run->user_id, $run->turn, PHP_INT_MAX );
		// The newest first, until there is no more room.
		foreach ( array_reverse( $turns ) as $index => $row ) {
			$before = self::get_messages_of_turn( new WP_Run( $row ) );
			$size  -= strlen( (string) wp_json_encode( $before ) );
			if ( $size < 0 ) {
				$forgets = count( $turns ) - $index;
				break;
			}
			array_unshift( $messages, ...$before );
		}
		if ( $forgets ) {
			array_unshift( $messages, self::note( sprintf( '%d earlier requests are left out here, because the conversation is too long. If the person means one of them, say that you do not know it anymore.', $forgets ) ) );
		}

		$said = $run->input['said'] ?? '';
		return array(
			'messages' => array( ...$messages, self::make_message( '' === $said ? 'Go on.' : $said, $run->input['context'] ?? array() ) ),
			'forgets'  => $forgets,
		);
	}

	/**
	 * Returns a turn that is over for the model.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The turn.
	 * @return Message[] The messages.
	 */
	private static function get_messages_of_turn( WP_Run $run ): array {
		$input    = $run->input;
		$messages = array( self::make_message( '' === ( $input['said'] ?? '' ) ? 'Go on.' : $input['said'], $input['context'] ?? array() ) );
		$notes    = array();
		$events   = WP_Run_Store::get_events( $run->id, 0, PHP_INT_MAX, self::KEPT_EVENTS );
		$items    = self::get_items( $events );
		$text     = '';
		foreach ( $items as $item ) {
			if ( 'text' === $item['type'] ) {
				$text .= ( '' === $text ? '' : "\n\n" ) . $item['text'];
			} elseif ( 'said' === $item['type'] ) {
				if ( '' !== $text ) {
					$messages[] = new ModelMessage( array( new MessagePart( $text ) ) );
					$text       = '';
				}
				$messages[] = self::make_message( $item['text'], array() );
			} elseif ( 'question' === $item['type'] && null !== $item['at'] ) {
				$answer = is_array( $item['answer'] ) ? $item['answer'] : array( 'action' => $item['answer'] ? 'accept' : 'decline' );
				if ( ! empty( $item['question']['is_from_model'] ) ) {
					// Its own words, so they come back as its own, and not as something that WordPress says.
					$text .= ( '' === $text ? '' : "\n\n" ) . $item['question']['message'];
				}
				$notes[] = array(
					// Not the sentence: it can have a title that somebody else wrote. `used` says what it was about.
					'question' => $item['id'],
					'answer'   => $answer,
				);
			} elseif ( 'change' === $item['type'] ) {
				$notes[] = array( $item['action'] => "{$item['object']['type']}:{$item['object']['id']}" );
			}
		}
		if ( '' !== $text ) {
			$messages[] = new ModelMessage( array( new MessagePart( $text ) ) );
		}
		foreach ( wp_list_filter( $events, array( 'type' => 'did' ) ) as $event ) {
			$notes[] = array_filter(
				array(
					'used'  => $event['data']['ability'],
					'about' => implode( ' ', array_slice( $event['data']['seen'] ?? array(), 0, 20 ) ),
					'state' => 'failed' === $event['data']['state'] ? 'failed' : '',
				)
			);
		}

		$end = array(
			'canceled' => 'The person stopped you here. What was done until then stays.',
			'failed'   => 'This ended with an error, and may not be done.',
		)[ $run->state ] ?? '';
		if ( $notes || $end ) {
			// The titles of pages are not in here, and what somebody wrote is only a value in JSON.
			$messages[] = self::note( trim( $end . ( $notes ? ' What you did for this, as JSON. The contents are gone, read them again when you need them: ' . wp_json_encode( $notes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : '' ) ) );
		}
		return $messages;
	}

	/**
	 * Makes a message of what the person said.
	 *
	 * @since 7.3.0
	 *
	 * @param string               $text    What they said.
	 * @param array<string, mixed> $context Where they were.
	 */
	public static function make_message( string $text, array $context ): UserMessage {
		$parts = array( new MessagePart( $text ) );
		if ( $context ) {
			$place   = isset( $context['id'] ) ? " They have {$context['type']}:{$context['id']} open." : '';
			$parts[] = new MessagePart( '[WordPress] The person is on the screen "' . ( $context['screen'] ?? 'unknown' ) . "\".$place" );
		}
		return new UserMessage( $parts );
	}

	/**
	 * Makes a message from WordPress to the model.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text The text.
	 */
	private static function note( string $text ): UserMessage {
		return new UserMessage( array( new MessagePart( "[WordPress] $text" ) ) );
	}

	/**
	 * Finds everything in the result of an ability that can be named later, such as `page:149`.
	 *
	 * This only looks at the structure, and never into a text. So a page that says "[[change 900]]" adds nothing.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed      $input  Input of the ability.
	 * @param mixed      $result What it returned.
	 * @param array|null $about  What the call was about, with `type` and `id`.
	 * @return string[] The objects.
	 */
	public static function find_objects( $input, $result, ?array $about ): array {
		$default = is_array( $input ) ? $input['where']['type'] ?? $input['type'] ?? '' : '';
		$found   = $about ? array( "{$about['type']}:{$about['id']}" => true ) : array();
		$look    = static function ( $value, int $depth ) use ( &$look, &$found, $default ): void {
			if ( ! is_array( $value ) || $depth > 4 || count( $found ) >= self::MAX_SEEN ) {
				return;
			}
			$id = $value['id'] ?? null;
			if ( is_int( $id ) && $id > 0 ) {
				$type = is_string( $value['type'] ?? null ) ? $value['type'] : $default;
				if ( is_string( $type ) && ( post_type_exists( $type ) || taxonomy_exists( $type ) || 'user' === $type ) ) {
					$found[ "$type:$id" ] = true;
				}
			}
			foreach ( $value as $key => $child ) {
				// Custom fields and the attributes of a block can have any structure that somebody else has stored.
				if ( 'meta' !== $key && 'attributes' !== $key ) {
					$look( $child, $depth + 1 );
				}
			}
		};
		if ( ! is_wp_error( $result ) ) {
			// An ability can return objects, which look like this in JSON.
			$look( json_decode( (string) wp_json_encode( $result ), true ), 0 );
		} elseif ( self::get_proposal( $result ) ) {
			$found[ 'change:' . self::get_proposal( $result ) ] = true;
		}
		return array_slice( array_map( 'strval', array_keys( $found ) ), 0, self::MAX_SEEN );
	}

	/**
	 * Returns the ID of a proposal that was saved in place of a change. For the ability, that is an error.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $result What the ability returned.
	 */
	public static function get_proposal( $result ): int {
		return is_wp_error( $result ) && 'proposal_saved' === $result->get_error_code() ? (int) ( ( (array) $result->get_error_data() )['proposal'] ?? 0 ) : 0;
	}

	/**
	 * Returns everything that a conversation of the current user has seen or made.
	 *
	 * @since 7.3.0
	 *
	 * @param string $id ID of the conversation.
	 * @return string[]|null The objects, such as `page:149`. Null when there is no such conversation.
	 */
	public static function get_seen( string $id ): ?array {
		$turns = self::get_turns( $id );
		if ( ! $turns ) {
			return null;
		}
		$seen = array();
		foreach ( $turns as $run ) {
			$context = $run->input['context'] ?? array();
			if ( isset( $context['id'] ) ) {
				$seen[ "{$context['type']}:{$context['id']}" ] = true;
			}
			foreach ( WP_Run_Store::get_events( $run->id, 0, PHP_INT_MAX, array( 'did', 'change', 'proposal' ) ) as $event ) {
				$objects = array(
					'did'      => static fn( $data ) => $data['seen'] ?? array(),
					'change'   => static fn( $data ) => array( "{$data['object']['type']}:{$data['object']['id']}" ),
					'proposal' => static fn( $data ) => array( "change:{$data['id']}" ),
				)[ $event['type'] ]( $event['data'] );
				$seen   += array_fill_keys( $objects, true );
			}
		}
		return array_map( 'strval', array_keys( $seen ) );
	}

	/**
	 * Deletes what nobody needs after the end of a turn: what tools returned and got, and the thoughts of the model.
	 *
	 * It can be done again when PHP died in the middle.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The turn. It has to be over.
	 */
	public static function tidy( WP_Run $run ): void {
		if ( ! $run->is_over() ) {
			return;
		}
		$texts = array();
		$gone  = array();
		foreach ( WP_Run_Store::get_events( $run->id, 0, PHP_INT_MAX ) as $event ) {
			list( 'seq' => $seq, 'type' => $type, 'data' => $data, 'part' => $part ) = $event;
			if ( 'text' === $type && preg_match( self::ANSWER, $part ) ) {
				$texts[ $part ][] = $event;
			} elseif ( 'restart' === $type ) {
				array_push( $gone, $seq, ...array_column( $texts[ $part ] ?? array(), 'seq' ) );
				unset( $texts[ $part ] );
			} elseif ( 'question' === $type && isset( $data['question'] ) ) {
				// The answer is about the sentence that the person saw. The input can be a whole page.
				unset( $data['question']['input'], $data['question']['parts']['changes'] );
				foreach ( $data['question']['items'] ?? array() as $index => $item ) {
					unset( $data['question']['items'][ $index ]['input'], $data['question']['items'][ $index ]['parts']['changes'] );
				}
				WP_Run_Store::set_event_data( $run->id, $seq, $data );
			} elseif ( 'text' === $type || ! in_array( $type, self::KEPT_EVENTS, true ) ) {
				$gone[] = $seq;
			}
		}

		foreach ( $texts as $events ) {
			// The last one gets the whole text: who reads live knows the others already, and would not see a new text in the first one.
			$last = array_pop( $events );
			if ( ! isset( $last['data']['from'] ) ) {
				$text = implode( '', array_map( static fn( array $event ): string => $event['data']['text'] ?? '', array( ...$events, $last ) ) );
				if ( '' === $text ) {
					// Only calls of tools.
					array_push( $gone, $last['seq'], ...array_column( $events, 'seq' ) );
					continue;
				}
				WP_Run_Store::set_event_data(
					$run->id,
					$last['seq'],
					array(
						'text' => $text,
						'from' => $events ? $events[0]['seq'] : $last['seq'],
					)
				);
			}
			array_push( $gone, ...array_column( $events, 'seq' ) );
		}
		WP_Run_Store::delete_events( $run->id, $gone );
		// From here on, the turn stays until the person deletes it.
		WP_Run_Store::keep( $run->id );
	}

	/**
	 * Cancels the runs that an ability has started in a turn, such as a change of many items. These have their own input and
	 * result.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The turn.
	 * @return string[] Their IDs.
	 */
	private static function end_started_runs( WP_Run $run ): array {
		$ids = array();
		foreach ( WP_Run_Store::find_of_change( $run->user_id, $run->get_change_id() ) as $row ) {
			$started = new WP_Run( $row );
			$started->is_over() || $started->end_by_cancel();
			$ids[] = $started->id;
		}
		return $ids;
	}

	/**
	 * Cleans up after a worker whose turn was deleted while it worked. An ability can have started a run after that.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run $run The turn, as the worker knows it.
	 */
	public static function clean_up_after_worker( WP_Run $run ): void {
		if ( null !== $run->conversation && ! WP_Run_Store::get( $run->id ) ) {
			WP_Run_Store::delete( self::end_started_runs( $run ) );
		}
	}

	/**
	 * Deletes a conversation of the current user for good, also while it works.
	 *
	 * @since 7.3.0
	 *
	 * @param string $id ID of the conversation.
	 * @return true|WP_Error True, or why it did not work.
	 */
	public static function delete( string $id ) {
		$is_known = false;
		// A turn can start at this moment.
		while ( $turns = self::get_turns( $id ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Until there are none.
			$is_known = true;
			$ids      = array();
			foreach ( $turns as $run ) {
				$run->is_over() || $run->end_by_cancel();
				$ids[] = $run->id;
				array_push( $ids, ...self::end_started_runs( $run ) );
			}
			if ( ! WP_Run_Store::delete( array_unique( $ids ) ) ) {
				return new WP_Error( 'conversation_not_deleted', __( 'This could not be deleted.' ), array( 'status' => 500 ) );
			}
		}
		return $is_known ? true : self::get_unknown_error();
	}

	/**
	 * Returns conversations of the current user as a text that people can read.
	 *
	 * The file with the personal data of somebody can be opened by an administrator. So it only says that there are
	 * conversations, and the person gets them here.
	 *
	 * @since 7.3.0
	 *
	 * @param int $page  Number of the page.
	 * @param int $limit Optional. How many conversations a page has.
	 * @return array{ text: string, more: bool } The text, and whether there is another page.
	 */
	public static function export( int $page, int $limit = 20 ): array {
		$text = '';
		$list = self::get_list( $limit + 1, ( $page - 1 ) * $limit );
		foreach ( array_slice( $list, 0, $limit ) as $conversation ) {
			$text .= str_repeat( '=', 60 ) . "\n{$conversation['title']}\n" . str_repeat( '=', 60 ) . "\n\n";
			foreach ( self::get_turns( $conversation['id'] ) as $run ) {
				$turn  = self::describe_turn( $run );
				$text .= wp_date( 'Y-m-d H:i', $turn['at'] ) . "\n\n";
				$text .= '' === $turn['said'] ? '' : __( 'You:' ) . " {$turn['said']}\n\n";
				foreach ( $turn['items'] as $item ) {
					$text .= self::describe_item( $item ) . "\n\n";
				}
				$text .= '' === $turn['error'] ? '' : "({$turn['error']})\n\n";
			}
		}
		return array(
			'text' => $text,
			'more' => count( $list ) > $limit,
		);
	}

	/**
	 * Returns an item as a text.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $item The item. See get_items().
	 */
	private static function describe_item( array $item ): string {
		switch ( $item['type'] ) {
			case 'text':
				return __( 'Assistant:' ) . " {$item['text']}";
			case 'said':
				return __( 'You:' ) . " {$item['text']}";
			case 'step':
				return "({$item['label']}" . ( $item['object'] ? " {$item['object']['type']}:{$item['object']['id']}" : '' ) . ')';
			case 'change':
				return "({$item['action']} {$item['object']['type']}:{$item['object']['id']})";
		}
		$lines = array( __( 'Question:' ) . " {$item['question']['message']}" );
		foreach ( $item['question']['items'] ?? array() as $line ) {
			$lines[] = "- {$line['message']}";
		}
		if ( null !== $item['at'] ) {
			$lines[] = __( 'Answer:' ) . ' ' . ( is_scalar( $item['answer'] ) && ! is_bool( $item['answer'] ) ? $item['answer'] : wp_json_encode( $item['answer'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		}
		return implode( "\n", $lines );
	}

	/**
	 * Returns the conversations of the current user, the newest first.
	 *
	 * @since 7.3.0
	 *
	 * @param int $limit  Highest number.
	 * @param int $offset How many to leave out.
	 * @return array<int, array<string, mixed>> The conversations.
	 */
	public static function get_list( int $limit, int $offset = 0 ): array {
		if ( ! get_current_user_id() || ! WP_Run_Owner::is_person() ) {
			return array();
		}
		return array_map(
			static function ( array $row ): array {
				$progress = json_decode( $row['progress'] ?? 'null', true );
				return array(
					'id'       => $row['conversation'],
					'title'    => (string) ( json_decode( $row['first_context'], true )['title'] ?? '' ),
					'state'    => self::get_state( $row['state'] ),
					'turn'     => $row['id'],
					'label'    => (string) ( $progress['message'] ?? '' ),
					'done'     => isset( $progress['total'] ) ? (int) ( $progress['done'] ?? 0 ) : null,
					'total'    => isset( $progress['total'] ) ? (int) $progress['total'] : null,
					'question' => 'waiting' === $row['state'] || (bool) $row['asks'],
					'changed'  => (int) $row['state_since'],
					// Shortened, as the title.
					'last'     => $row['id'] === $row['conversation'] ? '' : (string) ( json_decode( $row['last_context'], true )['title'] ?? '' ),
				);
			},
			WP_Run_Store::find_conversations( get_current_user_id(), $limit, $offset )
		);
	}
}
