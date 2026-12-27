<?php

namespace App\Jobs\Ingestion;

use App\Enums\VersionStatus;
use App\Models\DocumentVersion;
use App\Services\Ingestion\DocumentIngestor;
use App\Tenancy\CurrentTenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * A failed ingestion, parked on the dead-letter queue. No worker listens there by default. Once the cause is
 * fixed, drain it with: php artisan queue:work --queue=dead-letter --stop-when-empty
 */
class ReplayIngestion implements ShouldQueue
{
    use Queueable;

    /**
     * @param  class-string<IngestionJob>  $failedStep
     */
    public function __construct(
        public readonly int $tenantId,
        public readonly string $versionId,
        public readonly string $failedStep,
    ) {}

    public function handle(DocumentIngestor $ingestor): void
    {
        CurrentTenant::run($this->tenantId, function () use ($ingestor): void {
            $version = DocumentVersion::query()->find($this->versionId);

            if ($version?->status !== VersionStatus::Failed) {
                return;
            }

            $ingestor->advance($version, VersionStatus::Pending, ['error' => null]);
            $ingestor->start($version);
        });
    }
}
