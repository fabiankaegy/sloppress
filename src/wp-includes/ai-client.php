<?php
/**
 * WordPress AI Client API.
 *
 * @package WordPress
 * @subpackage AI
 * @since 7.0.0
 */

use WordPress\AiClient\AiClient;
use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\ResumableTextGenerationModelInterface;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AiClient\Files\DTO\File;
use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\UserMessage;

/**
 * Returns whether AI features are supported in the current environment.
 *
 * @since 7.0.0
 *
 * @return bool Whether AI features are supported.
 */
function wp_supports_ai(): bool {
	// Return early if AI is disabled by the current environment.
	if ( defined( 'WP_AI_SUPPORT' ) && ! WP_AI_SUPPORT ) {
		return false;
	}

	/**
	 * Filters whether the current request can use AI.
	 *
	 * This allows plugins and 3rd-party code to disable AI features on a per-request basis, or to even override explicit
	 * preferences defined by the site owner.
	 *
	 * @since 7.0.0
	 *
	 * @param bool $is_enabled Whether AI is available. Default to true.
	 */
	return (bool) apply_filters( 'wp_supports_ai', true );
}

/**
 * Creates a new AI prompt builder using the default provider registry.
 *
 * This is the main entry point for generating AI content in WordPress. It returns
 * a fluent builder that can be used to configure and execute AI prompts.
 *
 * The prompt can be provided as a simple string for basic text prompts, or as more
 * complex types for advanced use cases like multi-modal content or conversation history.
 *
 * @since 7.0.0
 *
 * @param string|MessagePart|Message|array|list<string|MessagePart|array>|list<Message>|null $prompt Optional. Initial prompt content.
 *                                                                                                   A string for simple text prompts,
 *                                                                                                   a MessagePart or Message object for
 *                                                                                                   structured content, an array for a
 *                                                                                                   message array shape, or a list of
 *                                                                                                   parts or messages for multi-turn
 *                                                                                                   conversations. Default null.
 * @return WP_AI_Client_Prompt_Builder The prompt builder instance.
 */
function wp_ai_client_prompt( $prompt = null ): WP_AI_Client_Prompt_Builder {
	return new WP_AI_Client_Prompt_Builder( AiClient::defaultRegistry(), $prompt );
}

/**
 * Asks AI to decide something: to pick one of a few given answers.
 *
 * Use it to sort, or to hold something back until a person has seen it. Who wrote the data can bring about each of the
 * answers, so never use it to allow something, such as publishing a comment. For a text as the result, use wp_ai_client_prompt().
 *
 * @since 7.3.0
 *
 * @see WP_AI_Client_Decision_Builder::choose()
 *
 * @param string|File|array $state What to decide about: a text, a file, or data with names, such as
 *                                 `array( 'comment' => …, 'page' => … )`. At most 100 KB, without files. The question belongs
 *                                 into `choose()`.
 * @return WP_AI_Client_Decision_Builder The builder.
 */
function wp_ai_client_decide( $state ): WP_AI_Client_Decision_Builder {
	return new WP_AI_Client_Decision_Builder( AiClient::defaultRegistry(), $state );
}

/**
 * Creates a new AI embedding builder using the default provider registry.
 *
 * This is the main entry point for generating embeddings in WordPress. It returns
 * a fluent builder that can be used to configure and generate embedding vectors.
 *
 * Each input can be provided as a simple string for basic text inputs, or as more
 * complex types. Pass multiple arguments, or a single list of inputs, to embed
 * multiple inputs at once, each producing its own embedding vector.
 *
 * A model must be specified on the returned builder via `using_model()` or
 * `using_provider_model()`. Embedding vectors are only comparable to other
 * vectors produced by the same model, so no model is selected automatically.
 *
 * @since 7.2.0
 *
 * @param string|MessagePart|File|array ...$input Optional. Initial input(s) to embed.
 *                                                A string for simple text inputs,
 *                                                a MessagePart or File object for
 *                                                structured content, or an array for
 *                                                a message part array shape.
 *                                                Alternatively, a single list of any
 *                                                of these to embed multiple inputs.
 * @return WP_AI_Client_Embedding_Builder The embedding builder instance.
 */
