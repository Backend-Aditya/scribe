<?php

namespace App\Services\Models;

use App\Enums\AiOperation;
use App\Services\Safety\PersonalDataRedactor;
use Illuminate\Http\Client\HttpClientException;
use Laravel\Ai\Exceptions\AiException;
use Laravel\Ai\Reranking;
use Laravel\Ai\Responses\Data\RankedDocument;

class Reranker
{
    public function __construct(
        private ModelRouter $router,
        private PersonalDataRedactor $redactor,
    ) {}

    /**
     * Relevance score by document index, best first. Null when reranking is off or down: the caller keeps its
     * own order, because slightly worse ranking beats no answer.
     *
     * @param  list<string>  $documents
     * @return array<int, float>|null
     */
    public function rerank(string $query, array $documents, int $limit): ?array
    {
        if ($documents === [] || config('scribe.models.reranking') === []) {
            return null;
        }

        try {
            $response = Reranking::of(array_map($this->redactor->redact(...), $documents))
                ->limit($limit)
                ->rerank($this->redactor->redact($query), $this->router->providersFor(AiOperation::Reranking));
        } catch (ModelsUnavailableException|AiException|HttpClientException $exception) {
            report($exception);

            return null;
        }

        return $response->collect()->sortByDesc(fn (RankedDocument $result): float => $result->score)->mapWithKeys(fn (RankedDocument $result): array => [$result->index => $result->score])->all();
    }
}
