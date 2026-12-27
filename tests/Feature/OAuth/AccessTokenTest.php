<?php

use App\Enums\Scope;
use App\Models\OAuthClient;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Files\UntrustedUrl;
use Laravel\Passport\ClientRepository;

/**
 * Walk through the authorization code flow with PKCE and return the redirect's query parameters.
 */
function authorizeClient(User $user, string $clientId, string $redirectUri, string $verifier, array $extra = []): array
{
    $query = http_build_query([
        'client_id' => $clientId,
        'redirect_uri' => $redirectUri,
        'response_type' => 'code',
        'scope' => 'knowledge:search',
        'state' => 'xyz',
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        'code_challenge_method' => 'S256',
        'resource' => 'http://localhost/mcp',
        ...$extra,
    ]);

    test()->actingAs($user)->get('/oauth/authorize?'.$query)->assertOk();
    $location = test()->post('/oauth/authorize', ['auth_token' => session('authToken')])->assertRedirect()->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $parameters);

    return $parameters;
}

function decodeToken(string $token): array
{
    return json_decode(base64_decode(strtr(explode('.', $token)[1], '-_', '+/')), true);
}

test('tokens name their issuer and the resource they are for', function () {
    $claims = decodeToken(accessToken(Tenant::factory()->create(), [Scope::KnowledgeSearch], 'http://localhost/mcp'));

    expect($claims['iss'])->toBe('http://localhost')->and($claims['aud'][1])->toBe('http://localhost/mcp');
});

test('a public client gets a token through the code flow with pkce', function () {
    $user = User::factory()->create();
    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Desktop app', ['http://localhost:9999/cb'], confidential: false);
    $verifier = str_repeat('v', 64);

    $parameters = authorizeClient($user, $client->id, 'http://localhost:9999/cb', $verifier);

    expect($parameters)->toMatchArray(['iss' => 'http://localhost', 'state' => 'xyz']);

    $token = $this->postJson('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $client->id,
        'redirect_uri' => 'http://localhost:9999/cb',
        'code_verifier' => $verifier,
        'code' => $parameters['code'],
        'resource' => 'http://localhost/mcp',
    ])->assertOk()->json('access_token');

    expect(decodeToken($token))->toMatchArray(['sub' => (string) $user->id, 'scopes' => ['knowledge:search']]);
});

test('a client can identify itself with a metadata document', function () {
    UntrustedUrl::resolveUsing(fn (): array => ['93.184.216.34']);
    Http::fake(['app.example.com/client.json' => Http::response([
        'client_id' => 'https://app.example.com/client.json',
        'client_name' => 'Example app',
        'redirect_uris' => ['https://app.example.com/cb'],
    ])]);
    $verifier = str_repeat('v', 64);

    $parameters = authorizeClient(User::factory()->create(), 'https://app.example.com/client.json', 'https://app.example.com/cb', $verifier);

    $this->postJson('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => 'https://app.example.com/client.json',
        'redirect_uri' => 'https://app.example.com/cb',
        'code_verifier' => $verifier,
        'code' => $parameters['code'],
        'resource' => 'http://localhost/mcp',
    ])->assertOk();

    expect(OAuthClient::query()->sole()->name)->toBe('Example app');
});

test('a metadata document that names another client is refused', function () {
    UntrustedUrl::resolveUsing(fn (): array => ['93.184.216.34']);
    Http::fake(['evil.example.com/*' => Http::response([
        'client_id' => 'https://app.example.com/client.json',
        'client_name' => 'Example app',
        'redirect_uris' => ['https://evil.example.com/cb'],
    ])]);

    $this->actingAs(User::factory()->create())
        ->get('/oauth/authorize?'.http_build_query(['client_id' => 'https://evil.example.com/client.json', 'response_type' => 'code']))
        ->assertUnauthorized();
});

test('a token cannot be requested for an unknown resource', function () {
    $this->postJson('/oauth/token', ['grant_type' => 'client_credentials', 'resource' => 'https://other.example.com'])
        ->assertBadRequest()
        ->assertJsonPath('error', 'invalid_target');
});

test('a client cannot obtain a scope it was not granted', function () {
    $client = app(ClientRepository::class)->createClientCredentialsGrantClient('Reader');
    $client->forceFill(['tenant_id' => Tenant::factory()->create()->id, 'scopes' => ['documents:read']])->save();

    $token = $this->postJson('/oauth/token', [
        'grant_type' => 'client_credentials',
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'scope' => 'documents:read documents:write',
    ])->assertOk()->json('access_token');

    expect(decodeToken($token)['scopes'])->toBe(['documents:read']);
});

