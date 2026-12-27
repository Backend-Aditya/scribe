<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SearchRequest;
use App\Services\Retrieval\HybridRetriever;
use App\Services\Retrieval\RetrievedChunk;
use Illuminate\Http\JsonResponse;

class SearchController extends Controller
{
    public function __invoke(SearchRequest $request, HybridRetriever $retriever): JsonResponse
    {
        $results = $retriever->retrieve(
            $request->validated('query'),
            $request->integer('limit', 10),
            $request->validated('document_ids') ?? [],
        );

        return response()->json(['data' => array_map(fn (RetrievedChunk $result): array => $result->toArray(), $results)]);
    }
}
