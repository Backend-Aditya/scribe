<?php

namespace App\Jobs\Ingestion;

use App\Enums\VersionStatus;
use App\Models\DocumentVersion;
use App\Services\Ingestion\DocumentIngestor;
use App\Services\Ingestion\UnreadableDocumentException;
use App\Services\Models\BudgetExceededException;
use App\Tenancy\CurrentTenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use InvalidArgumentException;
use Throwable;

/**
 * One step of the ingestion chain. Every step can safely run again, because a worker may die after doing the work.
 */
#[Tries(4)]
#[Backoff([5, 30, 120])]
#[Timeout(300)]
abstract class IngestionJob implements ShouldQueue
{
    use Queueable;

    final public function __construct(
        public readonly int $tenantId,
        public readonly string $versionId,
    ) {}

    abstract protected function process(DocumentVersion $version, DocumentIngestor $ingestor): void;

    public function handle(DocumentIngestor $ingestor): void
    {
        CurrentTenant::run($this->tenantId, function () use ($ingestor): void {
            $version = DocumentVersion::query()->find($this->versionId);

            // The document was deleted while its jobs were still queued.
            if ($version === null) {
                return;
            }

            try {
                $this->process($version, $ingestor);
            } catch (UnreadableDocumentException|BudgetExceededException|InvalidArgumentException $exception) {
                // Retrying cannot fix these.
                $this->fail($exception);
            }
        });
    }

    /**
     * Runs once every retry is used up: mark the version failed and park it on the dead-letter queue.
     */
    public function failed(?Throwable $exception): void
    {
        CurrentTenant::run($this->tenantId, function () use ($exception): void {
            $version = DocumentVersion::query()->find($this->versionId);

            if ($version === null) {
                return;
            }

            app(DocumentIngestor::class)->advance($version, VersionStatus::Failed, [
                'error' => $exception?->getMessage() ?? 'Unknown error.',
            ]);

            // The sync driver would replay straight away, forever.
            if (config('queue.default') !== 'sync') {
                ReplayIngestion::dispatch($this->tenantId, $this->versionId, static::class);
            }
        });
    }

    /**
     * @return list<string>
     */
    public function tags(): array
    {
        return ["tenant:{$this->tenantId}", "version:{$this->versionId}"];
    }
}
