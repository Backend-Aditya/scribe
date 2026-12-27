<?php

namespace App\Services\Retrieval;

use App\Models\Chunk;
use App\Services\Models\Embedder;
use App\Services\Models\Reranker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Vector search finds paraphrases, full-text search finds exact terms such as product codes. Both lists are
 * fused by rank, and the best of the fused list is reranked by a model that reads query and text together.
 */
class HybridRetriever
{
    public function __construct(
        private Embedder $embedder,
        private Reranker $reranker,
    ) {}

    /**
     * @param  list<string>  $documentIds  Restrict the search to these documents; empty means all.
     * @param  list<float>|null  $embedding  The query's vector, when the caller already has it.
     * @return list<RetrievedChunk>
     */
    public function retrieve(string $query, int $limit, array $documentIds = [], ?array $embedding = null): array
    {
        $embedding ??= $this->embedder->embedOne($query);

        /** @var array<string, float> $weights */
        $weights = config()->array('scribe.retrieval.weights');

        $scores = array_slice(RankFusion::fuse([
            'vector' => $this->vectorSearch($embedding, $documentIds),
            'text' => $this->textSearch($query, $documentIds),
        ], $weights, config()->integer('scribe.retrieval.rrf_k')), 0, max($limit, config()->integer('scribe.retrieval.rerank_candidates')), true);

        $chunks = Chunk::query()
            ->live()
            ->with('document:id,title')
            ->select(['id', 'document_id', 'document_version_id', 'position', 'heading', 'content'])
            ->findMany(array_keys($scores))
            ->sortBy(fn (Chunk $chunk): int => (int) array_search($chunk->id, array_keys($scores), true))
            ->values();

        $ranking = $this->reranker->rerank($query, array_values($chunks->map(fn (Chunk $chunk): string => $chunk->textWithContext())->all()), $limit);

        if ($ranking === null) {
            return array_values($chunks->take($limit)->map(fn (Chunk $chunk): RetrievedChunk => new RetrievedChunk($chunk, $scores[$chunk->id]))->all());
        }

        return array_map(
            fn (int $index): RetrievedChunk => new RetrievedChunk($chunks[$index], $ranking[$index]),
            array_slice(array_keys($ranking), 0, $limit),
        );
    }

    /**
     * @param  list<float>  $embedding
     * @param  list<string>  $documentIds
     * @return list<string>
     */
    private function vectorSearch(array $embedding, array $documentIds): array
    {
        return DB::transaction(function () use ($embedding, $documentIds): array {
            // The index covers every tenant and filters apply after it is read. Iterative scans keep reading until
            // enough of this tenant's rows are found; without them a small tenant could get no results.
            DB::statement('set local hnsw.iterative_scan = strict_order');
            DB::statement('set local hnsw.ef_search = 100');

            return $this->ids($this->candidates($documentIds)
                ->whereNotNull('embedding')
                ->orderByVectorDistance('embedding', $embedding));
        });
    }

    /**
     * @param  list<string>  $documentIds
     * @return list<string>
     */
    private function textSearch(string $query, array $documentIds): array
    {
        // plainto_tsquery joins words with AND, which a full question almost never satisfies. Match any word and
        // let the ranking favour chunks that contain more of them.
        $tsquery = "replace(plainto_tsquery('english', ?)::text, ' & ', ' | ')::tsquery";

        return $this->ids($this->candidates($documentIds)
            ->whereRaw("search @@ {$tsquery}", [$query])
            ->orderByRaw("ts_rank_cd(search, {$tsquery}, 1) desc, id", [$query]));
    }

    /**
     * @param  Builder<Chunk>  $query
     * @return list<string>
     */
    private function ids(Builder $query): array
    {
        return array_values($query->get(['id'])->map(fn (Chunk $chunk): string => $chunk->id)->all());
    }

    /**
     * @param  list<string>  $documentIds
     * @return Builder<Chunk>
     */
    private function candidates(array $documentIds): Builder
    {
        return Chunk::query()
            ->live()
            ->when($documentIds !== [], fn (Builder $query) => $query->whereIn('document_id', $documentIds))
            ->limit(config()->integer('scribe.retrieval.candidates'));
    }
}
