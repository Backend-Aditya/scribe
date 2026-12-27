<?php

namespace App\Services\Models;

use App\Enums\AiOperation;
use App\Models\AiUsage;
use App\Tenancy\CurrentTenant;

/**
 * The one place that decides which models a call may use. Every model call asks here first, so budgets and
 * circuit breakers cannot be bypassed.
 */
class ModelRouter
{
    public function __construct(private CircuitBreaker $breaker) {}

    /**
     * Providers and models in failover order, without providers whose circuit is open.
     *
     * @return non-empty-array<string, string>
     */
    public function providersFor(AiOperation $operation): array
    {
        $this->ensureWithinBudget();

        /** @var array<string, string> $configured */
        $configured = config()->array("scribe.models.{$operation->value}");
        $available = array_filter($configured, fn (string $provider): bool => ! $this->breaker->isOpen($provider), ARRAY_FILTER_USE_KEY);

        if ($available === []) {
            throw new ModelsUnavailableException($operation, config()->integer('scribe.circuit_breaker.cooldown_seconds'));
        }

        return $available;
    }

    /**
     * Usage is only known after a call, so concurrent requests can overshoot the budget by what is in flight.
     */
    private function ensureWithinBudget(): void
    {
        $budget = CurrentTenant::get()->monthly_token_budget;

        if ($budget === null) {
            return;
        }

        $used = (int) AiUsage::query()
            ->where('created_at', '>=', now()->startOfMonth())
            ->toBase()
            ->selectRaw('coalesce(sum(input_tokens + output_tokens), 0) as total')
            ->value('total');

        if ($used >= $budget) {
            throw new BudgetExceededException($budget);
        }
    }
}
