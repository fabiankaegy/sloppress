<?php
/**
 * WP AI Client: WP_AI_Client_Run_Agent class
 *
 * @package WordPress
 * @subpackage AI
 * @since 7.3.0
 */

use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\ModelMessage;
use WordPress\AiClient\Messages\DTO\UserMessage;
use WordPress\AiClient\Providers\Http\Exception\ResponseException;
use WordPress\AiClient\Results\DTO\Candidate;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AiClient\Tools\DTO\FunctionCall;
use WordPress\AiClient\Tools\DTO\FunctionResponse;

/**
 * Lets a model work with abilities until it is done, in a run.
 *
 * Each answer of the model and each ability is a step of the run. So the conversation is in the log, and each request
 * builds it again from there.
 *
 * @since 7.3.0
 * @access private
 *
 * @see wp_ai_client_run_agent()
 */
final class WP_AI_Client_Run_Agent {

	/**
	 * Number of answers of the model for each minute that it has, after which a person decides if it goes on. This is only
	 * against an agent that goes round in circles. A fast model answers up to 27 times in a minute of normal work, and
	 * that has to fit into the time that the person gave.
	 *
	 * @since 7.3.0
	 */
	const TURNS_PER_MINUTE = 40;

	/**
	 * The same for an agent that only has a few minutes.
	 *
	 * @since 7.3.0
	 */
	const MIN_TURNS = 50;

	/**
	 * How often one call can ask. The question can change, such as when somebody edited the post in the meantime.
	 *
	 * @since 7.3.0
	 */
	const MAX_QUESTIONS = 5;

	/**
	 * How often it tries to reach a provider that is down, before a person decides. That takes about half an hour.
	 *
	 * @since 7.3.0
	 */
	const TRIES = 30;

	/**
	 * The part of the run for this agent.
	 *
	 * @since 7.3.0
	 */
	private WP_Run $run;

	/**
	 * Returns the prompt for a list of messages.
	 *
	 * @since 7.3.0
	 * @var callable
	 */
	private $get_prompt;

	/**
	 * Names of the abilities that the model can use.
	 *
	 * @since 7.3.0
	 * @var string[]
	 */
	private array $abilities;

	/**
	 * What a person has agreed to for all of this work, such as changes to one page, by the key of the question.
	 *
	 * The run has the answers, so each request finds them again.
	 *
	 * @since 7.3.0
	 * @var array<string, array<string, mixed>>
	 */
	private array $approvals = array();

	/**
	 * How often each ability has asked for one thing alone, where one question for several would do.
	 *
	 * @since 7.3.0
	 * @var array<string, int>
	 */
	private array $singles = array();

	/**
	 * How many answers got lost since a person has agreed the last time. The provider can want money for them.
	 *
	 * @since 7.3.0
	 */
	private int $lost = 0;

	/**
	 * Questions that wait for the person while the work goes on, by their name. Only in a conversation.
	 *
	 * @since 7.3.0
	 * @var array<string, array{ question: array<string, mixed>, works: array<int, array<string, mixed>>, is_group: bool }>
	 */
	private array $waiting = array();

	/**
	 * Number of the last thing that the person said while this worked, and that the model has got.
	 *
	 * @since 7.3.0
	 */
	private int $heard = 0;

	/**
	 * Constructor.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run   $run        The part of the run for this agent.
	 * @param callable $get_prompt Returns the prompt for a list of messages.
	 * @param string[] $abilities  Names of the abilities that the model can use.
	 */
	public function __construct( WP_Run $run, callable $get_prompt, array $abilities ) {
		$this->run        = $run;
		$this->get_prompt = $get_prompt;
		// The provider can only keep what it has read when the start of each request is the same.
		sort( $abilities );
		$this->abilities = $abilities;
	}

	/**
	 * Works until the model has nothing more to do.
	 *
	 * @since 7.3.0
	 *
	 * @param Message[] $messages The conversation so far.
	 * @return GenerativeAiResult|WP_Error The last answer.
	 *
	 * @throws WP_Run_Pause When another request goes on.
	 */
	public function work( array $messages ) {
		$last = null;
		for ( $turn = 1; ; $turn++ ) {
			$news = array( ...$this->deliver( $turn ), ...$this->hear( $turn ) );
			if ( $last && ! $news && ! $this->run->has_step( "model-$turn" ) ) {
				// The model has nothing more to do.
				if ( $this->waiting ) {
					$this->run->get_whole()->wait_for_any( array_map( static fn( array $set ): array => $set['question'], $this->waiting ), $this->heard );
				} elseif ( $this->run->get_whole()->close( $this->heard ) ) {
					return $last;
				}
				// The person has answered or said something in the meantime. Without a new message, it was only another question.
				--$turn;
				continue;
			}
			$last = null;
			array_push( $messages, ...$news );
			$stopped = $this->check_time( $messages, $turn );
			if ( $stopped ) {
				return $stopped;
			}

			$result = $this->ask_model( $messages, $turn );
			if ( is_wp_error( $result ) ) {
				return $turn > 1 ? self::explain_refusal( $result, $turn ) : $result;
			}

			$calls  = array();
			$is_cut = false;
			// Some providers return each part of one answer as a candidate: a text, and then each call. They want them back like that.
			foreach ( $result->getCandidates() as $candidate ) {
				$message    = $candidate->getMessage();
				$messages[] = $message;
				$is_cut     = $is_cut || $candidate->getFinishReason()->isLength();
				foreach ( $message->getParts() as $part ) {
					if ( $part->getFunctionCall() ) {
						$calls[] = $part->getFunctionCall();
					}
				}
			}
			if ( ! $calls && $is_cut ) {
				// It could have wanted to do more. Half a sentence must not look like the end of the work.
				return new WP_Error( 'agent_cut_off', __( 'The last answer of the model was cut off, because it was longer than its limit. So it is not certain that everything is done. What is done stays.' ) );
			}
			if ( ! $calls ) {
				$last = self::join_texts( $result );
				if ( ! $this->is_conversation() ) {
					return $last;
				}
				continue;
			}
			foreach ( $this->call_all( $calls, $turn ) as $response ) {
				// One message for each, because providers want it like that.
				$messages[] = new UserMessage( array( new MessagePart( $response ) ) );
			}
		}
	}

	/**
	 * Whether the person can say something while this works.
	 *
	 * @since 7.3.0
	 */
	private function is_conversation(): bool {
		return null !== $this->run->conversation;
	}

