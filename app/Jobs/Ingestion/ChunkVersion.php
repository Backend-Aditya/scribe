<?php

namespace App\Jobs\Ingestion;

use App\Enums\VersionStatus;
use App\Models\Chunk;
use App\Models\DocumentVersion;
use App\Services\Ingestion\ChunkDraft;
use App\Services\Ingestion\DocumentIngestor;
use App\Services\Ingestion\MarkdownChunker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ChunkVersion extends IngestionJob
{
    protected function process(DocumentVersion $version, DocumentIngestor $ingestor): void
    {
        $ingestor->advance($version, VersionStatus::Chunking);

        $drafts = app(MarkdownChunker::class)->chunk((string) $version->content, $version->document->title);

        DB::transaction(function () use ($version, $drafts): void {
            $version->chunks()->delete();

            $rows = array_map(fn (ChunkDraft $draft, int $position): array => [
                'id' => strtolower((string) Str::ulid()),
                'tenant_id' => $version->tenant_id,
                'document_id' => $version->document_id,
                'document_version_id' => $version->id,
                'position' => $position,
                'heading' => $draft->heading,
                'content' => $draft->content,
                'token_count' => $draft->tokenCount,
                'created_at' => now(),
                'updated_at' => now(),
            ], $drafts, array_keys($drafts));

            foreach (array_chunk($rows, 500) as $batch) {
                Chunk::query()->insert($batch);
            }
        });
    }
}
