<?php

namespace App\Services\Evaluation;

use App\Ai\Offline\Lexicon;

/**
 * Repeatable scoring without a model. It is strict about wording, so it suits answers that quote their sources.
 */
class LexicalJudge implements Judge
{
    /**
     * Share of a statement's words its cited source must contain for the statement to count as supported.
     */
    private const float SUPPORTED = 0.8;

    public function score(EvaluationCase $case, string $answer, array $contexts): array
    {
        $statements = Lexicon::sentences($answer);

        $supported = array_filter($statements, function (string $statement) use ($contexts): bool {
            preg_match_all('/\[(\d+)\]/', $statement, $markers);
            $cited = implode("\n", array_map(fn (string $marker): string => $contexts[(int) $marker - 1] ?? '', $markers[1]));

            return Lexicon::coverage((string) preg_replace('/\[\d+\]/', '', $statement), $cited) >= self::SUPPORTED;
        });

        return [
            'faithfulness' => $statements === [] ? 0.0 : count($supported) / count($statements),
            'answer_relevance' => Evaluator::shareOfFactsIn($case->facts, $answer),
        ];
    }
}
