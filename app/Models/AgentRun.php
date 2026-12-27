<?php

namespace App\Models;

use App\Auth\Principal;
use App\Enums\AgentRunStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $tenant_id
 * @property string|null $client_id
 * @property int|null $user_id
 * @property list<string> $scopes Scopes of the token that started the run; the agent can never exceed them.
 * @property string|null $conversation_id
 * @property AgentRunStatus $status
 * @property string $input
 * @property string|null $output
 * @property string|null $error
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['client_id', 'user_id', 'scopes', 'conversation_id', 'status', 'input', 'output', 'error'])]
class AgentRun extends Model
{
    use BelongsToTenant, HasUlids;

    /**
     * @return HasMany<ToolApproval, $this>
     */
    public function approvals(): HasMany
    {
        return $this->hasMany(ToolApproval::class);
    }

    public function principal(): Principal
    {
        return new Principal($this->tenant_id, $this->client_id, $this->user_id, $this->scopes);
    }

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'status' => AgentRunStatus::class,
        ];
    }
}
