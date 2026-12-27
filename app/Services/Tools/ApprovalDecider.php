<?php

namespace App\Services\Tools;

use App\Enums\AgentRunStatus;
use App\Enums\ApprovalStatus;
use App\Jobs\RunAgent;
use App\Models\AgentRun;
use App\Models\ToolApproval;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

class ApprovalDecider
{
    public function __construct(private Toolbox $toolbox) {}

    /**
     * Returns false when somebody else already decided. The status changes under a lock, so an approved call runs once.
     */
    public function decide(ToolApproval $approval, User $user, bool $approved, ?string $note = null): bool
    {
        $decided = DB::transaction(function () use ($approval, $user, $approved, $note): ?ToolApproval {
            // Lock the run first: two people deciding its last two approvals must not both miss that they were last.
            $run = $approval->agent_run_id === null ? null : AgentRun::query()->lockForUpdate()->find($approval->agent_run_id);
            $locked = ToolApproval::query()->lockForUpdate()->findOrFail($approval->id);

            if ($locked->status !== ApprovalStatus::Pending) {
                return null;
            }

            $locked->update([
                'status' => $approved ? ApprovalStatus::Approved : ApprovalStatus::Rejected,
                'decided_by' => $user->id,
                'decided_at' => now(),
                'decision_note' => $note,
            ]);

            if ($run !== null && $run->approvals()->where('status', ApprovalStatus::Pending)->doesntExist()) {
                $run->update(['status' => AgentRunStatus::Queued]);
                RunAgent::dispatch($run->tenant_id, $run->id)->afterCommit();
            }

            return $locked;
        });

        if ($decided === null) {
            return false;
        }

        // The agent loop runs its own tools when it resumes. Direct calls run here.
        if ($approved && $decided->agent_run_id === null) {
            $this->execute($decided);
        }

        return true;
    }

    private function execute(ToolApproval $approval): void
    {
        try {
            $result = $this->toolbox->find($approval->tool, $approval->principal())?->run($approval->arguments)
                ?? throw new \LogicException("Tool [{$approval->tool}] no longer exists.");

            $approval->update(['status' => ApprovalStatus::Executed, 'result' => $result]);
        } catch (Throwable $exception) {
            report($exception);

            $approval->update(['status' => ApprovalStatus::Failed, 'result' => $exception->getMessage()]);
        }
    }
}
