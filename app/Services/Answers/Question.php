<?php

namespace App\Services\Answers;

final readonly class Question
{
    /**
     * @param  list<string>  $documentIds
     */
    public function __construct(
        public string $text,
        public array $documentIds = [],
    ) {}

    /**
     * Answers may only be reused for the same document filter.
     */
    public function filtersHash(): string
    {
        $ids = array_unique($this->documentIds);
        sort($ids);

        return hash('sha256', implode(',', $ids));
    }

    /**
     * Figures in the question. "Revenue in 2024" and "revenue in 2025" are near-identical as vectors but not as questions.
     *
     * @return list<string>
     */
    public static function figures(string $text): array
    {
        preg_match_all('/\d+(?:[.,]\d+)*/', $text, $matches);
        sort($matches[0]);

        return $matches[0];
    }
}
