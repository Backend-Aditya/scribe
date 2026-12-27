<?php

use App\Services\Retrieval\RankFusion;

test('scores follow the reciprocal rank formula', function () {
    $scores = RankFusion::fuse(['vector' => ['a', 'b'], 'text' => ['b', 'c']]);

    expect(array_keys($scores))->toBe(['b', 'a', 'c'])
        ->and($scores['b'])->toEqualWithDelta(1 / 62 + 1 / 61, 1e-12)
        ->and($scores['a'])->toEqualWithDelta(1 / 61, 1e-12);
});

test('weights shift the balance between the rankings', function () {
    $rankings = ['vector' => ['a'], 'text' => ['b']];

    expect(array_key_first(RankFusion::fuse($rankings, ['vector' => 1.0, 'text' => 2.0])))->toBe('b')
        ->and(array_key_first(RankFusion::fuse($rankings, ['vector' => 2.0, 'text' => 1.0])))->toBe('a');
});

test('equal scores have a stable order', function () {
    expect(array_keys(RankFusion::fuse(['vector' => ['z'], 'text' => ['a']])))->toBe(['a', 'z']);
});
