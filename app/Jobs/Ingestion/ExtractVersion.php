<?php

namespace App\Jobs\Ingestion;

use App\Enums\DocumentSource;
use App\Enums\VersionStatus;
use App\Models\DocumentVersion;
use App\Services\Ingestion\DocumentIngestor;
use App\Services\Ingestion\TextExtractor;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Ai\Files\UntrustedUrl;

class ExtractVersion extends IngestionJob
{
    protected function process(DocumentVersion $version, DocumentIngestor $ingestor): void
    {
        $ingestor->advance($version, VersionStatus::Extracting);

        [$contents, $mimeType] = $this->read($version);

        $version->update([
            'content' => app(TextExtractor::class)->extract($contents, $mimeType),
            'mime_type' => $mimeType,
        ]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function read(DocumentVersion $version): array
    {
        if ($version->storage_path !== null) {
            return [(string) Storage::get($version->storage_path), (string) $version->mime_type];
        }

        if ($version->document->source === DocumentSource::Url) {
            // Resolves the host once, refuses private addresses on every redirect, and caps the size.
            $response = UntrustedUrl::fetch((string) $version->document->source_url)->throw();

            return [$response->body(), Str::of($response->header('Content-Type'))->before(';')->trim()->lower()->toString()];
        }

        return [(string) $version->content, 'text/markdown'];
    }
}
