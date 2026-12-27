<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreDocumentRequest;
use App\Http\Resources\DocumentResource;
use App\Models\Document;
use App\Services\Ingestion\DocumentIngestor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class DocumentController extends Controller
{
    public function __construct(private DocumentIngestor $ingestor) {}

    public function index(): AnonymousResourceCollection
    {
        return DocumentResource::collection(
            Document::query()->with(['currentVersion', 'latestVersion'])->latest('id')->cursorPaginate(25),
        );
    }

    public function show(Document $document): DocumentResource
    {
        return new DocumentResource($document->load(['currentVersion', 'latestVersion']));
    }

    public function store(StoreDocumentRequest $request): JsonResponse
    {
        $file = $request->file('file');
        $title = $request->validated('title');

        $document = $file !== null
            ? $this->ingestor->fromUpload($file, $title)
            : $this->ingestor->fromUrl($request->validated('url'), $title);

        return $this->accepted($document);
    }

    public function destroy(Document $document): Response
    {
        $this->ingestor->delete($document);

        return response()->noContent();
    }

    private function accepted(Document $document): JsonResponse
    {
        return (new DocumentResource($document->refresh()->load(['currentVersion', 'latestVersion'])))
            ->response()
            ->setStatusCode(202)
            ->header('Location', route('api.documents.show', $document));
    }
}
