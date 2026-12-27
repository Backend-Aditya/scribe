<?php

namespace App\Ai\Offline;

use App\Ai\Agents\AnswerAgent;
use App\Services\Ingestion\MarkdownChunker;
use Generator;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Gateway\EmbeddingGateway;
use Laravel\Ai\Contracts\Gateway\RerankingGateway;
use Laravel\Ai\Contracts\Gateway\StepTextGateway;
use Laravel\Ai\Contracts\Providers\EmbeddingProvider;
use Laravel\Ai\Contracts\Providers\RerankingProvider;
use Laravel\Ai\Contracts\Providers\TextProvider;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Gateway\StepContext;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\Gateway\TextGenerationOptions;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Responses\Data\FinishReason;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\RankedDocument;
use Laravel\Ai\Responses\Data\RerankingUsage;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\Usage;
use Laravel\Ai\Responses\EmbeddingsResponse;
use Laravel\Ai\Responses\RerankingResponse;
use Laravel\Ai\Streaming\Events\StreamStart;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\TextEnd;
use Laravel\Ai\Streaming\Events\TextStart;
use Laravel\Ai\Streaming\Events\ToolCall as ToolCallEvent;

/**
 * Deterministic models built on word overlap. They quote sources instead of writing prose, and understand only
 * shared words, so they prove the pipeline works and say nothing about a real model's quality.
 */
class OfflineGateway implements EmbeddingGateway, RerankingGateway, StepTextGateway
{
    /**
     * Share of the question's words the sources must cover before the offline model attempts an answer.
     */
    private const float ANSWERABLE = 0.5;

    /**
     * Feature hashing: each word adds or subtracts one in a dimension chosen by its hash.
     */
    public function generateEmbeddings(EmbeddingProvider $provider, string $model, array $inputs, int $dimensions, int $timeout = 30, array $providerOptions = []): EmbeddingsResponse
    {
        $texts = array_values(array_filter($inputs, is_string(...)));

        $vectors = array_map(function (string $input) use ($dimensions): array {
            $vector = array_fill(0, $dimensions, 0.0);

            foreach (Lexicon::words($input) as $word) {
                $hash = crc32($word);
                $vector[$hash % $dimensions] += ($hash >> 16) % 2 === 0 ? 1.0 : -1.0;
            }

            $length = sqrt(array_sum(array_map(fn (float $value): float => $value ** 2, $vector)));

            // Cosine distance is undefined for a zero vector.
            if ($length === 0.0) {
                $vector[0] = $length = 1.0;
            }

            return array_map(fn (float $value): float => $value / $length, $vector);
        }, $texts);

        return new EmbeddingsResponse($vectors, new Usage($this->tokens(implode(' ', $texts))), new Meta($provider->name(), $model));
    }

    public function rerank(RerankingProvider $provider, string $model, array $documents, string $query, ?int $limit = null, int $timeout = 30, array $providerOptions = []): RerankingResponse
    {
        $ranked = array_map(
            fn (string $document, int $index): RankedDocument => new RankedDocument($index, $document, Lexicon::coverage($query, $document)),
            array_values($documents),
            array_keys(array_values($documents)),
        );

        usort($ranked, fn (RankedDocument $a, RankedDocument $b): int => [$b->score, $a->index] <=> [$a->score, $b->index]);

        return new RerankingResponse(
            array_slice($ranked, 0, $limit),
            new RerankingUsage($this->tokens($query.implode(' ', $documents))),
            new Meta($provider->name(), $model),
        );
    }

    public function generateTextStep(
        TextProvider $provider,
        string $model,
        ?string $instructions,
        array $messages,
        array $tools,
        ?array $schema,
        ?TextGenerationOptions $options,
        ?int $timeout,
        StepContext $stepContext,
    ): StepResponse {
        $toolCall = $this->nextToolCall($messages, $tools);
        $text = $toolCall === null ? $this->reply($messages) : '';

        return new StepResponse(
            $text,
            $toolCall === null ? [] : [$toolCall],
            $toolCall === null ? FinishReason::Stop : FinishReason::ToolCalls,
            new TextUsage($this->tokens($instructions.json_encode($messages)), $this->tokens($text)),
            new Meta($provider->name(), $model),
        );
    }