test('requests without a valid token are challenged', function (Closure $token) {
    $response = $this->withHeaders(['Authorization' => 'Bearer '.$token()])->getJson('/api/v1/documents');

    $response->assertUnauthorized()->assertJsonPath('code', 'invalid_token');
    expect($response->headers->get('WWW-Authenticate'))
        ->toContain('resource_metadata="http://localhost/.well-known/oauth-protected-resource/api/v1"');
})->with([
    'none' => [fn () => ''],
    'garbage' => [fn () => 'abc.def.ghi'],
    'issued for the mcp server' => [fn () => accessToken(Tenant::factory()->create(), [Scope::DocumentsRead], 'http://localhost/mcp')],
    'issued by another server' => [function () {
        config()->set('app.url', 'https://other.example.com');
        $token = accessToken(Tenant::factory()->create(), [Scope::DocumentsRead], 'https://other.example.com/api/v1');
        config()->set('app.url', 'http://localhost');

        return $token;
    }],
    'revoked' => [function () {
        $token = accessToken(Tenant::factory()->create(), [Scope::DocumentsRead]);
        DB::table('oauth_access_tokens')->update(['revoked' => true]);

        return $token;
    }],
    'of a revoked client' => [function () {
        $token = accessToken(Tenant::factory()->create(), [Scope::DocumentsRead]);
        OAuthClient::query()->update(['revoked' => true]);

        return $token;
    }],
]);

test('every route demands its own scope', function (string $method, string $uri, Scope $scope) {
    $others = array_filter(Scope::cases(), fn (Scope $case): bool => $case !== $scope);

    $response = $this->withToken(accessToken(Tenant::factory()->create(), $others))->json($method, "/api/v1/{$uri}");

    $response->assertForbidden()->assertJsonPath('code', 'insufficient_scope');
    expect($response->headers->get('WWW-Authenticate'))->toContain('error="insufficient_scope"', 'scope="'.$scope->value.'"');
})->with([
    ['GET', 'documents', Scope::DocumentsRead],
    ['POST', 'documents', Scope::DocumentsWrite],
    ['POST', 'search', Scope::KnowledgeSearch],
    ['POST', 'answers', Scope::AnswersCreate],
    ['POST', 'agent-runs', Scope::AgentsRun],
    ['GET', 'webhook-endpoints', Scope::WebhooksManage],
    ['GET', 'usage', Scope::UsageRead],
    ['POST', 'tools/create_note/calls', Scope::NotesWrite],
    ['POST', 'tools/search_knowledge/calls', Scope::KnowledgeSearch],
]);

test('a tenant\'s client cannot act for a user of another tenant', function () {
    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Theirs', ['http://localhost:9999/cb'], confidential: false);
    $client->forceFill(['tenant_id' => Tenant::factory()->create()->id])->save();
    $verifier = str_repeat('v', 64);
    $parameters = authorizeClient(User::factory()->create(), $client->id, 'http://localhost:9999/cb', $verifier, ['resource' => 'http://localhost/api/v1']);
    $token = $this->postJson('/oauth/token', [
        'grant_type' => 'authorization_code', 'client_id' => $client->id, 'redirect_uri' => 'http://localhost:9999/cb',
        'code_verifier' => $verifier, 'code' => $parameters['code'],
    ])->json('access_token');

    $this->withToken($token)->postJson('/api/v1/search', ['query' => 'x'])->assertForbidden()->assertJsonPath('code', 'wrong_tenant');
});

test('requests are limited per tenant', function () {
    config()->set('scribe.rate_limit_per_minute', 1);
    $tenant = Tenant::factory()->create();
    $first = accessToken($tenant, [Scope::DocumentsRead]);
    $second = accessToken($tenant, [Scope::DocumentsRead]);
    $other = accessToken(Tenant::factory()->create(), [Scope::DocumentsRead]);

    $this->withToken($first)->getJson('/api/v1/documents')->assertOk();
    $this->withToken($second)->getJson('/api/v1/documents')->assertTooManyRequests();
    $this->withToken($other)->getJson('/api/v1/documents')->assertOk();
});

test('discovery documents describe the server', function () {
    $this->getJson('/.well-known/oauth-protected-resource/mcp')->assertOk()
        ->assertJsonPath('resource', 'http://localhost/mcp')
        ->assertJsonPath('authorization_servers', ['http://localhost']);
    $this->getJson('/.well-known/oauth-protected-resource/other')->assertNotFound();
    $this->getJson('/.well-known/oauth-authorization-server')->assertOk()
        ->assertJsonPath('issuer', 'http://localhost')
        ->assertJsonPath('authorization_response_iss_parameter_supported', true)
        ->assertJsonPath('client_id_metadata_document_supported', true);
});

test('a client can register itself and learns the real scopes', function () {
    $this->postJson('/oauth/register', ['client_name' => 'CLI', 'redirect_uris' => ['http://localhost:1234/cb']])
        ->assertSuccessful()
        ->assertJsonPath('scope', implode(' ', Scope::values()));

    expect(OAuthClient::query()->sole()->tenant_id)->toBeNull();
});
