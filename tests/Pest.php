<?php

use App\Enums\Scope;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\ClientRepository;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Vectors of the configured length that are far apart unless they share an axis.
 *
 * @return list<float>
 */
function axisVector(int $axis): array
{
    $vector = array_fill(0, 1536, 0.0);
    $vector[$axis] = 1.0;

    return $vector;
}

/**
 * Swap every model for the deterministic offline provider.
 */
function useOfflineModels(): void
{
    config()->set('scribe.models', [
        'text' => ['offline' => 'offline-extractive'],
        'reranking' => ['offline' => 'offline-lexical'],
        'embedding' => ['offline' => 'offline-hashing'],
    ]);
}

/**
 * A real access token from the token endpoint, for a client that belongs to the tenant.
 *
 * @param  list<Scope>  $scopes
 */
function accessToken(Tenant $tenant, array $scopes, string $resource = 'http://localhost/api/v1'): string
{
    $client = app(ClientRepository::class)->createClientCredentialsGrantClient('Test client');
    $client->forceFill(['tenant_id' => $tenant->id, 'scopes' => array_column(Scope::cases(), 'value')])->save();

    return test()->postJson('/oauth/token', [
        'grant_type' => 'client_credentials',
        'client_id' => $client->id,
        'client_secret' => $client->plainSecret,
        'scope' => implode(' ', array_column($scopes, 'value')),
        'resource' => $resource,
    ])->assertOk()->json('access_token');
}
