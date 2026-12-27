<?php

namespace App\Http\Controllers;

use App\Http\Requests\Api\StoreDocumentRequest;
use App\Models\Document;
use App\Services\Ingestion\DocumentIngestor;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class DocumentController extends Controller
{
    public function __construct(private DocumentIngestor $ingestor) {}

    public function index(): Response
    {
        return Inertia::render('documents', [
            'documents' => Document::query()
                ->with('latestVersion')
                ->latest('id')
                ->simplePaginate(25)
                ->through(fn (Document $document): array => [
                    'id' => $document->id,
                    'title' => $document->title,
                    'source' => $document->source->value,
                    'searchable' => $document->current_version_id !== null,
                    'version' => $document->latestVersion?->number,
                    'status' => $document->latestVersion?->status->value,
                    'error' => $document->latestVersion?->error,
                ]),
        ]);
    }

    public function store(StoreDocumentRequest $request): RedirectResponse
    {
        $file = $request->file('file');
        $title = $request->validated('title');

        $file !== null
            ? $this->ingestor->fromUpload($file, $title)
            : $this->ingestor->fromUrl($request->validated('url'), $title);

        return back();
    }

    public function destroy(Document $document): RedirectResponse
    {
        $this->ingestor->delete($document);

        return back();
    }
}
