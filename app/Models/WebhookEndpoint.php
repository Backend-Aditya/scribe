<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $tenant_id
 * @property string $url
 * @property string $secret
 * @property Carbon|null $created_at
 */
#[Fillable(['url', 'secret'])]
#[Hidden(['secret'])]
class WebhookEndpoint extends Model
{
    use BelongsToTenant, HasUlids;

    protected function casts(): array
    {
        return ['secret' => 'encrypted'];
    }
}
