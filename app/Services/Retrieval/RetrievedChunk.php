<?php

namespace App\Services\Retrieval;

use App\Models\Chunk;

final readonly class RetrievedChunk
{
    public function __construct(
        public Chunk $chunk,
        public float $score,
    ) {}

    /**
     * @return array{chunk_id: string, document_id: string, document_title: string, heading: string, content: string, score: float}
     */
    public function toArray(): array
    {
        return [
            'chunk_id' => $this->chunk->id,
            'document_id' => $this->chunk->document_id,
            'document_title' => $this->chunk->document->title,
            'heading' => $this->chunk->heading,
            'content' => $this->chunk->content,
            'score' => round($this->score, 6),
        ];
    }
}
