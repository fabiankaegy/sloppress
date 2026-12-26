<?php

declare (strict_types=1);
namespace WordPress\AiClient\Providers\Models\TextGeneration\Contracts;

use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Results\StreamedGenerativeAiResult;
/**
 * Interface for models whose answer can go on after the connection was closed.
 *
 * Some providers generate an answer in the background and send it again from any point. Others
 * give a token with which the next request goes on. Both have a position: small data that the
 * model puts into its chunks, and with which this process or another one continues.
 *
 * A model that can not do this must not implement the interface.
 *
 * @since n.e.x.t
 */
interface ResumableTextGenerationModelInterface extends StreamingTextGenerationModelInterface
{
    /**
     * Starts an answer that can be continued, or continues one.
     *
     * Each chunk has the position after it. The first one comes as soon as the provider has
     * accepted the request, also when there is no text yet.
     *
     * @since n.e.x.t
     *
     * @param list<Message> $prompt Array of messages containing the text generation prompt.
     * @param array<string, mixed>|null $position The position of the last chunk that arrived, or null to start.
     * @return StreamedGenerativeAiResult The chunks after the position.
     */
    public function streamResumableTextResult(array $prompt, ?array $position = null): StreamedGenerativeAiResult;
    /**
     * Stops an answer that nobody needs anymore. It would go on and cost money otherwise.
     *
     * It does nothing for an answer that has ended.
     *
     * @since n.e.x.t
     *
     * @param array<string, mixed> $position Any position of the answer.
     */
    public function cancelResumableText(array $position): void;
}
