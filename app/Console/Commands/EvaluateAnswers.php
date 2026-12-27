<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\Evaluation\EvaluationCase;
use App\Services\Evaluation\Evaluator;
use App\Services\Ingestion\DocumentIngestor;
use App\Tenancy\CurrentTenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;

#[Signature('scribe:eval {--details : Show the scores of every question}')]
#[Description('Score retrieval and answers on each evaluation set, and fail below the configured thresholds')]
class EvaluateAnswers extends Command
{
    public function handle(): int
    {
        // Documents must be indexed before the first question is asked.
        config()->set('queue.default', 'sync');

        /** @var array<string, float> $thresholds */
        $thresholds = config()->array('scribe.evaluation.thresholds');
        $rows = [];
        $passed = true;

        foreach (File::directories(resource_path('evals')) as $directory) {
            $scores = $this->evaluate($directory);
            $row = [basename($directory)];

            foreach ($thresholds as $metric => $threshold) {
                $average = (float) $scores->pluck($metric)->reject(fn (?float $score): bool => $score === null)->avg();
                $passed = $passed && $average >= $threshold;
                $row[] = sprintf('%.3f %s', $average, $average >= $threshold ? 'ok' : "BELOW {$threshold}");
            }

            $rows[] = $row;
        }

        $this->table(['evaluation set', ...array_keys($thresholds)], $rows);
        $this->line('Models: '.implode(', ', array_merge(...array_values(array_map(array_values(...), config()->array('scribe.models'))))));

        if (! $passed) {
            $this->error('Quality is below the threshold.');
        }

        return $passed ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return Collection<int, array{context_precision: float|null, context_recall: float|null, faithfulness: float|null, answer_relevance: float}>
     */
    private function evaluate(string $directory): Collection
    {
        $tenant = Tenant::create(['name' => 'Evaluation '.basename($directory)]);

        try {
            return CurrentTenant::run($tenant, function () use ($directory): Collection {
                $this->ingest($directory);

                $evaluator = app(Evaluator::class);

                return $this->cases($directory)->map(function (EvaluationCase $case) use ($evaluator): array {
                    $scores = $evaluator->evaluate($case);

                    if ($this->option('details')) {
                        $this->line($case->question.' '.json_encode($scores));
                    }

                    return $scores;
                });
            });
        } finally {
            $tenant->delete();
        }
    }

    private function ingest(string $directory): void
    {
        foreach (File::files($directory.'/documents') as $file) {
            app(DocumentIngestor::class)->fromNote(str($file->getFilenameWithoutExtension())->headline()->toString(), $file->getContents());
        }
    }

    /**
     * @return Collection<int, EvaluationCase>
     */
    private function cases(string $directory): Collection
    {
        return collect(File::json($directory.'/cases.json', JSON_THROW_ON_ERROR))->map(
            fn (array $case): EvaluationCase => new EvaluationCase($case['question'], $case['facts'], $case['forbidden'] ?? [], $case['needs_real_model'] ?? false),
        )->reject(function (EvaluationCase $case): bool {
            $skipped = $case->needsRealModel && config('scribe.models.text') === ['offline' => 'offline-extractive'];

            if ($skipped) {
                $this->warn('Skipped, needs a real model: '.$case->question);
            }

            return $skipped;
        });
    }
}
