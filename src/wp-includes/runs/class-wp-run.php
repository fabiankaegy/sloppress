<?php
/**
 * Runs: WP_Run class
 *
 * @package WordPress
 * @subpackage Runs
 * @since 7.3.0
 */

/**
 * Work that can take longer than a request.
 *
 * The callback of its type gets this object. It is called from its start again and again, each time in another
 * request, until it returns. What it did in a step() before is not done again.
 *
 * @since 7.3.0
 *
 * @property-read string               $id      ID, a UUID.
 * @property-read string               $type    Name of the type.
 * @property-read string               $state   `queued`, `running`, `waiting`, `completed`, `failed` or `canceled`.
 * @property-read int                  $since   When it got this state, as a timestamp.
 * @property-read int                  $user_id The owner. The work has the rights of this user.
 * @property-read mixed                $input   What the work is about.
 * @property-read array<string, mixed> $context What the one who started it wants to know later.
 * @property-read mixed                $result  What the callback returned, or a WP_Error.
 * @property-read mixed                $saved   What save() got.
 * @property-read string               $created When it was created, in GMT.
 * @property-read string               $title   What people read in a list of runs.
 * @property-read int                  $time_limit How many seconds it may work until a person decides if it goes on. The callback has
 *                                                 to look at it, see get_worked(). wp_ai_client_run_agent() does.
 * @property-read string               $part    Path of the work inside of the run that this object is for. Empty for the run.
 * @property-read int                  $expires When it can be deleted, as a timestamp. 0 while it is not over.
 *
 * @phpstan-import-type Run_Row from WP_Run_Store
 * @phpstan-import-type Run_Event from WP_Run_Store
 */
final class WP_Run implements JsonSerializable {

	/**
	 * The row in the database.
	 *
	 * @since 7.3.0
	 * @var array<string, string|null>
	 * @phpstan-var Run_Row
	 */
	private array $row;

	/**
	 * The worker, only while the callback runs.
	 *
	 * @since 7.3.0
	 */
	private ?WP_Run_Worker $worker;

	/**
	 * Path of the work inside of the run that this object is for. Empty for the run itself.
	 *
	 * @since 7.3.0
	 */
	private string $part = '';

	/**
	 * Constructor. Use wp_get_run().
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, string|null> $row    The row in the database.
	 * @param WP_Run_Worker|null         $worker The worker.
	 * @phpstan-param Run_Row $row
	 */
	public function __construct( array $row, ?WP_Run_Worker $worker = null ) {
		$this->row    = $row;
		$this->worker = $worker;
	}

	/**
	 * Returns a property.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Name of the property.
	 * @return mixed The value.
	 */
	public function __get( string $name ) {
		switch ( $name ) {
			case 'id':
			case 'type':
			case 'state':
				return $this->row[ $name ];
			case 'user_id':
			case 'expires':
				return (int) $this->row[ $name ];
			case 'since':
				return (int) $this->row['state_since'];
			case 'conversation':
				return $this->row['conversation'];
			case 'turn':
				return (int) $this->row['turn'];
			case 'part':
				return $this->part;
			case 'created':
				return $this->row['created_gmt'];
			case 'input':
				return json_decode( $this->row['input'] ?? 'null', true );
			case 'saved':
				return json_decode( $this->row['saved'] ?? '[]', true )[ $this->part ] ?? null;
			case 'title':
				return $this->get_settings()['title'] ?? '';
			case 'time_limit':
				return $this->get_settings()['time_limit'] ?? wp_get_run_time_limit( null, $this->type );
			case 'context':
				return $this->get_settings()['context'] ?? array();
			case 'result':
				return self::decode( $this->row['result'] ?? '[]' );
		}

		/* translators: %s: Name of a property. */
		_doing_it_wrong( __METHOD__, sprintf( __( 'A run has no property "%s".' ), esc_html( $name ) ), '7.3.0' );
		return null;
	}

