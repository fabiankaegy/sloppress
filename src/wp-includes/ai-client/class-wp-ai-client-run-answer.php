<?php
/**
 * WP AI Client: WP_AI_Client_Run_Answer class
 *
 * @package WordPress
 * @subpackage AI
 * @since 7.3.0
 */

use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\Enums\MessagePartChannelEnum;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\ResumableTextGenerationModelInterface;
use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\StreamingTextGenerationModelInterface;
use WordPress\AiClient\Results\ChunkAccumulator;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AiClient\Results\DTO\TokenUsage;
use WordPress\AiClient\Results\Enums\FinishReasonEnum;
use WordPress\AiClient\Results\ValueObjects\CandidateDelta;
use WordPress\AiClient\Results\ValueObjects\GenerativeAiResultChunk;
use WordPress\AiClient\Results\ValueObjects\ToolCallDelta;

/**
 * Writes the answer of a model into the log of a run while it arrives.
 *
 * Each event has what arrived and the position of the provider after it. Both are written together, so the next worker
 * goes on at exactly this place. A model that can not continue starts again when PHP dies, and the readers get a
 * `restart` event, so that they throw away what they have.
 *
 * @since 7.3.0
 * @access private
 *
 * @see wp_ai_client_generate_in_run()
 */
final class WP_AI_Client_Run_Answer {

	/**
	 * Seconds between two events with text.
	 *
	 * @since 7.3.0
	 */
	const INTERVAL = 0.25;

	/**
	 * How often a connection to the provider can break without any progress.
	 *
	 * @since 7.3.0
	 */
	const MAX_FAILURES = 5;

	/**
	 * The part of the run for this answer.
	 *
	 * @since 7.3.0
	 */
	private WP_Run $run;

	/**
	 * The prompt.
	 *
	 * @since 7.3.0
	 */
	private WP_AI_Client_Prompt_Builder $prompt;

	/**
	 * What arrived and is not in the log yet.
	 *
	 * @since 7.3.0
	 * @var array<string, mixed>
	 */
	private array $pending = array();

	/**
	 * When the last event was written.
	 *
	 * @since 7.3.0
	 */
	private float $written = 0;

	/**
	 * Position of the provider after what arrived.
	 *
	 * @since 7.3.0
	 * @var array<string, mixed>|null
	 */
	private ?array $position = null;

	/**
	 * Whether this request has to stop.
	 *
	 * @since 7.3.0
	 */
	private bool $is_stopping = false;

	/**
	 * Constructor.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Run                      $run    The part of the run for this answer.
	 * @param WP_AI_Client_Prompt_Builder $prompt The prompt.
	 */
	public function __construct( WP_Run $run, WP_AI_Client_Prompt_Builder $prompt ) {
		$this->run    = $run;
		$this->prompt = $prompt;
	}

	/**
	 * Gets the answer, or the rest of it.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, mixed>|WP_Error The result as an array.
	 *
	 * @throws WP_Run_Pause When another request goes on.
	 */
	public function generate() {
		$start = microtime( true );
		$model = $this->prompt->get_text_generation_model();
		if ( is_wp_error( $model ) ) {
			return $model;
		}

		$is_resumable   = $model instanceof ResumableTextGenerationModelInterface;
		$last           = $this->run->get_last_event( 'text' );
		$this->position = $last['data']['position'] ?? null;

		if ( ! $is_resumable ) {
			$this->run->needs_long();
			if ( $last ) {
				$this->run->append( 'restart' );
			}
			$this->position = null;
		}

		$failures = 0;
		do {
			$before = $this->position;
			$error  = $this->stream( $model );
			if ( $this->is_stopping ) {
				$this->stop();
			}
			if ( null === $error ) {
				$this->run->needs_long( false );
				return $this->get_result( $model )->toArray();
			}

			// The provider still has the answer. Without a position, trying again would pay a second time.
			$failures = $before === $this->position ? $failures + 1 : 0;
			$is_lost  = null === $this->position || $failures >= self::MAX_FAILURES || in_array( $error->get_error_code(), array( 'prompt_client_error', 'prompt_prevented' ), true );
			if ( ! $is_lost ) {
				sleep( min( 2 ** $failures, 15 ) );
			}
		} while ( ! $is_lost );

		$this->run->needs_long( false );
		// Another request can be the one that decides what to do now, and only this one knows how long it took.
		$error->add_data( array( 'seconds' => round( microtime( true ) - $start ) ) + (array) $error->get_error_data() );
		return $error;
	}

