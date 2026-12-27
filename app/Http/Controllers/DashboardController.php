<?php

namespace App\Http\Controllers;

use App\Enums\ApprovalStatus;
use App\Models\ToolApproval;
use App\Services\Usage\UsageReporter;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(UsageReporter $usage): Response
    {
        return Inertia::render('dashboard', [
            'approvals' => ToolApproval::query()
                ->where('status', ApprovalStatus::Pending)
                ->oldest('id')
                ->limit(50)
                ->get()
                ->map(fn (ToolApproval $approval): array => [
                    'id' => $approval->id,
                    'tool' => $approval->tool,
                    'arguments' => $approval->arguments,
                    'reason' => $approval->reason,
                    'requested_at' => $approval->created_at?->diffForHumans(),
                ]),
            'usage' => $usage->forMonth(CarbonImmutable::now()),
        ]);
    }
}