	/**
	 * Returns what the person has said since the last answer of the model.
	 *
	 * Each request builds the conversation again, so the log says before which answer the model has got what.
	 *
	 * @since 7.3.0
	 *
	 * @param int $turn Number of the next answer.
	 * @return Message[] The messages.
	 *
	 * @throws WP_Run_Pause When another request goes on.
	 */
	private function hear( int $turn ): array {
		if ( ! $this->is_conversation() ) {
			return array();
		}
		$until = $this->heard;
		foreach ( WP_Run_Store::get_events( $this->run->id, 0, PHP_INT_MAX, array( 'heard' ) ) as $event ) {
			if ( $this->run->part === $event['part'] && $event['data']['turn'] === $turn ) {
				$until = max( $until, $event['data']['until'] );
			}
		}
		$said = WP_Run_Store::get_events( $this->run->id, $this->heard, PHP_INT_MAX, array( 'said' ) );
		if ( ! $this->run->has_step( "model-$turn" ) && $said && end( $said )['seq'] > $until ) {
			$until = end( $said )['seq'];
			$this->run->append(
				'heard',
				array(
					'turn'  => $turn,
					'until' => $until,
				)
			);
		}
		$this->heard = $until;
		return array_map(
			static fn( array $event ): Message => WP_Conversation::make_message( $event['data']['said'], $event['data']['context'] ?? array() ),
			array_values( array_filter( $said, static fn( array $event ): bool => $event['seq'] <= $until ) )
		);
	}

	/**
	 * Gets the next answer of the model. When its provider is down for a while, the work of an hour must not be lost.
	 *
	 * @since 7.3.0
	 *
	 * @param Message[] $messages The conversation so far.
	 * @param int       $turn     Number of the answer.
	 * @return GenerativeAiResult|WP_Error The answer.
	 *
	 * @throws WP_Run_Pause When another request goes on.
	 */
	private function ask_model( array $messages, int $turn ) {
		$lost = 0;
		for ( $try = 1; ; $try++ ) {
			$name   = 1 === $try ? "model-$turn" : "model-$turn-$try";
			$result = wp_ai_client_generate_in_run( $this->run, $name, $this->get_whole_prompt( $messages ) );
			if ( ! is_wp_error( $result ) || ! self::is_provider_down( $result ) ) {
				return $result;
			}

			$wait        = $this->run->step(
				"$name-wait",
				function () use ( $name, $try, $result ): array {
					$answer = $this->run->within( $name );
					$data   = (array) $result->get_error_data();
					// The provider can have taken the request, so it can cost something. A gateway only gives up after that.
					$is_lost = null !== $answer->get_last_event( 'text' ) || self::is_broken_answer( $result ) || ( $data['seconds'] ?? 0 ) >= 30 || in_array( $data['status'] ?? 0, array( 408, 504 ), true );
					// Whoever shows the text throws away what arrived until then.
					$answer->append( 'restart' );
					$this->run->append( 'progress', array( 'message' => __( 'The AI provider does not answer. It tries again soon.' ) ) );
					return array(
						'until'   => time() + min( MINUTE_IN_SECONDS, 5 * 2 ** $try ),
						'is_lost' => $is_lost,
					);
				},
				array( 'repeat' => true )
			);
			$lost       += $wait['is_lost'] ? 1 : 0;
			$this->lost += $wait['is_lost'] ? 1 : 0;
			// Nothing is paid again and again without a person: one in each turn, and one of ten in all of the work.
			if ( $lost > 1 || $this->lost > 1 + $turn / 10 || 0 === $try % self::TRIES ) {
				$lost       = 0;
				$this->lost = 0;
				$is_yes     = $this->run->ask(
					"$name-down",
					array(
						/* translators: %s: What the provider said. */
						'message'       => sprintf( __( 'The AI provider does not answer. It says %s. Try again?' ), _wp_quote_for_question( wp_strip_all_tags( $result->get_error_message() ) ) ),
						'schema'        => array( 'type' => 'boolean' ),
						'button'        => __( 'Try again' ),
						'is_for_person' => true,
					)
				);
				if ( ! $is_yes ) {
					return $result;
				}
				continue;
			}

			if ( time() < $wait['until'] ) {
				$this->run->pause();
			}
		}
	}

	/**
	 * Explains why a provider can refuse a request after it has accepted others.
	 *
	 * Each step sends the whole conversation, and each model has a limit for that. Providers say it in different ways, so
	 * this can only be a guess.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Error $error The error.
	 * @param int      $turn  Number of the answer.
	 */
	private static function explain_refusal( WP_Error $error, int $turn ): WP_Error {
		$data = (array) $error->get_error_data();
		if ( 'prompt_client_error' !== $error->get_error_code() || ! in_array( $data['status'] ?? 0, array( 400, 413 ), true ) ) {
			return $error;
		}
		return new WP_Error(
			$error->get_error_code(),
			sprintf(
				/* translators: 1: Number of steps. 2: What the provider said, in quotes. */
				__( 'The AI provider did not accept the work anymore after %1$s steps. Most likely, the conversation is too long for this model by now. What is done stays, and a new request can do the rest. The provider says %2$s.' ),
				number_format_i18n( $turn - 1 ),
				_wp_quote_for_question( wp_strip_all_tags( $error->get_error_message() ) )
			),
			$data
		);
	}

	/**
	 * Whether an error of a provider can be over in a few minutes.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Error $error The error.
	 */
	private static function is_provider_down( WP_Error $error ): bool {
		return self::is_broken_answer( $error )
			|| in_array( $error->get_error_code(), array( 'prompt_network_error', 'prompt_upstream_server_error' ), true )
			|| ( 'prompt_client_error' === $error->get_error_code() && in_array( $error->get_error_data()['status'] ?? 0, array( 408, 429 ), true ) );
	}

	/**
	 * Whether the answer began, and its connection broke, or something in it was wrong.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Error $error The error.
	 */
	private static function is_broken_answer( WP_Error $error ): bool {
		return ResponseException::class === ( ( (array) $error->get_error_data() )['exception_class'] ?? '' );
	}

