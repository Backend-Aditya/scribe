<?php

namespace App\Http\Resources;

use App\Models\AgentRun;
use App\Models\ToolApproval;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

/**
 * @mixin AgentRun
 */
class AgentRunResource extends JsonApiResource
{
    public function toType(Request $request): string
    {
        return 'agent-runs';
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        return [
            'status' => $this->status->value,
            'input' => $this->input,
            'output' => $this->output,
            'error' => $this->error,
            'approvals' => $this->approvals->map(fn (ToolApproval $approval): array => [
                'id' => $approval->id,
                'tool' => $approval->tool,
                'status' => $approval->status->value,
            ])->all(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