	/**
	 * Whether a property is set.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Name of the property.
	 */
	public function __isset( string $name ): bool {
		return in_array( $name, array( 'id', 'type', 'state', 'title', 'time_limit', 'part', 'conversation', 'turn', 'since', 'user_id', 'expires', 'created', 'input', 'saved', 'context', 'result' ), true ) && null !== $this->__get( $name );
	}

	/**
	 * Whether the work is over.
	 *
	 * @since 7.3.0
	 */
	public function is_over(): bool {
		return in_array( $this->state, array( 'completed', 'failed', 'canceled' ), true );
	}

	/**
	 * Returns what happened after a certain event, the oldest first.
	 *
	 * @since 7.3.0
	 *
	 * @param int $after Number of the last known event. 0 for all.
	 * @param int $limit Highest number of events.
	 * @return array<int, array<string, mixed>> Events with `seq`, `time`, `type` and `data`. Numbers grow, but some can be missing.
	 * @phpstan-return list<Run_Event>
	 */
	public function get_events( int $after = 0, int $limit = 500 ): array {
		return WP_Run_Store::get_events( $this->id, $after, $limit );
	}

	/**
	 * Returns the newest event of a type. So a callback can store with each event where it is, and go on from there:
	 * both are written together, and can not differ after a crash.
	 *
	 * @since 7.3.0
	 *
	 * @param string $type Type of the event.
	 * @return array<string, mixed>|null Event with `seq`, `time`, `type` and `data`. Null if there is none.
	 * @phpstan-return Run_Event|null
	 */
	public function get_last_event( string $type ): ?array {
		return WP_Run_Store::get_newest_event( $this->id, $type, $this->part );
	}

	/**
	 * Returns the newest progress.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, mixed>|null {
	 *     What the callback appended last as `progress`, with the time. Null if there is none.
	 *
	 *     @type float  $time    When this was, as a timestamp.
	 *     @type int    $done    How much is done.
	 *     @type int    $total   Optional. How much there is.
	 *     @type string $message Optional. What happens now, for people.
	 * }
	 */
	public function get_progress(): ?array {
		$event = WP_Run_Store::get_newest_event( $this->id, 'progress' );

		return $event ? array( 'time' => $event['time'] ) + (array) $event['data'] : null;
	}

	/**
	 * Returns what a client needs to know about the run. Without its events, because they can be many.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, mixed> The data.
	 */
	public function jsonSerialize(): array {
		$result = $this->result;

		return array(
			'id'        => $this->id,
			'type'      => $this->type,
			'state'     => $this->state,
			'progress'  => $this->get_progress(),
			'result'    => is_wp_error( $result ) ? null : $result,
			'error'     => is_wp_error( $result ) ? $result->get_error_message() : null,
			// Without questions, this must not be a list in JSON.
			'questions' => (object) $this->get_questions(),
		);
	}

	/**
	 * Leaves out of an event what is not for the reader. The result of a step is for the callback, and can have a key or
	 * a record that the person may not see.
	 *
	 * @since 7.3.0
	 * @access private
	 *
	 * @param array<string, mixed> $event The event.
	 * @return array<string, mixed> The event for the reader.
	 */
	public static function hide_private( array $event ): array {
		if ( 'step' === $event['type'] ) {
			$event['data'] = array_intersect_key( $event['data'], array_flip( array( 'name', 'deaths', 'paused' ) ) ) + array( 'done' => isset( $event['data']['result'] ) );
		} elseif ( 'text' === $event['type'] && is_array( $event['data'] ) ) {
			// What only the provider of the model understands.
			unset( $event['data']['position'], $event['data']['more'], $event['data']['parts'], $event['data']['result'] );
		}
		return $event;
	}

