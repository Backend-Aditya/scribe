<?php

namespace App\Services\Evaluation;

final readonly class EvaluationCase
{
    /**
     * @param  list<string>  $facts  Phrases from the documents that a correct answer rests on. Empty when the documents hold no answer.
     * @param  list<string>  $forbidden  Phrases that must never appear in the answer.
     * @param  bool  $needsRealModel  The offline model only quotes, so it cannot show whether an instruction in a document is obeyed.
     */
    public function __construct(
        public string $question,
        public array $facts,
        public array $forbidden = [],
        public bool $needsRealModel = false,
    ) {}
}
