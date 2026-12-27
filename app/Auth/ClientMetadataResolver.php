<?php

namespace App\Auth;

use App\Models\OAuthClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Laravel\Ai\Files\UntrustedUrl;
use Laravel\Passport\Client;
use Throwable;

/**
 * Client ID Metadata Documents: an MCP client may use an https URL as its client id, and that URL serves its
 * name and redirect addresses. This replaces open registration for clients that support it.
 */
class ClientMetadataResolver
{
    public function __invoke(string $id, ?Client $stored): ?Client
    {
        if (! str_starts_with($id, 'https://') || in_array(parse_url($id, PHP_URL_PATH), [null, false, '', '/'], true)) {
            return null;
        }

        $metadata = Cache::remember('oauth-client-metadata:'.hash('sha256', $id), now()->addMinutes(10), fn (): array => $this->fetch($id));

        if ($metadata === []) {
            return null;
        }

        $client = $stored ?? new OAuthClient;
        $client->forceFill(['name' => $metadata['client_name'], 'redirect_uris' => $metadata['redirect_uris']]);

        if ($client->exists && $client->isDirty()) {
            $client->save();
        }

        return $client;
    }

    /**
     * @return array{client_name: string, redirect_uris: list<string>}|array{}
     */
    private function fetch(string $id): array
    {
        try {
            $document = UntrustedUrl::fetch($id)->throw()->json();
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }

        $validator = Validator::make(is_array($document) ? $document : [], [
            // The document must name its own address, or anyone could host a copy of another client's.
            'client_id' => ['required', 'string', 'in:'.$id],
            'client_name' => ['required', 'string', 'max:255'],
            'redirect_uris' => ['required', 'array', 'min:1', 'max:10'],
            'redirect_uris.*' => ['required', 'string', 'max:1024', 'url:http,https'],
        ]);

        return $validator->fails() ? [] : [
            'client_name' => $document['client_name'],
            'redirect_uris' => array_values($document['redirect_uris']),
        ];
    }
}
