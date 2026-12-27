<?php

namespace App\Services\Evaluation;

use App\Ai\Agents\JudgeAgent;
use App\Enums\AiOperation;
use App\Services\Models\ModelRouter;

/**
 * Scoring by a model, for prose that a word comparison cannot judge.
 */
class ModelJudge implements Judge
{
    public function __construct(private ModelRouter $router) {}

    public function score(EvaluationCase $case, string $answer, array $contexts): array
    {
        $sources = implode("\n", array_map(fn (string $context, int $index): string => sprintf("<source id=\"%d\">\n%s\n</source>", $index + 1, $context), $contexts, array_keys($contexts)));

        $response = (new JudgeAgent)->prompt(
            "{$sources}\n\n<question>\n{$case->question}\n</question>\n\n<answer>\n{$answer}\n</answer>",
            provider: $this->router->providersFor(AiOperation::Text),
        );

        return [
            'faithfulness' => $response['total_statements'] > 0 ? min(1.0, $response['supported_statements'] / $response['total_statements']) : 0.0,
            'answer_relevance' => max(0.0, min(1.0, (float) $response['relevance'])),
        ];
    }
}
