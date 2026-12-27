<?php

namespace App\Models;

use App\Enums\AiOperation;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One call to a model provider, successful or not.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $request_id
 * @property AiOperation $operation
 * @property string $source What made the call, e.g. the agent class name.
 * @property string $provider
 * @property string $model
 * @property int $input_tokens
 * @property int $output_tokens
 * @property int $cache_read_tokens
 * @property int $cache_write_tokens
 * @property int|null $cost_micros Millionths of a US dollar; null when the model has no configured price.
 * @property int $latency_ms
 * @property string|null $error
 * @property Carbon|null $created_at
 */
#[Fillable(['request_id', 'operation', 'source', 'provider', 'model', 'input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens', 'cost_micros', 'latency_ms', 'error'])]
class AiUsage extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return ['operation' => AiOperation::class];
    }
}
