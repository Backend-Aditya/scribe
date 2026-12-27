<?php

use App\Enums\ApprovalStatus;
use App\Enums\Scope;
use App\Models\Document;
use App\Models\Tenant;
use App\Models\ToolApproval;
use App\Tenancy\CurrentTenant;

/**
 * A stateless request as the 2026-07-28 protocol defines it: no session, the version travels with every call.
 */
function mcp(string $token, string $method, array $params = [])
{
    return test()->withToken($token)->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => $method,
        'params' => [...$params, '_meta' => [
            'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
            'io.modelcontextprotocol/clientCapabilities' => (object) [],
        ]],
    ], array_filter([
        'Accept' => 'application/json, text/event-stream',
        'MCP-Protocol-Version' => '2026-07-28',
        'Mcp-Method' => $method,
        'Mcp-Name' => $params['name'] ?? null,
    ]));
}

beforeEach(function () {
    useOfflineModels();
    $this->tenant = Tenant::factory()->create();
});

test('only tools the token allows are listed', function () {
    $token = accessToken($this->tenant, [Scope::KnowledgeSearch, Scope::NotesWrite], 'http://localhost/mcp');

    $response = mcp($token, 'tools/list')->assertOk();

    expect($response->json('result.tools.*.name'))->toBe(['search_knowledge', 'create_note'])
        ->and($response->json('result.tools.0.inputSchema.required'))->toBe(['query']);
});

test('a document can be searched and read', function () {
    $document = Document::factory()->for($this->tenant)->indexed(['Refunds take five days. Ask sam@example.com.'])->create();
    $token = accessToken($this->tenant, [Scope::KnowledgeSearch, Scope::DocumentsRead], 'http://localhost/mcp');

    $found = mcp($token, 'tools/call', ['name' => 'search_knowledge', 'arguments' => ['query' => 'refunds']])->assertOk()->json('result.content.0.text');
    $read = mcp($token, 'tools/call', ['name' => 'read_document', 'arguments' => ['document_id' => $document->id]])->assertOk()->json('result.content.0.text');

    expect($found)->toContain('Refunds take five days', $document->id, '[EMAIL]')->not->toContain('sam@example.com')
        ->and($read)->toContain('Refunds take five days', 'pages="1"');
});

test('another tenant\'s document cannot be read', function () {
    $document = Document::factory()->indexed(['Secret.'])->create();
    $token = accessToken($this->tenant, [Scope::DocumentsRead], 'http://localhost/mcp');

    mcp($token, 'tools/call', ['name' => 'read_document', 'arguments' => ['document_id' => $document->id]])
        ->assertJsonPath('result.isError', true)
        ->assertDontSee('Secret.');
});

test('a tool outside the token\'s scopes cannot be called', function () {
    $token = accessToken($this->tenant, [Scope::KnowledgeSearch], 'http://localhost/mcp');

    mcp($token, 'tools/call', ['name' => 'create_note', 'arguments' => ['title' => 'a', 'content' => 'b']])->assertJsonPath('error.code', -32602);

    expect(CurrentTenant::run($this->tenant, fn () => ToolApproval::query()->count()))->toBe(0);
});

test('creating a note waits for approval', function () {
    $token = accessToken($this->tenant, [Scope::NotesWrite], 'http://localhost/mcp');

    mcp($token, 'tools/call', ['name' => 'create_note', 'arguments' => ['title' => 'Plan', 'content' => 'Ship it.']])
        ->assertOk()->assertSee('Waiting for a person');

    CurrentTenant::set($this->tenant);
    expect(ToolApproval::query()->sole()->status)->toBe(ApprovalStatus::Pending)
        ->and(Document::query()->count())->toBe(0);
});

test('invalid arguments are reported to the model', function () {
    $token = accessToken($this->tenant, [Scope::NotesWrite], 'http://localhost/mcp');

    mcp($token, 'tools/call', ['name' => 'create_note', 'arguments' => ['title' => 'Plan']])->assertJsonPath('result.isError', true);
});

test('a token for the rest api is refused', function () {
    $response = mcp(accessToken($this->tenant, [Scope::KnowledgeSearch]), 'tools/list')->assertUnauthorized();

    expect($response->headers->get('WWW-Authenticate'))->toContain('/.well-known/oauth-protected-resource/mcp');
});
