<?php

namespace App\Http\Resources;

use App\Models\Document;
use App\Models\DocumentVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

/**
 * @mixin Document
 */
class DocumentResource extends JsonApiResource
{
    public function toType(Request $request): string
    {
        return 'documents';
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        return [
            'title' => $this->title,
            'source' => $this->source->value,
            'source_url' => $this->source_url,
            'searchable' => $this->current_version_id !== null,
            'live_version' => $this->version($this->currentVersion),
            'latest_version' => $this->version($this->latestVersion),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{number: int, status: string, error: string|null}|null
     */
    private function version(?DocumentVersion $version): ?array
    {
        return $version === null ? null : [
            'number' => $version->number,
            'status' => $version->status->value,
            'error' => $version->error,
        ];
    }
}
