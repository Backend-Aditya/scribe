<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ShowUsageRequest;
use App\Services\Usage\UsageReporter;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class UsageController extends Controller
{
    public function __invoke(ShowUsageRequest $request, UsageReporter $reporter): JsonResponse
    {
        $month = $request->validated('month');

        return response()->json(['data' => $reporter->forMonth(
            $month === null ? CarbonImmutable::now() : CarbonImmutable::createFromFormat('!Y-m', $month),
        )]);
    }
}