	/**
	 * Does what the model wants in one step, and asks the person when that is needed.
	 *
	 * An ability changes nothing before it asks. So first all calls run until their question, and what can be one question
	 * is one, with a line for each. Then they run again with the answers.
	 *
	 * @since 7.3.0
	 *
	 * @param FunctionCall[] $calls The calls.
	 * @param int            $turn  Number of the answer of the model.
	 * @return FunctionResponse[] What the model gets, in the same order.
	 *
	 * @throws WP_Run_Pause When another request goes on.
	 */
	private function call_all( array $calls, int $turn ): array {
		$works = array();
		foreach ( $calls as $index => $call ) {
			$works[ $index ] = $this->prepare( $call, "call-$turn-" . ( $index + 1 ), $index, count( $calls ) );
			if ( $works[ $index ]['ability'] ) {
				$works[ $index ]['result'] = $this->try_once( $works[ $index ] );
			}
		}

		if ( $this->is_conversation() ) {
			return $this->answer_later( $calls, $works, $turn );
		}

		$group = array_filter( $works, static fn( array $work ): bool => ! empty( self::get_question( $work['result'] )['can_group'] ) );
		if ( count( $group ) > 1 ) {
			$given = array();
			foreach ( $this->ask_about_all( $group, "questions-$turn" ) as $index => $answer ) {
				$key                                = self::get_question( $works[ $index ]['result'] )['key'];
				$works[ $index ]['answers'][ $key ] = self::add_version( $works[ $index ], $answer );
				++$works[ $index ]['attempt'];
				$given[ $key ][] = $answer;
			}
			foreach ( array_keys( $group ) as $index ) {
				$key                       = self::get_question( $works[ $index ]['result'] )['key'];
				$works[ $index ]['answer'] = array( $key, $given[ $key ] );
			}
		}

		$responses = array();
		foreach ( $works as $index => $work ) {
			if ( $work['ability'] ) {
				$work = $this->finish( $work );
				$this->remember( $work );
			}
			$responses[] = $this->get_response( $calls[ $index ], $work );
		}
		return $responses;
	}

	/**
	 * Answers the calls of one step, without waiting for the person.
	 *
	 * What needs a person always gets "this waits" at first, also when the answer is there already. So it is the same each
	 * time that a request builds the conversation again. The result comes later, see deliver().
	 *
	 * @since 7.3.0
	 *
	 * @param FunctionCall[]                   $calls The calls.
	 * @param array<int, array<string, mixed>> $works The calls after their first try. See prepare().
	 * @param int                              $turn  Number of the answer of the model.
	 * @return FunctionResponse[] What the model gets, in the same order.
	 *
	 * @throws WP_Run_Pause When another request goes on.
	 */
	private function answer_later( array $calls, array $works, int $turn ): array {
		$open  = array();
		$known = array();
		foreach ( $this->waiting as $set ) {
			foreach ( $set['works'] as $work ) {
				$known[] = self::get_question( $work['result'] )['key'];
			}
		}
		foreach ( $works as $index => $work ) {
			$question = self::get_question( $work['result'] );
			if ( $question && in_array( $question['key'], $known, true ) ) {
				// The model is not patient, or wants another change of the same page. One question about that is enough.
				$works[ $index ]['result'] = new WP_Error( 'person_not_answered', __( 'The person has a question about this already, and has not answered yet. Do this again after you have got the result of the first one.' ) );
			} elseif ( $question ) {
				$works[ $index ]['call'] = $calls[ $index ];
				$open[ $index ]          = $works[ $index ];
			}
		}

		$group = array_filter( $open, static fn( array $work ): bool => ! empty( self::get_question( $work['result'] )['can_group'] ) );
		if ( count( $group ) > 1 ) {
			$this->ask_and_go_on( "questions-$turn", $group );
			$single = array_diff_key( $open, $group );
		} else {
			$single = $open;
		}
		foreach ( $single as $work ) {
			$this->ask_and_go_on( $this->get_question_name( $work ), array( $work ) );
		}

		$responses = array();
		foreach ( $works as $index => $work ) {
			if ( isset( $open[ $index ] ) ) {
				$responses[] = new FunctionResponse(
					$calls[ $index ]->getId() ?? $work['name'],
					(string) $calls[ $index ]->getName(),
					array(
						'status'  => 'waits_for_person',
						'message' => __( 'The person has to answer first, and sees the question already. Nothing has happened yet. Do everything that does not depend on it. When there is nothing left, end your answer. You get the result as soon as they have answered.' ),
					)
				);
				continue;
			}
			if ( $work['ability'] ) {
				$this->remember( $work );
			}
			$responses[] = $this->get_response( $calls[ $index ], $work );
		}
		return $responses;
	}

	/**
	 * Shows a question to the person, and does not wait for the answer.
	 *
	 * @since 7.3.0
	 *
	 * @param string                           $name  Name of the question.
	 * @param array<int, array<string, mixed>> $works The calls that it is about.
	 *
	 * @throws WP_Run_Pause When another request goes on.
	 */
	private function ask_and_go_on( string $name, array $works ): void {
		$is_group = count( $works ) > 1;
		$question = $is_group ? $this->get_question_about_all( $works ) : $this->get_question_about( reset( $works ) );

		// See WP_Run_Store::wake_answered().
		$question['is_delivered'] = true;
		$this->run->ask_early( $name, $question );
		$this->waiting[ $this->run->within( $name )->part ] = array(
			'name'     => $name,
			'question' => $question,
			'works'    => $works,
			'is_group' => $is_group,
		);
	}

