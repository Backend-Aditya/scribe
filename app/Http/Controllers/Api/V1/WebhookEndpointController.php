<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreWebhookEndpointRequest;
use App\Http\Resources\WebhookEndpointResource;
use App\Models\WebhookEndpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class WebhookEndpointController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return WebhookEndpointResource::collection(WebhookEndpoint::query()->oldest('id')->get());
    }

    public function store(StoreWebhookEndpointRequest $request): JsonResponse
    {
        $endpoint = WebhookEndpoint::create([
            'url' => $request->validated('url'),
            'secret' => $secret = 'whsec_'.Str::random(40),
        ]);

        return (new WebhookEndpointResource($endpoint))
            // The only time the signing secret is shown.
            ->additional(['meta' => ['secret' => $secret]])
            ->response()
            ->setStatusCode(201);
    }

    public function destroy(WebhookEndpoint $webhookEndpoint): Response
    {
        $webhookEndpoint->delete();

        return response()->noContent();
    }
}
