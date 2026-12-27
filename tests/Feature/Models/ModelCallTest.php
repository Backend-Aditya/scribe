<?php

use App\Ai\Agents\AnswerAgent;
use App\Ai\Agents\KnowledgeAgent;
use App\Auth\Principal;
use App\Enums\AiOperation;
use App\Enums\Scope;
use App\Models\AiUsage;
use App\Models\Document;
use App\Models\Tenant;
use App\Services\Models\CircuitBreaker;
use App\Services\Models\ModelRouter;
use App\Services\Usage\PriceList;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Laravel\Ai\Events\ToolInvoked;
use Laravel\Ai\Responses\Data\TextUsage;

beforeEach(function () {
    CurrentTenant::set($this->tenant = Tenant::factory()->create());
});

function recordUsage(array $attributes = []): AiUsage
{
    return AiUsage::create([
        'request_id' => (string) Str::uuid7(), 'operation' => AiOperation::Text, 'source' => 'Test', 'provider' => 'anthropic', 'model' => 'claude-opus-5-6',
        'input_tokens' => 100, 'output_tokens' => 20, 'cost_micros' => 800, 'latency_ms' => 10, ...$attributes,
    ]);
}

test('cost separates cached input from fresh input', function () {
    $usage = new TextUsage(inputTokens: 1000, outputTokens: 100, cacheReadInputTokens: 600, cacheWriteInputTokens: 200);

    // 200 x 4 + 600 x 0.2 + 200 x 5 + 100 x 20
    expect(PriceList::costInMicros('claude-opus-5-6', $usage))->toBe(3920)
        ->and(PriceList::costInMicros('model-without-a-price', $usage))->toBeNull();
});

test('a second provider answers when the first is overloaded', function () {
    Sleep::fake();
    config()->set('ai.providers.anthropic.key', 'test');
    config()->set('ai.providers.openai.key', 'test');
    Http::fake([
        'api.anthropic.com/*' => Http::response(['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']], 529),
        'api.openai.com/*' => Http::response([
            'id' => 'resp_1', 'object' => 'response', 'status' => 'completed', 'model' => 'gpt-6.2-sol',
            'output' => [['type' => 'message', 'id' => 'm1', 'status' => 'completed', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => 'Hello', 'annotations' => []]]]],
            'usage' => ['input_tokens' => 10, 'output_tokens' => 2, 'total_tokens' => 12],
        ]),
    ]);

    $response = (new AnswerAgent)->prompt('Hi ann@example.com', provider: app(ModelRouter::class)->providersFor(AiOperation::Text));

    expect($response->text)->toBe('Hello')
        ->and(AiUsage::query()->orderBy('id')->get()->map(fn (AiUsage $call) => [$call->provider, $call->error !== null])->all())
        ->toBe([['anthropic', true], ['openai', false]]);
    Http::assertNotSent(fn ($request): bool => str_contains($request->body(), 'ann@example.com'));
    Http::assertSent(fn ($request): bool => str_contains($request->url(), 'anthropic') && str_contains($request->body(), 'cache_control'));
});

test('a provider that keeps failing is skipped until it has cooled down', function () {
    $breaker = app(CircuitBreaker::class);

    foreach (range(1, 5) as $_) {
        $breaker->recordFailure('anthropic');
    }

    expect(array_keys(app(ModelRouter::class)->providersFor(AiOperation::Text)))->toBe(['openai']);

    $this->travel(31)->seconds();
    expect($breaker->isOpen('anthropic'))->toBeFalse();

    $breaker->recordFailure('anthropic');
    expect($breaker->isOpen('anthropic'))->toBeTrue();
});

test('success resets the count but very slow calls count as failures', function () {
    $breaker = app(CircuitBreaker::class);

    foreach (range(1, 4) as $_) {
        $breaker->recordFailure('openai');
    }
    $breaker->recordSuccess('openai', 100);
    $breaker->recordFailure('openai');
    expect($breaker->isOpen('openai'))->toBeFalse();

    foreach (range(1, 4) as $_) {
        $breaker->recordSuccess('openai', 60_000);
    }
    expect($breaker->isOpen('openai'))->toBeTrue();
});

test('the api reports an outage when every provider is skipped', function (string $accept) {
    foreach (range(1, 5) as $_) {
        app(CircuitBreaker::class)->recordFailure('openai');
    }

    $this->withToken(accessToken($this->tenant, [Scope::AnswersCreate]))
        ->postJson('/api/v1/answers', ['question' => 'Hi?'], ['Accept' => $accept])
        ->assertServiceUnavailable()
        ->assertHeader('Retry-After', '30')
        ->assertJsonPath('code', 'models_unavailable');
})->with(['application/json', 'text/event-stream']);

test('a tenant over its budget is stopped and others are not', function () {
    useOfflineModels();
    $limited = Tenant::factory()->withTokenBudget(100)->create();
    CurrentTenant::run($limited, fn () => recordUsage());

    $this->withToken(accessToken($limited, [Scope::AnswersCreate]))->postJson('/api/v1/answers', ['question' => 'Hi?'])
        ->assertStatus(402)->assertJsonPath('code', 'budget_exceeded');
    $this->withToken(accessToken($this->tenant, [Scope::AnswersCreate]))->postJson('/api/v1/answers', ['question' => 'Hi?'])->assertCreated();
});

test('the budget starts again each month', function () {
    $this->tenant->update(['monthly_token_budget' => 100]);
    $this->travelTo('2026-05-31 23:00:00');
    recordUsage();
    $this->travelTo('2026-06-01 01:00:00');

    expect(app(ModelRouter::class)->providersFor(AiOperation::Text))->not->toBeEmpty();
});

test('usage is reported per month and per request', function () {
    useOfflineModels();
    Document::factory()->for($this->tenant)->indexed(['Refunds take five days.'])->create();
    $token = accessToken($this->tenant, [Scope::AnswersCreate, Scope::UsageRead]);

    $tokens = $this->withToken($token)->postJson('/api/v1/answers', ['question' => 'How long do refunds take?'])
        ->assertCreated()->json('data.usage.input_tokens');
    recordUsage(['model' => 'unknown', 'cost_micros' => null]);

    $this->withToken($token)->getJson('/api/v1/usage')->assertOk()
        ->assertJsonPath('data.unpriced_calls', 1)
        ->assertJsonPath('data.requests', 2);
    expect($tokens)->toBeGreaterThan(0);

    $this->withToken($token)->getJson('/api/v1/usage?month=2020-01')->assertOk()->assertJsonPath('data.tokens', 0);
    $this->withToken($token)->getJson('/api/v1/usage?month=nope')->assertUnprocessable();
});

test('a long agent run does not make its provider look slow', function () {
    useOfflineModels();
    config()->set('scribe.circuit_breaker.failure_threshold', 1);
    config()->set('scribe.circuit_breaker.slow_call_ms', 300);
    Document::factory()->for($this->tenant)->indexed(['Refunds take five days.'])->create();
    Event::listen(ToolInvoked::class, fn () => usleep(400_000));

    // Two requests to the model with a slow tool in between: over 300 ms in total, under it on average.
    (new KnowledgeAgent(new Principal($this->tenant->id, null, null, ['knowledge:search'])))
        ->prompt('How long do refunds take?', provider: ['offline' => 'offline-extractive']);

    expect(app(CircuitBreaker::class)->isOpen('offline'))->toBeFalse();
});