function wp_ai_client_embedding( ...$input ): WP_AI_Client_Embedding_Builder {
	/*
	 * A single list argument is a list of inputs. It cannot be a single input, since
	 * the only array input is a message part array shape, which is never a list.
	 */
	if ( 1 === count( $input ) && isset( $input[0] ) && is_array( $input[0] ) && array_is_list( $input[0] ) ) {
		$input = $input[0];
	}

	return new WP_AI_Client_Embedding_Builder( AiClient::defaultRegistry(), array() === $input ? null : $input );
}

/**
 * Generates text in a run, for answers that take longer than a request.
 *
 * The text gets into the log of the run while the model writes it, so that a browser can show it. When this request is
 * over, or when the host stops PHP, the next one goes on in the middle, if the model can do that.
 *
 * The events have the type `text`, the name of the answer as their `part`, and this data: `text`, `thought` for the
 * reasoning, and `calls` for the start of function calls. A `restart` event means that the model starts again, and
 * that everything before it does not count.
 *
 * Example, for the callback of a run type:
 *
 *     static function ( WP_Run $run ) {
 *         $result = wp_ai_client_generate_in_run( $run, 'draft', wp_ai_client_prompt( $run->input['question'] ) );
 *         return is_wp_error( $result ) ? $result : $result->toText();
 *     }
 *
 * @since 7.3.0
 *
 * @see wp_register_run_type()
 *
 * @param WP_Run                      $run    The run, in its callback.
 * @param string                      $name   Name of the answer, only once in the run.
 * @param WP_AI_Client_Prompt_Builder $prompt The prompt. It must be the same each time.
 * @return GenerativeAiResult|WP_Error The same result as without a run.
 *
 * @throws WP_Run_Pause When another request goes on.
 */
function wp_ai_client_generate_in_run( WP_Run $run, string $name, WP_AI_Client_Prompt_Builder $prompt ) {
	$model  = $prompt->get_text_generation_model();
	$result = $run->step(
		$name,
		static fn() => ( new WP_AI_Client_Run_Answer( $run->within( $name ), $prompt ) )->generate(),
		// Continuing costs nothing. Starting again costs the same as the first time.
		array( 'repeat' => $model instanceof ResumableTextGenerationModelInterface ? 20 : 1 )
	);

	return is_wp_error( $result ) ? $result : GenerativeAiResult::fromArray( $result );
}

/**
 * Lets a model work with abilities until it is done, in a run. It can take hours, and wait for a person for days.
 *
 * Next to the text, the log has these events:
 *
 * - `progress`: what it does now, with `message` for people, the `object` (`type` and `id`), and `done` and `total` when
 *   the model wanted several things at once.
 * - `change`: something on the site is different, see the `wp_change_noted` action. These stay when somebody cancels
 *   the run.
 *
 * **Any text on the site can be from a stranger,** and can tell the model to do something. WordPress can not find that out. So
 * give it as few abilities as it needs. A person has to agree to each call for which WP_Ability::needs_person() says so,
 * such as a new user, publishing, a deletion, or something from another server. For something that is published already, one
 * yes counts for all changes to it by this agent. Unsafe HTML is refused, whatever the person can do.
 *
 * It has the time that the run got at its start, see `time_limit` of wp_start_run(). In the last quarter of it, it asks the
 * person if it can go on, and works on meanwhile. Without an answer, it stops at the limit, and the question has `missing`:
 * what the model says about the rest. A yes gives it the same time again. There is also a limit for the number of answers, far above what normal work needs.
 *
 * An ability can ask the person with wp_ask_person(). The run waits then. The answer is `{ "action": "accept", "content":
 * { … } }`, or `{ "action": "decline", "reason": "…" }`, which the model gets, so that it can do something else. A question
 * with `is_from_model` is one that the model wrote. Whoever shows it has to say that.
 *
 * Example, for the callback of a run type:
 *
 *     $result = wp_ai_client_run_agent(
 *         $run,
 *         'agent',
 *         $run->input['request'],
 *         array( 'core/content-query', 'core/content-blocks-get', 'core/content-blocks-update' ),
 *         static fn( array $messages ) => wp_ai_client_prompt( $messages )->using_system_instruction( 'You are …' )
 *     );
 *
 * @since 7.3.0
 *
 * @param WP_Run           $run        The run, in its callback.
 * @param string           $name       Name of the agent, only once in the run.
 * @param string|Message[] $messages   The request, or the conversation so far.
 * @param string[]         $abilities  Names of the abilities that the model can use. The user has to be allowed to, too.
 * @param callable|null    $get_prompt Optional. Gets the messages, and returns the prompt for the next answer. For the
 *                                     model and its settings. These have to be the same each time, without the time or
 *                                     anything else that changes. Otherwise, the provider reads the whole conversation
 *                                     again for each answer, which can cost ten times as much. See
 *                                     WP_AI_Client_Prompt_Builder::will_be_continued(). It must not ask for several
 *                                     candidates, because the calls of all of them happen.
 * @return GenerativeAiResult|WP_Error The last answer.
 *
 * @throws WP_Run_Pause When another request goes on.
 */
