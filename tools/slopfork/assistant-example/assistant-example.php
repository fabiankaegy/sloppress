<?php
/**
 * Plugin Name: Assistant: example answers
 * Description: Shows the assistant without an AI. The answers are written in advance, but the pages, the changes, "Publish" and "Undo" are real. It needs no key and sends nothing anywhere. Deactivate it to turn the example off.
 */

use WordPress\AiClient\AiClient;
use WordPress\AiClient\Common\Exception\InvalidArgumentException;
use WordPress\AiClient\Messages\Enums\ModalityEnum;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiProvider;
use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\DTO\ApiKeyRequestAuthentication;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\Http\Enums\RequestAuthenticationMethod;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\DTO\SupportedOption;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\Enums\OptionEnum;
use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\ResumableTextGenerationModelInterface;
use WordPress\AiClient\Providers\OpenAiCompatibleImplementation\AbstractOpenAiCompatibleTextGenerationModel;
use WordPress\AiClient\Results\StreamedGenerativeAiResult;
use WordPress\AiClient\Results\ValueObjects\GenerativeAiResultChunk;

/** Seconds between two words. A test sets it to 0. */
defined( 'ASSISTANT_EXAMPLE_PAUSE' ) || define( 'ASSISTANT_EXAMPLE_PAUSE', 0.03 );

/**
 * Writes what is in the script below, word by word. It sends no request.
 */
class Assistant_Example_Model extends AbstractOpenAiCompatibleTextGenerationModel implements ResumableTextGenerationModelInterface {
	protected function createRequest( HttpMethodEnum $method, string $path, array $headers = array(), $data = null ): Request {
		throw new RuntimeException( 'The example sends no requests.' );
	}

	public function streamResumableTextResult( array $prompt, ?array $position = null ): StreamedGenerativeAiResult {
		return new StreamedGenerativeAiResult( $this->write( $prompt, $position['after'] ?? 0 ), $this->providerMetadata(), $this->metadata() );
	}

	public function cancelResumableText( array $position ): void {}

