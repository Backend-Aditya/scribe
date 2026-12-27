<?php

namespace App\Services\Webhooks;

use App\Enums\WebhookEvent;
use App\Jobs\SendWebhook;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Str;

class WebhookDispatcher
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function dispatch(WebhookEvent $event, array $data): void
    {
        $payload = [
            // Stays the same across retries, so receivers can discard duplicates.
            'id' => (string) Str::uuid7(),
            'type' => $event->value,
            'created_at' => now()->toIso8601String(),
            'data' => $data,
        ];

        WebhookEndpoint::query()->each(
            fn (WebhookEndpoint $endpoint) => SendWebhook::dispatch($endpoint->tenant_id, $endpoint->id, $payload)->afterCommit(),
        );
    }
}
