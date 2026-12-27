<?php

declare (strict_types=1);
namespace WordPress\AiClient\Providers\OpenAiCompatibleImplementation;

use Generator;
use WordPress\AiClient\Common\Exception\InvalidArgumentException;
use WordPress\AiClient\Common\Exception\TokenLimitReachedException;
use WordPress\AiClient\Files\DTO\File;
use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\Enums\MessagePartChannelEnum;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiBasedModel;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\Http\Exception\ResponseException;
use WordPress\AiClient\Providers\Http\Streaming\SseEventStreamParser;
use WordPress\AiClient\Providers\Http\Util\ResponseUtil;
use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\StreamingTextGenerationModelInterface;
use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\TextGenerationModelInterface;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AiClient\Results\DTO\TokenUsage;
use WordPress\AiClient\Results\Enums\FinishReasonEnum;
use WordPress\AiClient\Results\StreamedGenerativeAiResult;
use WordPress\AiClient\Results\ValueObjects\CandidateDelta;
use WordPress\AiClient\Results\ValueObjects\GenerativeAiResultChunk;
use WordPress\AiClient\Results\ValueObjects\ToolCallDelta;
/**
 * Base class for a text generation model for providers that implement OpenAI's Responses API.
 *
 * Unlike the Chat Completions API, it allows a model to think, to write text and to call functions in the same
 * answer. All of that is one candidate, and the text arrives while it is written.
 *
 * An answer is a list of items in an order: thoughts, texts, calls. The provider wants them back in this order, and
 * thoughts exactly as they were. The signature of the thought part has what is necessary for that. The provider does
 * not store anything, unless the custom option `store` says so.
 *
 * @since n.e.x.t
 *
 * @phpstan-type ItemData array<string, mixed>
 */