    public function generateStreamStep(
        string $invocationId,
        TextProvider $provider,
        string $model,
        ?string $instructions,
        array $messages,
        array $tools,
        ?array $schema,
        ?TextGenerationOptions $options,
        ?int $timeout,
        StepContext $stepContext,
    ): Generator {
        $step = $this->generateTextStep($provider, $model, $instructions, $messages, $tools, $schema, $options, $timeout, $stepContext);
        $messageId = $this->id();

        yield (new StreamStart($this->id(), $provider->name(), $model, time()))->withInvocationId($invocationId);

        if ($step->text !== '') {
            yield (new TextStart($this->id(), $messageId, time()))->withInvocationId($invocationId);

            foreach (preg_split('/(?<=\s)/', $step->text) ?: [] as $word) {
                yield (new TextDelta($this->id(), $messageId, $word, time()))->withInvocationId($invocationId);
            }

            yield (new TextEnd($this->id(), $messageId, time()))->withInvocationId($invocationId);
        }

        foreach ($step->toolCalls as $toolCall) {
            yield (new ToolCallEvent($this->id(), $toolCall, time()))->withInvocationId($invocationId);
        }

        return $step;
    }

    /**
     * One tool per run: a request that mentions a note drafts one, anything else searches.
     *
     * @param  array<Message>  $messages
     * @param  array<Tool>  $tools
     */
    private function nextToolCall(array $messages, array $tools): ?ToolCall
    {
        if (end($messages) instanceof ToolResultMessage) {
            return null;
        }

        $names = array_map(fn (object $tool): string => method_exists($tool, 'name') ? $tool->name() : '', $tools);
        $prompt = $this->lastPrompt($messages);

        return match (true) {
            in_array('create_note', $names, true) && preg_match('/\bnote\b/i', $prompt) === 1 => new ToolCall($this->id(), 'create_note', [
                'title' => Str::limit($prompt, 60),
                'content' => $prompt,
            ]),
            in_array('search_knowledge', $names, true) => new ToolCall($this->id(), 'search_knowledge', ['query' => $prompt]),
            default => null,
        };
    }

    /**
     * @param  array<Message>  $messages
     */
    private function reply(array $messages): string
    {
        $last = end($messages);
        $question = $this->lastPrompt($messages);
        $text = $last instanceof ToolResultMessage
            ? $last->toolResults->map(fn ($result): string => is_string($result->result) ? $result->result : (string) json_encode($result->result))->implode("\n")
            : $question;

        if (preg_match('~<question>(.*)</question>~s', $question, $match) === 1) {
            $question = $match[1];
        }

        preg_match_all('~<source id="(\d+)"[^>]*>\s*<title>(.*?)</title>(.*?)</source>~s', $text, $sources, PREG_SET_ORDER);

        if ($sources === []) {
            return $last instanceof ToolResultMessage ? $text : AnswerAgent::NOT_FOUND;
        }

        $candidates = [];

        foreach ($sources as [, $id, $title, $content]) {
            foreach (Lexicon::sentences($content) as $sentence) {
                $candidates[] = ['id' => $id, 'text' => $sentence, 'score' => Lexicon::coverage($question, $sentence.' '.$title) + Lexicon::coverage($question, $sentence)];
            }
        }

        usort($candidates, fn (array $a, array $b): int => $b['score'] <=> $a['score']);
        $best = array_slice($candidates, 0, 2);

        if (Lexicon::coverage($question, implode(' ', array_column($sources, 2)).implode(' ', array_column($best, 'text'))) < self::ANSWERABLE || $best === []) {
            return AnswerAgent::NOT_FOUND;
        }

        return implode(' ', array_map(fn (array $sentence): string => rtrim($sentence['text'], '.')." [{$sentence['id']}].", $best));
    }

    /**
     * @param  array<Message>  $messages
     */
    private function lastPrompt(array $messages): string
    {
        foreach (array_reverse($messages) as $message) {
            if ($message instanceof UserMessage) {
                return (string) $message->content;
            }
        }

        return '';
    }

    private function tokens(string $text): int
    {
        return MarkdownChunker::estimateTokens($text);
    }

    private function id(): string
    {
        return (string) Str::ulid();
    }
}
