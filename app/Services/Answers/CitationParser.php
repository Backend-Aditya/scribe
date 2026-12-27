<?php

namespace App\Services\Answers;

use App\Services\Retrieval\RetrievedChunk;
use Illuminate\Support\Str;

class CitationParser
{
    /**
     * Remove markers that point at no source, so a reader never sees a citation that leads nowhere.
     */
    public static function dropUnknown(string $text, int $sourceCount): string
    {
        return (string) preg_replace_callback(
            '/ ?\[(\d{1,3})\]/',
            fn (array $match): string => (int) $match[1] >= 1 && (int) $match[1] <= $sourceCount ? $match[0] : '',
            $text,
        );
    }

    /**
     * The chunks the text cites, in order of first use.
     *
     * @param  list<RetrievedChunk>  $chunks
     * @return list<array{marker: int, chunk_id: string, document_id: string, document_title: string, heading: string, excerpt: string}>
     */
    public static function citations(string $text, array $chunks): array
    {
        preg_match_all('/\[(\d{1,3})\]/', $text, $matches);

        $citations = [];

        foreach (array_unique(array_map(intval(...), $matches[1])) as $marker) {
            $chunk = ($chunks[$marker - 1] ?? null)?->chunk;

            if ($chunk !== null) {
                $citations[] = [
                    'marker' => $marker,
                    'chunk_id' => $chunk->id,
                    'document_id' => $chunk->document_id,
                    'document_title' => $chunk->document->title,
                    'heading' => $chunk->heading,
                    'excerpt' => Str::limit($chunk->content, 300, preserveWords: true),
                ];
            }
        }

        return $citations;
    }
}
