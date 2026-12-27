<?php

namespace App\Services\Ingestion;

use App\Enums\DocumentSource;
use App\Enums\VersionStatus;
use App\Enums\WebhookEvent;
use App\Jobs\Ingestion\ActivateVersion;
use App\Jobs\Ingestion\ChunkVersion;
use App\Jobs\Ingestion\EmbedVersion;
use App\Jobs\Ingestion\ExtractVersion;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Tenant;
use App\Services\Webhooks\WebhookDispatcher;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Creates documents and versions, and moves versions through the pipeline.
 */
class DocumentIngestor
{
    public function __construct(private WebhookDispatcher $webhooks) {}

    public function fromUpload(UploadedFile $file, ?string $title = null): Document
    {
        $title ??= pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);

        return $this->create(['title' => $title, 'source' => DocumentSource::Upload], $this->store($file));
    }

    public function fromUrl(string $url, ?string $title = null): Document
    {
        return $this->create(['title' => $title ?? $url, 'source' => DocumentSource::Url, 'source_url' => $url]);
    }

    public function fromNote(string $title, string $markdown): Document
    {
        return $this->create(['title' => $title, 'source' => DocumentSource::Note], ['mime_type' => 'text/markdown', 'content' => $markdown]);
    }

    /**
     * Index a new version next to the live one. Search keeps using the live version until the new one is complete.
     */
    public function reindex(Document $document, ?UploadedFile $file = null): DocumentVersion
    {
        $attributes = match (true) {
            $file !== null => $this->store($file),
            $document->source === DocumentSource::Url => [],
            default => $document->latestVersion?->only(['mime_type', 'storage_path', 'content']) ?? [],
        };

        return $this->addVersion($document, $attributes);
    }

    public function start(DocumentVersion $version): void
    {
        $arguments = [$version->tenant_id, $version->id];

        Bus::chain([
            new ExtractVersion(...$arguments),
            new ChunkVersion(...$arguments),
            new EmbedVersion(...$arguments),
            new ActivateVersion(...$arguments),
        ])->dispatch();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function advance(DocumentVersion $version, VersionStatus $status, array $attributes = []): void
    {
        $version->update(['status' => $status, ...$attributes]);

        $this->webhooks->dispatch(WebhookEvent::DocumentStatusChanged, [
            'document_id' => $version->document_id,
            'version' => $version->number,
            'status' => $status->value,
            'error' => $version->error,
        ]);
    }

    /**
     * Make a fully indexed version the live one. Runs in one transaction, so a search sees either the old
     * version or the new one. A version that finishes after a newer one is discarded.
     */
    public function activate(DocumentVersion $version): void
    {
        DB::transaction(function () use ($version): void {
            $document = Document::query()->lockForUpdate()->findOrFail($version->document_id);
            $live = $document->currentVersion;

            if ($live !== null && $live->number > $version->number) {
                $version->chunks()->delete();
                $this->advance($version, VersionStatus::Superseded);

                return;
            }

            $document->forceFill(['current_version_id' => $version->id])->save();
            $this->advance($version, VersionStatus::Ready, ['activated_at' => now(), 'error' => null]);

            if ($live !== null && ! $live->is($version)) {
                $live->chunks()->delete();
                $live->update(['status' => VersionStatus::Superseded]);
            }

            $this->corpusChanged();
        });
    }

    public function delete(Document $document): void
    {
        $paths = $document->versions()->whereNotNull('storage_path')->pluck('storage_path');

        DB::transaction(function () use ($document): void {
            $document->delete();
            $this->corpusChanged();
        });

        Storage::delete($paths->all());
    }

    private function corpusChanged(): void
    {
        Tenant::query()->whereKey(CurrentTenant::id())->increment('corpus_version');
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>  $version
     */
    private function create(array $document, array $version = []): Document
    {
        return DB::transaction(function () use ($document, $version): Document {
            $created = Document::create($document);
            $this->addVersion($created, $version);

            return $created;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function addVersion(Document $document, array $attributes): DocumentVersion
    {
        $version = DB::transaction(function () use ($document, $attributes): DocumentVersion {
            // Locking the parent serialises concurrent re-index requests, so numbers stay unique and ordered.
            Document::query()->lockForUpdate()->findOrFail($document->id);

            return $document->versions()->create([
                ...$attributes,
                'number' => (int) $document->versions()->max('number') + 1,
                'status' => VersionStatus::Pending,
            ]);
        });

        DB::afterCommit(fn () => $this->start($version));

        return $version;
    }

    /**
     * @return array{storage_path: string, mime_type: string}
     */
    private function store(UploadedFile $file): array
    {
        $isMarkdown = in_array(strtolower($file->getClientOriginalExtension()), ['md', 'markdown'], true);

        return [
            'storage_path' => (string) $file->store('documents/'.CurrentTenant::id()),
            // Content sniffing reports Markdown as plain text, or as HTML when it opens with a tag.
            'mime_type' => $isMarkdown ? 'text/markdown' : (string) $file->getMimeType(),
        ];
    }
}
