<?php

namespace App\Jobs;

use App\Models\WebhookEndpoint;
use App\Services\Safety\OutboundUrl;
use App\Tenancy\CurrentTenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Http;

#[Tries(6)]
#[Backoff([10, 60, 300, 1800, 7200])]
#[Timeout(20)]
class SendWebhook implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly int $tenantId,
        public readonly string $endpointId,
        public readonly array $payload,
    ) {}

    public function handle(): void
    {
        $endpoint = CurrentTenant::run($this->tenantId, fn () => WebhookEndpoint::query()->find($this->endpointId));

        if ($endpoint === null) {
            return;
        }

        $body = json_encode($this->payload, JSON_THROW_ON_ERROR);
        $timestamp = now()->getTimestamp();
        // Signing the timestamp lets receivers reject replayed requests.
        $signature = hash_hmac('sha256', "{$timestamp}.{$body}", $endpoint->secret);

        Http::connectTimeout(3)
            ->timeout(10)
            ->withoutRedirecting()
            ->withOptions(OutboundUrl::pinnedOptions($endpoint->url))
            ->withHeaders(['X-Scribe-Signature' => "t={$timestamp},v1={$signature}"])
            ->withBody($body)
            ->post($endpoint->url)
            ->throw();
    }
}
