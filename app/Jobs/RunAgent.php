<?php

namespace App\Jobs;

use App\Ai\Agents\KnowledgeAgent;
use App\Enums\AgentRunStatus;
use App\Enums\AiOperation;
use App\Enums\ApprovalStatus;
use App\Enums\WebhookEvent;
use App\Models\AgentRun;
use App\Models\ToolApproval;
use App\Services\Models\ModelRouter;
use App\Services\Safety\OutputGuard;
use App\Services\Webhooks\WebhookDispatcher;
use App\Tenancy\CurrentTenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Approvals\Decision;
use Laravel\Ai\Approvals\Decisions;
use Laravel\Ai\Approvals\PendingApproval;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\ToolResult;
use Throwable;

/**
 * Starts an agent run, or resumes one after its approvals are decided. It never retries by itself: a run may
 * already have saved a note, and the SDK has already tried the other providers.
 */
#[Tries(1)]
#[Timeout(600)]
class RunAgent implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $tenantId,
        public readonly string $runId,
    ) {}

    public function handle(ModelRouter $router, OutputGuard $guard, WebhookDispatcher $webhooks): void
    {
        CurrentTenant::run($this->tenantId, function () use ($router, $guard, $webhooks): void {
            $run = AgentRun::query()->findOrFail($this->runId);
            $decided = $run->approvals()->whereIn('status', [ApprovalStatus::Approved, ApprovalStatus::Rejected])->whereNull('result')->get();

            $run->update(['status' => AgentRunStatus::Running]);

            $response = (new KnowledgeAgent($run->principal()))
                ->continueOrStart($run->conversation_id, as: CurrentTenant::get())
                ->prompt(
                    $run->conversation_id === null ? $run->input : $this->decisions($decided->all()),
                    provider: $router->providersFor(AiOperation::Text),
                );

            $this->recordResults($decided->all(), $response);

            if ($response->hasPendingApprovals()) {
                $this->pause($run, $response);
                $webhooks->dispatch(WebhookEvent::AgentRunAwaitingApproval, ['agent_run_id' => $run->id]);

                return;
            }

            $sources = $response->toolResults->map(fn (ToolResult $result): string => is_string($result->result) ? $result->result : (string) json_encode($result->result));

            $run->update([
                'status' => AgentRunStatus::Completed,
                'conversation_id' => $response->conversationId,
                'output' => $guard->check($response->text, $sources->implode("\n")),
            ]);

            $webhooks->dispatch(WebhookEvent::AgentRunFinished, ['agent_run_id' => $run->id, 'status' => $run->status->value]);
        });
    }

    public function failed(?Throwable $exception): void
    {
        CurrentTenant::run($this->tenantId, function () use ($exception): void {
            $run = AgentRun::query()->find($this->runId);

            if ($run === null) {
                return;
            }

            $run->update(['status' => AgentRunStatus::Failed, 'error' => $exception?->getMessage() ?? 'Unknown error.']);

            app(WebhookDispatcher::class)->dispatch(WebhookEvent::AgentRunFinished, ['agent_run_id' => $run->id, 'status' => $run->status->value]);
        });
    }

    /**
     * @param  array<int, ToolApproval>  $approvals
     */
    private function decisions(array $approvals): Decisions
    {
        $decisions = [];

        foreach ($approvals as $approval) {
            $decisions[(string) $approval->tool_call_id] = $approval->status === ApprovalStatus::Approved
                ? Decision::approve()
                : Decision::reject($approval->decision_note ?? 'A person rejected this call.');
        }

        return Decisions::from($decisions);
    }

    /**
     * @param  array<int, ToolApproval>  $approvals
     */
    private function recordResults(array $approvals, AgentResponse $response): void
    {
        $results = $response->toolResults->keyBy(fn (ToolResult $result): string => $result->id);

        foreach ($approvals as $approval) {
            $result = $results->get((string) $approval->tool_call_id)?->result;

            $approval->update([
                'status' => $approval->status === ApprovalStatus::Approved ? ApprovalStatus::Executed : ApprovalStatus::Rejected,
                'result' => is_string($result) ? $result : 'Handled by the agent run.',
            ]);
        }
    }

    private function pause(AgentRun $run, AgentResponse $response): void
    {
        DB::transaction(function () use ($run, $response): void {
            $run->update(['status' => AgentRunStatus::AwaitingApproval, 'conversation_id' => $response->conversationId]);

            $response->pendingApprovals->each(fn (PendingApproval $pending) => $run->approvals()->create([
                'tool_call_id' => $pending->id,
                'client_id' => $run->client_id,
                'user_id' => $run->user_id,
                'scopes' => $run->scopes,
                'tool' => $pending->tool,
                'arguments' => $pending->arguments,
                'reason' => $pending->reason,
                'status' => ApprovalStatus::Pending,
            ]));
        });
    }
}
