<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DocumentSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreDocumentVersionRequest;
use App\Http\Resources\DocumentResource;
use App\Models\Document;
use App\Services\Ingestion\DocumentIngestor;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class DocumentVersionController extends Controller
{
    /**
     * Re-index a document: from a new file if one is sent, otherwise from its original source.
     */
    public function store(StoreDocumentVersionRequest $request, Document $document, DocumentIngestor $ingestor): JsonResponse
    {
        $file = $request->file('file');

        if ($file !== null && $document->source === DocumentSource::Url) {
            throw ValidationException::withMessages(['file' => 'This document is imported from a URL. Re-index it without a file.']);
        }

        $ingestor->reindex($document, $file);

        return (new DocumentResource($document->refresh()->load(['currentVersion', 'latestVersion'])))
            ->response()
            ->setStatusCode(202);
    }
}