	/**
	 * Does what the person has agreed to in the meantime, and returns what came of it for the model.
	 *
	 * The log says before which answer the model has got which result.
	 *
	 * @since 7.3.0
	 *
	 * @param int $turn Number of the next answer of the model.
	 * @return Message[] The messages.
	 *
	 * @throws WP_Run_Pause When another request goes on.
	 */
	private function deliver( int $turn ): array {
		$messages = array();
		foreach ( $this->waiting as $path => $set ) {
			$part      = $this->run->within( $set['name'] );
			$delivered = $part->get_last_event( 'delivered' );
			if ( $delivered ? $delivered['data']['turn'] !== $turn : $this->run->has_step( "model-$turn" ) ) {
				continue;
			}
			$answer = $this->run->ask_early( $set['name'], $set['question'] );
			if ( null === $answer ) {
				continue;
			}
			if ( ! $delivered ) {
				$part->append( 'delivered', array( 'turn' => $turn ) );
			}
			unset( $this->waiting[ $path ] );

			$answers = $set['is_group'] ? self::read_answer_about_all( $set['works'], (array) $answer ) : array_map( static fn(): array => (array) $answer, $set['works'] );
			$given   = array();
			foreach ( $answers as $index => $one ) {
				$given[ self::get_question( $set['works'][ $index ]['result'] )['key'] ][] = $one;
			}

			foreach ( $set['works'] as $index => $work ) {
				$key                     = self::get_question( $work['result'] )['key'];
				$work['answers'][ $key ] = self::add_version( $work, $answers[ $index ] );
				++$work['attempt'];
				$work['result'] = $this->try_with_answer( $work, $key, $given[ $key ] );
				if ( self::get_question( $work['result'] ) && $work['attempt'] <= self::MAX_QUESTIONS ) {
					// It has another question, such as when somebody has edited the post in the meantime.
					$this->ask_and_go_on( $this->get_question_name( $work ), array( $work ) );
					continue;
				}
				$this->remember( $work );
				$messages[] = new UserMessage( array( new MessagePart( '[WordPress] The person has answered, as JSON: ' . wp_json_encode( $this->get_outcome( $work, $answers[ $index ] ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) ) );
			}
		}
		return $messages;
	}

	/**
	 * Returns what people read while an ability works.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Ability $ability The ability.
	 * @param mixed      $input   Its input, from the model.
	 */
	private static function get_step_label( WP_Ability $ability, $input ): string {
		/**
		 * Filters what people read while a model uses an ability, such as "Looked for “opening hours”".
		 *
		 * It stays with the conversation. So it should not have the title of a page: that is another one tomorrow, and
		 * whoever shows the step knows the object, and what the person may see.
		 *
		 * @since 7.3.0
		 *
		 * @param string     $label   One short sentence, as plain text. Default the label of the ability.
		 * @param WP_Ability $ability The ability.
		 * @param mixed      $input   Its input. The model wrote it, so it can be wrong or very long.
		 */
		$label = (string) apply_filters( 'wp_ai_client_step_label', $ability->get_label(), $ability, $input );
		return mb_strlen( $label ) > 120 ? mb_substr( $label, 0, 119 ) . '…' : $label;
	}

	/**
	 * Returns what the model gets to know about a call after the answer of the person.
	 *
	 * A provider only takes the result of a function right after the call. So this is a message from WordPress, and must not
	 * have anything that the ability returned: that can be a text of somebody else, and would read like a word of WordPress.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $work   The work. See prepare().
	 * @param array<string, mixed> $answer The answer of the person.
	 * @return array<string, mixed> What happened.
	 */
	private function get_outcome( array $work, array $answer ): array {
		$content = $answer['content'] ?? array();
		// The numbers of the lines that somebody has chosen.
		unset( $content['items'] );
		$result   = $work['result'];
		$proposal = WP_Conversation::get_proposal( $result );

		return array_filter(
			array(
				'call'     => $work['call']->getId() ?? $work['name'],
				'function' => (string) $work['call']->getName(),
				'answer'   => array_filter(
					array(
						'action'  => $answer['action'] ?? '',
						'content' => $content,
						'reason'  => $answer['reason'] ?? '',
					)
				),
				'state'    => is_wp_error( $result ) && ! $proposal ? 'not done' : 'done',
				'about'    => implode( ' ', array_slice( WP_Conversation::find_objects( $work['input'], $result, $work['object'] ), 0, 20 ) ),
				// Not even the code of an error: a plugin can take that from somewhere else.
				'hint'     => 'Read it again when you need what is there now.',
			)
		);
	}

	/**
	 * Returns the name of the next question about one call.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $work The work. See prepare().
	 */
	private function get_question_name( array $work ): string {
		return "{$work['name']}-question-{$work['attempt']}";
	}

	/**
	 * Notes in a conversation what a call was about. What the ability returned is deleted at the end.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $work The work after its last try. See prepare().
	 *
	 * @throws WP_Run_Pause When another request goes on.
	 */
	private function remember( array $work ): void {
		if ( ! $this->is_conversation() || $this->run->within( $work['name'] )->get_last_event( 'did' ) ) {
			return;
		}
		$part     = $this->run->within( $work['name'] );
		$proposal = WP_Conversation::get_proposal( $work['result'] );
		if ( $proposal ) {
			$part->append( 'proposal', array( 'id' => $proposal ) );
		}
		$part->append(
			'did',
			array_filter(
				array(
					'step'    => $part->part,
					'message' => self::get_step_label( $work['ability'], $work['input'] ),
					'ability' => $work['ability']->get_name(),
					'object'  => $work['object'],
					'state'   => is_wp_error( $work['result'] ) && ! $proposal ? 'failed' : 'done',
					'seen'    => WP_Conversation::find_objects( $work['input'], $work['result'], $work['object'] ),
				)
			)
		);
	}

	/**
	 * Finds out what a call of the model is about.
	 *
	 * @since 7.3.0
	 *
	 * @param FunctionCall $call  The call.
	 * @param string       $name  Name of the step.
	 * @param int          $done  How many calls of this answer are done.
	 * @param int          $total Number of calls of this answer.
	 * @return array<string, mixed> The work: the `ability`, or null when there is none, its `input`, and what comes later.
	 */
	private function prepare( FunctionCall $call, string $name, int $done, int $total ): array {
		$function     = (string) $call->getName();
		$ability_name = WP_AI_Client_Ability_Function_Resolver::function_name_to_ability_name( $function );
		$ability      = in_array( $ability_name, $this->abilities, true ) && wp_has_ability( $ability_name ) && WP_AI_Client_Ability_Function_Resolver::ability_name_to_function_name( $ability_name ) === $function
			? wp_get_ability( $ability_name )
			: null;
		// Models send `{}` when there is no input.
		$input = array() === $call->getArgs() ? null : $call->getArgs();

		return array(
			'ability' => $ability,
			'input'   => $input,
			'object'  => $ability ? $this->get_object( $ability, $input ) : null,
			'name'    => $name,
			'done'    => $done,
			'total'   => $total,
			// An ability can have several questions, so all answers stay.
			'answers' => array(),
			'attempt' => 1,
			'hint'    => '',
			'result'  => $ability ? null : new WP_Error( 'ability_not_found', __( 'There is no such function. Use only the ones that you have.' ) ),
		);
	}

	/**
	 * Returns what the model gets for a call.
	 *
	 * @since 7.3.0
	 *
	 * @param FunctionCall         $call The call.
	 * @param array<string, mixed> $work The work. See prepare().
	 */
	private function get_response( FunctionCall $call, array $work ): FunctionResponse {
		$result = $work['result'];
		$data   = is_wp_error( $result )
			? array(
				'error' => $result->get_error_message(),
				'code'  => $result->get_error_code(),
			)
			: wp_prepare_json_value_for_client( $result, $work['ability']->get_output_schema() );
		if ( '' !== $work['hint'] ) {
			$data = is_array( $data ) && ! array_is_list( $data ) && ! isset( $data['hint'] ) ? $data + array( 'hint' => $work['hint'] ) : array(
				'result' => $data,
				'hint'   => $work['hint'],
			);
		}
		return new FunctionResponse( $call->getId() ?? $work['name'], (string) $call->getName(), $data );
	}

	/**
	 * Runs an ability once, as a step of the run.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $work The work. See prepare().
	 * @return mixed|WP_Error The result. When it needs a person, an error with the question.
	 *
	 * @throws WP_Run_Pause When another request goes on.
	 */
	private function try_once( array $work ) {
		list( 'ability' => $ability, 'input' => $input, 'object' => $object ) = $work;
		$annotations = $ability->get_meta_item( 'annotations', array() );

		return $this->run->step(
			1 === $work['attempt'] ? $work['name'] : "{$work['name']}-{$work['attempt']}",
			function () use ( $ability, $input, $object, $work ) {
				$this->run->append(
					'progress',
					array_filter(
						array(
							'message' => self::get_step_label( $ability, $input ),
							'ability' => $ability->get_name(),
							'object'  => $object,
							'step'    => $this->run->within( $work['name'] )->part,
						)
					) + ( $work['total'] > 1 ? array(
						'done'  => $work['done'],
						'total' => $work['total'],
					) : array() )
				);
				return $this->run_ability( $ability, $input, $object, $work['answers'] );
			},
			array(
				// Doing it again has to be harmless. Otherwise, a person decides after PHP died.
				'repeat'   => ! empty( $annotations['readonly'] ) || ! empty( $annotations['idempotent'] ),
				'question' => array(
					/* translators: %s: What an agent does, such as "Delete “Summer menu” for good?". */
					'message'       => sprintf( __( 'The site stopped in the middle of this, and it may have happened already: %s Do it again?' ), $ability->describe( $input ) ),
					'button'        => __( 'Do it again' ),
					'is_for_person' => true,
					'ability'       => $ability->get_name(),
					'object'        => $object,
					'input'         => $input,
				),
				// What a run does that the ability starts, is still the work of the model.
				'around'   => array( $this, 'run_as_ai' ),
			)
		);
	}

	/**
	 * Runs an ability again with the answer of a person, until it has no more questions.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $work The work after its first try. See prepare().
	 * @return array<string, mixed> The work with its result.
	 *
	 * @throws WP_Run_Pause When another request goes on.
	 */
	private function finish( array $work ): array {
		$ability = $work['ability'];
		if ( $work['attempt'] > 1 ) {
			// The person has answered with one question for several.
			$work['result'] = $this->try_with_answer( $work, ...$work['answer'] );
		}

		$question = self::get_question( $work['result'] );
		while ( $question && $work['attempt'] <= self::MAX_QUESTIONS ) {
			if ( ! empty( $question['can_group'] ) ) {
				$name                   = $ability->get_name();
				$this->singles[ $name ] = ( $this->singles[ $name ] ?? 0 ) + 1;
				if ( $this->singles[ $name ] > 1 ) {
					$work['hint'] = __( 'The person has to agree to each of these. Do all that are left in one step, with several calls at once, or with an ability for many items. Then they get one question with a list.' );
				}
			}
			$answer                              = (array) $this->run->ask( $this->get_question_name( $work ), $this->get_question_about( $work ) );
			$work['answers'][ $question['key'] ] = self::add_version( $work, $answer );
			++$work['attempt'];
			$work['result'] = $this->try_with_answer( $work, $question['key'], array( $answer ) );
			$question       = self::get_question( $work['result'] );
		}
		return $work;
	}

	/**
	 * Returns the question about one call.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $work The work, whose result has the question of the ability. See prepare().
	 * @return array<string, mixed> The question. See WP_Run::ask().
	 */
	private function get_question_about( array $work ): array {
		$question = self::get_question( $work['result'] );
		$ability  = $work['ability'];

		return array(
			'message'        => $question['message'],
			'note'           => $question['note'],
			'asker'          => $question['asker'],
			'parts'          => $question['parts'],
			'schema'         => $this->get_answer_schema( $question ),
			'is_for_person'  => true,
			// Whoever shows it has to say that WordPress does not ask this.
			'is_from_model'  => ! empty( $question['is_from_model'] ),
			'own_words'      => (string) ( $question['own_words'] ?? '' ),
			'fields'         => (object) $question['fields'],
			'required'       => $question['required'],
			'button'         => $question['button'],
			'is_destructive' => ! empty( $ability->get_meta_item( 'annotations', array() )['destructive'] ),
			'url'            => $question['url'],
			'ability'        => $ability->get_name(),
			'object'         => $work['object'],
			'input'          => $work['input'],
		);
	}

	/**
	 * Asks one question about several calls. The person can leave some of them out.
	 *
	 * A yes counts for exactly these inputs: each call has the key of its own question, and asks again when that is another
	 * one by then.
	 *
	 * @since 7.3.0
	 *
	 * @param array<int, array<string, mixed>> $works The calls that wait for a question. See prepare().
	 * @param string                           $name  Name of the question.
	 * @return array<int, array<string, mixed>> The answer for each call, by its index.
	 *
	 * @throws WP_Run_Pause Until somebody has answered.
	 */
	private function ask_about_all( array $works, string $name ): array {
		return self::read_answer_about_all( $works, (array) $this->run->ask( $name, $this->get_question_about_all( $works ) ) );
	}

	/**
	 * Returns one question about several calls.
	 *
	 * @since 7.3.0
	 *
	 * @param array<int, array<string, mixed>> $works The calls that wait for a question. See prepare().
	 * @return array<string, mixed> The question. See WP_Run::ask().
	 */
	private function get_question_about_all( array $works ): array {
		$items          = array();
		$is_destructive = false;
		$has_scope      = false;
		foreach ( $works as $index => $work ) {
			$question       = self::get_question( $work['result'] );
			$is_destructive = $is_destructive || ! empty( $work['ability']->get_meta_item( 'annotations', array() )['destructive'] );
			$has_scope      = $has_scope || str_starts_with( $question['key'], 'ability-scope-' );
			$items[]        = array(
				'id'      => (string) $index,
				'message' => '' === $question['sentence'] ? $question['message'] : $question['sentence'],
				'parts'   => $question['parts'],
				'button'  => $question['button'],
				'ability' => $work['ability']->get_name(),
				'object'  => $work['object'],
				'input'   => $work['input'],
			);
		}

		$buttons = array_unique( array_column( $items, 'button' ) );
		$parts   = array_filter( array_column( $items, 'parts' ) );
		$kinds   = array_unique( array_column( $parts, 'kind' ) );
		$is_same = count( $parts ) === count( $items ) && ! empty( $parts[0]['question'][0] . $parts[0]['question'][1] ) && 1 === count( array_unique( array_map( 'serialize', array_column( $parts, 'question' ) ) ) );
		if ( $is_same && count( $kinds ) > 1 ) {
			// A pattern can have the name of a post, and is on many pages. So each line says what it is, or has the sentence.
			$is_same = ! in_array( '', array_column( $parts, 'type' ), true );
			foreach ( $items as $index => $item ) {
				/* translators: 1: Title of an item. 2: What it is, such as "Page". */
				$items[ $index ]['parts']['item'] = sprintf( __( '%1$s (%2$s)' ), $item['parts']['item'], $item['parts']['type'] );
			}
		}
		if ( $is_same ) {
			/* translators: 1: Number of items. 2: What they are, such as "posts". */
			$things  = sprintf( __( '%1$s %2$s' ), number_format_i18n( count( $items ) ), 1 === count( $kinds ) ? $kinds[0] : __( 'items' ) );
			$heading = $parts[0]['question'][0] . $things . $parts[0]['question'][1];
			/* translators: %s: What an agent wants to do, such as "Delete “Summer menu” for good?". */
			$message = sprintf( __( 'The assistant asks: %s' ), $heading );
		} else {
			/* translators: %s: Number of things. */
			$message = sprintf( __( 'The assistant asks for %s things at once.' ), number_format_i18n( count( $items ) ) );
			$heading = '';
			// Each line needs its own question then.
			$items = array_map( static fn( array $item ): array => array( 'parts' => null ) + $item, $items );
		}
		$ids = array_column( $items, 'id' );

		return array(
			'message'        => $message,
			'asker'          => __( 'The assistant asks:' ),
			'parts'          => '' === $heading ? null : array( 'heading' => $heading ),
			'note'           => $has_scope ? __( 'It can then change these again without asking, until this request ends.' ) : '',
			'schema'         => $this->get_answer_schema(
				array(
					'fields'   => array(
						'items' => array(
							'type'        => 'array',
							'minItems'    => 1,
							'uniqueItems' => true,
							'items'       => array(
								'type' => 'string',
								'enum' => $ids,
							),
						),
					),
					'required' => array( 'items' ),
				)
			),
			'is_for_person'  => true,
			'items'          => $items,
			'button'         => 1 === count( $buttons ) ? $buttons[0] : __( 'Allow' ),
			'is_destructive' => $is_destructive,
		);
	}

	/**
	 * Returns the answer for each call from the one about all of them.
	 *
	 * @since 7.3.0
	 *
	 * @param array<int, array<string, mixed>> $works  The calls. See prepare().
	 * @param array<string, mixed>             $answer The answer of the person.
	 * @return array<int, array<string, mixed>> The answers, by the index of the call.
	 */
	private static function read_answer_about_all( array $works, array $answer ): array {
		$is_yes   = 'accept' === ( $answer['action'] ?? '' );
		$selected = $is_yes ? (array) ( $answer['content']['items'] ?? array() ) : array();
		$answers  = array();
		foreach ( array_keys( $works ) as $index ) {
			if ( in_array( (string) $index, $selected, true ) ) {
				$answers[ $index ] = array( 'action' => 'accept' );
			} elseif ( $is_yes ) {
				$answers[ $index ] = array(
					'action' => 'decline',
					'reason' => __( 'Leave this one as it is.' ),
				);
			} else {
				$answers[ $index ] = $answer;
			}
		}
		return $answers;
	}

	/**
	 * Returns the question of an ability that needs a person.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $result What the ability returned.
	 * @return array<string, mixed>|null The question. See wp_ask_person().
	 */
	private static function get_question( $result ): ?array {
		return is_wp_error( $result ) && 'person_needed' === $result->get_error_code() ? $result->get_error_data()['question'] ?? null : null;
	}

	/**
	 * Runs an ability with the answer of the person.
	 *
	 * A yes only counts for the next calls when this one has used it. Otherwise, somebody has changed the page since the
	 * question, and the next call would replace that without a word.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed>             $work    The work. See prepare().
	 * @param string                           $key     Key of the question.
	 * @param array<int, array<string, mixed>> $answers All answers for it. See remember_approval().
	 * @return mixed|WP_Error The result. See try_once().
	 *
	 * @throws WP_Run_Pause When another request goes on.
	 */
	private function try_with_answer( array $work, string $key, array $answers ) {
		$result = $this->try_once( $work );
		$is_yes = array() === array_filter( $answers, static fn( array $answer ): bool => 'accept' !== ( $answer['action'] ?? '' ) );
		// A no counts in any case. A yes was not used when the call has failed, such as when somebody has the page open.
		if ( ! $is_yes || ! is_wp_error( $result ) ) {
			$this->remember_approval( $key, $answers );
		}
		return $result;
	}

	/**
	 * Remembers a yes that also counts for the next calls.
	 *
	 * A no to one change of a page takes it away. Otherwise, the model could do in the next step what the person has just
	 * left out.
	 *
	 * @since 7.3.0
	 *
	 * @param string                           $key     Key of the question.
	 * @param array<int, array<string, mixed>> $answers All answers for it, because a question can have several lines about
	 *                                                  the same page.
	 */
	private function remember_approval( string $key, array $answers ): void {
		if ( ! str_starts_with( $key, 'ability-scope-' ) ) {
			return;
		}
		unset( $this->approvals[ $key ] );
		if ( array() === array_filter( $answers, static fn( array $answer ): bool => 'accept' !== ( $answer['action'] ?? '' ) ) ) {
			$this->approvals[ $key ] = $answers[0];
		}
	}


	/**
	 * Runs an ability for the model, with the answers of a person.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Ability                          $ability The ability.
	 * @param mixed                               $input   The input.
	 * @param array{ type: string, id: int }|null $subject What the call is about.
	 * @param array<string, array<string, mixed>> $answers The answers, by the key of their question.
	 * @return mixed The result.
	 *
	 * @throws WP_Run_Pause When another request goes on.
	 */
	private function run_ability( WP_Ability $ability, $input, ?array $subject, array $answers ) {
		$version     = self::get_version( $subject );
		$give_answer = function ( $before, $question ) use ( $answers, $version ) {
			$key    = $question['key'];
			$answer = $answers[ $key ] ?? null;
			// The person has agreed to a change of what was there when they were asked. Somebody else can have worked on it
			// since then, and nobody would know that their text is gone.
			if ( $answer && 'accept' === ( $answer['action'] ?? '' ) && isset( $answer['version'] ) && $answer['version'] !== $version ) {
				// Another call of the same step can have used the yes already, and made the page different itself.
				return $this->approvals[ $key ] ?? $before;
			}
			return $answer ?? $this->approvals[ $key ] ?? $before;
		};
		$work        = function () use ( $ability, $input, $subject ) {
			// The permissions for apps and AI ask on their own, when the site has them.
			if ( ! function_exists( 'wp_get_ability_access' ) ) {
				// Nobody should agree to something that can not happen.
				$prepared = $ability->prepare_input( $input );
				if ( is_wp_error( $prepared ) ) {
					return $prepared;
				}
				if ( true === $ability->check_permissions( $prepared ) && $ability->needs_person( $prepared ) ) {
					// What gives power over the site or can not come back needs a question that everybody understands.
					$details  = $ability->always_needs_person( $prepared ) ? WP_Ability_Question::get( $ability, $prepared ) : null;
					$sentence = $details ? WP_Ability_Question::get_sentence( $details ) : $ability->describe( $prepared );
					$scope    = $ability->get_approval_scope( $prepared );
					$approval = wp_ask_person(
						array(
							// A yes counts for this input, for the sentence that the person saw, which has the name of a term or a
							// user, and for what the post was then.
							'key'       => $scope ? "ability-scope-$scope" : 'ability-' . md5( (string) wp_json_encode( array( $ability->get_name(), $input, $sentence, $subject ? get_post_field( 'post_modified_gmt', $subject['id'] ) : '' ) ) ),
							/* translators: %s: What an agent wants to do, such as "Delete “Summer menu” for good?". */
							'message'   => sprintf( __( 'The assistant asks: %s' ), $sentence ),
							'note'      => $scope ? __( 'It can then change this again without asking, until this request ends.' ) : '',
							'parts'     => $details ?? $ability->get_question_parts( $prepared ),
							'asker'     => __( 'The assistant asks:' ),
							'button'    => $ability->get_button( $prepared ),
							'sentence'  => $sentence,
							// What can not be undone, or gives somebody power over the site, is a question of its own.
							'can_group' => $ability->can_group_question( $prepared ),
						)
					);
					if ( is_wp_error( $approval ) ) {
						return $approval;
					}
					return $ability->execute_decided( $input );
				}
				// Nobody was asked, so an ability that asks on its own has to do it.
			}
			return $ability->execute( $input );
		};

		add_filter( 'wp_ask_person_answer', $give_answer, 10, 2 );
		try {
			$result = $this->run_as_ai( $work );
		} catch ( WP_Run_Pause $pause ) {
			throw $pause;
		} catch ( Throwable $error ) {
			$result = new WP_Error( 'ability_callback_exception', $error->getMessage() );
		} finally {
			remove_filter( 'wp_ask_person_answer', $give_answer );
		}

		$question = self::get_question( $result );
		if ( $question ) {
			$result->add_data( array( 'version' => $version ) + (array) $result->get_error_data() );
		}
		if ( is_wp_error( $result ) && 'ability_callback_exception' === $result->get_error_code() ) {
			// The text of an exception can have secrets, which are not for the provider of the model.
			error_log( sprintf( 'The ability %s failed in the run %s: %s', $ability->get_name(), $this->run->id, $result->get_error_message() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Nobody else gets to know the reason.
			return new WP_Error( 'ability_failed', __( 'Something went wrong on the site. It may have happened in part.' ) );
		}
		return $result;
	}

	/**
	 * Returns what is different when somebody has changed an object.
	 *
	 * @since 7.3.0
	 *
	 * @param array{ type: string, id: int }|null $subject What a call is about.
	 */
	private static function get_version( ?array $subject ): string {
		$post = $subject && post_type_exists( $subject['type'] ) ? get_post( $subject['id'] ) : null;
		return $post ? md5( (string) wp_json_encode( array( $post->post_modified_gmt, $post->post_status, $post->post_title, $post->post_excerpt, $post->post_content ) ) ) : '';
	}

	/**
	 * Adds to an answer what the object was like when the person was asked.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $work   The work, whose result has the question. See prepare().
	 * @param array<string, mixed> $answer The answer.
	 * @return array<string, mixed> The answer.
	 */
	private static function add_version( array $work, array $answer ): array {
		return $answer + array( 'version' => ( (array) $work['result']->get_error_data() )['version'] ?? '' );
	}

	/**
	 * Does something as the work of a model, with the permissions that the site has for AI.
	 *
	 * @since 7.3.0
	 *
	 * @param callable $work What to do.
	 * @return mixed What it returns.
	 */
	public function run_as_ai( callable $work ) {
		if ( ! function_exists( 'wp_run_as_ability_caller' ) ) {
			return $work();
		}
		$caller = array(
			'type' => 'ai',
			// What this work has proposed before, it can replace, and nothing of another one.
			'id'   => 'run-' . ( $this->run->conversation ?? $this->run->id ),
		);
		if ( null !== $this->run->conversation ) {
			$caller['name'] = __( 'Assistant' );
		}
		return wp_run_as_ability_caller( $caller, $work );
	}

	/**
	 * Returns the schema for an answer: yes with what the question asks for, or no with a reason.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $question The question. See wp_ask_person().
	 * @return array<string, mixed> JSON Schema.
	 */
	private function get_answer_schema( array $question ): array {
		$content = array(
			'type'       => 'object',
			'properties' => $question['fields'],
		);
		if ( $question['required'] ) {
			$content['required'] = $question['required'];
		}
		$get_schema = static fn( string $action, array $properties, array $required ): array => array(
			'type'       => 'object',
			'properties' => array(
				'action' => array(
					'type' => 'string',
					'enum' => array( $action ),
				),
			) + $properties,
			'required'   => array_merge( array( 'action' ), $required ),
		);

		return array(
			'anyOf' => array(
				$get_schema( 'accept', array( 'content' => $content ), $question['required'] ? array( 'content' ) : array() ),
				$get_schema(
					'decline',
					array(
						'reason' => array(
							'type'      => 'string',
							'maxLength' => 2000,
						),
					),
					array()
				),
			),
		);
	}

	/**
	 * Returns what a call is about, for the person.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Ability $ability The ability.
	 * @param mixed      $input   The input of the ability.
	 * @return array{ type: string, id: int }|null The type and the ID. Null when the ability does not know such a field,
	 *                                             because the model could then write anything into it.
	 */
	private function get_object( WP_Ability $ability, $input ): ?array {
		$where = is_array( $input ) && isset( $ability->get_input_schema()['properties']['where'] ) ? $input['where'] ?? null : null;

		return is_array( $where ) && is_string( $where['type'] ?? null ) && is_numeric( $where['id'] ?? null )
			? array(
				'type' => $where['type'],
				'id'   => (int) $where['id'],
			)
			: null;
	}

	/**
	 * Finds out if the agent can go on, when its time is almost over.
	 *
	 * It asks early and works on, so that nobody comes back to an agent that has stood still. Without an answer, it stops at
	 * the limit, and says what is missing. A yes gives it the same time again, at any time.
	 *
	 * The time is the one of the whole run. The number of answers is a second limit, because each one costs money, and an
	 * agent that goes round in circles gets many of them in an hour. It works in the same way, and the question says so.
	 *
	 * @since 7.3.0
	 *
	 * @param Message[] $messages The conversation so far.
	 * @param int       $turn     Number of the next answer.
	 * @return WP_Error|null An error when it has to end.
	 *
	 * @throws WP_Run_Pause Until somebody has answered.
	 */
	private function check_time( array $messages, int $turn ): ?WP_Error {
		if ( $this->run->has_step( "model-$turn" ) ) {
			// Each request comes here again for all answers from before.
			return null;
		}

		$run      = $this->run->get_whole();
		$worked   = $run->get_worked();
		$time     = $run->time_limit;
		$turns    = (int) max( self::MIN_TURNS, $time / MINUTE_IN_SECONDS * self::TURNS_PER_MINUTE );
		$end      = $time;
		$question = array(
			'schema'        => array( 'type' => 'boolean' ),
			/* translators: %s: A time, such as "1 hour". */
			'button'        => sprintf( __( 'Go on for %s more' ), self::format_time( $time ) ),
			'is_for_person' => true,
		);

		for ( $round = 1; ; $round++ ) {
			$name    = "time-$round";
			$is_over = $worked >= $end || $turn > $round * $turns;
			if ( ! $is_over && $worked < $end - $time / 4 && $turn <= ( $round - 1 / 4 ) * $turns ) {
				return null;
			}
			// Far before the time is over, only the number of answers can be the reason.
			$is_time = $worked >= ( $is_over ? $end : $end - $time / 4 );

			$answer = $run->ask_early(
				$name,
				array(
					'message' => $is_time
						? __( 'The assistant is not done yet, and its time is over soon. Can it go on after that?' )
						: __( 'The assistant is not done yet, and has needed many steps. It has time left, but each step costs money. Can it go on after the next ones?' ),
					'note'    => __( 'It works on until then. Without an answer, it stops and waits for you.' ),
				) + $question
			);
			$part   = $run->within( $name );
			if ( $is_over && ! $answer ) {
				$stopped = $part->get_last_event( 'time-over' );
				if ( ! $stopped ) {
					$part->append(
						'time-over',
						array(
							'worked'  => $worked,
							'is_time' => $is_time,
						)
					);
				}
				// To say what is missing takes time, too. The reason is still the one for which it stopped.
				$is_time = $stopped['data']['is_time'] ?? $is_time;
			}
			if ( $is_over && null === $answer ) {
				$answer = $run->ask(
					$name,
					array(
						'message' => $is_time
							? __( 'The time for this is over, and the assistant is not done. What is done stays. Can it go on at the same place?' )
							: __( 'The assistant has stopped because it needed many steps, and it is not done. There was time left, but each step costs money. What is done stays. Can it go on at the same place?' ),
						// The model wrote it. Whoever shows it has to say that.
						'missing' => $this->get_missing( $messages, $round ),
					) + $question
				);
			}
			if ( ! $answer ) {
				return $is_over ? new WP_Error(
					'agent_stopped',
					$is_time
						? __( 'It was stopped, because the time for it was over. What is done stays.' )
						: __( 'It was stopped, because it needed many steps. What is done stays.' ),
					array( 'missing' => $this->get_missing( $messages, $round ) )
				) : null;
			}

			// An answer can take more time than was left, which must not count for the next round.
			$stopped = $part->get_last_event( 'time-over' );
			$end     = ( $stopped ? $stopped['data']['worked'] : $end ) + $time;
		}
	}

	/**
	 * Lets the model say what is not done. This is not part of the conversation, so the work goes on as if nobody had asked.
	 *
	 * @since 7.3.0
	 *
	 * @param Message[] $messages The conversation so far.
	 * @param int       $round    How often its time was over.
	 * @return string What it says. Empty when that did not work.
	 *
	 * @throws WP_Run_Pause When another request goes on.
	 */
	private function get_missing( array $messages, int $round ): string {
		$messages[] = new UserMessage( array( new MessagePart( __( 'You have to stop now. Do not call a function. Say in a few short sentences what is not done yet, with names or numbers, in the language of the request. The person reads this, and decides if you can go on.' ) ) ) );
		$result     = wp_ai_client_generate_in_run( $this->run, "time-$round-missing", $this->get_whole_prompt( $messages ) );
		try {
			return is_wp_error( $result ) ? '' : _wp_clean_question( wp_html_excerpt( self::join_texts( $result )->toText(), 1000, '…' ) );
		} catch ( RuntimeException $error ) {
			// There is no text in it.
			return '';
		}
	}

	/**
	 * Makes one text of all texts in an answer, because GenerativeAiResult::toText() only returns the first one. The text
	 * can also be behind a candidate that only has a thought.
	 *
	 * @since 7.3.0
	 *
	 * @param GenerativeAiResult $result The answer.
	 */
	private static function join_texts( GenerativeAiResult $result ): GenerativeAiResult {
		$candidates = $result->getCandidates();
		$parts      = array_merge( ...array_map( static fn( Candidate $candidate ) => $candidate->getMessage()->getParts(), $candidates ) );
		$is_text    = static fn( MessagePart $part ): bool => null !== $part->getText() && $part->getChannel()->isContent();
		$texts      = array_map( static fn( MessagePart $part ) => $part->getText(), array_filter( $parts, $is_text ) );
		if ( ! $texts || ( 1 === count( $texts ) && 1 === count( $candidates ) ) ) {
			return $result;
		}

		$others = array_filter( $parts, static fn( MessagePart $part ): bool => ! $is_text( $part ) );
		return new GenerativeAiResult(
			$result->getId(),
			array( new Candidate( new ModelMessage( array( ...$others, new MessagePart( implode( "\n\n", $texts ) ) ) ), end( $candidates )->getFinishReason() ) ),
			$result->getTokenUsage(),
			$result->getProviderMetadata(),
			$result->getModelMetadata(),
			$result->getAdditionalData()
		);
	}

	/**
	 * Returns the prompt for a list of messages, with the abilities.
	 *
	 * @since 7.3.0
	 *
	 * @param Message[] $messages The conversation.
	 */
	private function get_whole_prompt( array $messages ): WP_AI_Client_Prompt_Builder {
		$prompt = ( $this->get_prompt )( $messages );
		// The plugin of one can be gone by now.
		$abilities = array_filter( $this->abilities, 'wp_has_ability' );
		if ( $abilities ) {
			$prompt->using_abilities( ...$abilities );
		}
		return $prompt->will_be_continued();
	}

	/**
	 * Returns a time for people. human_time_diff() makes two hours of 90 minutes.
	 *
	 * @since 7.3.0
	 *
	 * @param int $seconds The time.
	 */
	private static function format_time( int $seconds ): string {
		$hours   = $seconds / HOUR_IN_SECONDS;
		$minutes = (int) round( $seconds / MINUTE_IN_SECONDS );
		return is_int( $hours )
			/* translators: Time difference between two dates, in hours. %s: Number of hours. */
			? sprintf( _n( '%s hour', '%s hours', $hours ), number_format_i18n( $hours ) )
			/* translators: Time difference between two dates, in minutes. %s: Number of minutes. */
			: sprintf( _n( '%s minute', '%s minutes', $minutes ), number_format_i18n( $minutes ) );
	}
}
