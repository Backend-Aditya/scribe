<?php

namespace App\Services\Models;

use App\Enums\AiOperation;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Every provider for an operation has an open circuit.
 */
class ModelsUnavailableException extends RuntimeException
{
    public function __construct(AiOperation $operation, private int $retryAfter)
    {
        parent::__construct("No {$operation->value} model is available right now.");
    }

    public function render(): JsonResponse
    {
        return response()
            ->json(['message' => $this->getMessage(), 'code' => 'models_unavailable'], 503)
            ->header('Retry-After', (string) $this->retryAfter);
    }
}