	/**
	 * Follows the stream of the provider until it ends, breaks, or this request is over.
	 *
	 * @since 7.3.0
	 *
	 * @param ModelInterface $model The model.
	 * @return WP_Error|null What went wrong.
	 */
	private function stream( ModelInterface $model ): ?WP_Error {
		$is_resumable = $model instanceof ResumableTextGenerationModelInterface;
		$wait         = function () use ( $is_resumable ): bool {
			try {
				$this->write();
				$this->is_stopping = $this->is_stopping || ( $is_resumable ? ! $this->run->has_time() : $this->run->is_canceled() );
			} catch ( Throwable $error ) {
				// This can be in the middle of a function of cURL, which does not expect exceptions.
				$this->is_stopping = true;
			}
			return ! $this->is_stopping;
		};

		return WP_AI_Client_Response_Stream::with_wait(
			$wait,
			function () use ( $wait, $model ): ?WP_Error {
				// A model can think for minutes before it says something.
				$prompt = clone $this->prompt;
				$prompt->using_request_options( RequestOptions::fromArray( array( RequestOptions::KEY_TIMEOUT => 15.0 * MINUTE_IN_SECONDS ) ) );

				if ( ! $model instanceof StreamingTextGenerationModelInterface ) {
					$result = $prompt->generate_text_result();
					if ( ! is_wp_error( $result ) ) {
						$this->add_result( $model, $result );
						$this->write( true );
					}
					return is_wp_error( $result ) ? $result : null;
				}

				$stream = $prompt->stream_resumable_text_result( $this->position );
				if ( is_wp_error( $stream ) ) {
					return $stream;
				}
				try {
					foreach ( $stream as $chunk ) {
						$is_first = null === $this->position;
						$this->add( $chunk );
						if ( $is_first && $this->position ) {
							// From here on, the provider has the answer, also when PHP dies.
							$this->write( true );
						}
						if ( ! $wait() ) {
							return null;
						}
					}
				} catch ( Throwable $error ) {
					if ( ! $this->is_stopping ) {
						$this->write( true );
					}
					return $prompt->throwable_to_wp_error( $error );
				}
				$this->write( true );
				return null;
			}
		);
	}

	/**
	 * Ends this request. When somebody canceled the run, the provider stops, too.
	 *
	 * @since 7.3.0
	 *
	 * @throws WP_Run_Pause Always.
	 */
	private function stop(): void {
		if ( $this->run->is_canceled() && $this->position ) {
			$this->prompt->cancel_resumable_text( $this->position );
		}
		$this->run->pause();
	}

	/**
	 * Adds a chunk to what goes into the next event.
	 *
	 * @since 7.3.0
	 *
	 * @param GenerativeAiResultChunk $chunk The chunk.
	 */
	private function add( GenerativeAiResultChunk $chunk ): void {
		$this->position = $chunk->getPosition() ?? $this->position;

		// Only the first candidate: a run is a conversation.
		$this->pending['text']    = ( $this->pending['text'] ?? '' ) . $chunk->getDeltaText();
		$this->pending['thought'] = ( $this->pending['thought'] ?? '' ) . $chunk->getReasoningDeltaText();
		if ( null !== $chunk->getId() ) {
			$this->pending['id'] = $chunk->getId();
		}
		if ( $chunk->getTokenUsage() ) {
			$this->pending['usage'] = $chunk->getTokenUsage()->toArray();
		}
		if ( $chunk->getAdditionalData() ) {
			$this->pending['more'] = array_merge( $this->pending['more'] ?? array(), $chunk->getAdditionalData() );
		}
		foreach ( $chunk->getCandidateDeltas() as $candidate ) {
			if ( 0 !== $candidate->getIndex() ) {
				continue;
			}
			if ( $candidate->getFinishReason() ) {
				$this->pending['finish'] = $candidate->getFinishReason()->value;
			}
			foreach ( $candidate->getToolCallDeltas() as $call ) {
				$this->pending['calls'][] = array( $call->getIndex(), $call->getId(), $call->getFunctionName(), $call->getArgumentsFragment() );
			}
			foreach ( $candidate->getParts() as $part ) {
				// What a provider needs back exactly as it was, such as the signature of a thought, or a file.
				if ( null === $part->getText() || null !== $part->getThoughtSignature() ) {
					$data = $part->toArray();
					if ( null !== $part->getText() ) {
						$data['text'] = '';
					}
					$this->pending['parts'][] = $data;
				}
			}
		}
	}

