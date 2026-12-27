<?php

namespace App\Jobs\Ingestion;

use App\Models\DocumentVersion;
use App\Services\Ingestion\DocumentIngestor;

class ActivateVersion extends IngestionJob
{
    protected function process(DocumentVersion $version, DocumentIngestor $ingestor): void
    {
        $ingestor->activate($version);
    }
}
