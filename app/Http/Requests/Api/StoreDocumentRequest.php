<?php

namespace App\Http\Requests\Api;

use App\Services\Ingestion\TextExtractor;
use Illuminate\Foundation\Http\FormRequest;

class StoreDocumentRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:200'],
            'file' => ['required_without:url', 'prohibits:url', 'file', 'extensions:pdf,html,htm,md,markdown,txt', 'mimetypes:'.implode(',', TextExtractor::MIME_TYPES), 'max:'.config()->integer('scribe.ingestion.max_upload_kilobytes')],
            'url' => ['required_without:file', 'string', 'max:2048', 'url:http,https'],
        ];
    }
}
