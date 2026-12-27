<?php

use App\Models\Document;
use App\Models\Tenant;
use App\Services\Models\CircuitBreaker;
use App\Services\Retrieval\HybridRetriever;
use App\Tenancy\CurrentTenant;
use Laravel\Ai\Prompts\RerankingPrompt;
use Laravel\Ai\Reranking;
use Laravel\Ai\Responses\Data\RankedDocument;

beforeEach(function () {
    CurrentTenant::set($this->tenant = Tenant::factory()->create());
});

test('chunks are found by meaning and by exact words', function () {
    config()->set('scribe.models.reranking', []);
    Document::factory()->for($this->tenant)->indexed(
        ['Holiday entitlement is generous.', 'Error code ZX-991 means low ink.', 'Unrelated.'],
        [axisVector(0), axisVector(1), axisVector(2)],
    )->create();

    $results = app(HybridRetriever::class)->retrieve('ZX-991', 2, embedding: axisVector(0));

    expect(array_map(fn ($result) => $result->chunk->content, $results))
        ->toContain('Holiday entitlement is generous.', 'Error code ZX-991 means low ink.');
});

test('the reranker decides the final order', function () {
    Reranking::fake(fn (RerankingPrompt $prompt): array => array_map(
        fn (string $document, int $index) => new RankedDocument($index, $document, str_contains($document, 'best') ? 0.9 : 0.1),
        $prompt->documents,
        array_keys($prompt->documents),
    ));
    Document::factory()->for($this->tenant)->indexed(['The close one.', 'The best one.'], [axisVector(0), axisVector(1)])->create();

    $results = app(HybridRetriever::class)->retrieve('anything', 1, embedding: axisVector(0));

    expect($results[0]->chunk->content)->toBe('The best one.')->and($results[0]->score)->toBe(0.9);
});

test('search still works when the reranker is down', function () {
    config()->set('scribe.circuit_breaker.failure_threshold', 1);
    app(CircuitBreaker::class)->recordFailure('cohere');
    Document::factory()->for($this->tenant)->indexed(['Near.', 'Far.'], [axisVector(0), axisVector(1)])->create();

    $results = app(HybridRetriever::class)->retrieve('query', 5, embedding: axisVector(0));

    expect($results[0]->chunk->content)->toBe('Near.');
});

test('another tenant\'s chunks are never returned', function () {
    config()->set('scribe.models.reranking', []);
    Document::factory()->indexed(['Their secret plan.'], [axisVector(0)])->create();
    Document::factory()->for($this->tenant)->indexed(['Our plan.'], [axisVector(5)])->create();

    $results = app(HybridRetriever::class)->retrieve('secret plan', 10, embedding: axisVector(0));

    expect(array_map(fn ($result) => $result->chunk->content, $results))->toBe(['Our plan.']);
});

test('results can be limited to chosen documents', function () {
    config()->set('scribe.models.reranking', []);
    Document::factory()->for($this->tenant)->indexed(['Alpha policy.'], [axisVector(0)])->create();
    $wanted = Document::factory()->for($this->tenant)->indexed(['Beta policy.'], [axisVector(1)])->create();

    $results = app(HybridRetriever::class)->retrieve('policy', 10, [$wanted->id], axisVector(0));

    expect(array_map(fn ($result) => $result->chunk->content, $results))->toBe(['Beta policy.']);
});
