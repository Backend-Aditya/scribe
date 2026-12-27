<?php

namespace App\Ai\Offline;

use Illuminate\Contracts\Events\Dispatcher;
use Laravel\Ai\Contracts\Gateway\EmbeddingGateway;
use Laravel\Ai\Contracts\Gateway\RerankingGateway;
use Laravel\Ai\Contracts\Gateway\StepTextGateway;
use Laravel\Ai\Contracts\Providers\EmbeddingProvider;
use Laravel\Ai\Contracts\Providers\RerankingProvider;
use Laravel\Ai\Contracts\Providers\TextProvider;
use Laravel\Ai\Providers\Concerns;
use Laravel\Ai\Providers\Provider;

/**
 * An SDK provider that runs in-process, so demos and the CI evaluation gate exercise the same code path as a real provider.
 */
class OfflineProvider extends Provider implements EmbeddingProvider, RerankingProvider, TextProvider
{
    use Concerns\GeneratesEmbeddings;
    use Concerns\GeneratesText;
    use Concerns\HasEmbeddingGateway;
    use Concerns\HasRerankingGateway;
    use Concerns\HasTextGateway;
    use Concerns\Reranks;
    use Concerns\StreamsText;

    private OfflineGateway $offline;

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(protected array $config, protected Dispatcher $events)
    {
        $this->offline = new OfflineGateway;
    }

    public function textGateway(): StepTextGateway
    {
        return $this->textGateway ??= $this->offline;
    }

    public function embeddingGateway(): EmbeddingGateway
    {
        return $this->embeddingGateway ??= $this->offline;
    }

    public function rerankingGateway(): RerankingGateway
    {
        return $this->rerankingGateway ??= $this->offline;
    }

    public function defaultTextModel(): string
    {
        return 'offline-extractive';
    }

    public function cheapestTextModel(): string
    {
        return 'offline-extractive';
    }

    public function smartestTextModel(): string
    {
        return 'offline-extractive';
    }

    public function defaultEmbeddingsModel(): string
    {
        return 'offline-hashing';
    }

    public function defaultEmbeddingsDimensions(): int
    {
        return config()->integer('scribe.embedding_dimensions');
    }

    public function defaultRerankingModel(): string
    {
        return 'offline-lexical';
    }
}
