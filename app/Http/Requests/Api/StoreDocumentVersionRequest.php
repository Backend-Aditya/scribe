<?php

namespace App\Http\Requests\Api;

use App\Services\Ingestion\TextExtractor;
use Illuminate\Foundation\Http\FormRequest;

class StoreDocumentVersionRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'file' => ['nullable', 'file', 'extensions:pdf,html,htm,md,markdown,txt', 'mimetypes:'.implode(',', TextExtractor::MIME_TYPES), 'max:'.config()->integer('scribe.ingestion.max_upload_kilobytes')],
        ];
    }
}
