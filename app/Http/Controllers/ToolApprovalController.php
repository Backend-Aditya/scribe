<?php

namespace App\Http\Controllers;

use App\Http\Requests\DecideToolApprovalRequest;
use App\Models\ToolApproval;
use App\Services\Tools\ApprovalDecider;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ToolApprovalController extends Controller
{
    public function update(DecideToolApprovalRequest $request, ToolApproval $toolApproval, ApprovalDecider $decider): RedirectResponse
    {
        $approved = $request->boolean('approved');
        $decided = $decider->decide($toolApproval, $request->user(), $approved, $request->validated('note'));

        Inertia::flash('toast', $decided
            ? ['type' => 'success', 'message' => $approved ? 'Request approved.' : 'Request rejected.']
            : ['type' => 'error', 'message' => 'Somebody else already decided this request.']);

        return back();
    }
}