	private function write( array $prompt, int $after ): Generator {
		$messages = $this->prepareGenerateTextParams( $prompt )['messages'];
		$answer   = self::get_answer( $messages );
		$deltas   = array();
		foreach ( preg_split( '/(?<=\s)/u', $answer['text'] ?? '', -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
			$deltas[] = array( 'content' => $word );
		}
		if ( isset( $answer['call'] ) ) {
			$deltas[] = array(
				'tool_calls' => array(
					array(
						'index'    => 0,
						'id'       => 'call-' . count( $messages ),
						'type'     => 'function',
						'function' => array(
							'name'      => WP_AI_Client_Ability_Function_Resolver::ability_name_to_function_name( $answer['call'][0] ),
							'arguments' => wp_json_encode( $answer['call'][1] ),
						),
					),
				),
			);
		}
		foreach ( $deltas as $number => $delta ) {
			if ( $number < $after ) {
				continue;
			}
			usleep( (int) ( ASSISTANT_EXAMPLE_PAUSE * 1000000 ) );
			$is_last = count( $deltas ) - 1 === $number;
			$chunk   = $this->parseStreamEvent(
				array(
					'id'      => 'example-' . count( $messages ),
					'choices' => array(
						array(
							'index'         => 0,
							'delta'         => $delta,
							'finish_reason' => $is_last ? ( isset( $answer['call'] ) ? 'tool_calls' : 'stop' ) : null,
						),
					),
				)
			);
			yield new GenerativeAiResultChunk( $chunk->getId(), $chunk->getTokenUsage(), $chunk->getAdditionalData(), $chunk->getCandidateDeltas(), array( 'after' => $number + 1 ) );
		}
	}

	/**
	 * Returns the next answer for a conversation.
	 *
	 * It knows two things: to change a text into another one, such as "Change €28 to €32", and to show the newest posts.
	 *
	 * @param array[] $messages The messages, in the format of OpenAI.
	 * @return array A `text`, and a `call` with the name of an ability and its input.
	 */
	private static function get_answer( array $messages ): array {
		$read    = static fn( $message ) => is_array( $message['content'] ?? '' ) ? implode( ' ', array_column( $message['content'], 'text' ) ) : (string) ( $message['content'] ?? '' );
		$request = '';
		$results = array();
		// The answer to a question is a message of its own, after everything else is done.
		$has_answer = false;
		foreach ( $messages as $message ) {
			if ( str_starts_with( $read( $message ), '[WordPress] The person has answered' ) ) {
				$has_answer = true;
			} elseif ( 'user' === $message['role'] ) {
				$request = $read( $message );
				$results = array();
			} elseif ( 'tool' === $message['role'] ) {
				$results[] = json_decode( $read( $message ), true );
			}
		}

		if ( preg_match( '/\[\[pages ([\d ]+)\]\]/', $request, $chosen ) ) {
			if ( ! $results ) {
				return array(
					'text' => 'One question first, because only you know it.',
					'call' => array(
						'core/person-ask',
						array(
							'question' => 'How should the new texts sound?',
							'choices'  => array( 'Short and plain', 'With all details' ),
						),
					),
				);
			}
			if ( ! $has_answer && 'waits_for_person' === ( $results[0]['status'] ?? '' ) ) {
				return array( 'text' => 'I go on as soon as you have answered.' );
			}
			$ids   = array_map( 'intval', explode( ' ', trim( $chosen[1] ) ) );
			$next  = count( $results ) - 2;
			$items = array_values( array_filter( $results[1]['items'] ?? array(), static fn( $item ) => in_array( $item['id'], $ids, true ) && ! empty( $item['blocks'][0]['ref'] ) ) );
			if ( ! isset( $results[1] ) ) {
				return array( 'call' => array( 'core/content-blocks-query', array( 'where' => array( 'only' => 'no_alt_text' ) ) ) );
			}
			if ( isset( $items[ $next ] ) ) {
				return array(
					'call' => array(
						'core/content-blocks-update',
						array(
							'where' => array(
								'type' => $items[ $next ]['type'],
								'id'   => $items[ $next ]['id'],
							),
							'edits' => array(
								array(
									'action'     => 'update',
									'ref'        => $items[ $next ]['blocks'][0]['ref'],
									'attributes' => array( 'alt' => 'Picture for “' . get_the_title( $items[ $next ]['id'] ) . '”' ),
								),
							),
						),
					),
				);
			}
			$changes = array();
			foreach ( array_slice( $results, 2 ) as $result ) {
				if ( preg_match( '/proposal=(\d+)/', $result['error'] ?? '', $proposal ) ) {
					$changes[] = "[[change {$proposal[1]}]]";
				}
			}
			return array( 'text' => ( $changes ? "An AI would look at each picture. This example can’t, so it takes the title of the page.\n\n" . implode( "\n\n", $changes ) : 'That did not work: WordPress did not take the texts.' ) );
		}

		if ( preg_match( '/[“"„\']?([^\s“”"„\']+)[”"\']?\s+(?:to|into|with|by|in|zu|auf|durch)\s+[“"„\']?([^\s“”"„\']+?)[”"\'.!?]*(?:\s|$)/u', $request, $match ) && preg_match( '/\d|["“„\']/u', $match[0] ) ) {
			list( , $old, $new ) = $match;
			$pages               = array_values( array_filter( $results[0]['items'] ?? array(), static fn( $item ) => is_int( $item['id'] ) && ! empty( $item['blocks'] ) && in_array( $item['type'], array( 'post', 'page' ), true ) && 'publish' === get_post_status( $item['id'] ) && str_contains( get_post_field( 'post_content', $item['id'] ), $old ) ) );
			if ( ! $results ) {
				return array( 'call' => array( 'core/content-blocks-query', array( 'where' => array( 'search' => $old ) ) ) );
			}
			if ( ! $pages ) {
				return array( 'text' => "I did not find “{$old}” on a page or in a post that visitors see." );
			}
			if ( 1 === count( $results ) ) {
				return array(
					'call' => array(
						'core/content-blocks-update',
						array(
							'where' => array(
								'type' => $pages[0]['type'],
								'id'   => $pages[0]['id'],
							),
							'edits' => array(
								array(
									'action'  => 'replace',
									'find'    => $old,
									'replace' => $new,
									'count'   => substr_count( get_post_field( 'post_content', $pages[0]['id'] ), $old ),
								),
							),
						),
					),
				);
			}
			if ( ! preg_match( '/proposal=(\d+)/', $results[1]['error'] ?? '', $proposal ) ) {
				return array( 'text' => 'That did not work. WordPress says: ' . ( $results[1]['error'] ?? 'nothing' ) );
			}
			$text   = 1 === count( $pages ) ? "Only one page has **{$old}**." : 'I found **' . $old . '** in ' . count( $pages ) . ' places, and started with the newest one.';
			$others = implode( ', ', array_map( static fn( $page ) => "[[page {$page['id']}]]", array_slice( $pages, 1, 3 ) ) );
			return array( 'text' => "$text Visitors see {$old} until you publish this.\n\n[[change {$proposal[1]}]]" . ( $others ? "\n\nIt is also in $others." : '' ) );
		}

		foreach ( array(
			'no_alt_text' => array( '/alternative text|alt text/i', 'These have images without an alternative text. Somebody who can’t see them doesn’t know what is there.', 'Every image has an alternative text.' ),
			'unfinished'  => array( '/lead nowhere|broken|unfinished/i', 'These have a button or a link that leads nowhere, or a second main heading.', 'I found no button and no link that leads nowhere.' ),
		) as $only => list( $pattern, $found, $nothing ) ) {
			if ( ! preg_match( $pattern, $request ) ) {
				continue;
			}
			if ( ! $results ) {
				return array( 'call' => array( 'core/content-blocks-query', array( 'where' => array( 'only' => $only ) ) ) );
			}
			$items = array_slice( array_filter( $results[0]['items'] ?? array(), static fn( $item ) => is_int( $item['id'] ) ), 0, 8 );
			return array( 'text' => $items ? "$found\n\n[[pages " . implode( ' ', array_column( $items, 'id' ) ) . ']]' : $nothing );
		}

		if ( ! $results ) {
			return array(
				'call' => array(
					'core/content-query',
					array(
						'where'  => array( 'type' => 'post' ),
						'fields' => array( 'id' ),
					),
				),
			);
		}
		$posts = array_slice( array_column( $results[0]['items'] ?? array(), 'id' ), 0, 3 );
		return array(
			'text' => ( preg_match( '/publish/i', $request ) ? '' : "This is only an example, and no AI. It knows the questions of the empty panel, and *Change €28 to €32* with a text that is on one of your pages.\n\n" )
				. ( $posts ? "The newest post is this:\n\n[[page {$posts[0]}]]" : 'There are no posts.' )
				. ( count( $posts ) > 1 ? "\n\nBefore that came " . implode( ' and ', array_map( static fn( $id ) => "[[page $id]]", array_slice( $posts, 1 ) ) ) . '.' : '' ),
		);
	}
}

class Assistant_Example_Provider extends AbstractApiProvider implements ProviderAvailabilityInterface, ModelMetadataDirectoryInterface {
	protected static function baseUrl(): string {
		return 'https://example.invalid';
	}

