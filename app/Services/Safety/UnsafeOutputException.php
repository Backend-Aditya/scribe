<?php

namespace App\Services\Safety;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class UnsafeOutputException extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => 'The answer was withheld by a safety check.', 'code' => 'unsafe_output'], 422);
    }
}