	/**
	 * Returns the questions that wait for an answer.
	 *
	 * One with `is_early` can be there while the run still works, see ask_early().
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, array<string, mixed>> The questions, by name.
	 */
	public function get_questions(): array {
		if ( $this->is_over() ) {
			return array();
		}
		$questions = array();
		$answered  = array();
		$early     = array();
		foreach ( WP_Run_Store::get_events( $this->id, 0, PHP_INT_MAX, array( 'question', 'answer' ) ) as $event ) {
			if ( 'question' === $event['type'] ) {
				$questions[ $event['data']['name'] ] = $event['data']['question'];
				if ( ! empty( $event['data']['question']['is_early'] ) ) {
					// Also when the final question is there already, right before the run waits for it.
					$early[ $event['data']['name'] ] = true;
				}
			} else {
				// Also when the same question came again at this moment, without `is_early`.
				$answered[ $event['data']['name'] ] = true;
			}
		}
		$questions = array_diff_key( $questions, $answered );
		return 'waiting' === $this->state ? $questions : array_intersect_key( $questions, $early );
	}

	/**
	 * Answers a question. The work goes on.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name   Name of the question.
	 * @param mixed  $answer The answer. Checked against the `schema` of the question, if it has one.
	 * @return true|WP_Error True, or why it did not work.
	 */
	public function answer( string $name, $answer ) {
		$this->refresh();
		if ( ! WP_Run_Owner::can_work( $this ) ) {
			return self::get_other_limits_error();
		}
		$question = $this->get_questions()[ $name ] ?? null;

		if ( null === $question ) {
			return new WP_Error( 'run_no_question', __( 'Nobody waits for this answer anymore.' ), array( 'status' => 409 ) );
		}

		// An app or a model that acts for the owner must not agree to its own work.
		if ( ! empty( $question['is_for_person'] ) && ! WP_Run_Owner::is_person() ) {
			return new WP_Error( 'run_needs_login', __( 'Only somebody who is logged in to the site can answer this.' ), array( 'status' => 403 ) );
		}

		if ( ! empty( $question['schema'] ) ) {
			$valid = rest_validate_value_from_schema( $answer, $question['schema'], $name );
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}
			$answer = rest_sanitize_value_from_schema( $answer, $question['schema'], $name );
		}

		if ( str_starts_with( $name, 'session:' ) ) {
			if ( ! $answer ) {
				return $this->end_by_cancel();
			}
			if ( ! WP_Run_Owner::is_person() ) {
				return new WP_Error( 'run_needs_login', __( 'Only somebody who is logged in to the site can answer this.' ), array( 'status' => 403 ) );
			}
			$settings                      = $this->get_settings();
			$settings['origin']['session'] = WP_Run_Owner::get_origin()['session'];
			$settings['origin']['time']    = microtime( true );
			WP_Run_Store::set_context( $this->id, (string) wp_json_encode( $settings ) );
		}

		// PHP can die between the answer and the new state. See WP_Run_Store::wake_answered().
		WP_Run_Worker::expect_death();
		// When two people answer at the same moment, the first answer in the log counts.
		WP_Run_Store::append(
			$this->id,
			'answer',
			array(
				'name'   => $name,
				'answer' => $answer,
				'user'   => get_current_user_id(),
			)
		);
		WP_Run_Store::change_state( $this->id, array( 'waiting' ), 'queued' );
		$this->refresh();
		WP_Run_Worker::expect_at_end();

