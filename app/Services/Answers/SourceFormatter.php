<?php

namespace App\Services\Answers;

use App\Services\Retrieval\RetrievedChunk;

/**
 * Formats retrieved text for a prompt. Sources go in the user message inside delimiters that the text itself
 * cannot close, and never in the instructions.
 */
class SourceFormatter
{
    /**
     * @param  list<RetrievedChunk>  $chunks
     */
    public static function format(array $chunks): string
    {
        return implode("\n", array_map(fn (RetrievedChunk $chunk, int $index): string => sprintf(
            "<source id=\"%d\" document_id=\"%s\">\n<title>%s</title>\n%s\n</source>",
            $index + 1,
            $chunk->chunk->document_id,
            self::neutralise($chunk->chunk->heading),
            self::neutralise($chunk->chunk->content),
        ), $chunks, array_keys($chunks)));
    }

    /**
     * Break any tag that could end or imitate our delimiters, and leave all other markup readable.
     */
    public static function neutralise(string $text): string
    {
        return (string) preg_replace('~<(?=\s*/?\s*(?:source|question|title)\b)~i', '&lt;', $text);
    }
}