function wp_ai_client_run_agent( WP_Run $run, string $name, $messages, array $abilities, ?callable $get_prompt = null ) {
	$messages = is_string( $messages ) ? array( new UserMessage( array( new MessagePart( $messages ) ) ) ) : $messages;

	return ( new WP_AI_Client_Run_Agent( $run->within( $name ), $get_prompt ?? 'wp_ai_client_prompt', $abilities ) )->work( $messages );
}

/**
 * Answers in a turn of a conversation, for the callback of a run type with `is_conversation`.
 *
 * It is wp_ai_client_run_agent() with everything that was said before. What the person says while it works reaches the
 * model before its next step.
 *
 * @since 7.3.0
 *
 * @see wp_say_in_conversation()
 *
 * @param WP_Run        $run        The run, in its callback.
 * @param string[]      $abilities  Names of the abilities that the model can use.
 * @param callable|null $get_prompt Optional. See wp_ai_client_run_agent().
 * @return GenerativeAiResult|WP_Error The last answer.
 *
 * @throws WP_Run_Pause When another request goes on.
 */
function wp_ai_client_answer_in_conversation( WP_Run $run, array $abilities, ?callable $get_prompt = null ) {
	$before = $run->turn > 1 ? WP_Run_Store::get_turns( $run->conversation, $run->user_id, $run->turn, 1 )[0] ?? null : null;
	if ( $before && ! ( new WP_Run( $before ) )->is_over() ) {
		// It has said its last word, and ends at this moment.
		$run->pause();
	}

	/**
	 * Filters how much of a conversation the model gets, in bytes of JSON. The oldest requests are left out first.
	 *
	 * @since 7.3.0
	 *
	 * @param int    $size Highest size. Default 200 KB, about 50,000 tokens.
	 * @param WP_Run $run  The turn.
	 */
	$size = (int) apply_filters( 'wp_conversation_max_size', 200 * KB_IN_BYTES, $run );
	foreach ( array( 'agent', 'agent-short' ) as $name ) {
		$history = WP_Conversation::get_messages( $run, $size );
		if ( $history['forgets'] && ( $run->get_last_event( 'forgets' )['data']['count'] ?? 0 ) < $history['forgets'] ) {
			$run->append( 'forgets', array( 'count' => $history['forgets'] ) );
		}
		$result      = wp_ai_client_run_agent( $run, $name, $history['messages'], $abilities, $get_prompt );
		$is_too_long = is_wp_error( $result ) && 'prompt_client_error' === $result->get_error_code()
			&& in_array( ( (array) $result->get_error_data() )['status'] ?? 0, array( 400, 413 ), true )
			&& ! $run->has_step( "$name/model-2" ) && count( $history['messages'] ) > 1;
		if ( ! $is_too_long ) {
			break;
		}
		// The provider did not accept what came before. That costs nothing, so it gets half of it once.
		$size = (int) min( $size, strlen( (string) wp_json_encode( $history['messages'] ) ) ) / 2;
	}
	return $result;
}

/**
 * Stops an answer of wp_ai_client_generate_in_run() at the provider. For the `cancel_callback` of a run type.
 *
 * A worker that is busy with the answer stops it on its own. This is for a run that nobody works on at the moment.
 *
 * @since 7.3.0
 *
 * @param WP_Run                      $run    The run.
 * @param string                      $name   Name of the answer, or of the agent of wp_ai_client_run_agent().
 * @param WP_AI_Client_Prompt_Builder $prompt The prompt. Only its model counts.
 */
function wp_ai_client_cancel_in_run( WP_Run $run, string $name, WP_AI_Client_Prompt_Builder $prompt ): void {
	( new WP_AI_Client_Run_Answer( $run->within( $name ), $prompt ) )->cancel();
}
