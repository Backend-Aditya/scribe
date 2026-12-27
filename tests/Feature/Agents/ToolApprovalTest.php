<?php

use App\Enums\ApprovalStatus;
use App\Enums\Scope;
use App\Models\Document;
use App\Models\Tenant;
use App\Models\ToolApproval;
use App\Models\User;
use App\Services\Tools\ApprovalDecider;
use App\Tenancy\CurrentTenant;

beforeEach(function () {
    useOfflineModels();
    $this->tenant = Tenant::factory()->create();
    $this->token = accessToken($this->tenant, [Scope::NotesWrite, Scope::KnowledgeSearch]);
    CurrentTenant::set($this->tenant);
});

function requestNote(string $token): ToolApproval
{
    $id = test()->withToken($token)
        ->postJson('/api/v1/tools/create_note/calls', ['arguments' => ['title' => 'Plan', 'content' => 'Ship it.']])
        ->assertAccepted()->assertJsonPath('data.status', 'awaiting_approval')->json('data.approval_id');

    return ToolApproval::query()->findOrFail($id);
}

test('the tool list matches the token', function () {
    $this->withToken($this->token)->getJson('/api/v1/tools')->assertOk()
        ->assertJsonPath('data.*.name', ['search_knowledge', 'create_note'])
        ->assertJsonPath('data.*.requires_approval', [false, true]);
});

test('a read tool answers at once', function () {
    Document::factory()->for($this->tenant)->indexed(['Refunds take five days.'])->create();

    $this->withToken($this->token)->postJson('/api/v1/tools/search_knowledge/calls', ['arguments' => ['query' => 'refunds']])
        ->assertOk()->assertJsonPath('data.status', 'completed')->assertSee('five days');
});

test('bad tool calls are refused', function (string $tool, array $arguments, int $status) {
    $this->withToken($this->token)->postJson("/api/v1/tools/{$tool}/calls", ['arguments' => $arguments])->assertStatus($status);

    expect(ToolApproval::query()->count())->toBe(0);
})->with([
    'unknown tool' => ['drop_tables', [], 404],
    'missing content' => ['create_note', ['title' => 'x'], 422],
]);

test('an approved note is saved and searchable', function () {
    $approval = requestNote($this->token);

    $decided = app(ApprovalDecider::class)->decide($approval, User::factory()->for($this->tenant)->create(), approved: true);

    expect($decided)->toBeTrue()
        ->and($approval->refresh()->status)->toBe(ApprovalStatus::Executed)
        ->and(Document::query()->sole()->title)->toBe('Plan');

    $this->withToken($this->token)->getJson("/api/v1/tool-approvals/{$approval->id}")->assertOk()->assertJsonPath('data.status', 'executed');
});

test('a rejected note is not saved', function () {
    $approval = requestNote($this->token);

    app(ApprovalDecider::class)->decide($approval, User::factory()->for($this->tenant)->create(), approved: false, note: 'Not true.');

    expect($approval->refresh())->status->toBe(ApprovalStatus::Rejected)->decision_note->toBe('Not true.')
        ->and(Document::query()->count())->toBe(0);
});

test('an approval can be decided only once', function () {
    $approval = requestNote($this->token);
    $user = User::factory()->for($this->tenant)->create();

    app(ApprovalDecider::class)->decide($approval, $user, approved: true);

    expect(app(ApprovalDecider::class)->decide($approval, $user, approved: true))->toBeFalse()
        ->and(Document::query()->count())->toBe(1);
});

test('a client sees only its own approvals', function () {
    $approval = requestNote($this->token);

    $this->withToken(accessToken($this->tenant, [Scope::NotesWrite]))->getJson("/api/v1/tool-approvals/{$approval->id}")->assertNotFound();
});
