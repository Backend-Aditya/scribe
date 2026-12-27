<?php

namespace App\Models;

use App\Auth\Principal;
use App\Enums\ApprovalStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A write tool call waiting for, or decided by, a person.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string|null $agent_run_id
 * @property string|null $tool_call_id
 * @property string|null $client_id
 * @property int|null $user_id
 * @property list<string> $scopes
 * @property string $tool
 * @property array<string, mixed> $arguments
 * @property string|null $reason
 * @property ApprovalStatus $status
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property string|null $result
 * @property Carbon|null $created_at
 * @property-read AgentRun|null $agentRun
 */
#[Fillable(['agent_run_id', 'tool_call_id', 'client_id', 'user_id', 'scopes', 'tool', 'arguments', 'reason', 'status', 'decided_by', 'decided_at', 'decision_note', 'result'])]
class ToolApproval extends Model
{
    use BelongsToTenant, HasUlids;

    /**
     * @return BelongsTo<AgentRun, $this>
     */
    public function agentRun(): BelongsTo
    {
        return $this->belongsTo(AgentRun::class);
    }

    public function principal(): Principal
    {
        return new Principal($this->tenant_id, $this->client_id, $this->user_id, $this->scopes);
    }

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'arguments' => 'array',
            'status' => ApprovalStatus::class,
            'decided_at' => 'datetime',
        ];
    }
}