	/**
	 * Adds a result that arrived as a whole.
	 *
	 * @since 7.3.0
	 *
	 * @param ModelInterface     $model  The model.
	 * @param GenerativeAiResult $result The result.
	 */
	private function add_result( ModelInterface $model, GenerativeAiResult $result ): void {
		$this->pending['result'] = $result->toArray();

		// Some providers make a candidate of each text and each call of the same answer. Only a prompt that asked for several has alternatives.
		$candidates = $result->getCandidates();
		if ( 1 < ( $model->getConfig()->getCandidateCount() ?? 1 ) ) {
			$candidates = array_slice( $candidates, 0, 1 );
		}
		$texts = array();
		foreach ( $candidates as $candidate ) {
			$text = array();
			foreach ( $candidate->getMessage()->getParts() as $part ) {
				if ( null !== $part->getText() ) {
					$channel          = $part->getChannel()->isThought() ? 'thought' : 'text';
					$text[ $channel ] = ( $text[ $channel ] ?? '' ) . $part->getText();
				}
			}
			foreach ( array_filter( $text, 'strlen' ) as $channel => $value ) {
				$texts[ $channel ][] = $value;
			}
		}
		foreach ( $texts as $channel => $values ) {
			$this->pending[ $channel ] = implode( "\n\n", $values );
		}
	}

	/**
	 * Writes what arrived into the log.
	 *
	 * @since 7.3.0
	 *
	 * @param bool $is_end Optional. Whether it can not wait for more. Default false.
	 */
	private function write( bool $is_end = false ): void {
		if ( ! $this->pending || ( ! $is_end && microtime( true ) - $this->written < self::INTERVAL ) ) {
			return;
		}

		$data          = $this->pending + array( 'text' => '' );
		$this->pending = array();
		$this->written = microtime( true );
		if ( $this->position ) {
			$data['position'] = $this->position;
		}
		$this->run->append( 'text', array_filter( $data, static fn( $value, $key ) => 'text' === $key || '' !== $value, ARRAY_FILTER_USE_BOTH ) );
	}

	/**
	 * Makes the result from the log. It is the same as the one of a request that waits for all of it.
	 *
	 * @since 7.3.0
	 *
	 * @param ModelInterface $model The model.
	 * @return GenerativeAiResult The result.
	 */
	private function get_result( ModelInterface $model ): GenerativeAiResult {
		$events = array();
		$last   = 0;
		do {
			$page = $this->run->get_events( $last );
			foreach ( $page as $event ) {
				$last = $event['seq'];
				if ( $event['part'] !== $this->run->part ) {
					continue;
				}
				if ( 'restart' === $event['type'] ) {
					$events = array();
				} elseif ( 'text' === $event['type'] ) {
					$events[] = $event['data'];
				}
			}
		} while ( $page );

		$accumulator = new ChunkAccumulator( $model->providerMetadata(), $model->metadata() );
		foreach ( $events as $data ) {
			if ( isset( $data['result'] ) ) {
				return GenerativeAiResult::fromArray( $data['result'] );
			}
			$parts = array_map( array( MessagePart::class, 'fromArray' ), $data['parts'] ?? array() );
			if ( isset( $data['thought'] ) ) {
				$parts[] = new MessagePart( $data['thought'], MessagePartChannelEnum::thought() );
			}
			if ( '' !== $data['text'] ) {
				$parts[] = new MessagePart( $data['text'] );
			}
			$accumulator->add(
				new GenerativeAiResultChunk(
					$data['id'] ?? null,
					isset( $data['usage'] ) ? TokenUsage::fromArray( $data['usage'] ) : null,
					$data['more'] ?? array(),
					array(
						new CandidateDelta(
							0,
							$parts,
							isset( $data['finish'] ) ? FinishReasonEnum::from( $data['finish'] ) : null,
							array_map( static fn( array $call ) => new ToolCallDelta( ...$call ), $data['calls'] ?? array() )
						),
					)
				)
			);
		}
		return $accumulator->build();
	}

	/**
	 * Stops the answer at the provider, for a run without a worker.
	 *
	 * @since 7.3.0
	 */
	public function cancel(): void {
		// An agent has several answers, and only the last one can still go on.
		$last     = WP_Run_Store::get_newest_event( $this->run->id, 'text' );
		$position = $last['data']['position'] ?? null;
		if ( $position && str_starts_with( $last['part'] . '/', $this->run->part . '/' ) ) {
			$this->prompt->cancel_resumable_text( $position );
		}
	}
}
