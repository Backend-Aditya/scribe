<?php

use App\Ai\Agents\JudgeAgent;
use App\Models\Tenant;
use App\Services\Evaluation\EvaluationCase;
use App\Services\Evaluation\Evaluator;
use App\Services\Evaluation\Judge;
use App\Services\Evaluation\LexicalJudge;
use App\Services\Evaluation\ModelJudge;
use App\Tenancy\CurrentTenant;

test('precision rewards relevant chunks at the top', function (array $contexts, float $expected) {
    expect(Evaluator::precision(['fact'], $contexts))->toEqualWithDelta($expected, 0.0001);
})->with([
    'first' => [['a fact', 'x', 'y'], 1.0],
    'third' => [['x', 'y', 'a fact'], 1 / 3],
    'first and third' => [['a fact', 'x', 'fact'], (1 + 2 / 3) / 2],
    'missing' => [['x'], 0.0],
]);

test('a statement its cited source does not support lowers faithfulness', function () {
    $scores = (new LexicalJudge)->score(
        new EvaluationCase('How long?', ['five days']),
        'Refunds take five days [1]. Unicorns deliver parcels [1].',
        ['Refunds take five days.'],
    );

    expect($scores)->toBe(['faithfulness' => 0.5, 'answer_relevance' => 1.0]);
});

test('a model can act as the judge', function () {
    CurrentTenant::set(Tenant::factory()->create());
    JudgeAgent::fake([['total_statements' => 4, 'supported_statements' => 3, 'relevance' => 0.9]]);

    expect(app(ModelJudge::class)->score(new EvaluationCase('Q', ['f']), 'A', ['C']))->toBe(['faithfulness' => 0.75, 'answer_relevance' => 0.9]);
});

test('the shipped evaluation sets pass with offline models and leave nothing behind', function () {
    useOfflineModels();
    $this->app->bind(Judge::class, LexicalJudge::class);

    $this->artisan('scribe:eval')->assertSuccessful();

    expect(Tenant::query()->count())->toBe(0);
});

test('the command fails when quality drops', function () {
    useOfflineModels();
    $this->app->bind(Judge::class, LexicalJudge::class);
    config()->set('scribe.evaluation.thresholds.context_recall', 1.01);

    $this->artisan('scribe:eval')->assertFailed();
});