abstract class AbstractOpenAiCompatibleResponsesTextGenerationModel extends AbstractApiBasedModel implements TextGenerationModelInterface, StreamingTextGenerationModelInterface
{
    use OutputSchemaTrait;
    /**
     * What is between two texts of the same answer, such as "I look at the posts now." and the result.
     *
     * @since n.e.x.t
     *
     * @var string
     */
    private const TEXT_SEPARATOR = "\n\n";
    /**
     * {@inheritDoc}
     *
     * It reads the stream to its end, so that the result is the same in both ways.
     *
     * @since n.e.x.t
     */
    public function generateTextResult(array $prompt): GenerativeAiResult
    {
        return $this->streamGenerateTextResult($prompt)->getFinalResult();
    }
    /**
     * {@inheritDoc}
     *
     * @since n.e.x.t
     */
    public function streamGenerateTextResult(array $prompt): StreamedGenerativeAiResult
    {
        return new StreamedGenerativeAiResult($this->streamTextChunks($prompt), $this->providerMetadata(), $this->metadata());
    }
    /**
     * Sends the request and yields result chunks as the event stream arrives.
     *
     * @since n.e.x.t
     *
     * @param list<Message> $prompt The prompt to generate text for.
     * @return Generator<int, GenerativeAiResultChunk> The result chunks as they arrive.
     */
    private function streamTextChunks(array $prompt): Generator
    {
        $params = $this->prepareGenerateTextParams($prompt);
        $params['stream'] = \true;
        $request = $this->createRequest(HttpMethodEnum::POST(), 'responses', ['Content-Type' => 'application/json'], $params);
        $request = $this->getRequestAuthentication()->authenticateRequest($request);
        $streamOptions = new RequestOptions();
        $streamOptions->setStream(\true);
        $response = $this->getHttpTransporter()->send($request, $streamOptions);
        $this->throwIfNotSuccessful($response);
        try {
            yield from $this->parseEvents((new SseEventStreamParser())->parse($response->getStream()));
        } catch (ResponseException|TokenLimitReachedException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            throw ResponseException::fromStreamError($this->providerMetadata()->getName(), $e->getMessage(), $e);
        }
    }
    /**
     * Turns the events of the stream into result chunks.
     *
     * @since n.e.x.t
     *
     * @param iterable<\WordPress\AiClient\Providers\Http\Streaming\ValueObjects\ServerSentEvent> $events The events.
     * @return Generator<int, GenerativeAiResultChunk> The result chunks.
     */
    private function parseEvents(iterable $events): Generator
    {
        // The items of the answer in their order, for the signature.
        $items = [];
        // How long the text of each item is.
        $lengths = [];
        $hasThought = \false;
        $isRefusal = \false;
        $calls = 0;
        // Calls that have started. One that never ends must not look like an answer without a call.
        $open = [];
        $isComplete = \false;
        foreach ($events as $event) {
            $data = json_decode($event->getData(), \true);
            if (!is_array($data)) {
                if (in_array($event->getData(), ['', '[DONE]'], \true)) {
                    continue;
                }
                // It could have been a call.
                throw ResponseException::fromStreamError($this->providerMetadata()->getName(), 'An event could not be read.');
            }
            $index = is_int($data['output_index'] ?? null) ? $data['output_index'] : 0;
            $response = is_array($data['response'] ?? null) ? $data['response'] : [];
            switch ($data['type'] ?? '') {
                case 'response.created':
                    yield new GenerativeAiResultChunk(is_string($response['id'] ?? null) ? $response['id'] : null);
                    break;
                case 'response.refusal.delta':
                case 'response.output_text.delta':
                    $text = is_string($data['delta'] ?? null) ? $data['delta'] : '';
                    if ($text === '') {
                        break;
                    }
                    $isRefusal = $isRefusal || $data['type'] === 'response.refusal.delta';
                    $isNext = $lengths !== [] && !isset($lengths[$index]);
                    $lengths[$index] = ($lengths[$index] ?? 0) + strlen($text);
                    yield $this->createChunk([new MessagePart(($isNext ? self::TEXT_SEPARATOR : '') . $text)]);
                    break;
                case 'response.reasoning_summary_part.added':
                    // Each part is a paragraph of its own.
                    if ($hasThought) {
                        yield $this->createChunk([new MessagePart(self::TEXT_SEPARATOR, MessagePartChannelEnum::thought())]);
                    }
                    break;
                case 'response.reasoning_text.delta':
                case 'response.reasoning_summary_text.delta':
                    if (is_string($data['delta'] ?? null) && $data['delta'] !== '') {
                        $hasThought = \true;
                        yield $this->createChunk([new MessagePart($data['delta'], MessagePartChannelEnum::thought())]);
                    }
                    break;
                case 'response.output_item.added':
                    if (($data['item']['type'] ?? '') === 'function_call') {
                        $open[$index] = \true;
                    }
                    break;
                case 'response.output_item.done':
                    unset($open[$index]);
                    /** @var ItemData $item */
                    $item = is_array($data['item'] ?? null) ? $data['item'] : [];
                    $items[$index] = $item;
                    if (($item['type'] ?? '') !== 'function_call') {
                        break;
                    }
                    if (($item['status'] ?? '') === 'incomplete') {
                        // Half of the arguments could do something else than all of them.
                        $this->throwTokenLimitReached();
                    }
                    $calls++;
                    yield $this->createChunk([], null, [new ToolCallDelta($index, is_string($item['call_id'] ?? null) ? $item['call_id'] : null, is_string($item['name'] ?? null) ? $item['name'] : null, is_string($item['arguments'] ?? null) ? $item['arguments'] : '')]);
                    break;
                case 'response.completed':
                case 'response.incomplete':
                    $isFiltered = $isRefusal || ($response['incomplete_details']['reason'] ?? '') === 'content_filter';
                    if ($open !== []) {
                        if ($data['type'] === 'response.incomplete' && !$isFiltered) {
                            $this->throwTokenLimitReached();
                        }
                        throw ResponseException::fromStreamError($this->providerMetadata()->getName(), 'A function call has no end.');
                    }
                    if ($data['type'] === 'response.completed') {
                        $finishReason = $calls > 0 ? FinishReasonEnum::toolCalls() : FinishReasonEnum::stop();
                    } else {
                        $finishReason = FinishReasonEnum::length();
                        if (!$isFiltered && $lengths === []) {
                            $this->throwTokenLimitReached();
                        }
                    }
                    $signature = $this->createSignature($items, $lengths);
                    yield new GenerativeAiResultChunk(null, $this->parseUsageData(is_array($response['usage'] ?? null) ? $response['usage'] : []), array_intersect_key($response, ['model' => \true, 'status' => \true, 'incomplete_details' => \true, 'service_tier' => \true]), [new CandidateDelta(0, $signature === null ? [] : [new MessagePart('', MessagePartChannelEnum::thought(), $signature)], $isFiltered ? FinishReasonEnum::contentFilter() : $finishReason)]);
                    // Read to the end, so that the provider does not see a reader who left.
                    $isComplete = \true;
                    break;
                case 'response.failed':
                case 'response.cancelled':
                case 'error':
                    $error = $response['error'] ?? $data['error'] ?? $data;
                    $message = is_array($error) && is_string($error['message'] ?? null) ? $error['message'] : 'The provider reported an error.';
                    throw ResponseException::fromStreamError($this->providerMetadata()->getName(), $message);
            }
        }
        // A connection that drops looks like the end of the stream.
        if (!$isComplete) {
            throw ResponseException::fromStreamError($this->providerMetadata()->getName(), 'The stream ended before the response was complete.');
        }
    }
    /**
     * Creates a chunk for the only candidate.
     *
     * @since n.e.x.t
     *
     * @param list<MessagePart> $parts The parts.
     * @param FinishReasonEnum|null $finishReason The finish reason.
     * @param list<ToolCallDelta> $calls The function calls.
     * @return GenerativeAiResultChunk The chunk.
     */
    private function createChunk(array $parts, ?FinishReasonEnum $finishReason = null, array $calls = []): GenerativeAiResultChunk
    {
        return new GenerativeAiResultChunk(null, null, [], [new CandidateDelta(0, $parts, $finishReason, $calls)]);
    }
    /**
     * Throws because the limit was reached before there was something to use.
     *
     * @since n.e.x.t
     *
     * @return never
     * @throws TokenLimitReachedException Always.
     */
    private function throwTokenLimitReached(): void
    {
        throw new TokenLimitReachedException('Generation stopped due to token limit with reason "max_output_tokens".', $this->getConfig()->getMaxTokens());
    }
    /**
     * Keeps what the parts of a message do not say, and what the provider needs back.
     *
     * Texts and calls are in the parts already. So there is only their place in the order, the phase of a text, and how
     * long it is.
     *
     * @since n.e.x.t
     *
     * @param array<int, ItemData> $items The items of the answer.
     * @param array<int, int> $lengths How long the text of each item is.
     * @return string|null The signature, or null when the parts say everything.
     */
    private function createSignature(array $items, array $lengths): ?string
    {
        ksort($items);
        $isNeeded = \false;
        $kept = [];
        foreach ($items as $index => $item) {
            $type = $item['type'] ?? '';
            if ($type === 'function_call') {
                $kept[] = ['type' => $type];
            } elseif ($type === 'message') {
                $isNeeded = $isNeeded || isset($item['phase']);
                $kept[] = array_filter(['type' => $type, 'phase' => $item['phase'] ?? null, 'length' => $lengths[$index] ?? 0], static fn($value) => $value !== null);
            } else {
                $isNeeded = \true;
                $kept[] = $item;
            }
        }
        $signature = $isNeeded ? json_encode(['provider' => $this->providerMetadata()->getId(), 'model' => $this->metadata()->getId(), 'items' => $kept]) : \false;
        return $signature === \false ? null : $signature;
    }
    /**
     * Prepares the given prompt and the model configuration into parameters for the API request.
     *
     * @since n.e.x.t
     *
     * @param list<Message> $prompt The prompt to generate text for.
     * @return array<string, mixed> The parameters for the API request.
     */
    protected function prepareGenerateTextParams(array $prompt): array
    {
        $config = $this->getConfig();
        $params = ['model' => $this->metadata()->getId(), 'input' => array_merge(...array_map([$this, 'prepareInputItems'], $prompt))];
        $optional = ['instructions' => $config->getSystemInstruction(), 'max_output_tokens' => $config->getMaxTokens(), 'temperature' => $config->getTemperature(), 'top_p' => $config->getTopP()];
        $params += array_filter($optional, static fn($value) => $value !== null);
        if ($config->getOutputMimeType() === 'application/json') {
            $schema = $config->getOutputSchema();
            $params['text'] = ['format' => $schema === null ? ['type' => 'json_object'] : ['type' => 'json_schema'] + $this->wrapOutputSchema($schema)];
        }
        $tools = $this->prepareToolsParam();
        if ($tools !== []) {
            $params['tools'] = $tools;
        }
        foreach ($config->getCustomOptions() as $key => $value) {
            if (isset($params[$key])) {
                throw new InvalidArgumentException(sprintf('The custom option "%s" conflicts with an existing parameter.', $key));
            }
            $params[$key] = $value;
        }
        return $params + ['store' => \false];
    }
    /**
     * Prepares the tools parameter for the API request.
     *
     * @since n.e.x.t
     *
     * @return list<array<string, mixed>> The tools.
     */
    protected function prepareToolsParam(): array
    {
        $tools = [];
        foreach ($this->getConfig()->getFunctionDeclarations() ?? [] as $declaration) {
            // Without strict mode, the schema counts as it is: optional properties stay optional.
            $tools[] = ['type' => 'function', 'name' => $declaration->getName(), 'description' => $declaration->getDescription(), 'parameters' => $this->prepareFunctionParametersForRequest($declaration), 'strict' => \false];
        }
        $webSearch = $this->getConfig()->getWebSearch();
        if ($webSearch) {
            $domains = array_filter(['allowed_domains' => $webSearch->getAllowedDomains(), 'blocked_domains' => $webSearch->getDisallowedDomains()]);
            $tools[] = ['type' => 'web_search'] + ($domains === [] ? [] : ['filters' => $domains]);
        }
        return $tools;
    }
    /**
     * Turns a message into input items. Calls and their results are items of their own.
     *
     * @since n.e.x.t
     *
     * @param Message $message The message.
     * @return list<array<string, mixed>> The items.
     */
    protected function prepareInputItems(Message $message): array
    {
        $isModel = $message->getRole()->isModel();
        $items = [];
        $calls = [];
        $text = '';
        $kept = null;
        $content = null;
        foreach ($message->getParts() as $part) {
            if ($part->getChannel()->isThought()) {
                $kept = $this->readSignature($part->getThoughtSignature()) ?? $kept;
                continue;
            }
            $call = $part->getFunctionCall();
            $functionResponse = $part->getFunctionResponse();
            if ($call) {
                $args = $call->getArgs();
                $items[] = $calls[] = ['type' => 'function_call', 'call_id' => $call->getId(), 'name' => $call->getName(), 'arguments' => is_string($args) ? $args : json_encode($args === null || $args === [] ? new \stdClass() : $args)];
                $content = null;
                continue;
            }
            if ($functionResponse) {
                $items[] = ['type' => 'function_call_output', 'call_id' => $functionResponse->getId(), 'output' => json_encode($functionResponse->getResponse())];
                $content = null;
                continue;
            }
            // What is next to each other belongs into the same item.
            if ($content === null) {
                $content = count($items);
                $items[] = ['role' => $isModel ? 'assistant' : 'user', 'content' => []];
            }
            $file = $part->getFile();
            $text .= (string) $part->getText();
            $items[$content]['content'][] = $file ? $this->prepareFile($file) : ['type' => $isModel ? 'output_text' : 'input_text', 'text' => (string) $part->getText()];
        }
        return ($isModel && $kept !== null ? $this->restoreItems($kept, $text, $calls) : null) ?? $items;
    }
    /**
     * Reads the items from a signature.
     *
     * @since n.e.x.t
     *
     * @param string|null $signature The signature.
     * @return list<ItemData>|null The items, or null when another model or provider has made the signature.
     */
    private function readSignature(?string $signature): ?array
    {
        $data = $signature === null ? null : json_decode($signature, \true);
        // Only the model that had a thought can read it. Another provider can have one with the same name.
        $isMine = is_array($data) && ($data['provider'] ?? null) === $this->providerMetadata()->getId() && ($data['model'] ?? null) === $this->metadata()->getId();
        return $isMine && is_array($data['items'] ?? null) ? $data['items'] : null;
    }
    /**
     * Puts the texts and calls of a message back into the items of the answer.
     *
     * @since n.e.x.t
     *
     * @param list<ItemData> $kept The items from the signature.
     * @param string $text All text of the message.
     * @param list<ItemData> $calls The calls of the message.
     * @return list<ItemData>|null The items, or null when somebody has changed the message, or when something in the
     *                             signature is not from an answer of a model.
     */
    private function restoreItems(array $kept, string $text, array $calls): ?array
    {
        $items = [];
        $position = 0;
        foreach ($kept as $item) {
            $type = is_array($item) && is_string($item['type'] ?? null) ? $item['type'] : '';
            if ($type === 'function_call') {
                $call = array_shift($calls);
                if ($call === null) {
                    return null;
                }
                $items[] = $call;
            } elseif ($type === 'message' && is_int($item['length'] ?? null) && $item['length'] >= 0) {
                if ($item['length'] === 0) {
                    continue;
                }
                $position += $position > 0 ? strlen(self::TEXT_SEPARATOR) : 0;
                $items[] = ['role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => (string) substr($text, $position, $item['length'])]]] + array_intersect_key($item, ['phase' => \true]);
                $position += $item['length'];
            } elseif ($type === 'reasoning' || substr($type, -5) === '_call') {
                $items[] = $item;
            } else {
                return null;
            }
        }
        return $calls === [] && $position === strlen($text) ? $items : null;
    }
    /**
     * Prepares a file for the API request.
     *
     * @since n.e.x.t
     *
     * @param File $file The file.
     * @return array<string, mixed> The content part.
     */
    private function prepareFile(File $file): array
    {
        $address = $file->isRemote() ? $file->getUrl() : $file->getDataUri();
        if ($file->isImage()) {
            return ['type' => 'input_image', 'image_url' => $address];
        }
        return ['type' => 'input_file'] + ($file->isRemote() ? ['file_url' => $address] : ['filename' => 'file.' . $file->getMimeTypeObject()->toExtension(), 'file_data' => $address]);
    }
    /**
     * Parses usage data into a token usage object.
     *
     * @since n.e.x.t
     *
     * @param array<string, mixed> $usage The usage payload.
     * @return TokenUsage The parsed token usage.
     */
    protected function parseUsageData(array $usage): TokenUsage
    {
        $number = static fn($value): int => is_numeric($value) ? (int) $value : 0;
        $thoughts = $usage['output_tokens_details']['reasoning_tokens'] ?? null;
        return new TokenUsage($number($usage['input_tokens'] ?? 0), $number($usage['output_tokens'] ?? 0), $number($usage['total_tokens'] ?? 0), $thoughts === null ? null : $number($thoughts));
    }
    /**
     * Creates a request object for the provider's API.
     *
     * Implementations should use $this->getRequestOptions() to attach any
     * configured request options to the Request.
     *
     * @since n.e.x.t
     *
     * @param HttpMethodEnum $method The HTTP method.
     * @param string $path The API endpoint path, relative to the base URI.
     * @param array<string, string|list<string>> $headers The request headers.
     * @param string|array<string, mixed>|null $data The request data.
     * @return Request The request object.
     */
    abstract protected function createRequest(HttpMethodEnum $method, string $path, array $headers = [], $data = null): Request;
    /**
     * Throws an exception if the response is not successful.
     *
     * @since n.e.x.t
     *
     * @param Response $response The HTTP response to check.
     * @throws ResponseException If the response is not successful.
     */
    protected function throwIfNotSuccessful(Response $response): void
    {
        ResponseUtil::throwIfNotSuccessful($response);
    }
}
