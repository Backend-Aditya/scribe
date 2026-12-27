<?php

namespace App\Services\Usage;

use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\Usage;

class PriceList
{
    /**
     * Cost in millionths of a US dollar, or null when the model has no configured price.
     * Dollars per million tokens is the same number as micro-dollars per token.
     */
    public static function costInMicros(string $model, Usage $usage): ?int
    {
        /** @var array{input: float, output: float, cache_read: float, cache_write: float}|null $price */
        $price = config('scribe.prices')[$model] ?? null;

        if ($price === null) {
            return null;
        }

        $cacheRead = $usage instanceof TextUsage ? $usage->cacheReadInputTokens ?? 0 : 0;
        $cacheWrite = $usage instanceof TextUsage ? $usage->cacheWriteInputTokens ?? 0 : 0;

        return (int) round(
            ($usage->inputTokens - $cacheRead - $cacheWrite) * $price['input']
            + $cacheRead * $price['cache_read']
            + $cacheWrite * $price['cache_write']
            + $usage->outputTokens * $price['output']
        );
    }
}
