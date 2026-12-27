<?php

use App\Enums\ApprovalStatus;
use App\Models\Document;
use App\Models\OAuthClient;
use App\Models\Tenant;
use App\Models\ToolApproval;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia;

function pendingNote(Tenant $tenant): ToolApproval
{
    return CurrentTenant::run($tenant, fn () => ToolApproval::create([
        'scopes' => ['notes:write'], 'tool' => 'create_note', 'arguments' => ['title' => 'Plan', 'content' => 'Ship.'], 'status' => ApprovalStatus::Pending,
    ]));
}

beforeEach(function () {
    useOfflineModels();
    $this->user = User::factory()->create();
});

test('the dashboard shows only the tenant\'s own requests', function () {
    $own = pendingNote($this->user->tenant);
    pendingNote(Tenant::factory()->create());

    $this->actingAs($this->user)->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('dashboard')->has('approvals', 1)->where('approvals.0.id', $own->id)->where('usage.tokens', 0));
});

test('a person can approve a note', function () {
    $approval = pendingNote($this->user->tenant);

    $this->actingAs($this->user)->patch(route('tool-approvals.update', $approval), ['approved' => true])->assertRedirect();

    CurrentTenant::set($this->user->tenant);
    expect($approval->refresh())->status->toBe(ApprovalStatus::Executed)->decided_by->toBe($this->user->id)
        ->and(Document::query()->count())->toBe(1);
});

test('another tenant\'s request cannot be decided', function () {
    $tenant = Tenant::factory()->create();
    $approval = pendingNote($tenant);

    $this->actingAs($this->user)->patch(route('tool-approvals.update', $approval), ['approved' => true])->assertNotFound();

    expect(CurrentTenant::run($tenant, fn () => $approval->refresh()->status))->toBe(ApprovalStatus::Pending);
});

test('a new client belongs to the tenant and gets only the chosen scopes', function () {
    $this->actingAs($this->user)->post(route('clients.store'), ['name' => 'CI', 'scopes' => ['documents:read']])->assertRedirect();

    expect(OAuthClient::query()->sole())->tenant_id->toBe($this->user->tenant_id)->scopes->toBe(['documents:read']);
});

test('an unknown scope is refused', function () {
    $this->actingAs($this->user)->post(route('clients.store'), ['name' => 'CI', 'scopes' => ['*']])->assertSessionHasErrors('scopes.0');

    expect(OAuthClient::query()->count())->toBe(0);
});

test('only the owner can revoke a client', function () {
    $this->actingAs($this->user)->post(route('clients.store'), ['name' => 'CI', 'scopes' => ['documents:read']]);
    $client = OAuthClient::query()->sole();

    $this->actingAs(User::factory()->create())->delete(route('clients.destroy', $client->id))->assertNotFound();
    expect($client->refresh()->revoked)->toBeFalse();

    $this->actingAs($this->user)->delete(route('clients.destroy', $client->id))->assertRedirect();
    expect($client->refresh()->revoked)->toBeTrue();
});

test('a person can ask a question', function () {
    Document::factory()->for($this->user->tenant)->indexed(['Refunds take five days.'])->create();

    $body = $this->actingAs($this->user)
        ->postJson(route('ask'), ['question' => 'How long do refunds take?'], ['Accept' => 'text/event-stream'])
        ->assertOk()->streamedContent();

    expect($body)->toContain('event: answer', 'Refunds take five days');
});

test('documents of other tenants are not listed', function () {
    Document::factory()->create();
    $own = Document::factory()->for($this->user->tenant)->create();

    $this->actingAs($this->user)->get(route('documents.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('documents')->has('documents.data', 1)->where('documents.data.0.id', $own->id));
});

test('only listed operators can open Horizon', function () {
    $operator = User::factory()->create();
    $user = User::factory()->create();
    config()->set('horizon.viewers', [$operator->email]);

    expect(Gate::forUser($operator)->allows('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser($user)->allows('viewHorizon'))->toBeFalse();
});
