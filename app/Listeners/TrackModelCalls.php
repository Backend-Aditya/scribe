<?php

namespace App\Listeners;

use App\Enums\AiOperation;
use App\Models\AiUsage;
use App\Services\Models\CircuitBreaker;
use App\Services\Usage\PriceList;
use App\Services\Usage\RequestId;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Client\ConnectionException;
use Laravel\Ai\Events\AgentFailed;
use Laravel\Ai\Events\AgentFailedOver;
use Laravel\Ai\Events\AgentPrompted;
use Laravel\Ai\Events\AgentStreamed;
use Laravel\Ai\Events\EmbeddingsFailed;
use Laravel\Ai\Events\EmbeddingsGenerated;
use Laravel\Ai\Events\GeneratingEmbeddings;
use Laravel\Ai\Events\PromptingAgent;
use Laravel\Ai\Events\Reranked;
use Laravel\Ai\Events\Reranking;
use Laravel\Ai\Events\RerankingFailed;
use Laravel\Ai\Events\StreamingAgent;
use Laravel\Ai\Exceptions\FailoverableException;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\Usage;
use OpenTelemetry\API\Globals;
use OpenTelemetry\API\Trace\SpanInterface;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use Throwable;

/**
 * Hears about every model call through the SDK's events. Each call becomes one usage row, one trace span and
 * one circuit breaker observation, so no caller has to remember to report anything.
 */
class TrackModelCalls
{
    /**
     * @var array<string, array{started: int|float, span: SpanInterface}>
     */
    private array $running = [];

    public function __construct(private CircuitBreaker $breaker) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen([PromptingAgent::class, StreamingAgent::class], [self::class, 'agentStarted']);
        $events->listen([AgentPrompted::class, AgentStreamed::class], [self::class, 'agentSucceeded']);
        $events->listen(AgentFailed::class, [self::class, 'agentFailed']);
        $events->listen(AgentFailedOver::class, [self::class, 'agentFailedOver']);
        $events->listen(GeneratingEmbeddings::class, [self::class, 'embeddingStarted']);
        $events->listen([EmbeddingsGenerated::class, EmbeddingsFailed::class], [self::class, 'embeddingEnded']);
        $events->listen(Reranking::class, [self::class, 'rerankingStarted']);
        $events->listen([Reranked::class, RerankingFailed::class], [self::class, 'rerankingEnded']);
    }

    public function agentStarted(PromptingAgent $event): void
    {
        $this->start($event->invocationId, AiOperation::Text, $event->prompt->provider()->name(), $event->prompt->model);
    }

    public function agentSucceeded(AgentPrompted $event): void
    {
        $this->finish($event->invocationId, AiOperation::Text, class_basename($event->prompt->agent), $event->prompt->provider()->name(), $event->prompt->model, $event->response->usage, steps: max(1, $event->response->steps->count()));
    }

    public function agentFailed(AgentFailed $event): void
    {
        $this->finish($event->invocationId, AiOperation::Text, class_basename($event->prompt->agent), $event->prompt->provider()->name(), $event->prompt->model, exception: $event->exception);
    }

    public function agentFailedOver(AgentFailedOver $event): void
    {
        $this->finish($event->invocationId, AiOperation::Text, class_basename($event->agent), $event->provider->name(), $event->model, exception: $event->exception);
    }

    public function embeddingStarted(GeneratingEmbeddings $event): void
    {
        $this->start($event->invocationId, AiOperation::Embedding, $event->provider->name(), $event->model);
    }

    public function embeddingEnded(EmbeddingsGenerated|EmbeddingsFailed $event): void
    {
        $this->finish(
            $event->invocationId, AiOperation::Embedding, 'Embedder', $event->provider->name(), $event->model,
            $event instanceof EmbeddingsGenerated ? $event->response->usage : null,
            $event instanceof EmbeddingsFailed ? $event->exception : null,
        );
    }

    public function rerankingStarted(Reranking $event): void
    {
        $this->start($event->invocationId, AiOperation::Reranking, $event->provider->name(), $event->model);
    }

    public function rerankingEnded(Reranked|RerankingFailed $event): void
    {
        $this->finish(
            $event->invocationId, AiOperation::Reranking, 'Reranker', $event->provider->name(), $event->model,
            $event instanceof Reranked ? $event->response->usage : null,
            $event instanceof RerankingFailed ? $event->exception : null,
        );
    }

    private function start(string $invocationId, AiOperation $operation, string $provider, string $model): void
    {
        $name = match ($operation) {
            AiOperation::Text => 'chat',
            AiOperation::Embedding => 'embeddings',
            AiOperation::Reranking => 'rerank',
        };

        $this->running[$invocationId] = [
            'started' => hrtime(true),
            'span' => Globals::tracerProvider()->getTracer('scribe')
                ->spanBuilder("{$name} {$model}")
                ->setSpanKind(SpanKind::KIND_CLIENT)
                ->setAttribute('gen_ai.operation.name', $name)
                ->setAttribute('gen_ai.provider.name', $provider)
                ->setAttribute('gen_ai.request.model', $model)
                ->startSpan(),
        ];
    }

    private function finish(
        string $invocationId,
        AiOperation $operation,
        string $source,
        string $provider,
        string $model,
        ?Usage $usage = null,
        ?Throwable $exception = null,
        int $steps = 1,
    ): void {
        $call = $this->running[$invocationId] ?? null;
        unset($this->running[$invocationId]);

        $usage ??= new Usage;
        $latencyMs = $call === null ? 0 : (int) round((hrtime(true) - $call['started']) / 1_000_000);

        $record = AiUsage::create([
            'request_id' => RequestId::current(),
            'operation' => $operation,
            'source' => $source,
            'provider' => $provider,
            'model' => $model,
            'input_tokens' => $usage->inputTokens,
            'output_tokens' => $usage->outputTokens,
            'cache_read_tokens' => $usage instanceof TextUsage ? $usage->cacheReadInputTokens ?? 0 : 0,
            'cache_write_tokens' => $usage instanceof TextUsage ? $usage->cacheWriteInputTokens ?? 0 : 0,
            'cost_micros' => $exception === null ? PriceList::costInMicros($model, $usage) : null,
            'latency_ms' => $latencyMs,
            'error' => $exception === null ? null : class_basename($exception),
        ]);

        // A bad request is our fault, not a sign that the provider is down.
        match (true) {
            // An agent run is several requests plus its tools, so only the average says whether the provider is slow.
            $exception === null => $this->breaker->recordSuccess($provider, intdiv($latencyMs, $steps)),
            $exception instanceof FailoverableException, $exception instanceof ConnectionException => $this->breaker->recordFailure($provider),
            default => null,
        };

        if ($call !== null) {
            $this->endSpan($call['span'], $record, $exception);
        }
    }

    private function endSpan(SpanInterface $span, AiUsage $record, ?Throwable $exception): void
    {
        $span->setAttributes([
            'gen_ai.usage.input_tokens' => $record->input_tokens,
            'gen_ai.usage.output_tokens' => $record->output_tokens,
            'gen_ai.usage.cache_read.input_tokens' => $record->cache_read_tokens,
            'scribe.tenant_id' => $record->tenant_id,
            'scribe.request_id' => $record->request_id,
            'scribe.cost_usd' => $record->cost_micros === null ? null : $record->cost_micros / 1_000_000,
        ]);

        if ($exception !== null) {
            // The type only: provider error messages can quote the prompt.
            $span->setAttribute('error.type', $exception::class)->setStatus(StatusCode::STATUS_ERROR);
        }

        $span->end();
    }
}
