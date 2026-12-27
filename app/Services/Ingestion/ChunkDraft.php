<?php

namespace App\Services\Ingestion;

final readonly class ChunkDraft
{
    public function __construct(
        public string $heading,
        public string $content,
        public int $tokenCount,
    ) {}
}
