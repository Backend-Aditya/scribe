<?php

namespace App\Services\Usage;

use App\Models\AiUsage;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;

class UsageReporter
{
    /**
     * @return array{month: string, token_budget: int|null, tokens: int, cost_usd: float, unpriced_calls: int, requests: int, models: list<array<string, mixed>>}
     */
    public function forMonth(CarbonImmutable $month): array
    {
        $calls = fn () => AiUsage::query()->toBase()->whereBetween('created_at', [$month->startOfMonth(), $month->endOfMonth()]);

        $models = $calls()
            ->groupBy('operation', 'provider', 'model')
            ->orderBy('operation')->orderBy('provider')->orderBy('model')
            ->select(['operation', 'provider', 'model'])
            ->selectRaw('count(*) as calls')
            ->selectRaw('count(error) as failed_calls')
            ->selectRaw('sum(input_tokens) as input_tokens')
            ->selectRaw('sum(output_tokens) as output_tokens')
            ->selectRaw('sum(cache_read_tokens) as cache_read_tokens')
            ->selectRaw('coalesce(sum(cost_micros), 0) as cost_micros')
            ->selectRaw('count(*) filter (where cost_micros is null and error is null) as unpriced_calls')
            ->selectRaw('round(avg(latency_ms)) as average_latency_ms')
            ->get();

        return [
            'month' => $month->format('Y-m'),
            'token_budget' => CurrentTenant::get()->monthly_token_budget,
            'tokens' => (int) $models->sum('input_tokens') + (int) $models->sum('output_tokens'),
            'cost_usd' => (int) $models->sum('cost_micros') / 1_000_000,
            'unpriced_calls' => (int) $models->sum('unpriced_calls'),
            'requests' => $calls()->distinct()->count('request_id'),
            'models' => array_values($models->map(fn (object $row): array => [
                'operation' => $row->operation,
                'provider' => $row->provider,
                'model' => $row->model,
                'calls' => (int) $row->calls,
                'failed_calls' => (int) $row->failed_calls,
                'input_tokens' => (int) $row->input_tokens,
                'output_tokens' => (int) $row->output_tokens,
                'cache_read_tokens' => (int) $row->cache_read_tokens,
                'cost_usd' => (int) $row->cost_micros / 1_000_000,
                'average_latency_ms' => (int) $row->average_latency_ms,
            ])->all()),
        ];
    }

    /**
     * @return array{input_tokens: int, output_tokens: int, cost_usd: float|null}
     */
    public function forRequest(string $requestId): array
    {
        $calls = AiUsage::query()->where('request_id', $requestId)->get();

        return [
            'input_tokens' => (int) $calls->sum('input_tokens'),
            'output_tokens' => (int) $calls->sum('output_tokens'),
            'cost_usd' => $calls->contains(fn (AiUsage $call): bool => $call->cost_micros === null && $call->error === null)
                ? null
                : (int) $calls->sum('cost_micros') / 1_000_000,
        ];
    }
}
