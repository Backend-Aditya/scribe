<?php

namespace App\Services\Retrieval;

/**
 * Weighted reciprocal rank fusion: score(d) = sum of weight / (k + rank). It uses ranks only, so cosine distances
 * and full-text scores, which live on different scales, can be combined without normalising them.
 */
class RankFusion
{
    /**
     * @param  array<string, list<string>>  $rankings  Item ids by ranking name, best first.
     * @param  array<string, float>  $weights
     * @return array<string, float> Scores by item id, best first.
     */
    public static function fuse(array $rankings, array $weights = [], int $k = 60): array
    {
        $scores = [];

        foreach ($rankings as $name => $ids) {
            foreach ($ids as $index => $id) {
                $scores[$id] = ($scores[$id] ?? 0.0) + ($weights[$name] ?? 1.0) / ($k + $index + 1);
            }
        }

        // Ties break on id, so equal scores always come back in the same order.
        uksort($scores, fn (string $a, string $b): int => [$scores[$b], $a] <=> [$scores[$a], $b]);

        return $scores;
    }
}
