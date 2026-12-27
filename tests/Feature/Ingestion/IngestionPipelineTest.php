<?php

use App\Enums\DocumentSource;
use App\Enums\VersionStatus;
use App\Jobs\Ingestion\ActivateVersion;
use App\Jobs\Ingestion\EmbedVersion;
use App\Jobs\Ingestion\ReplayIngestion;
use App\Jobs\SendWebhook;
use App\Models\Chunk;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Tenant;
use App\Models\WebhookEndpoint;
use App\Services\Ingestion\DocumentIngestor;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Files\UntrustedUrl;
use Laravel\Ai\Prompts\EmbeddingsPrompt;

beforeEach(function () {
    CurrentTenant::set($this->tenant = Tenant::factory()->create());
});

test('a note is chunked, embedded and made live', function () {
    Embeddings::fake();

    $document = app(DocumentIngestor::class)->fromNote('Handbook', "# Leave\n\nTwenty-five days.\n\n# Pay\n\nMonthly.")->refresh();

    expect($document->currentVersion->status)->toBe(VersionStatus::Ready)
        ->and($document->currentVersion->chunks()->orderBy('position')->pluck('heading')->all())->toBe(['Handbook > Leave', 'Handbook > Pay'])
        ->and(Chunk::query()->whereNull('embedding')->count())->toBe(0)
        ->and($this->tenant->refresh()->corpus_version)->toBe(1);
});

test('personal data is removed before text is embedded', function () {
    Embeddings::fake();

    app(DocumentIngestor::class)->fromNote('Contacts', 'Mail jane@example.com for help.');

    Embeddings::assertGenerated(fn (EmbeddingsPrompt $prompt): bool => $prompt->contains('[EMAIL]') && ! $prompt->contains('jane@example.com'));
});

test('a url is fetched and converted', function () {
    Embeddings::fake();
    UntrustedUrl::resolveUsing(fn (): array => ['93.184.216.34']);
    Http::fake(['example.com/*' => Http::response('<main><h1>Refunds</h1><p>Five days.</p></main>', 200, ['Content-Type' => 'text/html; charset=utf-8'])]);

    $document = app(DocumentIngestor::class)->fromUrl('https://example.com/refunds')->refresh();

    expect($document->currentVersion->content)->toBe("# Refunds\n\nFive days.");
});

test('a url on a private network is refused', function (string $url) {
    Queue::fake([ReplayIngestion::class, SendWebhook::class]);
    Http::fake();

    try {
        app(DocumentIngestor::class)->fromUrl($url);
    } catch (Throwable) {
        // The sync driver rethrows a failed job.
    }

    $version = DocumentVersion::query()->sole();

    expect($version->status)->toBe(VersionStatus::Failed)->and($version->error)->not->toBeEmpty();
    Http::assertNothingSent();
})->with(['http://127.0.0.1/admin', 'http://169.254.169.254/latest/meta-data', 'http://10.0.0.5/']);

test('the old version stays searchable until the new one is complete', function () {
    Queue::fake();
    $document = Document::factory()->for($this->tenant)->indexed(['Old text.'], [axisVector(0)])->create();

    $version = app(DocumentIngestor::class)->reindex($document);
    Chunk::factory()->create(['document_id' => $document->id, 'document_version_id' => $version->id, 'content' => 'New text.']);

    expect(Chunk::query()->live()->pluck('content')->all())->toBe(['Old text.']);

    app(DocumentIngestor::class)->activate($version);

    expect(Chunk::query()->live()->pluck('content')->all())->toBe(['New text.'])
        ->and(Chunk::query()->count())->toBe(1)
        ->and($document->versions()->where('number', 1)->sole()->status)->toBe(VersionStatus::Superseded);
});

test('an older version that finishes late does not replace a newer one', function () {
    Queue::fake();
    $document = Document::factory()->for($this->tenant)->create(['source' => DocumentSource::Note]);
    $older = DocumentVersion::factory()->for($document)->create(['tenant_id' => $this->tenant->id, 'number' => 1]);
    $newer = DocumentVersion::factory()->for($document)->create(['tenant_id' => $this->tenant->id, 'number' => 2]);

    app(DocumentIngestor::class)->activate($newer);
    app(DocumentIngestor::class)->activate($older);

    expect($document->refresh()->current_version_id)->toBe($newer->id)
        ->and($older->refresh()->status)->toBe(VersionStatus::Superseded);
});

test('a retry embeds only the chunks that are still missing', function () {
    Embeddings::fake();
    $document = Document::factory()->for($this->tenant)->indexed(['Done.', 'Missing.'], [axisVector(0)])->create();

    (new EmbedVersion($this->tenant->id, $document->current_version_id))->handle(app(DocumentIngestor::class));

    Embeddings::assertGenerated(fn (EmbeddingsPrompt $prompt): bool => count($prompt->inputs) === 1 && str_contains($prompt->inputs[0], 'Missing.'));
});

test('a job that runs out of retries is parked on the dead letter queue', function () {
    Queue::fake();
    config()->set('queue.default', 'redis');
    $version = DocumentVersion::factory()->for(Document::factory()->for($this->tenant))->create(['tenant_id' => $this->tenant->id]);

    (new ActivateVersion($this->tenant->id, $version->id))->failed(new RuntimeException('Provider down'));

    expect($version->refresh())->status->toBe(VersionStatus::Failed)->error->toBe('Provider down');
    Queue::assertPushedOn('dead-letter', ReplayIngestion::class);
});

test('replaying a dead letter finishes the version', function () {
    Embeddings::fake();
    $document = Document::factory()->for($this->tenant)->create(['source' => DocumentSource::Note]);
    $version = DocumentVersion::factory()->for($document)->create(['tenant_id' => $this->tenant->id, 'status' => VersionStatus::Failed, 'content' => 'Some text.']);

    (new ReplayIngestion($this->tenant->id, $version->id, ActivateVersion::class))->handle(app(DocumentIngestor::class));

    expect($version->refresh()->status)->toBe(VersionStatus::Ready);
});

test('status changes are announced by signed webhooks', function () {
    Embeddings::fake();
    UntrustedUrl::resolveUsing(fn (): array => ['93.184.216.34']);
    Http::fake();
    WebhookEndpoint::create(['url' => 'https://hooks.example.com/in', 'secret' => 'shh']);

    app(DocumentIngestor::class)->fromNote('Note', 'Text.');

    $statuses = [];
    Http::assertSent(function ($request) use (&$statuses): bool {
        $statuses[] = $request['data']['status'];
        preg_match('/^t=(\d+),v1=(\w+)$/', $request->header('X-Scribe-Signature')[0], $parts);

        return hash_equals(hash_hmac('sha256', $parts[1].'.'.$request->body(), 'shh'), $parts[2]);
    });
    expect($statuses)->toBe(['extracting', 'chunking', 'embedding', 'ready']);
});

test('a webhook is never sent to a private address', function () {
    Http::fake();
    UntrustedUrl::resolveUsing(fn (): array => ['10.0.0.8']);
    $endpoint = WebhookEndpoint::create(['url' => 'https://internal.example.com/', 'secret' => 'shh']);

    expect(fn () => (new SendWebhook($this->tenant->id, $endpoint->id, ['id' => '1']))->handle())->toThrow(Exception::class);
    Http::assertNothingSent();
});
