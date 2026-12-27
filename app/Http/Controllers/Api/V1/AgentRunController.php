<?php

namespace App\Http\Controllers\Api\V1;

use App\Auth\Principal;
use App\Enums\AgentRunStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreAgentRunRequest;
use App\Http\Resources\AgentRunResource;
use App\Jobs\RunAgent;
use App\Models\AgentRun;
use Illuminate\Http\JsonResponse;

class AgentRunController extends Controller
{
    public function __construct(private Principal $principal) {}

    public function store(StoreAgentRunRequest $request): JsonResponse
    {
        $run = AgentRun::create([
            'client_id' => $this->principal->clientId,
            'user_id' => $this->principal->userId,
            'scopes' => $this->principal->scopes,
            'status' => AgentRunStatus::Queued,
            'input' => $request->validated('input'),
        ]);

        RunAgent::dispatch($run->tenant_id, $run->id);

        return (new AgentRunResource($run->refresh()->load('approvals')))
            ->response()
            ->setStatusCode(202)
            ->header('Location', route('api.agent-runs.show', $run));
    }

    public function show(AgentRun $agentRun): AgentRunResource
    {
        abort_unless($agentRun->client_id === $this->principal->clientId, 404);

        return new AgentRunResource($agentRun->load('approvals'));
    }
}
