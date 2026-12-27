<?php

use App\Ai\Agents\KnowledgeAgent;
use App\Enums\AgentRunStatus;
use App\Enums\ApprovalStatus;
use App\Enums\Scope;
use App\Models\AgentRun;
use App\Models\Document;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tools\ApprovalDecider;
use App\Tenancy\CurrentTenant;

beforeEach(function () {
    useOfflineModels();
    $this->tenant = Tenant::factory()->create();
    CurrentTenant::set($this->tenant);
});

function startRun(Tenant $tenant, string $input, array $scopes = [Scope::AgentsRun, Scope::KnowledgeSearch, Scope::NotesWrite]): AgentRun
{
    $id = test()->withToken(accessToken($tenant, $scopes))->postJson('/api/v1/agent-runs', ['input' => $input])->assertAccepted()->json('data.id');

    return AgentRun::query()->findOrFail($id);
}

test('a run answers from the documents', function () {
    Document::factory()->for($this->tenant)->indexed(['Refunds take five days.'])->create();

    $run = startRun($this->tenant, 'How long do refunds take?');

    expect($run->error)->toBeNull()
        ->and($run->status)->toBe(AgentRunStatus::Completed)
        ->and($run->output)->toContain('Refunds take five days');
});

test('a run pauses for approval and resumes after the decision', function (bool $approved, int $documents) {
    $run = startRun($this->tenant, 'Save a note that the office moves in May.');

    expect($run->status)->toBe(AgentRunStatus::AwaitingApproval)->and(Document::query()->count())->toBe(0);

    $approval = $run->approvals()->sole();
    app(ApprovalDecider::class)->decide($approval, User::factory()->for($this->tenant)->create(), $approved, 'Seen.');

    expect($run->refresh()->error)->toBeNull()
        ->and($run->status)->toBe(AgentRunStatus::Completed)
        ->and($approval->refresh()->status)->toBe($approved ? ApprovalStatus::Executed : ApprovalStatus::Rejected)
        ->and(Document::query()->count())->toBe($documents);
})->with(['approved' => [true, 1], 'rejected' => [false, 0]]);

test('a run cannot use tools beyond its token', function () {
    $run = startRun($this->tenant, 'Save a note about May.', [Scope::AgentsRun]);

    expect($run->approvals()->count())->toBe(0)
        ->and([...(new KnowledgeAgent($run->principal()))->tools()])->toBe([]);
});

test('a failed run says so', function () {
    KnowledgeAgent::fake(fn () => throw new RuntimeException('Model error'));

    try {
        startRun($this->tenant, 'Hello');
    } catch (Throwable) {
        // The sync driver rethrows a failed job.
    }

    expect(AgentRun::query()->sole())->status->toBe(AgentRunStatus::Failed)->error->toBe('Model error');
});

test('a client sees only its own runs', function () {
    $run = startRun($this->tenant, 'Hello');

    $this->withToken(accessToken($this->tenant, [Scope::AgentsRun]))->getJson("/api/v1/agent-runs/{$run->id}")->assertNotFound();
});
