<?php

namespace App\Jobs\Ingestion;

use App\Enums\VersionStatus;
use App\Models\Chunk;
use App\Models\DocumentVersion;
use App\Services\Ingestion\DocumentIngestor;
use App\Services\Models\Embedder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class EmbedVersion extends IngestionJob
{
    protected function process(DocumentVersion $version, DocumentIngestor $ingestor): void
    {
        $ingestor->advance($version, VersionStatus::Embedding);

        // Only chunks without a vector are sent, so a retry pays for the remaining batches, not all of them.
        $version->chunks()->whereNull('embedding')->chunkById(
            config()->integer('scribe.ingestion.embedding_batch_size'),
            function (Collection $chunks): void {
                $vectors = app(Embedder::class)->embed(array_values($chunks->map(fn (Chunk $chunk): string => $chunk->textWithContext())->all()));

                DB::transaction(fn () => $chunks->values()->each(
                    fn (Chunk $chunk, int $index) => $chunk->update(['embedding' => $vectors[$index]]),
                ));
            },
        );
    }
}
