<?php

use App\Enums\Scope;
use App\Jobs\Ingestion\ExtractVersion;
use App\Models\Document;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Embeddings;

test('an uploaded file is accepted and indexed', function () {
    Storage::fake();
    Embeddings::fake();
    $tenant = Tenant::factory()->create();

    $response = $this->withToken(accessToken($tenant, [Scope::DocumentsWrite, Scope::DocumentsRead]))
        ->postJson('/api/v1/documents', ['file' => UploadedFile::fake()->createWithContent('Handbook.md', "# Leave\n\n25 days.")]);

    $response->assertAccepted()
        ->assertHeader('Content-Type', 'application/vnd.api+json')
        ->assertJsonPath('data.type', 'documents')
        ->assertJsonPath('data.attributes.title', 'Handbook')
        ->assertJsonPath('data.attributes.live_version.status', 'ready');

    $this->getJson($response->headers->get('Location'))->assertOk()->assertJsonPath('data.id', $response->json('data.id'));
});

test('invalid uploads are rejected', function (array $payload, string $field) {
    Queue::fake();
    $tenant = Tenant::factory()->create();

    $this->withToken(accessToken($tenant, [Scope::DocumentsWrite]))
        ->postJson('/api/v1/documents', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor($field);

    expect(CurrentTenant::run($tenant, fn () => Document::query()->count()))->toBe(0);
})->with([
    'nothing sent' => [[], 'file'],
    'wrong extension' => [fn () => ['file' => UploadedFile::fake()->create('run.exe', 5)], 'file'],
    'too large' => [fn () => ['file' => UploadedFile::fake()->create('big.pdf', 30_000, 'application/pdf')], 'file'],
    'wrong url scheme' => [['url' => 'file:///etc/passwd'], 'url'],
]);

test('re-indexing queues a new version and leaves the live one in place', function () {
    Queue::fake();
    $tenant = Tenant::factory()->create();
    $document = Document::factory()->for($tenant)->indexed(['Old.'])->create();

    $this->withToken(accessToken($tenant, [Scope::DocumentsWrite]))
        ->postJson("/api/v1/documents/{$document->id}/versions")
        ->assertAccepted()
        ->assertJsonPath('data.attributes.live_version.number', 1)
        ->assertJsonPath('data.attributes.latest_version.number', 2);

    Queue::assertPushedOn('ingestion', ExtractVersion::class);
});

test('deleting a document retires cached answers', function () {
    $tenant = Tenant::factory()->create();
    $document = Document::factory()->for($tenant)->indexed(['Text.'])->create();

    $this->withToken(accessToken($tenant, [Scope::DocumentsWrite]))
        ->deleteJson("/api/v1/documents/{$document->id}")
        ->assertNoContent();

    $this->assertModelMissing($document);
    expect($tenant->refresh()->corpus_version)->toBe(1);
});

test('another tenant\'s document does not exist', function (string $method, string $suffix) {
    $document = Document::factory()->indexed(['Secret.'])->create();

    $this->withToken(accessToken(Tenant::factory()->create(), [Scope::DocumentsRead, Scope::DocumentsWrite]))
        ->json($method, "/api/v1/documents/{$document->id}{$suffix}")
        ->assertNotFound();

    $this->assertModelExists($document);
})->with([
    'read' => ['GET', ''],
    'delete' => ['DELETE', ''],
    're-index' => ['POST', '/versions'],
]);

test('the list holds only the tenant\'s own documents', function () {
    $tenant = Tenant::factory()->create();
    $own = Document::factory()->for($tenant)->create();
    Document::factory()->create();

    $this->withToken(accessToken($tenant, [Scope::DocumentsRead]))
        ->getJson('/api/v1/documents')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $own->id);
});
