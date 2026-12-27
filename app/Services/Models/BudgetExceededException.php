<?php

namespace App\Services\Models;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class BudgetExceededException extends RuntimeException
{
    public function __construct(public readonly int $budget)
    {
        parent::__construct("The monthly budget of {$budget} tokens is used up.");
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => 'budget_exceeded'], 402);
    }

    public function report(): bool
    {
        return false;
    }
}
