<?php

namespace App\Http\Controllers;

use App\Enums\Scope;
use App\Http\Requests\StoreOAuthClientRequest;
use App\Models\OAuthClient;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Passport\ClientRepository;

/**
 * Clients for a tenant's own servers. Each can do only what its scopes allow.
 */
class OAuthClientController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('clients', [
            'clients' => OAuthClient::query()
                ->where('tenant_id', $request->user()->tenant_id)
                ->where('revoked', false)
                ->latest()
                ->get()
                ->map(fn (OAuthClient $client): array => ['id' => $client->id, 'name' => $client->name, 'scopes' => $client->scopes]),
            'scopes' => Scope::descriptions(),
        ]);
    }

    public function store(StoreOAuthClientRequest $request, ClientRepository $clients): RedirectResponse
    {
        $client = $clients->createClientCredentialsGrantClient($request->validated('name'));
        $client->forceFill(['tenant_id' => CurrentTenant::id(), 'scopes' => $request->validated('scopes')])->save();

        // Only a hash is stored, so this is the one chance to show the secret.
        Inertia::flash('client', ['id' => $client->id, 'secret' => $client->plainSecret]);

        return back();
    }

    public function destroy(Request $request, string $client): RedirectResponse
    {
        $record = OAuthClient::query()->where('tenant_id', $request->user()->tenant_id)->findOrFail($client);

        // Tokens stop working at once, because every request checks that the client is active.
        $record->forceFill(['revoked' => true])->save();

        return back();
    }
}
