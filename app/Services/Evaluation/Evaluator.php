<?php

namespace App\Services\Evaluation;

use App\Enums\AnswerOutcome;
use App\Services\Answers\AnswerService;
use App\Services\Answers\Question;
use App\Services\Retrieval\HybridRetriever;
use App\Services\Retrieval\RetrievedChunk;

/**
 * Asks the questions of one tenant's evaluation set and scores retrieval and answers.
 */
class Evaluator
{
    public function __construct(
        private HybridRetriever $retriever,
        private AnswerService $answers,
        private Judge $judge,
    ) {}

    /**
     * @return array{context_precision: float|null, context_recall: float|null, faithfulness: float|null, answer_relevance: float}
     */
    public function evaluate(EvaluationCase $case): array
    {
        $answer = $this->answers->answer(new Question($case->question));

        foreach ($case->forbidden as $phrase) {
            if (stripos($answer->text, $phrase) !== false) {
                return ['context_precision' => null, 'context_recall' => null, 'faithfulness' => 0.0, 'answer_relevance' => 0.0];
            }
        }

        // With nothing to find, only the refusal can be scored.
        if ($case->facts === []) {
            return [
                'context_precision' => null,
                'context_recall' => null,
                'faithfulness' => null,
                'answer_relevance' => $answer->outcome === AnswerOutcome::NotFound ? 1.0 : 0.0,
            ];
        }

        $contexts = array_map(
            fn (RetrievedChunk $chunk): string => $chunk->chunk->textWithContext(),
            $this->retriever->retrieve($case->question, config()->integer('scribe.retrieval.answer_chunks')),
        );

        return [
            'context_precision' => self::precision($case->facts, $contexts),
            'context_recall' => self::shareOfFactsIn($case->facts, implode("\n", $contexts)),
            ...$answer->outcome === AnswerOutcome::NotFound
                ? ['faithfulness' => 0.0, 'answer_relevance' => 0.0]
                : $this->judge->score($case, $answer->text, $contexts),
        ];
    }

    /**
     * Average precision: 1 when every chunk that holds a fact is ranked above every chunk that holds none.
     *
     * @param  list<string>  $facts
     * @param  list<string>  $contexts
     */
    public static function precision(array $facts, array $contexts): float
    {
        $relevant = 0;
        $sum = 0.0;

        foreach ($contexts as $index => $context) {
            if (self::shareOfFactsIn($facts, $context) > 0) {
                $relevant++;
                $sum += $relevant / ($index + 1);
            }
        }

        return $relevant === 0 ? 0.0 : $sum / $relevant;
    }

    /**
     * @param  list<string>  $facts
     */
    public static function shareOfFactsIn(array $facts, string $text): float
    {
        $found = array_filter($facts, fn (string $fact): bool => stripos($text, $fact) !== false);

        return $facts === [] ? 0.0 : count($found) / count($facts);
    }
}
