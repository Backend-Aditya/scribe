<?php

namespace App\Services\Models;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Stops calls to a provider that keeps failing or has become very slow. State is shared through the cache, so
 * one worker's failures protect the others. After the cooldown a single failure opens the circuit again.
 */
class CircuitBreaker
{
    public function isOpen(string $provider): bool
    {
        return Cache::has($this->openKey($provider));
    }

    public function recordSuccess(string $provider, int $latencyMs): void
    {
        if ($latencyMs > config()->integer('scribe.circuit_breaker.slow_call_ms')) {
            $this->recordFailure($provider);

            return;
        }

        Cache::forget($this->failuresKey($provider));
    }

    public function recordFailure(string $provider): void
    {
        $threshold = config()->integer('scribe.circuit_breaker.failure_threshold');
        $window = config()->integer('scribe.circuit_breaker.window_seconds');
        $cooldown = config()->integer('scribe.circuit_breaker.cooldown_seconds');

        Cache::add($this->failuresKey($provider), 0, $window);

        if (Cache::increment($this->failuresKey($provider)) < $threshold) {
            return;
        }

        Cache::put($this->openKey($provider), true, $cooldown);
        Cache::put($this->failuresKey($provider), $threshold - 1, $cooldown + $window);

        Log::warning('Circuit opened for an AI provider.', ['provider' => $provider]);
    }

    private function openKey(string $provider): string
    {
        return "circuit:{$provider}:open";
    }

    private function failuresKey(string $provider): string
    {
        return "circuit:{$provider}:failures";
    }
}