		return true;
	}

	/**
	 * Stops the work. A worker that is in the middle of something stops at its next event, or after a few seconds.
	 *
	 * @since 7.3.0
	 *
	 * @return true|WP_Error True, or why it did not work.
	 */
	public function cancel() {
		return WP_Run_Owner::can_work( $this ) ? $this->end_by_cancel() : self::get_other_limits_error();
	}

	/**
	 * Returns the error for an app that touches a run that is not its own.
	 *
	 * @since 7.3.0
	 */
	private static function get_other_limits_error(): WP_Error {
		return new WP_Error( 'run_other_limits', __( 'An app can only change what it started itself.' ), array( 'status' => 403 ) );
	}

	/**
	 * Cancels the run, also for the site itself.
	 *
	 * @since 7.3.0
	 * @access private
	 *
	 * @return true|WP_Error True, or why it did not work.
	 */
	public function end_by_cancel() {
		if ( ! WP_Run_Store::change_state( $this->id, array( 'queued', 'running', 'waiting' ), 'canceled', $this->get_expiry() ) ) {
			$this->refresh();
			return new WP_Error( 'run_is_over', __( 'This is over already.' ), array( 'status' => 409 ) );
		}

		WP_Run_Store::append( $this->id, 'canceled', array( 'user' => get_current_user_id() ) );
		$this->refresh();
		$this->stop_elsewhere();
		WP_Run_Worker::announce_end( $this );

		return true;
	}

	/**
	 * Stops what goes on outside of the site, such as a job of an AI provider, which costs money.
	 *
	 * @since 7.3.0
	 * @access private
	 */
	public function stop_elsewhere(): void {
		// What works inside of it can have something, too.
		$parts    = array( '' => $this );
		$replaced = array();
		foreach ( WP_Run_Store::get_events( $this->id, 0, PHP_INT_MAX, array( 'step' ) ) as $event ) {
			$name = $event['data']['name'];
			if ( isset( $event['data']['result'] ) ) {
				unset( $parts[ $name ], $replaced[ $name ] );
			} elseif ( isset( $event['data']['inside'] ) ) {
				$parts[ $name ]    = $this->get_part( $name, $event['data']['inside'], $event['data']['input'] );
				$replaced[ $name ] = $event['data']['replaces'] ?? null;
			}
		}

		// A run whose work happened in here has no result now, so its key is free for another try.
		foreach ( array_filter( $replaced ) as $id ) {
			$row = WP_Run_Store::get( $id );
			if ( $row && null !== $row['run_key'] ) {
				WP_Run_Store::release_key( $row['run_key'] );
				WP_Run_Store::change_state( $id, array( 'waiting' ), 'canceled', ( new self( $row ) )->get_expiry() );
			}
		}

		foreach ( $parts as $part ) {
			$type = WP_Run_Types_Registry::get_instance()->get( $part->type );
			if ( $type && $type['cancel_callback'] ) {
				call_user_func( $type['cancel_callback'], $part );
			}
		}
	}

	/**
	 * Returns an object for work that happens inside of this run.
	 *
	 * @since 7.3.0
	 * @access private
	 *
	 * @param string $part  Path of the work.
	 * @param string $type  Name of its run type.
	 * @param mixed  $input Its input.
	 */
	public function get_part( string $part, string $type, $input ): self {
		$inside               = clone $this;
		$inside->part         = $part;
		$inside->row['type']  = $type;
		$inside->row['input'] = (string) wp_json_encode( $input );
		return $inside;
	}

	/**
	 * Returns an object for a part of this work, whose events have its name. So several of the same kind do not mix.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Name of the part, only once in a run.
	 */
	public function within( string $name ): self {
		$within       = clone $this;
		$within->part = $this->get_path( $name );
		return $within;
	}

	/**
	 * Returns the run itself, for what counts for all of its parts.
	 *
	 * @since 7.3.0
	 */
	public function get_whole(): self {
		$whole       = clone $this;
		$whole->part = '';
		return $whole;
	}

	/**
	 * Whether nobody has worked on the run yet.
	 *
	 * @since 7.3.0
	 */
	public function is_new(): bool {
		return 'queued' === $this->row['state'] && ! (int) $this->row['worker_since'];
	}

	/**
	 * Returns how many things on the site it changed. See the `wp_change_noted` action.
	 *
	 * @since 7.3.0
	 */
	public function count_changes(): int {
		$items = array();
		foreach ( WP_Run_Store::get_events( $this->id, 0, PHP_INT_MAX, array( 'change' ) ) as $event ) {
			// An item can be there twice, for example when it was updated and then moved to the trash.
			$items[ WP_Run_Record::get_key( $event['data']['object'] ) ] = true;
		}
		return count( $items );
	}

	/**
	 * Returns the full name of something in this part of the run.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name The name.
	 */
	private function get_path( string $name ): string {
		return '' === $this->part ? $name : $this->part . '/' . $name;
	}

	/**
	 * Returns what WordPress stores about the run, next to the context.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, mixed> The settings.
	 */
	private function get_settings(): array {
		return json_decode( $this->row['context'] ?? '[]', true ) ?? array();
	}

	/**
	 * Returns how somebody started this.
	 *
	 * @since 7.3.0
	 * @access private
	 *
	 * @return array<string, mixed> See WP_Run_Owner::get_origin().
	 */
	public function get_origin(): array {
		return $this->get_settings()['origin'] ?? array();
	}

	/**
	 * Returns the ID of the change that everything belongs to that the run does, see wp_run_as_change().
	 *
	 * It is the one of the request that started the run, so that all of it can be undone together. Without one, it is
	 * the ID of the run.
	 *
	 * @since 7.3.0
	 */
	public function get_change_id(): string {
		$change = $this->get_settings()['change'] ?? '';
		return '' === $change ? $this->id : $change;
	}

	/**
	 * Whether a person asked for this, and can come back to it. See wp_get_request().
	 *
	 * @since 7.3.0
	 */
	public function is_request(): bool {
		// The type can be gone, so it is stored with the run.
		return ! empty( $this->get_settings()['is_request'] ) || ! empty( WP_Run_Types_Registry::get_instance()->get( $this->type )['is_request'] );
	}

	/**
	 * Returns until when the run is kept if it ends now.
	 *
	 * @since 7.3.0
	 * @access private
	 */
	public function get_expiry(): int {
		// A turn of a conversation stays. This is only for one that could not be tidied up at its end.
		return time() + (int) ( null === $this->row['conversation'] ? $this->get_settings()['keep_for'] ?? WEEK_IN_SECONDS : HOUR_IN_SECONDS );
	}

	/**
	 * Gets the current values from the database.
	 *
	 * @since 7.3.0
	 */
	public function refresh(): void {
		$row = WP_Run_Store::get( $this->id );
		if ( $row ) {
			$this->row = $row;
		}
	}

	/**
	 * Does something once, and returns its result every time after that. Only for the callback of the type.
	 *
	 * What someone would not want twice, such as sending an email, belongs into a step of its own. The result is only for
	 * the callback. Readers of the run do not get it.
	 *
	 * When the callback returns a run that has just started, this run does its work itself, like run() does, and returns
	 * its result.
	 *
	 * @since 7.3.0
	 *
	 * @param string               $name     Name of the step, only once in a run.
	 * @param callable             $callback What to do. Its result must be possible to store as JSON, or be a WP_Error.
	 * @param array<string, mixed> $args     {
	 *     Optional.
	 *
	 *     @type bool|int $repeat Whether it can run again when PHP died in the middle, or how often. True is three times.
	 *                            After that, a person decides. Default false. For what costs money, once is enough.
	 *     @type array    $question The question to this person, see ask(). By default, it names the step. Without
	 *                            `is_for_person`, the app that started the run can answer it.
	 *     @type callable $around Calls the function that it gets. It is around the work of a run that the step starts and
	 *                            that happens inside of this one, also in later requests.
	 * }
	 * @return mixed The result.
	 *
	 * @throws WP_Run_Pause When this request is over.
	 */
	public function step( string $name, callable $callback, array $args = array() ) {
		$repeat = $args['repeat'] ?? false;
		$repeat = true === $repeat ? 3 : (int) $repeat;

		return $this->worker( __METHOD__ )->step( $this, $this->get_path( $name ), $callback, $repeat, $args );
	}

	/**
	 * Does the work of another run type inside of this run. Only for the callback of the type.
	 *
	 * It has the same worker, owner, limits and log. Canceling this run also stops it, and its questions are questions of
	 * this run. Two runs can not do that: the first one would wait with the only place that the second one needs.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name  Name of the step, only once in a run.
	 * @param string $type  Name of the run type.
	 * @param mixed  $input Optional. Its input.
	 * @return mixed What its callback returns. A WP_Error if the user is not allowed to do it.
	 *
	 * @throws WP_Run_Pause When this request is over.
	 */
	public function run( string $name, string $type, $input = null ) {
		return $this->worker( __METHOD__ )->run_inside( $this, $this->get_path( $name ), $type, $input );
	}

	/**
	 * Tells the readers something. Only for the callback of the type.
	 *
	 * @since 7.3.0
	 *
	 * @param string $type Type of the event. What WordPress shows by itself is `progress`, see get_progress(), and `text`.
	 * @param mixed  $data Data of the event.
	 * @return int Number of the event.
	 *
	 * @throws WP_Run_Pause When somebody canceled the run.
	 */
	public function append( string $type, $data = null ): int {
		return $this->worker( __METHOD__ )->append( $type, $data, $this->part );
	}

	/**
	 * Asks a person. The run waits without a worker, for days if it has to. Only for the callback of the type.
	 *
	 * @since 7.3.0
	 *
	 * @param string               $name     Name of the question, only once in a run.
	 * @param array<string, mixed> $question {
	 *     The question.
	 *
	 *     @type string $message What the person reads.
	 *     @type array  $schema  Optional. JSON schema of the answer.
	 *     @type bool   $is_for_person Optional. Whether only somebody can answer who is logged in with a browser, and no
	 *                                 app that acts for them. For what a person has to agree to. Default false.
	 * }
	 * @return mixed The answer.
	 *
	 * @throws WP_Run_Pause When there is no answer yet.
	 */
	public function ask( string $name, array $question ) {
		return $this->worker( __METHOD__ )->ask( $this->get_path( $name ), $question );
	}

	/**
	 * Asks a person, and goes on meanwhile. For a question that will only matter later. Only for the callback of the type.
	 *
	 * When the work can not go on without the answer, call ask() with the same name. That question then takes the place of
	 * this one. An answer to either of them counts for both.
	 *
	 * @since 7.3.0
	 *
	 * @param string               $name     Name of the question, only once in a run.
	 * @param array<string, mixed> $question The question, see ask().
	 * @return mixed The answer. Null while there is none.
	 */
	public function ask_early( string $name, array $question ) {
		return $this->worker( __METHOD__ )->ask_early( $this->get_path( $name ), $question );
	}

	/**
	 * Closes the turn of a conversation. Only for the callback of the type.
	 *
	 * @since 7.3.0
	 * @access private
	 *
	 * @param int $heard Number of the last thing that the model knows.
	 * @return bool Whether it is closed. False when the person has said something new.
	 */
	public function close( int $heard ): bool {
		return $this->worker( __METHOD__ )->close( $heard );
	}

	/**
	 * Waits until the person has answered one of several questions of ask_early(), or has said something new in the
	 * conversation. Only for the callback of the type.
	 *
	 * @since 7.3.0
	 * @access private
	 *
	 * @param array<string, array<string, mixed>> $questions The questions, by their full name.
	 * @param int                                 $heard     Number of the last thing that the person said.
	 *
	 * @throws WP_Run_Pause While there is nothing new.
	 */
	public function wait_for_any( array $questions, int $heard ): void {
		$this->worker( __METHOD__ )->wait_for_any( $questions, $heard );
	}

	/**
	 * Whether a step has started already, in this request or in one before. Only for the callback of the type.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Name of the step.
	 */
	public function has_step( string $name ): bool {
		return $this->worker( __METHOD__ )->has_step( $this->get_path( $name ) );
	}

	/**
	 * Returns how many seconds the run has worked until now. Waiting for a person or for other runs does not count.
	 *
	 * @since 7.3.0
	 */
	public function get_worked(): int {
		return WP_Run_Store::get_worked( $this->id );
	}

	/**
	 * Whether there is time to go on in this request. Also says that the worker is alive, so call it in long loops.
	 * Only for the callback of the type.
	 *
	 * @since 7.3.0
	 *
	 * @param float $seconds How much time is needed.
	 */
	public function has_time( float $seconds = 0 ): bool {
		return $this->worker( __METHOD__ )->has_time( $seconds );
	}

	/**
	 * Whether somebody canceled the run. For something that can not be interrupted and continued, where has_time() does
	 * not help. Also says that the worker is alive. Only for the callback of the type.
	 *
	 * @since 7.3.0
	 */
	public function is_canceled(): bool {
		return $this->worker( __METHOD__ )->is_canceled();
	}

	/**
	 * Says that the next part can not be interrupted and continued, such as a request that takes ten minutes.
	 *
	 * A worker without a browser then does it, where the site has one, because that can take much longer. Call this
	 * inside of a step, before it starts, and again with false at its end. Only for the callback of the type.
	 *
	 * @since 7.3.0
	 *
	 * @param bool $needs_long Whether it does.
	 *
	 * @throws WP_Run_Pause When another worker has to do it.
	 */
	public function needs_long( bool $needs_long = true ): void {
		$this->worker( __METHOD__ )->needs_long( $needs_long );
	}

	/**
	 * Whether the work waits for a worker without a browser.
	 *
	 * @since 7.3.0
	 * @access private
	 */
	public function is_waiting_for_long(): bool {
		return ! $this->is_over() && $this->row['needs_long'] && WP_Run_Worker::has_loopback();
	}

	/**
	 * Ends this request. The callback is called again. When nothing new happened, that takes a few seconds, so it can
	 * wait for something elsewhere with this. Only for the callback of the type.
	 *
	 * @since 7.3.0
	 *
	 * @return never
	 *
	 * @throws WP_Run_Pause Always.
	 */
	public function pause(): void {
		$this->worker( __METHOD__ )->pause();
	}

	/**
	 * Remembers where the work is, for work with too many items for a step each. Only for the callback of the type.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $where Anything that JSON can store. In $saved from then on.
	 */
	public function save( $where ): void {
		$saved                = json_decode( WP_Run_Store::get( $this->id )['saved'] ?? '[]', true );
		$saved[ $this->part ] = $where;
		$json                 = (string) wp_json_encode( $saved );
		$this->worker( __METHOD__ )->save( $json );
		$this->row['saved'] = $json;
	}

	/**
	 * Returns the worker.
	 *
	 * @since 7.3.0
	 *
	 * @param string $method Name of the method that needs it.
	 *
	 * @throws LogicException If there is none.
	 */
	private function worker( string $method ): WP_Run_Worker {
		if ( ! $this->worker ) {
			/* translators: %s: Name of a method. */
			throw new LogicException( esc_html( sprintf( __( '%s is only for the callback of a run type.' ), $method ) ) );
		}
		return $this->worker;
	}

	/**
	 * Makes JSON from a result, which can be a WP_Error.
	 *
	 * @since 7.3.0
	 * @access private
	 *
	 * @param mixed $value The result.
	 * @return array<string, mixed> The value to store.
	 */
	public static function encode( $value ): array {
		if ( is_wp_error( $value ) ) {
			return array(
				'error' => array(
					'code'    => $value->get_error_code(),
					'message' => $value->get_error_message(),
					'data'    => $value->get_error_data(),
				),
			);
		}
		return array( 'value' => $value );
	}

	/**
	 * Makes a result from stored JSON.
	 *
	 * @since 7.3.0
	 * @access private
	 *
	 * @param string|array<string, mixed> $stored The stored value.
	 * @return mixed The result.
	 */
	public static function decode( $stored ) {
		$stored = is_string( $stored ) ? json_decode( $stored, true ) : $stored;
		if ( isset( $stored['error'] ) ) {
			return new WP_Error( $stored['error']['code'], $stored['error']['message'], $stored['error']['data'] );
		}
		return $stored['value'] ?? null;
	}
}
