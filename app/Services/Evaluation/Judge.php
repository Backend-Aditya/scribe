<?php

namespace App\Services\Evaluation;

interface Judge
{
    /**
     * @param  list<string>  $contexts  The retrieved chunks, in the order the answer's [n] markers refer to.
     * @return array{faithfulness: float, answer_relevance: float} Scores from 0 to 1.
     */
    public function score(EvaluationCase $case, string $answer, array $contexts): array;
}