	protected static function createModel( ModelMetadata $model, ProviderMetadata $provider ): ModelInterface {
		return new Assistant_Example_Model( $model, $provider );
	}

	protected static function createProviderMetadata(): ProviderMetadata {
		return new ProviderMetadata( 'assistant-example', 'Example answers', ProviderTypeEnum::server(), null, RequestAuthenticationMethod::apiKey() );
	}

	protected static function createProviderAvailability(): ProviderAvailabilityInterface {
		return new self();
	}

	protected static function createModelMetadataDirectory(): ModelMetadataDirectoryInterface {
		return new self();
	}

	public function isConfigured(): bool {
		return true;
	}

	public function listModelMetadata(): array {
		return array(
			new ModelMetadata(
				'example',
				'Example answers',
				array( CapabilityEnum::textGeneration(), CapabilityEnum::chatHistory() ),
				array(
					new SupportedOption( OptionEnum::systemInstruction() ),
					new SupportedOption( OptionEnum::customOptions() ),
					new SupportedOption( OptionEnum::functionDeclarations() ),
					new SupportedOption( OptionEnum::inputModalities(), array( array( ModalityEnum::text() ) ) ),
					new SupportedOption( OptionEnum::outputModalities(), array( array( ModalityEnum::text() ) ) ),
				)
			),
		);
	}

	public function hasModelMetadata( string $id ): bool {
		return 'example' === $id;
	}

	public function getModelMetadata( string $id ): ModelMetadata {
		if ( ! $this->hasModelMetadata( $id ) ) {
			throw new InvalidArgumentException( 'Unknown model.' );
		}
		return $this->listModelMetadata()[0];
	}
}

add_action(
	'init',
	static function () {
		$registry = AiClient::defaultRegistry();
		$registry->registerProvider( Assistant_Example_Provider::class );
		$registry->setProviderRequestAuthentication( 'assistant-example', new ApiKeyRequestAuthentication( 'none' ) );
	},
	30
);
add_filter( 'wp_is_assistant_connected', '__return_true' );
add_filter( 'wp_assistant_prompt', static fn( $prompt ) => $prompt->using_model( AiClient::defaultRegistry()->getProviderModel( 'assistant-example', 'example' ) ) );
add_filter(
	'wp_assistant_suggestions',
	static function ( $suggestions ) {
		// Something that is on this site, so that it works.
		foreach ( get_posts( array( 'post_type' => array( 'post', 'page' ), 'numberposts' => 50 ) ) as $post ) {
			if ( current_user_can( 'publish_post', $post->ID ) && preg_match( '/(?<![\w.,])(?:[€$£]\d{1,4}|\d{1,4}[€$£])(?![\w.,]\w)/u', wp_strip_all_tags( $post->post_content ), $price ) ) {
				$new = preg_replace_callback( '/\d+/', static fn( $number ) => (string) ( (int) $number[0] + 4 ), $price[0] );
				array_unshift( $suggestions, "Change {$price[0]} to {$new}" );
				break;
			}
		}
		return $suggestions;
	}
);
