<?php

namespace Database\Factories;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->company()];
    }

    public function withTokenBudget(int $tokens): static
    {
        return $this->state(['monthly_token_budget' => $tokens]);
    }
}
